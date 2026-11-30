"""Render an IEEEtran-compatible results insert from the verified Atlas CSVs."""
import argparse

from benchmark import read_csv
from paper_tables import fmt
from prepare_atlas import ATLAS


def latex_rows(rows):
    return "\n".join(" & ".join(str(x) for x in row) + r" \\" for row in rows)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--run-id", default="atlas-20261115")
    run = parser.parse_args().run_id
    root = ATLAS / "results"
    metrics = root / "metrics" / run
    quality = read_csv(metrics / "quality.csv")
    latency = read_csv(metrics / "latency.csv")
    quality_lines = latex_rows(
        [r["method"], *[fmt(r[key], 4) for key in
                       ("precision_at_5", "recall_at_5", "mrr_at_10", "ndcg_at_5", "hit_at_5")]]
        for r in quality
    )
    latency_lines = latex_rows(
        [r["method"], *[fmt(r[key], 2) for key in ("mean_ms", "p50_ms", "p95_ms", "min_ms", "max_ms")]]
        for r in latency
    )
    report = r"""% Chèn vào bản thảo IEEEtran dùng engine hỗ trợ tiếng Việt. Dữ liệu: @RUN@.
\section{Phương pháp nghiên cứu}
Nghiên cứu đo tầng truy xuất trên bản xuất Atlas ngày 15/11/2026 gồm 2853 SKU, trong đó 380 có cờ dữ liệu thử nghiệm và cần xác minh. Mỗi SKU tạo một tài liệu từ các trường catalog đã chuẩn hoá. Các trường tên thương hiệu, xuất xứ và nơi sản xuất được để trống do bản xuất chỉ chứa mã. Chroma HNSW L2 chạy trong RAM ở container ngắt mạng, giới hạn bốn CPU. Embedding dùng static MRL đa ngôn ngữ. E1 lấy top 20 theo khoảng cách vector. E2 kết hợp top 20 vector và top 20 BM25 bằng RRF. E3 dùng mMARCO CrossEncoder trên 20 ứng viên đầu của E2. Cả ba cấu hình lưu top 10. Dữ liệu và mô hình được giữ chung trong mỗi phép so sánh.

Giữ nguyên 50 câu tiếng Việt từ lần chạy trên CSV lịch sử. Có 26 câu với 30 nhãn ứng viên giữ được bằng chứng trong Atlas. Các câu còn lại dùng để đo thời gian. Ba vòng chạy tuần tự với thứ tự xáo theo seed 20261115. Ba câu warm-up riêng mỗi cấu hình được loại khỏi số đo. Các chỉ số xếp hạng lấy trung bình theo 26 câu ở vòng đầu. Độ trễ đo trong tiến trình, gồm embedding, truy xuất và tái xếp hạng nếu áp dụng.

\section{Kết quả và thảo luận}
Bảng~\ref{tab:ssrc_atlas_quality} là kết quả khám phá trên nhãn ứng viên, chưa có xác minh của tác giả. Bảng~\ref{tab:ssrc_atlas_latency} gộp 150 lượt truy xuất mỗi cấu hình. Điểm Atlas và CSV lịch sử cần được đối chiếu trên cùng 26 câu đủ nhãn ở cả hai snapshot. Khác biệt giữa snapshot có thể đồng thời phản ánh kích thước tập SKU, loại hàng, nội dung và độ đầy đủ của metadata. Bài đo chỉ đánh giá truy xuất và chưa có đánh giá câu trả lời chatbot.

\begin{table}[!t]
\caption{Chất lượng truy xuất khám phá trên @N@ câu}
\label{tab:ssrc_atlas_quality}
\centering
\footnotesize
\setlength{\tabcolsep}{3pt}
\begin{tabular}{@{}lrrrrr@{}}
\hline
Mã & P@5 & R@5 & MRR@10 & nDCG@5 & Hit@5 \\
\hline
@QUALITY@
\hline
\end{tabular}
\end{table}

\begin{table}[!t]
\caption{Độ trễ truy xuất (ms), 150 lượt mỗi cấu hình}
\label{tab:ssrc_atlas_latency}
\centering
\footnotesize
\setlength{\tabcolsep}{3pt}
\begin{tabular}{@{}lrrrrr@{}}
\hline
Mã & Mean & p50 & p95 & Min & Max \\
\hline
@LATENCY@
\hline
\end{tabular}
\end{table}

\section{Kết luận}
Phép đo ngoại tuyến so sánh ba cấu hình truy xuất trên cùng bản xuất Atlas và ghi 450 lượt truy xuất. Cần thẩm định nhãn để kết luận về chất lượng trên các câu hỏi có SKU đích, đồng thời đánh giá câu trả lời và độ trễ đầu cuối nếu mở rộng phạm vi nghiên cứu.
"""
    output = root / f"EXPERIMENT_{run}.tex"
    output.write_text(report.replace("@RUN@", run).replace("@N@", quality[0]["n"])
                      .replace("@QUALITY@", quality_lines).replace("@LATENCY@", latency_lines),
                      encoding="utf-8")
    print(output)


if __name__ == "__main__":
    main()
