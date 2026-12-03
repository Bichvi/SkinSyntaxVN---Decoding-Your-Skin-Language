# SkinSyntaxVN — kiểm chứng tối ưu dev, 03/12/2026

## Phạm vi và trạng thái

Đã sửa trực tiếp nhánh `dev`, HEAD `f81acd7`; giữ working tree có sẵn. Không commit, push, merge main hoặc deploy. Không sửa bản ghi Atlas, không tạo Redis/dịch vụ AWS mới. Các index mới chỉ áp dụng Mongo local. Các thay đổi ngoài danh sách dưới đây trong working tree không mặc nhiên thuộc đợt tối ưu này.

**Kết luận:** tốc độ khi cache ấm và luồng đăng nhập đã cải thiện; chưa đạt mục tiêu mọi lần mở đầu đều tức thì. Cache nguội và Routine lần đầu vẫn chậm. Production chưa nhận các sửa đổi này.

## Nguyên nhân có bằng chứng và sửa đổi

- Trang đăng nhập/đăng ký/tài khoản khách trước đây dựng cả homepage phía sau modal. Thêm entry nhẹ dùng đúng header/modal hiện tại; giữ nguyên POST, CSRF, OTP, OAuth.
- Homepage chờ gợi ý AI và popup giảm giá trước khi trả HTML. Gợi ý chuyển thành fragment chỉ gọi khi gần viewport; popup gọi sau load/idle. Lỗi phần phụ có retry riêng, không giữ Global Loading. Dữ liệu cá nhân vẫn private/no-store, thu hồi phiên hủy request gợi ý đang chạy.
- Chọn ảnh đại diện danh mục lặp truy vấn theo từng nhóm và truyền nhiều candidate đầy đủ. Giữ chính xác top 12, thứ tự, kiểm tra kho và payload; gom candidate nhỏ vào một aggregate, hydrate duy nhất các sản phẩm được chọn. 8 find thành 1 aggregate + 1 find.
- Badge review xác minh mua hàng truy vấn từng review; legacy duplicate cũng N+1. Gom bằng chứng đơn/chi tiết thành hai đọc, legacy thành một đọc. Kiểm tra owner, completed order, SKU và trạng thái kiểm duyệt vẫn giữ nguyên.
- Homepage lấy toàn bộ document livestream dù chỉ cần dữ liệu banner. Thêm getter projection dành cho display; giữ getter cũ và chọn trạng thái live nguyên vẹn. Không cache stale trạng thái phiên live.
- Font Google bên ngoài và CSS import chặn render. Self-host đúng font thương hiệu, WOFF2, font-display swap, preload font chính; giữ license. Không đổi typography.
- Mascot hero preload mọi pose PNG. Chuyển 10 pose sang WebP, giữ alpha/tỷ lệ; chỉ preload hai pose cần tiếp theo, còn lại tải khi dùng. Hero idle 74.782 → 14.520 byte (giảm khoảng 81%); toàn bộ pose khoảng 701 → 135 KB.
- Local Docker dùng Windows bind mount cho PHP/vendor. Metadata probe 100 filemtime: bind 72,15 ms, /tmp native 0,06 ms; đây là phép đo metadata, không phải TTFB hay phần trăm toàn request. Tối ưu lại Composer classmap local: 8 → 792 class, không đổi dependency/lock. Dockerfile production vốn đã có optimized autoload; chưa xác minh image đang chạy.

Atlas explain cho SKU/latest/popular/review mẫu đã dùng index: execution 0–1 ms nhưng elapsed khoảng 80–140 ms. Điều này không chứng minh CPU/Atlas là bottleneck; network, payload và nhiều round-trip cần được tách khỏi thời gian thực thi query. Thử Mongo wire compression none/zstd/zlib không cho lợi ích ổn định nên **không bật** chỉ theo phỏng đoán.

## Cache và SYNA được giữ/hoàn thiện

- Giữ hover/focus 2.200 ms, pointerleave cancel, touch, giới hạn tối đa 3 prefetch, không prefetch mạng yếu/Save-Data/thiết bị yếu. Giữ dùng lại request đang chạy, worker snapshot theo tab, chống race sau invalidation, trạng thái “Sẵn sàng xem” của modal live.
- Browser memory: fresh 30 giây, hard 120 giây; stale hiển thị trước và revalidate nền. Không ghi HTML cá nhân vào cache dùng chung. Search có từ khóa không đưa vào HTML snapshot worker.
- Redis hiện có: catalog/query/discovery theo điều kiện, detail công khai fresh 30 + stale 60 giây, card tags 60 + 120 giây. Public home composite v6 fresh khoảng 120 giây, hard tối đa 300 giây; mốc flash sale luôn buộc xác minh lại. TTL catalog public được giới hạn, không dùng chung 7 ngày.
- Public homepage tái sử dụng miss lease/CAS của CacheService thay vì producer riêng. Test 5 request lạnh đồng thời xác nhận build một lần; invalidation không bị queued refresh ghi đè.
- **HIT homepage public snapshot:** đọc lại từ Redis sau khi xóa L1, payload như cũ và **0 Mongo commands**. Đây là snapshot công khai; toàn trang vẫn có đọc live mới và tags theo tập card.
- CLI toàn homepage namespace riêng: Redis cold 17.366,63 ms, 0 HIT / 25 MISS; lần tiếp theo 1.618,12 ms, 4 HIT / 3 MISS (57,14%), chỉ 2 Mongo reads (tags và live). Đây là elapsed CLI, không phải HTTP TTFB; không so phần trăm trực tiếp với browser.
- Redis toàn instance tại thời điểm chụp: 199.353 HIT / 6.918 MISS, khoảng 96,65%; rejected 0, evicted 0. Các counter gồm nhiều service, **không phải HIT rate production hoặc riêng website**.
- Admin/catalog/stock events invalidation được kiểm thử. Checkout vẫn đọc nguồn có thẩm quyền; không cache chung giỏ, đơn, auth, OTP, payment. Không thực hiện giao dịch trả tiền thật.
- Global SYNA đã trở lại toàn màn hình với skeleton theo route, 6 frame WebP nhỏ lazy-load, ring độc lập, reduced-motion. Fetch chạy trước thao tác DOM loader; chỉ hiện sau 250 ms. Tốc độ theo task thực tế; không thêm phần trăm giả hoặc thời gian chờ tối thiểu. Component nhỏ dùng skeleton riêng.
- 404/offline có SYNA, retry và liên kết điều hướng. Nginx gzip và static 30 ngày được kiểm tra; không đổi cấu hình production.

Local-only index: `ss_review_legacy_lookup_v1` và `ss_home_live_order_v1`; explain local cho duplicate/live sử dụng index mới. Script mặc định dry-run, cần flag và env opt-in, hardcode local host. **Chưa áp dụng Atlas.**

## Số đo trước/sau

Artifacts: `output/playwright/comprehensive-performance/before.json`, `before-account.json`, `after-complete.json`, `comparison.json`. Cùng Chrome, localhost:8080, viewport 390/820/1440, fresh browser context, service worker block để tách server, chờ quan sát 1,8 giây sau DCL, không throttle ở bảng này. Account baseline dùng route hoso đúng, loại bản taikhoan 404.

Mỗi ô là **TTFB trước → sau, ms**. Cột 390 chạy đầu tiên, cache server có thể nguội; 820/1440 chạy tiếp theo và hưởng cache đã ấm. Không dùng hai loại này để tuyên bố mức cải thiện cold cache. Đây là lab samples, chưa phải median nhiều lần hoặc production field metrics.

| Trang | 390 px (lượt đầu) | 820 px (lượt tiếp) | 1440 px (lượt tiếp) |
|---|---:|---:|---:|
| Trang chủ | 1759 → 11898 | 1788 → 1288 | 1801 → 1144 |
| Catalog | 2266 → 2584 | 371 → 380 | 623 → 329 |
| Tìm kiếm | 2573 → 2640 | 324 → 300 | 448 → 484 |
| Chi tiết | 1456 → 3603 | 1423 → 856 | 1227 → 902 |
| Danh mục | 5827 → 1447 | 509 → 442 | 450 → 286 |
| Đăng nhập | 1830 → 480 | 2291 → 459 | 1930 → 479 |
| Đăng ký | 1810 → 427 | 2537 → 341 | 1783 → 459 |
| Giỏ khách | 356 → 394 | 343 → 313 | 343 → 274 |
| Routine khách | 9041 → 9779 | 375 → 408 | 327 → 287 |
| Tài khoản khách | 3702 → 437 | 1844 → 580 | 1772 → 456 |

Không kết luận mọi route nhanh hơn: search desktop, catalog tablet và một số lượt cold còn bằng/chậm hơn baseline. Homepage 390 baseline đã ấm nhưng final nguội, nên 1,76 → 11,90 giây **không phải cặp cold/cold tương đương**, cũng không được bỏ khỏi báo cáo.

FCP / LCP quan sát desktop (ms):

| Trang | FCP trước → sau | LCP trước → sau |
|---|---:|---:|
| Trang chủ | 2496 → 1664 | 2496 → 1664 |
| Chi tiết | 1848 → 1268 | 1932 → 1504 |
| Đăng nhập | 2636 → 1156 | 2636 → 1228 |
| Giỏ khách | 1072 → 656 | 1128 → 716 |

Microbenchmark cùng dữ liệu/lookup đã warm, kiểm tra payload tương đương:
- Representative category cards: 5.766,21 → 940,73 ms, 8 find → 2 đọc.
- Live display: 1.150,83 → 301,35 ms, giữ cùng dữ liệu banner công khai.
- Browser prefetched detail: TTFB 26,6 / 19 / 30,4 ms cho 390/820/1440, nhưng mở đến ready 1.304 / 736 / 1.469 ms. Cache loại network wait, không loại chi phí parse/render. Không gọi đây là instant render.
- Slow 4G fixture: 12.986 / 11.420 / 13.210 ms; 0 speculative prefetch, 0 animation asset trước khi loader hiện. Đây là fault/performance fixture, không phải tốc độ production.
- Auth lab có 3 tương tác thật mỗi viewport: max event duration 32 / 64 / 40 ms. **Chưa có INP p75 field production.**

## Production qua Chrome + DevTools

Đã mở cửa sổ Chrome/DevTools theo yêu cầu, quan sát HTTPS công khai với context riêng; chặn request ghi. Không chỉnh production. Chrome DevTools MCP lỗi import nên dùng Chrome headed + Playwright CDP. Cửa sổ vẫn để mở.

| Trang | TTFB ms | Server wait ms | FCP ms | LCP quan sát ms |
|---|---:|---:|---:|---:|
| Trang chủ | 23566 | 22815 | 25408 | 25408 |
| Catalog | 8227 | 8186 | 8996 | 9392 |
| Chi tiết | 6638 | 5877 | 8508 | 8688 |

Artifacts: `production-devtools.json`, `production-devtools-detail.json`, screenshots production. Lần PDP đầu bị worker chuyển navigation làm phép đo context mất; lần độc lập sau đo thành công, không gán LCP cho lượt lỗi.

Production còn chờ server rất lâu; animation không thể giải quyết phần TTFB này. Không có quyền đọc EC2/SSM/AWS profile trong môi trường: **CPU, RAM, disk, container health, region EC2↔Atlas, commit/image đang chạy: NOT MEASURED**. Browser không cung cấp các dữ liệu đó. Không suy đoán phải tăng cấu hình AWS. Chưa có số đo production “sau” vì không deploy.

## Kiểm thử thực chạy

| Bộ kiểm tra | Kết quả và phạm vi |
|---|---|
| comprehensive-performance-audit | 30/30 HTTP 200, không pageerror, loader không còn che nội dung lúc quan sát; guest routes, SW block |
| product-cache-restoration | 33 PASS: hover ngắn/đủ, in-flight, stale/hard expiry, cập nhật/ẩn sản phẩm, touch, reduced-motion, animation, quay về home |
| cache-scope | 4 PASS: cách ly tab, POST clear, cart/routine không dùng shared HTML |
| product-cache-slow4g | 3 PASS, 390/820/1440 |
| performance-loading | 24 PASS + 6 animation configurations: nhanh/chậm/lỗi/timeout, onset fetch không chờ loader |
| loading-recovery | 15 PASS: fullscreen navigation, 404, offline và retry ở 3 viewport |
| performance-navigation | 3 PASS: một request document ban đầu, giữ HTTP 503, timeout navigation 20 giây và retry phục hồi, 390/820/1440 |
| deferred-home-performance | 18 PASS: không chờ AI, lazy single flight, lỗi/retry, private abort, auth và tương tác |
| private-performance-regression | 9 PASS: login thực, account riêng và cart persistence ở 3 viewport, Mongo audit fixture |
| signup-turnstile | PASS toàn script: CSRF, dummy Siteverify, OTP sai/hết hạn/resend, đăng ký PHP thật, survey, script/timeout recovery; full registration desktop, widget mobile 390/320, form 820 được bộ private kiểm tra |
| home_public_snapshot | 3 PASS: Redis HIT không đọc Mongo, flash boundary, background refresh publish |
| redis_public_cache | 17 PASS: producer forbidden on HIT, 5 concurrent build once, SWR/CAS/invalidation, checkout authoritative |
| public_discovery_cache | 3 PASS: HIT không search/count, tách key, invalidation |
| redis_read_outage / stock_cache_invalidation | 1 / 3 PASS; giả lập refused socket, không dừng Redis chung |
| ProductReviewReadModel | 26 PASS, 0 FAIL |
| CheckoutCore | 6 PASS, 0 FAIL |
| Các bộ khác đã chạy trong đợt | HomeCacheRefresh 8, HomeDiscovery 19, HomeRotation 13, AccountAccess 57 assertions, SignupTurnstile 37 checks; live logic/audience, race guard và personalization contract PASS |
| Flask public cache | 8 hàm test PASS qua direct assertion harness (container thiếu pytest), gồm HIT không khởi tạo AI pipeline |
| PHP/JS syntax, scoped git diff --check | PASS; cảnh báo CRLF riêng không phải syntax error |

Fixture đăng ký đã down sau test, mail/OTP chỉ đi spool test, không ghi tài khoản Atlas. Checkout end-to-end trả tiền thật, OAuth provider thật, LLM trả phí, wishlist/review mutation trên production: **NOT RUN**. Health AI internal HTTP 200 khoảng 17,45 ms; chat input rỗng trả 400 đúng contract, không đồng nghĩa đo tốc độ LLM.

## File thay đổi trong đợt này

- Backend: `backend/app/controllers/HomeController.php`; `backend/app/models/SanPham.php`, `DanhGia.php`, `PhienLive.php`.
- Views: `frontend/views/auth_entry.php`, `home.php`, `layouts/header.php`, `layouts/footer.php`.
- Loading: `frontend/public/assets/js/loading-ui.js`, `loading-shell-worker.js`; `assets/css/loading-ui.css`; `assets/loading/syna.html`, `shell.html`; `sw.js`, `backend/sw.js`, `frontend/public/sw.js` (version đồng bộ).
- Secondary/frontend: `frontend/public/assets/js/home-graph-deferred.js`, `home-graph.js`, `home-carousel.js`, `syna-mascot.js`; `assets/css/style.css`, `storefront-fonts.css`; `assets/fonts/` gồm license; 10 `*-storefront-v1.webp`.
- Công cụ: `scripts/optimize-storefront-mascot.py`; `backend/scripts/ensure_storefront_read_indexes.php`.
- Test: `backend/tests/{catalog_query_audit,mongo_transport_audit,filesystem_latency_audit,card_tag_projection_test,category_card_batch_test,live_home_projection_test,home_public_snapshot_test}.php`; `unit/ProductReviewReadModelTest.php`.
- Browser audit/test: `e2e/{comprehensive-performance-audit,production-devtools-audit,deferred-home-performance.playwright,private-performance-regression.playwright,performance-loading.playwright,loading-recovery.playwright}.cjs`.
- Giữ các module prefetch/home-preview/SWR và CacheService/Flask cache đã có từ đợt trước; không tuyên bố tất cả diff dirty có sẵn là thay đổi mới.

## Những điểm còn chậm

Cold home và Routine vẫn tốn nhiều round-trip/payload Atlas: profile cold hiện 29 Mongo commands, khoảng 17,37 giây CLI; warm home còn live fresh và tags theo tập card. Browser final cold home 11,90 giây, Routine 9,78 giây. Cần lượt tối ưu tiếp riêng các card pools/flash hydrate/routine và đo lại bằng baseline cold có kiểm soát; không kéo TTL giao dịch để che lỗi.

Có thể cải thiện local bootstrap thêm bằng vendor nằm trên Docker volume native, nhưng chưa đổi cấu trúc volume/khởi tạo dữ liệu chỉ dựa trên probe metadata. Production cần đọc log/FPM/container/metrics và xác minh đúng image mới trước khi kết luận phần server. Những việc này không được đánh dấu PASS.

