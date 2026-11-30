# Ma trận Actor – quyền thực hiện Use Case

## Quy ước

- `✓`: có quyền trực tiếp hoặc có route công khai tương ứng.
- `Kế thừa`: actor chuyên biệt kế thừa khả năng của actor tổng quát trong sơ đồ.
- `Điều kiện`: chỉ được thực hiện khi thỏa trạng thái nghiệp vụ/tiền điều kiện.
- `—`: không có quyền hoặc không có bằng chứng cho quyền đó.

## Ma trận quyền người dùng

| Nhóm chức năng | Guest | Customer | Staff | Administrator | Ghi chú kiểm chứng |
| --- | :---: | :---: | :---: | :---: | --- |
| Xem/tìm kiếm/chi tiết sản phẩm | ✓ | Kế thừa | ✓ | ✓ | Route công khai `tatca`, `timkiem`, `chitiet`, `api_smart_search`. |
| Xem live commerce | ✓ | Kế thừa | ✓ | ✓ | Xem công khai; quản lý tách riêng theo vai trò. |
| Đăng ký/đăng nhập/đặt lại mật khẩu | ✓ | — | — | — | Chức năng xác thực đầu vào cho tài khoản. |
| Tư vấn AI và gợi ý khách | ✓ | Kế thừa | ✓ | ✓ | Route tư vấn/gợi ý công khai; lịch sử cá nhân yêu cầu user context. |
| Quản lý giỏ hàng | ✓ | Kế thừa | — | — | Giỏ session hoạt động trước đăng nhập; admin/staff bị chặn checkout. |
| Thanh toán và đặt hàng | — | ✓ | — | — | `thanhtoan()` và `xulydathang()` yêu cầu đăng nhập; `denyAdminCheckout()` loại staff/admin. |
| Quản lý hồ sơ, địa chỉ, hồ sơ da | — | ✓ | — | — | Các handler dùng `requireLogin()` và dữ liệu khách hàng. |
| Yêu thích, voucher, điểm thưởng | — / giới hạn | ✓ | — | — | Favorite/profile/reward gắn với khách; voucher checkout chỉ `khach_hang`. |
| Xem lịch sử và hủy đơn | — | ✓ (Điều kiện) | — | — | Guard `requireRole(['khach_hang'])`; hủy phụ thuộc trạng thái đơn. |
| Gửi đánh giá/hỏi đáp | — | ✓ (Điều kiện) | — | — | Route map và handler khóa vai trò khách hàng. |
| Chat với nhân viên hỗ trợ | — | ✓ | — | — | Customer side chỉ `khach_hang`. |
| Dashboard staff | — | — | ✓ | Kế thừa | `requireRole(['admin','nhanvien'])`. |
| Quản lý đơn hàng vận hành | — | — | ✓ | Kế thừa | Staff và admin được dùng handler staff; handler admin riêng chỉ admin. |
| Quản lý sản phẩm vận hành | — | — | ✓ | Kế thừa | Handler staff có guard cả hai vai trò. |
| Trả lời đánh giá/hỏi đáp/chat | — | — | ✓ | Kế thừa | Guard `admin` + `nhanvien`; các thao tác duyệt/ẩn/xóa sâu hơn chỉ admin. |
| Quản lý live commerce | — | — | ✓ | Kế thừa | Route access map và `adminLives()` cho phép hai vai trò. |
| Quản lý danh mục | — | — | — | ✓ | Handler admin-only. |
| Quản lý voucher/flash sale | — | — | — | ✓ | Handler admin-only. |
| Quản lý khách hàng/nhân viên | — | — | — | ✓ | Handler admin-only. |
| Quản trị tag/search/inventory | — | — | — | ✓ | Các controller chuyên biệt gọi `requireAdmin()`. |
| Quản trị AI Idol/video | — | — | — | ✓ | Route module kiểm tra vai trò admin. |
| Báo cáo/thống kê/phản hồi tính năng | — | — | — | ✓ | Admin reports và feature feedback summary. |
| Đồng bộ SePay thủ công | — | — | — | ✓ | `adminSepayManualSync()` yêu cầu admin. |

## Quan hệ kế thừa actor

1. `Customer --|> Guest`: Customer vẫn truy cập được các route công khai của Guest; các khả năng riêng được bổ sung qua hồ sơ đăng nhập.
2. `Administrator --|> Staff`: các handler Staff chủ chốt dùng `requireRole(['admin','nhanvien'])`, nên Administrator có thể thực hiện các nghiệp vụ Staff.
3. Không có kế thừa giữa Staff/Administrator và Customer. `backend/app/controllers/HomeController.php:5579-5586` chặn rõ tài khoản vận hành khỏi checkout.

## Hệ thống ngoài

| Actor ngoài | Use Case liên quan | Vai trò |
| --- | --- | --- |
| Nhà cung cấp OAuth | Đăng nhập mạng xã hội | Xác thực danh tính và trả callback. |
| Dịch vụ Email | Đăng ký, đặt lại mật khẩu | Gửi OTP/liên kết. |
| VNPAY | Thanh toán trực tuyến | Nhận yêu cầu thanh toán, return và IPN. |
| SePay / Ngân hàng | Thanh toán chuyển khoản, đối soát | Gửi webhook/cung cấp giao dịch để khớp đơn. |
| Nhà cung cấp LLM / Vision | Chatbot, phân tích nhãn, giải thích gợi ý | Xử lý mô hình ngoài ranh giới triển khai SkinSyntaxVN. |

## Điểm cần lưu ý về kiểm soát quyền

- `route_access_map()` chủ yếu điều khiển khả năng hiển thị/điều hướng trong UI. Quyền thực thi đáng tin cậy được đối chiếu thêm tại guard trong controller (`requireRole`, `requireAdmin`, `requireLogin`).
- Một số alias route không có khóa trùng hoàn toàn trong `route_access_map()`; sơ đồ dựa trên guard handler thực tế thay vì chỉ dựa vào menu.
- Trạng thái nhân viên đang hoạt động được kiểm tra tại `QuanTriController::requireRole()` trước khi cho vào khu vực vận hành.
