# Nguồn sơ đồ tuần tự V7

Bộ này thay toàn bộ 22 hình tuần tự đang có trong Chương 4 của V6. UC01 chia hai phần (a), (b), cùng số Hình 4.1. UC10 gồm sáu phần (a)–(f), cùng số Hình 4.2: đăng nhập mật khẩu; OAuth; đối chiếu tài khoản sau OAuth; xác nhận liên kết qua email; yêu cầu khôi phục; đặt lại mật khẩu. Tổng cộng 28 trang vẽ. Mã UC và số hình còn lại giữ nguyên.

## Định dạng và phong cách

- `TuanTu_V7_Classic_UML.drawio`: nguồn tổng hợp gồm các hình, ký hiệu và thông điệp sửa được; mỗi flow cũng có file `.drawio` riêng.
- `.svg`: vector chữ thật, sửa được; `.png`: xuất 3×, dùng để chèn Word.
- Cùng Arial, Actor hình người, ký hiệu Boundary/Control/Entity/Database/External Service, tên trong khung chữ nhật, lifeline nét đứt, activation xanh `#8BCFE6`. Lời gọi dùng mũi tên liền đầu đặc; phản hồi nét đứt đầu mở; tác vụ nền dùng đầu mở.
- Khung `alt` phân nhánh bằng đường đứt; `opt` và `loop` có điều kiện rõ ràng.
- Dùng phong cách trực quan tương thích mẫu Visual Paradigm người dùng cung cấp. Đây là nguồn draw.io/SVG, **không phải dự án Visual Paradigm native (.vpp)**. Máy có VP-UML 10.0; không tìm thấy project gốc cho các hình này và kết nối điều khiển Windows không khả dụng. Không sử dụng Mermaid hoặc PlantUML.

## Căn cứ và giới hạn

Đối chiếu Chương 3 của V6 với router, controller, model, service PHP và endpoint/worker Python hiện tại. Danh sách thay đổi và đường dẫn source ở `DanhSach_Hinh_DaSua_V7.csv`; hash và vị trí hàm trong `_SPEC_AUDIT/10_Sequence_VP_20261202/code-evidence-V7.json`.

Các nhãn như “Kiểm tra dữ liệu”, “Ghi đơn” mô tả trách nhiệm xử lý; chỉ nhãn có tên hàm/route cụ thể mới được xem là tên trong code. Một số lifeline gộp các thành phần thực cùng phạm vi; không khai báo lớp mới. BFF có các truy vấn Mongo trực tiếp ở nơi code thực hiện; không ép qua model giả.

Đây là kiểm chứng thiết kế theo source và cấu trúc/render tài liệu. Không khẳng định đã chạy lại toàn bộ nghiệp vụ website, SMTP, provider AI, render/phát video hay luồng live trong lượt sửa hình. Những hạn chế hiện thực ở Bảng 4.2 tiếp tục giữ nguyên.

## Sử dụng

Mở `.drawio` bằng diagrams.net hoặc draw.io Desktop để chỉnh từng đối tượng. SVG có thể chỉnh bằng công cụ vector. Trong bản Word V7, caption của toàn bộ hình được thay có highlight vàng; hình giữ nền trắng để không ảnh hưởng đọc/in.
