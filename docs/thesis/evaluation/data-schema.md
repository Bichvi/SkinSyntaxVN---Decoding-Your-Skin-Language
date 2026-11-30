# Schema lưu trữ và tương thích dữ liệu

## Response schema v2

Phiên bản cấu trúc lưu trữ vẫn là `schema_version: 2`. Phiên bản nội dung dùng `template_id` và `template_version` độc lập. Các bộ khách hàng v3 thêm kiểu câu trả lời `{"rating": null, "status": "not_applicable"}` trên các câu được đánh dấu cho phép. Điểm 1–5 giữ nguyên kiểu số. CSV phản hồi để trống `rating` cho lựa chọn này và ghi `answer_status=not_applicable`. Với điểm 1–5, `answer_status=rated`. CSV tổng hợp và JSON có `not_applicable_count`; JSON cũng có số lượt chọn theo câu, chức năng, vai trò và phiên bản.

Collection hiện hữu `feature_feedback` được mở rộng, không xóa hoặc chuyển đổi document cũ.

```json
{
  "_id": "sha256(participant + interaction + template + version)",
  "schema_version": 2,
  "template_id": "recommendation-v2",
  "template_version": 2,
  "feature": "recommendation",
  "role": "khach_hang",
  "participant": "HMAC-SHA256 pseudonym",
  "interaction_id": "server-issued random token",
  "answers": [
    {
      "question_id": "REC_RELEVANCE",
      "criterion": "relevance",
      "criterion_label": "Mức độ phù hợp",
      "question_text": "Snapshot nội dung tại lúc gửi",
      "rating": 5
    }
  ],
  "comment": "optional",
  "submitted_at": "MongoDB UTCDateTime"
}
```

`question_text` và `criterion_label` được snapshot trong response để một bản câu hỏi cũ vẫn diễn giải được nếu registry thay đổi về sau.

## Xác thực và quyền

- `role` và account ID lấy từ `$_SESSION['user']`; payload không có trường user ID/role được tin cậy.
- Participant dùng HMAC với biến môi trường `SURVEY_PARTICIPANT_SECRET`; raw account ID không được lưu trong response.
- Interaction ID do server phát khi render đúng template/role, ràng buộc với tài khoản đang đăng nhập và lưu trong session tối đa 24 giờ.
- Server yêu cầu đúng CSRF, template/version/role, toàn bộ question ID và rating 1–5.
- Admin summary còn có guard route `admin_feature_feedback => ['admin']` và guard trong controller.

## Chống gửi trùng

`_id` là hàm xác định của participant, interaction, template và version. Lần gửi đầu dùng `insertOne`. Nếu MongoDB báo lỗi khóa trùng và đã có đúng `_id`, API xác nhận đây là lượt gửi lại. Interaction khác tạo `_id` khác và giữ lịch sử riêng.

## Dữ liệu v1

Document cũ có `rating` và `question_version` vẫn được đọc. Nó được biểu diễn duy nhất bằng `LEGACY_OVERALL` và cờ `legacy=1` trong export. Module không suy diễn một rating cũ thành năm câu v2.

Hai schema cùng tồn tại mà không cần backfill. Cấu hình `SURVEY_PARTICIPANT_SECRET` bằng khóa ngẫu nhiên riêng cho môi trường, và giữ ổn định trong suốt kỳ thu thập để mã người tham gia nhất quán. Mã v1 dùng phương pháp băm khác nên không gộp số người duy nhất giữa hai phiên bản.

## Chỉ mục

Dùng script trong [hướng dẫn phát hành](release-and-ranking.md). Chỉ mục ghép unique áp dụng riêng cho `schema_version: 2`. Các chỉ mục đọc hỗ trợ lọc phiên bản và thời gian. Index partial unique áp dụng ràng buộc chỉ với document thỏa điều kiện lọc. [Tài liệu MongoDB](https://www.mongodb.com/docs/manual/core/index-partial/)
