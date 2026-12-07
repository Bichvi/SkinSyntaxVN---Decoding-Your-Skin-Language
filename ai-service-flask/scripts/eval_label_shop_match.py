"""Đo độ chính xác shop_match.identify (chỉ đọc, không ghi DB).

Mỗi sản phẩm bán lẻ có >= 8 thành phần được giả lập thành một lần quét (tên rỗng, cùng hãng, không search).
Chạy trong container: python scripts/eval_label_shop_match.py
"""

from __future__ import annotations

import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

BATCH = 200
MIN_KEYS = 8


def main() -> None:
    from graph_sync.ingredients import parse_ingredients
    from label_service import shop_match
    from label_service.catalog_match import _jaccard
    from label_service.service import get_label_service
    from search_service.cart_analyze import mongo_text_loader

    with_name = "--with-name" in sys.argv   # mặc định: tên rỗng (xấu nhất); --with-name: tên sản phẩm bỏ dung tích
    print("Che do:", "with-name (thuc te)" if with_name else "empty-name (xau nhat)")
    svc = get_label_service()
    aliases = svc.aliases()
    products = list(svc.catalog.products())
    by_id = {str(p["id"]): p for p in products}

    # Nạp INCI một lần theo lô, sau đó identify chỉ đọc từ dict.
    ids = list(by_id)
    cache: dict[str, dict[str, str]] = {}
    for i in range(0, len(ids), BATCH):
        cache.update(mongo_text_loader(ids[i:i + BATCH]))

    def loader(pids):
        return {str(p): cache.get(str(p), {}) for p in pids}

    def keys_of(pid: str) -> list[str]:
        doc = cache.get(pid) or {}
        refs = parse_ingredients(doc.get("full"), aliases) or parse_ingredients(doc.get("sach"), aliases)
        return [r.key for r in refs]

    import os
    if os.environ.get("EVAL_MAX_CANDIDATES"):  # chỉ để đo đánh đổi, không ghi vào code
        shop_match.MAX_CANDIDATE_LINES = int(os.environ["EVAL_MAX_CANDIDATES"])
    none_why = {"no_match": 0, "ambiguous_pid_not_in_candidates": 0}
    tot = {"correct": 0, "correct_ambiguous": 0, "wrong": 0, "none": 0}
    wrong_examples: list[str] = []
    ambiguous_identical = 0
    pairs: dict[tuple[str, str], tuple[str, str]] = {}
    total = 0

    # Dòng khác nhau (base_name) nhưng cùng INCI trong một hãng
    by_sig: dict[tuple[str, tuple[str, ...]], dict[str, str]] = {}

    for pid, p in by_id.items():
        name = str(p.get("ten_san_pham") or "")
        if shop_match.is_combo(name):
            continue
        keys = keys_of(pid)
        if len(keys) < MIN_KEYS:
            continue
        total += 1
        brand = str(p.get("thuong_hieu") or "")
        sig = (shop_match.norm_brand(brand), tuple(sorted(keys)))
        by_sig.setdefault(sig, {}).setdefault(shop_match.base_name(name), f"{pid}:{name}")
        ptype = svc._type_from_catalog(pid)
        cats = svc._type_categories(ptype)
        scan_name = shop_match._SIZE_STRIP_RE.sub(" ", name).strip() if with_name else ""
        ident = shop_match.identify(name=scan_name, brand=brand, net_size="", scan_keys=keys, products=products,
                                    type_categories=cats, text_loader=loader, aliases=aliases, search=None)
        if ident.status == "none":
            tot["none"] += 1
            none_why["no_match"] += 1
            continue
        if ident.status == "ambiguous":
            if any(pid in {v.product_id for v in c.variants} for c in ident.candidates):
                tot["correct_ambiguous"] += 1
                # Ambiguous do công thức trùng hệt nhau giữa các dòng?
                if any(sorted(k for k, _ in c.keys) == sorted(keys) for c in ident.candidates[1:]) or \
                        len({tuple(sorted(k for k, _ in c.keys)) for c in ident.candidates}) == 1:
                    ambiguous_identical += 1
            else:
                tot["none"] += 1
                none_why["ambiguous_pid_not_in_candidates"] += 1
            continue
        line = ident.line
        sel = by_id.get(line.selected_variant_id or "")
        ok = bool(sel) and pid in {v.product_id for v in line.variants}
        if ok:
            ok = shop_match.norm_brand(sel.get("thuong_hieu")) == shop_match.norm_brand(brand)
        if ok and cats is not None:
            ok = bool(set(sel.get("category_keys") or []) & cats)
        if ok:
            ok = _jaccard(keys, keys_of(str(sel["id"]))) >= 0.9
        if ok:
            tot["correct"] += 1
        else:
            tot["wrong"] += 1
            if len(wrong_examples) < 20:
                wrong_examples.append(f"  {pid} {name!r} -> {line.selected_variant_id} {line.name!r}")

    def rate(n: int) -> str:
        return f"{n} ({100.0 * n / total:.2f}%)" if total else f"{n}"

    print(f"Tong san pham do: {total}")
    for k in ("correct", "correct_ambiguous", "wrong", "none"):
        print(f"{k}: {rate(tot[k])}")
    good = tot["correct"] + tot["correct_ambiguous"]
    wrong_pct = 100.0 * tot["wrong"] / total if total else 0.0
    good_pct = 100.0 * good / total if total else 0.0
    print(f"correct+correct_ambiguous: {good_pct:.2f}% (muc tieu >= 95%) | wrong: {wrong_pct:.2f}% (muc tieu < 1%)")
    print(f"none theo nguyen nhan: {none_why} (MAX_CANDIDATE_LINES={shop_match.MAX_CANDIDATE_LINES})")
    print(f"ambiguous do cong thuc trung: {ambiguous_identical}")
    if wrong_examples:
        print("Vi du wrong (toi da 20):")
        print("\n".join(wrong_examples))
    print("Cap dong cung INCI (toi da 30):")
    shown = 0
    for (b, _), lines in by_sig.items():
        if len(lines) > 1 and shown < 30:
            print("  [" + b + "] " + " | ".join(lines.values()))
            shown += 1
    print(f"So nhom INCI trung giua cac dong: {sum(1 for v in by_sig.values() if len(v) > 1)}")


if __name__ == "__main__":
    main()
