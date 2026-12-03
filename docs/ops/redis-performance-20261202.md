# Redis và hiệu năng SkinSyntaxVN — 02/12/2026

Thực hiện trên nhánh `dev`, HEAD gốc `f81acd7718f44b235f3784fd75afe89b4a544294`. Giữ các thay đổi có sẵn trong working tree. Không sửa main, commit, push, deploy, ghi dữ liệu Atlas hoặc tăng tài nguyên AWS.

## Audit production

HTTP guest từ máy phát triển; mỗi dòng là một mẫu, không phải percentile. Đơn vị giây. TTFB gồm mạng và thời gian server, không đồng nghĩa với thời gian PHP thuần.

| Trang | TTFB | Tải xong phản hồi HTML |
|---|---:|---:|
| Trang chủ | 6,897 | 8,434 |
| Danh mục | 1,809 | 2,117 |
| Danh sách | 3,063 | 4,286 |
| Tìm kiếm serum | 3,643 | 4,768 |
| Chi tiết 6376 | 3,240 | 4,471 |
| Giỏ hàng guest | 0,830 | 1,100 |
| `/goiy` | 11,031 | 12,263 |

Tất cả mẫu trả HTTP 200. Trang chủ trả khoảng 458 KB HTML trong phép đo này. Chrome trước đó ghi nhận CSS khoảng 103–111 KB, JS 57–67 KB và font icon riêng lẻ tới 118–157 KB. Xem [HTTP production/dev](../../output/playwright/redis-performance/http-audit.json), [waterfall Chrome production](../../output/playwright/performance/production-baseline.json), [API/fragment](../../output/playwright/performance/api-latency.json).

SSH production bị từ chối hoặc timeout: **BLOCKED** việc xác minh commit/image đang chạy, FPM logs, Redis HIT/MISS toàn production và index/latency nội bộ Atlas. Không kết luận image cũ hoặc thiếu index production. Atlas SRV DNS hiện không resolve trong container dev; không sửa cấu hình hay dữ liệu Atlas để vượt lỗi này.

## Bottleneck có bằng chứng và thay đổi

- PHP có cache ngoài nhưng nhiều truy vấn catalog bên trong vẫn dùng file cục bộ; chi tiết sản phẩm đọc database ở mỗi request. Đã đưa query cache sang Redis hiện có, thêm cache riêng cho dữ liệu hiển thị PDP và batch hydration. Các hàm `find`/`findById` dùng cho giỏ hàng/checkout vẫn đọc nguồn dữ liệu thật.
- Kết quả search đã cache vẫn phải gọi intent API. Một mẫu sau sửa ghi nhận timeout intent khoảng 302 ms; chưa loại bỏ hay đổi nghiệp vụ suy luận intent. Đây là phần chậm còn tồn tại.
- Trang chủ vẫn đọc dữ liệu phiên live, chiến dịch và một số tập sản phẩm động. Không cache HTML cá nhân hay thay đổi cách xếp hạng để làm đẹp số đo.
- Google Fonts preload và stylesheet có CORS khác nhau. Đã đồng bộ thuộc tính, Chrome xác nhận URL font kết hợp giảm **2 request xuống 1** trên cả home/detail/list. Còn một stylesheet Quicksand được import từ CSS dùng chung. [Trước](../../output/playwright/performance/redis-before-fonts.json), [sau](../../output/playwright/performance/redis-after-fonts.json).
- Prefetch mới dùng bộ nhớ Service Worker theo tab: sau load/idle tải hai PDP, hover/focus có thể thêm một, tối đa ba. TTL 15 giây, một lần dùng, có hạn mức toàn worker và kiểm tra revision catalog bằng Redis trước khi dùng. Nếu revision đổi, hết TTL hoặc Redis lỗi/timeout thì lấy trang từ server. Không lưu HTML này vào disk CacheStorage. Mạng yếu, save-data và thiết bị ít tài nguyên không prefetch. Request quan trọng không đợi prefetch.
- Prefetch guest đóng session lock sau account guard và không thay captcha/tiêu thụ flash. Sau login/logout hoặc POST, worker xóa bản tải trước. Backend chỉ đánh dấu cho phép tái sử dụng với guest đủ điều kiện; không dùng chung bản này giữa tài khoản/tab.
- Tắt nhánh cache HTML cũ của worker trên các route ngoài danh sách preview, gồm `/goiy` và yêu thích. Worker v9 xóa `skinsyntax-pages-v1` khi kích hoạt; các route này tiếp tục lấy HTML từ server. Giữ cache tài nguyên tĩnh.
- Giữ tối ưu loading của đợt trước: 250 ms, không delay API hay giữ loader tối thiểu; một WebP SYNA trong suốt 256px, 14.674 byte, tải khi cần; CSS motion/reduced-motion. Ảnh sản phẩm ngoài màn hình đã lazy-load; ảnh chính PDP có fetchpriority high. Nginx hỗ trợ WebP/AVIF, gzip và cache static 30 ngày. Không tải/conversion toàn catalog từ CDN bên ngoài.

## Cache đã nối vào luồng thật

Redis đang kiểm thử là `skinsyntax-redis`, phiên bản **7.4.10**, không tạo Redis mới. PHP dùng CacheService/Redis; Flask dùng Redis hiện có.

| Dữ liệu | Key / phạm vi | Fresh / stale |
|---|---|---|
| Homepage công khai, menu, chiến dịch | `home:composite_public:v5`, `menu:*` | Composite refresh 120s, tối đa 300s; kiểm tra mốc chiến dịch trước khi dùng |
| Query catalog, card danh mục/hãng, ứng viên | `catalog:query:v2:<hash>`; hash gồm tham số query, đã bổ sung limit vào key card | Fresh tối đa 300s + stale 120s |
| Listing/search/filter | `catalog:tatca:<hash>` gồm từ khóa, category, filter, sort, page, limit | 120s + 180s |
| Chi tiết hiển thị | `catalog:detail:v1:<hash SKU>` | 30s + 60s |
| Batch sản phẩm / hierarchy công khai | Key riêng theo tập SKU / `catalog:hierarchy:v1` | 60s + 120s / 120s + 120s |
| Recommendation Flask công khai | `recommendation:v3:g<generation>:<hash payload>` | Mặc định 120s + 120s; fresh bị chặn tối đa 300s |
| Ứng viên graph homepage | Key nguồn có hậu tố generation | TTL hiện có 600s; đổi generation khi catalog đổi |

PHP SWR trả stale rồi refresh qua AfterResponse; trên FPM response được kết thúc trước tác vụ nền. Lease/CAS bảo vệ cold miss và refresh, không ghi đè cache đã bị admin xóa. Bình thường năm request đồng thời chỉ build một lần; khi producer treo quá giới hạn chờ, request được phép fallback DB, không khóa vô hạn. Homepage composite giữ cơ chế SWR FPM hiện có; các query catalog bên dưới dùng lease mới.

Flask public recommendation dùng lease Redis, giới hạn hai tác vụ refresh nền và chờ cold tối đa ba giây trước fallback. Không cache response lỗi hoặc hồ sơ/email/user/history cá nhân. Cache ứng viên graph lưu dữ liệu sản phẩm nguồn, scoring vẫn theo request. Key generation được chụp trước build để invalidation trong lúc build không ghi lại dữ liệu vào generation mới.

Admin thêm/sửa/xóa/ẩn/đổi giá/kho và danh mục đi qua invalidation model hiện có, nay xóa cả Redis query/display cache và tăng generation cho Flask/prefetch. Sự kiện đơn hàng chuyển còn/hết hàng cũng xóa cache công khai tại điểm phát sự kiện hiện có; không sửa logic trừ/hoàn kho hoặc transaction. Tồn kho thay đổi trong cùng trạng thái còn hàng được làm mới theo TTL; checkout luôn đọc lại nguồn thật. Các ghi trực tiếp ngoài luồng ứng dụng cần invalidation tương ứng hoặc chờ TTL.

Không đưa giỏ hàng, đơn hàng, thanh toán, OTP hoặc thông tin xác thực vào cache công khai mới. TTL 7 ngày ở biến `REDIS_CACHE_TTL` trong Compose được hạ xuống 900s; cache sản phẩm/recommendation có TTL riêng như bảng trên.

## Đo trước/sau trên cùng môi trường local

Do Atlas DNS lỗi, dùng dataset Mongo local hiện có (6.377 sản phẩm), source giống nhau, prefix cache tách biệt. Không coi số local là số Atlas. “Cold” là lượt đầu mỗi route trong một namespace, có chia sẻ key từ route trước; “warm” là lượt lặp ngay route đó. Thời gian dưới đây là PHP CLI gồm bootstrap/source loading, không phải TTFB HTTP.

| Route | Warm trước → sau, ms | Mongo `find` trước → sau |
|---|---:|---:|
| Home | 1.017 → 1.047 | 13 → 5 |
| Danh mục | 602 → 557 | 1 → 0 |
| Danh sách | 583 → 591 | 0 → 0 |
| Search | 783 → 969 | 0 → 0 |
| Chi tiết | 829 → 711 | 6 → 5 |
| Giỏ hàng guest | 598 → 644 | 0 → 0 |
| `/goiy` | 632 → 723 | 0 → 0 |

Tổng warm `find` **20 → 10**, tổng `find+aggregate+getMore` **22 → 11**. CacheService ghi nhận HIT/MISS **13/6 → 40/6**, tỷ lệ **68,42% → 86,96%**. Đây là metric **L1 + Redis của mẫu request**, không phải tỷ lệ Redis toàn production. Các test Redis độc lập xóa L1 và cấm producer/DB xác nhận HIT thật không truy vấn nguồn. Chưa đo được mức giảm traffic Atlas production. [Trước](../../output/playwright/redis-performance/before.json), [sau](../../output/playwright/redis-performance/after-verified.json).

Cold home CLI 1.367 → 1.260 ms, có biến động. **Chưa chứng minh thời gian server tổng thể cải thiện ổn định**; không dùng các mẫu này để tuyên bố toàn site nhanh hơn một tỷ lệ cố định.

Chrome bản dev ở lượt cuối worker v9: click PDP được tải trước mất **330–674 ms** để nội dung sẵn sàng; document TTFB **18,4–32,7 ms**, transferSize 0, header `X-SS-From-Prefetch: 1`. Slow 4G không prefetch, home load vẫn khoảng **13,9–15,2s** trong lượt đo, còn nhiều ảnh/font/HTML cần giảm. Home mạng nhanh biến động **1,16–7,49s** khi có cache hết hạn và tải font/ảnh, chưa chứng minh cải thiện ổn định lượt đầu. [Số đo và ảnh ba viewport](../../output/playwright/redis-performance/prefetch-results.json).

## Kiểm tra Redis / invalidation — PASS

- `docker exec skinsyntax-php php /var/www/html/tests/redis_public_cache_test.php`: **17 PASS**; Redis thật, HIT không gọi producer, stale trả trước refresh, năm cold client build một lần, invalidation không hồi sinh cache, model invalidation cập nhật giá/kho/ẩn sản phẩm và xóa home/menu. Chỉ dùng bản ghi tổng hợp và prefix test, không ghi Mongo.
- `docker exec skinsyntax-php php /var/www/html/tests/catalog_revision_test.php`: **4 PASS**; Redis mới chưa có key là generation 0, Redis không khả dụng phải bỏ reuse.
- `docker exec skinsyntax-ai python /app/tests/test_public_recommendation_cache.py --redis`: **8 kiểm tra + Redis round-trip + năm cache instance độc lập build một lần PASS**. Không gọi model AI mất phí.
- Python host: `python -m pytest ai-service-flask/tests/test_recommendation_service.py ai-service-flask/tests/test_public_recommendation_cache.py -q`: **11 passed**; HTTP contract dùng pipeline fixture, HIT không khởi tạo AI pipeline, không phải benchmark model production.

## Kiểm tra trình duyệt — PASS

- `node e2e/redis-prefetch.playwright.cjs`: 390/820/1440px, fast + Slow 4G; **6/6 PASS**, hai prefetch trên mạng nhanh, không prefetch Slow 4G, click dùng worker, back về home, loader đã ẩn.
- `node e2e/redis-prefetch-invalidation.playwright.cjs`: **8/8 PASS**: revision giữ nguyên/đổi, Redis HTTP 503/timeout, TTL hết hạn, worker mất ticket, backend 503 và timeout 20s sau khi bỏ prefetch. Nhánh fallback dùng chung xử lý lỗi/retry với navigation thường. Captcha không đổi; chỉ revision giữ nguyên mới dùng bản cũ. Fault injection ở proxy dev, không sửa catalog thật. [Kết quả](../../output/playwright/redis-performance/prefetch-invalidation.json).
- `node e2e/redis-private-cache.playwright.cjs`: **4 PASS**, worker kích hoạt xóa HTML cache cũ; hai lần mở `/goiy` và một lần mở giỏ hàng đều không dùng bản HTML cũ được chèn làm fixture. [Kết quả](../../output/playwright/redis-performance/private-cache.json).
- Với `PERF_BASE=http://127.0.0.1:18195`, `node e2e/performance-loading.playwright.cjs`: **24 ca API + 6 ca mascot/reduced-motion PASS**, mạng nhanh/Slow 4G, request bắt đầu 0–0,5 ms trước timer loader; thành công, lỗi 503, timeout đều kết thúc busy. Timeout API fixture rút còn 400ms, mặc định ứng dụng giữ 20s.
- Cùng PERF_BASE, `node e2e/performance-navigation.playwright.cjs`: **3 viewport PASS**, một document navigation, HTTP 503, retry, timeout 20s, recovery. Đã cập nhật test phân biệt hai request prefetch với document chính. [Loading](../../output/playwright/performance/loading-results.json), [navigation](../../output/playwright/performance/navigation-results.json).

## Kiểm tra nghiệp vụ và cấu hình — PASS / giới hạn

HomeCacheRefresh 8, CheckoutCore 6, CatalogFilter 35, AuthThrottle 24, ChatCartEffect 11, ChatAgentInternalAuth 19, CatalogEvents 19, HoaDonStockEvent 26, stock-cache hook 3: **PASS**. Test internal auth dùng `php -d output_buffering=4096`. Checkout/stock/auth ở đây là fixture/unit, chưa phải mua hàng hoặc đăng nhập OAuth thật.

PHP lint các file liên quan, JS syntax, diff whitespace với CRLF hợp lệ, Compose local/prod/cache `config --quiet`, `docker exec skinsyntax-nginx nginx -t`: **PASS**. Kiểm tra Compose prod dùng `DOMAIN=skinsyntaxvn.app` chỉ trong tiến trình kiểm tra local, không triển khai.

Hai lượt đầu của test navigation cũ FAIL do bộ đếm coi prefetch là document rồi bộ lọc Sec-Fetch-Dest không nhận request do worker gửi; đã sửa bộ đếm theo route và Purpose, chạy lại đạt cả ba viewport. Lệnh diff thử tắt autocrlf báo CRLF là trailing whitespace; kiểm tra lại với `cr-at-eol` đạt, không đổi line ending toàn repo.

**BLOCKED/NOT RUN:** xác minh runtime/image production, profiler/index Atlas, Redis HIT/MISS production, thanh toán thật, OAuth thật, livestream thật và API AI trả phí. Không có số liệu production sau deploy vì chưa deploy. HTML/font/icon lớn, ảnh CDN ngoài và intent API timeout vẫn là phần cần theo dõi; Redis không xử lý được toàn bộ thời gian tải ảnh hay độ trễ upstream.

## File thay đổi trong đợt Redis này

- Backend: `backend/app/services/{CacheService,ProductQueryCache,CatalogEvents,StorefrontLoadingShell}.php`; `backend/app/models/SanPham.php`; `backend/app/controllers/{HomeController,SanPhamController}.php`.
- Entry/views: `index.php`, `backend/public/index.php`, `frontend/public/index.php`; `frontend/views/layouts/{header,footer}.php`, `frontend/views/chitiet.php`.
- Worker/frontend: `frontend/public/assets/js/{product-prefetch,product-prefetch-worker,home-preview-worker,loading-ui}.js`; `sw.js`, `backend/sw.js`, `frontend/public/sw.js`.
- Flask: `ai-service-flask/recommendation_service/{response_cache,rcm_flask}.py`; `ai-service-flask/home_service/service.py`.
- Compose: `docker-compose.yml`, `docker-compose.local.yml`.
- Test: `backend/tests/{cache_performance,cache_perf_router,redis_public_cache_test,catalog_revision_test,stock_cache_invalidation_test}.php`; `ai-service-flask/tests/test_public_recommendation_cache.py`; `e2e/{redis-prefetch,redis-prefetch-invalidation,redis-private-cache,performance-loading,performance-navigation}.playwright.cjs`.
- Báo cáo này. Các tối ưu SYNA/loading/ảnh/review từ lượt trước được liệt kê riêng trong [báo cáo hiệu năng trước](performance-20261202.md).
