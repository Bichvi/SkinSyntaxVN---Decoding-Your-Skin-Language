"""Merge independent reviews, capture adjudication and rescore the frozen Atlas run."""
import argparse
import random
from collections import Counter, defaultdict
from pathlib import Path
from statistics import mean, quantiles

from common import (
    ATLAS, FORMS, METRIC_NAMES, RAW, REPO, observations, pool, probability_metrics,
    read_csv, read_json, save_csv, sha, write_json,
)
from question_scope import ABSTENTION_QIDS
from review_sheet import read_review_sheet

PAIR_COLS = ("question_id", "sku", "ngoc_grade", "vi_grade", "ngoc_notes", "vi_notes",
             "adjudicated_grade", "decision_reason")
QUESTION_COLS = ("question_id", "question", "answerability", "coverage", "cluster_id",
                 "scope_note", "ngoc_confirmed", "vi_confirmed")


def pair(row):
    return row["question_id"], row["sku"]


def keyed(rows, key):
    lookup = {}
    for row in rows:
        item = key(row)
        if item in lookup:
            raise ValueError(f"Duplicate input key: {item}")
        lookup[item] = row
    return lookup


def grade(value, *, optional=False):
    value = (value or "").strip()
    if optional and not value:
        return None
    if value not in {"0", "1", "2"}:
        raise ValueError(f"Expected 0, 1 or 2; got {value!r}")
    return int(value)


def read_submission(path, expected, questions):
    data = keyed((row for _, row in read_review_sheet(path)), pair)
    if set(data) != expected:
        raise ValueError(f"{path.name}: {len(expected - data.keys())} missing and "
                         f"{len(data.keys() - expected)} extra pair keys")
    for (qid, _), row in data.items():
        if "Câu hỏi" in row and row["Câu hỏi"] != questions[qid]["question"]:
            raise ValueError(f"{path.name}: frozen question text changed for {qid}")
    return {key: (grade(row["grade"], optional=True), row.get("notes", "")) for key, row in data.items()}


def agreement(pairs):
    counts = Counter((a, b) for a, b in pairs if a is not None and b is not None)
    n = sum(counts.values())
    matrix = [[counts[i, j] for j in range(3)] for i in range(3)]
    if not n:
        return dict(n_paired=0, matrix=matrix, exact_agreement=None, linear_weighted_kappa=None)
    margins_a = [sum(row) for row in matrix]
    margins_b = [sum(row[j] for row in matrix) for j in range(3)]
    observed = sum(abs(i - j) * counts[i, j] for i in range(3) for j in range(3)) / n
    expected = sum(abs(i - j) * margins_a[i] * margins_b[j]
                   for i in range(3) for j in range(3)) / n ** 2
    return dict(n_paired=n, matrix=matrix, exact_agreement=sum(counts[i, i] for i in range(3)) / n,
                linear_weighted_kappa=1 - observed / expected if expected else None)


def frozen_inputs():
    manifest = read_json(FORMS / "pool_manifest.json")
    if sha(RAW / "observations.jsonl") != manifest["raw_sha256"] or (
            sha(ATLAS / "catalog.csv") != manifest["catalog_sha256"]):
        raise ValueError("Frozen inputs do not match the annotation packet")
    raw = observations()
    expected = {(qid, doc.removeprefix("product_")) for qid, ids in pool(raw).items() for doc in ids}
    if len(expected) != manifest["pair_count"]:
        raise ValueError("Pair count does not match the issued packet")
    question_file = ATLAS / "evaluation_questions.csv"
    run_manifest = read_json(RAW / "manifest.json")
    if sha(question_file) != run_manifest["hashes"][question_file.relative_to(REPO).as_posix()]:
        raise ValueError("Question text differs from the frozen run")
    queries = keyed(read_csv(question_file), lambda r: r["question_id"])
    return expected, queries, raw, manifest


def merge(args):
    if args.ngoc.resolve() == args.vi.resolve():
        raise ValueError("Supply independent submission files")
    expected, queries, _, manifest = frozen_inputs()
    ngoc = read_submission(args.ngoc, expected, queries)
    vi = read_submission(args.vi, expected, queries)
    result = agreement([(ngoc[key][0], vi[key][0]) for key in sorted(expected)])
    result.update(n_expected=len(expected), missing_ngoc=sum(x[0] is None for x in ngoc.values()),
                  missing_vi=sum(x[0] is None for x in vi.values()))
    result["by_scope"] = {
        label: agreement([(ngoc[key][0], vi[key][0]) for key in sorted(expected)
                          if (key[0] in ABSTENTION_QIDS) == is_abstention])
        for label, is_abstention in (("ranking_candidates", False), ("abstention", True))
    }
    rows = []
    for key in sorted(expected):
        a, note_a = ngoc[key]
        b, note_b = vi[key]
        rows.append(dict(question_id=key[0], sku=key[1], ngoc_grade=a, vi_grade=b,
                         ngoc_notes=note_a, vi_notes=note_b,
                         adjudicated_grade=a if a == b else None, decision_reason=""))
    question_rows = [dict(question_id=qid, question=q["question"], answerability="", coverage="",
                          cluster_id="", scope_note="", ngoc_confirmed="", vi_confirmed="")
                     for qid, q in queries.items()]
    args.out.mkdir(parents=True, exist_ok=False)
    save_csv(args.out / "pairs_for_adjudication.csv", PAIR_COLS, rows)
    save_csv(args.out / "question_review.csv", QUESTION_COLS, question_rows)
    save_csv(args.out / "optional_outside_pool.csv", PAIR_COLS, [])
    write_json(args.out / "agreement.json", result)
    write_json(args.out / "submissions.json", dict(ngoc_sha256=sha(args.ngoc), vi_sha256=sha(args.vi),
                                                   raw_sha256=manifest["raw_sha256"]))
    print(f"Agreement on {result['n_paired']}/{len(expected)} paired reviews")


def adjudicated(row):
    a = grade(row["ngoc_grade"])
    b = grade(row["vi_grade"])
    final = grade(row["adjudicated_grade"])
    if (a != b or final != a) and not row["decision_reason"].strip():
        raise ValueError(f"Add a reason to the adjudication for {pair(row)}")
    return final


def validate_questions(review, queries):
    if set(review) != set(queries):
        raise ValueError("Review must account for all 50 frozen questions")
    for qid, row in review.items():
        if row["question"] != queries[qid]["question"]:
            raise ValueError(f"Frozen question text changed: {qid}")
        if (row["ngoc_confirmed"], row["vi_confirmed"]) != ("yes", "yes"):
            raise ValueError(f"Both authors must confirm {qid}")
        status, scope = row["answerability"], row["coverage"]
        if qid in ABSTENTION_QIDS and scope != "excluded":
            raise ValueError(f"{qid} belongs to the separate abstention evaluation")
        if status == "yes":
            if scope not in {"pool", "complete"} or not row["cluster_id"].strip():
                raise ValueError(f"Add pool/complete and cluster_id for {qid}")
        elif status not in {"partial", "no", "ambiguous", "deferred"} or scope != "excluded":
            raise ValueError(f"Unsupported disposition for {qid}")
        if (scope != "pool") and not row["scope_note"].strip():
            raise ValueError(f"Document scope rationale for {qid}")


def paired_bootstrap(values_by_cluster, iterations=5000):
    groups = list(values_by_cluster.values())
    if len(groups) < 10:
        return None, None
    rng = random.Random(20261115)
    pairs = [(sum(points), len(points)) for points in groups]
    estimates = []
    for _ in range(iterations):
        draw = rng.choices(pairs, k=len(pairs))
        estimates.append(sum(total for total, _ in draw) / sum(n for _, n in draw))
    intervals = quantiles(estimates, n=40, method="inclusive")
    return intervals[0], intervals[-1]


def summaries(per_query, review):
    result = []
    for scope in ("pool", "complete"):
        subset = [r for r in per_query if r["coverage"] == scope]
        for metric in METRIC_NAMES:
            points = {(x["method"], x["question_id"]): x[metric] for x in subset
                      if x[metric] is not None}
            for label, primary, baseline in (("E1", "E1", None), ("E2", "E2", None),
                                            ("E3", "E3", None), ("E2-E1", "E2", "E1"),
                                            ("E3-E2", "E3", "E2")):
                groups = defaultdict(list)
                for method, qid in sorted(points):
                    if method == primary:
                        value = points[primary, qid] - points[baseline, qid] if baseline else points[primary, qid]
                        groups[review[qid]["cluster_id"]].append(value)
                values = [x for group in groups.values() for x in group]
                low, high = paired_bootstrap(groups)
                result.append(dict(coverage=scope, method_or_pair=label, metric=metric,
                                   n_questions=len(values), n_clusters=len(groups),
                                   estimate=mean(values) if values else None,
                                   ci95_low=low, ci95_high=high))
    return result


def judge_pool(decisions, ngoc, vi, review):
    grades = defaultdict(dict)
    final_rows = []
    unresolved = []
    for key, row in decisions.items():
        original = tuple(grade(row[column], optional=True) for column in ("ngoc_grade", "vi_grade"))
        if original != (ngoc[key][0], vi[key][0]):
            raise ValueError(f"Independent grades were edited for {key}")
        final = grade(row["adjudicated_grade"], optional=True)
        if None in original or final is None:
            if review[key[0]]["coverage"] != "excluded":
                raise ValueError(f"Unresolved pair for a ranking question: {key}")
            if final is not None:
                raise ValueError(f"Adjudicated value requires both independent grades: {key}")
            unresolved.append(dict(row, evidence_scope="pool"))
            continue
        grades[key[0]]["product_" + key[1]] = adjudicated(row)
        final_rows.append(dict(row, evidence_scope="pool"))
    return grades, final_rows, unresolved


def score(args):
    expected, queries, raw, manifest = frozen_inputs()
    ngoc = read_submission(args.ngoc, expected, queries)
    vi = read_submission(args.vi, expected, queries)
    provenance = read_json(args.adjudication.parent / "submissions.json")
    if provenance != dict(ngoc_sha256=sha(args.ngoc), vi_sha256=sha(args.vi),
                          raw_sha256=manifest["raw_sha256"]):
        raise ValueError("Independent submissions differ from those merged")
    decisions = keyed(read_csv(args.adjudication), pair)
    if set(decisions) != expected:
        raise ValueError("Adjudication keys do not match the blind pool")
    review = keyed(read_csv(args.questions), lambda r: r["question_id"])
    validate_questions(review, queries)
    grades, final_rows, unresolved = judge_pool(decisions, ngoc, vi, review)
    if args.supplement:
        products = {row["ma_san_pham"] for row in read_csv(ATLAS / "catalog.csv")}
        for key, row in keyed(read_csv(args.supplement), pair).items():
            if key in expected or key[1] not in products or key[0] not in review or (
                    review[key[0]]["coverage"] != "complete"):
                raise ValueError(f"Supplement must be a new Atlas SKU for a complete query: {key}")
            if not row["ngoc_notes"].strip() or not row["vi_notes"].strip():
                raise ValueError(f"Add independent evidence notes for supplemental SKU {key}")
            grades[key[0]]["product_" + key[1]] = adjudicated(row)
            final_rows.append(dict(row, evidence_scope="supplement"))
    eligibility = {}
    for qid, info in review.items():
        n_positive = sum(value > 0 for value in grades[qid].values())
        if info["coverage"] == "complete" and not n_positive:
            raise ValueError(f"Complete answerable question {qid} has no positive evidence")
        if qid in ABSTENTION_QIDS:
            status = "abstention_only"
        elif info["answerability"] == "deferred":
            status = "deferred_not_reviewed"
        elif info["coverage"] == "excluded":
            status = "excluded"
        elif not n_positive:
            status = "no_positive_in_scope"
        else:
            status = "included"
        eligibility[qid] = dict(question_id=qid, answerability=info["answerability"], coverage=info["coverage"],
                                judged_positive=n_positive, metric_status=status)
    per_query = []
    for row in raw:
        qid = row["question_id"]
        if row["repeat"] != 1 or eligibility[qid]["metric_status"] != "included":
            continue
        order = [d["doc_id"] for d in row["ranking"]]
        if not set(order).issubset(grades[qid]):
            raise ValueError(f"Ranking partly unjudged: {qid}")
        per_query.append(dict(question_id=qid, method=row["method"], coverage=review[qid]["coverage"],
                              **probability_metrics(order, grades[qid])))
    result = summaries(per_query, review)
    args.out.mkdir(parents=True, exist_ok=False)
    save_csv(args.out / "human_qrels.csv", (*PAIR_COLS, "evidence_scope"), final_rows)
    save_csv(args.out / "excluded_unresolved_pairs.csv", (*PAIR_COLS, "evidence_scope"), unresolved)
    save_csv(args.out / "query_eligibility.csv", next(iter(eligibility.values())).keys(), eligibility.values())
    save_csv(args.out / "human_quality_by_question.csv",
             ("question_id", "method", "coverage", *METRIC_NAMES), per_query)
    save_csv(args.out / "human_quality.csv", result[0].keys(), result)
    write_json(args.out / "review_scope.json",
               dict(dispositions=dict(Counter(x["answerability"] for x in review.values())),
                    coverage=dict(Counter(x["coverage"] for x in review.values())),
                    metric_status=dict(Counter(x["metric_status"] for x in eligibility.values())),
                    repeat_used=1, bootstrap_seed=20261115, bootstrap_iterations=5000,
                    adjudication_sha256=sha(args.adjudication), question_review_sha256=sha(args.questions),
                    supplement_sha256=sha(args.supplement) if args.supplement else None,
                    raw_sha256=manifest["raw_sha256"]))
    print(f"Scored {len(per_query) // 3} reviewed questions. Results: {args.out}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest="command", required=True)
    for command in ("merge", "score"):
        sub = commands.add_parser(command)
        for arg in ("ngoc", "vi", "out"):
            sub.add_argument("--" + arg, type=Path, required=True)
        if command == "score":
            sub.add_argument("--adjudication", type=Path, required=True)
            sub.add_argument("--questions", type=Path, required=True)
            sub.add_argument("--supplement", type=Path)
    args = parser.parse_args()
    (merge if args.command == "merge" else score)(args)
