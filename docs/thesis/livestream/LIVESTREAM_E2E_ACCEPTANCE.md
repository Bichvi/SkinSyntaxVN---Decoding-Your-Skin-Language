# Nghiệm thu Livestream

Ngày 27/11/2026. Phạm vi gồm Studio riêng, trang khách, LiveKit, Egress và R2. Bài thử chạy Chrome với camera/microphone giả lập, PHP và MongoDB thật trên máy. Database chỉ chứa tài khoản và sản phẩm do fixture tạo. Mỗi vai trò dùng một browser context.

## Kết quả

| Kiểm tra | Trạng thái | Bằng chứng |
|---|---|---|
| Docker localhost cổng 8080 | BLOCKED | HTTP timeout ở cả trang live và JavaScript tĩnh. Ba browser context đến cổng này đều timeout. |
| Tạo, chỉnh sửa và lên lịch | PASS | Phiên mới được lưu đúng trạng thái, mở được Studio từ kết quả tạo. Đổi tiêu đề và đọc lại qua API thành công. |
| Chọn người phát khi tạo hoặc trong Studio | PASS | Hai phiên với hai cách phân công. Staff được gán mở được Studio bằng tài khoản riêng. |
| Thêm nhân viên hỗ trợ và quyền phát | PASS | Giao quyền sản phẩm/chat/voucher, trợ lý bị từ chối gọi API trạng thái phát, nhân viên ngoài phiên nhận HTTP 403. |
| Camera preview và hai tài khoản Customer | PASS | Chrome giả lập hiển thị preview. Hai khách đăng nhập độc lập xem cùng ID ở trạng thái đã lên lịch. |
| Staff phát lên LiveKit | PASS | API chuyển sang `live` sau xác nhận video track qua RoomService. |
| Hiển thị phiên live và byte WebRTC ở hai khách | PASS | Trang Live mặc định chọn phiên 1619801788. Khách 1 nhận audio 8.502 → 8.673 byte và video 5.571 → 8.647 byte. Khách 2 nhận audio 1.462 → 3.679 byte và video 8.070 → 93.856 byte. |
| Chat hai chiều, ghim, bỏ ghim và giỏ hàng | PASS | Studio nhận chat khách và cả hai khách nhận phản hồi. Nhân viên hỗ trợ đổi ghim giữa hai mã. Khách mở popup và thêm mã đang ghim vào giỏ, sau đó trợ lý bỏ ghim. |
| Voucher | PASS | Admin tạo voucher. Nhân viên có quyền phát lại voucher có sẵn, cả hai khách thấy popup và một khách nhận thành công. Chưa kiểm tra áp voucher ở thanh toán. |
| Reload, mất mạng, heartbeat và kết thúc | PASS | Khách nhận video sau reload và sau mất mạng rồi reload. Studio nhận bảy phản hồi heartbeat thành công. Host kết thúc, hai khách lấy token mới đều nhận HTTP 409. |
| Lời chào SYNA và cách ly chat | PASS | Tin thường không kích hoạt SYNA. `@syna` tạo phản hồi gắn đúng tin nhắn. Khách thứ hai đọc được phản hồi đã lưu và phiên khác không có lịch sử này. |
| SYNA tra nhiều ưu đãi qua Redis | BLOCKED | Câu hỏi được lưu. Request trả lời hết thời gian chờ trong bài thử cô lập. Tiến trình thử chưa có Redis hoặc Valkey. |
| Quyền xem phiên riêng tư | PASS | Người phát được gán mở Studio. Hai khách và một nhân viên ngoài phiên nhận HTTP 404 từ các API kiểm tra. Trang xem trả về không có tiêu đề phiên riêng tư. |
| Kiểm tra cấu hình LiveKit | PASS | RoomService công khai và nội bộ cùng trả HTTP 200. ListEgress thành công ở dự án hiện tại. Cấu hình ứng viên sai được từ chối và hash file `.env` giữ nguyên. Chưa đổi dự án thực. |
| Egress | FAIL | Hai phiên thử phát được nhưng recording ở trạng thái `recording_failed` và không có Egress ID. Kiểm tra dự án ghi nhận `ListEgress` HTTP 200, còn `StartEgress` và `StartRoomCompositeEgress` trả HTTP 429 `resource_exhausted`. Dịch vụ chưa cho khởi tạo recording. |
| MP4 trên R2 và replay sau live | BLOCKED | S3 HEAD có ký đến key kiểm tra không tồn tại trả 404. Không có MP4 từ hai phiên thử để xác minh upload, tải video hoặc tua bản ghi thật. |
| MediaRecorder MP4 | PASS | Chrome ghi 46.423 byte video và audio giả lập vào Blob cục bộ, đọc thời lượng 2,77 giây và tua tới 1,5 giây. |
| Tải trực tiếp từ Studio lên R2 | BLOCKED | Preflight OPTIONS trả 403 và thiếu header cho phép origin ở localhost:8080 và 127.0.0.1:18083. Chính sách bucket giữ nguyên. |
| Phát lại riêng tư và Range của MP4 cục bộ | PASS | Tệp MP4 fixture có kích thước 73.716 byte. Host được phân công nhận HTTP 206, `Content-Type: video/mp4` và đúng 64 byte Range. Khách nhận HTTP 404 khi dùng cùng URL ký. |
| Đường dẫn bản ghi cũ thiếu file | PASS | HTTP 404 trên Apache cô lập cho URL WebM cũ. Đây là kiểm tra đường dẫn thiếu file. |
| Webcam/microphone vật lý | NOT VERIFIED | Thiết bị đầu vào của Chrome là giả lập. |
| Webhook HTTPS trên môi trường triển khai | NOT VERIFIED | Bài localhost không dùng webhook HTTPS. Bộ test xác minh chữ ký chạy độc lập. |

Bài chạy [cloud-config-apache-run.json](evidence/cloud-config-apache-run.json) có 15 bước PASS và exit 0 trên Apache cô lập cổng 18085. Egress được tắt trong bài này. Máy chủ ghi nhận RoomService HTTP 200, hai track và xác nhận video track.

[local-run.json](evidence/local-run.json) lưu bài không kết nối cloud. [cloud-run.json](evidence/cloud-run.json) lưu bài có yêu cầu ghi hình, trong đó audio/video đã truyền tới cả hai khách trước khi lỗi voucher được sửa. [egress-diagnostic.json](evidence/egress-diagnostic.json) ghi kết quả Egress/R2 đã lược thông tin nhạy cảm. Cấu hình Apache cô lập ban đầu thiếu cURL. Cấu hình cổng 18085 bổ sung DLL PHP cho cURL và nạp đường dẫn PHP vào môi trường của Apache thử nghiệm.

## Kiểm tra mã

- PASS `php -l` và `node --check` trên các file mã thay đổi.
- Các bộ PHP `live_logic_test.php`, `live_pin_queue_test.php`, `live_studio_contract_test.php`, `live_egress_test.php`, `LiveAdminPostGuardTest.php`, `LiveAudienceTest.php`, `LiveDiscoveryTest.php`, `LiveOfferTest.php` và `home_live_showcase_contract_test.php`.
- PASS 4 kiểm tra từ `node --test frontend/public/assets/js/tests/live-commerce.test.js`.
- PASS `git diff --check` trên các file liên quan.

Bài chạy chính tại `e2e/live-acceptance.e2e.cjs`. Xem [hướng dẫn chạy lại](LIVESTREAM_SETUP_GUIDE.md).

## Ghi dự phòng vào bucket riêng

Ngày 27/11/2026, Chrome dùng camera và microphone giả lập để phát một phiên thử với MongoDB riêng và LiveKit Cloud. Studio ghi qua MediaRecorder, lưu MP4 554.799 byte vào bucket mới và chuyển phiên thử 1223604054 sang `replay_ready`. Phiên này không tạo Egress ID.

- CORS xác nhận `OPTIONS` trả HTTP 204 cho `http://localhost:8080`, `http://127.0.0.1:18081` và `https://skinsyntaxvn.app`.
- API trả HTTP 307 sang URL có chữ ký. R2 trả HTTP 206, `Content-Type: video/mp4` và đúng 64 byte theo Range. Chrome phát MP4 1280 × 720 dài 14,65 giây và tua thành công đến giây 7,33.
- Link S3 bỏ chữ ký bị R2 từ chối với HTTP 400 và lỗi `InvalidArgument` ở `Authorization`. Bài tự động ban đầu chỉ chấp nhận 403 nên dừng ở phép kiểm tra này. Bài xác minh lần hai dùng lại cùng bản ghi và đã qua.
- Docker cục bộ đã nạp biến R2 mới. Trang chủ và trang Live ở cổng 8080 trả HTTP 200. Origin web được kiểm tra CORS, còn bài phát và tua chạy qua fixture cục bộ.

[Kết quả xác minh replay](evidence/browser-r2-1127/replay-verification.json) · [Ảnh lúc tua trong Chrome](evidence/browser-r2-1127/verified-replay.png)
