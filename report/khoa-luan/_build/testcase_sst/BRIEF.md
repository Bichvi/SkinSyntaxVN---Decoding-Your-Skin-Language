# Brief chạy testcase (môi trường sst, TÁCH khỏi dữ liệu thật)

Web: http://localhost:8090 (PHP trong container `sst-php`, Mongo `sst-mongo`, Redis `sst-redis`, AI `sst-ai`, Syna `sst-idol` KHÔNG có worker). Email ghi ra tệp trong sst-php. TUYỆT ĐỐI không dùng cổng 8080, không chạm container `skinsyntax-*`, không chạm Atlas, không mở skinsyntaxvn.app, không đọc/in `.env` hay chuỗi kết nối.

Thư mục làm việc: thư mục chứa tệp này. Đọc `lib.cjs` (Playwright + Chrome, `mongo(js)`, `otp(email)`, `login`, `record`, `flush`, `shot`). Đề bài của bạn: `tests_<nhóm>.json` (đặc tả use case + danh sách testcase). Mã nguồn để tra route, trường form: `C:/xampp/htdocs/CNM/SkinSyntaxVN---Decoding-Your-Skin-Language` (index.php, backend/app/controllers, models, frontend/views).

Tài khoản nhóm gN: khách `kh.gNa@example.com`, `kh.gNb@example.com`; nhân viên `nv.gN@example.com`; quản trị `admin.gN@example.com`; mật khẩu `Abcd@1234`. Chỉ dùng tài khoản và dữ liệu nhóm mình tạo (đặt tên có tiền tố nhóm, ví dụ "G3 ...") vì các nhóm khác chạy song song. Cần dữ liệu chuẩn bị (đơn, voucher, phiên live, công việc video...) thì tạo bằng giao diện/endpoint, hoặc chèn thẳng bằng `mongo(...)` vào Mongo test.

## Luật
1. CHẠY THẬT từng testcase, ưu tiên thao tác giao diện thật bằng Playwright; testcase thuần server (giả mạo tham số, thiếu dữ liệu) gọi route bằng fetch trong trang (giữ cookie, CSRF). Mỗi testcase phải kiểm tra: thông báo hiển thị đúng CHỮ THẬT, và trạng thái CSDL/giao diện đúng như mong muốn. Không suy ra Đạt từ việc đọc code.
2. Ghi bằng `record(nhóm, mã, trạng_thái, kết_quả_thật, bằng_chứng)`. `kết_quả_thật` là điều quan sát được (trích nguyên văn thông báo, giá trị CSDL). Trạng thái:
   - `Đạt`: kết quả thật khớp mong muốn (khác chữ rất nhỏ như dấu chấm vẫn là Đạt nhưng ghi nguyên văn vào kết quả thật).
   - `Không đạt`: đã chạy, kết quả khác mong muốn. Ghi rõ khác gì, và phân loại ở đầu chuỗi: `[CODE]` nếu hệ thống sai nghiệp vụ, `[DOC]` nếu hệ thống hợp lý nhưng testcase/đặc tả viết khác thực tế (sai chữ thông báo, sai luồng), kèm chữ thật để sửa tài liệu.
   - `Không chạy được`: chỉ khi thật sự không thể (ví dụ cần ví Google thật, camera, LiveKit). Ghi lý do.
3. KHÔNG bịa, KHÔNG sửa mã nguồn, KHÔNG sửa testcase. Không đổi `lib.cjs` (cần hàm riêng thì viết trong tệp của bạn).
4. "Giả lập lỗi hệ thống": dùng cách can thiệp CỤC BỘ, không dừng container dùng chung. Ví dụ: `page.route(...)` trả lỗi cho lời gọi của trình duyệt; với lỗi phía server (không lưu được CSDL) thì KHÔNG tắt Mongo; có thể dùng trình kiểm tra Mongo riêng cho collection với dữ liệu nhóm mình bằng cách thêm validator tạm (`db.runCommand({collMod:'x', validator:{truong:{$ne:'G3-FAIL'}}})`) hoặc failCommand không được phép, rồi GỠ ngay sau khi xong; nếu không làm được an toàn thì `Không chạy được` kèm lý do.
5. Gặp giới hạn tần suất: gọi `flush()`.
6. Popup khảo sát che màn hình: đóng hoặc gỡ khỏi DOM, không tính là lỗi. Trang đầu tải có thể chậm vài giây.
7. Viết script theo từng use case (tệp `run_<nhóm>_<uc>.cjs`) để chạy lại được sau khi sửa lỗi. Chụp ảnh bằng `shot` cho các ca Không đạt và ca luồng chính.
8. Chạy lệnh dài dưới 9 phút mỗi lần. Kết thúc: đủ kết quả cho MỌI mã trong đề của bạn (kiểm tra bằng script), rồi báo cáo ngắn: số Đạt / Không đạt / Không chạy được, danh sách mã Không đạt kèm phân loại [CODE]/[DOC] và nguyên nhân gốc (tệp:dòng nếu tìm được).
