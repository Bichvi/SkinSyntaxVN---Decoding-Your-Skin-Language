"""Check one XLSX/CSV for missing grades, invalid keys, or invalid point values."""
import argparse
import csv
from collections import Counter
from pathlib import Path

from common import ATLAS, RAW, observations, pool, read_csv, read_json, sha
from question_scope import ABSTENTION_QIDS
from review_sheet import read_review_sheet

COLS = ("row", "question_id", "sku", "status", "assessment_scope")


def check(path):
    manifest = read_json(RAW / "manifest.json")
    question_file = ATLAS / "evaluation_questions.csv"
    expected_query_sha = next(value for key, value in manifest["hashes"].items()
                              if key.endswith("/atlas_snapshot/evaluation_questions.csv"))
    if sha(question_file) != expected_query_sha:
        raise ValueError("Frozen question file changed")
    questions = {row["question_id"]: row["question"] for row in read_csv(question_file)}
    expected = {(qid, doc.removeprefix("product_")) for qid, docs in pool(observations()).items() for doc in docs}
    used = set()
    problems = []
    for index, row in read_review_sheet(path):
        qid, sku = row["question_id"], row["sku"]
        key = qid, sku
        value = (row["grade"] or "").strip()
        question = row.get("Câu hỏi")
        if key in used:
            status = "duplicate_pair"
        elif key not in expected:
            status = "unknown_pair"
        elif question is not None and question != questions[qid]:
            status = "edited_question"
        elif not value:
            notes = (row.get("notes") or "").casefold()
            status = "pending_source" if "thiếu dữ liệu nguồn" in notes else "blank_grade"
        elif value not in {"0", "1", "2"}:
            status = "invalid_grade"
        else:
            status = None
        used.add(key)
        if status:
            problems.append(dict(row=index, question_id=qid, sku=sku, status=status,
                                 assessment_scope="abstention" if qid in ABSTENTION_QIDS else "ranking"))
    for qid, sku in sorted(expected - used):
        problems.append(dict(row="", question_id=qid, sku=sku, status="missing_pair",
                             assessment_scope="abstention" if qid in ABSTENTION_QIDS else "ranking"))
    return len(expected), problems


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("file", type=Path)
    parser.add_argument("--report", type=Path)
    args = parser.parse_args()
    n, issues = check(args.file)
    counts = Counter((r["assessment_scope"], r["status"]) for r in issues)
    print(f"Expected pairs: {n}; rows or pairs needing attention: {len(issues)}")
    for (scope, status), count in sorted(counts.items()):
        print(f"{scope}: {status}: {count}")
    if args.report:
        with args.report.open("x", encoding="utf-8-sig", newline="") as file:
            writer = csv.DictWriter(file, fieldnames=COLS)
            writer.writeheader()
            writer.writerows(issues)
    else:
        for row in issues[:12]:
            print(row["row"], row["question_id"], row["sku"], row["status"])
    if any(r["status"] not in {"pending_source", "blank_grade"} for r in issues):
        return 1
    return 2 if issues else 0


if __name__ == "__main__":
    raise SystemExit(main())
