"""Verify the Atlas run and compare the same judged queries across snapshots."""
import argparse
import json
import sys
from collections import defaultdict
from statistics import mean

import paper_tables
import summarize
from benchmark import METHODS, REPO, ROOT, read_csv, sha
from prepare_atlas import ATLAS, CATALOG, EXPORT
from summarize import METRICS, ranking_metrics, write_csv


def validate(atlas_run, questions):
    meta = json.loads((ATLAS / "snapshot_manifest.json").read_text(encoding="utf-8"))
    if sha(EXPORT) != meta["source_sha256"] or sha(CATALOG) != meta["normalized_catalog_sha256"]:
        raise ValueError("Snapshot inputs have changed")
    prior_questions = read_csv(ROOT / "evaluation_questions.csv")
    if [(q["question_id"], q["question"]) for q in prior_questions] != [
            (q["question_id"], q["question"]) for q in questions]:
        raise ValueError("The survey text changed between runs")
    info = json.loads((atlas_run / "manifest.json").read_text(encoding="utf-8"))
    for name, digest in info["hashes"].items():
        if sha(REPO / name) != digest:
            raise ValueError(f"Input changed since the Atlas run: {name}")
    return meta, prior_questions


def compare_historical(historical, current, grades):
    result = []
    for method in METHODS:
        both = []
        for observed in (historical, current):
            per_query = [
                ranking_metrics([d["doc_id"] for d in observed[1, method, qid]["ranking"]], grade)
                for qid, grade in grades.items()
            ]
            both.append({key: mean([x[key] for x in per_query]) for key in METRICS})
        old, new = both
        result.append(dict(method=method, matched_questions=len(grades),
                           label_mode="exploratory_catalog_rule",
                           **{f"{name}_{key}": value for name, values in (
                               ("historical", old), ("atlas", new),
                               ("delta_atlas_minus_historical", {key: new[key] - old[key] for key in METRICS}),
                           ) for key, value in values.items()}))
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--run-id", default="atlas-20261115")
    parser.add_argument("--historical-run", default="main-20261115")
    args = parser.parse_args()
    atlas_run = ATLAS / "results/raw" / args.run_id
    questions = read_csv(ATLAS / "evaluation_questions.csv")
    meta, prior_questions = validate(atlas_run, questions)
    prior_manifest, _, historical = summarize.load_run(ROOT / "results/raw" / args.historical_run, prior_questions)
    summarize.ROOT = ATLAS
    summarize.CSV_SOURCE = CATALOG
    current_manifest, data, current = summarize.load_run(atlas_run, questions)
    comparable_keys = ("image", "embedding", "reranker")
    if any(prior_manifest[key] != current_manifest[key] for key in comparable_keys):
        raise ValueError("Meaningful differences in model or image across runs")
    historical_config = dict(prior_manifest["config"])
    historical_config["expected_documents"] = meta["indexed_documents"]
    if historical_config != current_manifest["config"]:
        raise ValueError("Measurement configuration changed across snapshots")
    grades = defaultdict(dict)
    for r in read_csv(ATLAS / "relevance_judgments.csv"):
        grades[r["question_id"]][r["doc_id"]] = int(r["candidate_grade"])
    if len(grades) != meta["scored_questions"] or sum(map(len, grades.values())) != meta["usable_positive_labels"]:
        raise ValueError("Prepared label counts do not agree with the snapshot manifest")
    if any(d.get("rerank_score") is None for row in data if row["method"] == "E3" for d in row["ranking"]):
        raise ValueError("Atlas E3 rankings include fallback or incomplete scores")

    target = ATLAS / "results/metrics" / args.run_id
    target.mkdir(parents=True, exist_ok=False)
    sys.argv = [str(__file__), "--run-id", args.run_id, "--out-dir", str(target)]
    summarize.main()
    write_csv(target / "matched_historical_comparison.csv", compare_historical(historical, current, grades))
    quality = read_csv(target / "quality.csv")
    matched = read_csv(target / "matched_historical_comparison.csv")
    for q, r in zip(quality, matched, strict=True):
        assert q["method"] == r["method"] and all(q[key] == r[f"atlas_{key}"] for key in METRICS)
    paper_tables.ROOT = ATLAS
    sys.argv = [str(__file__), "--run-id", args.run_id, "--metrics-dir", str(target),
                "--output", str(target / "paper_tables.md")]
    paper_tables.main()
    print(f"Verified Atlas run {args.run_id}: {len(data)} requests on {meta['indexed_documents']} SKU; "
          f"{len(grades)} matched quality questions.")


if __name__ == "__main__":
    main()
