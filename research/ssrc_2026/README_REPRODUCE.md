# Tái lập benchmark SSRC-II'2026

Chạy từ thư mục gốc Git bằng PowerShell. Phép đo dùng CSV lịch sử trong repo và tạo lại index Chroma trong RAM. Danh mục Atlas mà nhóm dùng có khoảng 2.000 sản phẩm theo tác giả và nằm ngoài snapshot này. Container nghiên cứu ngắt mạng, chỉ đọc repository và ghi trong `results/raw`. Các câu được xếp hạng bằng mô hình thật từ cache, không có API sinh câu trả lời.

## Kiểm tra tài nguyên

```powershell
git rev-parse HEAD
Get-FileHash -Algorithm SHA256 database/data_clean_final.csv
docker image inspect skinsyntax-ai-service --format '{{.Id}}'
python --version
```

Lượt báo cáo dùng commit `ead7e0a6d1f5be5c79c449a6bef6458dcf62da2c`, Docker image ID `sha256:716a4271563cdc402a8b57f8f91b8910dd40a14db0149275aa8884f60a65fb2f`. CSV phải khớp SHA-256 trong `results/raw/main-20261115/corpus.json`. Image phải chứa các revision model trong `configs/benchmark.json`. Nếu image này không có trên máy, tái sử dụng bản lưu image của nhóm hoặc dựng một image thí nghiệm riêng với phiên bản thư viện và snapshot đã ghi, rồi đối chiếu manifest trước khi diễn giải. Dockerfile gốc lấy revision mặc định tại thời điểm build nên image mới có thể cho môi trường khác. Hướng dẫn phần này giả định có image và cache sẵn.

## Chạy lại

Bộ CSV câu hỏi ban đầu đã đóng băng. Để tái tạo vào vị trí khác và đối chiếu hai hash, dùng thư mục mới.

```powershell
python -X utf8 research/ssrc_2026/scripts/prepare_questions.py --out-dir research/ssrc_2026/results/questions-rebuilt
Get-FileHash -Algorithm SHA256 research/ssrc_2026/results/questions-rebuilt/evaluation_questions.csv
Get-FileHash -Algorithm SHA256 research/ssrc_2026/evaluation_questions.csv
powershell -NoProfile -ExecutionPolicy Bypass -File research/ssrc_2026/scripts/run_benchmark.ps1 -RunId replication-01
```

Đặt run ID mới cho từng lần. Bài đo 3 lần lặp gồm 450 quan sát và 9 truy vấn warm-up. Model/index build lấy thời gian riêng. Số thread, seed, tham số top-K và revision nằm trong JSON. `logs/<run-id>.log` ghi thời điểm, lệnh Docker và exit code. Dữ liệu raw nằm trong `results/raw/<run-id>/` gồm manifest, thống kê corpus và từng quan sát với ứng viên, kết quả, điểm và thời gian các giai đoạn.

## Tổng hợp và sinh hình

Dùng Python 3.12 có Matplotlib và NumPy theo `requirements.txt`. Cài vào virtualenv nếu môi trường chưa có. Chọn thư mục đầu ra mới khi lặp.

```powershell
python -m pip install -r research/ssrc_2026/requirements.txt
python -X utf8 research/ssrc_2026/scripts/summarize.py --run-id replication-01 --out-dir research/ssrc_2026/results/metrics-replication-01
python -X utf8 research/ssrc_2026/scripts/paper_tables.py --run-id replication-01 --metrics-dir research/ssrc_2026/results/metrics-replication-01 --output research/ssrc_2026/results/metrics-replication-01/paper_tables.md
python -X utf8 research/ssrc_2026/scripts/plot_results.py --metrics-dir research/ssrc_2026/results/metrics-replication-01 --out-dir research/ssrc_2026/results/figures-replication-01
```

Để tái phân tích run lưu kèm, dùng `--run-id main-20261115`. Pipeline phân tích kiểm tra đúng hash câu hỏi và snapshot, đủ cặp cấu hình × câu × lặp, E2/E3 cùng tập ứng viên và không có lỗi. `quality.csv` mặc định dùng nhãn SKU ứng viên đã lưu kèm. `retrieved_rankings.csv` chứa trường grade trống cho tài liệu chưa chấm. `error_cases.csv` so sánh các trường hợp thiếu ít nhất một đích trong top 5. `latency_by_repeat.csv` lưu từng vòng và `latency_observations.csv` lưu từng lượt.

Sau khi hai tác giả thẩm định theo [hướng dẫn](annotation_guidelines.md), chạy riêng phép tổng hợp đã thẩm định:

```powershell
python -X utf8 research/ssrc_2026/scripts/summarize.py --run-id main-20261115 --out-dir research/ssrc_2026/results/metrics-reviewed --reviewed-questions research/ssrc_2026/reviewed_questions.csv --reviewed-qrels research/ssrc_2026/reviewed_qrels.csv
```

Để so sánh với Atlas, dùng bản xuất chỉ chứa trường catalog do nhóm cung cấp và lưu ở vùng nghiên cứu, đóng băng mã định danh mới, đề xuất/chấm lại nhãn theo bản xuất rồi chạy lại cả ba cấu hình trên snapshot đó. Nếu đề tài chỉ dựa vào snapshot lịch sử, ghi rõ nguồn này trong tiêu đề bảng, phương pháp và giới hạn.

## Tích hợp LaTeX

Dùng `05_LATEX_EXPERIMENT_SECTION.tex` với lớp IEEEtran hai cột và engine đã hỗ trợ tiếng Việt của bản thảo, thí dụ XeLaTeX cùng font Unicode có đủ glyph. Chép tệp vào dự án bản thảo và dùng `\input{05_LATEX_EXPERIMENT_SECTION}` ở vị trí bắt đầu phần Phương pháp. Đặt lại numbering theo nội dung trước đó và kiểm tra float khi ghép. Các bảng đã dùng `tabular` chuẩn. Có thể chèn PDF vector từ `results/figures/` với `graphicx` và `width=\columnwidth`.

## Lượt chạy trên bản xuất Atlas

Xem [hướng dẫn riêng cho bản xuất Atlas](atlas_snapshot/README.md) và [báo cáo lượt chạy mới](atlas_snapshot/results/REPORT_atlas-20261115.md).
