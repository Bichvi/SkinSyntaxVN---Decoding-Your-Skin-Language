# Kế hoạch vận hành thu thập phản hồi

## Trước đợt khảo sát

1. Chọn commit triển khai và không đổi câu hỏi giữa đợt; nếu cần đổi, tăng version.
2. Cấu hình `SURVEY_PARTICIPANT_SECRET` riêng cho môi trường thu thập; không ghi giá trị vào repository.
3. Kiểm tra customer, staff và admin bằng tài khoản test đã tách biệt.
4. Xác định khoảng thời gian, số người mục tiêu theo vai trò, tiêu chí tham gia/loại và cách tuyển người.
5. Thông báo mục đích, dữ liệu thu thập, quyền bỏ qua và cách xử lý góp ý.

## Kịch bản ngắn cho người tham gia

- Customer recommendation: hoàn thành hồ sơ/khảo sát da, nhận routine, đọc sản phẩm và phần giải thích, sau đó trả lời `recommendation-v3`.
- Customer SYNA gửi câu hỏi tư vấn và đọc phản hồi thành công rồi chọn “Đánh giá trải nghiệm” trong khung chat để trả lời `syna-chat-v3`. Lời chào, tải lại lịch sử, lỗi và phản hồi dự phòng không mở lời mời.
- Customer account: trải nghiệm các thao tác tài khoản cần thiết cho nhu cầu mua sắm, sau đó trả lời `customer-account-v3`.
- Staff: hoàn thành một tác vụ được phân công trong dashboard, sau đó trả lời `staff-workspace-v2`.
- Admin: xem dashboard và hoàn thành một thao tác quản trị phù hợp, sau đó trả lời `admin-workspace-v2`.

Với những câu có lựa chọn “Chưa sử dụng / Không áp dụng”, người tham gia có thể chọn lựa chọn này nếu chưa trải nghiệm nội dung được hỏi. Ghi nhận riêng số lượt chọn và dùng số câu có điểm khi tính kết quả của từng câu.

Không yêu cầu người tham gia trả lời cho chatbot, livestream hoặc mua hàng nếu họ chưa thực hiện luồng đó.

## Trong đợt khảo sát

- Không hướng dẫn người tham gia chọn mức cao/thấp.
- Ghi riêng số người được mời và số người từ chối nếu nghiên cứu cần response rate; hệ thống hiện không lưu skip lên server để tôn trọng tối thiểu hóa dữ liệu.
- Không sửa/xóa response thật. Dữ liệu test phải dùng tài khoản fixture và database thử nghiệm riêng.
- Kiểm tra dashboard định kỳ, nhưng không kết luận sớm khi mẫu còn nhỏ.

## Kết thúc đợt

1. Đóng khoảng thời gian bằng bộ lọc dashboard.
2. Xuất CSV tổng hợp và CSV phản hồi; lưu cùng commit, ngày xuất và tiêu chí loại.
3. Đối chiếu số người, lượt khảo sát và câu trả lời.
4. Phân tích theo question ID/version/role/feature; báo phân bố 1–5, cỡ mẫu và tỷ lệ mức 4–5.
5. Rà soát góp ý để loại thông tin cá nhân vô tình được nhập trước khi chia sẻ artifact nghiên cứu.
6. Ghi giới hạn lấy mẫu và không đồng nhất Likert với accuracy/relevance của recommendation.
