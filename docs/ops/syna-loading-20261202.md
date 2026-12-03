# SYNA — kết quả triển khai và kiểm thử ngày 02/12/2026

> Hồ sơ của đợt triển khai sáu frame trước đây. Thiết kế loader hiện tại và số liệu mới nằm trong [báo cáo tối ưu hiệu năng](performance-20261202.md). Đợt tối ưu thay sáu frame bằng một WebP và bỏ shell điều hướng kép.

Thử nghiệm chạy trên bản Docker local tại `http://127.0.0.1:8080`, trong working tree của nhánh `chore/production-cicd` tại commit gốc `f81acd7`. Các lỗi có kiểm soát được tạo trong proxy của Playwright.

## Nguyên nhân của màn hình “Thử tải lại”

Trước khi sửa, trang chủ trả HTTP 200 với TTFB 2,98 giây và trang chi tiết sản phẩm 6376 trả HTTP 200 với TTFB 6,60 giây. Trong khoảng log PHP đã kiểm tra không có exception tương ứng. Hai số đo này mô tả các yêu cầu local đã chạy.

Khi proxy trả HTTP 503, Service Worker trả lại HTTP 200 và đánh dấu trang là `offline` dù trình duyệt vẫn online. Skeleton cũng hiển thị liên kết “Thử tải lại” ngay khi đang tải bình thường. Nhánh lỗi chỉ chờ sự kiện online tiếp theo, nên trang vẫn đứng ở bản xem trước sau khi backend phục hồi. Yêu cầu điều hướng chưa có thời hạn. [Bằng chứng trước khi sửa](../../output/playwright/syna-loading/baseline.json)

## Các file thay đổi

| File trong repository | Thay đổi |
| --- | --- |
| `index.php`, `backend/public/index.php`, `frontend/public/index.php`, `backend/app/services/StorefrontLoadingShell.php` | Trả HTML khung cho điều hướng GET công khai đủ điều kiện trước công việc session và database. Giữ tham số lọc lặp, đường dẫn triển khai và liên kết mở trang khi tắt JavaScript. |
| `frontend/views/layouts/header.php`, `frontend/views/layouts/footer.php`, `frontend/views/home.php` | Gắn component, template skeleton và đường dẫn asset chung của cửa hàng. |
| `frontend/public/assets/loading/{shell,syna,skeleton}.html`, `frontend/public/assets/css/loading-ui.css`, `frontend/public/assets/js/loading-ui.js` | Bố cục toàn trang và cục bộ, preload, vòng xoay, dấu chân, trạng thái chờ/lỗi/thử lại và giảm chuyển động. |
| `frontend/public/assets/images/syna-running/` | Sáu PNG theo thứ tự trong ZIP, kèm README, manifest và ảnh xem trước của bộ asset. SHA-256 của cả sáu PNG trùng file gốc. |
| `sw.js`, `backend/sw.js`, `frontend/public/sw.js`, `frontend/public/assets/js/{home-preview-worker,loading-shell-worker,loading-shell}.js` | Ưu tiên luồng điều hướng có giới hạn chờ cho các route công khai được hỗ trợ. Giữ mã lỗi server và bản xem trước công khai khi mất mạng. Tải lại sau khi có mạng. |
| `frontend/public/assets/js/{live-filter,home-graph}.js` | Danh sách và gợi ý theo vấn đề da dùng skeleton và nút thử lại tại chỗ. Yêu cầu cũ không ghi đè kết quả mới. |
| `e2e/syna-loading.playwright.cjs`, `e2e/storefront-navigation.playwright.js`, `e2e/storefront-swr-fixture.cjs` | Kiểm tra bằng Chrome, đợi trang thật sẵn sàng cho thao tác bàn phím, phục vụ các asset mới trong fixture với chính sách cache tương ứng Nginx. |

## Kết quả

| Nhóm kiểm tra | Kết quả |
| --- | --- |
| Loading UI tại 390 × 844, 820 × 1180, 1440 × 1000 | **PASS 42/42**, mỗi kích thước 14 ca. |
| Truy cập trực tiếp và chuyển từ trang chủ qua liên kết sản phẩm | **PASS** với dữ liệu PHP thực. Khung HTML hiện trước dữ liệu, nội dung chính thay thế loader. |
| Bộ lọc sản phẩm và gợi ý theo vấn đề da | **PASS** với yêu cầu chậm, HTTP 503, thử lại. Bộ lọc cũng từ chối HTTP 200 chứa dữ liệu sai định dạng. |
| Timeout, ngoại tuyến và phục hồi | **PASS**. Sau 20 giây yêu cầu treo kết thúc với trạng thái timeout. Thử lại sau lỗi và khôi phục kết nối tải được dữ liệu. Lần đầu chưa có worker cũng hiển thị đúng lỗi 503 trong phép thử riêng. |
| Animation và khả năng tiếp cận | **PASS**. Đo đủ sáu frame theo thứ tự, tỷ lệ hiển thị 1:1, vòng xoay độc lập, trạng thái tĩnh khi bật reduced motion. Yêu cầu nhanh không làm bật overlay. Có skeleton và chuyển sang nội dung thật khi tắt JavaScript. |
| Hồi quy điều hướng bàn phím | **PASS 6/6** tại 390, 430, 768, 1024, 1440, 1920px. |
| Hồi quy Service Worker với fixture | **PASS** cho reload, vị trí cuộn, reconnect, route và phân tách dữ liệu giữa tài khoản. |
| Hợp đồng khách và kiểm thử đơn vị | **PASS** kiểm tra route đăng nhập, giỏ hàng, thanh toán và livestream bỏ qua shell. AuthThrottle 24/24, ChatCartEffect 11/11 và LiveAudience trả mã thoát 0. |
| Kiểm tra source | **PASS** PHP lint, `node --check`, `git diff --check`, đối chiếu sáu PNG. |

Để chạy lại 3 kích thước với Docker local đang hoạt động, dùng `node e2e/syna-loading.playwright.cjs` tại repository. [Chi tiết từng ca và Network](../../output/playwright/syna-loading/results.json) · [Ảnh 390px](../../output/playwright/syna-loading/loading-390.png) · [Ảnh 820px](../../output/playwright/syna-loading/loading-820.png) · [Ảnh 1440px](../../output/playwright/syna-loading/loading-1440.png).

Một số URL ảnh sản phẩm của CDN ngoài trả HTTP 404. Sự cố này xuất hiện trong mục `externalResources` của kết quả. Các frame SYNA nằm trong source local. Kiểm thử chưa thực hiện giao dịch thanh toán, đăng nhập với tài khoản thật, hội thoại AI hay phát livestream. Chưa có log của phiên production trong ảnh người dùng để xác định backend đã trả mã gì lúc đó.
