"""Build paper figures directly from the benchmark summary CSVs."""
import argparse
from collections import defaultdict
from pathlib import Path

import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt

from benchmark import METHODS, read_csv
from summarize import METRICS

COLORS = {"E1": "#00668c", "E2": "#b45500", "E3": "#502976"}
POINTS = {"E1": "o", "E2": "s", "E3": "^"}
LABELS = ("P@5", "R@5", "MRR@10", "nDCG@5", "Hit@5")


def save(fig, out, name):
    for ext in ("png", "pdf"):
        fig.savefig(out / f"{name}.{ext}", dpi=450, bbox_inches="tight", pad_inches=.05)
    plt.close(fig)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--metrics-dir", type=Path, required=True)
    parser.add_argument("--out-dir", type=Path, required=True)
    args = parser.parse_args()
    args.out_dir.mkdir(parents=True, exist_ok=True)
    quality = {r["method"]: r for r in read_csv(args.metrics_dir / "quality.csv")}
    latency = {r["method"]: r for r in read_csv(args.metrics_dir / "latency.csv")}
    samples = defaultdict(list)
    for row in read_csv(args.metrics_dir / "latency_observations.csv"):
        if not row["error"]:
            samples[row["method"]].append(float(row["latency_ms"]))
    plt.rcParams.update({"font.size": 8, "axes.spines.top": False, "axes.spines.right": False,
                         "pdf.fonttype": 42})
    scoped = quality["E1"]["label_mode"] == "exploratory_catalog_rule"
    title = "Nhãn danh mục ứng viên" if scoped else "Nhãn đã thẩm định"

    fig, ax = plt.subplots(figsize=(3.45, 2.45), layout="constrained")
    for offset, m in enumerate(METHODS, -1):
        ax.bar([i + offset * .23 for i in range(len(METRICS))],
               [float(quality[m][key]) for key in METRICS], .22,
               color=COLORS[m], label=m)
    ax.set(xticks=range(len(METRICS)), xticklabels=LABELS, ylabel="Điểm [0–1]", ylim=(0, 1.05),
           title=f"{title} · n={quality['E1']['n']}")
    ax.legend(loc="upper left", ncols=3, fontsize=7)
    save(fig, args.out_dir, "01_retrieval_quality")

    fig, ax = plt.subplots(figsize=(3.45, 2.4), layout="constrained")
    for offset, (key, label, color) in enumerate(
            [("mean_ms", "Mean", "#00668c"), ("p50_ms", "p50", "#b45500"), ("p95_ms", "p95", "#502976")], -1):
        ax.scatter([i + offset * .16 for i in range(3)],
                   [float(latency[m][key]) for m in METHODS],
                   marker=("o", "s", "^")[offset + 1], label=label, color=color, s=24)
    ax.set(xticks=range(3), xticklabels=METHODS, ylabel="Độ trễ (ms, log₁₀)", yscale="log",
           title=f"n={latency['E1']['n']} lượt / cấu hình", xlim=(-.4, 2.4))
    ax.legend(loc="upper left", ncols=3, fontsize=7)
    save(fig, args.out_dir, "02_latency_summary")

    fig, ax = plt.subplots(figsize=(3.45, 2.45), layout="constrained")
    low = min(min(xs) for xs in samples.values()) / 1.2
    high = max(max(xs) for xs in samples.values()) * 1.2
    for m in METHODS:
        xs = sorted(samples[m])
        ax.step([low, *xs, high], [0, *[i / len(xs) for i in range(1, len(xs) + 1)], 1],
                where="post", color=COLORS[m], label=m)
    ax.set(xlabel="Độ trễ (ms, log₁₀)", ylabel="Tỷ lệ tích lũy", xscale="log",
           ylim=(0, 1.03), title="Phân phối thực nghiệm")
    ax.legend(loc="center", bbox_to_anchor=(.70, .33), fontsize=7)
    save(fig, args.out_dir, "03_latency_ecdf")

    fig, ax = plt.subplots(figsize=(3.45, 2.45), layout="constrained")
    for m in METHODS:
        ax.scatter(float(latency[m]["p50_ms"]), float(quality[m]["ndcg_at_5"]),
                   c=COLORS[m], marker=POINTS[m], label=m)
    ax.set(xlabel="p50 độ trễ (ms, log₁₀)", ylabel="nDCG@5", xscale="log", ylim=(0, 1.05),
           title=title)
    ax.legend(fontsize=7)
    save(fig, args.out_dir, "04_quality_latency_tradeoff")


if __name__ == "__main__":
    main()
