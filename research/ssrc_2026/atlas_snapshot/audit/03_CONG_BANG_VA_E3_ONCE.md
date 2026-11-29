# Kiểm tra công bằng và thiết kế E3 một lượt

E1/E2/E3 cùng một Chroma HNSW L2 trong RAM, 2.853 tài liệu, embedding chuẩn hoá, 50 truy vấn gốc, vector top 20 và đầu ra top 10. Không dùng bộ lọc hay viết lại truy vấn. Cùng seed, một process, lịch xáo qua ba vòng, ba truy vấn warm-up mỗi cấu hình và không cache thứ hạng. E2 thêm top 20 từ khóa nếu có và RRF alpha 0,6, hằng số 60. E2 và E3 có cùng thứ tự 20 ứng viên sau RRF trong **150/150** cặp. Vector trung gian của E2/E3 không có field riêng trong log. Cùng đường gọi vector được xác nhận qua mã `benchmark.py::Retrieval.search` khớp hash. Không có điều chỉnh siêu tham số trong run.

## Hai lượt chấm của E3

Wrapper `LangChainCrossEncoderReranker.rerank` gọi compressor chấm 20 cặp để chọn 10 rồi gọi lại scorer trên 10 kết quả đó để ghi điểm. Thứ tự do lần đầu quyết định. Trên **một truy vấn tổng hợp** với đúng mô hình cache, bộ đếm ghi E3 **[20, 10]** cặp và E3 một lượt **[20]**. Top 10 cùng thứ tự và chênh lệch tuyệt đối lớn nhất giữa logit đã lưu bằng 0 trên mẫu này. Log giữ lần đầu bộ đếm sai kiểu Pydantic và lần chạy lại thành công với `BaseCrossEncoder`. [Log chẩn đoán](rerank_smoke.log)

## Cấu hình độc lập E3-once

`tools/rerank_once.py::ScoreOnce` chấm 20 cặp một lần, stable-sort giảm dần theo logit, giữ thứ tự RRF khi hoà điểm rồi lấy top 10 và lưu điểm đã tính. Giữ nguyên model, tokenizer, truncation, batch backend, precision, thiết bị và ngân sách top 20/top 10. Giảm 30 xuống 20 cặp dự đoán theo mã. Chưa có độ trễ E3-once trên tập nghiên cứu.

Chốt cấu hình và kiểm tra parity trên tập chẩn đoán tách biệt trước khi so sánh chính thức. Dùng run riêng, giữ E3 gốc và không điều chỉnh tham số theo kết quả 50 câu. Log danh sách ứng viên, số lượt gọi, số cặp, top 10, chênh điểm, wall time và CPU của rerank và truy xuất. Đo interleaved hai biến thể với cùng image, máy, corpus, lịch và warm-up. Nếu có khác biệt thứ hạng, ghi rõ bao nhiêu câu và xem tài liệu nào mới xuất hiện để bổ sung chấm mù. Kết quả chẩn đoán hiện chỉ xác minh cơ chế một lượt.
