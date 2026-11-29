"""Read the frozen Atlas experiment and write new review artifacts."""
import csv
import hashlib
import json
from collections import defaultdict
from pathlib import Path

ATLAS = Path(__file__).resolve().parents[1]
STUDY = ATLAS.parent
REPO = STUDY.parents[1]
RUN = "atlas-20261115"
RAW = ATLAS / "results/raw" / RUN
METRICS = ATLAS / "results/metrics" / RUN
AUDIT = ATLAS / "audit"
FORMS = ATLAS / "annotation"
METHODS = ("E1", "E2", "E3")
METRIC_NAMES = ("precision_at_5", "recall_at_5", "mrr_at_10", "ndcg_at_5", "hit_at_5")


def read_csv(path):
    with path.open(encoding="utf-8-sig", newline="") as file:
        return list(csv.DictReader(file))


def save_csv(path, fields, rows):
    with path.open("w", encoding="utf-8-sig", newline="") as file:
        writer = csv.DictWriter(file, fieldnames=fields)
        writer.writeheader()
        writer.writerows(rows)


def read_json(path):
    return json.loads(path.read_text(encoding="utf-8-sig"))


def write_json(path, data):
    path.write_text(json.dumps(data, ensure_ascii=False, indent=2, allow_nan=False) + "\n", encoding="utf-8")


def sha(path):
    with path.open("rb") as file:
        return hashlib.file_digest(file, "sha256").hexdigest()


def observations():
    with (RAW / "observations.jsonl").open(encoding="utf-8") as file:
        return [json.loads(line) for line in file]


def pool(rows):
    result = defaultdict(set)
    for row in rows:
        if row["repeat"] == 1 and row["method"] in METHODS:
            result[row["question_id"]].update(item["doc_id"] for item in row["ranking"])
    return result


def probability_metrics(order, grades):
    relevant = {doc for doc, grade in grades.items() if grade >= 1}
    hits = len(relevant.intersection(order[:5]))
    reciprocal = next((1 / rank for rank, doc in enumerate(order[:10], 1) if doc in relevant), 0)
    import math

    def gain(values):
        return sum((2 ** grade - 1) / math.log2(rank + 1)
                   for rank, grade in enumerate(values, 1))

    ideal = gain(sorted(grades.values(), reverse=True)[:5])
    ndcg = gain([grades.get(doc, 0) for doc in order[:5]]) / ideal if ideal else None
    return dict(zip(METRIC_NAMES, (hits / 5, hits / len(relevant) if relevant else None,
                                   reciprocal, ndcg, int(hits > 0))))
