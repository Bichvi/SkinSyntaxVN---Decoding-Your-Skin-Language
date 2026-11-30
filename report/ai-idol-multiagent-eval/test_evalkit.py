import json
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import evalkit as ek


def _j(acc, nat, app, com, pref=None):
    return {"accuracy": acc, "naturalness": nat, "appeal": app, "compliance": com}


def _judge(x, y, preferred):
    return {"X": dict(zip(("accuracy", "naturalness", "appeal", "compliance"), x)),
            "Y": dict(zip(("accuracy", "naturalness", "appeal", "compliance"), y)),
            "preferred": preferred}


class EvalKitTests(unittest.TestCase):
    def test_stratified_pick_reproducible_and_balanced(self):
        products = [{"id": f"{c}{i}", "category": c} for c in "abc" for i in range(20)]
        a = ek.stratified_pick(products, 30, 20261126)
        b = ek.stratified_pick(products, 30, 20261126)
        self.assertEqual([p["id"] for p in a], [p["id"] for p in b])
        self.assertEqual(len(a), 30)
        for c in "abc":
            self.assertEqual(sum(1 for p in a if p["category"] == c), 10)

    def test_stratified_pick_fills_from_large_strata(self):
        products = ([{"id": f"a{i}", "category": "a"} for i in range(2)]
                    + [{"id": f"b{i}", "category": "b"} for i in range(2)]
                    + [{"id": f"c{i}", "category": "c"} for i in range(40)])
        out = ek.stratified_pick(products, 30, 1)
        self.assertEqual(len(out), 30)
        self.assertEqual(len({p["id"] for p in out}), 30)

    def test_is_complete(self):
        ok = {"ingredients": "water", "description": "d", "usage": "u", "price": 100}
        self.assertTrue(ek.is_complete(ok))
        self.assertFalse(ek.is_complete({**ok, "usage": "UNKNOWN"}))
        self.assertFalse(ek.is_complete({**ok, "ingredients": " unknown "}))
        self.assertFalse(ek.is_complete({**ok, "price": 0}))
        self.assertFalse(ek.is_complete({**ok, "description": ""}))

    def test_pending_items_skips_done(self):
        with tempfile.TemporaryDirectory() as t:
            tmp = Path(t)
            (tmp / "1").mkdir()
            (tmp / "1" / "A_single.md").write_text("x", encoding="utf-8")
            self.assertEqual(ek.pending_items(["1", "2"], "A_single", tmp), ["2"])

    def test_metrics_empty_script(self):
        self.assertEqual(ek.length_metrics(""),
                         {"words": 0, "est_seconds": 0.0, "in_length": False})

    def test_length_metrics_range(self):
        m = ek.length_metrics(" ".join(["tu"] * 300))
        self.assertEqual(m["est_seconds"], 120.0)
        self.assertTrue(m["in_length"])

    def test_changed_pct(self):
        self.assertEqual(ek.changed_pct("abc def", "abc def"), 0.0)
        self.assertGreater(ek.changed_pct("aaaaaaaa", "zzzzzzzz"), 90)

    def test_parse_judge_valid(self):
        d = _judge((5, 4, 3, 2), (1, 2, 3, 4), "X")
        out = ek.parse_judge("Here is my verdict: " + json.dumps(d) + " thanks")
        self.assertEqual(out["preferred"], "X")
        self.assertEqual(out["Y"]["compliance"], 4)

    def test_parse_judge_invalid(self):
        d = _judge((5, 4, 3, 2), (1, 2, 3, 4), "X")
        del d["X"]["compliance"]
        self.assertIsNone(ek.parse_judge(json.dumps(d)))
        d2 = _judge((5, 4, 3, 7), (1, 2, 3, 4), "X")
        self.assertIsNone(ek.parse_judge(json.dumps(d2)))
        self.assertIsNone(ek.parse_judge("no json here"))

    def test_parse_judge_integral_float(self):
        d = _judge((5, 4, 3, 2), (1, 2, 3, 4), "X")
        d["X"]["accuracy"] = 4.0
        out = ek.parse_judge(json.dumps(d))
        self.assertEqual(out["X"]["accuracy"], 4)
        self.assertIsInstance(out["X"]["accuracy"], int)
        for bad in (7.0, 0.0, 3.5):
            d2 = _judge((5, 4, 3, 2), (1, 2, 3, 4), "X")
            d2["Y"]["appeal"] = bad
            self.assertIsNone(ek.parse_judge(json.dumps(d2)))
        d3 = _judge((5, 4, 3, 2), (1, 2, 3, 4), "X")
        d3["X"]["appeal"] = True
        self.assertIsNone(ek.parse_judge(json.dumps(d3)))

    def test_combine_swapped_agree(self):
        first = _judge((5, 5, 5, 5), (1, 1, 1, 1), "X")   # P=X
        second = _judge((3, 3, 3, 3), (3, 3, 3, 1), "Y")  # P=Y
        out = ek.combine_swapped(first, second)
        self.assertEqual(out["winner"], "P")
        self.assertEqual(out["P"]["accuracy"], 4.0)
        self.assertEqual(out["P"]["compliance"], 3.0)
        self.assertEqual(out["Q"]["compliance"], 2.0)

    def test_combine_swapped_disagree_is_tie(self):
        first = _judge((5, 5, 5, 5), (1, 1, 1, 1), "X")
        second = _judge((5, 5, 5, 5), (1, 1, 1, 1), "X")
        self.assertEqual(ek.combine_swapped(first, second)["winner"], "tie")

    def test_paired_drops_missing(self):
        rows = [
            {"pid": "1", "arm": "A_single", "m": 1.0}, {"pid": "1", "arm": "B2_council", "m": 2.0},
            {"pid": "2", "arm": "A_single", "m": 1.0}, {"pid": "2", "arm": "B2_council", "m": None},
            {"pid": "3", "arm": "A_single", "m": 3.0}, {"pid": "3", "arm": "B2_council", "m": 4.0},
        ]
        x, y = ek.paired(rows, "m", "A_single", "B2_council")
        self.assertEqual((x, y), ([1.0, 3.0], [2.0, 4.0]))

    def test_wilcoxon_all_equal(self):
        s = ek.wilcoxon_summary([1.0, 2.0, 3.0], [1.0, 2.0, 3.0])
        self.assertEqual(s["p"], 1.0)
        self.assertEqual(s["n"], 3)

    def test_mcnemar_exact(self):
        s = ek.mcnemar_exact([True, True, True, False], [False] * 4)
        self.assertEqual((s["b"], s["c"]), (3, 0))
        self.assertAlmostEqual(s["p"], 0.25)

    def test_sign_test(self):
        self.assertEqual(ek.sign_test(0, 0), 1.0)
        self.assertAlmostEqual(ek.sign_test(3, 0), 0.25)


if __name__ == "__main__":
    unittest.main()
