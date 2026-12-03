# Nghiệm thu hậu mãi trong tài khoản khách hàng

Ngày 02/12/2026. Kiểm thử trên working tree của SkinSyntaxVN, với Chrome, MongoDB replica set `commerceAudit` và database `skinsyntax_commerce_audit`. Lưu lượng ghi kiểm thử đi qua fixture `127.0.0.1:18089`.

## Hành vi bàn giao

- Mục **Đổi trả & hoàn tiền** trong tài khoản có bộ lọc, tìm theo mã đơn hoặc mã phiếu và huy hiệu đếm các phiếu đang xử lý. Thẻ đơn dẫn tới yêu cầu mới nhất nếu đã có phiếu.
- Trang chi tiết hiển thị dòng hàng, hình sản phẩm, minh chứng riêng tư, trạng thái, lý do từ chối và lịch sử phản hồi. Mốc **Đã nhận và kiểm tra hàng** tách khỏi phê duyệt khoản hoàn. **Đã hoàn tiền** yêu cầu số tiền ghi nhận khớp đủ số tiền đã duyệt.
- Form mặc định 1 nếu chỉ còn một dòng đủ điều kiện, cho phép xem lại và mở phiếu vừa tạo sau khi gửi. Backend chặn tạo thêm phiếu trên cùng dòng khi phiếu cũ còn xử lý. Một phiếu từ chối giải phóng số lượng và phiếu hoàn tất vẫn tính phần số lượng đã xử lý.
- Hướng dẫn gửi hàng và theo dõi tiền hoàn dùng cùng nội dung đã biên soạn trong `SupportKnowledge`. Nội dung hướng khách chờ xác nhận địa chỉ, phương án và bên chịu phí trước khi gửi hàng.

## Kết quả

| Phạm vi | Kết quả | Bằng chứng |
|---|---|---|
| Sidebar và bộ lọc trong viewport | PASS | Chrome thực tế 1440, 820, 390 px. Bấm từ Lịch sử đơn hàng, kiểm tra vị trí mục, badge, active và vùng nhìn thấy của bộ lọc. |
| Gửi yêu cầu, theo dõi và đối chiếu chứng từ | PASS | `commerce-aftercare-browser.cjs` chạy thành công ở 1440, 820, 390 px. Kiểm tra danh sách trống, đơn đang giao, chờ xử lý, chờ hàng, đã nhận, từ chối, hoàn một phần và hoàn tất. Kiểm tra quyền giữa hai tài khoản khách, CSRF, ảnh/video, chứng từ Staff và đối chiếu hai lần chuyển 40.000đ + 60.000đ. |
| Quy tắc hậu mãi, chống trùng, giao dịch đơn hàng và thanh toán | PASS | `CommerceAftercareTest.php` có 20/20 ca PASS khi chạy tuần tự sau ma trận trình duyệt. Kiểm tra gửi lặp, từ chối rồi gửi lại, khóa theo dòng, phân bổ hoàn tiền, checkout, callback, kho, voucher, Xu và điểm. |
| Hồi quy Dashboard và sidebar Admin/Staff | PASS | `aftercare-work-queue-browser.cjs` chạy tại 1440 và 390 px. Bốn nhóm số liệu khớp MongoDB, mở đúng tab và bộ lọc. Kiểm tra vai trò khách và khách chưa đăng nhập. Số liệu giữ nguyên sau điều hướng. |
| Giá, giỏ hàng, tồn kho, doanh thu Dashboard, chính sách và SYNA | PASS | 420 kiểm tra qua 11 bộ unit/contract, gồm `order_tabs_test.php`, hai bộ payment, `CheckoutCoreTest.php`, `HoaDonStockEventTest.php`, `HoaDonVideoXuLoyaltyTest.php`, hai bộ Dashboard, hai bộ Support và `store_assistance_test.php`. |
| Ghi đồng thời | PASS | `CommerceConcurrencyTest.php` xác nhận 6 điều kiện về hoàn kho, lượt dùng voucher, checkout, số tiền hoàn và tính duy nhất của hai loại mã giao dịch. |
| Truy vấn danh sách | PASS | Migration chạy trên fixture. MongoDB `explain` dùng `commerce_customer_created_v3`, đọc 10 khóa và 10 document để trả 10 dòng ở truy vấn trang đầu theo tài khoản. |
| Đặc tả UC18.1 | PASS | Thêm ba đoạn tô vàng. Word render 575 trang. So nội dung và ảnh raster toàn bộ với PDF V9 trước khi sửa, chỉ trang 155–157 thay đổi và đã được xem trực quan. Câu thông báo 9.7.1 được giữ nguyên, nằm ở trang 157 sau khi bố cục dàn lại. |
| Giao dịch thật và dữ liệu production | BLOCKED | Phạm vi chỉ cho phép fixture. Phiếu hoàn tiền trong kiểm thử dùng dữ liệu chuyển khoản và chứng từ giả lập. |

Lượt chạy cuối có 0 ca FAIL trong các bộ kiểm thử trên.

## Tệp đã sửa

- `backend/app/controllers/TaiKhoanController.php`, `backend/app/models/CustomerAftercare.php`, `frontend/views/hoso.php`, `frontend/views/orders/customer-aftercare-list.php`
- `backend/app/controllers/AftercareController.php`, `backend/app/services/CommerceAftercare.php`, `frontend/views/orders/aftercare.php`
- `backend/app/content/support.json`, `backend/scripts/migrate-commerce-aftercare.php`
- `backend/tests/integration/CommerceAftercareTest.php`, `backend/tests/integration/commerce-aftercare-browser.cjs`
- `docs/commerce-aftercare.md`, `docs/customer-aftercare-acceptance.md`, `report/khoa-luan/KLTN_BaoCao_8Chuong_REVISED_V9_HauMai.docx`
