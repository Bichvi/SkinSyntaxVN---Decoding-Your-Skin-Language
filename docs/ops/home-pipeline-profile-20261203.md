# Profiling toàn luồng trang chủ — 03/12/2026

Đã sửa trực tiếp trên dev, gốc 5b57b4e, giữ các thay đổi có sẵn. Không commit/merge main, không deploy, không sửa bản ghi/index Atlas, không thêm Redis hoặc dịch vụ trả phí.

## Kết luận có bằng chứng

Nút thắt chính của mẫu guest cache nguội là PHP chờ tuần tự toàn bộ public snapshot, RCM và routine rồi mới render header/body. Redis đã hoạt động trước đợt sửa này; hover prefetch không giải quyết việc tạo HTML lần đầu. Với protocol lạnh cả Redis và file SimpleRCM, RCM cũng tốn khoảng 3 giây; số 33 ms ở phép đo đầu chỉ đúng khi file RCM còn nóng.

Cấu hình dev trong container PHP hiện có `HOME_GRAPH_ENABLED=0`. Trace FPM không có `flask.http`; không thể quy thời gian chờ của mẫu này cho Flask graph hoặc LLM. Chatbot vẫn được giữ: template/widget có chi phí riêng, không có request sinh câu trả lời LLM khi chỉ mở trang chủ.

## Phương pháp trước/sau

- Chrome thật qua Playwright, desktop 1440×950, cùng máy và cùng catalog cho mỗi cặp. Mỗi nhóm có 3 lượt, đổi thứ tự legacy/progressive giữa các lượt; báo trung vị, đơn vị ms.
- Legacy dùng `?home_sections_eager=1`: cùng producer, thuật toán, view và dữ liệu; giữ công việc phụ trên đường render như trước. Progressive dùng URL bình thường. Không rollback working tree để dựng baseline.
- Atlas guest đi qua PHP-FPM hiện có bằng bridge chỉ GET, chặn Mongo mutations, namespace Redis và file RCM riêng. Không dùng tài khoản người thật. Logged-in dùng tài khoản tổng hợp trên Mongo local hiện có, không đăng nhập tài khoản Atlas.
- Mỗi cặp có namespace Redis/file RCM mới; lượt nóng chạy sau khi các request phụ thực sự kết thúc. Không FLUSHDB, không xóa cache mặc định. Driver connection/OPcache vẫn có thể nóng: “cold” ở đây là cache dữ liệu ứng dụng, không phải khởi động lại toàn máy/Atlas.
- HTTP cache trình duyệt được xóa trước lượt lạnh, được giữ ở lượt nóng. Service worker bị chặn riêng trong benchmark để đo server, không lấy HTML từ RAM worker. Router thử nghiệm chặn POST analytics; không dùng interception trình duyệt trong benchmark cuối.
- Port 18206 là workbench tạm. Static ở workbench không gzip, trong khi Nginx dev đã có gzip và Cache-Control/immutable 30 ngày. Số byte static không đại diện byte gzip trên production.
- Quan sát CDP waterfall, FCP, DOMContentLoaded, thời điểm DOM có product card đầu tiên, long tasks; không gọi TTFB là “sản phẩm đã hiển thị”.
- Kiểm tra danh tính từng mẫu logged-in. Các lượt thăm dò trước đó có request automation bị hủy và tài khoản fixture chạm throttle đã bị loại. Bộ cuối có 12 mẫu Atlas + 24 mẫu local hợp lệ. Chỉ reset throttle email của tài khoản tổng hợp khi chuẩn bị fixture; không đổi luật AuthThrottle.

Không so sánh trực tiếp số 12.429 ms trong báo cáo trước với một sample mới có điều kiện cache khác.

## Benchmark trình duyệt

| Backend / trạng thái | TTFB trước → sau | Product card đầu trước → sau | DOM sẵn trước → sau |
|---|---:|---:|---:|
| Atlas guest, cold | 15.228 → 1.362 | 15.428 → 4.021 | 15.804 → 4.234 |
| Atlas guest, warm | 978 → 294 | 1.117 → 433 | 1.291 → 573 |
| Local guest, cold | 896 → 494 | 1.101 → 826 | 1.433 → 992 |
| Local guest, warm | 385 → 258 | 418 → 362 | 550 → 471 |
| Local member, cold | 865 → 458 | 1.029 → 1.037 | 1.306 → 1.245 |
| Local member, warm | 503 → 300 | 539 → 402 | 658 → 477 |

Không nhận cải thiện product đầu của member cold: 1.029 → 1.037 ms nằm trong nhiễu, dù header trả sớm hơn. Không suy rộng số local member thành số logged-in Atlas.

Atlas cold: DOM trước nằm trong 15.051–18.330 ms, sau 4.219–4.374 ms; product đầu sau 3.992–4.042 ms. FCP trung vị 15.444 → 1.572 ms. Atlas warm: DOM trước 1.138–1.360 ms, sau 508–583 ms.

Smoke cuối sau sửa marker đăng nhập: Atlas cold DOM 17.013 → 5.132 ms, warm 1.261 → 563 ms; member local cold 3.046 → 1.769 ms, warm 1.347 → 497 ms. Các sample này lưu riêng trong `paired-*-final-smoke.json`, không trộn vào trung vị 3 lượt phía trên. Độ chậm cold vẫn biến động; không cam kết SLA 4 giây.

Smoke trên source cuối sau khi nối lại SWR (`paired-atlas-swr-final-smoke.json`): cold DOM **17.159 → 4.574 ms**, product đầu **16.703 → 4.359 ms**. Warm DOM **1.422 → 1.503 ms**, **không cải thiện ở lượt này**. Primary warm có 1 command Mongo 65,75 ms nhưng header-intro mất 692 ms, tổng server 1.063 ms. Đã khoanh vùng phần dao động còn lại ở header/non-Mongo; chưa có profiler CPU/IO để kết luận nguyên nhân chi tiết. Không loại mẫu này để báo chỉ những lượt nhanh.

## Thời gian server và từng thành phần

Atlas guest cold, trung vị 3 lượt. Span template có thể chứa truy vấn DB; span con nằm trong span cha. Không cộng tất cả các dòng lại như các thời gian độc lập.

| Thành phần | Trước (ms) | Sau, request chính (ms) |
|---|---:|---:|
| PHP request trước shutdown phụ | 15.215 | 3.983 |
| Tổng thời gian command Mongo | 14.829 | 3.622 |
| Menu | 354 | 360, gửi cùng header |
| Latest products | 2.091 | 1.655 |
| Best sellers 30 ngày | 1.994 | chuyển request bổ sung |
| Category cards | 760 | 787 |
| Brand cards | 1.871 | chuyển request bổ sung |
| Flash products | 523 | chuyển request bổ sung |
| Campaign hydrate | 1.544 | chuyển request bổ sung |
| Public snapshot tổng | 9.366 | 2.526, sau header |
| RCM, file lạnh | 3.092 | chuyển request bổ sung |
| Routine starter | 1.862 | chuyển request bổ sung |
| Discovery/config | 3,7 | 4,4 |
| Live session | 407 | chuyển request bổ sung |
| Header/template + lookups | 332 | 923, thực hiện sớm trước public snapshot |
| Body template | 49 | 61 |
| Widget SYNA | 7,2 | 8,7 |
| Support widget guest | 0,02 | 0,01 |
| Footer tổng | 15 | 21 |

Header sớm vẫn có lookup brands/CMS; không phải 923 ms CPU render thuần. Cold latest và category còn là phần chờ lớn. Thời gian request ngoài command Mongo gồm PHP/bootstrap/autoload, cache client, filesystem, template và khoảng chưa instrument; chưa đo CPU profiler hay tách riêng handshake/pool wait.

Không nhầm Mongo command elapsed với executionTimeMillis trên server. Explain các query đại diện: SKU 1 key/1 doc, latest 24 key/24 doc, popular 24 key/24 doc, review 3 key/1 doc; server execution 0–1 ms. Lookup review cũ quét 13 doc, live quét 34 doc trong mẫu. Có index SKU/sort/review phù hợp với các explain này. Chưa có bằng chứng cần thêm index cho các query đó; chưa explain từng stage của mọi aggregation RCM.

Command monitoring cho thấy các query tuần tự và payload lớn: latest khoảng 128 KB/24 sản phẩm, best-seller hydrate khoảng 177 KB, campaign khoảng 156 KB. Nhiều byte là danh sách URL ảnh và các trường mô tả/ingredient của full document. Giữ `raw_product` campaign vì ranking đang dùng nó; không cắt field nghiệp vụ một cách suy đoán.

Pooling: trong request dùng lại connection ID; cùng FPM worker 684 dùng connection 457059 ở hai lượt khác nhau. Chưa đo pool wait, không đổi pool size. Order history đã batch chi tiết đơn, nhưng tải toàn bộ lịch sử là thừa cho primary render; chuyển lời gọi phục vụ recommendation sang request phụ. Chưa kiểm chứng wishlist lớn trên tài khoản thật nên không tuyên bố đã loại hết N+1 của toàn hệ thống.

## Redis, cold/warm và invalidation

| Primary Atlas guest | HIT / MISS tổng 3 mẫu | Mongo commands trung vị |
|---|---:|---:|
| Legacy cold | 0 / 72 | 31 |
| Progressive cold | 0 / 60 | 13 |
| Legacy warm | 12 / 6 (66,67%) | 3 |
| Progressive warm | 18 / 0 (100%) | 1 |

HIT/MISS là metrics CacheService, bao gồm L1 của request; không phải tỷ lệ keyspace_hits của toàn Redis. Một Mongo command warm còn lại là CMS/content lookup. Test riêng đã chứng minh cả full snapshot và primary snapshot warm trả cùng payload với **zero Mongo reads cho public snapshot**, không chỉ tạo key rồi vẫn đọc DB.

Redis 7 hiện có: probe 30 lần, payload 256 byte, GET trung vị 0,064 ms (p95 0,700), SET trung vị 0,067 ms (p95 0,865). Đây không phải thời gian decode một snapshot lớn qua PHP. Client thực sự bị connection refused trên socket thử nghiệm vẫn fallback ra dữ liệu; không dừng Redis dùng chung.

- Primary: `home:composite_primary:v1`, fresh 120 s/hard 300 s; lease/CAS/SWR dùng lại cơ chế cũ. Full `home:composite_public:v6` vẫn được giữ và được ưu tiên dùng lại nếu hợp lệ.
- Invalidation `home:*` hiện có xóa cả hai snapshot. Campaign boundaries vẫn kiểm tra trên full snapshot; không giữ giá flash qua mốc hết hạn.
- 5 request lạnh đồng thời trong fixture Redis chỉ gọi producer một lần. Invalidation không bị refresh xếp hàng ghi đè lại.
- Không cache giỏ, đơn, checkout, OTP/auth hoặc hồ sơ cá nhân vào cache public. Checkout bypass display snapshot, kiểm tra giá/kho từ nguồn chính xác; đã chạy test giá/kho/hidden/invalidation.

**Giới hạn quan trọng:** tổng số Mongo command của cả hành trình primary + optional + graph ở Atlas cold vẫn khoảng **35 → 35**, warm **3 → 3**. Thay đổi này giảm công việc chặn nội dung chính, không chứng minh giảm tổng truy vấn của mọi phần. Optional cold vẫn tốn trung vị **11.778 ms**, được tải sau nội dung mua sắm. Không tuyên bố tất cả tính năng hoàn tất sớm hơn 74%.

## RCM, chatbot, Flask và cá nhân hóa — kiểm tra tách riêng

Harness CLI chạy 42 mẫu local: 6 prime và 36 mẫu on/off, cùng catalog, không xóa chức năng trong ứng dụng. Các callback thay thế chỉ được phép trong CLI profiler.

| Span warm được tách | Guest | Member |
|---|---:|---:|
| RCM bật / tắt | khoảng 31 / 0 ms | khoảng 30 / 0 ms |
| SYNA + support widgets bật / tắt | khoảng 22 / 0 ms | khoảng 33 / 0 ms |
| Xây recommendation profile bật / tắt | không có | khoảng 16 / 0 ms |
| RPC Flask khi bật graph ở fixture | khoảng 9 ms | khoảng 5 ms |

RPC fixture trả **401**: chỉ là thời gian đường lỗi, không phải benchmark AI thành công. FPM dev gốc đã tắt home graph bằng cấu hình; không bật/tắt cấu hình hiện tại để làm đẹp kết quả. Whole-request A/B có nhiễu CPU/IO và fallback DB, không lấy chênh lệch tổng wall time làm chi phí thuần của một widget. Không gọi LLM trả phí; chưa đo hội thoại chatbot thực hay end-to-end AI/Neo4j thành công.

## Frontend, ảnh và waterfall

Trong cửa sổ từ navigation đến DOM của Atlas cold: request trung vị 67 → 68, script 26 → 27, image 19 → 19. Thêm một module nhỏ để hydrate phần bổ sung, không có animation dependency mới. Byte ghi nhận ở workbench không gzip khoảng 3,21 → 2,90 MB; đây không phải mức tiết kiệm traffic production.

Ảnh cold trung vị khoảng 144 → 140 ms/request, p95 385 → 345 ms; script cold 90 → 62 ms/request. Các lượt này có biến động mạng, không coi thay đổi đó là tối ưu CDN. Một ảnh category từ media.hcdn.vn khoảng 450 KB; font/icon/CSS và HTML vẫn lớn. Static warm chủ yếu lấy từ HTTP cache. Không thay toàn bộ ảnh ngoài thành WebP/AVIF khi chưa có pipeline chuyển ảnh được kiểm chứng.

Request quan trọng chạy trước animation. Các phần phụ có timeout/lỗi/retry tại khu vực, không giữ global SYNA. Không thêm minimum display time. Header/hero và skeleton là HTML/CSS được stream trong response thật, không phụ thuộc JS để có khung ban đầu.

## Thay đổi thực hiện

- **COMBINE** `backend/app/controllers/HomeController.php`: timing, primary snapshot, stream header/hero sớm, đóng session sau khi ghi CSRF/flash, phân tách secondary endpoint; giữ producer/ranking cũ ở phần bổ sung. Graph có exclude từ client không tính lại các rails chính.
- **ADD** `backend/app/services/StorefrontTiming.php`: profiler opt-in, không ghi query values/PII/token; production mặc định tắt.
- **KEEP CURRENT** `backend/app/models/SanPham.php`: chỉ thêm đường file cache riêng cho profiler; file SimpleRCM mặc định, thuật toán và TTL cũ được giữ.
- `backend/app/services/HomeRecommendClient.php`: đo riêng transport, không đổi auth/timeout/response contract.
- `frontend/views/home.php`, **ADD** `frontend/views/partials/home_hero.php`: giữ template/greeting cũ, hiển thị latest thật trong lúc chờ personalization; 10 vùng bổ sung riêng.
- **ADD** `frontend/public/assets/js/home-sections-deferred.js`: load theo viewport, single flight, retry, không thay card đang hover/focus. `home-graph-deferred.js` dùng exclusions từ sản phẩm đang thấy, abort khi private context bị xóa.
- `home-routine.js`, `homepage-discovery.js`, `home-live-showcase.js`: khởi tạo lại đúng vùng được hydrate, tránh bind trùng.
- `home-preview.js`: khi revalidate một homepage progressive, không ghép rail theo chỉ số DOM vào rail đã cá nhân hóa. Event SWR cũ được nối sang refresh secondary; giữ card đang hiển thị đến khi dữ liệu mới sẵn. Request đang chạy được dùng xong rồi mới xử lý một refresh xếp hàng. Graph đã tải được cập nhật sau secondary, có generation guard chống kết quả cũ ghi đè.
- `frontend/views/layouts/footer.php`: timing widget; nhận/tiêu thụ login-success marker đúng một lần dù homepage đã đóng session sớm.
- `product-prefetch-worker.js`: không cache stream thiếu completion marker hoặc body lỗi; giữ tab RAM, TTL, scope, single flight và SWR. `sw.js`, `backend/sw.js`, `frontend/public/sw.js`: version worker/static v17, product worker v6; client home-preview v4, sections v2, graph v5.
- Tests: mở rộng `backend/tests/home_public_snapshot_test.php`, `redis_public_cache_test.php`, `unit/product-prefetch-private.test.cjs`; thêm các `backend/tests/home_pipeline_*.php` và `e2e/home-pipeline-*.cjs` cho profiling, fixture, kiểm thử và xuất waterfall.

Không sửa các file đang có thay đổi riêng của chatbot/thesis hay cấu hình Docker/Nginx để đạt số đo. Container dev bind-mount backend/frontend hiện tại; image `skinsyntax-php-backend` có ID 95a1f53e83c8 nhưng không có revision label để chứng minh image build từ commit nào. Không suy luận trạng thái image/commit production.

## Kết quả kiểm chứng

| Kiểm tra đã chạy | Kết quả |
|---|---|
| `node e2e/home-pipeline-paired.cjs`, Atlas/local | PASS, 36 mẫu; member xác thực đúng; Atlas chỉ find/aggregate/getMore, 0 write |
| `node e2e/home-pipeline-progressive.cjs` | PASS 7 case: 390/820/1440 guest/member, Slow 4G, 503/retry, deadline 20 s; không che sản phẩm chính; graph không gọi trùng; CSRF chat/quiz và login marker |
| `node e2e/home-pipeline-prefetch.cjs` | PASS 3 viewport: hover ngắn hủy, hover đủ tải một lần, click đúng SKU từ prefetch, snapshot home ở navigation đã được worker kiểm soát |
| `node e2e/home-pipeline-swr.cjs` | PASS 3 viewport với service worker thật: online revalidate giữ nguyên card đang xem, refresh secondary đúng một lần, sau đó refresh graph đúng một lần |
| `node e2e/product-cache-restoration.playwright.cjs` | PASS 33 case: in-flight dedup, SWR, giá/kho/hidden/expiry, giả lập revision API lỗi, touch, animation 6 WebP và reduced-motion |
| `node e2e/private-performance-regression.playwright.cjs` | PASS 9 case: form đăng ký, login/account thật trong fixture, thêm giỏ và duy trì giỏ |
| Node unit prefetch client/private/race | PASS 3 file, 13 checks, gồm stream bị cắt không được replay |
| Public snapshot integration / Redis contract | PASS 5 / 18 checks, dùng Redis thật, không Mongo writes |
| HomeCacheRefresh / HomeDiscovery / HomeRotation | PASS 8 / 19 / 13 checks |
| HomeRecommendClient / HomeGraphRecommender | PASS 12 / 30 checks, transport/response contract/fallback |
| Homepage personalization / live showcase contracts | PASS 17 / 10 checks |
| CheckoutCore / AccountAccess | PASS 6 / 57 checks; không phải giao dịch thanh toán thật |
| Same-session concurrency | PASS: context API xong ở 2.830 ms, homepage xong ở 5.640 ms |
| PHP/JS syntax, `git diff --check` | PASS; 13 PHP + 18 JS tại lượt kiểm tra cuối, có cảnh báo CRLF của working tree |

Test accounts, POST analytics và thay đổi giá/kho giả chỉ nằm trong fixture/proxy. Không gửi OTP, đặt đơn hoặc thanh toán thật. Không nhận PASS cho admin browser đầy đủ, đăng ký OTP end-to-end, logged-in Atlas hay AI thành công; các phần đó chưa chạy.

## Còn tồn tại / chưa chứng minh

1. Atlas cold vẫn cần khoảng **4–5 giây để có sản phẩm đầu tiên**, chưa đạt trải nghiệm tức thì; public/latest/category/header lookups và payload còn đáng kể. Warm cũng có lượt 1,50 giây và chưa cải thiện; header còn dao động chưa được tách CPU/IO. Chưa tách định lượng toàn bộ WAN/transfer/server-selection khỏi từng command elapsed.
2. Optional cold vẫn khoảng 11,8 giây. Tổng query cả hành trình chưa giảm; không nên diễn giải việc defer là đã giảm toàn bộ chi phí Atlas.
3. Lần đầu cài service worker: tài liệu ban đầu chưa đi qua worker. Test ghi nhận `firstReturnCached=false`; lần quay về đầu có thể cần request. Sau navigation được worker kiểm soát, quay lại đã có snapshot. Không giả vờ first-visit cache HIT hoặc thêm một full-document fetch để làm đẹp test.
4. Prefetch tránh chờ server nhưng còn chi phí parse/render tài liệu chi tiết. Chưa có before/after riêng cho thời gian render detail hoặc login/register trong đợt profiling homepage này. Không gọi việc dùng prefetch thành công là render tức thì.
5. Chưa đo production sau sửa, EC2 CPU/IO/Atlas pool wait hay tải đồng thời thực tế. Không tăng AWS/Redis hoặc sửa dữ liệu production dựa trên suy đoán.

## Artifacts và tái kiểm tra

`output/playwright/home-pipeline/summary.json`, `paired-atlas.json` (12 mẫu), `paired-local.json` (24), `network-waterfall.csv`, `mongo-timeline.csv`; JSON gốc giữ component spans, Mongo duration/payload size/callers, cache metrics và CDP timings. Không chứa body HTML, cookie, token, query values hay tài khoản thật.

Catalog checksum trước/sau khớp: Atlas 2.853 sản phẩm, local 6.377. Checksum bao gồm SKU, các field giá/kho/trạng thái/cập nhật được liệt kê trong `home_pipeline_fingerprint.php`, không phải checksum mọi collection. Atlas command log final chỉ chứa reads.

`progressive-tests.json`, `native-prefetch.json`, `controls-local.json`, `session-concurrency.json`, `redis-probe.log`, các `test-*.log`; ảnh theo viewport trong cùng thư mục. Cache restoration/private regression giữ artifacts tại `output/playwright/cache-restoration/` và `output/playwright/comprehensive-performance/`.

SWR còn có `swr-tests.json`; phiên bản marker chỉ được thêm trong HTTP proxy fixture, không sửa catalog. Container profiling và hai identity tổng hợp đã được dọn; các namespace Redis và file tạm do lượt profiling tạo cũng được dọn có giới hạn prefix. Không FLUSHDB hoặc xóa cache ứng dụng thật.

Workbench cần image/services Docker đang có, bind backend→`/var/www/html`, frontend→`/var/www/frontend`, `DB_MODE=local`, Mongo fixture hiện có, Redis hiện có và `SS_HOME_PROFILE_FIXTURE=1`. Test helper từ chối HTTP ngoài fixture/bridge FCGI được bật tường minh. Không mount router/helper làm entrypoint production. Fixture được tạo/xóa bằng `home_pipeline_fixture.php --create/--remove`; namespace test có TTL, không xóa cache dùng chung.
