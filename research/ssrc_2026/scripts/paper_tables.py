"""Render data tables for the report from CSV and the captured run manifest."""
import argparse
import json
from pathlib import Path

from benchmark import ROOT, read_csv
from summarize import METRICS

LABELS = ("P@5", "R@5", "MRR@10", "nDCG@5", "Hit@5")


def table(headers, rows):
    lines = [headers, ["---"] * len(headers), *rows]
    return "\n".join("| " + " | ".join(str(value).replace("|", "/") for value in row) + " |"
                     for row in lines)


def fmt(value, places=3):
    return f"{float(value):.{places}f}".replace(".", ",")


def sign(value, places=4):
    return f"{float(value):+.{places}f}".replace(".", ",")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--run-id", required=True)
    parser.add_argument("--metrics-dir", type=Path, required=True)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    run = ROOT / "results/raw" / args.run_id
    manifest = json.loads((run / "manifest.json").read_text(encoding="utf-8"))
    corpus = json.loads((run / "corpus.json").read_text(encoding="utf-8"))
    metrics = args.metrics_dir
    quality = read_csv(metrics / "quality.csv")
    latency = read_csv(metrics / "latency.csv")
    cols = ("mean_ms", "p50_ms", "p95_ms", "min_ms", "max_ms")
    ablation = read_csv(metrics / "ablation.csv")

    env = [
        ["Commit", manifest["git_commit"]], ["Image ID", manifest["image"]],
        ["OS", manifest["os"]], ["Python", manifest["python"]],
        ["Phiên bản thư viện", ", ".join(
            f"{p} {manifest['python_packages'][p]}" for p in ("chromadb", "torch", "sentence-transformers"))],
        ["CPU, thread", manifest["config"]["cpu_threads"]],
        ["Corpus (tài liệu)", corpus["documents"]], ["CSV SHA-256", corpus["source_csv_sha256"]],
        ["Embedding", manifest["embedding"]], ["Reranker", manifest["reranker"]],
        ["CPU thuần, seed", manifest["config"]["seed"]],
        ["Câu hỏi / lần lặp", f"{manifest['questions']} / {manifest['config']['repeats']}"],
    ]
    sections = [
        ("I. Môi trường", table(["Tham số", "Giá trị"], env)),
        ("II. Chất lượng truy xuất", table(["Cấu hình", "n", *LABELS],
            [[r["method"], r["n"], *[fmt(r[key], 4) for key in METRICS]] for r in quality])),
        ("III. Độ trễ (ms)", table(["Cấu hình", "n", "Mean", "p50", "p95", "Min", "Max", "Lỗi"],
            [[r["method"], r["n"], *[fmt(r[key]) for key in cols], r["errors"]] for r in latency])),
        ("IV. Ablation (điểm tuyệt đối và ms)", table(
            ["Cặp", *LABELS, "Δ Mean (ms)", "Δ p50 (ms)", "Δ p95 (ms)"],
            [[r["comparison"], *[sign(r[k + "_delta"]) for k in METRICS],
              *[sign(r[k + "_delta"], 3) for k in cols[:3]]] for r in ablation])),
    ]
    error_path = metrics / "error_cases.csv"
    if error_path.is_file():
        rows = read_csv(error_path)
        sections.append(("V. Trường hợp thiếu ít nhất một SKU trong top 5", table(
            ["Mã", "SKU đích", "E1 hạng đích đầu", "E2", "E3", "E1 / E2 / E3 số đích top 5"],
            [[r["question_id"], r["positive_ids"], *[r[m + "_first_rank"] or "–" for m in ("E1", "E2", "E3")],
              " / ".join(r[m + "_hits_at_5"] for m in ("E1", "E2", "E3"))] for r in rows])))
    args.output.write_text(
        f"# Bảng sinh từ run {args.run_id}\n\n"
        f"Chế độ nhãn: {quality[0]['label_mode']}. Chất lượng lấy lần lặp đầu. "
        "Độ trễ gộp ba lần lặp. Ô hạng trống biểu thị vắng trong top 10.\n\n"
        + "\n\n".join(f"## {title}\n\n{data}" for title, data in sections) + "\n",
        encoding="utf-8")


if __name__ == "__main__":
    main()
