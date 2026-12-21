"""RAGAS benchmark, stage C: seed variance for Faithfulness + bootstrap CIs for retrieval metrics.

    python ai-service-flask/scripts/eval_ragas_seeds.py --run-dir <run dir> [--seeds 42,123,2026] [--bootstrap-seed 42] [--n-boot 10000]

Reads <run-dir>/stage_a.json and <run-dir>/seed-N/stage_b.json (produced by
eval_ragas_judge.py --seed N --metrics faithfulness), writes seeds_summary.json and seeds_summary.md
into <run-dir>. Standard library only, no network.
"""
from __future__ import annotations

import argparse
import json
import random
import statistics
import sys
from datetime import date
from pathlib import Path

CONFIGS = ("semantic", "hybrid_rrf", "hybrid_rerank")
METRICS = ("hit@5", "mrr@10", "ndcg@10", "precision@5", "recall@10")
PAIRS = (("semantic", "hybrid_rrf"), ("hybrid_rrf", "hybrid_rerank"))
FAITH_PAIRS = PAIRS + (("semantic", "hybrid_rerank"),)
ROW_LABELS = {"hit@5": "Hit@5", "mrr@10": "MRR@10", "ndcg@10": "nDCG@10",
              "precision@5": "Precision@5 (labels)", "recall@10": "Recall@10 (labels)"}


def _percentile(sorted_vals: list[float], q: float) -> float:
    """Simple rule: element at index int(q * (n - 1)) of the sorted list."""
    return sorted_vals[int(q * (len(sorted_vals) - 1))]


def bootstrap_ci(values: list[float], n_boot: int, seed: int, alpha: float = 0.05) -> dict:
    """Percentile bootstrap CI of the mean (resample len(values) items with replacement)."""
    if not values:
        raise ValueError("values must not be empty")
    rng = random.Random(seed)
    n = len(values)
    means = sorted(sum(values[rng.randrange(n)] for _ in range(n)) / n for _ in range(n_boot))
    return {"mean": sum(values) / n, "lo": _percentile(means, alpha / 2), "hi": _percentile(means, 1 - alpha / 2)}


def paired_bootstrap_diff(a: list[float], b: list[float], n_boot: int, seed: int, alpha: float = 0.05) -> dict:
    """Paired bootstrap of mean(b) - mean(a); each resample uses the same case indices for both."""
    if not a or len(a) != len(b):
        raise ValueError("a and b must be non-empty and the same length")
    rng = random.Random(seed)
    n = len(a)
    d = [y - x for x, y in zip(a, b)]
    diffs = []
    for _ in range(n_boot):
        diffs.append(sum(d[rng.randrange(n)] for _ in range(n)) / n)
    diffs.sort()
    return {"diff": sum(d) / n, "lo": _percentile(diffs, alpha / 2), "hi": _percentile(diffs, 1 - alpha / 2),
            "p_le_zero": sum(1 for x in diffs if x <= 0) / n_boot}


def seed_stats(per_seed: dict) -> dict:
    vals = [v for v in per_seed.values() if v is not None]
    if not vals:
        return {"mean": None, "std": None, "min": None, "max": None, "n_seeds": 0}
    return {"mean": statistics.fmean(vals), "std": statistics.stdev(vals) if len(vals) >= 2 else 0.0,
            "min": min(vals), "max": max(vals), "n_seeds": len(vals)}


def _by_config(stage_a: dict) -> dict[str, list[dict]]:
    out = {}
    for cfg in CONFIGS:
        out[cfg] = sorted((s for s in stage_a["samples"] if s["config"] == cfg), key=lambda s: s["case_id"])
    return out


def retrieval_table(stage_a: dict, n_boot: int, seed: int) -> dict:
    by_cfg = _by_config(stage_a)
    table: dict = {"configs": {}, "paired": {}}
    for cfg, rows in by_cfg.items():
        if not rows:
            continue
        entry = {m: bootstrap_ci([r["id_metrics"][m] for r in rows], n_boot, seed) for m in METRICS}
        entry["latency_s_mean"] = statistics.fmean(r["latency_s"] for r in rows)
        entry["n"] = len(rows)
        table["configs"][cfg] = entry
    for first, second in PAIRS:
        ra, rb = by_cfg.get(first, []), by_cfg.get(second, [])
        if not ra or not rb:
            continue
        if [r["case_id"] for r in ra] != [r["case_id"] for r in rb]:
            raise ValueError(f"case ids differ between {first} and {second}")
        table["paired"][f"{second}-{first}"] = {
            m: paired_bootstrap_diff([r["id_metrics"][m] for r in ra], [r["id_metrics"][m] for r in rb], n_boot, seed)
            for m in METRICS}
    return table


def faithfulness_by_seed(run_dir: Path, seeds: list[int]) -> dict:
    out = {cfg: {"per_seed": {}, "n_valid": {}} for cfg in CONFIGS}
    for s in seeds:
        path = Path(run_dir) / f"seed-{s}" / "stage_b.json"
        if not path.exists():
            print(f"warning: {path} missing, seed {s} skipped", file=sys.stderr)
            continue
        agg = json.loads(path.read_text(encoding="utf-8")).get("aggregate", {})
        for cfg in CONFIGS:
            f = (agg.get(cfg) or {}).get("faithfulness") or {}
            out[cfg]["per_seed"][s] = f.get("mean")
            out[cfg]["n_valid"][s] = f.get("n_valid")
    for cfg in CONFIGS:
        out[cfg]["stats"] = seed_stats(out[cfg]["per_seed"])
    return out


def faithfulness_paired(run_dir: Path, seeds: list[int], n_boot: int, seed: int) -> dict:
    """Paired bootstrap over queries of the per-query Faithfulness averaged over the judge seeds."""
    scores: dict[tuple[str, str], list[float]] = {}
    for s in seeds:
        path = Path(run_dir) / f"seed-{s}" / "stage_b.json"
        if not path.exists():
            continue
        for row in json.loads(path.read_text(encoding="utf-8")).get("samples", []):
            if row.get("faithfulness") is not None:
                scores.setdefault((row["config"], row["case_id"]), []).append(row["faithfulness"])
    out = {}
    for first, second in FAITH_PAIRS:
        cases = sorted(c for cfg, c in scores if cfg == first and (second, c) in scores)
        if cases:
            a, b = ([statistics.fmean(scores[(cfg, c)]) for c in cases] for cfg in (first, second))
            out[f"{second}-{first}"] = {**paired_bootstrap_diff(a, b, n_boot, seed), "n": len(cases)}
    return out


def _ci(d: dict) -> str:
    return f"{d['mean']:.3f} [{d['lo']:.3f}; {d['hi']:.3f}]"


def render_markdown(summary: dict) -> str:
    p, ret, faith = summary["params"], summary["retrieval"], summary["faithfulness"]
    n = p["n_cases"]
    cfgs = [c for c in CONFIGS if c in ret["configs"]]
    seeds_used = sorted({s for c in faith.values() for s in c["per_seed"]})
    lines = ["# RAGAS benchmark: seed variance and bootstrap confidence intervals", "",
             f"- Date: {date.today().isoformat()}", f"- n = {n} queries",
             f"- Faithfulness judge seeds: {', '.join(map(str, seeds_used)) if seeds_used else 'none found'}",
             f"- Bootstrap: seed {p['bootstrap_seed']}, {p['n_boot']} resamples, 95% percentile CI", "",
             "## Table 1. Metrics per configuration", "",
             "| Metric | " + " | ".join(cfgs) + " |", "|---|" + "---|" * len(cfgs)]
    for m in METRICS:
        lines.append(f"| {ROW_LABELS[m]} | " + " | ".join(_ci(ret["configs"][c][m]) for c in cfgs) + " |")
    cells = []
    for c in cfgs:
        st = faith[c]["stats"]
        if st["mean"] is None:
            cells.append("n/a")
            continue
        txt = f"{st['mean']:.3f} ± {st['std']:.3f}"
        nv = [v for v in faith[c]["n_valid"].values() if v is not None]
        if nv and min(nv) < n:
            txt += f" (n_valid {min(nv)}/{n})"
        cells.append(txt)
    k = max((faith[c]["stats"]["n_seeds"] for c in cfgs), default=0)
    lines.append(f"| Faithfulness (mean ± std, {k} seeds) | " + " | ".join(cells) + " |")
    lines.append("| Retrieval latency, mean s/query | " + " | ".join(f"{ret['configs'][c]['latency_s_mean']:.2f}" for c in cfgs) + " |")
    lines += ["", "## Table 2. Faithfulness per judge seed", "", "| Seed | " + " | ".join(cfgs) + " |", "|---|" + "---|" * len(cfgs)]
    if not seeds_used:
        lines.append("| n/a | " + " | ".join("n/a" for _ in cfgs) + " |")
    for s in seeds_used:
        row = []
        for c in cfgs:
            v = faith[c]["per_seed"].get(s)
            nv = faith[c]["n_valid"].get(s)
            row.append("n/a" if v is None else f"{v:.3f} (n={nv}/{n})")
        lines.append(f"| {s} | " + " | ".join(row) + " |")
    names = [f"{b} − {a}" for a, b in PAIRS]
    keys = [f"{b}-{a}" for a, b in PAIRS]
    lines += ["", "## Table 3. Paired differences (bootstrap over queries)", "",
              "| Metric | " + " | ".join(names) + " |", "|---|---|---|"]
    for m in METRICS:
        row = []
        for key in keys:
            d = ret["paired"].get(key, {}).get(m)
            row.append("n/a" if d is None else f"{d['diff']:+.3f} [{d['lo']:.3f}; {d['hi']:.3f}], P(≤0)={d['p_le_zero']:.2f}")
        lines.append(f"| {ROW_LABELS[m]} | " + " | ".join(row) + " |")
    faith_paired = summary.get("faithfulness_paired") or {}
    if faith_paired:
        lines += ["", "## Table 4. Paired Faithfulness differences (per-query mean over judge seeds, bootstrap over queries)", "",
                  "| Pair | Difference [95% CI] | P(≤0) | n |", "|---|---|---|---|"]
        for a, b in FAITH_PAIRS:
            d = faith_paired.get(f"{b}-{a}")
            if d:
                lines.append(f"| {b} − {a} | {d['diff']:+.3f} [{d['lo']:.3f}; {d['hi']:.3f}] | {d['p_le_zero']:.2f} | {d['n']} |")
    lines += ["", "## Method", "",
              f"- Retrieval is deterministic for a fixed query, so seeds do not change Hit/MRR/nDCG/Precision. The uncertainty comes from the {n}-query sample, hence a percentile bootstrap over queries (seed {p['bootstrap_seed']}, {p['n_boot']} resamples; CI bounds are the sorted-resample values at index int(q*(n_boot-1))). Paired differences resample the same query indices for both configurations; P(≤0) is the share of resamples with a difference ≤ 0.",
              "- Faithfulness is re-judged by the LLM on the SAME stage-A answers under each seed at temperature 0, so the spread (sample std over seeds) measures judge variance only, not generator variance. Means are over valid (non-NaN) samples."]
    return "\n".join(lines) + "\n"


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--run-dir", required=True)
    ap.add_argument("--seeds", default="42,123,2026")
    ap.add_argument("--bootstrap-seed", type=int, default=42)
    ap.add_argument("--n-boot", type=int, default=10000)
    args = ap.parse_args()
    run_dir = Path(args.run_dir)
    seeds = [int(x) for x in args.seeds.split(",") if x.strip()]
    stage_a = json.loads((run_dir / "stage_a.json").read_text(encoding="utf-8"))
    n_cases = len({s["case_id"] for s in stage_a["samples"]})
    summary = {"params": {"seeds": seeds, "bootstrap_seed": args.bootstrap_seed, "n_boot": args.n_boot, "n_cases": n_cases},
               "retrieval": retrieval_table(stage_a, args.n_boot, args.bootstrap_seed),
               "faithfulness": faithfulness_by_seed(run_dir, seeds),
               "faithfulness_paired": faithfulness_paired(run_dir, seeds, args.n_boot, args.bootstrap_seed)}
    (run_dir / "seeds_summary.json").write_text(json.dumps(summary, ensure_ascii=False, indent=1), encoding="utf-8")
    md = render_markdown(summary)
    (run_dir / "seeds_summary.md").write_text(md, encoding="utf-8")
    try:
        print(md)
    except UnicodeEncodeError:
        print(md.encode("ascii", "replace").decode())


if __name__ == "__main__":
    main()
