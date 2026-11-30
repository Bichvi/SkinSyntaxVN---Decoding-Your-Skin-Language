# Hướng dẫn thẩm định và gán nhãn

Lâm Nguyễn Mỹ Ngọc và Vũ Bích Vi dùng cùng snapshot CSV và làm độc lập. Sao chép `evaluation_questions.csv` thành `reviewed_questions.csv`, và `results/metrics/annotation_pool.csv` thành `reviewed_qrels.csv`. Pool được xáo trong từng câu và ẩn phương pháp, hạng và điểm. Dùng `relevance_judgments.csv` để đối chiếu bằng chứng sau vòng chấm độc lập. Trong Excel, dùng Data → From Text/CSV với UTF-8, giữ cột mã ở dạng Text.

1. Đọc câu hỏi, xác định phạm vi SKU hoặc thuộc tính và tách từng yêu cầu bằng chứng. Khi thống nhất, điền `reviewer_answerability` là `yes`, `partial`, `no` hoặc `ambiguous`. Q046–Q050 cần xác nhận thực sự thiếu nguồn.
2. Mở dòng CSV theo `ma_san_pham`. Đặt **0** nếu dòng không trả lời được phần nào hoặc là biến thể sai. Đặt **1** nếu hỗ trợ trực tiếp một yêu cầu bắt buộc. Đặt **2** nếu hỗ trợ trực tiếp toàn bộ câu hỏi. Ví dụ Q027 cần hai SKU CeraVe, một SKU hỗ trợ một vế nên chấm 1. Để trống khi chưa đọc hoặc chưa quyết định. Ghi trích đoạn và tên trường vào `evidence_value`.
3. Mỗi tác giả điền mã ẩn danh và điểm vào cột tương ứng. Tính tỷ lệ đồng thuận và Cohen kappa có trọng số trên cặp cùng chấm trước khi phân xử. Đối chiếu nguồn khi bất đồng, ghi điểm thống nhất vào `adjudicated_grade` và ghi lý do. Giữ cả hai điểm ban đầu.
4. Bổ sung SKU tìm được ngoài top 10. Với câu cố định, kiểm tra biến thể về phiên bản, kích cỡ và cách đặt tên. Với câu mở, tìm thêm bằng alias hoặc lọc trường. Chỉ điền `reviewer_complete_qrels=yes` khi có bằng chứng danh sách dương tính đầy đủ trong phạm vi và tất cả kết quả top 10 của ba cấu hình đã chấm. Nếu chỉ phủ pool, đánh dấu `no`; Recall và IDCG đầy đủ chưa xác lập.
5. Chốt đáp án tham chiếu dựa vào catalog và ghi mốc snapshot. Câu cần dữ liệu ngoài snapshot có thể dùng để chấm hành vi báo thiếu dữ kiện. Nếu chỉ bổ sung điểm, giữ nguyên ID, câu hỏi và thứ tự. Nếu sửa câu hỏi, tạo một bộ mới và chạy lại ranking.

Q022 yêu cầu đúng trường `loai_da` dù tiêu đề gợi ý khác. Bằng chứng catalog mô tả sản phẩm và cần được đối chiếu riêng nếu tác giả muốn diễn giải về hiệu quả lâm sàng.
