"""Prepare an allowlisted catalog snapshot and recheck candidate labels against it."""
import argparse
import csv
import json
import re
import unicodedata
from collections import Counter, defaultdict

from benchmark import CONFIG, FIELDS, ROOT, json_file, read_csv, sha

ATLAS = ROOT / "atlas_snapshot"
EXPORT = ROOT / "atlas_san_pham.json"
CATALOG = ATLAS / "catalog.csv"
FIELDS_OUT = ("ma_san_pham", *FIELDS, "gia_ban", "link_hinh_anh")


def normalized(value):
    return " ".join(unicodedata.normalize("NFC", value).casefold().split())


def field(doc, key):
    value = doc.get(key)
    if value is None:
        return ""
    if not isinstance(value, str):
        raise ValueError(f"Expected a string for catalog field {key}")
    return value.strip()


def product_id(doc):
    value = doc["ma_san_pham"]
    if isinstance(value, dict):
        if len(value) != 1 or not {"$numberLong", "$numberInt"}.intersection(value):
            raise ValueError("Unsupported Extended JSON product ID")
        value = next(iter(value.values()))
    result = str(value)
    if not re.fullmatch(r"[0-9]+", result):
        raise ValueError("Non-numeric product ID")
    return result


def product(doc):
    row = {key: field(doc, key) for key in FIELDS}
    row.update(ma_san_pham=product_id(doc), gia_ban=doc["gia_ban"], link_hinh_anh="")
    row["loai_san_pham"] = row["loai_san_pham"] or field(doc, "danh_muc_day_du").split("->")[-1].strip()
    row["thanh_phan_chinh"] = row["thanh_phan_chinh"] or field(doc, "thanh_phan")
    row["thanh_phan_day_du"] = row["thanh_phan_day_du"] or field(doc, "thanh_phan_full")
    if not row["ten_san_pham"] or type(row["gia_ban"]) not in (int, float):
        raise ValueError("Missing product name or invalid price")
    return row


def save_csv(path, columns, rows):
    with path.open("x", encoding="utf-8-sig", newline="") as file:
        writer = csv.DictWriter(file, fieldnames=columns)
        writer.writeheader()
        writer.writerows(rows)


def recheck(judgment, products):
    doc_id = judgment["doc_id"]
    row = products.get(doc_id)
    key = judgment["evidence_source"].rsplit(":", 1)[1]
    old = normalized(judgment["evidence_value"])
    value = normalized(row[key]) if row else ""
    if not row:
        return None, "sku_absent"
    if normalized(row["ten_san_pham"]) != normalized(judgment["product_name"]):
        return None, "sku_name_changed"
    if not value:
        return None, "missing_source_field"
    if key == "thanh_phan_day_du":
        match = re.search(r"(?<!\w)" + re.escape(old) + r"(?!\w)", value)
        if not match:
            return None, "ingredient_evidence_changed"
    elif value != old:
        return None, "field_value_changed"
    source = f"atlas_snapshot/catalog.csv#ma_san_pham={row['ma_san_pham']}:{key}"
    return dict(judgment, evidence_source=source), "retained"


def prepare():
    raw = json.loads(EXPORT.read_text(encoding="utf-8-sig"))
    if not isinstance(raw, list) or not raw or not all(isinstance(x, dict) for x in raw):
        raise ValueError("Expected a nonempty Atlas JSON array")
    rows = [product(doc) for doc in raw]
    products = {f"product_{row['ma_san_pham']}": row for row in rows}
    if len(products) != len(raw):
        raise ValueError("Duplicate Atlas product IDs")
    rows.sort(key=lambda row: int(row["ma_san_pham"]))
    atlas_questions = read_csv(ROOT / "evaluation_questions.csv")
    originals = read_csv(ROOT / "relevance_judgments.csv")
    kept = defaultdict(list)
    recheck_log = []
    prior_counts = Counter(j["question_id"] for j in originals)
    for judgment in originals:
        item, reason = recheck(judgment, products)
        qid = judgment["question_id"]
        recheck_log.append(dict(question_id=qid, doc_id=judgment["doc_id"], status=reason,
                                prior_source=judgment["evidence_source"],
                                atlas_source=item["evidence_source"] if item else ""))
        if item:
            kept[qid].append(item)
    judgments = []
    for question in atlas_questions:
        qid = question["question_id"]
        complete = bool(prior_counts[qid]) and len(kept[qid]) == prior_counts[qid]
        labels = kept[qid] if complete else []
        judgments.extend(labels)
        question.update(
            label_status="candidate_catalog_rule" if complete else "candidate_unjudged",
            candidate_doc_ids="|".join(j["doc_id"] for j in labels),
            reference_answer=" | ".join(f"{j['doc_id']}: {j['evidence_value']}" for j in labels),
            evidence_source=" | ".join(j["evidence_source"] for j in labels),
        )

    ATLAS.mkdir(exist_ok=False)
    (ATLAS / "configs").mkdir()
    save_csv(CATALOG, FIELDS_OUT, rows)
    save_csv(ATLAS / "evaluation_questions.csv", atlas_questions[0].keys(), atlas_questions)
    save_csv(ATLAS / "relevance_judgments.csv", originals[0].keys(), judgments)
    save_csv(ATLAS / "label_recheck.csv", recheck_log[0].keys(), recheck_log)
    json_file(ATLAS / "configs/benchmark.json", dict(CONFIG, expected_documents=len(rows)))
    json_file(ATLAS / "snapshot_manifest.json", dict(
        source_file=EXPORT.name, source_sha256=sha(EXPORT), normalized_catalog_sha256=sha(CATALOG),
        preparation_script_sha256=sha(__import__("pathlib").Path(__file__)),
        source_documents=len(raw), indexed_documents=len(rows),
        statuses=dict(Counter(doc.get("trang_thai", "missing") for doc in raw)),
        test_dataset_marked=sum(bool(doc.get("test_dataset")) for doc in raw),
        needs_verification_marked=sum(doc.get("needs_verification") is True for doc in raw),
        questions=len(atlas_questions), scored_questions=len({j["question_id"] for j in judgments}),
        usable_positive_labels=len(judgments), label_recheck=dict(Counter(j["status"] for j in recheck_log)),
    ))
    print((ATLAS / "snapshot_manifest.json").read_text(encoding="utf-8"))


if __name__ == "__main__":
    argparse.ArgumentParser(description=__doc__).parse_args()
    prepare()
