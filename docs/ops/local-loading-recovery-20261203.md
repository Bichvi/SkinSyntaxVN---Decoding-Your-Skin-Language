# Localhost: tốc độ, SYNA, 404 và mất mạng — 03/12/2026

Phạm vi: nhánh `dev`, HEAD `f81acd7`, giữ nguyên working tree đang có nhiều thay đổi. Không commit, merge main, push hoặc deploy production. Target thật là Nginx/PHP-FPM `127.0.0.1:8080`; bản dev này đang đọc MongoDB Atlas. Các test thay đổi giá, tồn kho, revision, lỗi API dùng proxy/fixture và MongoDB local ở `18195`, không sửa catalog Atlas. Không chạy migration, thao tác admin hoặc giao dịch thanh toán. Dùng Redis hiện có; không thêm dịch vụ hay tài nguyên AWS.

## Bằng chứng nguyên nhân và thay đổi

- Trang chủ còn gọi `buildHomeConcernFallback → publicRecommendationDiscovery → searchProducts` trên cache ấm, gồm search và count Atlas. Thêm cache cho **candidate pool công khai**, key theo query/filter/limit; cá nhân hóa và loại sản phẩm đã chọn vẫn ở caller. Dùng `ProductQueryCache → CacheService → Redis`, SWR và invalidation `catalog:*` hiện có. TTL fresh 120 giây, stale 120 giây; không cache thông tin cá nhân.
- Dựng card danh mục có N+1 theo từng nhóm. Gom thành aggregate với `$match`, một `$sort` chung, projection bỏ nội dung dài trước `$facet`, tối đa 24 nhóm/batch. Giữ chính xác thứ tự nhóm, count, top 12 và điều kiện chọn sản phẩm đại diện cũ. So sánh **toàn bộ payload** trên dữ liệu local và cấu hình dev Atlas đều khớp.
- SYNA không phải thời gian chờ API nhân tạo: test đo request bắt đầu ngay và không có tải mascot trên đường render nhanh. Loader chuyển trang trước đây che màn hình khiến người dùng mất nội dung đang xem. Chuyển thành thông báo góc cao khoảng 102px, vẫn chờ 250ms mới hiện; không chặn click/navigation hay giữ màn hình để animation chạy hết. Loader cho tác vụ quan trọng và skeleton từng vùng vẫn dùng component chung.
- Giữ hover 2,2 giây, giới hạn prefetch, bộ nhớ HTML công khai theo tab, TTL và background revalidation. Sửa race: flight hover chưa biết revision chỉ được dùng lại sau khi đối chiếu revision **trong response**; nếu catalog đã đổi thì nối tiếp một refresh mới. Cùng revision vẫn dùng chung một request. Unit test với guard cũ FAIL, guard mới PASS.
- Sửa fixture Playwright để chụp revision/version **trước** khi upstream đọc/render. Fixture cũ có thể gắn revision mới lên body cũ khi catalog đổi giữa chừng, trái với `StorefrontLoadingShell::preparePublicCache()` thật. Giữ trace lỗi để phát hiện race về sau.
- 404 dùng HTML/CSS riêng, SYNA WebP tĩnh 14.674 byte, không bootstrap menu/chatbot/database. `/index.php?r=404` và đường dẫn không tồn tại trả HTTP 404 thật. PDP không tồn tại cũng dùng cùng trang lỗi, không lồng full HTML trong layout.
- Service worker trả trang SYNA cho mất mạng, timeout, 5xx và nội dung không hợp lệ; không cache HTML riêng tư. Retry mất mạng kiểm tra endpoint manifest không cần DB, tối đa 3 giây; không chỉ tin `navigator.onLine` vì VPN/adapter ảo/CDP có thể vẫn báo online. Kết nối lại không tự reload làm mất thao tác.
- Offline precache chỉ thêm template, CSS/JS nhỏ và một WebP tĩnh. Sáu frame WebP chạy chỉ tải khi loader thực sự xuất hiện. Giữ animation theo số tác vụ còn lại, spinner riêng và reduced motion. Worker static namespace `v11`, module prefetch `v4`.

## Số đo

Tất cả dưới đây là localhost, **không phải production**. Không có baseline đủ mẫu để kết luận percentile hay mức tăng tốc toàn website. Atlas, cache và tải máy thay đổi giữa các lần đo.

| Phép đo | Trước | Sau | Đánh giá |
|---|---:|---:|---|
| Card danh mục, cùng dữ liệu Atlas/cùng process, cache riêng | 8 find; 6.692ms | 1 aggregate; 4.907ms | PASS, giảm khoảng 27%; payload giống nhau |
| Card danh mục, MongoDB local | 12 find; 148ms | 1 aggregate; 233ms | Query giảm nhưng CPU aggregate **chậm hơn** khi RTT thấp |
| Profiler CLI trang chủ cache ấm | 4.507ms; 5 Mongo commands | 3.009ms; 2 commands | Search/count lặp được loại khỏi đường warm |
| Browser trang chủ: TTFB / nội dung sẵn sàng | 3.822 / 5.295ms | 2.575 / 3.752ms | Một mẫu trước/sau; chưa phải benchmark ổn định |
| Browser PDP: TTFB / sẵn sàng | 981 / 1.973ms | 1.812 / 2.708ms | **Chưa chứng minh cải thiện** khi mở trực tiếp |
| Browser danh sách: TTFB / sẵn sàng | 429 / 1.585ms | 653 / 1.640ms | **Chưa chứng minh cải thiện** |
| Click PDP đã prefetch, 390/820/1440px | — | 417 / 401 / 988ms; TTFB 9–13ms | PASS, một request chi tiết, response từ bộ nhớ worker |
| Quay lại home đã cache, 390/820/1440px | — | 238 / 227 / 243ms | PASS |
| HTTP 404 không cần DB | — | TTFB khoảng 15–38ms | PASS, HTML 2.320 byte |

HTTP thật sau sửa, ba lượt liên tiếp: home TTFB 5,335 / 2,369 / 2,519 giây; PDP 3,032 / 1,795 / 1,969 giây; danh sách 2,746 / 0,860 / 0,723 giây. Lượt đầu không được coi là cold cache toàn hệ thống vì có cache từ các phép đo khác.

Cache lạnh vẫn là vấn đề chưa giải quyết hết: profiler bắt được home **20,998 giây / 31 commands**, một lần khác **22,314 giây / 25 commands**. Hai lượt có trạng thái cache khác nhau; không dùng chúng để tuyên bố tăng tốc. Cần tiếp tục giảm công việc cold build và các truy vấn hydrate/live trước khi có thể gọi lần mở đầu là nhanh. Các truy vấn hydrate sản phẩm/live trên warm path vẫn mất khoảng 0,6 giây mỗi lượt. HTML chưa nén home khoảng 709–714KB, PDP 479KB; ảnh ngoài domain và font cũng còn thời gian tải. Đây là phần còn lại, không được che bằng loader.

CacheService profiler trước: 9 HIT / 4 MISS (69,23%); sau warm: 10 HIT / 4 MISS (71,43%). Đây là bộ đếm **L1 + Redis của từng request**, không phải hit rate Redis/toàn site. Test Redis thật dùng namespace riêng, cấm producer chạy trên HIT: PASS; key khác query/limit tách biệt và invalidation buộc rebuild: PASS. Không dùng `FLUSHALL`, không tạo Redis mới.

## Kiểm thử thực chạy

| Kiểm tra | Kết quả |
|---|---|
| `e2e/loading-recovery.playwright.cjs`, 390/820/1440px: 404, chuyển trang chậm, offline asset, retry, offline cart | **15 PASS** |
| `e2e/product-cache-restoration.playwright.cjs`: hover ngắn/đủ, click dùng cache/chung flight, SWR giá/kho, API 503, Redis unavailable, hidden product, TTL, home cache, touch, 6 frame, reduced motion | **33 PASS** sau sửa; các lần FAIL trước được dùng điều tra race/fixture |
| `e2e/performance-loading.playwright.cjs`: mạng nhanh/Slow 4G, API nhanh/chậm/503/timeout | **24 PASS** và 6 cấu hình animation PASS |
| `e2e/performance-navigation.playwright.cjs`: 503, timeout 20 giây, retry | **3 PASS** |
| `e2e/product-cache-slow4g.playwright.cjs`: không speculative prefetch/animation trước loader | **3 PASS**, full load 11,6–13,4 giây trên mạng giả lập, chưa phải trải nghiệm nhanh |
| `e2e/cache-scope.playwright.cjs`: tách tab, POST xóa snapshot cũ, giỏ hàng và goiy không dùng shared HTML cache | **4 PASS** |
| Smoke GET đăng nhập/giỏ hàng/thanh toán/goiy qua worker đang active | **4 PASS** về HTTP/navigation/cache; không thay cho test đăng nhập và thanh toán thật |
| `product-prefetch-race.test.cjs` | **2 PASS**; chạy guard cũ trong bộ nhớ cho FAIL mong đợi |
| `public_discovery_cache_test.php`, Redis thật namespace riêng | **3 PASS** |
| `redis_public_cache_test.php`: SWR, 5 client cold build một lần, invalidation, giá/kho, checkout đọc nguồn chính | **17 PASS** |
| `redis_read_outage_test.php`, `stock_cache_invalidation_test.php` | **1 + 3 PASS**, socket refusal có fallback; không dừng Redis dùng chung |
| `category_card_batch_test.php`, local và `--configured-read-only` | **2 PASS mỗi môi trường** |
| HomeCacheRefreshTest, ProductReviewReadModelTest, CheckoutCoreTest, LiveAudienceTest | **PASS**, review 24/0, checkout 6/0 |
| PHP lint 9 file; Node syntax 7 module/worker và module prefetch | **PASS** |
| Render/đọc screenshot 404, offline, navigation ở ba kích thước | **PASS**, không tràn ngang; không có spinner vô hạn |
| Impeccable detector | Có warning low-contrast cho chữ 404 trang trí `aria-hidden`; nội dung/chức năng có tương phản riêng. Scan template chưa resolve asset không đủ dữ liệu; đã scan bản HTML resolve CSS và kiểm tra ảnh thực |

Chưa chạy giao dịch thật, đăng nhập bằng tài khoản thật, thay đổi admin trên Atlas, đo production hoặc benchmark tải đồng thời. Offline page cần service worker đã được cài trong một lần truy cập online; browser không thể tải trang offline riêng của site trong lần truy cập đầu tiên hoàn toàn không có mạng.

## File liên quan lần này

- Backend: `backend/app/models/SanPham.php`, `backend/app/controllers/{HomeController,SanPhamController}.php`, `backend/app/services/{StorefrontLoadingShell,StorefrontErrorPage}.php`, `frontend/views/404.php`.
- UI: `frontend/public/assets/loading/{error,shell}.html`, `frontend/public/assets/css/{error-page,loading-ui}.css`, `frontend/public/assets/js/{error-page,loading-ui,loading-shell-worker,home-preview-worker,product-prefetch-worker}.js`, `frontend/views/layouts/header.php`.
- Worker entry: `sw.js`, `backend/sw.js`, `frontend/public/sw.js`.
- Kiểm chứng mới/sửa: `backend/tests/{profile_loading_audit,category_card_batch_test,public_discovery_cache_test}.php`, `backend/tests/unit/product-prefetch-race.test.cjs`, `e2e/{loading-recovery,product-cache-restoration}.playwright.cjs`.

Artifact: `output/playwright/loading-recovery/`, `output/playwright/cache-restoration/`, `output/playwright/performance/loading-recovery-{before,after}.json`. Các thay đổi không liên quan đã có trong working tree được giữ nguyên.
