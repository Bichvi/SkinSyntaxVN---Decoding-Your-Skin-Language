# Hiệu năng /goiy và toàn storefront — 03/12/2026

## Phạm vi và cách đọc số liệu

Nhánh `dev`, điểm bắt đầu `5b57b4e`; giữ nguyên các thay đổi homepage, SYNA, prefetch, chatbot và luận văn đã có trong working tree. Không commit/merge/deploy, không ghi dữ liệu hoặc tạo index trên Atlas, không tăng tài nguyên AWS, không tạo Redis/Mongo mới. Chỉ áp dụng schema đã có của dự án lên Neo4j **local**, sau khi xác nhận không có khóa trùng. Fixtures người dùng/sản phẩm chỉ ở Mongo local.

Máy đo: Docker Desktop, 20 CPU, 8.175.083.520 byte RAM; PHP FPM local 20 children. Cấu hình production trong repository là `pm=ondemand`, `max_children=5`; không lấy sức chịu tải local làm cam kết cho EC2. Local catalog 6.377 sản phẩm, Atlas 2.853; chỉ so A/B trong cùng dataset.

Mốc chứng minh trực tiếp nhất là benchmark catalog **luân phiên bản cũ/bản mới, tuần tự, cùng kết nối và dữ liệu**, 5 lượt mỗi bản, cache namespace riêng. Các bảng toàn trang là snapshot một lượt lạnh/một lượt nóng, không đủ để suy ra mức cải thiện thống kê cho từng trang. Docker Desktop đã ngừng trong quá trình kiểm thử; đã mở lại, không chạy lệnh dừng database/worker. Các kết quả bị gián đoạn, sai cấu hình fixture hoặc thiếu trace không được nhận PASS. Không gộp thời gian cold-start sau lần mở lại vào benchmark A/B catalog.

`cold` nghĩa là cache ứng dụng riêng của bài đo trống, **không** flush Redis chung hoặc xóa page cache/connection pool của hệ điều hành. `warm` dùng cùng namespace. Thời gian FastCGI là thời gian server/nhận HTML, không gồm CSS, ảnh, JS và render. Mongo durations gồm thời gian driver chờ reply; không đồng nghĩa thời gian thực thi trên Atlas. Các span cha/con có giao nhau, không cộng chúng thành tổng. p50/p95/p99 dùng nearest-rank; cỡ mẫu nhỏ được ghi rõ.

## Nguyên nhân đã xác nhận

1. **Catalog /goiy tải dư dữ liệu qua năm lượt đọc tuần tự.** Bản cũ lấy 24 ứng viên mỗi nhóm, gồm gallery URL và nội dung đầy đủ, rồi chỉ giữ 6 card sau deduplication. Một mẫu Atlas: năm lượt find mất khoảng 8,0 giây, toàn span sections 8.980 ms. Đã giữ nguyên filter, sort, candidate cap và thuật toán deduplication PHP; đọc ứng viên nhỏ bằng các nhánh `$unionWith` có thể dùng index riêng, sau đó hydrate bản ghi đầy đủ của các card được chọn bằng `_id`. Không cắt gallery/ảnh dự phòng hoặc thay thuật toán xếp hạng.
2. **Nhánh thành viên có hồ sơ đọc dữ liệu không được hiển thị.** Controller vẫn tải sections, facets, hãng và danh mục công khai, trong khi view nhánh này chỉ dùng routine cá nhân. Đã bỏ lượt đọc không được dùng. Cold local giảm từ 43 xuống 32 Mongo commands; số lệnh này gồm getMore, không phải 43 truy vấn logic độc lập.
3. **Neo4j thiếu schema đã có trong repository.** Ban đầu chỉ có hai LOOKUP index. `migrations/neo4j/001_constraints.cypher` chưa được đưa vào image hoặc bind mount worker, và worker không gọi migration khi khởi động. Đã đóng gói schema ngoài `/app`, thêm mount cho Compose thường và Compose local, chạy idempotent trước consumer/scheduler. Không chạy schema trong HTTP request. Lỗi schema được log nhưng không làm worker ngừng. Bản local có 13.270 node/214.273 quan hệ trước và sau áp dụng; không có duplicate key; 10 index/constraint dự kiến đã ONLINE. Chạy lại migration xác nhận idempotent. Không chạy lại full sync có ghi dữ liệu chỉ để tạo số benchmark.
4. **Có 503 do khởi tạo MongoDB/DNS, trước MVC/AI.** Sau sự cố Docker, đã tái hiện 503/body 51 byte; log khớp `Failed to parse URI ... Failed to look up SRV record ... temporary error ... name server`. Constructor `MongoDB\Client` của URI SRV có thể lỗi trước truy vấn đầu tiên. Circuit breaker cũ chỉ xử lý server selection ở collection, bỏ sót nhánh bootstrap này. Đã phân loại chính xác SRV/TXT failure của Mongo driver, dùng lease DNS 3 giây, kiểm tra trước constructor ở chế độ Atlas và thêm header/log có request ID. Giữ lease server-selection cũ 15 giây. Không đổi DNS, URI, credential hoặc chuyển fallback sang Mongo local. Đây là hạn chế tác động của outage, **không sửa được DNS authoritative bên ngoài**.
5. **Routine cache key thiếu một số đầu vào.** Khóa session cũ bỏ qua tuổi, giới tính, profile id, user query và các preference. Đã hash toàn bộ profile + tài khoản/role + AI flag + catalog revision. Redis không xác minh được revision thì bỏ qua session snapshot. Chỉ giữ một routine snapshot hiện hành trong session. Không đưa payload cá nhân vào cache công khai.

503 lịch sử lúc `2026-12-03T05:21:35Z` có trong log Nginx, body 174 byte. Không còn response body/exception để chứng minh chính xác nhánh phát sinh; **không khẳng định đợt đó do DNS hoặc Neo4j**. Nhánh AccountAccess trước đây trả 503 mà không log exception class; nay có `X-SS-Failure: authentication-unavailable`, `X-Request-ID` và log lớp/mã lỗi, không ghi identity, cookie, query hay connection string. Auth lỗi vẫn fail closed và không xóa phiên khỏe.

## Benchmark catalog có kiểm soát

| Dataset | Bản | n | p50 ms | p95 ms | Mongo commands | Reply bytes/lượt |
|---|---|---:|---:|---:|---:|---:|
| Atlas | Cũ | 5 | 9.803 | 11.096 | 9 | 767.246 |
| Atlas | Mới | 5 | 3.353 | 4.386 | 6 | 228.587 |
| Local | Cũ | 5 | 91 | 277 | 10 | 712.761 |
| Local | Mới | 5 | 81 | 139 | 7 | 207.402 |

Đây là phần chuẩn bị năm nhóm, **không phải toàn trang**. Atlas p50 giảm khoảng 66%, payload giảm khoảng 70%. So sánh toàn bộ normalized record và thứ tự bằng hash, không chỉ số lượng/ID; giữ nguyên giá, kho, gallery. Test thêm dataset tạm: hết hàng vẫn xuất hiện nhưng nút mua bị vô hiệu; sản phẩm ẩn bị loại; biến thể được deduplicate như cũ. Không sửa dữ liệu sản phẩm gốc.

Không biến năm nhánh ranking thành một lần quét Mongo duy nhất: mỗi nhánh vẫn giữ điều kiện/index/sort cũ. Lợi ích chính là giảm round trip và lượng dữ liệu truyền. Warm /goiy Atlas có 6 CacheService HIT/1 MISS (85,71%; MISS là health key circuit breaker), **không còn command tới san_pham**; command Mongo còn lại là CMS. Local guest warm 6/0, member warm 2/0 cộng với routine session HIT; đây là tỷ lệ theo key ở mẫu đo, không phải tỷ lệ traffic production.

Explain read-only Atlas: best-seller và top-rated đều IXSCAN, 24 keys/24 docs examined, `executionTimeMillis=0` ở mẫu đo. Wall explain khoảng 1.292/149 ms, bao gồm kết nối/round trip; payload find lớn vẫn mất nhiều giây. Query chi tiết dùng OR legacy `id`/SKU có COLLSCAN (mẫu 304 docs examined); chưa tạo index trên Atlas hoặc thay semantics lookup vì có thể ảnh hưởng định danh legacy.

Các phương án **không giữ**: `$facet` khiến mẫu đầu local chậm 574→2.429 ms; wire compression zstd/zlib không cho cải thiện nhất quán trong 5 lượt; A/B defer sáu script cho kết quả DOM/paint hỗn hợp, nên đã phục hồi thuộc tính script ban đầu. Nginx vốn đã bật gzip level 5 và static cache 30 ngày; không nhận những cấu hình đã có là thay đổi mới.

## Neo4j và Flask/Redis

PROFILE cùng seed/parameters, query không đổi, kết quả hash giống nhau ở cả năm query:

| Cypher | Trước ms / DB hits | Sau ms / DB hits |
|---|---:|---:|
| seen_candidates | 374 / 311.522 | 45 / 2.754 |
| seed_names | 18 / 12.758 | 17 / 9 |
| skin_candidates | 76 / 51.289 | 87 / 54.330 |
| concern_candidates | 134 / 160.550 | 74 / 161.612 |
| conflicting | 40 / 22.946 | 22 / 10.215 |

n=1 PROFILE mỗi query; DB hits có giá trị chẩn đoán, không dùng bảng này làm p95. Không tuyên bố mọi query đều nhanh hơn. Skin/concern vẫn có fan-out lớn cần cân nhắc nếu tải thực tế tiếp tục cao.

Raw candidate cache của `home_service` nay tái sử dụng `recommendation_service.response_cache.ResponseCache`: TTL fresh tối đa 300 giây + stale 120 giây, background refresh tối đa hai tác vụ/process, Redis lease và process single-flight. Catalog generation nằm trong key; không cache kết quả đã xếp hạng theo người dùng/giỏ hàng. Loại hàng đã có, conflict và ranking vẫn thực thi trên từng request. Giữ các cache công khai PHP và invalidation đã có; không cache quyền truy cập, cart/order/payment/OTP.

Kiểm tra bằng Redis/Neo4j local thật và Flask route thật qua test client: cold 1.322 ms/6 Cypher; cache instance mới hoàn toàn đọc Redis có 5 HIT/0 MISS và chỉ còn query seed_names; 10 warm request chỉ có 10 Cypher seed_names, không chạy lại candidate queries. Tổng cache instance chính qua các pha: 175 HIT/10 MISS (94,59%, có cả L1); instance độc lập 5/0 chứng minh HIT Redis. Stale trả trong 19,8 ms và refresh nền hoàn tất. 25 request đồng thời ở generation thử nghiệm mới: 30 Cypher = 25 seed_names + 5 producer, không phải 25 bộ pipeline. Namespace thử nghiệm đã được xóa.

HTTP tới Gunicorn đang chạy: lần đầu 415 ms (`took_ms=333`), 9 lần tiếp 4–10 ms, 200 và không degraded. Không gọi endpoint LLM trả phí. Một số lần audit lúc môi trường đang bận đã nhận `degraded=true`; không lấy các lượt đó làm PASS hiệu năng. Có fallback/timeout đúng trong unit tests, không tắt Neo4j/Redis thật để tạo lỗi.

`AI_GOIY_SYNC_AI=0`, `HOME_GRAPH_ENABLED=0` ở PHP dev đang chạy: `/goiy` khách và routine PHP **không gọi Flask/Neo4j đồng bộ**. Không lấy đỉnh CPU Neo4j làm bằng chứng trực tiếp cho TTFB /goiy. Job metadata có full graph sync 1.373 giây và graph_eval fail 40 giây; chưa có breakdown job đó để quy toàn bộ thời gian cho một query. Catalog Worker giữ embedding nóng ngoài HTTP path; không vô hiệu hóa worker/model.

## Toàn trang — server snapshot, ms

Mỗi ô là **lạnh / nóng**, một mẫu mỗi trạng thái. Chỉ /goiy có thay đổi query chính trong đợt này; các trang khác là kiểm tra thực trạng/hồi quy. Không coi chênh lệch một mẫu là tác động nhân quả; có cả trang chậm hơn. Chi tiết đầy đủ từng command, span và cache ở JSON.

| Atlas, guest | Trước | Sau |
|---|---:|---:|
| /goiy | 11.186 / 428 | 4.672 / 234 |
| Trang chủ | 5.584 / 274 | 3.997 / 254 |
| Tất cả sản phẩm | 3.380 / 456 | 4.076 / 1.002 |
| Danh mục | 2.812 / 261 | 2.350 / 228 |
| Tìm serum | 4.201 / 234 | 3.870 / 215 |
| Chi tiết 506 | 4.213 / 709 | 4.005 / 746 |
| Đăng nhập | 1.742 / 439 | 1.745 / 209 |
| Đăng ký | 2.061 / 314 | 1.403 / 361 |
| Routine mẫu API | 3.588 / 63 | 3.509 / 26 |

| Local | Trước | Sau |
|---|---:|---:|
| /goiy guest | 1.232 / 209 | 1.231 / 118 |
| Trang chủ guest | 2.104 / 169 | 503 / 161 |
| Tất cả sản phẩm | 398 / 173 | 486 / 83 |
| Danh mục | 451 / 122 | 275 / 145 |
| Tìm serum | 729 / 114 | 446 / 120 |
| Chi tiết 506 | 303 / 79 | 275 / 100 |
| Đăng nhập | 141 / 49 | 191 / 63 |
| Đăng ký | 156 / 45 | 183 / 62 |
| Routine mẫu API | 107 / 16 | 87 / 16 |
| /goiy member fixture | 1.099 / 108 | 704 / 80 |
| Giỏ hàng fixture | 227 / 156 | 261 / 63 |
| Hồ sơ fixture | 314 / 97 | 620 / 90 |
| Admin dashboard fixture | 164 / 171 | 195 / 187 |
| Admin sản phẩm fixture | 108 / 61 | 71 / 40 |

Không dùng tài khoản thật trên Atlas để đo member/Admin. Phần cold local guest /goiy gần như không đổi: giới hạn này được giữ nguyên trong báo cáo.

Breakdown sau, /goiy guest Atlas lạnh: sections 3.176 ms; facets 485; brands 485; categories 4; toàn public 4.151; header 346; body 8; chatbot template 11; footer tổng 27. Server tổng 4.659 ms, Mongo driver tổng 4.421 ms. Warm: public 7 ms, header 167, chatbot 14; còn một query CMS `content_articles` 58 ms. Các span giao nhau; đây không phải CPU profiling theo từng hàm.

Local member lạnh: profile 5 ms; routine 531 ms, trong đó candidate loading 230 và scoring 284; header 87; chatbot template 9. Warm routine session HIT 0,6 ms. Nhánh public discovery không còn chạy. Không có endpoint AI/LLM chặn routine trong cấu hình đang đo.

## Tải đồng thời — local FPM, không stress Atlas

Ba round cho mỗi mức 10/25/50: round đầu cache ứng dụng lạnh, hai round sau warm. Mỗi VU có session riêng; member dùng **cùng một tài khoản fixture** với nhiều session, không phải 50 hồ sơ khách khác nhau. Không dùng kết quả này làm capacity EC2. Trước/sau có lần Docker Desktop khởi động lại; benchmark A/B catalog ở trên là chứng cứ kiểm soát chặt hơn cho tác động code.

| Loại | VU | Cold p50/p95 trước → sau ms | Warm p50/p95 trước → sau ms | RPS cold / warm sau | Lỗi sau |
|---|---:|---:|---:|---:|---:|
| Guest | 10 | 1.523/1.560 → 1.028/1.056 | 178/204 → 131/168 | 9,4 / 60,7 | 0/30 |
| Guest | 25 | 902/966 → 524/572 | 278/367 → 165/215 | 42,5 / 105,9 | 0/75 |
| Guest | 50 | 819/961 → 560/647 | 402/737 → 288/459 | 73,9 / 111,5 | 0/150 |
| Member | 10 | 3.813/3.825 → 1.098/1.125 | 422/710 → 127/163 | 8,8 / 67,7 | 0/30 |
| Member | 25 | 2.644/3.367 → 1.137/1.690 | 287/394 → 158/206 | 14,5 / 109,1 | 0/75 |
| Member | 50 | 3.410/4.436 → 2.031/3.042 | 464/621 → 325/433 | 16,1 / 106,1 | 0/150 |

p99 và mọi response nằm trong `summary.json`. Không tìm thấy ngưỡng quá tải trong bài local giới hạn này; không có cơ sở cam kết ngưỡng production. Bài DNS constructor lỗi có kiểm soát dùng chính db.php và Redis thật: request đầu 503/710 ms (gồm 300 ms lỗi giả lập), request lặp 503/10 ms và không gọi constructor lần hai; sau 3,2 giây hồi phục 200/27 ms. Đây là kiểm thử fault handling, không phải số tốc độ DNS ngoài Internet.

## Tài nguyên container local

384 mẫu/container trong các cửa sổ audit, có workload kiểm thử, background jobs và lần Docker khởi động lại. CPU >100% tương ứng nhiều core. Không có baseline CPU đồng bộ trước/sau để nhận giảm CPU do bản sửa. Bộ nhớ cuối có thể thấp do tiến trình vừa khởi động lại; **không nhận là tối ưu RAM**.

| Container | CPU peak % | RAM lúc đầu → cuối cửa sổ | RAM peak % giới hạn |
|---|---:|---:|---:|
| PHP | 950,21 | 173,1 → 108,2 MiB | 5,98% của 7,614 GiB |
| Flask AI | 104,59 | 1,045 → 1,050 GiB | 15,13% của 7,614 GiB |
| Neo4j | 209,93 | 1,265 → 1,109 GiB | 95,79% của 1,5 GiB |
| Mongo local | 126,13 | 583,1 → 452,2 MiB | 9,57% của 7,614 GiB |
| Redis | 111,96 | 56,29 → 40,72 MiB | 1,42% của 7,614 GiB |
| Catalog Worker | 52,69 | 956,7 → 646,7 MiB | 62,28% của 1,5 GiB |
| AI Idol Agent | 52,50 | 57,92 → 43,78 MiB | 0,85% của 7,614 GiB |
| ChromaDB | 8,84 | 184,5 → 177,8 MiB | 2,38% của 7,614 GiB |
| Nginx | 7,43 | 22,04 → 18,67 MiB | 0,29% của 7,614 GiB |

Sau khi Docker lên lại, inspect các container chính: `OOMKilled=false`, `RestartCount=0`; không đủ để giải thích tại sao Docker Desktop đã ngừng. Neo4j từng gần giới hạn RAM, còn là rủi ro cần theo dõi; không tăng limit hay tắt service.

## Trình duyệt, ảnh, loading và prefetch

Waterfall/FCP/LCP/CLS/TTFB/DOMContentLoaded đã lưu ở `browser*.json`, 390/820/1440, guest/member, fast/Slow 4G. Test dùng PHP fixture local; lượt có assets Nginx dùng đúng gzip/cache đang chạy. Fixture CLI ban đầu không gzip cho static, nên các lượt DOM 11–12 giây **không đại diện cho cấu hình Nginx production**.

Đường assets Nginx, các mẫu guest fast: FCP 224–560 ms, DOM 331–687 ms; Slow 4G FCP 1.464–1.600 ms, DOM 5.987–7.753 ms, LCP 2.448–2.852 ms. Các khoảng này thuộc cohort script ban đầu của A/B, không phải cam kết production; nguồn HTML local đã cache. 24 lượt A/B có 200, không pageerror, loader không che nội dung xong; Bootstrap Modal và helper mua hàng đều khởi tạo. Không có dữ liệu RUM để công bố INP thực tế. Một số ảnh ngoài origin không có Timing-Allow-Origin nên Resource Timing không cho transfer bytes đầy đủ.

Inventory read-only toàn Atlas: 2.853 sản phẩm, 75.323 URL entries (có thể lặp), khoảng 10,47 MB chuỗi URL lưu trữ, cùng host `media.hcdn.vn`, không có field array bị bỏ qua. Không tải toàn bộ ảnh về EC2. Mẫu mobile guest có 38 img trong DOM nhưng chỉ 7 image requests ở viewport đầu; lazy loading, kích thước ảnh và decoding async đã có. Không đổi ảnh gốc hoặc tự chuyển kho ảnh sang R2. Chưa xây pipeline thumbnail toàn catalog vì cần xác minh quyền lưu trữ, chính sách source và chi phí R2; không nhận tính năng đó là hoàn thành.

Giữ nguyên SYNA toàn màn hình, 6 WebP 256px, lazy-load asset khi loader thật sự hiện, CSS spinner độc lập và reduced motion. API không đợi animation, local region không mở global loader, nội dung xong thì loader tắt. Giữ hover/focus 2,2 giây, budget 3 sản phẩm, single-flight và SWR của các worker; không sửa lại các worker trong đợt này. Một lần prefetch test không đạt do fixture thiếu REDIS_URL, nên không có catalog revision để worker bỏ qua full revalidation; đã sửa cấu hình fixture và chạy lại, không nới assertion.

## Kiểm chứng

| Kết quả | Bài kiểm tra đã chạy |
|---|---|
| PASS | Catalog A/B cùng dữ liệu, 5 bộ filter/sort, cùng normalized records/order; stock/hidden/variant fixture tạm |
| PASS | 46 pytest: home service contract/scoring/cache, migration, public recommendation SWR/single-flight; pytest real-Neo integration trong container NOT RUN vì image không có pytest, được kiểm tra riêng bằng PROFILE và Flask/Redis thật |
| PASS | Neo4j duplicate preflight, schema ONLINE, entity counts không đổi, idempotent migration; 5 query result hashes giữ nguyên |
| PASS | Redis HIT từ cache instance độc lập, stale trả trước refresh, 25 concurrent candidate misses được gộp producer |
| PASS | Auth HTTP integration 56 assertions, bao gồm login, tài khoản vô hiệu hóa, phân quyền, lỗi DB 503 không log out phiên khỏe |
| PASS | 18 public-cache checks: HIT không đọc DB, invalidation, giá/kho mới, hidden, checkout vẫn đọc nguồn chính xác |
| PASS | Routine key 10 thay đổi đầu vào; DNS exception classification/TTL/redacted log; bootstrap HTTP lỗi/lặp/phục hồi |
| PASS | Routine conflict safety 15/15; stock invalidation, catalog revision, private snapshot isolation/late response/truncated document |
| PASS | Playwright hover ngắn không fetch, hover đủ fetch một lần, click đúng SKU từ prefetch, quay lại snapshot: 390/820/1440, cả guest và member đăng nhập fixture thật |
| PASS | Playwright online/SWR giữ rail đã hydrate rồi refresh secondary/graph đúng một lần: 390/820/1440 |
| PASS | Playwright 503, retry, timeout navigation 45 giây và phục hồi: 390/820/1440; lượt bị Docker ngắt đã chạy lại |
| PASS | Playwright loading: 3 viewport × fast/Slow 4G × fast/slow/error/timeout; fetch bắt đầu ngay, fast không bật loader, local lỗi có retry, 6 ảnh chỉ tải khi global hiện, reduced motion |
| PASS | PHP syntax, JS syntax, Docker Compose config, diff whitespace các file sửa |
| NOT RUN | Thanh toán thật, OAuth/OTP nhà cung cấp, LLM live có phí, tải livestream thật, WAF/DDoS test, stress production |

Không dừng Redis/Neo4j/Mongo/worker thật để tạo lỗi; fault injection chỉ ở fixture/process test. Không coi test mock là benchmark tốc độ dịch vụ thật. Artifacts lỗi/gián đoạn còn được giữ riêng, không đưa vào PASS.

Lượt native prefetch cuối: guest mở chi tiết 528/532/476 ms, member 225/249/249 ms tương ứng 390/820/1440, một request HTML chi tiết cho hover + click, không mở global loader khi đã có payload. Đây là HTML cached ở browser trên backend local, không phải độ trễ mở sản phẩm từ Atlas cold. Bài member giữ kiểm tra canonical session trước replay. Proxy test không được gắn Purpose=prefetch vào trang home sau login, vì điều đó cố ý giữ flash dùng một lần và khiến response không đủ điều kiện cache; harness đã sửa đúng hành vi navigation thực, không bỏ guard hoặc nới assertion.

## Production, giới hạn và việc còn lại

Hai GET tuần tự HTTPS `/goiy` (guest, baseline, không deploy): TTFB 13.257/193 ms, nhận HTML hoàn tất 13.737/367 ms, decoded HTML 461.309 byte, 200/gzip, server Caddy + nginx. Không đo lại sau deploy vì không được yêu cầu deploy. Không có `cf-ray`/`cf-cache-status` trong hai response; chưa đủ để xác minh hoặc phủ nhận Cloudflare Proxy/WAF ở account. Chưa có quyền/phiên EC2/Cloudflare/LiveKit để xác minh CPU/RAM production, Security Group, quota, origin protection hoặc Docker commit đang chạy. Không thay DNS/firewall.

Hash các file PHP/model/bootstrap/Flask/worker bind-mounted local khớp source; image không có OCI revision nên không khẳng định image tương ứng HEAD. Schema đã được chép vào container worker local đang chạy để kiểm tra mà không restart worker; Compose/image source sẽ cung cấp nó khi lần tạo container tiếp theo. Chưa build lại toàn image AI nặng chỉ để kiểm tra COPY.

Source dùng LiveKit config cho room/media và R2 publisher cho recording; chưa có phiên livestream thật để đo đường media/băng thông hoặc xác nhận quota. Không tuyên bố PHP/Flask relay hay không relay toàn bộ traffic production dựa trên config. RateLimiter dùng Redis và có chế độ degraded khi Redis lỗi; cấu hình nguồn không chứng minh WAF/SG production đã áp dụng.

Các điểm còn chậm/cần tiếp tục theo số liệu: /goiy cold Atlas vẫn khoảng 4,7 giây; header còn đọc CMS mỗi request; query detail legacy OR có COLLSCAN; cold routine vẫn cần scoring; một số skin/concern Cypher còn nhiều DB hits; font/icon và HTML ảnh dự phòng làm Slow 4G chưa nhanh ở DOM ready. Chưa tối ưu các nhánh này nếu không chứng minh giữ đúng nghiệp vụ. Chưa xác định exception gốc của 503 lịch sử; 503 DNS hiện tại được xác nhận và có chẩn đoán cho lần sau, không cam kết lỗi DNS bên ngoài đã hết.

## File thay đổi và bằng chứng

Code đợt này: `backend/app/models/SanPham.php`, `backend/app/controllers/HomeController.php`, `backend/app/models/GoiYContentBased.php` (timing), `backend/app/config/db.php`, `backend/app/services/AtlasBreaker.php`, `backend/app/services/AccountAccess.php`, `ai-service-flask/home_service/service.py`, `ai-service-flask/graph_sync/migrate.py`, `ai-service-flask/workers/catalog_worker.py`, `Dockerfile.ai`, `docker-compose.yml`, `docker-compose.local.yml`. `backend/tests/home_pipeline_profile.php` được mở rộng cho profiling an toàn; `backend/tests/goiy_conflict_safety_test.php` bổ sung biến fixture mà controller thực đã truyền. Không xóa các sửa đổi từ lượt trước trong footer/SW/SYNA/prefetch.

Harness mới: `backend/tests/goiy_*`, `backend/tests/unit/AtlasBootstrapBreakerTest.php`, `ai-service-flask/tests/perf_goiy_*`, `ai-service-flask/tests/graph_sync/test_migrate.py`, `e2e/goiy-*`. `e2e/home-pipeline-prefetch.cjs` được mở rộng với `HOME_PREFETCH_ROLE=member` để tái dùng bài native thay vì tạo bài kiểm thử trùng. Tất cả bootstrap fault/session helper chỉ chạy bằng CLI/fixture opt-in, không có route công khai mới. Xem kế hoạch `goiy-performance-plan-20261203.md`.

Artifacts tái kiểm tra tại `output/playwright/goiy-performance/` (gitignored): `summary.json`, `catalog-pair-{atlas,local}.json`, `catalog-final-equivalence.json`, `pages-{atlas,local}-{before,verified}.json`, `load-{guest,member}-{before,verified}.json`, `neo4j-before-stable.json`, `neo4j-after.json`, `neo4j-schema.json`, `graph-redis-final.json`, `flask-http.json`, `bootstrap-http.json`, `mongo-*-explain.json`, `images-atlas.json`, `dns.json`, `browser*.json`, screenshot, `docker-stats.jsonl`, các test logs và `runtime-source-match.json`. Kết quả browser cache/loading còn ở `output/playwright/home-pipeline/` và `output/playwright/performance/` theo harness hiện có.

Lệnh chính: `node e2e/goiy-summary.cjs`; trong PHP container chạy opt-in `goiy_catalog_pair_benchmark.php`, `goiy_catalog_equivalence.php`, `goiy_bootstrap_http_test.php`; trong AI container chạy `python -m tests.perf_goiy_fcgi`, `--load` chỉ cho local, `SS_GOIY_GRAPH_AUDIT=1 python -m tests.perf_goiy_graph`/`perf_goiy_cache`/`perf_goiy_api`; các Playwright harness đã ghi trong bảng. Không chạy fixture create/remove vào Atlas. Dọn đúng identities 998041/998042 có `is_test_account` và acceptance_run của audit, cache namespace và server PHP tạm do đợt này tạo; không FLUSHDB, không xóa session hay cache người dùng khác.
