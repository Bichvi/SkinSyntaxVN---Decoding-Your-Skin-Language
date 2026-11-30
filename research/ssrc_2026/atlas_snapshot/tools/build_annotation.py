"""Generate neutral catalog excerpts and two independently ordered review sheets."""
import argparse
import html
import random
import re
from collections import Counter
from pathlib import Path

from common import ATLAS, RAW, observations, pool, read_csv, sha, write_json

STOP = set("những được trong theo danh mục sản phẩm chai nước bảng thành phần muốn giúp ghi nào của không cho có một hai cần xem".split())


def plain(text):
    return " ".join(re.sub(r"<[^>]+>", " ", html.unescape(text)).split())


def excerpt(value, tokens, length):
    text = plain(value)
    if not text:
        return "—"
    starts = [match.start() for match in re.finditer(r"\w+", text.lower()) if match.group() in tokens]
    start = max(0, (starts[0] if starts else 0) - 30)
    if len(text) <= length:
        return text
    start = min(start, len(text) - length)
    return ("…" if start else "") + text[start:start + length] + ("…" if start + length < len(text) else "")


def build():
    queries = {q["question_id"]: q["question"] for q in read_csv(ATLAS / "evaluation_questions.csv")}
    catalog = {p["ma_san_pham"]: p for p in read_csv(ATLAS / "catalog.csv")}
    pairs = pool(observations())
    data = {}
    for qid, ids in sorted(pairs.items()):
        question = queries[qid]
        tokens = {s for s in re.findall(r"\w+", question.lower()) if len(s) > 2} - STOP
        rows = []
        for docid in sorted(ids):
            sku = docid.removeprefix("product_")
            item = catalog[sku]
            attrs = "\n".join(f"{name} · {plain(item[key]) or '—'}" for name, key in (
                ("Nhóm", "loai_san_pham"), ("Loại da", "loai_da"), ("Dung tích", "dung_tich")))
            quote = "\n".join(f"{name} · {excerpt(item[key], tokens, size)}" for name, key, size in (
                ("Mô tả", "mo_ta", 185), ("Thành phần chính", "thanh_phan_chinh", 120),
                ("INCI", "thanh_phan_day_du", 170)))
            rows.append([qid, question, sku, item["ten_san_pham"], attrs, quote,
                         f"catalog.csv · SKU {sku}", None, None])
        data[qid] = rows
    manifest = dict(query_count=len(data), pair_count=sum(map(len, data.values())),
                    raw_sha256=sha(RAW / "observations.jsonl"),
                    catalog_sha256=sha(ATLAS / "catalog.csv"),
                    pairs_per_question=dict(Counter({qid: len(rows) for qid, rows in data.items()})))
    reviewers = []
    for name, seed, file in (("Lâm Nguyễn Mỹ Ngọc", 26111501, "Phieu_Ngoc.xlsx"),
                             ("Vũ Bích Vi", 26111502, "Phieu_Vi.xlsx")):
        rng = random.Random(seed)
        rows = []
        for items in data.values():
            shuffled = list(items)
            rng.shuffle(shuffled)
            rows.extend(shuffled)
        reviewers.append(dict(name=name, file=file, rows=rows))
    return dict(manifest=manifest, reviewers=reviewers)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    write_json(args.output, build())
