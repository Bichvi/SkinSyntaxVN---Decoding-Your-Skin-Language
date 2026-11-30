# Danh mục Use Case SkinSyntaxVN

## Phạm vi và mức độ bằng chứng

- Hệ thống được khảo sát tại commit `490e7c7ebfdf78784c76c6b2365e7cd965ee31c7` trên nhánh `main`, ngày 25/11/2026.
- Phạm vi là website SkinSyntaxVN gồm PHP web/backend và các dịch vụ AI nội bộ. Các nhà cung cấp OAuth, email, thanh toán và LLM/Vision chỉ được mô hình hóa như actor hệ thống ngoài khi có lời gọi hoặc callback rõ ràng trong mã.
- Trạng thái **Đã triển khai** nghĩa là có route và handler trong mã nguồn. Trạng thái này không đồng nghĩa đã kiểm thử E2E hoặc đã triển khai production.
- Các route thử nghiệm/chẩn đoán (`test_system`, `test_score_component`, `test_match_component`, `ai_eval_score`, `ai_live_metrics`) không được xem là nghiệp vụ người dùng trong sơ đồ.

## Actor

| Mã | Actor | Diễn giải | Bằng chứng chính |
| --- | --- | --- | --- |
| A01 | Guest (Khách vãng lai) | Người chưa có phiên đăng nhập; `current_role()` trả `guest`. | `frontend/views/helpers.php:660-681` |
| A02 | Customer (Khách hàng) | Tài khoản khách hàng; vai trò mặc định sau khi loại trừ admin/nhân viên là `khach_hang`. | `frontend/views/helpers.php:660-681` |
| A03 | Staff (Nhân viên) | Nhân viên đang hoạt động; được chuẩn hóa thành `nhanvien`. | `frontend/views/helpers.php:673-675`; `backend/app/controllers/QuanTriController.php:84-104` |
| A04 | Administrator (Quản trị viên) | Tài khoản quản trị; có toàn bộ luồng Staff tại các handler dùng `requireRole(['admin','nhanvien'])` và có các handler riêng chỉ `admin`. | `frontend/views/helpers.php:669-670`; `backend/app/controllers/QuanTriController.php:286-1033` |
| A05 | Nhà cung cấp OAuth | Google/Facebook thực hiện xác thực ngoài và callback về hệ thống. | `backend/app/controllers/AuthController.php:42-51`; `backend/public/index.php:515-520` |
| A06 | Dịch vụ Email | Gửi OTP/liên kết đặt lại mật khẩu qua dịch vụ mail cấu hình. | `backend/app/services/Mailer.php`; `backend/public/index.php:491-511` |
| A07 | VNPAY | Cổng thanh toán trực tuyến và callback/IPN. | `backend/app/services/VnpayService.php`; `backend/app/controllers/HomeController.php:5977-6151` |
| A08 | SePay / Ngân hàng | Đối soát chuyển khoản qua webhook, polling hoặc đồng bộ thủ công. | `backend/app/controllers/HomeController.php:6331-6498` |
| A09 | Nhà cung cấp LLM / Vision | Nhà cung cấp mô hình được AI service gọi để sinh tư vấn, giải thích và đọc ảnh nhãn. | `ai-service-flask/chatbot_service/llm_pool.py:46-114`; `ai-service-flask/label_service/vision.py` |

## UC nhóm khám phá, tài khoản và tương tác

| Mã | Tên Use Case | Actor chính | Mô tả ngắn | Trạng thái |
| --- | --- | --- | --- | --- |
| UC01 | Xem danh mục và tìm kiếm | Guest, Customer | Duyệt toàn bộ/danh mục/bộ sưu tập, tìm kiếm thường, live search và smart search. | Đã triển khai |
| UC02 | Xem chi tiết sản phẩm | Guest, Customer | Xem thông tin, giá, tồn kho, đánh giá, hỏi đáp và sản phẩm liên quan. | Đã triển khai |
| UC03 | Xem phiên live và ưu đãi | Guest, Customer | Xem phiên live, sản phẩm ghim, ưu đãi và tương tác công khai. | Đã triển khai |
| UC04 | Đăng ký tài khoản | Guest | Đăng ký qua captcha/OTP và tạo tài khoản khách hàng. | Đã triển khai |
| UC05 | Đăng nhập | Guest | Đăng nhập cục bộ; điều hướng theo vai trò thực tế. | Đã triển khai |
| UC06 | Đăng nhập mạng xã hội | Guest, OAuth | Biến thể tùy chọn của đăng nhập qua Google/Facebook. | Đã triển khai (`<<extend>>` UC05) |
| UC07 | Đặt lại mật khẩu | Guest, Email | Yêu cầu và sử dụng liên kết đặt lại mật khẩu. | Đã triển khai (`<<extend>>` UC05) |
| UC08 | Cập nhật thông tin và địa chỉ | Customer | Cập nhật hồ sơ, avatar, thông tin người nhận và địa chỉ giao hàng. | Đã triển khai |
| UC09 | Quản lý hồ sơ làn da | Customer | Tạo/chọn/cập nhật loại da, vấn đề da và ngân sách. | Đã triển khai |
| UC10 | Quản lý sản phẩm yêu thích | Customer | Thêm/bỏ yêu thích và xem danh sách yêu thích. | Đã triển khai |
| UC11 | Xem lịch sử đơn hàng | Customer | Xem các đơn và trạng thái trong trang hồ sơ. | Đã triển khai |
| UC12 | Đánh giá và hỏi đáp sản phẩm | Customer | Gửi đánh giá hoặc câu hỏi; quyền được khóa cho `khach_hang`. | Đã triển khai |
| UC13 | Trao đổi với nhân viên hỗ trợ | Customer | Mở lịch sử chat, gửi tin và theo dõi trạng thái hội thoại. | Đã triển khai |

## UC nhóm mua sắm và đơn hàng

| Mã | Tên Use Case | Actor chính | Mô tả ngắn | Trạng thái |
| --- | --- | --- | --- | --- |
| UC14 | Thêm sản phẩm vào giỏ | Guest, Customer | Thêm sản phẩm khả dụng vào giỏ theo session. | Đã triển khai |
| UC15 | Cập nhật giỏ hàng | Guest, Customer | Xem, đổi số lượng, xóa hoặc làm trống giỏ. | Đã triển khai |
| UC16 | Phân tích xung đột trong giỏ | Guest, Customer | Gọi AI search service để nhận cảnh báo thành phần/routine. | Đã triển khai |
| UC17 | Chuẩn bị thanh toán | Guest, Customer | Chọn các mặt hàng cần mua và lưu checkout session; đăng nhập là tiền điều kiện của màn hình thanh toán. | Đã triển khai |
| UC18 | Đặt hàng | Customer | Kiểm tra tồn kho/giá, người nhận, phương thức thanh toán và tạo đơn. | Đã triển khai |
| UC19 | Xác nhận thông tin nhận hàng | Customer | Hành vi bắt buộc bên trong đặt hàng. | Đã triển khai (`<<include>>` UC18) |
| UC20 | Áp dụng voucher hoặc điểm | Customer | Giảm giá tùy chọn trong checkout. | Đã triển khai (`<<extend>>` UC18) |
| UC21 | Thanh toán trực tuyến | Customer, VNPAY, SePay | Tùy chọn VNPAY hoặc chuyển khoản QR/SePay thay cho COD. | Đã triển khai (`<<extend>>` UC18) |
| UC22 | Theo dõi trạng thái đơn | Customer | Xem lịch sử/trạng thái đơn trong hồ sơ. | Đã triển khai |
| UC23 | Hủy đơn hợp lệ | Customer | Hủy đơn khi trạng thái nghiệp vụ cho phép và cung cấp lý do. | Đã triển khai (`<<extend>>` UC22) |
| UC24 | Đánh giá sản phẩm đã mua | Customer | Gửi đánh giá trong ngữ cảnh đơn/sản phẩm phù hợp. | Đã triển khai (`<<extend>>` UC22) |

## UC nhóm AI consultation và recommendation

| Mã | Tên Use Case | Actor chính | Mô tả ngắn | Trạng thái |
| --- | --- | --- | --- | --- |
| UC25 | Tư vấn mỹ phẩm qua chatbot | Guest, Customer | Hỏi đáp chăm sóc da và sản phẩm qua PHP BFF tới AI service. | Đã triển khai |
| UC26 | Nhận phản hồi trực tuyến | Guest, Customer | Biến thể streaming SSE của tư vấn. | Đã triển khai (`<<extend>>` UC25) |
| UC27 | Quản lý lịch sử hội thoại | Customer | Tạo, xem và xóa hội thoại đã lưu. | Đã triển khai |
| UC28 | Lưu nhu cầu tư vấn | Customer | Lưu ưu tiên tư vấn vào hồ sơ để cá nhân hóa. | Đã triển khai |
| UC29 | Nhận gợi ý cho khách vãng lai | Guest, Customer | Gợi ý không phụ thuộc hồ sơ đăng nhập. | Đã triển khai |
| UC30 | Nhận gợi ý theo hồ sơ làn da | Customer | Biến thể cá nhân hóa từ dữ liệu hồ sơ. | Đã triển khai (`<<extend>>` UC29) |
| UC31 | Gợi ý routine chăm sóc da | Guest, Customer | Gợi ý chu trình theo nhu cầu và sản phẩm. | Đã triển khai |
| UC32 | Tìm sản phẩm tương tự | Guest, Customer | Truy vấn sản phẩm tương tự từ dịch vụ tìm kiếm/gợi ý. | Đã triển khai |
| UC33 | Phân tích ảnh nhãn mỹ phẩm | Guest, Customer, LLM/Vision | Nhận ảnh nhãn, trích xuất và phân tích thành phần. | Đã triển khai |
| UC34 | Giải thích lý do phù hợp | Guest, Customer, LLM/Vision | Sinh/hiển thị lý do gợi ý hoặc cảnh báo phù hợp khi pipeline trả được bằng chứng giải thích. | Đã triển khai (`<<extend>>` UC30/UC16/UC33) |

## UC nhóm Staff

| Mã | Tên Use Case | Actor chính | Mô tả ngắn | Trạng thái |
| --- | --- | --- | --- | --- |
| UC35 | Xem dashboard vận hành | Staff, Administrator | Xem tổng quan công việc dành cho khu vực staff. | Đã triển khai |
| UC36 | Quản lý đơn hàng | Staff, Administrator | Tra cứu đơn; cập nhật trạng thái là nhánh có điều kiện khi nhân viên xử lý đơn. | Đã triển khai |
| UC37 | Quản lý sản phẩm được phân quyền | Staff, Administrator | Danh sách, tạo, sửa, ẩn/hiện và xóa qua các handler staff có guard vai trò. | Đã triển khai |
| UC38 | Phản hồi đánh giá và hỏi đáp | Staff, Administrator | Xem/trả lời đánh giá và câu hỏi; thao tác duyệt/ẩn/xóa đánh giá sâu hơn vẫn thuộc Admin. | Đã triển khai |
| UC39 | Xử lý chat hỗ trợ | Staff, Administrator | Nhận hội thoại chờ, đổi trạng thái và gửi phản hồi. | Đã triển khai |
| UC40 | Quản lý phiên live | Staff, Administrator | Tạo/sửa/trạng thái/xóa phiên, ghim sản phẩm và theo dõi bản ghi theo các guard tương ứng. | Đã triển khai |

## UC nhóm Administrator

| Mã | Tên Use Case | Actor chính | Mô tả ngắn | Trạng thái |
| --- | --- | --- | --- | --- |
| UC41 | Quản lý sản phẩm và tồn kho | Administrator | Quản lý catalog, stock, batch và movement. | Đã triển khai |
| UC42 | Quản lý danh mục | Administrator | Tạo/sửa/xóa danh mục. Không có use case quản lý thương hiệu độc lập đã xác minh. | Đã triển khai |
| UC43 | Quản lý voucher và flash sale | Administrator | Quản lý voucher, chiến dịch flash sale và trạng thái chiến dịch. | Đã triển khai |
| UC44 | Quản lý khách hàng | Administrator | Xem, tạo/cập nhật và xóa tài khoản khách hàng. | Đã triển khai |
| UC45 | Quản lý nhân viên | Administrator | Tạo/cập nhật, vô hiệu hóa/xóa và xóa cứng theo handler admin. | Đã triển khai |
| UC46 | Kiểm duyệt đánh giá và hỏi đáp | Administrator | Duyệt, ẩn, xóa, trả lời đánh giá; trả lời/ẩn câu hỏi. | Đã triển khai |
| UC47 | Quản trị tag, tìm kiếm và lô tồn kho | Administrator | Các workspace admin chuyên biệt cho tag curation, search ops và inventory batch. | Đã triển khai |
| UC48 | Quản trị AI Idol và video | Administrator | Quản lý campaign, agent run, video, publish và reward campaign. | Đã triển khai |
| UC49 | Xem báo cáo và thống kê | Administrator | Dashboard, báo cáo doanh thu/thống kê và phản hồi tính năng. | Đã triển khai |
| UC50 | Đối soát SePay thủ công | Administrator | Yêu cầu đồng bộ giao dịch khi cơ chế tự động không đủ. | Đã triển khai |

## Ngoài phạm vi hoặc chưa đủ bằng chứng

- **Quản lý thương hiệu độc lập:** sản phẩm có trường thương hiệu nhưng không tìm thấy route/controller quản trị thương hiệu riêng; không đưa vào sơ đồ.
- **Đơn vị vận chuyển:** chưa thấy tích hợp API hãng vận chuyển hoặc callback giao vận; không tạo actor ngoài.
- **Guest đặt hàng:** Guest có thể chuẩn bị giỏ/checkout nhưng `thanhtoan()` và `xulydathang()` bắt buộc đăng nhập; chỉ Customer được gán UC18.
- **Admin/Staff mua hàng:** bị chặn rõ bởi `denyAdminCheckout()`; không kế thừa nghiệp vụ Customer.
