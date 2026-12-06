# Mua hàng qua Syna trong livestream có OTP

Ngày 06/12/2026, nhánh `syna_10_11`. Người dùng đã duyệt phương án A.

## Mục đích

Khách đang xem live gõ cho Syna là muốn mua một sản phẩm đang bán trong phiên. Syna hiện thẻ xác nhận đơn, gửi mã OTP qua email để chặn đơn ảo, nhập đúng mã thì chuyển ngay sang trang thanh toán (`r=thanhtoan`).

## Mục tiêu, ngoài phạm vi

Mục tiêu: nhận ý muốn mua với sản phẩm trong phiên, thẻ xác nhận chỉ người hỏi thao tác được, OTP email, chuyển sang thanh toán với giá live.

Ngoài phạm vi: sản phẩm ngoài phiên (giữ câu chuyển sang Chat với Syna), nút Mua ngay hiện có (không thêm OTP), tạo đơn ngay trong live (trang thanh toán vẫn tạo đơn), sửa đặc tả báo cáo.

Không chấp nhận: người xem khác bấm được thẻ của người hỏi, mã nằm trên URL hoặc log ngoài chế độ demo, đổi giá hay vượt giới hạn deal so với nút Mua ngay.

## Phương án đã cân nhắc

A (chọn): chỉ sản phẩm trong phiên, OTP rồi sang thanh toán. Dùng lại `ChatOrderOtp`, `Mailer` và phần chuẩn bị thanh toán của nút Mua ngay.
B: như A và thêm OTP cho nút Mua ngay. Không chọn vì đổi luồng UC21 đang có.
C: chuyển hết sang Chat với Syna. Không chọn vì khách phải rời phòng live.

## Thiết kế

1. Nhận ý muốn mua trong `liveSynaAnswer` bằng luật: câu có từ mua, đặt, chốt, lấy, cho mình. So các từ còn lại với tên, thương hiệu, loại của sản phẩm trong phiên. Một sản phẩm khớp thì tin trả lời kèm dữ liệu thẻ mua. Nhiều sản phẩm thì liệt kê để khách nói rõ. Không khớp thì câu chuyển hướng cũ. Đọc số lượng trong câu nếu có, mặc định 1.
2. Tin trả lời của Syna lưu thêm trường `buy_offer` (mã sản phẩm, deal, tên, giá live, số lượng). Giao diện chỉ hiện nút cho người gửi câu hỏi gốc.
3. Route mới `api_live_order_otp`: đăng nhập, không phải nhân viên, CSRF, giới hạn 3 lần trong 10 phút, deal còn mở, gửi mã tới email tài khoản, trả email đã che.
4. Route mới `api_live_order_confirm`: kiểm mã, rồi chạy cùng phần chuẩn bị của Mua ngay (tồn kho, giới hạn deal, `checkout_items`, COD), trả `checkout_url`.
5. Mã OTP live dùng khóa riêng, không đè mã của chatbot.

## Để lại cho người làm

Câu chữ cụ thể, cách tách hàm dùng chung với Mua ngay, kiểu dáng thẻ theo CSS `live.php` hiện có.
