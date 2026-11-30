# Đánh giá trải nghiệm người dùng SkinSyntaxVN

Tài liệu này mô tả module khảo sát Likert được triển khai tại nhánh `fix/chatbot-rag-production`, baseline commit `39a548a28f5c015f056b5b4e03281d16bdd7fa39`, ngày 25/11/2026 (Asia/Bangkok). Trạng thái `implemented`, `tested` và `measured` được phân biệt rõ; chưa có kết quả hài lòng của người dùng thật tại thời điểm viết.

## Mục tiêu và phạm vi

Khảo sát đo trải nghiệm và mức độ hài lòng sau khi người dùng đã sử dụng một chức năng. Module hiện được tích hợp tại bốn điểm có luồng thực tế trong source code:

| Vai trò | Chức năng | Điểm mời khảo sát | Điều kiện |
| --- | --- | --- | --- |
| Customer | Gợi ý sản phẩm/routine | `frontend/views/goiy.php` | Chỉ khi trang đã có routine (`$hasRoutine`) |
| Customer | Khu vực tài khoản | `frontend/views/hoso.php` | Customer đã đăng nhập |
| Staff | Công cụ nhân viên | `frontend/views/admin/staff_dashboard.php` | Role `nhanvien` |
| Admin | Không gian quản trị | `frontend/views/admin/dashboard.php` | Role `admin` |

Khảo sát SYNA dành cho Customer đăng nhập xuất hiện trong khung chat sau khi giao diện nhận phản hồi tư vấn thành công. Khảo sát livestream, checkout và Expo chưa nằm trong đợt này.

## Phương pháp khảo sát

- Thang Likert 5 mức: 1 “Hoàn toàn không đồng ý”; 2 “Không đồng ý”; 3 “Trung lập”; 4 “Đồng ý”; 5 “Hoàn toàn đồng ý”.
- Mỗi câu chỉ đo một tiêu chí. Bộ câu hỏi và mã ổn định nằm tại [questionnaire.md](questionnaire.md).
- Người dùng có thể bỏ qua; thao tác bỏ qua không gửi phản hồi lên server.
- Hộp khảo sát recommendation tự mở khi người dùng cuộn đến lời mời sau kết quả. Trình duyệt giới hạn tự mở 14 ngày theo mã giả danh riêng cho tài khoản, vai trò, chức năng và phiên bản. Người dùng có thể mở chủ động bằng nút “Đánh giá trải nghiệm”.
- Danh tính và role do session phía server xác định. Client chỉ gửi interaction ID do server phát, question ID/rating và góp ý.
- Góp ý không bắt buộc, tối đa 1.000 ký tự; giao diện nhắc không nhập thông tin cá nhân hoặc nội dung tư vấn nhạy cảm.

## Quy trình thu thập

1. Người tham gia đăng nhập bằng đúng role và hoàn thành chức năng cần đánh giá.
2. Người điều phối không đọc câu hỏi theo cách dẫn dắt và không chọn đáp án thay người tham gia.
3. Người tham gia chọn đủ năm câu của template, có thể thêm góp ý hoặc bỏ qua.
4. Server kiểm tra CSRF, role, interaction, version, question ID và rating rồi mới lưu.
5. Admin mở “Khảo sát & đánh giá”, đặt bộ lọc thời gian/role/chức năng/version và xuất CSV.
6. Lưu lại commit, khoảng thu thập, tiêu chí loại mẫu và số người được mời (nếu có thể theo dõi ngoài hệ thống) trước khi phân tích.

## Công thức thống kê

Với một câu hỏi (q), (n_q) câu trả lời hợp lệ và rating (r_i \in \{1,2,3,4,5\}):

- Điểm trung bình câu hỏi: `mean(q) = sum(r_i) / n_q`.
- Tỷ lệ hài lòng câu hỏi: `satisfaction(q) = count(r_i >= 4) / n_q * 100%`.
- Phân bố mức (j): `distribution(q,j) = count(r_i = j)`.
- Người tham gia duy nhất trong v2 là số mã HMAC khác nhau trong tập lọc. Nếu có cả v1 và v2, một người có thể mang hai mã. Khi phân tích số người, lọc theo phiên bản.
- Lượt khảo sát: số document response hợp lệ.
- Số câu trả lời: tổng số phần tử `answers`; dữ liệu v1 chỉ đóng góp một câu trả lời tổng hợp.

Dashboard mặc định hiển thị mọi phiên bản để theo dõi đồng thời ba bộ khách hàng v3 và các bộ Staff/Admin v2. Kết quả theo từng câu giữ nguyên `template_id + template_version + role + question_id`. Cỡ mẫu `n` là số câu trả lời có điểm 1–5 của câu đó. Điểm trung bình, trung vị, phân bố và tỷ lệ 4–5 chỉ dùng các điểm trong mẫu này. Tỷ lệ 4–5 là số điểm 4 hoặc 5 chia cho `n`. Trung vị lấy trung bình hai điểm giữa nếu `n` chẵn. Khi `n = 0`, điểm và tỷ lệ được để trống. Lựa chọn “Chưa sử dụng / Không áp dụng” có bộ đếm riêng. JSON chỉ trả điểm và phân bố chung khi bộ lọc có đúng một câu hỏi để tránh gộp thang đo.

Ba bộ khách hàng v3 đo kết quả người dùng tự báo cáo sau khi sử dụng, gồm khả năng quản lý mua sắm, mức độ đáp ứng của tư vấn và độ phù hợp của routine. Giữ nguyên bộ câu hỏi v2 và các bản ghi đã thu. Khi báo cáo, ghi mã bộ câu hỏi, phiên bản, `n` và số lượt Không áp dụng theo từng câu.

## Xuất dữ liệu

Admin có ba lựa chọn tại route `admin_feature_feedback`:

- `CSV tổng hợp` có một hàng cho mỗi câu hỏi theo phiên bản và vai trò, gồm cỡ mẫu, trung bình, trung vị, phân bố, số câu mức 4–5 và tỷ lệ tương ứng.
- `CSV phản hồi` có một hàng cho mỗi câu trả lời và mã người tham gia rút gọn. Tệp loại bỏ ID tài khoản, email và góp ý tự do.
- `JSON`: dữ liệu tổng hợp phục vụ kiểm tra hoặc xử lý tiếp.

Bộ lọc đang chọn được giữ nguyên khi xuất. Các ô CSV bắt đầu bằng `=`, `+`, `-`, `@` được vô hiệu hóa công thức để giảm rủi ro CSV injection.

## Tổ chức khảo sát người dùng thật

- Chốt trước mục tiêu, nhóm vai trò, thời gian thu thập và tiêu chí loại mẫu.
- Mỗi người chỉ đánh giá chức năng họ vừa sử dụng. Với recommendation, yêu cầu hoàn thành khảo sát da và xem kết quả trước khi trả lời.
- Không dùng tài khoản thật của nhóm phát triển để tạo số liệu đẹp. Tài khoản kiểm thử phải được đánh dấu/tách khỏi kỳ thu thập.
- Báo cáo riêng số người tham gia, số lượt khảo sát và số câu trả lời.
- Báo cả phân bố 1–5 và cỡ mẫu; không chỉ báo điểm trung bình.
- Ghi nhận nguy cơ thiên lệch tự chọn, người tham gia lặp lại, mẫu thuận tiện và phạm vi vai trò.
- Chưa kết luận “người dùng hài lòng” cho tới khi có protocol lấy mẫu, cỡ mẫu và dữ liệu thật đủ để bảo vệ kết luận.

## Likert và đánh giá thuật toán là hai lớp khác nhau

Likert đo trải nghiệm chủ quan. Nó không phải relevance ground truth và không chứng minh recommendation chính xác.

Repo có công cụ `ai-service-flask/eval_ranked_recommendations.py` tính Precision@K, Recall@K, F1@K, nDCG@K và MRR@K với nhãn nhị phân. Lệnh chạy là `python ai-service-flask/eval_ranked_recommendations.py cases.json --k 3 5 10`. Mỗi ca cần `relevant_ids` và `ranked_ids`. Thí nghiệm CF ngoại tuyến đã dùng dữ liệu sinh tổng hợp theo `backend/experiments/recommendation_engine_final_audit/evaluation_summary.md`. Các ca RAGAS dùng nhãn suy ra từ quy tắc metadata và mẫu `backend/tests/output/human_evaluation_template.csv` còn thiếu nhãn chấm. Hai nguồn này không xác nhận chất lượng xếp hạng production trên người dùng thật.

Để tính Precision@K, Recall@K, F1@K và nDCG@K cho hệ thống production cần tối thiểu:

1. Tập truy vấn/hồ sơ đại diện được đóng băng.
2. Candidate universe và top-K output tại cùng commit/cấu hình.
3. Relevance judgment độc lập theo product ID; công bố nhãn nhị phân hay graded.
4. Quy tắc xử lý ca không có nhãn dương và độ bao phủ pool chấm nhãn.
5. Tách validation/test nếu dùng nhãn để chọn tham số.

Cho đến khi đủ điều kiện trên, chỉ có thể báo khả năng triển khai metric và kết quả synthetic với disclaimer, không báo độ chính xác của recommendation production.

## Tài liệu liên quan

- [Bộ câu hỏi](questionnaire.md)
- [Schema và tương thích dữ liệu](data-schema.md)
- [Kế hoạch vận hành thu thập](collection-guide.md)
- [Bằng chứng kiểm thử và giới hạn](verification.md)
- [Nghiệm thu phát hành và quy trình đánh giá gợi ý](release-and-ranking.md)
