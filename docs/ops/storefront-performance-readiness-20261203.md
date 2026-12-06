# SkinSyntaxVN — tổng hợp sửa runtime schema và hiệu năng dev, 03/12/2026

## Kết luận

Đã sửa code trên `dev`, HEAD `5b57b4eb297edaea5e99cccee40908ba6f40e040`. Đã loại đường DDL/backfill khỏi constructor, HTTP và startup được tìm thấy; gom 66 định nghĩa index vào CLI có preflight, mặc định dry-run. Đã giảm payload primary homepage và bổ sung subset font icon có fallback đầy đủ. Redis/SWR, hover 2,2 giây và SYNA được giữ và kiểm thử qua trang thật.

**Chưa đạt mục tiêu toàn website tải nhanh ngay lần đầu, chưa đủ điều kiện deploy.** A/B server có cả tăng lẫn giảm p50/p95. Thay font có bằng chứng giảm dung lượng và DCL Slow 4G, FCP chưa cải thiện nhất quán. Routine local thiếu dữ liệu chuẩn hóa, image AI Idol đang chạy thiếu dependency và giao dịch MongoDB nhiều document chưa được kiểm thử native trên replica set.

Lượt này không kết nối Atlas/Neo4j production, không DDL/DML production, không chạy migration trên database nghiệp vụ, không commit/push/merge/deploy. Không nâng RAM/EC2, không thêm dịch vụ trả phí, không tắt/restart container nghiệp vụ. Runner kiểm thử tạm đã dùng `--network none` khi phù hợp; browser workbench chỉ dùng local và fixture được gắn nhãn. Giữ nguyên dirty worktree có sẵn, gồm CSS và việc xóa `backend/app/content/simple_recommender_cache.json`.

Báo cáo này thay nội dung safety gate cũ theo yêu cầu tiếp tục sửa dev. Bản cũ lưu tại `output/playwright/goiy-performance/readiness-before.md`. Không phủ nhận sự cố **100 lệnh createIndexes lịch sử** trong báo cáo cold-load-safety; lượt mới không chứng minh schema production chưa thay đổi và không tự rollback.

## 1. Nguyên nhân và thay đổi đã thực hiện

### Runtime schema — PASS trong phạm vi source và test local

Trước sửa: `CustomerVoucher` có thể drop unique index legacy, backfill `claim_seq` rồi create index trong constructor. Reward/watch session/favorite/chat/live/inventory/CMS có đường tự provisioning; AI Idol Flask startup/publication tạo index. Việc website khởi động lại có thể kích hoạt schema work, gây rủi ro dữ liệu và độ trễ. Đây là nguyên nhân **được xác nhận qua source**, không phải khẳng định đã đo phần DDL này trên production.

Sau sửa:

- Constructor/read helper chỉ thực hiện nghiệp vụ dữ liệu cần thiết; compatibility `ensureIndexes()` là no-op. Giữ API constructor và các logic cấp voucher, Xu, quota, idempotency, transaction, tồn kho, publication và phân quyền.
- `backend/schema/mongodb-indexes.json`: 66 key/options lấy từ các đường cũ, gồm unique/sparse/partial/TTL; bổ sung các definition mobile/storefront từ utility cũ. Giữ thời hạn retention riêng, không áp TTL 7 ngày chung.
- `backend/app/services/MongoSchemaPlan.php`: so sánh đúng thứ tự key và đầy đủ options; chỉ bỏ metadata server/option mặc định tương đương. Duplicates, multikey cần review, xung đột option/name, legacy constraint và TTL có bản ghi đã hết hạn đều chặn apply. Không tự xóa dữ liệu để tạo TTL.
- `backend/bin/provision-mongodb.php`: không nạp `.env` hoặc config website. Chỉ nhận URI credential-free local/test allowlist và database explicit; mặc định dry-run. Apply cần token đúng database. Chỉ additive missing index khi toàn plan an toàn, không drop để xử lý conflict.
- Migration `customer-voucher-claim-seq` tách riêng, cần token migration, `--writers-stopped`, và `--drop-legacy` nếu thực sự cần bỏ constraint cũ. Preflight replacement options/collision trước backfill, chỉ sửa trường missing; tạo unique replacement trước khi bỏ legacy. Chỉ thử trên database local ngẫu nhiên do test sở hữu.
- AI Idol startup/publication, tagging script không còn tự provisioning. Metrics CLI cũ và setup search-events từ chối đường apply cũ, chỉ hướng đến CLI có guard. Utility mobile/storefront không còn tự apply; commerce-aftercare CLI thêm guard SAPI, môi trường audit và xác nhận, vẫn chỉ nhận đúng fixture replica set cũ.
- Neo4j migration CLI mặc định read-only preflight, bắt buộc `--env local|test`, hostname local; apply cần token riêng và preflight đạt. Catalog Worker tiếp tục dùng schema operator-managed, không tự chạy migration.

Các `updateMany/update_many` thuộc nghiệp vụ thanh toán, revoke session, moderation/campaign/watchdog được giữ; chúng không phải migration. Script sinh synthetic dataset trong `backend/experiments/` là utility thí nghiệm riêng, không HTTP/startup; không chạy hoặc đổi nghiệp vụ của nó. Rà soát không còn create/drop index trong `backend/app`, `ai-idol-service/core`, AI Idol app startup hoặc Flask runtime ngoài executor CLI migration riêng. Dry-run database local đang dùng: **34 definition present, 32 missing, 0 blocked, 0 created**; không tự apply 32 mục thiếu lên dữ liệu nghiệp vụ.

**Điều kiện nghiệp vụ:** bỏ runtime DDL đồng nghĩa operator phải review/provision index/migration trước khi đưa phiên bản này vào môi trường thiếu schema. Không được chạy CLI để “sửa nhanh” production; CLI mới chủ động từ chối remote. Nếu còn unique legacy thì repeat claim có thể bị chặn; dry-run trả `legacy_migration_required`, không tự drop để vượt lỗi.

### Homepage primary DTO — PASS về tương đương nội dung, chưa chứng minh tăng tốc server đồng đều

`SanPham::latest()` thêm lựa chọn `$cardOnly=false` tương thích caller cũ. Chỉ primary homepage dùng projection bỏ bốn trường thành phần không được card sử dụng; recommendation/optional/full detail giữ nguyên. Cache primary có suffix `cards-v1`; cache key mặc định cũ giữ nguyên, invalidation `home:*` tiếp tục bao phủ. Không bỏ ảnh/fallback URL, SKU, giá, tồn kho, thứ tự hoặc số lượng 24 sản phẩm.

Đo local: payload **127.888 → 114.927 byte (-10,1%)**; **24 card render khớp byte**. Không suy ra giảm 10% thời gian toàn trang từ con số này.

### Font/icon — PASS về dung lượng và tương đương hình dạng

Waterfall xác nhận hai Font Awesome WOFF2 tải khoảng 274 KB. `scripts/build_storefront_icon_fonts.py` tạo subset offline từ template/JS local; font gốc và license được giữ. Các codepoint còn lại vẫn được ánh xạ về font gốc qua `unicode-range`, kể cả icon động chưa được scanner nhận diện. Không thay icon bằng ký tự/ảnh khác, không cài thư viện runtime.

Header thêm `storefront-icons.css` có version; binary subset có tên hash. Bốn face giữ tổng **351 glyph**, đã đối chiếu outline, width, ascent/descent và raster Chrome của tất cả glyph; thêm một codepoint fallback hiếm cho mỗi face. Hash pixel before/after khớp. Asset font gốc vẫn là fallback, không xóa để lấy số đo nhỏ.

## 2. Phương pháp và giới hạn benchmark

- Baseline là working tree đầu lượt, không phải HEAD sạch. Before/after app snapshot trên filesystem Linux của cùng PHP container, cùng vendor/pool FPM, dữ liệu MongoDB local 6.377 sản phẩm. Hash nguồn: `final-snapshot-manifest.json`.
- 15 route/actor × 10 vòng × before/after × cold/warm = **600 phản hồi**. Đảo thứ tự A/B từng vòng; namespace cache mới và session tổng hợp mới theo case. 300 cặp rendered facts không lệch; 0 command Mongo ngoài nhóm đọc được gửi tới driver trong trace. Facade chặn 60 thao tác before, 20 after: before có 40 ở member hồ sơ; cả hai cohort có 20 ở search. Source search vẫn defer `InteractionLogger::logSearch` sau response; không xóa nghiệp vụ analytics để đưa counter về 0. Counter hiện chưa phân loại tên từng thao tác bị chặn, nên không tự coi tất cả là DDL. Guard đọc chặn DDL của baseline: **không dùng bộ này để định lượng chi phí DDL cũ**, và không nhận “mọi after request không có ý định DML”.
- Cold = cache ứng dụng riêng nguội; không flush Redis chung, OS/DB cache hoặc restart container. Warm = đọc lại đúng case. Không so local với số Atlas 4–12 giây ở báo cáo trước. Server span là wall của PHP/driver, không phải CPU/executionTime độc lập trên DB; span cha/con không cộng trực tiếp.
- 40 lượt browser A/B homepage native FPM ở 1440px, fast, SW tắt. Ghi riêng first-card DOM và thời điểm ảnh decode sau **cuộn có kiểm soát**; không đánh đồng đó với LCP hoặc sản phẩm vốn đã nhìn thấy trong viewport đầu.
- Bộ font A/B riêng: 5 vòng × 3 viewport × 2 variant = **30 lượt**, Slow 4G 1,6 Mbps/150 ms, HTTP cache mới, cache ứng dụng warm, chỉ khác stylesheet subset. Hai cohort cùng proxy/buffering và PHP source sau sửa. Header subset được thêm sau snapshot server; benchmark server trước đó không được ghi là đo tác động font.
- p50/p95 nearest-rank. n=10 hoặc n=5 khiến p95 là mẫu cao nhất, chưa đủ suy rộng p95 production. Các đợt load khác/background service không bị tắt; không gán mọi dao động cho thay đổi code.

## 3. Benchmark server — TTFB ms, p50 / p95

| Actor / trang | Cold trước | Cold sau | Warm trước | Warm sau |
|---|---:|---:|---:|---:|
| `guest:r=home` | 487 / 1212 | 519 / 1053 | 267 / 808 | 210 / 736 |
| `guest:r=tatca` | 693 / 1058 | 570 / 1212 | 392 / 748 | 338 / 739 |
| `guest:r=tatca&q=serum` | 816 / 1446 | 813 / 1640 | 523 / 640 | 521 / 702 |
| `guest:r=chitiet&id=506` | 728 / 1145 | 621 / 1194 | 475 / 870 | 594 / 870 |
| `guest:r=goiy` | 808 / 1365 | 639 / 999 | 402 / 765 | 353 / 694 |
| `guest:r=home_routine&skin=da_dau` | 306 / 1172 | 331 / 962 | 173 / 555 | 295 / 522 |
| `guest:auth=login` | 600 / 1447 | 425 / 931 | 340 / 1088 | 324 / 785 |
| `guest:auth=register` | 407 / 1519 | 482 / 2656 | 313 / 784 | 329 / 778 |
| `member:r=home` | 534 / 1720 | 591 / 1828 | 514 / 821 | 343 / 614 |
| `member:r=chitiet&id=506` | 659 / 1360 | 757 / 4707 | 577 / 761 | 495 / 1157 |
| `member:r=goiy` | 1220 / 3222 | 1216 / 2396 | 397 / 914 | 458 / 718 |
| `member:r=hoso` | 558 / 1962 | 412 / 1769 | 357 / 1077 | 375 / 2503 |
| `member:r=giohang` | 385 / 1195 | 363 / 1532 | 314 / 856 | 265 / 1028 |
| `admin:r=admin_dashboard` | 269 / 872 | 336 / 700 | 301 / 862 | 295 / 872 |
| `admin:r=admin_sp` | 265 / 798 | 443 / 803 | 346 / 649 | 320 / 721 |

Tất cả HTTP 200. Riêng Routine trả empty state thật, **không tính là PASS routine có sản phẩm**. Member detail cold p95 4.707 ms, register cold p95 2.656 ms là tail còn tồn tại; chưa có bằng chứng một nguyên nhân duy nhất, không che bằng loader hoặc giảm dữ liệu. Không kết luận các route có giảm số đo nhưng code không đổi là cải thiện nhân quả.

Homepage guest sau sửa, p50 / p95 ms:

| Thành phần | Cold | Warm |
|---|---:|---:|
| Mongo driver wall | 175 / 668 | 0,54 / 0,79 |
| Số Mongo command | 14 / 14 | 1 / 1 |
| Shell menu | 304 / 548 | 103 / 429 |
| Header intro | 143 / 417 | 65 / 186 |
| Public latest | 38 / 163 | Nằm trong snapshot HIT |
| Public categories | 45 / 151 | Nằm trong snapshot HIT |
| Public data tổng | 99 / 385 | 1,39 / 5,76 |
| Body render | 69 / 151 | 69 / 155 |
| Chatbot template | 8,58 / 24 | 7,87 / 17,2 |
| Footer | 28 / 75 | 25 / 68 |

Header/menu/cache facade vẫn tốn wall time đáng kể ngay cả warm; chưa có số liệu tách syscall/Redis RTT đủ để tự sửa cache contract hoặc session semantics. `HOME_GRAPH_ENABLED=0`, `AI_GOIY_SYNC_AI=0` là cấu hình workbench theo dev hiện có, không tắt production hay bỏ chức năng; cohort server chính không chứng minh đường graph bật nhanh. Graph/Redis được kiểm tra riêng bên dưới. Không có gọi LLM trả lời chatbot khi chỉ mở trang.

## 4. Thời điểm sản phẩm và browser

Homepage 1440px fast, ms p50 / p95:

| Variant/state | TTFB | First card vào DOM | DCL | Ảnh decode + 2 RAF sau cuộn có kiểm soát |
|---|---:|---:|---:|---:|
| before cold | 383 / 777 | 675 / 1242 | 936 / 2037 | 1266 / 2278 |
| before warm | 402 / 476 | 540 / 743 | 641 / 959 | 818 / 1149 |
| after cold | 419 / 658 | 658 / 1034 | 937 / 1294 | 1124 / 1632 |
| after warm | 330 / 409 | 498 / 561 | 604 / 713 | 748 / 883 |

Không dùng “prefetch HIT” để nhận trang render tức thì. Ở test click lúc HTML đang prefetch (proxy cố ý trì hoãn 1.500 ms), click → script/modal ready mất **2.327–3.700 ms**, chỉ 1 request HTML/SKU; artifact có riêng TTFB, nhận hết HTML, domInteractive, DCL và script-ready. Đây không phải benchmark tốc độ server tự nhiên hay INP. Guest click sau prefetch hoàn tất ở lượt cuối sau font là 319–460 ms theo viewport; member có mẫu đến 2.825 ms, cần tiếp tục xem parse/render khi đăng nhập, không ghi “instant”.

Font A/B `/goiy`, Slow 4G, ms p50 / p95:

| Viewport | DCL trước | DCL sau | Font-ready trước | Font-ready sau | FCP trước | FCP sau |
|---|---:|---:|---:|---:|---:|---:|
| 390px | 7615 / 8106 | 6350 / 6381 | 7643 / 8142 | 6376 / 6408 | 1588 / 2204 | 1572 / 1740 |
| 820px | 7617 / 7709 | 6369 / 6487 | 7648 / 7743 | 6395 / 6515 | 1604 / 1704 | 1560 / 1780 |
| 1440px | 8002 / 8067 | 5012 / 6763 | 8043 / 8099 | 5042 / 6796 | 1604 / 1628 | 1664 / 1912 |

Icon transfer **274.468 → 15.204 byte (-94,46%)** trong các mẫu guest này. FCP desktop có tăng nhẹ, do đó chỉ kết luận giảm font bytes và DCL trong thử nghiệm, không nhận mọi chỉ số đều tốt. Bootstrap icon subset có thể dùng thêm khoảng 13 KB trên trang có glyph tương ứng; không giả định mọi trang chỉ tải 15 KB.

12 lượt waterfall guest/member, fast/Slow4G ở 390/820/1440 trước subset: không JS pageerror, không overflow, loader đã ẩn. Vẫn có **một ảnh product từ catalog bên ngoài trả 404** và favicon workbench 404. Không sửa URL sản phẩm trong dữ liệu thật để vượt test; khả năng fallback ảnh cần được kiểm tra theo nguồn media. Không ghi toàn bộ Network là PASS. Screenshot mobile subset đã được xem; raster comparison bao phủ glyph, không phải audit accessibility đầy đủ mọi trang.

## 5. Redis, SWR, Neo4j và tải đồng thời

### Redis PHP — PASS local có số truy vấn

- Test 18 checks: HIT không gọi producer/DB, trả stale trước producer chậm, refresh nền, admin invalidation không bị refresh muộn phục hồi, 5 request cold chỉ build một lần. Checkout vẫn gọi nguồn authoritative, cập nhật giá/kho và ẩn sản phẩm được phản ánh sau invalidation.
- Workload homepage A/B sau sửa: cold 0 HIT / 200 MISS; warm **50 HIT / 10 MISS = 83,33%**, Mongo command p50 **14 → 1**. Đây là số của workload riêng, không phải tỷ lệ HIT toàn production. Test cạnh tranh/invalidation cố tình nhiều MISS có 5 HIT / 8 MISS (38,46%), không lấy nó làm tỷ lệ người dùng thật.
- Cache-service 21 checks PASS gồm endpoint Redis giả lỗi; không dừng Redis đang chạy. Sửa test vốn hardcode Valkey/TLS và dùng L2 key cố định: giờ đối chiếu transport cấu hình, namespace ngẫu nhiên, cleanup fallback riêng. Không bỏ kiểm tra TLS để làm test xanh.
- Discovery 3 checks, stock invalidation 3 checks PASS. Browser private cache 11 tình huống PASS: khác tab/tài khoản, mutation, flash response, response muộn/truncated và session guard.

### Flask + Redis + Neo4j local — PASS với truy vấn còn lại được ghi rõ

Route thật chạy bằng Flask test client, repository Neo4j local thật và Redis namespace riêng; không LLM/provider. Cold **654.4 ms / 6 Cypher**. Warm n=10 **4 / 6 ms**, còn **10 Cypher / 10 lượt** do lookup seed name, không phải zero-query toàn route. Instance cache mới đọc Redis **4.1 ms / 1 Cypher**; 5 raw-candidate HIT / 0 MISS.

Stale trả **7.1 ms**, background refresh hoàn tất. 25 request cùng cache version mới chạy **30 Cypher**: 5 raw producer + 25 seed lookup, thay vì nhân 5 raw query theo mỗi request. p50/p95 **227 / 246 ms**. Đây là cache raw candidates phù hợp profile/key hiện có; không dùng chung response cá nhân giữa tài khoản.

Preflight Neo4j local read-only: 7 entity types không missing key/duplicate, 12 index ONLINE, 0 name conflict/missing schema. Không áp migration. Fulltext options/key-type compatibility production và thời gian write lock **NOT RUN**.

PROFILE skin/concern, 10 cặp mỗi query, giữ kết quả/ranking hash:

| Query | Hiện tại p50/p95 ms | Thử nghiệm p50/p95 ms | Quyết định |
|---|---:|---:|---|
| skin | 46 / 451 | 33 / 173 | KEEP CURRENT; chưa đủ ổn định để đổi plan chung |
| concern | 38 / 201 | 32 / 256 | KEEP CURRENT; chưa đủ ổn định để đổi plan chung |

Skin hint thử nghiệm tốt hơn trong mẫu nhưng đòi index/plan tương thích mọi environment; concern đảo hướng có p95 tệ hơn. Chưa áp một query rewrite chỉ từ một profile. Heap 316,4 → 116,8 MiB sau workload; Young GC +3 / +70 ms, concurrent GC +2 / +158 ms, Old GC không tăng. Container memory 82,8 → 86,2% limit 1,5 GiB; vẫn sát ngưỡng, không nhận đã giải quyết triệt để fan-out/GC.

### Load `/goiy` local — PASS về phục hồi trong mẫu, chưa phải capacity production

Current FPM, 3 vòng mỗi mức, guest/session riêng, namespace cache chung theo mức, Mongo local qua guard read-only. Không A/B capacity before/after vì không restart hoặc cô lập workload nền; không suy rộng production từ FastCGI.

| Concurrent | Số response | HTTP 200 | TTFB p50/p95 ms | Nhận hết HTML p50/p95 ms |
|---|---:|---:|---:|---:|
| 10 | 30 | 30 | 383 / 890 | 385 / 901 |
| 25 | 75 | 75 | 773 / 1949 | 776 / 1950 |
| 50 | 150 | 150 | 1010 / 2197 | 1017 / 2212 |

Không quan sát 503/exception trong 255 response này. Lặp lại một cohort 255 response với batch ID lưu rõ để cleanup cũng đều HTTP 200, nhưng latency tăng đáng kể; không loại mẫu xấu khỏi kết luận:

| Concurrent lượt lặp | Số response | TTFB p50/p95 ms | Nhận hết HTML p50/p95 ms |
|---|---:|---:|---:|
| 10 | 30 | 731 / 1843 | 758 / 1845 |
| 25 | 75 | 1485 / 5439 | 1502 / 5447 |
| 50 | 150 | 4052 / 6042 | 4059 / 6053 |

Hai cohort tổng 510 response; không có before/after capacity claim. Host contention hoặc job nền có thể góp phần, nhưng chưa có trace tương quan đủ để kết luận nguyên nhân lần lặp chậm hơn. Browser fault injection vẫn giữ HTTP 503, timeout 45 giây, retry/recovery đúng ở ba viewport; không trả 200 giả để che backend lỗi.

## 6. CPU/RAM Docker

40 mẫu/container, 7 container, khoảng 130 giây trong đợt đo; **không phải A/B tài nguyên có kiểm soát**, không gán spike cho một request cụ thể. CPU Docker có thể vượt 100% khi dùng nhiều core. Peak RAM giữ đơn vị Docker, không so số numeric MiB với GiB trực tiếp.

| Container | CPU p50 / p95 / max % | RAM quan sát cao nhất |
|---|---:|---:|
| skinsyntax-php | 3.37 / 24.86 / 44.59 | 212.7MiB / 7.614GiB |
| skinsyntax-ai | 1.61 / 11.82 / 13.05 | 1.401GiB / 7.614GiB |
| skinsyntax-neo4j | 3.38 / 217.64 / 442.55 | 1.376GiB / 1.5GiB |
| skinsyntax-mongo | 2.88 / 97.99 / 121.33 | 812MiB / 7.614GiB |
| skinsyntax-redis | 1.34 / 2.69 / 8.03 | 217.3MiB / 7.614GiB |
| skinsyntax-catalog-worker | 0.31 / 0.97 / 8.13 | 689.6MiB / 1.5GiB |
| skinsyntax-ai-idol-agent | 0.08 / 68.06 / 74.46 | 54.34MiB / 7.614GiB |

Các container trên còn running, OOMKilled=false, RestartCount=0 tại thời điểm kiểm tra cuối. Đây không chứng minh không từng OOM ở mọi image lịch sử. Catalog Worker không được tắt hoặc giảm nhiệm vụ; chưa chứng minh 690 MiB là leak nên không đổi lịch/scheduler/model warmup. Neo4j CPU có spike; còn cần correlation query/job theo thời gian dài hơn, không tăng RAM để che.

## 7. Kiểm thử thực tế và phần chưa chạy

| Kiểm tra | Trạng thái | Bằng chứng/phạm vi |
|---|---|---|
| 13 constructor + 2 read helper không DDL/backfill | PASS | `runtime_schema_test.php`, fake trap |
| Full key/options, target guards, manifest | PASS | 12 checks `schema_plan_test.php` |
| Provision 66 index + dry-run + TTL gate + legacy + 5-way uniqueness | PASS | Database `skinsyntax_schema_test_<random>` tự tạo/dọn; không apply schema business DB |
| PHP unit toàn thư mục phù hợp | PASS | 75 file exit 0, `final-php-all-unit.log`; runner network none, source RO |
| PHP unit `MobileApiHttpFixtureTest.php` | NOT RUN | Cần HTTP fixture mobile riêng; không dùng app/Atlas thật |
| AccountDeactivation HTTP/session isolation | PASS | 56 assertions, database fixture local ngẫu nhiên |
| AccountBirthday integration | PASS | 19 checks, fixture local riêng tự dọn |
| AI Idol toàn bộ suite | PASS | 1.270 tests + 220 subtests, runner network none, FakeDb; dependency test overlay |
| Flask graph/home/cache unit | PASS | 55 tests gồm guard no-connect remote/confirmation và default dry-run |
| PHP primary card | PASS | 24 card khớp byte, payload giảm 10,1% |
| PHP Redis SWR/invalidation | PASS | 18 checks; cache failure 21; discovery 3; stock 3 |
| JS private cache/client race | PASS | 2 Node files, 11 tình huống |
| 10 optional regions/error/retry/SKU/scroll | PASS | 6 context 390/820/1440 × fast/Slow4G, shift đo 0px |
| Hover ngắn/đủ 2,2s, cached click, quay home | PASS | Native worker, guest/member, ba viewport; guest chạy lại sau font |
| Click lúc prefetch còn chạy | PASS | Mỗi SKU một HTML request; touch mobile; Slow4G bỏ speculative request |
| SYNA/local skeleton | PASS | 24 API cases + 6 context, frame thật chuyển, pace theo pending tasks, hidden ngay khi end, reduced-motion |
| HTTP503/navigation timeout/retry | PASS | 3 viewport; timeout45s được kích hoạt thật qua proxy |
| Pixel glyph/fallback | PASS | 351 glyph + 4 fallback, raster hash khớp |
| Waterfall mọi request đều thành công | FAIL | Ảnh catalog ngoài 404; favicon workbench 404 |
| Routine có sản phẩm | FAIL | Local 6.377/6.377 thiếu `loai_da_keys`; category có sản phẩm nhưng skin match=0 |
| Mongo native checkout/claim transaction concurrent | NOT RUN | `hello`: local standalone, không replica set; unit/fake/unique test không thay thế transaction thật |
| Real order/payment/OTP/provider/chatbot generation/livestream broadcast | NOT RUN | Không gọi dịch vụ trả phí hoặc tạo nghiệp vụ thật; unit có cover domain |
| AI Idol R2/media runtime trên image đang phục vụ | NOT RUN | Image thiếu boto3 dù requirements đã khai báo; suite overlay không sửa image phục vụ |
| Atlas/Neo4j production inventory/migration/benchmark | NOT RUN | Bị cấm kết nối trong phạm vi lượt này |
| Cam kết toàn website đã nhanh/capacity production | FAIL | Server A/B còn tail, local không thay production |

Các lần test trung gian thất bại đã được phân loại: fixture runner thiếu root `index.php/.env.example`, service image không có pytest, host không có Celery/boto3; đã dùng runner đủ dependency không mạng và đúng layout. Test cũ đòi constructor createIndex đã đổi sang khẳng định no-DDL và schema manifest vẫn giữ unique; không bỏ domain assertions. Redis test dùng key L2 cố định đã gây nhiễu lặp run, nay namespace riêng. Source production không bị đổi chỉ để làm test môi trường xanh.

Syntax: 30 PHP file, 10 Python file và 5 JS entry mới/sửa đã kiểm tra; lint không thay cho behavior test. Warning không ảnh hưởng exit: negative-input AccountAccess Array-to-string, FontTools metadata font gốc, pytest cache trên source RO, deprecated setex ở harness. Chưa có zero-warning toàn repository claim.

## 8. File thay đổi trong lượt này

Các file dưới đây gồm phần sửa **trong lượt hiện tại**. Một số đã dirty từ trước; không coi toàn diff với HEAD là do lượt này.

- PHP runtime: `backend/app/models/{CustomerVoucher,VideoWatchSession,RewardLedger,RewardCheckin,VideoWatchDaily,ProductFavorite,InventoryBatch,ProductVideo,VideoRewardCampaign,PhienLive,ContentArticle,ContentCategory,ContentRevision}.php`, `backend/app/services/ChatDraftService.php`.
- Homepage DTO: `backend/app/models/SanPham.php`, `backend/app/controllers/HomeController.php`.
- CLI/schema: `backend/app/services/MongoSchemaPlan.php`, `backend/bin/provision-mongodb.php`, `backend/schema/mongodb-indexes.json`; `backend/scripts/{mobile_api_indexes,ensure_storefront_read_indexes,migrate-commerce-aftercare}.php`.
- Python runtime/CLI: `ai-idol-service/app.py`, `ai-idol-service/core/{state_machine,publications,product_metrics}.py`; `ai-service-flask/graph_sync/migrate.py`, `ai-service-flask/scripts/{llm_tag_products,setup_search_events}.py`.
- Frontend font: `frontend/views/layouts/header.php`, `frontend/public/assets/css/storefront-icons.css`, bốn WOFF2 hash và `manifest.json` trong `frontend/public/assets/fonts/icons/`, `scripts/build_storefront_icon_fonts.py`. Giữ font/library/license gốc.
- PHP tests: `backend/tests/{runtime_schema_test,schema_plan_test,schema_local_integration,primary_cards_test,final_profile_router,final_profile_fcgi,final_profile_cleanup,final_routine_inventory}.php`, `backend/tests/unit/{RewardLedgerTest,RewardServiceTest}.php`, `backend/tests/test_cache_service_p1.php`.
- Profiling guard/harness: `backend/tests/home_pipeline_profile.php`, `backend/tests/MongoReadOnlyProfile.php`; `ai-service-flask/tests/{perf_goiy_fcgi,perf_final_pages,perf_goiy_cache}.py`, `ai-service-flask/tests/graph_sync/test_migrate.py`.
- Browser tests: `e2e/{final-storefront,final-paint-ab,final-icons-ab,final-resource-audit}.cjs`, `e2e/performance-loading.playwright.cjs`.
- Một báo cáo tổng hợp: `docs/ops/storefront-performance-readiness-20261203.md`.

Không sửa application CSS/JS loading/prefetch/SWR ở lượt này; phần code đã hoạt động từ các lượt trước được bảo toàn và kiểm thử lại. Không sửa `Dockerfile.ai`, Compose, AccountAccess, GoiYContentBased hay các tài liệu khác dù chúng có dirty worktree từ trước.

## 9. Điều kiện còn lại trước production

1. Operator chuẩn bị inventory đúng môi trường, full index key/options và backup; review constraints legacy/TTL/duplicates. Không tự suy ra source manifest tương đương schema production, không tự rollback sự cố lịch sử. Tool local không cho phép dùng credential/URI production.
2. Review kế hoạch provisioning/backfill riêng, transaction rollback/recovery và dừng writers khi cần. Không deploy phiên bản bỏ auto-DDL khi thiếu constraint nghiệp vụ. Apply mới chỉ được chứng minh trên fixture local riêng.
3. Chạy native claim/checkout/reward transaction, stock contention và idempotency trên replica set dev được cho phép; chưa có môi trường đó, không nới transaction để test xanh.
4. Routine cần review pipeline dữ liệu `loai_da_keys` trước bất kỳ backfill nào; không chuyển sang trả sản phẩm không phù hợp để lấp empty state. Ảnh 404 cần xử lý theo nguồn media.
5. AI Idol image cần build/verify dependency đã khai báo trước rollout riêng; chưa rebuild/restart/deploy trong lượt này. Unit runner overlay boto3 không chứng minh runtime media sẵn sàng.
6. Tiếp tục instrument p95 member detail/register và thời gian cache/header, correlation Neo4j query/job/GC. Chỉ đổi query/cache/session contract khi có A/B và đối chiếu nghiệp vụ; không tăng hạ tầng.
7. Rebuild subset bằng script khi thêm icon; fallback vẫn bảo toàn glyph nếu chưa rebuild. Giữ version/hash, kiểm tra font assets được đưa vào artifact deploy và HTTP cache hiện có.

## 10. Bằng chứng và lệnh kiểm tra

Artifacts local tại `output/playwright/goiy-performance/`: `final-pages.json`, `final-pages-summary.json`, `final-paint-ab.json`, `final-icons-ab.json`, `final-browser.json`, `final-storefront.json`, `final-concurrency.json`, `final-docker-stats.json`, `final-graph-cache.json`, `final-neo4j-profile.json`, `final-neo4j-preflight.json`, `final-routine-inventory.json`, `final-local-schema-dry-run.json`, `final-snapshot-manifest.json`, các log `final-*` và screenshot `icons-*`. Không chứa cookie/session token trong report/artifact benchmark. Session synthetic file không được xuất như bằng chứng.

Lệnh đã chạy (trong môi trường local được pin; không sao chép vào production):

```text
php tests/runtime_schema_test.php
php tests/schema_plan_test.php
SS_GOIY_FIXTURE=1 php tests/schema_local_integration.php
php tests/primary_cards_test.php
php bin/provision-mongodb.php --env=local --uri=mongodb://mongodb:27017 --database=skinsyntax --dry-run
php tests/redis_public_cache_test.php
php tests/test_cache_service_p1.php
php tests/public_discovery_cache_test.php
php tests/stock_cache_invalidation_test.php
php tests/integration/AccountDeactivationHttpTest.php
php tests/integration/AccountBirthdayTest.php
pytest AI-Idol suite (offline runner, FakeDb)
pytest tests/graph_sync/test_preflight.py tests/graph_sync/test_migrate.py tests/home_service tests/test_public_recommendation_cache.py --ignore=tests/home_service/test_repository_integration.py
python -m graph_sync.migrate --env local --dry-run
python -m tests.perf_final_pages
python -m tests.perf_cold_graph
python -m tests.perf_goiy_cache
python -m tests.perf_goiy_fcgi --mode local --load --actor guest --rounds 3
node --test backend/tests/unit/product-prefetch-client.test.cjs backend/tests/unit/product-prefetch-private.test.cjs
node e2e/final-storefront.cjs
node e2e/final-paint-ab.cjs
node e2e/final-icons-ab.cjs
PERF_BASE=http://127.0.0.1:18195 node e2e/performance-loading.playwright.cjs
PERF_BASE=http://127.0.0.1:18195 node e2e/performance-navigation.playwright.cjs
HOME_PREFETCH_ROLE=guest|member node e2e/home-pipeline-prefetch.cjs
GOIY_BROWSER_LABEL=final-browser GOIY_NGINX_ASSETS=1 node e2e/goiy-browser-audit.cjs
```

Một bulk patch ban đầu bị automatic approval review từ chối vì rủi ro phạm vi/patch không an toàn; tool đã áp một phần hai file trước khi trả lỗi. Đã đọc lại trạng thái thật, chuyển sang patch nhỏ, chạy syntax/domain/regression và kiểm tra kết quả. Không còn yêu cầu approval đang chờ, không lặp lại bulk patch bị từ chối.

Cleanup đã kiểm chứng: gỡ container workbench `ss-final-browser` do lượt này tạo; xóa đúng ba bản ghi identity gắn tag của fixture local; dọn 8 key namespace riêng và 2077 file/snapshot riêng. Không FLUSHDB/FLUSHALL, không xóa session chung. Bảy container nghiệp vụ vẫn running, không restart/OOM tại kiểm tra cuối. Log: `final-cleanup.json`, `final-container-state.log`. Các session tổng hợp FPM còn lại theo cơ chế hết hạn hiện có, không quét/xóa session người khác.
