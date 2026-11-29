# Kịch bản demo trên skinsyntaxvn.app

Ở phần storefront, mở catalog, chọn một SKU và mở SYNA. Có thể minh họa cache ảnh bằng cột **Transferred** của Chrome khi mở lại trang. Bài đo ngày 27/11 thấy ảnh 144 × 144 tải 0 byte ở lần mở thứ hai. Với luồng Live, chỉ đưa phần ghi MP4 trên production vào buổi demo sau khi hai thiết bị phát, nhận và tua lại được trên chính tên miền này.

Chạy kiểm tra trong [readiness](THESIS_DEMO_READINESS.md) trước. Mở sẵn từng vai trò trong profile riêng, mỗi vai trò chỉ dùng dữ liệu demo. Giữ các mục có trạng thái `BLOCKED`, `FAIL` hoặc `NOT TESTED` trong danh sách chuẩn bị, không trình bày chúng như luồng production đã qua nghiệm thu.

## Customer

1. **Khách vãng lai.** Mở trang chủ, chọn một danh mục và thương hiệu, mở chi tiết sản phẩm. Mở lại một trang đã xem và quan sát thời gian hiển thị dữ liệu lưu.
2. **Xác thực.** Đăng ký bằng hộp thư demo, nhận và nhập OTP. Đăng xuất, thử đăng nhập lại. Kiểm Google/Facebook bằng tài khoản thử đã cấu hình và kiểm quên mật khẩu ở một lượt chuẩn bị riêng.
3. **Cá nhân hóa.** Trả khảo sát da cho tài khoản demo. Mở `goiy`, kiểm loại da và đọc các lý do gợi ý. Gửi ví dụ “Tôi da dầu và muốn serum Niacinamide” cho Syna, đối chiếu mã sản phẩm hiện có.
4. **Tìm kiếm.** Tìm “niacinamide” và một câu dạng nhu cầu tự nhiên. Giải thích khác biệt giữa kết quả từ khóa, semantic và phần đồ thị nếu có.
5. **Mua sắm.** Lưu yêu thích, thêm SKU demo vào giỏ, kiểm số lượng, giá và voucher với server. Chỉ tạo đơn và hiện trạng thái qua kênh sandbox đã duyệt. Kiểm lịch sử mua và đánh giá cho chính tài khoản demo.

## Staff

Playwright đã xác minh mở đúng dashboard, giữ phiên, chặn trang Admin và đăng xuất bằng Staff demo.

1. Đăng nhập Staff và mở `staff_dashboard`. Chỉ mở dữ liệu của đơn demo.
2. Xử lý một đơn demo theo quyền được giao. Ghi lại trạng thái trước và sau, kiểm Customer nhìn thấy trạng thái mới.
3. Thử truy cập một màn hình chỉ dành cho Admin để chứng minh phân quyền thực sự được kiểm ở máy chủ.

## Admin

Playwright đã xác minh mở đúng dashboard và form quản lý tài khoản, giữ phiên và đăng xuất bằng Admin demo.

1. Đăng nhập Admin, mở `admin_dashboard`, xem catalog, tài khoản và đơn demo.
2. Thực hiện các thay đổi sản phẩm, tồn kho, voucher, flash sale và trạng thái đơn chỉ trên dữ liệu đã chỉ định. Kiểm tác động trên website Customer.
3. Mở `admin_reports`, so khớp số liệu thấp nhất có thể kiểm với dữ liệu demo. Mở `admin_feature_feedback`, chọn filter và tải CSV chỉ chứa tập demo được phép. Kiểm cột và số dòng.

## AI, Live và mobile

1. **Agent V2.** Thử hội thoại buộc gọi công cụ rồi hỏi tiếp cùng ngữ cảnh khi đăng nhập Customer demo. Kiểm đúng một `done`. Thử đóng widget khi đang trả lời. Nếu gặp `error` khi Groq giới hạn, ghi kết quả và giữ khóa mua hàng.
2. **Livestream.** Cho Host và Customer vào cùng phòng từ hai thiết bị. Kiểm âm thanh, hình ảnh, chat và ghim SKU demo. Mở lại replay nếu tính năng này đã được nghiệm thu.
3. **AI Idol và Voice.** Khi có đủ worker và kênh publish thử, chạy một campaign mới, theo dõi đầu ra từ queue đến player. Lấy MP4 CPU 8 giây đã đo làm bằng chứng renderer. Giữ kiểm thử PCM riêng cho đến khi Co-Host phát được track thật.
4. **Ứng dụng.** Mở app đã cài bằng backend production, dùng phiên demo để thử catalog, hồ sơ, giỏ và đồng bộ thay đổi. Dùng màn hình mobile web để kiểm responsive riêng.
