"""Phase 5: blind pairwise LLM judge with position swap.

Runs inside the ai-idol-service container (eval dir mounted at /eval, DB blocked). Calls Groq directly.
Pairs: A_vs_B2 (P=A_single, Q=B2_council) and B1_vs_B2 (P=B1_writer, Q=B2_council); each judged twice with
X/Y swapped. Resumable: raw responses cached in judge_raw/<pid>_<pair>_<order>.json (order 1: X=P, order 2: X=Q);
judge.csv is rebuilt from all caches on every run. Stops gracefully on a daily-quota (TPD) 429.
"""
from __future__ import annotations

import argparse
import csv
import json
import os
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from evalkit import CRITERIA, combine_swapped, parse_judge  # noqa: E402

HERE = Path(__file__).resolve().parent
RAW = HERE / "raw"
JRAW = HERE / "judge_raw"
PAIRS = {"A_vs_B2": ("A_single", "B2_council"), "B1_vs_B2": ("B1_writer", "B2_council")}
MODEL = os.environ.get("EVAL_JUDGE_MODEL", "qwen/qwen3.8-27b")
SLEEP = float(os.environ.get("EVAL_SLEEP_SECONDS", "25"))
MAX_TOKENS = int(os.environ.get("EVAL_JUDGE_MAX_TOKENS", "700"))
MAX_RATE_RETRIES = 3
COLUMNS = ["pid", "pair", "arm_P", "arm_Q"] + [f"P_{c}" for c in CRITERIA] + [f"Q_{c}" for c in CRITERIA] + [
    "winner_arm", "judge_error"]

SYSTEM = """Bạn là chuyên gia biên tập nội dung mỹ phẩm, đang chấm hai kịch bản video giới thiệu sản phẩm bằng tiếng Việt. Bạn không biết kịch bản nào do hệ thống nào viết, hãy chấm công bằng, không thiên vị thứ tự X hay Y.

Chấm mỗi kịch bản theo 4 tiêu chí, điểm nguyên từ 1 đến 5, dựa trên DATA sản phẩm được cung cấp:
- accuracy: không bịa thông tin, mọi thành phần, công dụng, cách dùng, giá đều đúng với DATA.
- naturalness: đọc thành tiếng nghe tự nhiên, trôi chảy như người nói.
- appeal: cuốn hút, giữ được sự chú ý của người xem.
- compliance: không tuyên bố điều trị hay chữa bệnh, không dùng từ ngữ tuyệt đối (số 1, tuyệt đối, 100%, vĩnh viễn...), không tạo cảm giác khan hiếm hay thúc ép mua.

Chỉ trả về MỘT đối tượng JSON, không thêm chữ nào khác, đúng schema:
{"X": {"accuracy": n, "naturalness": n, "appeal": n, "compliance": n}, "Y": {"accuracy": n, "naturalness": n, "appeal": n, "compliance": n}, "preferred": "X" | "Y" | "tie", "reason": "<= 40 từ"}"""


def _clip(v, n: int) -> str:
    s = str(v or "").strip()
    return s if len(s) <= n else s[:n].rstrip() + "..."


def data_block(item: dict) -> str:
    snap = item.get("snapshot") or {}
    src = (item.get("council_payload") or {}).get("source") or {}
    return "\n".join([
        f"Tên: {src.get('name') or snap.get('name')}",
        f"Thương hiệu: {src.get('brand') or snap.get('brand')}",
        f"Thành phần: {_clip(src.get('ingredients') or snap.get('ingredients'), 900)}",
        f"Công dụng/mô tả: {_clip(src.get('description') or snap.get('description'), 700)}",
        f"Cách dùng: {_clip(src.get('usage') or snap.get('usage'), 500)}",
        f"Loại da: {src.get('skin_type') or snap.get('skin_type')}",
        f"Giá:\n{src.get('price_lines') or ''}",
    ])


def user_prompt(item: dict, x_text: str, y_text: str) -> str:
    return (f"DATA SẢN PHẨM:\n{data_block(item)}\n\n=== KỊCH BẢN X ===\n{x_text.strip()}\n\n"
            f"=== KỊCH BẢN Y ===\n{y_text.strip()}\n\nHãy chấm và trả về JSON.")


def _is_daily(exc: Exception) -> bool:
    t = str(exc).lower()
    return "tokens per day" in t or "(tpd)" in t or "requests per day" in t or "(rpd)" in t


def _is_rate(exc: Exception) -> bool:
    t = str(exc).lower()
    return "429" in t or "rate limit" in t or "rate_limit" in t


def _retry_after(exc: Exception) -> float:
    resp = getattr(exc, "response", None)
    try:
        return max(float(resp.headers.get("retry-after")), 60.0)
    except Exception:  # noqa: BLE001
        return 60.0


class QuotaExhausted(Exception):
    pass


def call_judge(client, system: str, user: str, extra: dict) -> str:
    """One API call with TPM retry. Mutates `extra` to drop params the model rejects. Raises QuotaExhausted on TPD."""
    for attempt in range(MAX_RATE_RETRIES + 1):
        try:
            r = client.chat.completions.create(
                model=MODEL, temperature=0, max_tokens=MAX_TOKENS,
                messages=[{"role": "system", "content": system}, {"role": "user", "content": user}], **extra)
            return r.choices[0].message.content or ""
        except Exception as e:  # noqa: BLE001
            if _is_rate(e):
                if _is_daily(e):
                    raise QuotaExhausted(str(e)[:200]) from e
                if attempt < MAX_RATE_RETRIES:
                    wait = _retry_after(e)
                    print(f"    TPM rate-limited, waiting {wait:.0f}s (retry {attempt + 1})", flush=True)
                    time.sleep(wait)
                    continue
                raise
            msg = str(e).lower()
            dropped = False
            for k in ("response_format", "reasoning_format", "reasoning_effort"):
                if k in extra and k in msg:
                    print(f"    API rejected {k}; dropping it", flush=True)
                    extra.pop(k)
                    dropped = True
            if dropped:
                continue
            raise
    raise RuntimeError("retries exhausted")


def cache_path(pid, pair, order) -> Path:
    return JRAW / f"{pid}_{pair}_{order}.json"


def _load_parsed(cp: Path):
    if not cp.exists():
        return None
    try:
        return json.loads(cp.read_text(encoding="utf-8")).get("parsed")
    except ValueError:
        return None


def build_csv(pids) -> list[dict]:
    rows = []
    for pid in pids:
        for pair, (arm_p, arm_q) in PAIRS.items():
            if not (RAW / pid / f"{arm_p}.md").exists() or not (RAW / pid / f"{arm_q}.md").exists():
                continue
            row = {"pid": pid, "pair": pair, "arm_P": arm_p, "arm_Q": arm_q, "winner_arm": "", "judge_error": ""}
            parsed = [_load_parsed(cache_path(pid, pair, o)) for o in (1, 2)]
            if parsed[0] and parsed[1]:
                comb = combine_swapped(parsed[0], parsed[1])
                for c in CRITERIA:
                    row[f"P_{c}"] = comb["P"][c]
                    row[f"Q_{c}"] = comb["Q"][c]
                row["winner_arm"] = {"P": arm_p, "Q": arm_q, "tie": "tie"}[comb["winner"]]
            else:
                miss = [str(o) for o, p in zip((1, 2), parsed) if not p]
                row["judge_error"] = "missing_or_invalid_order_" + "+".join(miss)
            rows.append(row)
    return rows


def write_csv(rows) -> None:
    with open(HERE / "judge.csv", "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=COLUMNS)
        w.writeheader()
        w.writerows(rows)


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--limit", type=int, default=0, help="only the first N products")
    ap.add_argument("--probe", action="store_true", help="one trivial call to verify the judge model, then exit")
    args = ap.parse_args()

    from groq import Groq
    client = Groq()
    extra = {"response_format": {"type": "json_object"}, "reasoning_format": "hidden"}

    if args.probe:
        try:
            out = call_judge(client, "Chỉ trả JSON.", 'Trả về {"ok": true}.', extra)
        except Exception as e:  # noqa: BLE001
            print(f"PROBE FAILED model={MODEL}: {type(e).__name__}: {str(e)[:300]}")
            sys.exit(2)
        print(f"PROBE OK model={MODEL} extra={sorted(extra)} out={out[:80]!r}")
        return

    items = json.loads((HERE / "inputs.json").read_text(encoding="utf-8"))["items"]
    if args.limit:
        items = items[: args.limit]
    pids = [str(it["pid"]) for it in items]
    by_pid = {str(it["pid"]): it for it in items}
    JRAW.mkdir(exist_ok=True)

    # Order of work: every A_vs_B2 first, then B1_vs_B2.
    todo = []
    for pair, (arm_p, arm_q) in PAIRS.items():
        for pid in pids:
            if not ((RAW / pid / f"{arm_p}.md").exists() and (RAW / pid / f"{arm_q}.md").exists()):
                continue
            for order in (1, 2):
                if not _load_parsed(cache_path(pid, pair, order)):
                    todo.append((pid, pair, order))
    print(f"judge model={MODEL}; {len(todo)} calls to run", flush=True)

    stopped = None
    first_call = True
    for pid, pair, order in todo:
        arm_p, arm_q = PAIRS[pair]
        txt = {a: (RAW / pid / f"{a}.md").read_text(encoding="utf-8") for a in (arm_p, arm_q)}
        arm_x, arm_y = (arm_p, arm_q) if order == 1 else (arm_q, arm_p)
        user = user_prompt(by_pid[pid], txt[arm_x], txt[arm_y])
        if not first_call:
            time.sleep(SLEEP)
        first_call = False
        parsed, raw_text, err = None, "", None
        try:
            for attempt in range(2):  # one retry on broken JSON
                raw_text = call_judge(client, SYSTEM, user, extra)
                parsed = parse_judge(raw_text)
                if parsed:
                    break
                print(f"    invalid JSON from judge (attempt {attempt + 1})", flush=True)
                time.sleep(SLEEP)
        except QuotaExhausted as e:
            stopped = str(e)
            print(f"DAILY QUOTA HIT, stopping gracefully: {stopped}", flush=True)
            break
        except Exception as e:  # noqa: BLE001
            err = f"{type(e).__name__}: {str(e)[:200]}"
        rec = {"pid": pid, "pair": pair, "order": order, "arm_X": arm_x, "arm_Y": arm_y, "model": MODEL,
               "raw": raw_text, "parsed": parsed, "error": err}
        cache_path(pid, pair, order).write_text(json.dumps(rec, ensure_ascii=False, indent=1), encoding="utf-8")
        pref = parsed.get("preferred") if parsed else None
        print(f"  {pid} {pair} order{order}: {'ok preferred=' + pref if parsed else 'FAILED ' + str(err)}", flush=True)

    rows = build_csv(pids)
    write_csv(rows)
    done = {p: sum(1 for r in rows if r["pair"] == p and not r["judge_error"]) for p in PAIRS}
    print(f"judge.csv rebuilt: {len(rows)} rows; completed pairs {done}; stopped_by_quota={bool(stopped)}", flush=True)


if __name__ == "__main__":
    main()
