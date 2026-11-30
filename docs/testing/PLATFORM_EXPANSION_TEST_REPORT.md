# Kiểm thử mở rộng SkinSyntaxVN

Môi trường local Docker/Nginx tại `127.0.0.1:8080`, branch `dev`, commit nền `7350169`, với Chrome có sẵn trên Windows.

| Kiểm tra | Kết quả |
|---|---|
| `php -l frontend/views/layouts/header.php` | PASS |
| `node --check e2e/storefront-navigation.playwright.js` | PASS |
| `git diff --check -- frontend/views/layouts/header.php frontend/public/assets/css/style.css` | PASS |
| `php backend/tests/unit/BrokenRoutesWiringTest.php` | PASS, 87 assertion về kết nối route và controller |
| `node e2e/storefront-navigation.playwright.js` | PASS ở 390×844, 430×932, 768×1024, 1024×768, 1440×900 và 1920×1080 |
| Mascot trang chủ | PASS, mở widget SYNA hiện có, DOM có một instance |

Playwright kiểm tra mở menu bằng Enter, các liên kết sản phẩm hiển thị, menu vừa viewport, trang chủ không tràn ngang, Escape đóng menu và focus quay về nút mở. Trên desktop, các liên kết trong thanh điều hướng mới trả HTTP 200. Luồng Sản phẩm mới được bấm qua giao diện và đánh dấu đúng trang hiện tại.

Ảnh kiểm tra ở `output/playwright/storefront-navigation/390.png` và `output/playwright/storefront-navigation/1440.png`. Nếu Playwright chưa có Chromium đóng gói, đặt biến `PLAYWRIGHT_CHROME_EXECUTABLE` thành đường dẫn Chrome đã cài.

Chưa chạy luồng đăng nhập, chat gửi tin, voucher, thanh toán, quản trị hoặc recommendation đầu cuối. Bộ kiểm tra thiết kế báo các cảnh báo về font và CSS có sẵn trong hai file dùng chung. M1 hiện xác minh navigation năm nhóm đang hiển thị. Thương hiệu, Cẩm nang và các milestone còn lại vẫn mở.

## Hồi quy sau khi mở rộng M1

| Phạm vi | Kết quả và bằng chứng |
|---|---|
| Header, mega menu, drawer, mascot SYNA | PASS. `node e2e/storefront-navigation.playwright.js` qua sáu viewport và mở đúng một widget SYNA. |
| Thương hiệu và catalog | PASS. `node e2e/platform-expansion.playwright.cjs` kiểm tra điều hướng, tìm hãng, phân trang và filter tại catalog. Runtime hiển thị 243 hãng có sản phẩm. |
| Trang ưu đãi và ví voucher | PASS ở mức giao diện công khai. Trang hiển thị campaign hiện có với 9 sản phẩm tại lúc chụp. Link ví chuyển khách về đăng nhập. |
| Voucher/đơn hàng | PASS cho unit `CheckoutCoreTest.php` (6 ca, dữ liệu trong bộ nhớ) và `BrokenRoutesWiringTest.php` (87 assertion). BLOCKED cho thao tác dùng voucher trên tài khoản local đã đăng nhập. |
| Recommendation và giỏ hàng | PASS cho phân trang public: hai trang trả 24 ID khác nhau, giữ lọc còn hàng và sắp xếp giá tăng, POST vào endpoint giỏ hàng thật thành công. GET sai phương thức vào `goiy_api` trả 405. Chưa gửi POST tư vấn AI cá nhân. |
| Livestream | PASS cho trang công khai và `LiveOfferTest.php` (13 ca). Chưa xác minh phát video thực hoặc nhận voucher live. |
| Chat nhân viên | PASS cho chuyển khách chưa đăng nhập về cổng đăng nhập và 38 kiểm tra nội dung hỗ trợ. BLOCKED cho gửi/nhận với tài khoản đã xác thực. |
| Floating Contact | BLOCKED. Chưa có URL chính thức của Zalo/Messenger nên chưa có nút để kiểm tra chồng lấn. |
| Cẩm nang | PASS cho xác minh route `cam_nang` trả 404. CMS mới ở giai đoạn thiết kế. |
| Kiểm tra tĩnh | PASS. `php -l` cho năm file PHP liên quan, `node --check` cho script Playwright mới và `git diff --check` trong phạm vi thay đổi. |

Ảnh kiểm tra trong `output/playwright/platform-expansion/`. Đã kiểm tra bề ngang trang thương hiệu và Goiy ở 390 px và trang ưu đãi ở 1440 px. Không seed campaign hoặc voucher cho kiểm thử.
