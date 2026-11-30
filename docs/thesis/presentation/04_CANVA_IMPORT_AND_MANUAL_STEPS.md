# Nhập và hoàn thiện trên Canva Pro

## Trạng thái tích hợp

Connector Canva chính thức đã import bản PPTX v3 thành design `DAHb2vFqkaU`, đủ 26 trang 1920×1080. Link chỉnh sửa: `https://www.canva.com/d/457Ywa41l4z7xWP`. Link xem: `https://www.canva.com/d/3zJUFTab_ZhKluE`. `list-brand-kits` trả về rỗng; chưa xác minh được Brand Kit/Pro element cụ thể. Connector không cung cấp trạng thái animation/transition trong phiên này.

## Quyền và chia sẻ

1. Mở link chỉnh sửa bằng đúng tài khoản/team Canva đã kết nối.
2. Xác nhận quyền `Can edit` của hai thành viên; không bật public edit.
3. Nếu link yêu cầu đăng nhập lại, dùng OAuth/đăng nhập Canva chính thức; không cung cấp cookie, mật khẩu hoặc access token trong hội thoại.

## Đối chiếu hoặc import bản dự phòng

1. Bản Canva hiện có đã đủ 26 trang và giữ ảnh repository, sơ đồ, biểu đồ và số liệu từ PPTX.
2. Dùng `output/SkinSyntaxVN_KhoaLuan_Defense_V1_FINAL_v3.pptx` làm bản dự phòng/chuẩn đối chiếu.
3. Tên thiết kế đã đúng: **SkinSyntaxVN | Khóa luận tốt nghiệp — Defense V1**.
4. Kiểm tra đủ 26 trang và tỷ lệ 16:9.
5. Giữ Arial nếu cần độ ổn định. Chỉ đổi toàn bộ sang Be Vietnam Pro khi đã kiểm tra lại dấu tiếng Việt, line wrap và công thức.
6. Thay placeholder trang bìa bằng tên đề tài chính thức, họ tên/MSSV và tên đầy đủ giảng viên hướng dẫn.

## Hoàn thiện thủ công

- Áp dụng Brand Kit nếu màu thực tế vẫn tương thích với `#254637`, `#B8CBB0`, `#F5F3EB`, `#FFFFFF`, `#BAA981`.
- Chèn video theo `02_ASSET_REGISTER.md`; đặt playback bằng click, không autoplay toàn trang.
- Áp dụng hiệu ứng theo `03_ANIMATION_AND_TRANSITION_PLAN.md`.
- Nếu dùng Premium Elements, chỉ dùng một họ line icon/technology icon; không đổi ảnh giao diện thật thành ảnh stock.
- Có thể thêm browser/laptop mockup quanh screenshot, nhưng phải giữ screenshot không bị crop mất thông tin bằng chứng.
- Không upload secret, log chứa token, dữ liệu khách hàng hoặc file cấu hình nhạy cảm.

## Xuất và chia sẻ

- Tạo link **Can edit** chỉ cho thành viên nhóm; không bật public edit.
- Tạo link trình chiếu/view nếu nhóm cần gửi giảng viên.
- Xuất thêm PDF Standard và PowerPoint; mở lại cả hai để kiểm tra font, biểu đồ, video và thứ tự animation.
- Giữ file PPTX gốc làm bản offline nếu Canva hoặc mạng gặp sự cố.
