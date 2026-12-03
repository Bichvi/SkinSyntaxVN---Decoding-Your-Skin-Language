# Hiệu chỉnh hình thức sơ đồ tuần tự — V8

Bản V7 đã thêm khung tên và nhãn stereotype nên không theo đúng ảnh mẫu Visual Paradigm. V8 sửa lại toàn bộ Hình 4.1–4.22 theo ảnh mẫu mới: bỏ khung tên và stereotype, bỏ chữ S và ký hiệu external hình hộp; dùng biểu tượng Actor/Boundary/Control/Entity nét đen mảnh, tên nằm bên dưới và màu xanh #51CAE7 được lấy từ ảnh tham chiếu.

Giữ nguyên 22 luồng với 28 phần hình, thông điệp, thứ tự xử lý và nhánh alt/opt/loop/ref của V7. Không đổi tên thành phần sang tên của chức năng khác trong ảnh mẫu. Chỉ cập nhật hình và đoạn giới thiệu kiểu vẽ tại mục 4.1; giữ highlight caption. Bản V7 không thay đổi.

Đã render bằng Word và kiểm tra Chương 4: 64 trang (trang Word 331–394); 54 tham chiếu số trang hình/bảng đúng, không mất đích liên kết nội bộ. Kiểm tra cấu trúc xác nhận 28 ảnh sơ đồ thay đổi, 136 ảnh còn lại giống nguyên bản, 217 bảng và toàn bộ styles/header/footer/lề được giữ nguyên. Chỉ một đoạn văn về hình thức thay đổi trong phần thân báo cáo.

Nguồn sửa được gồm draw.io và SVG, kèm PNG độ phân giải 3×. Đây là bản tái tạo theo phong cách mẫu, không phải dự án Visual Paradigm native. Lượt này hiệu chỉnh hình thức, không phát sinh kết quả kiểm thử website hoặc thay đổi nghiệp vụ mới.

| Hình | UC | Tên | Số phần |
|---|---|---|---|
| 4.1 | UC01 | Đăng ký qua email và OTP | 2 |
| 4.2 | UC10 | Đăng nhập và khởi tạo phiên | 6 |
| 4.3 | UC02 | Lưu khảo sát và hồ sơ da | 1 |
| 4.4 | UC03 | Tìm kiếm thông minh qua PHP BFF | 1 |
| 4.5 | UC07 | Phân tích ảnh nhãn thành phần | 1 |
| 4.6 | UC12.3 | Cập nhật hồ sơ da và quyền sở hữu | 1 |
| 4.7 | UC13 | Gợi ý routine theo hồ sơ | 1 |
| 4.8 | UC16.1 | Cập nhật giỏ theo tài khoản hoặc phiên | 1 |
| 4.9 | UC16.4 | Phân tích xung đột trong giỏ | 1 |
| 4.10 | UC17 | Đặt hàng và chống gửi lặp | 1 |
| 4.11 | UC18.2 | Hủy đơn và hoàn quyền lợi một lần | 1 |
| 4.12 | UC28.2 | Cập nhật giao hàng và hậu mãi | 1 |
| 4.13 | UC19 | Đánh giá xác thực và sổ Xu | 1 |
| 4.14 | UC20 | Gửi câu hỏi và phản hồi của cửa hàng | 1 |
| 4.15 | UC22 | Điểm danh, mốc xem và hạn mức Xu | 1 |
| 4.16 | UC25 | SYNA: chính sách và tư vấn AI | 1 |
| 4.17 | UC29.2 | Thay đổi catalog và đồng bộ dẫn xuất | 1 |
| 4.18 | UC33.2 | Thêm nhiều deal và thành công một phần | 1 |
| 4.19 | UC40.2 | Kiểm duyệt hiển thị và từ chối có lý do | 1 |
| 4.20 | UC44.1 | Tạo video và điểm duyệt con người | 1 |
| 4.21 | UC45 | Đọc trạng thái vận hành tìm kiếm | 1 |
| 4.22 | UC46 | Lọc và xuất dữ liệu phản hồi | 1 |
