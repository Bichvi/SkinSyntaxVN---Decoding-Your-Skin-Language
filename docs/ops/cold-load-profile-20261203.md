# Cold load SkinSyntaxVN — tiếp tục 03/12/2026

## Phạm vi và kết luận

Dev `5b57b4eb297edaea5e99cccee40908ba6f40e040`, giữ nguyên working tree trước lượt này. Không commit/merge/deploy, không đổi RAM/hạ tầng hoặc tạo dịch vụ Redis mới. `/goiy` guest Atlas cold giảm TTFB p50 **4.491 → 4.018 ms**, p95 **5.834 → 4.773 ms**, số Mongo command **13 → 10**. Đây là cải thiện khoảng 10,5% ở p50, **chưa phải tải tức thì**. Chi tiết sản phẩm chưa cải thiện p50; không nhận toàn website đã nhanh.

**Sai sót cần công khai:** harness ban đầu để model video thoát qua `raw()` và đã ghi nhận 100 lệnh `createIndexes` tới Atlas trong một cohort. Không có inventory trước đó để xác định có index mới hay chỉ lệnh idempotent. Không được nhận yêu cầu “không ghi Atlas” là PASS. Đã dừng, sửa lớp bảo vệ, kiểm thử local và chạy lại cohort chỉ có command đọc. Không tự rollback index. Chi tiết và giới hạn số đếm: [cold-load-safety-20261203.md](cold-load-safety-20261203.md).

## Phương pháp A/B

- Hai snapshot PHP baseline/candidate trên **cùng filesystem Linux của container hiện có**, cùng vendor/assets, cùng pool FPM và cấu hình OPcache mặc định. Baseline là working tree đầu lượt, không phải Git HEAD sạch. SHA-256 các file chính trong `output/playwright/goiy-performance/cold-source-manifest.json`; controller/header không thay đổi giữa hai snapshot.
- Mỗi route/variant/state **10 lượt**, thứ tự before/after đảo mỗi vòng, tuần tự; namespace Redis mới cho mỗi cặp cold/warm. Cold nghĩa cache ứng dụng riêng trống, không flush Redis chung/OS cache/Atlas cache hoặc khởi động lại service để tạo cold. p50/p95 nearest-rank; n=10 khiến p95 là mẫu lớn nhất, chưa phải ước lượng tail production đáng tin cậy.
- Atlas 2.853 sản phẩm chỉ đo guest. Member dùng snapshot Mongo **local** và identity thử nghiệm riêng; cohort chính `cold-fresh-member` khởi tạo lại session trước mỗi case để routine không ấm từ vòng trước. Không dùng tài khoản thật. Không so tốc độ Atlas với Mongo local.
- TTFB khác thời gian nhận hết HTML; home có streaming. FastCGI không gồm CSS/JS/ảnh/render. Mongo driver wall khác thời gian thực thi trên database. Không cộng span cha/con.
- Các cohort sai filesystem, OPcache kiểm tra file quá thường xuyên, lỗi harness hoặc bị gián đoạn không dùng để nhận cải thiện. Docker Desktop đã ngừng một lần; chưa xác định nguyên nhân. Không suy luận OOM từ việc này.

## Atlas guest: cold/warm p50 và p95

Đơn vị ms, mỗi ô `p50 / p95`; tất cả 160 response của cohort chính trả 200. File gốc `cold-controlled-atlas.json`, bảng đầy đủ `cold-controlled-atlas-summary.json` trong thư mục artifact nêu trên.

| Trang | Cold TTFB trước → sau | Cold nhận hết HTML trước → sau | Warm TTFB trước → sau | Mongo cold trước → sau |
|---|---|---|---|---|
| `/goiy` | 4.491/5.834 → 4.018/4.773 | 4.492/5.835 → 4.018/4.773 | 285/729 → 278/741 | 13 → 10 |
| Home | 1.388/1.909 → 1.275/1.694 | 4.003/4.569 → 3.922/4.340 | 260/718 → 263/609 | 13 → 12 |
| Tất cả sản phẩm | 3.398/4.216 → 3.198/3.388 | 3.399/4.216 → 3.199/3.389 | 278/528 → 290/317 | 11 → 10 |
| Chi tiết 506 | 2.986/3.749 → 2.987/3.543 | 2.986/3.749 → 2.988/3.544 | 587/691 → 596/1.227 | 16 → 15 |

Warm p95 chi tiết tăng; chưa xác định một nguyên nhân duy nhất cho biến động này. Không nhận chi tiết hoặc warm toàn website cải thiện. Baseline read-only chặn DDL/analytics như candidate, nên bảng không đo lợi ích thời gian của việc bỏ DDL khỏi HTTP.

## `/goiy`: thời gian bị tiêu tốn ở đâu

Các p50 từ cohort chính; các span có thể lồng nhau.

| Thành phần | Trước, ms | Sau, ms | Bằng chứng/diễn giải |
|---|---:|---:|---|
| Tổng Mongo driver | 4.223 | 3.733 | Bao gồm chờ mạng/nhận reply, không phải CPU Atlas |
| Sections | 2.969 | 2.797 | Vẫn là phần lớn critical path |
| Facets | 408 | 471 | Không nhận giảm thời gian của chính producer này |
| Brand options | 505 | 464 | Cursor lấy 432 hãng trong một batch, giữ full records và sort |
| Categories span | <1 | <1 | Tận dụng dữ liệu đã đọc/cache trong request |
| Header | 318 | 94 | Bỏ lần aggregate facet trùng khi form rỗng và header dùng chung key |
| Body template | 6 | 6 | Không phải bottleneck chính |
| Chatbot template | 4 | 3 | Không có bằng chứng chặn trang ở đây |

`cold-query-explain.json` là lượt EXPLAIN executionStats read-only riêng, không gộp vào A/B:

- Selection `$unionWith`: driver 370 ms, 120 ứng viên; mỗi nhánh dùng index và đọc 24 docs/keys, executionStats khoảng 3–5 ms.
- Hydrate 26 sản phẩm: driver **1.596 ms**, reply JSON diagnostic **153.733 byte**, Atlas báo executionTimeMillis **0** (độ phân giải ms), đọc 26 docs/50 keys. Đây là chờ driver/truyền dữ liệu, không có bằng chứng query server chạy 1,6 giây. Giá trị byte là JSON hóa reply để chẩn đoán, không phải số byte mạng nén thực tế.
- Lookup hãng: driver 426 ms/432 dòng/22.874 byte; server 0 ms. Lookup danh mục 80 ms/28 dòng; hierarchy 177 ms/28 dòng. Small collection scan không tự nó là bằng chứng cần thêm index.
- Facet catalog: executionStats **51 ms**, COLLSCAN 2.853 docs. Một facet tính toàn catalog; không thêm index Atlas chỉ vì thấy COLLSCAN.
- Header vẫn có `content_articles` mỗi request, driver khoảng 57–60 ms p50. Không thêm CMS cache vì lợi ích nhỏ hơn catalog và chưa chứng minh lịch publish/invalidation an toàn.
- Luồng guest được đo không gọi Flask/Neo4j đồng bộ (`AI_GOIY_SYNC_AI=0`, `HOME_GRAPH_ENABLED=0`). Không quy 4 giây này cho AI/Neo4j, cũng không suy rộng sang cấu hình production khác.

## Redis, SWR và prewarm

Giữ cache-aside/SWR/single-flight/invalidation hiện có. Canonical facet key v5 bỏ đúng các control mặc định rỗng; không bỏ giá `"0"`, stock=true hoặc keyword. Không đổi query predicates, TTL/ranking hoặc dữ liệu trả về.

Cache metrics là tổng các lời gọi tầng CacheService, có cả L1/intra-request, **không phải Redis INFO global HIT rate**. `/goiy` cold baseline 0 HIT/140 MISS, candidate 10/130 (7,14%; do header reuse ngay trong request). Warm cả hai 60/10 (85,71%), chỉ còn một Mongo command CMS thay vì 13/10 lúc cold. Catalog HIT không chạy lại producer Mongo; đã kiểm chứng bằng test producer counter và số command thực tế.

Thêm lệnh tùy chọn `php backend/bin/prewarm-catalog-metadata.php`, dùng Redis hiện có, chỉ đọc tên hãng/danh mục/xuất xứ, không đọc/cache product prices, stock, giỏ hàng, user hoặc auth. Không nối vào deploy hook/scheduler. Dùng TTL/invalidation lookup hiện có; không thêm TTL 7 ngày. Redis không có thì exit 1, không prewarm catalog bằng fallback giả thành công.

Đối chứng **cùng candidate source**, 10 lượt mỗi bên, `cold-same-source-prewarm.json`:

| Trạng thái | TTFB p50/p95, ms | Mongo commands |
|---|---:|---:|
| Không prewarm | 3.955 / 4.339 | 10 |
| Đã prewarm metadata | 3.682 / 4.363 | 7 |

Prewarm ngoài request tốn p50/p95 **875/1.154 ms**. Nó chuyển một phần công việc ra trước lượt truy cập, không loại bỏ chi phí đó. p50 tốt hơn 273 ms, p95 không tốt hơn; **không nhận prewarm là giải pháp đã chứng minh cho cold tail latency**. Cohort baseline so candidate+prewarm cũ (`cold-primed-atlas`) giữ làm đối chiếu nhưng không dùng để quy riêng tác dụng prewarm. Không prewarm toàn bộ product payload vì sẽ phải thiết kế/kiểm tra freshness giá, kho, visibility kỹ hơn.

## Tài khoản đăng nhập và hồ sơ

`cold-fresh-member.json`: 200 response 200, 100 cặp rendered facts khớp, không command ghi được quan sát. Session mới ở mỗi cold case; warm dùng lại đúng session/case. Đây là Mongo local, chưa có benchmark tài khoản Atlas thật.

| Trang | Cold TTFB p50/p95 trước → sau, ms | Warm trước → sau, ms |
|---|---|---|
| `/goiy` | 703/1.004 → 647/852 | 153/308 → 162/359 |
| Home | 210/274 → 200/465 | 121/169 → 124/215 |
| Listing | 286/334 → 284/488 | 147/493 → 157/193 |
| Chi tiết | 242/320 → 250/295 | 165/285 → 155/213 |
| Hồ sơ | 245/366 → 235/380 | 163/216 → 160/325 |

Không nhận các trang có p50/p95 hỗn hợp là cải thiện ổn định. Cohort member đầu dùng session lâu hơn (`cold-controlled-member`) giữ để chẩn đoán, không thay cho cold-session thật. Hồ sơ vẫn đọc quyền/dữ liệu cá nhân theo tài khoản; không đưa vào shared Redis cache.

## Neo4j, fan-out và GC

Hai cửa sổ read-only, mỗi cửa sổ 10 lượt/biến thể/query. Thử index hint skin và đảo hướng pattern concern trong **harness**, không thay repository query. Skin vẫn **54.330 DB hits**; concern **161.612 → 157.651**. Result hash/ranking/reasons giống nhau cho bộ tham số `da_dau`/`mun` được đo; chưa phải exhaustive mọi profile.

| Query | Cửa sổ đầu p50/p95 trước → thử nghiệm, ms | Lặp lại, ms |
|---|---|---|
| Skin | 33/452 → 35/354 | 36/56 → 35/40 |
| Concern | 34/222 → 30/263 | 36/107 → 37/46 |

Không có lợi ích ổn định cho cả p50/p95 giữa hai cửa sổ, không giữ thay đổi query. Không đổi ranking/limit. Heap 512 MiB giữ nguyên; heap dùng cuối hai cửa sổ 164/154 MiB. Old GC count/time không tăng; young GC tăng 23/25 ms và concurrent GC 50/43 ms trong từng cửa sổ. Không có bằng chứng GC là nguyên nhân HTTP cold 4 giây; không ép GC hoặc tăng heap.

JMX memory used 1.344/1.355 MiB là cách hệ điều hành/JVM báo bộ nhớ container, khác Docker working set. Snapshot Docker sau lượt graph (không phải peak): Neo4j 1,147 GiB/1,5 GiB, CPU 0,62%; PHP 145 MiB, AI 1,08 GiB, Mongo 523 MiB, Redis 39 MiB, Catalog Worker 629 MiB, Idol Agent 46 MiB. Không có sampler CPU đồng bộ A/B nên không nhận giảm CPU/RAM. Xem `cold-graph*.json`, `cold-docker-snapshot.jsonl`.

## Migration và điều kiện trước production

- `python -m graph_sync.preflight` chỉ SHOW/MATCH, kiểm tra duplicates, missing keys, index state, tên xung đột và schema tương đương. Local: 7 entity labels không trùng/thiếu key, 10 schema definitions có mặt, indexes ONLINE, không xung đột tên. Unit test có trường hợp tên index đúng nhưng property sai.
- Catalog Worker không tự apply schema khi khởi động nữa; migration CLI hiện có cần operator thực hiện riêng. Không restart worker để thử migration, không apply migration trong lượt này.
- **Production Neo4j preflight NOT RUN**: không có phiên truy cập read-only production đã xác minh. Local PASS không chứng minh production migration an toàn. Cần kiểm tra duplicates/tên/options fulltext, loại key, quyền DDL, backup và thời gian khóa trước thao tác được cấp phép.
- `php backend/bin/preflight-storefront-indexes.php` chỉ listIndexes cho video/reward, kiểm tra key order/unique/partial/sparse. Local đầy đủ. Production inventory trước deploy **NOT RUN**; phải kiểm tra vì HTTP constructor không còn tạo index. Không tự provisioning Atlas.
- Cần đánh giá catalog metadata/static-product cache có authoritative refresh cho giá/kho nếu muốn giảm tiếp lượt hydrate lớn; chưa triển khai prewarm product payload hoặc dùng stale prices. Giá checkout, auth/cart và nghiệp vụ được giữ nguyên; không cam kết display cache tự biết mọi cập nhật DB trực tiếp ngoài luồng invalidation hiện có.
- Cần tiếp tục theo dõi Atlas network/driver chờ, chi tiết legacy OR query và font/icon Slow 4G; không có số liệu RUM/production để cam kết p95 EC2.

## Hồi quy và browser

PASS đã chạy: **50 pytest** về graph migration/preflight/home service/public recommendation cache, gồm test schema-equivalence mới; 56 assertions auth HTTP; 5 facet-key cases; 7 read-only escape cases; Redis 18 cases gồm single-flight, SWR và invalidation race; 10 routine-key changes; 15 routine safety render cases; 21 video pricing + 8 video client cases. Catalog equivalence so toàn bộ normalized records/order/price/stock qua 5 bộ lọc/sort và fixture sold-out/hidden/variant. `git diff --check` không có lỗi whitespace (có cảnh báo line endings của working tree có sẵn).

Playwright local:

- Guest/member, 390/820/1440: hover ngắn hủy; hover đủ prefetch một lần; click dùng đúng SKU prefetched; home snapshot quay lại dùng cache. Detail ready sau click guest 359/364/379 ms, member 208/211/187 ms; đây là prefetch warm, **không phải cold Atlas**.
- `/goiy`, 12 lượt fast/Slow 4G × guest/member × 3 widths: HTTP 200, 0 pageerror, không overflow. Guest fast FCP 240–872 ms/DOM 355–964 ms; guest Slow 4G FCP 1.464–1.736 ms/DOM 7.616–8.331 ms. Không nhận Slow 4G DOM đã nhanh. Mobile có 38 img trong DOM nhưng 7 image requests; font solid 157 KB và brands 118 KB có duration khoảng 3,8/3,0 s trong mẫu Slow 4G. Thiếu Timing-Allow-Origin khiến byte ảnh ngoài origin không đầy đủ. Favicon 404 ở một context là lỗi nhỏ còn tồn tại.
- Navigation 503 giữ status, retry, timeout 45 s và phục hồi: 3/3 widths PASS.
- Loading fast/slow/error/timeout: 24/24 cases PASS, fetch onset cao nhất 0,5 ms, không chờ loader 250 ms; local loader không kéo mascot, global lazy-load đủ 6 WebP 256 px, tắt ngay khi end, reduced motion PASS.
- Native home SWR: 3/3 widths PASS, giữ card cá nhân đã hydrate, refresh sections/graph đúng một lượt. Không thay prefetch 2,2 s/SYNA/worker/chatbot source trong lượt này.

Không chạy thanh toán/đặt hàng thật, sửa sản phẩm Atlas hoặc full livestream; không nhận các luồng đó E2E PASS từ unit tests. Không thực hiện load stress production.

## File sửa trong lượt tiếp tục này và tái kiểm tra

Code: `backend/app/models/SanPham.php` (batch lookup, facet key, metadata warmup), `ProductVideo.php`, `VideoRewardCampaign.php` (không DDL trong HTTP), `ai-service-flask/workers/catalog_worker.py` (bỏ auto migration từ working tree đầu lượt). Tool: `backend/bin/prewarm-catalog-metadata.php`, `preflight-storefront-indexes.php`, `ai-service-flask/graph_sync/preflight.py`.

Harness: `backend/tests/home_pipeline_profile.php`, `MongoReadOnlyProfile.php`, `mongo_readonly_profile_test.php`, `catalog_facet_cache_key_test.php`, `cold_query_explain.php`, `cold_profile_cleanup.php`; `ai-service-flask/tests/perf_goiy_fcgi.py`, `perf_cold_pages.py`, `perf_cold_summary.py`, `perf_cold_graph.py`, `tests/graph_sync/test_preflight.py`. Docs: kế hoạch, báo cáo này và ghi nhận sai sót harness. Không gộp các file đã dirty từ lượt trước vào danh sách thay đổi mới.

Lệnh chính trong AI container: `python -m tests.perf_cold_pages --native-pair --rounds 10 --routes goiy,home,tatca,chitiet`; member thêm `--mode local --actor member --fresh-session` và route hoso; prewarm riêng cùng source thêm `--candidate-only --prewarm --routes goiy`. Snapshots chỉ được dựng cho audit, không phải runtime sản phẩm. Tổng hợp artifact: `python -m tests.perf_cold_summary <file.json>`.

Playwright dùng harness có sẵn: `home-pipeline-prefetch.cjs` với guest/member, `goiy-browser-audit.cjs`, `performance-navigation.playwright.cjs`, `performance-loading.playwright.cjs`, `home-pipeline-swr.cjs`. Các file output nằm trong `output/playwright/goiy-performance/`, `home-pipeline/`, `performance/` (gitignored). Không lấy báo cáo cũ làm kết quả lần chạy mới.

Đã đối chiếu SHA-256 ba model hiện tại với candidate đã benchmark: khớp. Kiểm tra lại ba cohort chính: mỗi nhóm n=10, tất cả HTTP 200, tổng 200 cặp rendered facts khớp, không observed non-read command. Đã dọn 867 key thuộc namespace audit và 1.682 file/snapshot tạm, xóa đúng ba document identity có cờ fixture, gỡ container PHP thử nghiệm. Kiểm tra sau dọn: 0 key audit, 0 identity fixture, không còn hai snapshot. Không FLUSHDB, không xóa session người dùng; các service chính còn chạy. Log pytest cuối: `cold-pytest-final.log`, 50/50 PASS.
