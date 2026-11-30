import os
import sys
import unittest
from types import SimpleNamespace
from unittest.mock import patch


SERVICE_DIR = os.path.dirname(os.path.dirname(__file__))
if SERVICE_DIR not in sys.path:
    sys.path.insert(0, SERVICE_DIR)

import script_council
from script_council import council_agent_specs, council_log_lines, run_script_council

FINAL = "Xin chào các bạn, hôm nay Syna giới thiệu một sản phẩm dịu nhẹ cho làn da nhạy cảm của bạn nhé. " * 2
DRAFT = "Bản nháp ban đầu của biên kịch, còn thô và chưa được biên tập lại gì cả."
PAYLOAD = {"source": {"name": "Serum B5", "purpose": "live_only"}}


def fake_build(kickoff):
    def build(payload, on_task_done=None):
        crew = SimpleNamespace(kickoff=lambda inputs=None: kickoff(on_task_done))
        return crew, payload["source"]
    return build


class PureHelperTests(unittest.TestCase):
    def test_lines_have_steps_and_metrics(self):
        specs = council_agent_specs()
        lines = council_log_lines("abc", specs, 10.0, [11.5, 13.0], ["hello world", "hello there"], "hello there", "live_only", "P")
        self.assertIn("step=1/2", lines[0])
        self.assertIn("agent=writer", lines[0])
        self.assertIn("duration_ms=1500", lines[0])
        self.assertIn("output_chars=11", lines[0])
        self.assertIn("step=2/2", lines[1])
        self.assertIn("agent=editor", lines[1])
        self.assertIn("duration_ms=1500", lines[1])
        self.assertIn("total_ms=3000", lines[2])

    def test_changed_pct(self):
        specs = council_agent_specs()
        same = council_log_lines("a", specs, 0, [1, 2], ["same text", "same text"], "same text", "x", "p")
        self.assertIn("editor_changed_pct=0.0", same[-1])
        diff = council_log_lines("a", specs, 0, [1, 2], ["draft one", "final two!"], "final two!", "x", "p")
        pct = float(diff[-1].rsplit("=", 1)[1])
        self.assertGreater(pct, 0)

    def test_missing_callbacks_use_na(self):
        lines = council_log_lines("a", council_agent_specs(), 0, [], ["d", "f"], "f", "x", "p", end=2.0)
        self.assertIn("duration_ms=n/a", lines[0])
        self.assertIn("total_ms=2000", lines[-1])


class RunCouncilLoggingTests(unittest.TestCase):
    def test_success_logs_each_step(self):
        def kickoff(cb):
            cb(SimpleNamespace(raw=DRAFT))
            cb(SimpleNamespace(raw=FINAL))
            return SimpleNamespace(raw=FINAL, tasks_output=[SimpleNamespace(raw=DRAFT), SimpleNamespace(raw=FINAL)])

        with patch("script_council.build_script_council", fake_build(kickoff)):
            with self.assertLogs("ai_idol.script_council", level="INFO") as cm:
                script = run_script_council(PAYLOAD, request_id="req123")
        self.assertEqual(script, FINAL.strip())
        text = "\n".join(cm.output)
        print("\n".join(cm.output))
        self.assertIn("req=req123 start purpose=live_only", text)
        self.assertIn("step=1/2 agent=writer", text)
        self.assertIn("step=2/2 agent=editor", text)
        self.assertIn("req=req123 done total_ms=", text)
        self.assertNotIn("Xin chào", text)
        self.assertNotIn("Bản nháp", text)

    def test_failure_logs_warning_and_reraises(self):
        def kickoff(cb):
            raise RuntimeError("boom secret")

        with patch("script_council.build_script_council", fake_build(kickoff)):
            with self.assertLogs("ai_idol.script_council", level="WARNING") as cm:
                with self.assertRaises(RuntimeError):
                    run_script_council(PAYLOAD, request_id="r9")
        text = "\n".join(cm.output)
        self.assertIn("failed", text)
        self.assertIn("completed_steps=0", text)
        self.assertIn("error=RuntimeError", text)
        self.assertNotIn("boom secret", text)


if __name__ == "__main__":
    unittest.main()
