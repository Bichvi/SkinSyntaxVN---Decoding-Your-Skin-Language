# Kiến trúc Livestream SkinSyntaxVN

| Thành phần | Hợp đồng trong source |
|---|---|
| Điều phối phiên | `QuanTriController::adminLiveCreate()` và `adminLiveEdit()` cho Admin. `PhienLive` lưu mã phiên, thời gian, người phát, quyền cộng tác, ưu đãi, trạng thái video và metadata ghi hình trong MongoDB. |
| Studio | `LiveController::studio()` tải dữ liệu theo phân công. `live_studio.php` chọn nguồn, kết nối LiveKit, xác nhận publication, POST trạng thái và gia hạn heartbeat. API kiểm tra CSRF, JWT publisher và video track trước khi công bố trạng thái live. |
| Trang khách | `LiveDiscovery::rank()` ưu tiên trạng thái live. `live-commerce.js` lấy token subscribe, nhận video/audio, cập nhật dữ liệu phiên qua HTTP polling. LiveKit DataChannel yêu cầu lấy lại chat và sản phẩm, còn dữ liệu nghiệp vụ nằm ở backend. |
| Chat và ưu đãi | `api_live_chat` lưu chat theo mã phiên. `api_live_manage` phân quyền chat và sản phẩm. `LiveOffer` kiểm tra thời hạn ưu đãi, mã deal và sản phẩm trước khi áp giá giỏ hàng. |
| Ghi hình | `LiveKitEgressService::startRoomRecording()` gửi `StartEgress` với MP4 và cấu hình S3 compatible. Egress ghi trực tiếp vào prefix `live-recordings/` của bucket R2 cấu hình. |
| Phát lại | Webhook `egress_ended` xác minh JWT và hash nội dung, tìm phiên bằng Egress ID. Khi phiên đã kết thúc, backend kiểm tra HEAD có kích thước dương và MIME video. Link phát lại được ký theo thời hạn. Playback chuyển Range đến R2, không cần bucket public. |

PHP phát và xem dùng cùng database, `LIVEKIT_URL`, API key và quy tắc đặt room `skinsyntax_room_<id>`. Studio kiểm tra RoomService trước khi nhận token phát. `LIVEKIT_INTERNAL_URL` tùy chọn được dùng khi kiểm tra kết nối và video track phía máy chủ. Địa chỉ phải trỏ đến cùng dự án. `LIVE_RECORDING_PLAYBACK_SECRET` ổn định giữa các lần đổi dự án.

MongoDB lưu `egress_id`, `recording_start_requested_at`, `recording_file_path`, `recording_storage`, `recording_status`, kích thước, MIME, thời lượng, ETag và lỗi. Localhost không nhận được webhook từ cloud có thể kiểm tra object đã hoàn tất sau khi phiên kết thúc. `ListEgress` chỉ phục vụ chẩn đoán. Chưa có tác vụ tự động retry ngay khi lệnh bắt đầu ghi bị timeout, vì request có thể đã tới LiveKit.

Egress ghi thẳng lên R2. Khi cấu hình `LIVE_RECORDING_R2_*`, phiên mới ghi vào bucket riêng và lưu mã nhận diện hostname cùng tên bucket. Bản ghi cũ tiếp tục đọc từ nhóm cấu hình `R2_*`. Khi bật ghi dự phòng, backend cấp quyền ghi cho một tab Studio theo phiên. Chrome giữ Blob MP4 và tải trực tiếp tới một key R2 ký trước. Backend xác nhận kích thước, MIME và phần đầu MP4 bằng Range trước khi công bố replay. Video dự phòng công khai dùng URL đọc R2 có thời hạn. Video riêng tư và bản ghi cục bộ cũ đi qua API kiểm tra quyền, có hỗ trợ Range. PHP không giữ cả MP4 trong bộ nhớ.

Nguồn tham chiếu chính thức [LiveKit Egress outputs](https://docs.livekit.io/transport/media/ingress-egress/egress/outputs/), [LiveKit Webhooks](https://docs.livekit.io/intro/basics/rooms-participants-tracks/webhooks-events/) và [Cloudflare R2 S3](https://developers.cloudflare.com/r2/get-started/s3/).

Lần thử ghi nhận tiến trình PHP CLI cục bộ dùng khoảng 29,7 MB bộ nhớ working set và đạt đỉnh 38,9 MB. Đây là quan sát trên máy thử, chưa phải benchmark. Audio và video qua WebRTC đến các trình duyệt. Không xác minh được dung lượng R2 sau Egress hoặc chi phí/CPU phía dịch vụ vì yêu cầu bắt đầu ghi bị từ chối.
