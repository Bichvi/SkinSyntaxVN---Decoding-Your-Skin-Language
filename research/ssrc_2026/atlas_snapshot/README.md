# Benchmark trên danh mục xuất từ MongoDB Atlas

Đây là corpus chính thức 2.853 SKU của SSRC-II'2026 theo xác nhận của tác giả. [Gói kiểm toán và thẩm định](audit/README.md) ghi kết quả đã tái kiểm tra, hai phiếu chấm mù và bản LaTeX cập nhật. Kết quả kỹ thuật của run atlas-20261115 được giữ tại đường dẫn gốc.

Đầu vào là `../atlas_san_pham.json` do tác giả cung cấp. [Snapshot manifest](snapshot_manifest.json) ghi SHA-256 và phạm vi. File JSON gốc và CSV chuẩn hoá có quy tắc gitignore cục bộ. Bộ phân tích chỉ lưu các cột cần cho thí nghiệm. ID lấy từ Extended JSON `ma_san_pham.$numberLong`. `loai_san_pham` lấy phần cuối của cây danh mục khi thiếu tên nhóm trực tiếp. `thanh_phan` và `thanh_phan_full` ánh xạ sang hai trường thành phần của benchmark. Thông tin người cập nhật tag, metadata quản trị, trạng thái kho và URL ảnh nằm ngoài dữ liệu index.

Toàn bộ 2.853 bản ghi trong file được giữ, gồm 380 có cờ `test_dataset` và `needs_verification=true`. Tất cả có `trang_thai=active`. Kết quả mô tả nội dung bản xuất này, gồm cả nhóm dữ liệu thử nghiệm. File có mã thương hiệu, xuất xứ và nơi sản xuất, chưa có bảng ánh xạ xác minh tên các mã. Ba trường tên tương ứng để trống. Không nối với bản CSV lịch sử để điền.

Benchmark giữ nguyên văn bản 50 câu và cùng cấu hình E1–E3. Đối chiếu nhãn giữ nguyên khi trùng ID, tên sau chuẩn hoá và giá trị bằng chứng. Một câu cần nhiều SKU chỉ đủ điều kiện khi kiểm lại được toàn bộ tài liệu đích. Có 26 câu và 30 nhãn ứng viên đủ điều kiện. Q013 vắng SKU. Q018, Q024 và Q026 cần tên nước sản xuất. Các câu này vẫn tham gia đo latency. Xem [đối chiếu nhãn](label_recheck.csv).

## Tái chạy

Chạy từ thư mục gốc repo. Tái dùng Docker image `skinsyntax-ai-service` với chính xác các revision mô hình đã ghi trong manifest. Lệnh prepare chỉ dùng khi chưa có thư mục snapshot đã chuẩn bị, thí dụ ở checkout dùng để tái lập với cùng bản xuất và bộ câu hỏi gốc. Khi đã có snapshot chưa thay đổi, bắt đầu từ lệnh Docker và dùng run ID mới.

```powershell
python -X utf8 research/ssrc_2026/scripts/prepare_atlas.py
powershell -NoProfile -ExecutionPolicy Bypass -File research/ssrc_2026/scripts/run_benchmark.ps1 -RunId atlas-replication-01 -Atlas
python -X utf8 research/ssrc_2026/scripts/analyze_atlas.py --run-id atlas-replication-01
python -X utf8 research/ssrc_2026/scripts/plot_results.py --metrics-dir research/ssrc_2026/atlas_snapshot/results/metrics/atlas-replication-01 --out-dir research/ssrc_2026/atlas_snapshot/results/figures/atlas-replication-01
python -X utf8 research/ssrc_2026/scripts/report_atlas.py --run-id atlas-replication-01
python -X utf8 research/ssrc_2026/scripts/atlas_latex.py --run-id atlas-replication-01
```

Container ngắt mạng, đọc repo và chỉ ghi một mount kết quả raw. Cần dữ liệu raw của run lịch sử `main-20261115` để tái tính so sánh trên đúng các câu đủ nhãn ở cả hai snapshot.
