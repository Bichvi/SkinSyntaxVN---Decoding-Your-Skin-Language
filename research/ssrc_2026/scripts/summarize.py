"""Validate raw observations and produce CSVs and paper tables."""
import argparse
import copy
import csv
import json
import math
import random
from collections import Counter, defaultdict
from pathlib import Path
from statistics import mean, median

from benchmark import METHODS, ROOT, REPO, CSV_SOURCE, read_csv, sha

METRICS = ("precision_at_5", "recall_at_5", "mrr_at_10", "ndcg_at_5", "hit_at_5")


def write_csv(path, rows):
    with path.open("w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=list(rows[0]))
        writer.writeheader()
        writer.writerows(rows)


def percentile(values, p):
    values = sorted(values)
    position = (len(values) - 1) * p
    lower = math.floor(position)
    return values[lower] + (values[math.ceil(position)] - values[lower]) * (position - lower)


def ranking_metrics(ranked, grades):
    binary = [int(grades.get(doc, 0) > 0) for doc in ranked]
    positives = sum(grade > 0 for grade in grades.values())
    dcg = sum((2 ** grades.get(doc, 0) - 1) / math.log2(i + 2)
              for i, doc in enumerate(ranked[:5]))
    idcg = sum((2 ** grade - 1) / math.log2(i + 2)
               for i, grade in enumerate(sorted(grades.values(), reverse=True)[:5]))
    return dict(zip(METRICS, (
        sum(binary[:5]) / 5, sum(binary[:5]) / positives,
        next((1 / i for i, relevant in enumerate(binary[:10], 1) if relevant), 0.0),
        dcg / idcg, int(any(binary[:5])),
    )))


def load_run(run, questions):
    manifest = json.loads((run / "manifest.json").read_text(encoding="utf-8"))
    if not manifest.get("finished_utc"):
        raise ValueError("Run is incomplete")
    question_file = ROOT / "evaluation_questions.csv"
    if sha(question_file) != manifest["hashes"][question_file.relative_to(REPO).as_posix()]:
        raise ValueError("Questions changed since the benchmark")
    data = [json.loads(line) for line in (run / "observations.jsonl").read_text(encoding="utf-8").splitlines()]
    observed = {}
    expected = {(repeat, method, question["question_id"])
                for repeat in range(1, manifest["config"]["repeats"] + 1)
                for method in METHODS for question in questions}
    for row in data:
        key = row["repeat"], row["method"], row["question_id"]
        if key in observed:
            raise ValueError(f"Duplicate observation {key}")
        observed[key] = row
        ranked = [d["doc_id"] for d in row["ranking"]]
        if not row["error"] and (len(set(ranked)) != manifest["config"]["top_k"] or
                                 not set(ranked).issubset(row["candidate_ids"])):
            raise ValueError(f"Invalid ranking {key}")
        if not math.isfinite(row["latency_ms"]) or row["latency_ms"] < 0:
            raise ValueError(f"Invalid latency {key}")
    if observed.keys() != expected or sum(bool(r["error"]) for r in data) != manifest["errors"]:
        raise ValueError("Incomplete schedule or mismatched failures")
    if manifest["errors"]:
        raise ValueError("Resolve benchmark failures before pooling methods")
    for repeat, method, qid in expected:
        if method == "E2" and observed[repeat, method, qid]["candidate_ids"] != observed[repeat, "E3", qid]["candidate_ids"]:
            raise ValueError(f"E2/E3 input mismatch on {qid} at repeat {repeat}")
    return manifest, data, observed


def first_rank(row, positives):
    return next((i for i, d in enumerate(row["ranking"], 1) if d["doc_id"] in positives), None)


def stage_means(rows):
    return {f"mean_{key}": mean([r[key] for r in rows]) if key in rows[0] else ""
            for key in ("embed_ms", "dense_ms", "bm25_ms", "rrf_ms", "rerank_ms", "cpu_ms")}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--run-id", required=True)
    parser.add_argument("--out-dir", type=Path, required=True)
    parser.add_argument("--reviewed-questions", type=Path)
    parser.add_argument("--reviewed-qrels", type=Path)
    args = parser.parse_args()
    if bool(args.reviewed_questions) != bool(args.reviewed_qrels):
        parser.error("Provide both reviewed files or neither")
    questions = read_csv(ROOT / "evaluation_questions.csv")
    qrels = read_csv(ROOT / "relevance_judgments.csv")
    output = args.out_dir
    output.mkdir(parents=True, exist_ok=True)
    run = ROOT / "results/raw" / args.run_id
    manifest, data, observed = load_run(run, questions)
    corpus_meta = json.loads((run / "corpus.json").read_text(encoding="utf-8"))
    if sha(CSV_SOURCE) != corpus_meta["source_csv_sha256"]:
        raise ValueError("Catalog changed since the benchmark")
    source = {f"product_{x['ma_san_pham']}": x for x in read_csv(CSV_SOURCE)}
    if args.reviewed_questions:
        reviewed = read_csv(args.reviewed_questions)
        if [(q["question_id"], q["question"]) for q in reviewed] != [
                (q["question_id"], q["question"]) for q in questions]:
            raise ValueError("Question review must preserve the frozen IDs and text")
        qrels = read_csv(args.reviewed_qrels)
        eligible = {q["question_id"] for q in reviewed if q["reviewer_answerability"] == "yes"
                    and q["reviewer_complete_qrels"] == "yes"}
        label_mode = "human_reviewed"
        grade_field = "adjudicated_grade"
    else:
        eligible = {q["question_id"] for q in questions if q["label_status"] == "candidate_catalog_rule"}
        label_mode = "exploratory_catalog_rule"
        grade_field = "candidate_grade"
    grades = defaultdict(dict)
    for qrel in qrels:
        qid, doc_id = qrel["question_id"], qrel["doc_id"]
        if qid not in eligible or qrel[grade_field] == "":
            continue
        grade = int(qrel[grade_field])
        if doc_id not in source or doc_id in grades[qid] or grade not in {0, 1, 2}:
            raise ValueError(f"Invalid qrel {qid} {doc_id}")
        grades[qid][doc_id] = grade
    if not eligible or any(not any(grades[qid].values()) for qid in eligible):
        raise ValueError("Scored queries require positive qrels")
    if args.reviewed_questions:
        for row in data:
            qid = row["question_id"]
            if qid in eligible and any(d["doc_id"] not in grades[qid] for d in row["ranking"]):
                raise ValueError(f"Unjudged top result for reviewed query {qid}")

    latencies, latency_repeats, observations, all_ranks, quality, per_question = [], [], [], [], [], []
    by_query = defaultdict(set)
    order_changes = Counter()
    for row in data:
        qid, method, repeat = row["question_id"], row["method"], row["repeat"]
        observations.append({k: row.get(k) for k in (
            "question_id", "method", "repeat", "sequence", "error", "latency_ms", "cpu_ms",
            "embed_ms", "dense_ms", "bm25_ms", "rrf_ms", "rerank_ms",
        )})
        ranked = [d["doc_id"] for d in row["ranking"]]
        prior = [d["doc_id"] for d in observed[1, method, qid]["ranking"]]
        if ranked != prior:
            order_changes[method] += 1
        if repeat == 1 and qid in eligible:
            per_question.append(dict(question_id=qid, method=method, label_mode=label_mode,
                                     **ranking_metrics(ranked, grades[qid])))
        for i, d in enumerate(row["ranking"], 1):
            doc_id = d["doc_id"]
            by_query[qid].add(doc_id)
            all_ranks.append(dict(question_id=qid, method=method, repeat=repeat, rank=i,
                                  doc_id=doc_id, distance=d.get("distance"), bm25_score=d.get("bm25_score"),
                                  rrf_score=d.get("rrf_score"), rerank_score=d.get("rerank_score"),
                                  observed_grade=grades.get(qid, {}).get(doc_id),
                                  label_mode=label_mode if qid in eligible else "unjudged"))
    for method in METHODS:
        scoped = [r for r in per_question if r["method"] == method]
        quality.append(dict(method=method, label_mode=label_mode, n=len(scoped), repeat=1,
                            ranking_changes_vs_repeat_1=order_changes[method],
                            **{name: mean([x[name] for x in scoped]) for name in METRICS}))
        for repeat in range(manifest["config"]["repeats"] + 1):
            rows = [r for r in data if r["method"] == method and (repeat == 0 or r["repeat"] == repeat)]
            xs = [r["latency_ms"] for r in rows]
            summary = dict(method=method, repeat=repeat, n=len(rows),
                           errors=0, timeout_exceptions=0, mean_ms=mean(xs), p50_ms=median(xs),
                           p95_ms=percentile(xs, .95), min_ms=min(xs), max_ms=max(xs), **stage_means(rows))
            (latency_repeats if repeat else latencies).append(summary)
    ablation = []
    for low, high in ((0, 1), (1, 2)):
        a, b = quality[low], quality[high]
        la, lb = latencies[low], latencies[high]
        ablation.append(dict(comparison=f"{b['method']} - {a['method']}", label_mode=label_mode,
                             **{name + "_delta": b[name] - a[name] for name in METRICS},
                             mean_ms_delta=lb["mean_ms"] - la["mean_ms"],
                             p50_ms_delta=lb["p50_ms"] - la["p50_ms"],
                             p95_ms_delta=lb["p95_ms"] - la["p95_ms"]))
    cases, pool = [], []
    rng = random.Random(manifest["config"]["seed"])
    for q in questions:
        qid = q["question_id"]
        pool_ids = sorted(by_query[qid] | grades.get(qid, {}).keys())
        rng.shuffle(pool_ids)
        for doc_id in pool_ids:
            d = source[doc_id]
            pool.append(dict(question_id=qid, question=q["question"], doc_id=doc_id,
                             product_name=d["ten_san_pham"],
                             evidence_source=f"{CSV_SOURCE.relative_to(REPO).as_posix()}#ma_san_pham={d['ma_san_pham']}",
                             reviewer_1="", grade_1="", reviewer_2="", grade_2="",
                             adjudicated_grade="", evidence_value="", reviewer_notes=""))
        if qid not in eligible:
            continue
        pos = {d for d, grade in grades[qid].items() if grade > 0}
        runs = {method: observed[1, method, qid] for method in METHODS}
        ranks = {m: first_rank(row, pos) for m, row in runs.items()}
        qcounts = {m: sum(d["doc_id"] in pos for d in row["ranking"][:5]) for m, row in runs.items()}
        if all(count == len(pos) for count in qcounts.values()):
            continue
        cases.append(dict(question_id=qid, question=q["question"], positive_ids="|".join(sorted(pos)),
                          **{f"{m}_first_rank": ranks[m] for m in METHODS},
                          **{f"{m}_hits_at_5": qcounts[m] for m in METHODS},
                          **{f"{m}_top1": row["ranking"][0]["doc_id"] for m, row in runs.items()},
                          **{f"{m}_positives_in_pool": len(pos.intersection(row["candidate_ids"]))
                             for m, row in runs.items()}))
    for name, rows in (("quality", quality), ("latency", latencies), ("latency_by_repeat", latency_repeats),
                       ("latency_observations", observations), ("retrieved_rankings", all_ranks),
                       ("quality_by_question", per_question), ("ablation", ablation),
                       ("annotation_pool", pool)):
        write_csv(output / f"{name}.csv", rows)
    if cases:
        write_csv(output / "error_cases.csv", cases)
    print(json.dumps(dict(run_id=args.run_id, label_mode=label_mode, scored_questions=len(eligible),
                          calls=len(data), annotation_pool_rows=len(pool), error_cases=len(cases))))


if __name__ == "__main__":
    main()
