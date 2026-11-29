# Kiểm toán atlas-20261115

**Dữ liệu chính thức** là snapshot **2.853 SKU MongoDB Atlas** do tác giả xác nhận. Run CSV 6.377 SKU chỉ là thử nghiệm lịch sử. Bảng lịch sử tái lập được nhưng không dùng làm kết quả chính hay bằng chứng nhân quả về thay đổi corpus.

| Kiểm tra | Kết quả |
|---|---|
| Đầu vào | SHA-256 của JSON Atlas, CSV chuẩn hoá, mã chuẩn hoá và các đầu vào trong manifest đều khớp. Tập ID từ JSON bằng tập ID đã index. |
| Raw | 450 lượt, 150/cấu hình, 0 lỗi, 20 ứng viên và 10 SKU duy nhất mỗi lượt. 0 lỗi không xác lập SLA vì benchmark không có deadline theo truy vấn. Hash của ba tệp raw khớp trước/sau kiểm toán. |
| Thứ hạng | Top 10 theo cấu hình–câu giữ nguyên qua ba vòng. 150/150 cặp E2/E3 có cùng thứ tự 20 ứng viên. 1.500 bản ghi kết quả E3 đều có score hữu hạn. |
| Chỉ số | Tính độc lập năm chỉ số xếp hạng từ raw và nhãn đề xuất, cùng mean, median, p95 nội suy tuyến tính, min và max của từng vòng và toàn run. 11 tệp bảng, báo cáo Markdown và LaTeX cũ khớp SHA-256 với bản tái tạo. Bốn PNG khớp SHA-256; bốn PDF khớp sau kết xuất, bỏ qua khác biệt metadata ngày tạo. |
| Phạm vi nhãn | 26 câu có 30 đề xuất dương tính, 25 SKU đích phân biệt và 5 SKU dùng lại ở nhiều câu. Tái tạo khớp catalog, 50 câu, nhãn đề xuất, danh sách đối chiếu nhãn và hai tệp cấu hình/manifest snapshot. Cả hai tác giả chưa chấm. |
| Chấm mù | Hợp ba top 10 ở vòng đầu gồm 728 cặp. Pool cũ 731 cặp do thêm ba SKU đích ứng viên nằm ngoài mọi top 10. Hai phiếu dùng đúng 728 cặp và không có nhãn đề xuất. |
| Bằng chứng công bằng | Raw chứng minh cùng ứng viên sau RRF cho E2/E3. Danh sách vector trung gian của E2/E3 không được lưu riêng. Hai đường đọc cùng index và cách query được xác minh từ mã nguồn đã băm. |

## Sai lệch và giới hạn khoa học

- **Công thức nhánh từ khóa.** Trong `BM25Search._calculate_bm25`, tử là `tf × (k1+1)`, mẫu là `1 + k1 × (1−b+b×|D|/avgdl)`. Okapi BM25 chuẩn có `tf` ở vị trí hằng số `1`. Phần đóng góp theo tf ở đây tăng tuyến tính khi chiều dài cố định. Phương pháp cần gọi là **biến thể BM25 theo mã repo**. E2–E1 đo đồng thời việc thêm nhánh đó và hợp nhất RRF. [Robertson và Zaragoza](https://www.ccs.neu.edu/home/vip/teach/IRcourse/IR_surveys/robertson_foundations.pdf)
- **Cỡ mẫu.** 50 là số câu đã chạy. 150 lượt/cấu hình là ba lần lặp kỹ thuật để đo latency; điểm chất lượng hiện dùng 26 câu ở vòng đầu. Dùng lại SKU làm giảm tính độc lập. CI cần tính theo câu hoặc cụm câu sau thẩm định.
- **Nhãn đề xuất chưa đầy đủ.** Phép tính cũ dùng nhãn dương mức 1 và coi SKU không có trong danh sách đề xuất là 0. Vì vậy mẫu số Recall và IDCG chỉ đại diện tập đề xuất. Kết quả sau chấm pool vẫn phụ thuộc độ sâu và hệ thống cung cấp pool. Ba cặp thêm của pool cũ thuộc Q010/Q014/Q019. Xem ID trong tệp bằng chứng sau vòng độc lập. [Buckley và cộng sự](https://www.nist.gov/publications/bias-and-limits-pooling-large-collections)
- **Lựa chọn câu.** Tập chấm khám phá gồm 12 câu INCI, 5 đặc điểm, 3 loại da, 2 diễn đạt khác, 2 so sánh và 2 nhiều tài liệu. Các câu được tạo quanh SKU đã biết, thường có tên, hãng hoặc dung tích. Có thể thuận lợi cho khớp mặt chữ. 15 câu mở, 5 câu dự kiến thiếu nguồn và 4 câu mất đối chiếu bằng chứng hiện chỉ tham gia latency. Q013 vắng SKU; Q018/Q024/Q026 thiếu tên nơi sản xuất. Chưa có bằng chứng về phân bố truy vấn người dùng hoặc khả năng từ chối khi thiếu nguồn.
- **Ngoại suy và timing.** Một cấu hình CPU, một snapshot, seed cố định, chạy tuần tự có warm-up. Thời gian không bao gồm HTTP, tải đồng thời, cold-start hoặc LLM. Không suy ra ảnh hưởng của 380 SKU có cờ hoặc tác động của mỗi thay đổi dữ liệu từ so sánh hai snapshot.

Bằng chứng đầu vào, so sánh hash, thống kê dataset và lỗi phạm vi pool nằm trong [audit_evidence.json](audit_evidence.json). Chạy lại từ gốc bằng `python -X utf8 research/ssrc_2026/atlas_snapshot/tools/audit_atlas.py`. GitNexus 1.6.12 nhận diện hai caller trực tiếp của hàm tính metric cũ trong tổng hợp và kiểm chứng, risk LOW. Kết quả theo tên `rerank` trả nhiều triển khai với quan hệ chưa giải hết, nên đã kiểm bằng đường gọi mã và thử chẩn đoán riêng. Các hàm baseline và runtime không được chỉnh sửa.
