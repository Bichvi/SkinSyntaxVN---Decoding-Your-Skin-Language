# Kết quả tối ưu hiệu năng SkinSyntaxVN ngày 02/12/2026

Thay đổi ở source local trên nhánh `chore/production-cicd`, commit gốc `f81acd7`, cùng các thay đổi sẵn có trong working tree. Production được đo bằng HTTP và Chrome từ máy phát triển. Chưa deploy.

## Đo production

| Trang | TTFB Chrome | Nội dung và DOM sẵn sàng |
| --- | --- | --- |
| Trang chủ | 8,35 s | 10,41 s |
| Chi tiết sản phẩm 6376 | 5,16 s | 6,61 s |
| Danh sách sản phẩm | 2,49 s | 4,44 s |

Lần curl riêng cho trang chủ và chi tiết lần lượt có TTFB 12,77 s và 7,08 s. Các số đo là mẫu quan sát, không phải percentile hay SLA.

Các fragment HTML production cũng chậm. TTFB khối sản phẩm theo vấn đề da `home_concern&c=mun` là 2,44 s, sản phẩm tương tự là 2,35 s và lọc danh sách là 3,13 s. Các phản hồi này đều HTTP 200. [Dữ liệu Chrome](../../output/playwright/performance/production-baseline.json) · [Dữ liệu API/fragment](../../output/playwright/performance/api-latency.json).

Production trả HTML lớn, khoảng 699 KB ở trang chủ, 443 KB ở chi tiết và 533 KB ở danh sách khi đo DOM. CSS được truyền khoảng 103–111 KB, JavaScript khoảng 57–67 KB trong cửa sổ quan sát 2 giây sau DOMContentLoaded. Một số font icon riêng lẻ khoảng 118–157 KB. Ảnh popup đo được khoảng 157 KB. Đây là các phần còn có thể tối ưu tiếp bằng thay đổi cấu trúc view và hệ thống icon. Số đo tài nguyên phản ánh cache và thời điểm capture.

## Bottleneck và thay đổi đã áp dụng

- Luồng cũ của bản local trả shell rồi chuyển sang một yêu cầu HTML khác. Nó còn có thể đợi đăng ký Service Worker tới 1,5 giây trước khi gọi nội dung. Đã bỏ shell điều hướng tự động và chuyển worker sang network-first. Yêu cầu HTML bắt đầu ngay, mỗi lần mở trang có một document request. Những fragment sản phẩm dùng cập nhật tại chỗ.
- SYNA sử dụng một WebP RGBA 256×256, 14.674 byte, từ frame 01 gốc. Sáu PNG cũ tổng cộng 5.388.764 byte, được giữ như asset nguồn và không được loader tải. Ảnh WebP chỉ nhận `src` khi Global Loading xuất hiện. Chuyển động dùng CSS transform và opacity với spinner riêng. Reduced motion tắt animation.
- Loading có độ trễ 250 ms và không có thời gian hiển thị tối thiểu. Request bắt đầu trước timer UI. Skeleton bộ lọc và khối gợi ý ở ngay vùng tải. Hoàn tất hoặc thất bại đều kết thúc trạng thái busy, có nút thử lại khi lỗi. Worker trả đúng 503/504 khi lỗi hoặc timeout.
- Trang chi tiết truy vấn cùng tập đánh giá cho phân trang và thống kê số sao. Đã dùng lại kết quả không lọc trong một instance model/request, xóa bộ nhớ đệm khi ghi đánh giá. Profiler ghi nhận lượt đọc `danh_gia_san_pham` từ 4 xuống 2 và `danh_gia` từ 2 xuống 1 trong mẫu sản phẩm 6376. Kết quả được giữ trong request, tránh dữ liệu thống kê tồn tại sang request khác.
- Trang chủ dùng cursor để tìm phiên live công khai theo cùng thứ tự và ưu tiên hiện tại. Dừng khi tìm được phiên đang live, giữ phiên sắp diễn ra làm fallback. Bộ kiểm thử xác nhận tương đương logic cũ và trường hợp lịch sử trống.
- Manifest và worker script được trả trước session và database ở public web entry. Đường nội bộ của chat vẫn giữ ràng buộc hiện có. TTFB local của manifest và worker sau sửa khoảng 17 ms và 16 ms.
- Nginx có cấu hình cache tĩnh cho WebP/AVIF, worker đổi namespace cache để bỏ script cũ. Ảnh sản phẩm ngoài màn hình hiện đã có lazy loading trong các view được kiểm tra. Gzip đang được bật. Kiểm tra cấu hình Nginx đã qua. Cấu hình mới sẽ có hiệu lực trên production sau một lần triển khai được yêu cầu riêng.

## Đo local trước và sau

| Trang | Trước, Chrome | Sau, lượt 1 | Sau, lượt 2 | Document requests trước → sau |
| --- | --- | --- | --- | --- |
| Trang chủ | 7,65 s | 5,11 s | 8,82 s | 2 → 1 |
| Chi tiết 6376 | 5,16 s | 2,45 s | 9,39 s | 2 → 1 |
| Danh sách | 3,32 s | 3,06 s | 3,97 s | 2 → 1 |

Các lượt có biến động backend và cache, nên chưa đủ cơ sở khẳng định một tỷ lệ cải thiện thời gian tải ổn định. Lợi ích được kiểm chứng trực tiếp là một document request, không đợi animation/đăng ký worker, không tải bộ PNG và giảm truy vấn đánh giá trùng.

Ba mẫu curl local cuối có trung vị TTFB khoảng 4,15 s cho trang chủ, 1,88 s cho chi tiết và 0,71 s cho danh sách. Đây là yêu cầu guest tải trước, với trạng thái cache có thể khác các lượt Chrome. [Trước](../../output/playwright/performance/before.json) · [Sau lượt 1](../../output/playwright/performance/after.json) · [Sau lượt 2](../../output/playwright/performance/after-final.json) · [Ba mẫu HTTP](../../output/playwright/performance/http-local-after.json).

Profiler PHP local ghi nhận MongoDB là phần lớn thời gian. Ở mẫu trang chủ 4,54 s, hai lần find sản phẩm mất khoảng 2,04 s. Redis ping trong các mẫu khoảng 5,5–23,2 ms và có cache hit. Chi tiết có nhiều lượt đọc collection đánh giá, đơn hàng và hỏi đáp nối tiếp. Profiler chỉ in tên collection, số lượt và thời gian, không in nội dung query hay thông tin khách hàng. Không kết nối trực tiếp database production và chưa có telemetry nội bộ production để kết luận index hoặc tài nguyên server là nguyên nhân. [Profiler trang chủ](../../output/playwright/performance/php-home.txt) · [Chi tiết sau giảm query](../../output/playwright/performance/php-detail-final.txt).

## Kiểm thử

- `node e2e/performance-loading.playwright.cjs` kiểm tra 390, 820, 1440px với mạng nhanh và Slow 4G giả lập 150 ms latency, 1,6 Mbps download. PASS 24 ca API gồm thành công nhanh, chậm, HTTP 503 và timeout. Fetch bắt đầu trong 0,5 ms ở lượt đo, trước khi skeleton hiện. PASS sáu lượt kiểm tra WebP tải đúng lúc, Global Loading kết thúc ngay và reduced motion. Timeout của ca API được rút còn 400 ms để kiểm thử, giới hạn mặc định vẫn là 20 giây.
- `node e2e/performance-navigation.playwright.cjs` dùng proxy HTTP thật và Service Worker tại ba kích thước để xác nhận một document request, HTTP 503, thử lại, timeout điều hướng 20 giây và phục hồi.
- Bộ điều hướng sẵn có chạy với `STOREFRONT_TEST_URL=http://127.0.0.1:8080`, `STOREFRONT_NAV_ONLY=1`. PASS tại 390, 430, 768, 1024, 1440, 1920px.
- ProductReviewReadModelTest PASS 24/24. HomeCacheRefreshTest PASS 8/8. AuthThrottleTest PASS 24/24. ChatCartEffectTest PASS 11/11. Live logic và LiveAudience PASS. ChatAgentInternalAuthTest PASS 19/19 với `php -d output_buffering=4096`. Nếu chạy CLI không có output buffering, test này tự xuất output trước header và có lỗi headers-already-sent.
- PHP lint, JavaScript syntax, `git diff --check`, WebP alpha/dimensions và `docker exec skinsyntax-nginx nginx -t` PASS.

[Kết quả loading](../../output/playwright/performance/loading-results.json) · [Kết quả điều hướng lỗi/timeout](../../output/playwright/performance/navigation-results.json).

Chưa chạy thanh toán thật, OAuth tài khoản thật, phát livestream hay nội dung AI mất phí. Một số ảnh từ CDN ngoài vẫn có thể lỗi. Nội dung HTML lớn, nhiều font icon và truy vấn MongoDB có độ trễ cao vẫn cần được theo dõi sau triển khai. Production chưa có số liệu sau sửa vì chưa deploy. Không thay đổi tài nguyên AWS hay thêm dịch vụ.

## File thay đổi trong đợt tối ưu này

`backend/app/services/StorefrontLoadingShell.php`, `backend/app/models/DanhGia.php`, `backend/app/models/PhienLive.php`, `backend/app/controllers/HomeController.php`, `backend/tests/profile_storefront.php`, `backend/tests/unit/ProductReviewReadModelTest.php`, `backend/tests/unit/live_logic_test.php`, `frontend/views/layouts/header.php`, `frontend/public/assets/loading/syna.html`, `frontend/public/assets/loading/shell.html`, `frontend/public/assets/css/loading-ui.css`, `frontend/public/assets/js/loading-ui.js`, `frontend/public/assets/js/loading-shell.js`, `frontend/public/assets/js/loading-shell-worker.js`, `frontend/public/assets/js/home-preview-worker.js`, `frontend/public/assets/images/syna-running/syna-loader-v1.webp`, `sw.js`, `backend/sw.js`, `frontend/public/sw.js`, `nginx/nginx.conf`, `e2e/performance-audit.cjs`, `e2e/performance-loading.playwright.cjs`, `e2e/performance-navigation.playwright.cjs`, `e2e/syna-loading.playwright.cjs`.
