"""Write a Vietnamese report from the verified Atlas summary tables."""
import argparse
import json

from benchmark import read_csv
from paper_tables import fmt, table
from prepare_atlas import ATLAS


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--run-id", default="atlas-20261115")
    args = parser.parse_args()
    run = args.run_id
    root = ATLAS / "results"
    metrics = root / "metrics" / run
    raw = root / "raw" / run
    snapshot = json.loads((ATLAS / "snapshot_manifest.json").read_text(encoding="utf-8"))
    corpus = json.loads((raw / "corpus.json").read_text(encoding="utf-8"))
    manifest = json.loads((raw / "manifest.json").read_text(encoding="utf-8"))
    q = read_csv(metrics / "quality.csv")
    t = read_csv(metrics / "latency.csv")
    c = read_csv(metrics / "matched_historical_comparison.csv")
    a = read_csv(metrics / "ablation.csv")
    metric_cols = ("precision_at_5", "recall_at_5", "mrr_at_10", "ndcg_at_5", "hit_at_5")
    n = snapshot["scored_questions"]
    repeats = manifest["config"]["repeats"]
    f = lambda v: fmt(v, 4)
    quality = table(["Cấu hình", "N", "P@5", "R@5", "MRR@10", "nDCG@5", "Hit@5"],
                    [[row["method"], row["n"], *[f(row[x]) for x in metric_cols]] for row in q])
    latency = table(["Cấu hình", "N", "Mean", "p50", "p95", "Min", "Max", "Lỗi"], [
        [row["method"], row["n"], *[fmt(row[k]) for k in ("mean_ms", "p50_ms", "p95_ms", "min_ms", "max_ms")],
         row["errors"]] for row in t
    ])
    cross_snapshot = table(["Cấu hình", "Recall@5 CSV", "Recall@5 Atlas", "MRR@10 CSV",
                            "MRR@10 Atlas", "nDCG@5 CSV", "nDCG@5 Atlas"],
                           [[row["method"], *[f(row[f"{src}_{key}"])
                                             for key in ("recall_at_5", "mrr_at_10", "ndcg_at_5")
                                             for src in ("historical", "atlas")]] for row in c])
    corpus_text = (f'{corpus["documents"]} SKU có ID duy nhất, gồm {snapshot["test_dataset_marked"]} '
                   'SKU được đánh dấu dữ liệu thử nghiệm và cần xác minh.')
    report = f"""# Kết quả chạy lại trên bản xuất Atlas

Run `{run}` dùng toàn bộ bản xuất Atlas do tác giả cung cấp. {corpus_text}
SHA-256 của bản xuất là `{snapshot["source_sha256"]}`. Chroma được dựng trong RAM ở container ngắt mạng. Các thao tác thực nghiệm đọc file xuất và ghi tệp kết quả cục bộ.

## Thiết kế

Dùng lại E1 vector, E2 vector + BM25/RRF và E3 E2 + CrossEncoder. Mỗi bộ truy xuất lấy 20 ứng viên. E2 và E3 dùng chung 20 ứng viên hợp nhất, lưu top 10. Giữ nguyên văn bản 50 câu, {repeats} lần lặp, seed {manifest["config"]["seed"]}, cùng model và giới hạn 4 CPU như thiết kế trước. Dữ liệu chuẩn hoá có {corpus["unique_categories"]} nhóm theo tên cuối của cây danh mục. Các trường tên thương hiệu, tên xuất xứ thương hiệu và tên nơi sản xuất không có trong bản xuất, nên để trống. Thành phần đầy đủ thiếu ở {corpus["missing_placeholder_counts"]["thanh_phan_day_du"]} SKU.

Có {n} câu đủ bằng chứng cho {snapshot["usable_positive_labels"]} nhãn đích ứng viên theo kiểm tra ID, tên và trường nguồn. Q013 vắng SKU đích. Q018, Q024 và Q026 thiếu tên nước sản xuất. Bốn câu này cùng 20 câu mở hoặc dự kiến thiếu nguồn vẫn có mặt trong phép đo latency. Chất lượng được tính macro trên lần lặp đầu. Nhãn chưa qua thẩm định của tác giả.

## Chất lượng truy xuất trên Atlas

{quality}

Chênh lệch E2–E1 trên tập Atlas là {f(a[0]["recall_at_5_delta"])} điểm Recall@5 và {f(a[0]["mrr_at_10_delta"])} điểm MRR@10. E3–E2 lần lượt là {f(a[1]["recall_at_5_delta"])} và {f(a[1]["mrr_at_10_delta"])}. Kiểm tra dữ liệu xác nhận E2 và E3 dùng cùng thứ tự ứng viên ở từng cặp. Số lần top 10 thay đổi so với lần lặp đầu của E1/E2/E3 là {"/".join(row["ranking_changes_vs_repeat_1"] for row in q)}.

## Độ trễ trong tiến trình (ms)

{latency}

Chỉ số tính trên {sum(int(row["n"]) for row in t)} lượt đo hoàn chỉnh. Mỗi cấu hình có ba câu warm-up nằm ngoài bảng. CrossEncoder có thời gian trung bình {fmt(t[2]["mean_rerank_ms"])} ms, gồm lượt chấm lại các tài liệu giữ để ghi điểm. Số đo áp dụng cho container CPU và tải máy tại thời điểm chạy. Thí nghiệm chỉ đo truy xuất, không đo sinh câu trả lời hoặc độ trễ HTTP.

## So với CSV lịch sử trên cùng {n} câu

{cross_snapshot}

Điểm lịch sử được tính lại từ top 10 đã lưu với chính {n} câu và {snapshot["usable_positive_labels"]} nhãn dùng cho Atlas. Khác biệt giữa hai snapshot có thể phản ánh đồng thời số SKU, nội dung, nhóm hàng, metadata còn thiếu và nhóm dữ liệu thử nghiệm. Các so sánh E2–E1 và E3–E2 trong cùng snapshot kiểm soát corpus. Nhóm tác giả vẫn cần thẩm định nhãn trước khi dùng điểm chất lượng làm kết luận bài báo.

[Manifest chạy](raw/{run}/manifest.json) · [Bảng đầy đủ](metrics/{run}/paper_tables.md) · [So sánh cùng câu](metrics/{run}/matched_historical_comparison.csv) · [Biểu đồ](figures/{run}/04_quality_latency_tradeoff.pdf)
"""
    path = root / f"REPORT_{run}.md"
    path.write_text(report, encoding="utf-8")
    print(path)


if __name__ == "__main__":
    main()
