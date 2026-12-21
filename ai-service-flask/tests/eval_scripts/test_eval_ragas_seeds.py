from __future__ import annotations

import json

import pytest

from scripts import eval_ragas_seeds as seeds


def test_bootstrap_ci_constant_and_bounds():
    r = seeds.bootstrap_ci([0.5] * 10, 200, 1)
    assert r["lo"] == r["hi"] == r["mean"] == 0.5
    vals = [0.0, 1.0, 0.0, 1.0, 1.0, 0.0, 0.5, 0.25]
    r = seeds.bootstrap_ci(vals, 500, 1)
    assert r["lo"] <= r["mean"] <= r["hi"]


def test_bootstrap_ci_seed_behaviour_and_empty():
    vals = [0.0, 1.0, 0.0, 1.0, 1.0, 0.0, 0.5, 0.25]
    assert seeds.bootstrap_ci(vals, 300, 7) == seeds.bootstrap_ci(vals, 300, 7)
    a, b = seeds.bootstrap_ci(vals, 300, 1), seeds.bootstrap_ci(vals, 300, 2)
    assert (a["lo"], a["hi"]) != (b["lo"], b["hi"])
    with pytest.raises(ValueError):
        seeds.bootstrap_ci([], 10, 1)


def test_paired_bootstrap_diff():
    a = [0.1, 0.5, 0.9, 0.3]
    r = seeds.paired_bootstrap_diff(a, [x + 0.1 for x in a], 200, 3)
    assert r["diff"] == pytest.approx(0.1)
    assert r["lo"] == pytest.approx(0.1, abs=1e-9) and r["hi"] == pytest.approx(0.1, abs=1e-9)
    assert r["p_le_zero"] == 0
    with pytest.raises(ValueError):
        seeds.paired_bootstrap_diff([1.0], [1.0, 2.0], 10, 1)


def test_seed_stats():
    s = seeds.seed_stats({1: 0.6, 2: 0.7, 3: 0.8})
    assert s["mean"] == pytest.approx(0.7) and s["std"] == pytest.approx(0.1)
    assert s["n_seeds"] == 3 and s["min"] == 0.6 and s["max"] == 0.8
    assert seeds.seed_stats({1: 0.6})["std"] == 0.0
    s = seeds.seed_stats({1: 0.6, 2: None, 3: 0.8})
    assert s["n_seeds"] == 2 and s["mean"] == pytest.approx(0.7)
    assert seeds.seed_stats({1: None})["mean"] is None


def _stage_a():
    vals = {"R01": {"semantic": 1.0, "hybrid_rrf": 1.0, "hybrid_rerank": 1.0},
            "R02": {"semantic": 0.0, "hybrid_rrf": 0.5, "hybrid_rerank": 1.0}}
    samples = []
    for cid in ("R02", "R01"):  # deliberately out of order
        for cfg in seeds.CONFIGS:
            v = vals[cid][cfg]
            samples.append({"case_id": cid, "config": cfg, "latency_s": 1.0 if cid == "R01" else 3.0,
                            "id_metrics": {m: v for m in seeds.METRICS}})
    return {"samples": samples}


def test_retrieval_table_means_and_pairing():
    t = seeds.retrieval_table(_stage_a(), 100, 42)
    assert t["configs"]["semantic"]["hit@5"]["mean"] == pytest.approx(0.5)
    assert t["configs"]["hybrid_rrf"]["mrr@10"]["mean"] == pytest.approx(0.75)
    assert t["configs"]["hybrid_rerank"]["ndcg@10"]["mean"] == pytest.approx(1.0)
    assert t["configs"]["semantic"]["latency_s_mean"] == pytest.approx(2.0)
    # R01 pair: (1.0,1.0), R02 pair: (0.0,0.5) -> mean diff 0.25 only if aligned by case_id
    assert t["paired"]["hybrid_rrf-semantic"]["hit@5"]["diff"] == pytest.approx(0.25)
    assert t["paired"]["hybrid_rerank-hybrid_rrf"]["hit@5"]["diff"] == pytest.approx(0.25)


def _stage_b(means, n_valid=30):
    return {"aggregate": {c: {"faithfulness": {"mean": m, "n_valid": n_valid, "n_nan": 30 - n_valid}}
                          for c, m in zip(seeds.CONFIGS, means)}}


def test_faithfulness_by_seed_and_main(tmp_path, monkeypatch, capsys):
    (tmp_path / "stage_a.json").write_text(json.dumps(_stage_a()), encoding="utf-8")
    for s, means in ((42, (0.6, 0.7, 0.8)), (123, (0.8, 0.9, 1.0))):
        d = tmp_path / f"seed-{s}"
        d.mkdir()
        (d / "stage_b.json").write_text(json.dumps(_stage_b(means)), encoding="utf-8")

    f = seeds.faithfulness_by_seed(tmp_path, [42, 123, 2026])
    assert f["semantic"]["per_seed"] == {42: 0.6, 123: 0.8}
    assert f["semantic"]["stats"]["mean"] == pytest.approx(0.7)

    monkeypatch.setattr("sys.argv", ["x", "--run-dir", str(tmp_path), "--n-boot", "200"])
    seeds.main()
    md = (tmp_path / "seeds_summary.md").read_text(encoding="utf-8")
    assert "0.700 ± 0.141" in md
    assert "Table 3" in md and "Hit@5" in md
    data = json.loads((tmp_path / "seeds_summary.json").read_text(encoding="utf-8"))
    assert data["params"]["n_boot"] == 200 and data["params"]["n_cases"] == 2


def test_main_without_seed_outputs(tmp_path, monkeypatch):
    (tmp_path / "stage_a.json").write_text(json.dumps(_stage_a()), encoding="utf-8")
    monkeypatch.setattr("sys.argv", ["x", "--run-dir", str(tmp_path), "--n-boot", "50"])
    seeds.main()
    assert "n/a" in (tmp_path / "seeds_summary.md").read_text(encoding="utf-8")


def _write_scores(tmp_path, seed, scores):
    d = tmp_path / f"seed-{seed}"
    d.mkdir()
    samples = [{"case_id": cid, "config": cfg, "faithfulness": v}
               for cid, row in scores.items() for cfg, v in zip(seeds.CONFIGS, row)]
    (d / "stage_b.json").write_text(json.dumps({**_stage_b((0.5, 0.5, 0.5)), "samples": samples}), encoding="utf-8")


def test_faithfulness_paired_averages_seeds_and_aligns_cases(tmp_path):
    _write_scores(tmp_path, 1, {"R02": (0.0, 0.4, 0.8), "R01": (1.0, 1.0, 1.0)})
    _write_scores(tmp_path, 2, {"R01": (1.0, 1.0, 1.0), "R02": (0.2, 0.6, 1.0)})
    p = seeds.faithfulness_paired(tmp_path, [1, 2, 99], 200, 42)
    assert set(p) == {"hybrid_rrf-semantic", "hybrid_rerank-hybrid_rrf", "hybrid_rerank-semantic"}
    # R02 seed means: 0.1, 0.5, 0.9; R01 is 1.0 everywhere
    assert p["hybrid_rrf-semantic"]["diff"] == pytest.approx(0.2)
    assert p["hybrid_rerank-semantic"]["diff"] == pytest.approx(0.4)
    assert p["hybrid_rrf-semantic"]["n"] == 2
    assert p["hybrid_rrf-semantic"]["lo"] == pytest.approx(0.0) and p["hybrid_rrf-semantic"]["hi"] == pytest.approx(0.4)


def test_faithfulness_paired_skips_case_missing_in_either_config(tmp_path):
    _write_scores(tmp_path, 1, {"R01": (0.5, 0.6, 0.7), "R02": (0.1, None, 0.9)})
    p = seeds.faithfulness_paired(tmp_path, [1], 50, 42)
    assert p["hybrid_rrf-semantic"]["n"] == 1 and p["hybrid_rrf-semantic"]["diff"] == pytest.approx(0.1)
    assert p["hybrid_rerank-semantic"]["n"] == 2
    assert seeds.faithfulness_paired(tmp_path, [99], 50, 42) == {}


def test_main_writes_faithfulness_paired_table(tmp_path, monkeypatch):
    (tmp_path / "stage_a.json").write_text(json.dumps(_stage_a()), encoding="utf-8")
    _write_scores(tmp_path, 42, {"R01": (0.5, 0.6, 0.7), "R02": (0.1, 0.2, 0.3)})
    monkeypatch.setattr("sys.argv", ["x", "--run-dir", str(tmp_path), "--n-boot", "50"])
    seeds.main()
    assert "Table 4" in (tmp_path / "seeds_summary.md").read_text(encoding="utf-8")
    data = json.loads((tmp_path / "seeds_summary.json").read_text(encoding="utf-8"))
    assert data["faithfulness_paired"]["hybrid_rerank-semantic"]["diff"] == pytest.approx(0.2)
