"""Check exact replay inputs, annotation completeness and cross-file summary invariants."""
import csv
import json
import math
from collections import Counter
from pathlib import Path

from benchmark import ROOT, read_csv, sha
from summarize import METRICS, ranking_metrics


def main():
    run = ROOT / "results/raw/main-20261115"
    metrics_dir = ROOT / "results/metrics"
    m = json.loads((run / "manifest.json").read_text(encoding="utf-8"))
    for key, digest in m["hashes"].items():
        assert sha(ROOT.parents[1] / key) == digest, key
    questions = read_csv(ROOT / "evaluation_questions.csv")
    qrels = read_csv(ROOT / "relevance_judgments.csv")
    assert len(questions) == len({q["question_id"] for q in questions}) == 50
    assert Counter(q["label_status"] for q in questions) == {
        "candidate_catalog_rule": 30, "candidate_unjudged": 20}
    assert len(qrels) == 34 and all(not q["adjudicated_grade"] for q in qrels)
    latency = read_csv(metrics_dir / "latency.csv")
    quality = read_csv(metrics_dir / "quality.csv")
    observations = read_csv(metrics_dir / "latency_observations.csv")
    rankings = read_csv(metrics_dir / "retrieved_rankings.csv")
    assert len(observations) == 450 and len(rankings) == 4500
    assert all(not r["error"] for r in observations)
    assert all(len(r["rerank_score"]) > 0 for r in rankings if r["method"] == "E3")
    assert all(int(r["n"]) == 150 and int(r["errors"]) == 0 for r in latency)
    assert all(int(r["n"]) == 30 and r["label_mode"] == "exploratory_catalog_rule" for r in quality)
    assert all(0 <= float(r[k]) <= 1 for r in quality for k in METRICS)
    assert ranking_metrics(["x", "a", "b"], {"a": 1, "b": 1})["mrr_at_10"] == .5
    assert ranking_metrics(["x", "a"], {"a": 2, "b": 1})["precision_at_5"] == .2
    assert math.isclose(ranking_metrics(["b", "a"], {"a": 2, "b": 1})["ndcg_at_5"],
                        (1 + 3 / math.log2(3)) / (3 + 1 / math.log2(3)))
    assert all(p.stat().st_size > 5000 for p in (ROOT / "results/figures").glob("*"))
    assert len(list((ROOT / "results/figures").glob("*.pdf"))) == 4
    assert len(list((ROOT / "results/figures").glob("*.png"))) == 4
    print("Verified manifest digests, 50 questions, 34 proposal qrels, 450 calls, "
          "4,500 ranked rows, metric invariants and 8 figure files.")


if __name__ == "__main__":
    main()
