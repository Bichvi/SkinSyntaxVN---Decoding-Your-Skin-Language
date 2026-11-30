"""Phase 1: export 30 real products (READ-ONLY DB) + knowledge + prompts/payload to /eval/inputs.json.

Runs inside the ai-idol-service container (source at /app, this dir at /eval).
Only db.san_pham.find / find_one style reads are performed.
"""
import sys

sys.path.insert(0, "/app")
sys.path.insert(0, "/eval")

import json
from collections import Counter
from datetime import datetime, timezone

from evalkit import is_complete, stratified_pick
from core.state_machine import get_db
from core.purpose import PRODUCT_VIDEO
from engines.product_collector import collect_product_and_snapshot
from engines.knowledge_retriever import _get_collection, _get_embedding_model
from engines.content_agent import _script_council_payload, build_script_prompts

SEED = 20261126
N = 30
CONTENT_MODE = "Giới thiệu sản phẩm"
CONFIG = {"length_mode": None}
OUT = "/eval/inputs.json"


def _ok(v) -> bool:
    s = str(v or "").strip()
    return bool(s) and s.upper() != "UNKNOWN"


def list_candidates() -> list[dict]:
    proj = {"_id": 0, "ma_san_pham": 1, "ten_san_pham": 1, "ma_danh_muc": 1,
            "thanh_phan_chinh": 1, "thanh_phan": 1, "mo_ta": 1, "hdsd": 1, "gia_ban": 1}
    cands = []
    for d in get_db().san_pham.find({}, proj).limit(2000):
        ing = d.get("thanh_phan_chinh", d.get("thanh_phan"))
        try:
            price = int(d.get("gia_ban") or 0)
        except (TypeError, ValueError):
            price = 0
        if d.get("ma_san_pham") is None or not (_ok(ing) and _ok(d.get("mo_ta")) and _ok(d.get("hdsd"))) or price <= 0:
            continue
        cands.append({"id": str(d["ma_san_pham"]), "category": str(d.get("ma_danh_muc"))})
    return cands


def retrieve_knowledge_corrected(snapshot: dict) -> str:
    """Same query/format as production retrieve_knowledge, but query embeddings are NOT normalized
    (the Chroma collection stores unnormalized vectors in L2 space)."""
    product_name = snapshot.get("name", "")
    brand_name = snapshot.get("brand", "")
    ingredients = snapshot.get("ingredients", "")
    skin_type = snapshot.get("skin_type", "")
    query = (
        f"Sản phẩm {product_name} của {brand_name}. "
        f"Thành phần {ingredients}. Tác dụng cho {skin_type}."
    )
    embedding = _get_embedding_model().encode(query, normalize_embeddings=False).tolist()
    result = _get_collection().query(query_embeddings=[embedding], n_results=3, include=["documents"])
    documents = (result.get("documents") or [[]])[0]
    return "\n---\n".join(document for document in documents if document)


def build_item(pid: str):
    snap = collect_product_and_snapshot(pid)
    snap = json.loads(json.dumps(snap, default=str))
    if not is_complete(snap):
        return None
    return snap


def main():
    cands = list_candidates()
    print(f"candidates after raw pre-filter: {len(cands)}", flush=True)
    picked = stratified_pick(cands, N, SEED, key="category")
    used = {c["id"] for c in picked}
    ordered_all = stratified_pick(cands, len(cands), SEED, key="category")
    spare = [c for c in ordered_all if c["id"] not in used]

    snaps = []  # (pid, snap)
    for c in picked:
        snap = None
        try:
            snap = build_item(c["id"])
        except Exception as e:
            print(f"  skip {c['id']}: {type(e).__name__}", flush=True)
        if snap is None:
            # replace: same category first, then any
            order = [s for s in spare if s["category"] == c["category"]] + \
                    [s for s in spare if s["category"] != c["category"]]
            for r in order:
                spare.remove(r)
                try:
                    snap = build_item(r["id"])
                except Exception as e:
                    print(f"  skip {r['id']}: {type(e).__name__}", flush=True)
                    snap = None
                if snap is not None:
                    c = r
                    break
        if snap is not None:
            snaps.append((c["id"], snap))
            print(f"  ok {len(snaps)}/{N} {c['id']}", flush=True)

    items, knowledge_empty = [], 0
    for pid, snap in snaps:
        try:
            knowledge = retrieve_knowledge_corrected(snap) or ""
        except Exception as e:
            print(f"  knowledge error {pid}: {type(e).__name__}", flush=True)
            knowledge = ""
        if not knowledge.strip():
            knowledge_empty += 1
            print(f"  WARNING: empty knowledge for {pid}", flush=True)
        system, user = build_script_prompts(snap, knowledge, CONTENT_MODE, CONFIG, PRODUCT_VIDEO)
        payload = _script_council_payload(snap, knowledge, CONTENT_MODE, CONFIG, PRODUCT_VIDEO)
        payload = json.loads(json.dumps(payload, default=str))
        items.append({"pid": pid, "snapshot": snap, "knowledge": knowledge,
                      "council_payload": payload,
                      "single_prompts": {"system": system, "user": user}})

    cats = Counter(str(it["snapshot"].get("category") or "UNKNOWN") for it in items)
    out = {"meta": {"seed": SEED, "created_at": datetime.now(timezone.utc).isoformat(),
                    "n": len(items), "purpose": "product_video", "content_mode": CONTENT_MODE,
                    "knowledge_empty": knowledge_empty,
                    "knowledge_retrieval": "corrected: query embeddings not normalized (production retriever normalizes; see report)", "categories": dict(sorted(cats.items()))},
           "items": items}
    with open(OUT, "w", encoding="utf-8") as f:
        json.dump(out, f, default=str, ensure_ascii=False, indent=1)
    print(f"\nWrote {OUT}: n={len(items)} knowledge_empty={knowledge_empty}")
    print(f"{'category':<40}count")
    for k, v in sorted(cats.items()):
        print(f"{k:<40}{v}")


if __name__ == "__main__":
    main()
