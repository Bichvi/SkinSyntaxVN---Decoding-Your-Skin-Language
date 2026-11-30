"""Blind human rating sheet. Usage:
  python human_sheet.py make
  python human_sheet.py analyze <filled_csv> [<filled_csv> ...]
"""
import csv
import json
import random
import statistics
import sys
from datetime import datetime, timezone
from itertools import combinations
from pathlib import Path

HERE = Path(__file__).resolve().parent
HUMAN = HERE / "human"
SEED = 20261126
N_PRODUCTS = 10
CRIT = [("chinh_xac", "Chính xác"), ("tu_nhien", "Tự nhiên"), ("hap_dan", "Hấp dẫn"), ("tuan_thu", "Tuân thủ")]
COLS = (["stt", "ma_phieu", "ten_san_pham", "kich_ban_P", "kich_ban_Q"]
        + [f"P_{k}" for k, _ in CRIT] + [f"Q_{k}" for k, _ in CRIT] + ["ban_thich_hon", "ghi_chu"])
ARM_LABEL = {"A_single": "A: Một LLM (single-agent)", "B2_council": "B2: Script Council (multi-agent)"}

GUIDE = """# Hướng dẫn chấm kịch bản video giới thiệu sản phẩm

Cảm ơn bạn đã tham gia chấm. Mỗi dòng trong file `rating_sheet.csv` là một sản phẩm kèm hai kịch bản **P** và **Q**.
Hai kịch bản được sắp xếp ngẫu nhiên. **Không cần và không nên đoán** kịch bản nào do hệ thống nào tạo ra;
hãy chấm chỉ dựa trên nội dung.

## Cách làm

1. Mở `rating_sheet.csv` bằng Excel (file UTF-8, hiển thị đúng tiếng Việt). Điền trực tiếp vào các cột điểm.
2. Với mỗi sản phẩm, đọc cả hai kịch bản (cột `kich_ban_P`, `kich_ban_Q`) rồi chấm từng kịch bản theo 4 tiêu chí.
3. Chọn bản bạn thích hơn ở cột `ban_thich_hon`: gõ `P`, `Q` hoặc `Hoa` (hai bản ngang nhau).
4. Cột `ghi_chu` là tùy chọn. Lưu file (giữ định dạng CSV) và gửi lại. Chấm độc lập, không trao đổi với người chấm khác.

## Thang điểm 1–5 (số nguyên)

1 = rất kém, 2 = kém, 3 = chấp nhận được, 4 = tốt, 5 = rất tốt.

## 4 tiêu chí

- **Chính xác (`*_chinh_xac`)**: thông tin về sản phẩm (tên, thành phần, công dụng, cách dùng, giá) đúng với thực tế
  sản phẩm và không bịa thêm. Sai hoặc bịa càng nhiều thì điểm càng thấp.
- **Tự nhiên (`*_tu_nhien`)**: văn nói tiếng Việt trôi chảy, như một người đang trò chuyện, không máy móc, không lặp ý.
- **Hấp dẫn (`*_hap_dan`)**: mở đầu thu hút, có mạch (vấn đề, giải pháp, lợi ích, lời kêu gọi), khiến người xem muốn xem tiếp.
- **Tuân thủ (`*_tuan_thu`)**: an toàn quảng cáo mỹ phẩm: không hứa hẹn chữa bệnh, không cam kết kết quả tuyệt đối,
  không tạo khan hiếm giả, không so sánh hay công kích thương hiệu khác.

## Lưu ý

- Mỗi kịch bản dài khoảng 90–150 giây khi đọc. Hãy đọc kỹ cả hai trước khi chấm.
- Không bỏ trống ô điểm. Chỉ dùng số nguyên từ 1 đến 5.
"""


def read_inputs():
    d = json.loads((HERE / "inputs.json").read_text(encoding="utf-8"))
    return d["items"]


def build_key_and_rows(items, rng, raw_text):
    """items: list of {pid, snapshot{name}}. raw_text(pid, arm) -> str. Returns (rows, key)."""
    chosen = list(items[:N_PRODUCTS])
    rng.shuffle(chosen)
    rows, key = [], {}
    for i, it in enumerate(chosen, 1):
        code = f"SP{i:02d}"
        arms = ["A_single", "B2_council"]
        rng.shuffle(arms)
        p_arm, q_arm = arms
        key[code] = {"P": p_arm, "Q": q_arm, "pid": str(it["pid"])}
        row = {c: "" for c in COLS}
        row.update({"stt": i, "ma_phieu": code, "ten_san_pham": it["snapshot"].get("name", ""),
                    "kich_ban_P": raw_text(it["pid"], p_arm), "kich_ban_Q": raw_text(it["pid"], q_arm)})
        rows.append(row)
    return rows, key


def make():
    items = read_inputs()

    def raw_text(pid, arm):
        return (HERE / "raw" / str(pid) / f"{arm}.md").read_text(encoding="utf-8").strip()

    rows, key = build_key_and_rows(items, random.Random(SEED), raw_text)
    HUMAN.mkdir(exist_ok=True)
    with open(HUMAN / "rating_sheet.csv", "w", encoding="utf-8-sig", newline="") as f:
        w = csv.DictWriter(f, fieldnames=COLS)
        w.writeheader()
        w.writerows(rows)
    (HUMAN / "rating_key.json").write_text(json.dumps(key, ensure_ascii=False, indent=2), encoding="utf-8")
    (HUMAN / "HUONG_DAN_CHAM.md").write_text(GUIDE, encoding="utf-8")
    print(f"wrote {len(rows)} rows to human/rating_sheet.csv, rating_key.json, HUONG_DAN_CHAM.md")


# ---------- analysis (pure helpers) ----------
def _score(v):
    try:
        x = float(str(v).strip().replace(",", "."))
    except (ValueError, TypeError):
        return None
    return x if 1 <= x <= 5 else None


def decode_preference(pref, mapping):
    """pref in P/Q/Hoa (case/accents tolerant) -> arm name | 'tie' | None."""
    p = (pref or "").strip().lower()
    if p == "p":
        return mapping["P"]
    if p == "q":
        return mapping["Q"]
    if p in ("hoa", "hòa", "tie", "="):
        return "tie"
    return None


def decode_rater(rows, key):
    """rows: dict rows of one filled sheet -> {code: {'scores': {arm: {crit: val}}, 'pref': arm|'tie'|None}}."""
    out = {}
    for r in rows:
        code = (r.get("ma_phieu") or "").strip()
        if code not in key:
            continue
        m = key[code]
        scores = {m["P"]: {}, m["Q"]: {}}
        for side in ("P", "Q"):
            for k, _ in CRIT:
                v = _score(r.get(f"{side}_{k}"))
                if v is not None:
                    scores[m[side]][k] = v
        out[code] = {"scores": scores, "pref": decode_preference(r.get("ban_thich_hon"), m)}
    return out


def agreement(raters):
    """raters: list of decoded dicts. Pairwise share of agreeing choices over items both rated."""
    res = []
    for (i, a), (j, b) in combinations(enumerate(raters, 1), 2):
        both = [c for c in a if c in b and a[c]["pref"] and b[c]["pref"]]
        agree = sum(1 for c in both if a[c]["pref"] == b[c]["pref"])
        res.append({"pair": f"{i}-{j}", "n": len(both), "agree": agree,
                    "rate": (agree / len(both)) if both else None})
    return res


def analyze(paths):
    key = json.loads((HUMAN / "rating_key.json").read_text(encoding="utf-8"))
    raters = []
    for p in paths:
        with open(p, encoding="utf-8-sig", newline="") as f:
            raters.append(decode_rater(list(csv.DictReader(f)), key))
    arms = ["A_single", "B2_council"]
    L = ["# Kết quả đánh giá của người chấm (mù)", "",
         f"Sinh lúc: {datetime.now(timezone.utc).isoformat(timespec='seconds')} (UTC). "
         f"Số người chấm: {len(raters)}. Số sản phẩm mỗi phiếu: {len(key)}.", ""]
    body = []
    for k, lab in CRIT:
        row = [lab]
        for arm in arms:
            vals = [d["scores"][arm][k] for r in raters for d in r.values() if k in d["scores"].get(arm, {})]
            row.append("chưa có dữ liệu" if not vals else
                       f"{statistics.mean(vals):.2f} ± {(statistics.stdev(vals) if len(vals) > 1 else 0):.2f} (n={len(vals)})")
        body.append(row)
    L += ["## Điểm trung bình theo nhánh (thang 1–5, cao hơn tốt hơn)", "",
          "| Tiêu chí | " + " | ".join(ARM_LABEL[a] for a in arms) + " |", "|---|---|---|"]
    L += ["| " + " | ".join(r) + " |" for r in body]
    cnt = {"A_single": 0, "B2_council": 0, "tie": 0}
    for r in raters:
        for d in r.values():
            if d["pref"] in cnt:
                cnt[d["pref"]] += 1
    tot = sum(cnt.values())
    L += ["", "## Bản được chọn thích hơn", "", f"Tổng số lượt chọn hợp lệ: {tot}", "",
          "| Lựa chọn | Số lượt | Tỉ lệ |", "|---|---|---|"]
    for k, lab in (("A_single", ARM_LABEL["A_single"]), ("B2_council", ARM_LABEL["B2_council"]), ("tie", "Hòa")):
        L.append(f"| {lab} | {cnt[k]} | {(100 * cnt[k] / tot):.1f}% |" if tot else f"| {lab} | 0 | chưa có dữ liệu |")
    L += ["", "## Mức đồng thuận giữa người chấm (tỉ lệ đồng ý về bản được chọn)", ""]
    ag = agreement(raters)
    if not ag:
        L.append("Cần ít nhất 2 người chấm để tính đồng thuận.")
    else:
        L += ["| Cặp người chấm | n sản phẩm chung | Số lần đồng ý | Tỉ lệ đồng ý |", "|---|---|---|---|"]
        for a in ag:
            L.append(f"| {a['pair']} | {a['n']} | {a['agree']} | "
                     + ("chưa có dữ liệu" if a["rate"] is None else f"{a['rate'] * 100:.1f}%") + " |")
    HUMAN.mkdir(exist_ok=True)
    (HUMAN / "HUMAN_RESULTS.md").write_text("\n".join(L) + "\n", encoding="utf-8")
    print("wrote human/HUMAN_RESULTS.md")


def main(argv):
    if len(argv) >= 2 and argv[1] == "make":
        make()
    elif len(argv) >= 3 and argv[1] == "analyze":
        analyze(argv[2:])
    else:
        print(__doc__)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
