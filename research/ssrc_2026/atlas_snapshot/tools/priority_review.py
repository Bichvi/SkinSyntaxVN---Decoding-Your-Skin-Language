"""Freeze a prompt-stratified review subset and reconcile current label coverage."""
import argparse
import hashlib
from collections import Counter
from pathlib import Path

from common import ATLAS, FORMS, observations, pool, read_csv, save_csv, write_json
from question_scope import ABSTENTION_QIDS
from review_sheet import read_review_sheet

QUOTAS = {"Tra cứu một sản phẩm": 11, "Truy xuất theo điều kiện": 6,
          "So sánh nhiều sản phẩm": 4, "Câu hỏi nhiều tài liệu": 3}
SALT = "ssrc-ii-2026-atlas-prompt-strata-v1"


def select(questions):
    selected = set()
    for category, quota in QUOTAS.items():
        items = [q for q in questions if q["nhom_chinh"] == category]
        items.sort(key=lambda q: hashlib.sha256(f"{SALT}:{q['question_id']}".encode()).digest())
        if len(items) < quota:
            raise ValueError(f"Not enough questions in {category}")
        selected.update(q["question_id"] for q in items[:quota])
    return selected


def prepare(out):
    questions = read_csv(FORMS / "PHAN_LOAI_50_CAU.csv")
    rankings = observations()
    blind = pool(rankings)
    if len(blind) != 50 or sum(map(len, blind.values())) != 728:
        raise ValueError("The frozen blind pool changed")
    selected = select(questions)
    plan = [dict(question_id=q["question_id"], question=q["cau_hoi"], group=q["nhom_chinh"],
                 blind_pairs=len(blind[q["question_id"]]), scope=(
                     "priority" if q["question_id"] in selected else
                     "abstention" if q["question_id"] in ABSTENTION_QIDS else "deferred"))
            for q in questions]
    priority_pairs = sum(r["blind_pairs"] for r in plan if r["scope"] == "priority")
    reviewed = {}
    for name in ("Ngoc", "Vi"):
        values = [row for _, row in read_review_sheet(FORMS / f"Phieu_{name}_Day_Du.xlsx")]
        if len(values) != 728:
            raise ValueError(f"Unexpected form size for {name}")
        reviewed[name] = dict(valid_numeric=sum(row["grade"].strip() in {"0", "1", "2"} for row in values),
                              blanks=sum(not row["grade"].strip() for row in values))
    candidates = {(r["question_id"], r["doc_id"]): int(r["candidate_grade"])
                  for r in read_csv(ATLAS / "relevance_judgments.csv")}
    candidate_qids = {q for q, _ in candidates}
    pool_pairs = {(q, d) for q, docs in blind.items() for d in docs}
    assessed = Counter()
    for row in rankings:
        qid = row["question_id"]
        if row["repeat"] == 1 and qid in candidate_qids:
            assessed[row["method"]] += sum((qid, d["doc_id"]) in candidates for d in row["ranking"])
    evidence = dict(
        selection_salt=SALT, selection_basis="prompt category only; no rank, label or metric",
        priority_questions=len(selected), priority_pool_pairs=priority_pairs, strata=QUOTAS,
        pool_pairs=len(pool_pairs), candidate_pairs=len(candidates),
        candidate_pairs_in_pool=len(set(candidates) & pool_pairs),
        pool_pairs_without_candidate_grade=len(pool_pairs - set(candidates)),
        human_forms=reviewed, reviewed_gold_available=False,
        candidate_eval_questions=len(candidate_qids), ranking_slots_per_method=10 * len(candidate_qids),
        known_candidate_positive_slots=dict(assessed),
        unknown_slots_treated_as_zero_in_original_exploratory_metrics={
            method: 10 * len(candidate_qids) - assessed[method] for method in ("E1", "E2", "E3")},
        draft_rule_table_status="Aggregate CSV only in source ZIP; omitted because pair-level labels and method cannot be verified",
    )
    out.mkdir(parents=True, exist_ok=True)
    save_csv(out / "UU_TIEN_THAM_DINH_24.csv", plan[0].keys(), plan)
    write_json(out / "EVIDENCE_REVIEW.json", evidence)
    print(f"{len(selected)} priority questions, {priority_pairs} of 728 blind pairs, "
          f"{evidence['pool_pairs_without_candidate_grade']} pairs without candidate grades")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    prepare(parser.parse_args().output)
