"""Replay E3's frozen 20-candidate inputs with one CrossEncoder invocation."""
import argparse
import json
import math
import os
import platform
import re
import sys
from datetime import datetime, timezone
from statistics import mean, median, quantiles
from time import perf_counter, process_time

from common import ATLAS, RAW, REPO, STUDY, observations, read_csv, read_json, save_csv, sha, write_json
from rerank_once import ScoreOnce, TraceScores


def stats(values):
    return dict(n=len(values), mean_ms=mean(values), p50_ms=median(values),
                p95_ms=quantiles(values, n=100, method="inclusive")[94],
                min_ms=min(values), max_ms=max(values))


def run(run_id, output_base):
    audited = read_json(ATLAS / "audit/audit_evidence.json")
    baseline = read_json(RAW / "manifest.json")
    for name, digest in audited["raw_sha256"].items():
        if sha(RAW / name) != digest:
            raise ValueError(f"Baseline changed: {name}")
    for file, digest in baseline["hashes"].items():
        if sha(REPO / file) != digest:
            raise ValueError(f"Frozen input changed: {file}")
    catalog_path = ATLAS / "catalog.csv"
    if sha(catalog_path) != audited["catalog_sha256"]:
        raise ValueError("The Atlas projection changed")
    if os.getenv("SSRC_DOCKER_IMAGE") != baseline["image"]:
        raise ValueError("Use the same image as baseline")
    sys.path[:0] = [str(REPO / "ai-service-flask"), str(STUDY / "scripts")]
    import benchmark
    import torch
    from chatbot_service.hybrid_search import RankedDocument

    config = baseline["config"]
    benchmark.CONFIG = config
    benchmark.CSV_SOURCE = catalog_path
    torch.set_num_threads(config["cpu_threads"])
    torch.set_num_interop_threads(1)
    torch.manual_seed(config["seed"])
    queries = {r["question_id"]: r["question"] for r in read_csv(ATLAS / "evaluation_questions.csv")}
    documents, corpus_stats = benchmark.corpus()
    by_id = {d["id"]: d for d in documents}
    rows = [r for r in observations() if r["method"] == "E3"]
    schedule = {(r["repeat"], r["question_id"]) for r in rows}
    if len(rows) != 150 or schedule != {(i, q) for i in (1, 2, 3) for q in queries}:
        raise ValueError("Expected three repeats per frozen query")
    if any(len(set(r["candidate_ids"])) != 20 or r["error"] for r in rows):
        raise ValueError("Invalid original E3 candidates")

    target = output_base / run_id
    target.mkdir(parents=True, exist_ok=False)
    state = dict(run_id=run_id, baseline="atlas-20261115", scope="fixed candidate rerank only",
                 start_utc=datetime.now(timezone.utc).isoformat(), finished_utc=None,
                 image=baseline["image"], os=platform.platform(), config=config,
                 warmup_queries=["sữa rửa mặt", "kem dưỡng", "serum"], input_raw_sha256=audited["raw_sha256"],
                 scripts_sha256={name: sha(ATLAS / "tools" / name) for name in
                                 ("replay_e3_once.py", "rerank_once.py", "common.py")},
                 source_catalog_sha256=corpus_stats["source_csv_sha256"], questions=len(queries))
    write_json(target / "manifest.json", state)
    _, backend, _, model = benchmark.offline_models()
    trace = TraceScores(backend)
    reranker = ScoreOnce(trace)

    def replay(query, ids):
        candidates = [RankedDocument(doc, by_id[doc]["content"], by_id[doc]["metadata"]) for doc in ids]
        trace.calls.clear()
        start, cpu = perf_counter(), process_time()
        final = reranker.rerank(query, candidates, top_n=10)
        elapsed, used = (perf_counter() - start) * 1000, (process_time() - cpu) * 1000
        if trace.calls != [20] or len(final) != 10:
            raise ValueError("Expected one invocation on all 20 candidates")
        return final, elapsed, used

    for query in state["warmup_queries"]:
        replay(query, rows[0]["candidate_ids"])

    comparisons = []
    new_scores = set()
    with (target / "observations.jsonl").open("x", encoding="utf-8") as output:
        for index, row in enumerate(rows, 1):
            qid = row["question_id"]
            ranked, wall, cpu = replay(queries[qid], row["candidate_ids"])
            old = [d["doc_id"] for d in row["ranking"]]
            new = [d.doc_id for d in ranked]
            old_scores = {d["doc_id"]: float(d["rerank_score"]) for d in row["ranking"]}
            scores = {d.doc_id: d.rerank_score for d in ranked}
            shared = set(old) & set(new)
            differences = [abs(old_scores[d] - scores[d]) for d in sorted(shared)]
            if not all(map(math.isfinite, scores.values())):
                raise ValueError("Non-finite logit")
            new_scores.update((qid, d) for d in set(new) - set(old))
            comparison = dict(repeat=row["repeat"], question_id=qid, original_sequence=row["sequence"],
                              same_top10_order=old == new, shared_top10=len(shared),
                              max_abs_score_delta=max(differences, default=None),
                              original_rerank_ms=row["rerank_ms"], once_rerank_ms=wall, once_cpu_ms=cpu)
            comparisons.append(comparison)
            output.write(json.dumps(dict(**comparison, candidate_ids=row["candidate_ids"], score_calls=[20],
                                         original_top10=old,
                                         ranking=[dict(doc_id=d, rerank_score=scores[d]) for d in new]),
                                    ensure_ascii=False, allow_nan=False) + "\n")
            output.flush()
            if index % 10 == 0:
                print(f"{index}/150 E3-once replays", flush=True)
    state.update(finished_utc=datetime.now(timezone.utc).isoformat(), errors=0, model=model)
    write_json(target / "manifest.json", state)
    save_csv(target / "paired_comparison.csv", comparisons[0].keys(), comparisons)
    summary = dict(
        original=stats([r["original_rerank_ms"] for r in comparisons]),
        once=stats([r["once_rerank_ms"] for r in comparisons]),
        exact_top10_orders=sum(r["same_top10_order"] for r in comparisons),
        identical_top10_sets=sum(r["shared_top10"] == 10 for r in comparisons),
        common_top10_scores=sum(r["shared_top10"] for r in comparisons),
        max_abs_score_delta=max(r["max_abs_score_delta"] for r in comparisons if r["max_abs_score_delta"] is not None),
        changed_queries=sorted({r["question_id"] for r in comparisons if not r["same_top10_order"]}),
        candidate_pairs_new_to_e3_top10=len(new_scores), latency_relation="separate sessions; descriptive only",
    )
    write_json(target / "summary.json", summary)
    print(json.dumps(summary, indent=2))


if __name__ == "__main__":
    from pathlib import Path

    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--run-id", required=True)
    parser.add_argument("--output-base", required=True, type=Path)
    args = parser.parse_args()
    if not re.fullmatch(r"[A-Za-z0-9-]+", args.run_id):
        parser.error("Invalid run ID")
    run(args.run_id, args.output_base)
