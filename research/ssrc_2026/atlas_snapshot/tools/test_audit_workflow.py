"""Synthetic regression checks for metric and adjudication logic."""
import tempfile
import unittest
from argparse import Namespace
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch

import human_review as review
from common import METHODS, probability_metrics, read_csv, save_csv
from rerank_once import ScoreOnce


class WorkflowTests(unittest.TestCase):
    def test_agreement_ordinal_and_undefined(self):
        result = review.agreement([(0, 0), (2, 2), (0, 2), (2, 0), (None, 1)])
        self.assertEqual(result["n_paired"], 4)
        self.assertEqual(result["exact_agreement"], .5)
        self.assertEqual(result["linear_weighted_kappa"], 0)
        self.assertIsNone(review.agreement([(1, 1)])["linear_weighted_kappa"])

    def test_metrics_allow_no_positive_and_use_grades(self):
        metrics = probability_metrics(["x", "b", "c"], {"b": 1, "c": 2, "d": 2})
        self.assertEqual(metrics["precision_at_5"], .4)
        self.assertEqual(metrics["recall_at_5"], 2 / 3)
        self.assertEqual(metrics["mrr_at_10"], .5)
        self.assertLess(metrics["ndcg_at_5"], 1)
        none = probability_metrics(["a"], {"a": 0})
        self.assertIsNone(none["ndcg_at_5"])
        self.assertIsNone(none["recall_at_5"])
        self.assertEqual(none["hit_at_5"], 0)

    def test_bootstrap_cluster_guard(self):
        self.assertEqual(review.paired_bootstrap({i: [.3] for i in range(9)}), (None, None))
        lo, hi = review.paired_bootstrap({i: [.5] for i in range(10)}, iterations=200)
        self.assertEqual((lo, hi), (.5, .5))

    def test_stable_score_once(self):
        scorer = SimpleNamespace(score=lambda pairs: [0, 1, 1])
        docs = [SimpleNamespace(content=name) for name in ("A", "B", "C")]
        results = ScoreOnce(scorer).rerank("demo", docs, top_n=2)
        self.assertEqual([x.content for x in results], ["B", "C"])
        self.assertEqual(results[0].rerank_score, 1)

    def test_two_independent_submissions_and_adjudication(self):
        queries = {qid: {"question": f"Fictional {qid}"} for qid in ("F01", "F02")}
        keys = {(qid, str(number)) for qid in queries for number in range(1, 11)}
        raw = [dict(repeat=1, method=m, question_id=qid,
                    ranking=[{"doc_id": f"product_{i}"} for i in range(1, 11)])
               for qid in queries for m in METHODS]
        with tempfile.TemporaryDirectory() as root, patch.object(
                review, "frozen_inputs", return_value=(keys, queries, raw, {"raw_sha256": "fiction"})):
            path = Path(root)
            args = Namespace(ngoc=path / "ngoc.csv", vi=path / "vi.csv", out=path / "merged")
            for person, file in enumerate((args.ngoc, args.vi)):
                data = [dict(question_id=qid, sku=sku, grade=person + 1 if (qid, sku) == ("F01", "1") else 0)
                        for qid, sku in sorted(keys, reverse=bool(person))]
                save_csv(file, ("question_id", "sku", "grade"), data)
            review.merge(args)
            args.adjudication = args.out / "pairs_for_adjudication.csv"
            args.questions = args.out / "question_review.csv"
            args.supplement = None
            args.out = path / "scored"
            with self.assertRaisesRegex(ValueError, "Both authors"):
                review.score(args)
            questions = read_csv(args.questions)
            for row in questions:
                row.update(answerability="yes", coverage="complete" if row["question_id"] == "F01" else "pool",
                           cluster_id=row["question_id"], scope_note="Fictional test only",
                           ngoc_confirmed="yes", vi_confirmed="yes")
            save_csv(args.questions, review.QUESTION_COLS, questions)
            decisions = read_csv(args.adjudication)
            first = next(row for row in decisions if review.pair(row) == ("F01", "1"))
            first["adjudicated_grade"] = "2"
            first["decision_reason"] = "Fictional test only"
            save_csv(args.adjudication, review.PAIR_COLS, decisions)
            review.score(args)
            metrics = read_csv(args.out / "human_quality.csv")
            one = next(r for r in metrics if r["coverage"] == "complete" and
                       r["method_or_pair"] == "E1" and r["metric"] == "recall_at_5")
            self.assertEqual(float(one["estimate"]), 1)
            zero_positive = next(r for r in metrics if r["coverage"] == "pool" and
                                 r["method_or_pair"] == "E1" and r["metric"] == "recall_at_5")
            self.assertEqual(zero_positive["n_questions"], "0")
            self.assertEqual(zero_positive["estimate"], "")


if __name__ == "__main__":
    unittest.main()
