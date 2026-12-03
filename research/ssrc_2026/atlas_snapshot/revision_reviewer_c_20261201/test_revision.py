"""Tests use synthetic identifiers only, never study judgments."""
import concurrent.futures
import sys
import unittest
from pathlib import Path
sys.path.insert(0,str(Path(__file__).parent))
from audit_revision import percentile
from benchmark_full_once import CALLS,PerRequestTrace
from score_reviewed_run import require_complete_scope,bind_grades

class RevisionTests(unittest.TestCase):
    def test_unjudged_is_not_a_negative(self):
        with self.assertRaisesRegex(ValueError,"unjudged"):
            require_complete_scope("F01",{"product_1","product_2"},{"product_1":2})
        require_complete_scope("F01",{"product_1","product_2"},{"product_1":2,"product_2":0})

    def test_decision_cannot_change_independent_grade(self):
        key=("F01","1")
        decision={key:dict(question_id="F01",sku="1",ngoc_grade="2",vi_grade="2",adjudicated_grade="2",decision_reason="")}
        with self.assertRaisesRegex(ValueError,"Independent"):
            bind_grades({key:0},{key:2},decision)

    def test_percentile_linear_interpolation(self):
        self.assertEqual(percentile([0,10],.95),9.5)
        self.assertEqual(percentile([3],.025),3)

    def test_concurrent_trace_is_request_local(self):
        class Backend:
            def score(self,pairs):
                return [float(i) for i in range(len(pairs))]
        scorer=PerRequestTrace(Backend())
        def run(n):
            calls=[];token=CALLS.set(calls)
            try:
                self.assertEqual(len(scorer.score([("q","d")]*n)),n)
                return calls
            finally: CALLS.reset(token)
        with concurrent.futures.ThreadPoolExecutor(max_workers=4) as ex:
            self.assertEqual(list(ex.map(run,[1,20,10,3])),[[1],[20],[10],[3]])

if __name__=="__main__":
    unittest.main()

