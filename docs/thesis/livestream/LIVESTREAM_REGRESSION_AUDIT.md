# Kiểm tra hồi quy Livestream

Ngày 27/11/2026. Source được kiểm tra từ `12bb75b`, nhánh `feature/workspace-sync-20261126`, cộng các bản sửa trong worktree.

## Lịch sử Git

| Mốc | Kết quả đối chiếu |
|---|---|
| `8101678` | Bổ sung API heartbeat của người phát. Người xem dùng một API đếm lượt xem riêng. |
| `8c6bea5`, bản tương ứng `cf40a94` trên remote | Thêm Studio riêng và Egress/R2. Studio gọi API đếm lượt xem nhưng thiếu POST gia hạn trạng thái người phát. |
| `490e7c7`, `0dd4d71` | Các mốc tích hợp nhánh SYNA trước và sau khi lịch sử remote đổi. |
| `7800dd8`, `dd22516`, `91359f9` | Đầu nhánh hiện tại của `origin/main`, `origin/feature/workspace-sync-20261126` và `origin/syna` lúc fetch. Các file Studio, controller, model, Egress và mẫu cấu hình của hai nhánh đầu có cùng nội dung với `12bb75b`. |
| `ca5fd1b`, `8b9cba9` | Hai nhánh tham chiếu `origin/live` và `platform/live` có cây source cũ hơn ở nhóm file đang xét. |

`git fetch --no-tags origin main live syna feature/workspace-sync-20261126` ghi nhận cập nhật bắt buộc của các nhánh theo dõi. HEAD vẫn ở commit ban đầu. GitNexus trả UNKNOWN với các hàm Studio và API trạng thái trên chỉ mục hiện có. Các điểm gọi đã được rà trực tiếp ở ba entrypoint PHP và hai giao diện live.

## Nguyên nhân và bản sửa

| Vấn đề | Bằng chứng và xử lý |
|---|---|
| Người xem mất phiên dù video vẫn phát | `PhienLive::resolveStatus()` đưa phiên về `ready` khi vượt 300 giây kể từ heartbeat. Studio riêng chỉ gọi `api_live_ping`, vốn ghi lượt xem. Studio mới gửi heartbeat có CSRF và token publisher mỗi 15 giây, gia hạn token, gửi lại khi mở tab và khi LiveKit kết nối lại. Bộ đếm Studio đọc API tổng hợp mà không tự tính người phát là khách xem. |
| Studio báo đã thao tác dù server từ chối | Nút tạm dừng, tiếp tục và kết thúc trước đây chỉ đợi HTTP request trả về. Nay giao diện xác nhận JSON thành công trước khi đổi trạng thái hoặc ngắt kết nối. |
| Phân công sau khi tạo chưa dùng được từ Studio riêng | Controller đã có action `assign`, nhưng form chỉ nằm ở giao diện cũ. Đã nối form Studio với danh sách `nhan_vien`, kiểm tra tài khoản hoạt động, lưu quyền theo phiên và chặn nhân viên chưa được giao quyền. Nhân viên hỗ trợ có thể phát voucher có sẵn nếu được cấp quyền. Tạo voucher mới thuộc Admin. |
| Recording có thể làm mất phiên live | `failRecording()` từng đổi cả trạng thái phiên. Nay lỗi ghi hình được lưu riêng và chỉ xuất hiện như trạng thái kết thúc sau khi người phát dừng phiên. Webhook khớp theo `egress_id` đã lưu. Egress có một lần giữ chỗ khởi tạo theo phiên, tránh khởi động trùng khi gửi lại yêu cầu. |
| Voucher đã lưu nhưng khách không thấy | MongoDB trả `BSONDocument` cho `active_voucher`. `iterator_to_array(..., false)` bỏ các khóa như `ma_code`. Backend giữ nguyên khóa, kiểm tra CSRF và trạng thái live khi nhận voucher. Đồng hồ trên trang khách đọc hạn dùng theo múi giờ ứng dụng. |
| Cần phân biệt lỗi mã và lỗi máy | Docker proxy trên `127.0.0.1:8080` nhận kết nối nhưng không trả HTTP cho cả trang và tài nguyên tĩnh trong lúc thử. PHP cục bộ trên cổng riêng với MongoDB thử nghiệm trả 200. Không dùng lỗi máy làm bằng chứng lỗi WebRTC. |

## Điều kiện cần xử lý trước nghiệm thu production

- Trường “Quyền xem” trong form tạo chưa có luồng thực thi đầy đủ ở session model và API công khai. Không dùng phiên này cho sự kiện nội bộ cần danh sách truy cập.
- Quyền RoomService và Egress, cấu hình reverse proxy và TURN của môi trường triển khai phải được kiểm tra trên đúng bản triển khai. Workflow deploy tại `.github/workflows/deploy.yml` không thay thế bài kiểm thử LiveCommerce.
- Kiểm tra tình trạng tiến trình Docker và nguyên nhân cổng 8080 bị treo nếu nhóm tái hiện bằng Docker Desktop.

Các lần chạy và bằng chứng ở [LIVESTREAM_E2E_ACCEPTANCE.md](LIVESTREAM_E2E_ACCEPTANCE.md).
