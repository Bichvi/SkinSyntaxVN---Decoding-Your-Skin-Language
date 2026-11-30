"""Build the full Atlas evidence export and update both review packets from their released row order."""
import argparse
import csv
import re
from html.parser import HTMLParser
from pathlib import Path

from common import ATLAS, FORMS, RAW, STUDY, observations, pool, read_csv, read_json, sha, write_json
from review_sheet import xlsx_review

MISSING = "Thiếu dữ liệu nguồn"
FIELDS = (
    ("ten_san_pham", "Tên sản phẩm"),
    ("dung_tich", "Dung tích"),
    ("loai_da", "Loại da"),
    ("loai_san_pham", "Nhóm danh mục"),
    ("thuong_hieu", "Tên thương hiệu"),
    ("xuat_xu_thuong_hieu", "Xuất xứ thương hiệu"),
    ("noi_san_xuat", "Tên nơi sản xuất"),
    ("gia_ban", "Giá lưu trong snapshot"),
    ("thanh_phan_day_du", "INCI đầy đủ"),
    ("thanh_phan_chinh", "Thành phần chính"),
    ("mo_ta", "Mô tả đầy đủ"),
    ("danh_muc_day_du", "Đường dẫn danh mục · tham khảo"),
    ("hdsd", "Hướng dẫn sử dụng · tham khảo"),
    ("ma_noi_san_xuat", "Mã nơi sản xuất · chưa ánh xạ tên"),
    ("so_luong_ton_kho", "Tồn kho tại lúc xuất · tham khảo"),
)
NAMES = (("Lâm Nguyễn Mỹ Ngọc", "Ngoc"), ("Vũ Bích Vi", "Vi"))


class ProductText(HTMLParser):
    """Strip formatting and script/style blocks while retaining all visible text."""

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.parts = []
        self.hidden = False

    def handle_starttag(self, tag, attrs):
        if tag in {"script", "style"}:
            self.hidden = True
        if tag in {"p", "br", "div", "li", "ul", "tr", "td", "h1", "h2", "h3", "h4"}:
            self.parts.append(" ")

    def handle_endtag(self, tag):
        if tag in {"script", "style"}:
            self.hidden = False
        if tag in {"p", "div", "li", "ul", "tr", "td", "h1", "h2", "h3", "h4"}:
            self.parts.append(" ")

    def handle_data(self, data):
        if not self.hidden:
            self.parts.append(data)


def plain(value):
    literal = "" if value is None else str(value)
    parser = ProductText()
    parser.feed(literal)
    parser.close()
    normalized = " ".join("".join(parser.parts).split())
    if normalized.casefold() in {"", "-", "—", "unknown", "null", "none", "nan", "n/a", "chưa rõ"}:
        return MISSING
    return re.sub(r"[\x00-\x08\x0b\x0c\x0e-\x1f]", " ", normalized)


def source_products():
    manifest = read_json(ATLAS / "snapshot_manifest.json")
    raw_path = STUDY / manifest["source_file"]
    catalog_path = ATLAS / "catalog.csv"
    if sha(raw_path) != manifest["source_sha256"] or sha(catalog_path) != manifest["normalized_catalog_sha256"]:
        raise ValueError("Atlas source or benchmark projection changed")
    raw = {doc["ma_san_pham"]["$numberLong"]: doc for doc in read_json(raw_path)}
    catalog = {doc["ma_san_pham"]: doc for doc in read_csv(catalog_path)}
    if set(raw) != set(catalog) or len(catalog) != 2853:
        raise ValueError("Expected 2,853 matching SKU")
    return {sku: {key: plain(item.get(key, raw[sku].get(key))) for key, _ in FIELDS}
            for sku, item in catalog.items()}


def chunks(value, width=440):
    while len(value) > width:
        limit = value.rfind(" ", 0, width + 1)
        end = limit + 1 if limit > 0 else width
        yield value[:end]
        value = value[end:]
    yield value


def evidence_table(skus, products):
    rows = []
    locations = {}
    for sku in sorted(skus, key=int):
        locations[sku] = len(rows) + 2
        for key, label in FIELDS:
            pieces = list(chunks(products[sku][key]))
            for index, piece in enumerate(pieces, 1):
                rows.append([sku, label, f"{index}/{len(pieces)}" if len(pieces) > 1 else "", piece])
    return rows, locations


def reviewers(expected, questions, products):
    records = []
    for name, suffix in NAMES:
        path = FORMS / f"Phieu_{suffix}.xlsx"
        original = [r for _, r in xlsx_review(path)]
        if len(original) != len(expected) or {(r["question_id"], r["sku"]) for r in original} != expected:
            raise ValueError(f"{path.name}: pair keys differ from the frozen pool")
        if any(r["grade"].strip() or r.get("notes", "").strip() for r in original):
            raise ValueError(f"{path.name}: found existing annotations, preserve the submission separately")
        skus = {r["sku"] for r in original}
        evidence, locations = evidence_table(skus, products)
        rows = []
        for record in original:
            qid, sku = record["question_id"], record["sku"]
            if record["Câu hỏi"] != questions[qid]:
                raise ValueError(f"{path.name}: question changed for {qid}")
            item = products[sku]
            details = "\n".join([f"Dung tích · {item['dung_tich']}", f"Loại da · {item['loai_da']}",
                                 f"Nhóm · {item['loai_san_pham']}"])
            destination = locations[sku]
            rows.append([qid, questions[qid], sku, item["ten_san_pham"], None, None, details,
                         f"A{destination}", f"Snapshot Atlas · SKU {sku}"])
        records.append(dict(name=name, file=f"Phieu_{suffix}_Day_Du.xlsx", rows=rows, evidence=evidence,
                            original_sha256=sha(path), embedded_skus=len(skus)))
    return records


def safe_excel(value):
    if value and value[0] in "=+-@\t\r":
        return "'" + value
    return value


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("bridge", type=Path)
    parser.add_argument("--catalog-output", type=Path, required=True)
    args = parser.parse_args()
    products = source_products()
    questions = {q["question_id"]: q["question"] for q in read_csv(ATLAS / "evaluation_questions.csv")}
    expected = {(qid, doc.removeprefix("product_")) for qid, ids in pool(observations()).items() for doc in ids}
    manifest = read_json(FORMS / "pool_manifest.json")
    if manifest["raw_sha256"] != sha(RAW / "observations.jsonl") or len(expected) != manifest["pair_count"]:
        raise ValueError("Frozen pool differs from the issued manifest")
    packet = reviewers(expected, questions, products)
    with args.catalog_output.open("x", encoding="utf-8-sig", newline="") as file:
        writer = csv.writer(file)
        writer.writerow(["sku", *(label for _, label in FIELDS), "Nguồn cố định"])
        for sku, item in products.items():
            writer.writerow([sku, *(safe_excel(item[key]) for key, _ in FIELDS), f"Atlas snapshot · SKU {sku}"])
    write_json(args.bridge, dict(reviewers=packet, products=len(products), pair_count=len(expected)))
    print(f"{len(products)} Atlas SKU, {len(expected)} pairs, {packet[0]['embedded_skus']} distinct SKU in each workbook.")


if __name__ == "__main__":
    main()
