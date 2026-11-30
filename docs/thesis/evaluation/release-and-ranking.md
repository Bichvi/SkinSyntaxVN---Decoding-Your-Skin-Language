# Nghiệm thu bản cập nhật khảo sát

## Kiểm tra trước khi phát hành

- Đưa phần thay đổi web qua luồng review và phát hành web đã được phê duyệt. Workflow production hiện tại đóng gói riêng file recommendation, nên đợt phát hành đó không mang theo module khảo sát.
- Phát hành phần web và dịch vụ SYNA cùng phiên bản. Với luồng streaming, lời mời khảo sát chỉ hiện sau sự kiện `done` có `survey_eligible: true` từ dịch vụ AI và câu trả lời tư vấn có nội dung.
- Kiểm tra biến `SURVEY_PARTICIPANT_SECRET` có cấu hình trong PHP runtime. Compose nạp `.env` cho `php-backend`. Có thể dùng `php -r 'exit(strlen((string)getenv("SURVEY_PARTICIPANT_SECRET")) >= 32 ? 0 : 1);'` trong container, chỉ đọc mã thoát. Khóa cần được sinh ngẫu nhiên và giữ ổn định suốt kỳ lấy mẫu.
- Đối chiếu database đích và các index hiện tại. Dùng URI cấp quyền tối thiểu qua biến `SURVEY_INDEX_URI`, chạy `php scripts/survey-indexes.php --database TEN_DB` để kiểm tra. Sau khi được duyệt, dùng thêm `--apply` để tạo index. Script dừng nếu phát hiện dữ liệu v2 thiếu khóa hoặc có khóa trùng và không ghi đè dữ liệu.
- Lặp smoke test với staging đã tách biệt. Fixture sử dụng namespace database và tài khoản riêng. Trước khi mời người dùng thật, xác nhận danh mục, kết nối AI, phân quyền admin và export.

## Luồng recommendation được xác định từ mã và bằng chứng triển khai

| Điểm vào | Luồng | Phạm vi chứng cứ |
| --- | --- | --- |
| Web `?r=goiy` với hồ sơ | PHP `GoiYContentBased` truy vấn MongoDB, giới hạn ứng viên theo nhóm chăm sóc da mặt, lọc trạng thái/giá/thành phần và chấm lại theo hồ sơ, sau đó chọn theo bước routine. `AI_GOIY_SYNC_AI` bật nhánh bổ sung từ API profile. | Mã `HomeController.php` và `GoiYContentBased.php`. Cờ runtime production của trang này chưa được xác nhận ở đợt này. |
| AI `POST /api/recommend` | Structured recommendation dùng BM25 và embedding search từ Chroma, ghép bằng RRF, lọc/rerank và hydrate sản phẩm bằng ID từ MongoDB Atlas. Atlas cũng bổ sung ứng viên phù hợp khi cần. | Bản ghi nghiệm thu ngày 25/11 trong `docs/production-final-acceptance.md` và mã `structured_recommendation.py`. Ca nghiệm thu trước xác nhận route trả sản phẩm thật. |
| Routine pipeline | `RecommendationPipeline` xây kế hoạch theo bước sáng/tối, truy xuất theo nhu cầu từng bước, lọc an toàn, rerank và tạo giải thích từ kết quả. | Mã `ai-service-flask/recommendation_service/pipeline.py`. Cấu hình nhánh phải được ghi riêng theo route khi đo. |

Neo4j phục vụ Search và Graph tools riêng. Thí nghiệm CF dùng dữ liệu synthetic nằm ngoài phép đo production. Likert là phản hồi về trải nghiệm sử dụng.

## Gán nhãn relevance và tính độ đo

1. Dùng [sáu ca khởi đầu](recommendation-cases.json) làm pilot. Đóng băng mã, route, cấu hình, catalog và các bộ lọc hợp lệ. Mở rộng ca theo mục tiêu nghiên cứu sau khi thử quy tắc chấm.
2. Chọn tập ứng viên theo danh mục/ngân sách từ snapshot catalog hoặc lấy pool độc lập do người chấm xây dựng. Nếu so sánh nhiều ranker, áp dụng cùng một universe, bảo đảm pool bao phủ toàn bộ kết quả top-K và ẩn rank, điểm, thuật toán khỏi người chấm. Lưu manifest phạm vi pool và phiên bản catalog.
3. Tạo bảng rỗng bằng `python scripts/prepare-recommendation-evaluation.py docs/thesis/evaluation/recommendation-cases.json pool.json --output labels.csv`. `pool.json` ánh xạ case ID sang danh sách ID ứng viên. Người chấm điền `relevant` bằng 0/1 dựa trên loại, ngân sách, thuộc tính da và điều kiện loại trừ; ghi lý do và giải quyết bất đồng trước khi khóa nhãn.
4. Sau khi khóa nhãn, chuẩn bị `rankings.json` ánh xạ case ID sang danh sách ID hệ thống trả theo đúng thứ tự. Ghép bằng `python scripts/prepare-recommendation-evaluation.py docs/thesis/evaluation/recommendation-cases.json pool.json --labels labels.csv --rankings rankings.json --output scored-input.json`. Công cụ từ chối cặp thiếu nhãn, nhãn trùng và kết quả ngoài pool.
5. Chạy `python ai-service-flask/eval_ranked_recommendations.py scored-input.json --k 3 5 10`. Báo số ca có nhãn dương, số ca bị bỏ qua và độ bao phủ pool. Recall chỉ có ý nghĩa trong universe đã chấm. Sáu ca pilot mới là đề bài, còn thiếu pool catalog đã đóng băng và nhãn thực tế.

## Phạm vi tích hợp tiếp theo

- Livestream cần xác định một sự kiện xem hợp lệ và thời điểm mời sau phiên.
- Checkout cần mốc đơn hàng xác nhận hợp lệ. Tách khảo sát trải nghiệm mua hàng khỏi giao dịch thanh toán.
- Expo có luồng tư vấn và điều hướng riêng. Cần hợp đồng phát interaction và xác thực mobile trước khi tích hợp khảo sát native.
