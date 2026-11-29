"""Verify the revised packet order, complete evidence, and internal Excel links."""
import argparse
import csv
from pathlib import Path

from common import FORMS, RAW, read_json, sha
from prepare_full_evidence import FIELDS, safe_excel, source_products
from review_sheet import X, workbook_sheet, xlsx_review


def verify_workbook(path, reviewer):
    expected_order = [tuple(row[i] for i in (0, 2, 1)) for row in reviewer["rows"]]
    original = FORMS / reviewer["file"].replace("_Day_Du", "")
    if sha(original) != reviewer["original_sha256"]:
        raise ValueError(f"{original.name}: original workbook hash changed")
    actual = xlsx_review(path)
    order = [(row["question_id"], row["sku"], row["Câu hỏi"]) for _, row in actual]
    if order != expected_order or any(row["grade"] or row["notes"] for _, row in actual):
        raise ValueError(f"{path.name}: order changed or grading cells populated")
    sheet, _ = workbook_sheet(path, "Chấm")
    _, evidence = workbook_sheet(path, "Bằng chứng")
    evidence_sku = {}
    values = []
    for index, cells in evidence[1:]:
        row = [cells.get(col, ("", None))[0] for col in "ABCD"]
        values.append(row)
        evidence_sku[f"A{index}"] = row[0]
    expected_evidence = [
        ["'" + value if value.startswith("=") else value for value in row] for row in reviewer["evidence"]
    ]
    if values != expected_evidence:
        raise ValueError(f"{path.name}: evidence missing or changed")
    links = {item.attrib["ref"]: item.attrib["location"]
             for item in sheet.findall(f"./{{{X}}}hyperlinks/{{{X}}}hyperlink")}
    if len(links) != len(expected_order):
        raise ValueError(f"{path.name}: missing evidence hyperlinks")
    for (index, row), expected in zip(actual, reviewer["rows"], strict=True):
        address = expected[7]
        if links.get(f"H{index}") != f"'Bằng chứng'!{address}" or evidence_sku[address] != row["sku"]:
            raise ValueError(f"{path.name}: wrong evidence destination for row {index}")
    print(f"{path.name}: {len(order)} blank-grade rows in original order; "
          f"{reviewer['embedded_skus']} SKU and {len(values)} complete evidence lines")


def verify_catalog(path):
    products = source_products()
    with path.open(encoding="utf-8-sig", newline="") as file:
        rows = list(csv.DictReader(file))
    if len(rows) != len(products) or {row["sku"] for row in rows} != set(products):
        raise ValueError("Evidence CSV does not contain exactly the Atlas SKU")
    for row in rows:
        sku = row["sku"]
        if any(row[label] != safe_excel(products[sku][key]) for key, label in FIELDS):
            raise ValueError(f"Evidence CSV data changed for SKU {sku}")
    print(f"{len(rows)} SKU with complete selected source fields in {path.name}")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("bridge", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    for reviewer in read_json(args.bridge)["reviewers"]:
        verify_workbook(args.output / reviewer["file"], reviewer)
    verify_catalog(args.output / "Bang_chung_Atlas_2853.csv")
    verified = read_json(FORMS.parent / "audit/audit_evidence.json")["raw_sha256"]
    if {path.name: sha(path) for path in RAW.iterdir() if path.is_file()} != verified:
        raise ValueError("Benchmark raw hashes differ from the audited run")
    print("Baseline raw SHA-256 unchanged")


if __name__ == "__main__":
    main()
