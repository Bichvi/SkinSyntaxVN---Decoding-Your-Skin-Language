# Bàn giao chỉnh sửa sơ đồ tuần tự Chương 4 — V7

Ngày rà soát: 02/12/2026. Bản nền: `KLTN_BaoCao_8Chuong_REVISED_V6.docx`; giữ nguyên file này. Bản mới: `KLTN_BaoCao_8Chuong_REVISED_V7.docx`.

## Phạm vi và hình thức

Đã thay toàn bộ 22 sơ đồ tuần tự hiện có trong Chương 4 (Hình 4.1–4.22), gồm 28 phần hình. Hình 4.1 có 2 phần; Hình 4.2 có 6 phần để không bỏ luồng OAuth/liên kết/khôi phục trong UC10. Các phần tiếp theo giữ cùng số hình, không tăng số SEQ hoặc làm lệch tham chiếu. Không bổ sung lại các sơ đồ CRUD trùng đã được V6 ánh xạ trong Bảng 4.1.

Các hình cùng phong cách UML cổ điển theo mẫu người dùng: Actor hình người; ký hiệu Boundary, Control, Entity, Database và External Service; tên đối tượng trong khung chữ nhật; lifeline nét đứt; activation xanh; lời gọi liền đầu đặc, phản hồi nét đứt đầu mở; khung alt/opt/loop và ref khi nối các phần. Arial và quy cách màu/khoảng cách dùng chung. PNG xuất 3× (rộng 3300 px); kèm SVG vector và nguồn draw.io sửa được. Giữ đúng tỷ lệ hình trong Word.

Highlight vàng 22 caption chính, các caption tiếp theo và 11 đoạn giới thiệu/chú giải bị ảnh hưởng. Hình giữ nền trắng để dễ in. Giữ nguyên 18 hình còn lại của Chương 4, gồm 4 sơ đồ kiến trúc/dữ liệu và 14 ảnh giao diện. Không xóa số hình nào.

## Danh sách hình đã sửa

| Hình | Use Case | Nội dung đối chiếu và chỉnh sửa |
|---|---|---|
| 4.1 | UC01 | Tách gửi OTP và tạo tài khoản; kiểm tra trước truy vấn, lỗi gửi thư/lưu tài khoản; 2 phần. |
| 4.2 | UC10 | 6 phần: mật khẩu, OAuth, đối chiếu tài khoản, liên kết email, gửi liên kết và đặt lại mật khẩu. |
| 4.3 | UC02 | Thêm Bỏ qua, hết phiên, dữ liệu sai và kết quả lưu hồ sơ. |
| 4.4 | UC03 | Phân biệt phản hồi Flask với nhánh fallback PHP và HTML trả về. |
| 4.5 | UC07 | Thêm unavailable, lỗi dịch vụ; dữ liệu nhớ phiên khác ảnh nhãn không lưu. |
| 4.6 | UC12.3 | Đúng modal loại da, route capnhat_loaida và saveSkinTypeOnlyByEmail. |
| 4.7 | UC13 | Đọc hồ sơ qua TaiKhoan; engine PHP, cache phiên, giải thích và AI tùy cờ. |
| 4.8 | UC16.1 | Route giỏ thực tế; phân biệt giỏ tài khoản MongoDB với giỏ SESSION. |
| 4.9 | UC16.4 | Thêm 429; giữ 204 cho khối không khả dụng; không vẽ fallback giả trong partial. |
| 4.10 | UC17 | Sửa taoDonHang(payload); thứ tự kiểm tra checkout_key, transaction, lỗi và thanh toán. |
| 4.11 | UC18.2 | Tách QuanTri và CommerceAftercare; CSRF, chủ đơn, trạng thái, hoàn quyền lợi một lần. |
| 4.12 | UC28.2 | Làm rõ kết quả giao dịch, lịch sử trạng thái và xử lý hậu mãi. |
| 4.13 | UC19 | Tách DanhGia/ProductReviewReward; review_csrf, dòng mua, ảnh sau điều kiện mua và Xu thực cấp. |
| 4.14 | UC20 | Đổi route trả lời sai thành admin_question_reply; tách actor khách và nhân viên. |
| 4.15 | UC22 | Tách RewardService/RewardLedger; điều kiện xem, khóa nguồn, hạn mức và kết quả cấp. |
| 4.16 | UC25 | StorePolicyResponder, quyền đơn cá nhân, xử lý PHP và nhánh AI/fallback. |
| 4.17 | UC29.2 | Ghi catalog trước; phát sự kiện và worker đồng bộ nền, độc lập HTTP. |
| 4.18 | UC33.2 | Giữ loop tuần tự, quyền phiên và phản hồi từng dòng; thành công một phần. |
| 4.19 | UC40.2 | Tách controller duyệt/ẩn với controller hậu mãi; đúng CSRF và thu hồi Xu có lý do. |
| 4.20 | UC44.1 | Celery bất đồng bộ; tách tiếp nhận campaign, duyệt kịch bản và lấy tiến độ. |
| 4.21 | UC45 | Bỏ SanPham khỏi lifeline health; đúng GET /api/ops/health. |
| 4.22 | UC46 | CSV chạy cùng pipeline đọc theo bộ lọc; phân biệt summary/responses; 403/503. |

Đường dẫn source, vị trí hàm, hash và route từng hình được lưu trong `_SPEC_AUDIT/10_Sequence_VP_20261202/code-evidence-V7.json`; danh sách thuận tiện lọc ở `HinhVe_BanGiao/V7_Sequence_VP/DanhSach_Hinh_DaSua_V7.csv`.

## Kiểm tra Word và PDF

- Chương 4: **58 → 64 trang**, từ trang Word 331 đến 394. Tăng 6 trang để trình bày các phần tiếp theo của đăng ký và đăng nhập. Toàn báo cáo: 569 → 575 trang.
- Xuất toàn báo cáo bằng Word native, sau đó trích Chương 4 thành PDF; đã rà đủ 64 trang Chương 4 qua 32 tờ xem hai trang ở 96 dpi, không thu nhỏ từng trang.
- 40 caption hình, 14 caption bảng và 54 mục tương ứng trong danh mục trỏ đúng trang PDF cuối; không có đích liên kết nội bộ bị mất. Kiểm tra 47 trang đầu không thấy thông báo lỗi field/bookmark.
- Các caption hình ở cùng trang với hình; không thấy hình tràn trang, mất viền, méo tỷ lệ hoặc chữ chồng nhau trong bản render cuối. Số hình và bảng giữ nguyên.
- Nội dung Chương 1–3 và 5–8 giữ nguyên; 118 ảnh ngoài Chương 4 giống từng byte; 217 bảng toàn tài liệu không thay đổi số lượng. Named styles giống bản V6; lề, section, header/footer được bảo toàn. Mục lục/danh mục chỉ cập nhật số trang do phần tiếp theo làm dịch trang.
- Hash SHA-256 của V6 sau khi bàn giao vẫn là `995bcfb4d94286b531a9bc7650398f3a631bea7a08160c1ff197c49e1884030f`. Không sửa code, dữ liệu, commit, push hoặc deploy trong lượt này.

## Công cụ và giới hạn xác minh

Máy có Visual Paradigm for UML 10.0; đã kiểm tra lệnh xuất/nhập và xuất XML một project mẫu. Không tìm thấy file project gốc (.vpp/.vppx) cho các sơ đồ SkinSyntax trong bộ bàn giao, repository hoặc D:/KLTN. Kết nối điều khiển ứng dụng Windows không khả dụng trong phiên này. Bộ cuối được tái tạo bằng draw.io XML/SVG theo cùng mẫu trực quan; **không phải file Visual Paradigm native**. Không dùng Mermaid hoặc PlantUML.

Nội dung được kiểm chứng bằng Chương 3, router và source liên quan: controller, model/service PHP, API và worker Python. Đây là kiểm chứng thiết kế và tài liệu; không phải kết quả chạy lại toàn bộ website. Chưa chạy lại OAuth thật với Google/Facebook, gửi SMTP, provider AI, toàn tuyến render/phát video và các phiên live. Điều kiện cấu hình, trạng thái chờ duyệt/lỗi và hạn chế ở Bảng 4.2 được giữ rõ; không trình bày chúng như đã kiểm thử thành công.

Trong phiên có thay đổi đồng thời ở AuthController, TaiKhoanController và TaiKhoan do công việc khác. Đã đọc lại 16 hàm liên quan và lưu hash cuối trong `concurrent-source-recheck.json`: ghi phương thức đăng nhập vào SESSION, đường gửi thư từ hồ sơ và cập nhật ngày sinh không làm thay đổi luồng modal loại da/đăng nhập được biểu diễn. Không hoàn tác hoặc chỉnh code của công việc khác.

Một số mô tả dài trong Chương 3 cũ cần được đối chiếu riêng ở lần sửa chương đó; lượt này chỉ sửa Chương 4. Ví dụ, thông báo khôi phục mật khẩu tại backend có thể khác câu giao diện sau ánh xạ; sơ đồ chỉ dùng nhãn nhiệm vụ/kết quả để không tự gán một câu UI chưa chạy lại. Không thay đổi đặc tả hay thông báo của chương khác.

## Tệp bàn giao

- `KLTN_BaoCao_8Chuong_REVISED_V7.docx`: bản báo cáo mới, highlight phần thay đổi.
- `KLTN_Chuong4_REVISED_V7.pdf`: bản render cuối Chương 4.
- `SO_DO_TUAN_TU_V7_NGUON.zip`: nguồn draw.io, SVG, PNG, danh sách và README.
- `_SPEC_AUDIT/10_Sequence_VP_20261202/`: bằng chứng đối chiếu, kiểm tra cấu trúc, render và script tái lập.
