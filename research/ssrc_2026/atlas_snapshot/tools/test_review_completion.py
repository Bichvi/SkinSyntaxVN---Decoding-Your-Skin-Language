"""Synthetic regression checks for missing evidence and the ranking eligibility gate."""
import tempfile
import unittest
from pathlib import Path

from common import save_csv
from human_review import judge_pool, validate_questions
from prepare_full_evidence import MISSING, chunks, plain
from review_sheet import read_review_sheet


class ReviewCompletionTests(unittest.TestCase):
    def test_text_is_complete_across_evidence_chunks(self):
        phrase = "Vitamin B5 & Niacinamide. "
        text = plain("<p>" + phrase * 100 + "</p>")
        self.assertEqual(text, (phrase * 100).strip())
        self.assertEqual("".join(chunks(text)), text)
        self.assertEqual(plain("Unknown"), MISSING)
        self.assertEqual(plain(0), "0")
        self.assertEqual(plain(None), MISSING)

    def test_abstention_requires_exclusion_even_if_marked_answerable(self):
        query = {"Q047": {"question": "Fictional fixture"}}
        item = dict(question="Fictional fixture", answerability="yes", coverage="pool",
                    cluster_id="G", ngoc_confirmed="yes", vi_confirmed="yes", scope_note="fixture")
        with self.assertRaisesRegex(ValueError, "separate abstention"):
            validate_questions({"Q047": item}, query)
        item.update(answerability="no", coverage="excluded")
        validate_questions({"Q047": item}, query)

    def test_missing_grade_can_be_retained_only_when_question_is_excluded(self):
        key = ("F01", "1")
        row = dict(question_id="F01", sku="1", ngoc_grade="", vi_grade="0",
                   adjudicated_grade="", decision_reason="")
        scores_a, scores_b = {key: (None, MISSING)}, {key: (0, "")}
        with self.assertRaisesRegex(ValueError, "Unresolved pair"):
            judge_pool({key: row}, scores_a, scores_b, {"F01": {"coverage": "pool"}})
        grades, qrels, unresolved = judge_pool(
            {key: row}, scores_a, scores_b, {"F01": {"coverage": "excluded"}}
        )
        self.assertEqual(len(grades), 0)
        self.assertEqual(qrels, [])
        self.assertEqual(len(unresolved), 1)
        row["adjudicated_grade"] = "0"
        with self.assertRaisesRegex(ValueError, "both independent grades"):
            judge_pool({key: row}, scores_a, scores_b, {"F01": {"coverage": "excluded"}})

    def test_csv_keeps_zero_and_blank_distinct(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "review.csv"
            rows = [dict(question_id="Q001", sku="1", grade=0), dict(question_id="Q001", sku="2", grade="")]
            save_csv(path, ("question_id", "sku", "grade"), rows)
            self.assertEqual([r["grade"] for _, r in read_review_sheet(path)], ["0", ""])


if __name__ == "__main__":
    unittest.main()
