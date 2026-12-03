# Khôi phục prefetch, cache/SWR và SYNA — 02/12/2026

Nhánh `dev`, HEAD gốc `f81acd7`. Working tree có nhiều thay đổi trước nhiệm vụ; giữ nguyên các thay đổi đó. Không merge/main, commit, deploy, sửa dữ liệu Atlas hoặc thêm dịch vụ/tài nguyên AWS.

## Đối chiếu code cũ

Đã đọc README repository, README trong ZIP SYNA, lịch sử và source hiện tại.

| Cơ chế | Bằng chứng | Quyết định và hành vi sau sửa |
|---|---|---|
| Live hover 2.200 ms, modal, “Sẵn sàng xem” | `git log --all -S '2200'`, commit `5c026a3`; `live-commerce.js::bindProductPreviewIntent` | **COMBINE**: giữ UI/modal và thời gian dwell. Code cũ chỉ decode ảnh/bật class; chưa gọi API chi tiết. Nay hover thực sự lấy payload, mở modal dùng chung promise/cache. |
| Speculation Rules trong footer | `git show HEAD:frontend/views/layouts/footer.php` | Ý định tải trước được giữ bằng bộ quản lý chung có dwell/cancel/budget, thay danh sách speculative rộng bao gồm route cá nhân. Không bật đồng thời hai engine gây request trùng. |
| Page cache trong `sw.js`, `backend/sw.js` | Cache HTML cũ 24h; nhánh đã không được gọi trong source đầu nhiệm vụ | Khôi phục cache-first cho HTML guest đủ điều kiện qua worker chung, có SWR và TTL ngắn. Giữ cache static. Không phục hồi việc lưu HTML tài khoản vào disk dùng chung. |
| Preview/snapshot worker | `git show HEAD:frontend/public/assets/js/home-preview-worker.js`; diff working tree | Source đầu nhiệm vụ dùng network-first, snapshot chỉ còn dùng khi lỗi. Nay trang có bản guest cache dùng ngay; cold load vẫn đi qua request có deadline/retry hiện có, không quay lại shell → request HTML lần hai. |
| Revalidate phía client | `home-preview.js`, `storefront-swr-contract.js` | **KEEP/COMBINE**: dùng lại contract route, snapshot, scroll, private badge và hàm cập nhật region. Nối thông báo worker vào cùng cơ chế reconcile; cập nhật title/ảnh/giá/kho, giữ handler review/wishlist/cart. |
| PHP/Flask Redis cache | CacheService, ProductQueryCache, SanPham display cache, Flask response/candidate cache | **KEEP CURRENT**: giữ Redis/SWR/invalidation đã có; kiểm tra thực Redis. Không thay cách tính recommendation hay checkout. |

GitNexus đã kiểm tra các hàm cũ; các kết quả giải được chủ yếu LOW nhưng có cạnh gọi động bị thiếu. Helper mới/untracked trả UNKNOWN nên đã kiểm tra trực tiếp ba entrypoint, import worker và các caller JS. Runner pnpm gặp EPERM/EXDEV; dùng trực tiếp CLI GitNexus đã cài trong cache local để kiểm tra tiếp, không cài thư viện mới.

## Prefetch và browser cache đang hoạt động

- Hover/focus đủ 2,2 giây mới tải; pointerleave/focusout hủy timer. Không còn idle preload hai sản phẩm tự động khi trang chủ vừa tải. Tối đa ba sản phẩm speculative trong mỗi document.
- Trên touch, pointerdown có thể bắt đầu request khi mạng/thiết bị phù hợp. Native navigation dùng lại request đó, không trì hoãn click. Slow 4G, save-data hoặc thiết bị ít tài nguyên bỏ speculative prefetch.
- Payload modal theo `live:<room>:<SKU>`; catalog theo SKU/canonical URL. Main image được preload/decode sau khi có HTML chi tiết. Promise dùng chung cho hover và click/modal, có TTL mềm 30s và hạn dùng 120s.
- Worker giữ HTML guest trong bộ nhớ, theo tab, tối đa ba PDP mỗi tab và 24 entry tổng, mỗi HTML tối đa 900.000 ký tự, hard TTL 120s. Không ghi HTML này xuống CacheStorage. Bộ nhớ là best-effort: browser có thể dừng worker/thu hồi cache, khi đó dùng server bình thường.
- Cache HIT hiển thị trước. Kiểm tra generation Redis ở nền; nếu generation giữ nguyên và snapshot còn fresh thì tránh dựng lại HTML. Khi đổi generation hoặc snapshot stale, dùng một refresh nền rồi gửi HTML mới tới đúng tab/URL. Click trong lúc tải dùng cùng flight. Nếu generation đổi giữa hai lần refresh, hoàn thành flight cũ rồi xếp một refresh cho generation mới, không chạy song song hai request giống nhau.
- Khi HTML mới về, cập nhật các region hiện có và giữ scroll/focus. Không thay toàn bộ DOM hoặc chạy lại script HTML. PDP kiểm tra SKU trước khi áp dữ liệu; các form/handler review, wishlist và cart được giữ. Nút mua, nhãn kho và giới hạn số lượng phản ánh dữ liệu mới.
- Header chỉ cho phép cache các trang guest công khai đã render thành công, không có giỏ/hồ sơ guest/flash/auth/search query. Cart, đơn hàng, thanh toán, OTP, đăng nhập và `/goiy` không được đưa vào cache HTML chung mới. Các hành vi cá nhân vẫn qua server như trước.
- POST/login/logout làm mất hiệu lực snapshot browser; beacon thống kê xem sản phẩm là ngoại lệ để giữ cache điều hướng. Việc ghi lượt xem khi mở thật vẫn hoạt động; không giả định toàn bộ click không có DB I/O.
- Sản phẩm ẩn/xóa trả 404, lỗi DB trả 503. Bản stale có thể hiện trước khi biết sản phẩm vừa bị ẩn, sau đó nút mua bị vô hiệu hóa khi revalidate trả về. Checkout vẫn kiểm tra giá/kho theo nguồn thật; cache không phải quyền mua hàng.
- Chụp generation trước controller đọc dữ liệu, tránh gán revision mới cho HTML cũ khi admin cập nhật giữa lúc render. Thông báo 404/503 được giữ để phát lại nếu response đến trước listener của document mới. Lỗi nền giữ nội dung cuối và có nút thử lại; không bật global loader cho refresh nền.

## Sáu frame SYNA

Giữ đúng thứ tự sáu PNG trong ZIP. Script `scripts/optimize-syna-frames.py` tạo sáu WebP RGBA 256×256, cùng canvas/tỷ lệ, không crop hoặc morph nhân vật. Tổng **72.008 byte**, so với **5.388.764 byte** PNG gốc. File gốc vẫn là asset nguồn.

Chỉ bắt đầu tải frame khi loader xuất hiện sau 250 ms. Bình thường 110 ms/frame (~9 FPS); khi phần lớn tác vụ global đã xong là 70 ms/frame. Số tác vụ lấy từ handles request thật, không tạo phần trăm. Vòng xoay CSS độc lập. Khi hoàn thành, loader ẩn và bỏ trạng thái busy ngay; một bước cuối/fade 150 ms không chặn chuột hoặc giữ nội dung phải chờ. Reduced motion dùng ảnh tĩnh. Cả request lẫn nội dung không đợi animation/decode.

## Kiểm thử browser

Các test chạy trên PHP thật ở `127.0.0.1:18195`, Mongo local và Redis hiện có. Proxy `18197` chỉ giả lập response/version/lỗi, không sửa sản phẩm/giá/kho hoặc Redis generation thật.

- `node e2e/product-cache-restoration.playwright.cjs`: **33 PASS**, 390/820/1440px; hover ngắn hủy, hover đủ gọi một lần, click cache, focus/Enter giữa flight không gọi trùng, stale → giá/kho mới, Redis revision 503, API 503, hidden product, TTL thật, home → PDP → home, touch, sáu frame và tăng tốc, reduced motion. TTL được kiểm tra bằng đồng hồ worker và có snapshot hợp lệ trước khi hết hạn.
- `node e2e/product-cache-slow4g.playwright.cjs`: **3 PASS**, ba viewport với CDP 150 ms/1,6 Mbps. Không speculative prefetch; không tải animation trước loader; mở PDP vẫn hoàn thành.
- `node e2e/live-cache-restoration.playwright.cjs`: **4 PASS**, hover/modal dùng một API ở ba viewport và payload stale hiện trước rồi được thay bằng refresh nền. Dùng room và sản phẩm local hiện có; trạng thái phát được mô phỏng trong response trình duyệt, chặn cloud và POST, không phát livestream thật.
- `node e2e/cache-scope.playwright.cjs`: **4 PASS**: không tái sử dụng HTML giữa tab; POST xóa snapshot; cart và `/goiy` không dùng cache HTML này.
- `PERF_BASE=http://127.0.0.1:18195 node e2e/performance-loading.playwright.cjs`: **24 ca API + 6 lượt loader PASS**, fast/Slow 4G, thành công, 503, timeout, retry, sáu WebP và reduced motion. Các request bắt đầu trước timer UI (0–1,1 ms trong mẫu). Không có delay giữ loader tối thiểu.
- Cùng PERF_BASE, `node e2e/performance-navigation.playwright.cjs`: **3 viewport PASS**, một document cho cold navigation, HTTP 503, retry, timeout điều hướng thật 20s và phục hồi. [Kết quả](../../output/playwright/performance/navigation-results.json).

[Kết quả chính](../../output/playwright/cache-restoration/results.json) · [Slow 4G](../../output/playwright/cache-restoration/slow4g.json) · [Modal](../../output/playwright/cache-restoration/live-modal.json) · [Phạm vi cache](../../output/playwright/cache-restoration/scope.json) · [Loading API](../../output/playwright/performance/loading-results.json).

Các lần FAIL trong quá trình sửa đã được ghi nhận và xử lý: khai báo helper trùng, kỳ vọng test cũ một ảnh, test chạy trước defer script, route polling bị đóng khi teardown và thông báo revalidate đến trước listener. SimilarProductsTest chạy trong container mount backend riêng có lỗi đường dẫn fixture; chạy lại từ root repository bằng PHP host đạt 43/43. Không dùng những lượt FAIL đó làm bằng chứng PASS.

## Số đo trước/sau và Redis/Mongo

Mẫu trước của bản dev liền trước nằm ở `output/playwright/redis-performance/prefetch-results.json`: document TTFB cache click **18,4–32,7 ms**, mở PDP **330–674 ms**, nhưng còn bước kiểm tra revision chặn trước khi dùng cache. Mẫu sau hiện tại: document TTFB **11,5–19,6 ms**, mở PDP **515–670 ms**, transferSize 0. Home có cache mở lại **316–555 ms**. Đây là mẫu đơn lẻ dưới tải dev khác nhau, **không đủ kết luận tốc độ render tổng thể tăng theo tỷ lệ ổn định**.

Hover mới: dưới dwell **0** request detail; đủ dwell **1**; click sau đó **0** request HTML detail bổ sung khi revision giữ nguyên (có kiểm tra Redis nền). Hover đang chạy + click/Enter: **1** request detail tổng cộng. Modal hover + open: **1** API tổng cộng. Generation thay đổi cần một request refresh để lấy dữ liệu mới.

PHP CLI profiler local mới (cùng dataset, không phải Atlas):

| Trang | Lượt đầu → warm, ms | Mongo find warm | Cache HIT/MISS warm |
|---|---:|---:|---:|
| Home | 2.185,75 → 1.876,74 | 5 + 1 aggregate | 8 / 3 (72,73%) |
| PDP 6376 | 1.122,99 → 1.591,43 | 5 | 6 / 1 (85,71%) |

Đây không phải cold namespace hoàn toàn; public keys có thể đã warm từ test khác. CLI gồm bootstrap/source loading và có biến động. Phần Redis server giữ nguyên hiệu quả của đợt trước: warm Home/PDP vẫn 5/5 find, không tuyên bố lần khôi phục browser này tự giảm thêm truy vấn server trong một HTML render. So với trước đợt Redis trước đó, các mẫu Home/PDP từng là 13/6 find. HIT/MISS trên đây là **CacheService L1 + Redis của request**, không phải tỷ lệ Redis toàn production.

[Home đầu](../../output/playwright/cache-restoration/php-home-first.txt) · [Home warm](../../output/playwright/cache-restoration/php-home-warm.txt) · [PDP đầu](../../output/playwright/cache-restoration/php-detail-first.txt) · [PDP warm](../../output/playwright/cache-restoration/php-detail-warm.txt).

## Kiểm tra backend / Redis

- `redis_public_cache_test.php`: **17 PASS**, Redis thật, HIT không gọi producer/DB, SWR, năm request cold chỉ build một lần, invalidation cập nhật giá/kho/ẩn và không phục hồi dữ liệu đã bị xóa.
- `catalog_revision_test.php`: **5 PASS**, gồm admin mutation giữa lúc render. `redis_read_outage_test.php`: **PASS**, socket Redis bị từ chối và producer fallback trong deadline, không dừng Redis chung.
- Flask `test_public_recommendation_cache.py --redis`: **8 kiểm tra + round-trip Redis + năm cache instance build một lần PASS**. Không gọi model AI mất phí.
- Hồi quy: CheckoutCore 6, AuthThrottle 24, SimilarProducts 43, ProductReviewReadModel 24, HomeCacheRefresh 8, LiveAudience: **PASS**. Chỉ fixture/unit, không phải thanh toán/OAuth/stream thật.
- PHP lint, JavaScript syntax và `git diff --check` với CRLF hợp lệ: **PASS**.

## File thay đổi

- `frontend/public/assets/js/`: `product-prefetch.js`, `product-prefetch-worker.js`, `home-preview.js`, `home-preview-worker.js`, `live-commerce.js`, `loading-ui.js`, `loading-shell-worker.js`.
- `frontend/public/assets/css/loading-ui.css`, `frontend/public/assets/loading/shell.html`, sáu `frontend/public/assets/images/syna-running/run-0[1-6]-v2.webp`.
- `frontend/views/layouts/header.php`, `frontend/views/layouts/footer.php`, `frontend/views/chitiet.php`.
- `backend/app/services/StorefrontLoadingShell.php`, `backend/app/controllers/SanPhamController.php`; `index.php`, `backend/public/index.php`, `frontend/public/index.php`.
- `sw.js`, `backend/sw.js`, `frontend/public/sw.js` (namespace v10 và version asset mới).
- `scripts/optimize-syna-frames.py`, `backend/tests/catalog_revision_test.php`, `backend/tests/redis_read_outage_test.php`.
- E2E: `product-cache-restoration.playwright.cjs`, `product-cache-slow4g.playwright.cjs`, `live-cache-restoration.playwright.cjs`, `cache-scope.playwright.cjs`; cập nhật `performance-loading.playwright.cjs` cho sáu frame.
- Báo cáo này. Không sửa thuật toán checkout, Redis deployment hoặc Flask trong lượt khôi phục này.

## Phần chưa xác minh

Không deploy nên chưa có số liệu production sau sửa. Không kiểm tra lại kết nối Atlas/SSH production trong lượt này; chưa đo nội bộ Atlas, image đang chạy hoặc tỷ lệ HIT/MISS production. Ảnh CDN ngoài, HTML/font lớn và các truy vấn động vẫn có thể làm tải lần đầu chậm. Browser worker cache có thể bị thu hồi. Không thử OAuth, thanh toán thật, gửi mail, phát livestream hoặc model trả phí. Các giới hạn này không được ghi là PASS.
