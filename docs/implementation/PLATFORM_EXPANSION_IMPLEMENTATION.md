# Triển khai mở rộng SkinSyntaxVN

## M1 · Navigation

Thanh điều hướng dùng chung gồm Trang chủ, Sản phẩm, Tư vấn làn da, Ưu đãi và Livestream. Các mục dẫn đến `home`, catalog và các nhóm `product_collection`, `goiy`, `flash_sale` và `live`. Nhóm Sản phẩm dùng lại cây danh mục trong mega menu và bộ điều khiển Bootstrap của header. Drawer mobile lấy các đích từ cùng danh sách PHP. Trang hiện tại được đánh dấu bằng `aria-current` trên liên kết tương ứng.

- `frontend/views/layouts/header.php` chứa danh sách đích và markup.
- `frontend/public/assets/css/style.css` chứa trạng thái hover, focus, active và kích thước mega menu.
- `e2e/storefront-navigation.playwright.js` kiểm tra giao diện trên ứng dụng local.
- Thay đổi API, router, schema và dữ liệu nghiệp vụ trong M1 Navigation đều bằng 0.

Thương hiệu hiện có bộ lọc catalog và khối khám phá ở trang chủ. Điểm vào dành riêng cho khám phá thương hiệu và Cẩm nang vẫn chưa có trong menu. Ưu đãi dùng trang Flash Sale hiện có và nhóm Sản phẩm có liên kết tới sản phẩm giảm giá. Có thể mở rộng nội dung ưu đãi trong chính trang Flash Sale khi hoàn thành kiểm chứng nghiệp vụ.

## M2 · Kiểm tra bước đầu

`syna-mascot.js` đã nối nút mascot tới `window.openSynaChat()`, do `ai_chat_widget.php` cung cấp. Nguồn cấu hình `SupportKnowledge::contact()` hiện cung cấp hotline, email và giờ hỗ trợ. Floating contact còn cần URL Zalo và Messenger chính thức. Chưa xác minh contract lấy toàn bộ kết quả recommendation có phân trang.

## Bổ sung sau M1 · Thương hiệu và Cẩm nang

Menu desktop và drawer dùng liên kết Thương hiệu tới `danhmuc&view=brands`. Mega menu Sản phẩm có lối tắt cùng đích. `HomeController::danhmuc()` dùng facet catalog, đếm sản phẩm từ `san_pham` theo mã hãng và ánh xạ tên từ `thuong_hieu`. Danh sách hỗ trợ tìm theo tên và phân trang 48 hãng. Trang theo hãng dùng filter `tatca&thuong_hieu[]=...` để giữ bộ lọc và phân trang của catalog. Nếu sau này cần logo, xuất xứ và hồ sơ biên tập, có thể bổ sung phần giới thiệu ở điểm vào catalog này sau khi xác minh dữ liệu nguồn.

Chưa tìm thấy route bài viết hoặc CMS có thể dùng lại. Đề xuất tích hợp CMS vào Admin hiện tại qua sidebar và RBAC; tách quyền viết/sửa nháp khỏi quyền xuất bản, kiểm tra quyền ở controller, yêu cầu CSRF cho thao tác ghi và lưu lịch sử người sửa. Mỗi bài cần slug ổn định, tiêu đề, tóm tắt, nội dung đã làm sạch, chuyên mục, nguồn biên tập, trạng thái nháp/xuất bản/ẩn và thời điểm xuất bản. Giai đoạn triển khai cần chốt lưu trữ và quy trình duyệt. Trang công khai chỉ đọc bài đã xuất bản; menu Cẩm nang chỉ xuất hiện khi có điểm vào hoạt động và có bài đã duyệt. Phần này hiện là thiết kế, chưa triển khai CMS hoặc tạo nội dung.

## Ưu đãi và liên hệ

`flash_sale` là điểm vào Ưu đãi & Khuyến mãi. Phần Flash Sale vẫn dùng campaign, lịch sắp diễn ra và các trạng thái hiện có. Mục voucher dẫn tới ví theo tài khoản và checkout hiện có. Mục điểm thưởng dẫn tới số dư Xu trong hồ sơ. Danh sách `Voucher::listVouchers()` phục vụ Admin và có thể chứa mã cấp riêng từ CustomerVoucher hoặc livestream. Cần cơ chế đánh dấu voucher được phép công bố trước khi tổng hợp mã công khai.

Hotline đã có trong `SupportKnowledge::contact()` và hiển thị ở header hiện tại. Chưa tìm thấy cấu hình URL chính thức cho Zalo và Messenger trong cấu hình mẫu, nội dung hỗ trợ hoặc view. Floating Contact chờ hai URL để triển khai và kiểm tra vị trí với hai widget chat.

## Recommendation và khám phá sản phẩm

| Phần | Hợp đồng hiện tại |
|---|---|
| Khám phá công khai trên `goiy` | Dữ liệu catalog thật, lọc theo từ khóa, danh mục, hãng, giá, da, đánh giá, ưu đãi và tồn kho. Sắp xếp và phân trang 24 sản phẩm dùng chung `SanPham::paginate()`. Khóa cache chứa số trang và bộ lọc. |
| Routine cá nhân | `HomeController::fetchLlamaIndexRecommendations()` hợp nhất lựa chọn theo bước từ content-based PHP và AI đồng bộ khi được bật. Có lý do hoặc lời giải thích từ dữ liệu sản phẩm/AI, tùy kết quả. |
| `goiy_api` | Endpoint POST tư vấn hiện tại. Payload trả tập sản phẩm đã chọn và lý do khi có. Chưa có tổng ứng viên, cursor hoặc offset để lấy toàn bộ tập gợi ý cá nhân. |
| Tồn kho và giỏ hàng | Thẻ dùng `product_is_out_of_stock()` để hiển thị trạng thái và vô hiệu hóa mua. Form dùng `them_gio_hang_ajax`; kiểm tra tồn kho vẫn do backend giỏ hàng xử lý. |

Phân trang mới chỉ áp dụng cho kết quả lọc catalog. Việc mở rộng phân trang kết quả gợi ý cá nhân cần một hợp đồng ổn định riêng cho tập ứng viên đã xếp hạng.
