from __future__ import annotations

from pathlib import Path

import pytest


def test_resolve_out_dir_cases():
    from scripts import eval_ragas_judge as j

    run = Path("runs/x")
    assert j.resolve_out_dir(run, "custom/out", 42) == Path("custom/out")
    assert j.resolve_out_dir(run, None, 42) == run / "seed-42"
    assert j.resolve_out_dir(run, None, None) == run


def test_select_metrics():
    from scripts import eval_ragas_judge as j

    assert j.select_metrics("faithfulness") == ["faithfulness"]
    assert j.select_metrics("context_precision,answer_relevancy,faithfulness") == [
        "llm_context_precision_without_reference", "answer_relevancy", "faithfulness"]
    assert j.select_metrics("faithfulness,context_precision") == ["llm_context_precision_without_reference", "faithfulness"]


@pytest.mark.parametrize("spec", ["bogus", "faithfulness,bogus", ""])
def test_select_metrics_rejects(spec):
    from scripts import eval_ragas_judge as j

    with pytest.raises(SystemExit):
        j.select_metrics(spec)
