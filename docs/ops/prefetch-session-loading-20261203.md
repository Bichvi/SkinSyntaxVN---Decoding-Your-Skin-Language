# Prefetch theo phiên và loading có điều kiện — 03/12/2026

Phạm vi: nhánh dev, baseline 5b57b4e; giữ các thay đổi có sẵn. Không deploy/push/main, không sửa bản ghi Atlas. Không thêm Redis, dependency hoặc dịch vụ trả phí.

## Chẩn đoán

- product-prefetch.js có guard thoát khi marker.privateScope tồn tại hoặc prefetch=off; footer gán off cho mọi tài khoản đã đăng nhập. Hover không được gọi ở luồng này.
- Worker chỉ nhận X-SS-Public-Page; header không cho phép snapshot khi có user/giỏ/hồ sơ da. Chỉ bật lại hover mà không sửa hợp đồng response/worker sẽ tải trước nhưng vẫn không dùng được khi click.
- Đăng ký worker đợi window.load: ảnh/chat/tài nguyên ngoài có thể làm lần hover đầu chưa có worker. Đổi sang đăng ký ngay khi footer được parse; nếu hover đã đủ 2,2 giây trước khi worker claim, chỉ tiếp tục đúng card đó khi worker sẵn sàng. Pointerleave vẫn hủy; touch không chờ worker.
- Live card chỉ bắt hover tên, không phủ ảnh/card. Intent resolver giờ chọn card trước rồi mới fallback anchor.
- UI và worker có deadline document riêng 20 giây. Server chậm có thể bị ngắt/báo timeout trong khi vẫn xử lý; thống nhất document 45 giây, giữ timeout API theo từng request. Đây là hạn tối đa, không phải delay tối thiểu.

## Sửa thật trên source

COMBINE: giữ Redis, browser snapshot, single flight, SWR và view activation hiện có, mở rộng RAM snapshot cho storefront có phiên.

- Hover/focus 2.200 ms rồi mới gọi; giới hạn 3 speculative products, weak network/Save-Data/thiết bị yếu không prefetch. Hai giây hai là lúc bắt đầu request, không bảo đảm payload server đã xong đúng mốc đó.
- Click sau khi payload sẵn: phát lại HTML đã tải. Click trong khi còn tải: tham gia cùng request; không bắt đợi một animation khác và không tạo foreground request thứ hai.
- Server phát opaque scope qua X-SS-Tab-Page cho allowlist storefront thuần GET. Header phụ thuộc session, danh tính, vai trò và auth version; không phải token đăng nhập.
- Worker chỉ chấp nhận HTML riêng khi scope response khớp scope của tab. HTML ở RAM, TTL fresh 30/hard 120 giây, không ghi Cache Storage/localStorage/Redis.
- Trước khi phát lại snapshot riêng, gọi storefront_context **sau AccountAccess guard**. Sai phiên, account không hợp lệ hoặc không kiểm tra được thì bỏ snapshot và đi request có thẩm quyền. Không dùng hash client để quyết định phân quyền.
- POST/login/logout xóa snapshot; client generation chống kết quả prefetch cũ khôi phục/xóa entry mới. Một lần view activation được giữ bằng beacon hiện có.
- Snapshot homepage riêng được nhận ngay từ phản hồi navigation hợp lệ đầu tiên, trước khi footer announce. Epoch được chụp trước network request; phản hồi navigation về muộn sau mutation không được khôi phục cache cũ.
- Không snapshot dashboard admin, tài khoản, giỏ, đơn, checkout, OTP/auth. Admin khi xem storefront được prefetch theo phiên riêng, dashboard giữ kiểm tra quyền/data hiện tại.
- Cache revision chưa có hoặc Redis lỗi: nội dung cache dùng cho display trong TTL, background refresh riêng; không chặn việc hiển thị. Giá/tồn kho checkout vẫn từ nguồn chính xác.
- Loader chỉ xuất hiện sau 250 ms khi navigation/request còn chờ; không hiện bắt buộc khi có cache, không có minimum display time, không trì hoãn fetch. Timeout/lỗi không tự reload thành vòng chờ mới. Các URL asset/worker version được tăng đồng bộ để browser đang dùng code cũ tự cập nhật.

## Kiểm tra trên localhost thật

Lệnh: node e2e/home-prefetch-live-audit.cjs. Chrome 1440px, localhost:8080, phiên guest sạch, native connection policy; chặn POST/beacon để không ghi lượt xem Atlas. Test tìm SKU 506 trên home, nếu không có thì chọn card thực đang có; lượt đo chọn **SKU 797**, không chèn card giả.

| Chỉ số | Giá trị |
|---|---:|
| Trang chủ đến DOM sẵn | 12.429 ms |
| Detail TTFB từ prefetch | 13,8 ms |
| Click đến title sẵn | 1.638 ms |
| Loader trang cũ từng hiện lúc chuyển | false |
| Loader trang chi tiết hiện khi sẵn | false |

Artifact: output/playwright/session-prefetch/actual-localhost.json và actual-localhost-product.png.

Đọc trước riêng SKU **506** bằng Purpose: prefetch tại localhost:8080 trả **HTTP 200, TTFB 1,102199 giây**. Đây là phép đo HTTP, không phải test hover UI của chính SKU 506.

Không gọi TTFB 14 ms là render tức thì: chi phí parse/render vẫn có. Trang chủ lần đầu/cache nguội còn chậm; prefetch không xóa được thời gian tạo HTML đầu tiên. Chưa đo production sau sửa vì không deploy.

## Kiểm thử phiên, cache, loading

Môi trường phiên: proxy HTTP tới PHP đang chạy trong commerce-audit-web, Mongo skinsyntax_commerce_audit; kiểm tra cứng DB_MODE, db name và host trước test. Dùng buyer fixture và staff fixture riêng is_test_account; staff đã được xóa khi xong. PWA/static dùng source dev có sẵn vì commerce fixture không mount entrypoint PWA. Không dùng tài khoản thật, không fake HTML sản phẩm.

| Lệnh / bộ kiểm tra | Kết quả |
|---|---|
| node e2e/session-prefetch.playwright.cjs | 36 PASS, 0 FAIL; customer/admin × 390/820/1440, 6 checks mỗi tổ hợp |
| node backend/tests/unit/product-prefetch-client.test.cjs | 2 PASS: hover chờ first worker; không hồi sinh entry cũ sau mutation |
| node backend/tests/unit/product-prefetch-private.test.cjs | 7 PASS: guard session, cách ly tab, đổi danh tính, POST clear, không lưu flash, first snapshot và late navigation |
| node backend/tests/unit/product-prefetch-race.test.cjs | 2 PASS: single flight và revision thay đổi |
| node e2e/product-cache-restoration.playwright.cjs | 33 PASS: guest hover/in-flight, stale/price/stock/hidden/TTL, back home, touch, animation/reduced-motion |
| node e2e/performance-loading.playwright.cjs | 24 PASS, 6 cấu hình fast/Slow 4G; fetch không chờ loader, lỗi/timeout kết thúc |
| node e2e/cache-scope.playwright.cjs | 4 PASS: tab isolation, POST clear, cart/routine network |
| node e2e/product-cache-slow4g.playwright.cjs | 3 PASS: không speculative prefetch/animation sớm ở 390/820/1440 |
| node e2e/performance-navigation.playwright.cjs | 3 PASS: HTTP 503, 45 giây document timeout, retry phục hồi, không duplicate initial document |
| redis_public_cache_test.php | 17 PASS trên Redis hiện có, HIT không gọi producer, stampede/CAS/invalidation |
| AccountAccessTest.php / CheckoutCoreTest.php | 57 assertions PASS / 6 PASS |
| PHP lint / node --check / git diff --check | PASS; cảnh báo line endings không phải lỗi syntax |

Fixture không có RedisLite revision nên có **một background refresh** sau private HIT; phép đo phân biệt rõ nó với foreground navigation. Cache phát HTML trước, không chờ refresh. Không nhận background refresh là request click trùng.

Private fixture click đến title sẵn ở lượt cuối: customer/admin 435/479 ms (390px), 554/367 ms (820px), 486/400 ms (1440px); 0 foreground request sản phẩm mới sau prefetch. Đây là lab fixture measurements, không thay cho benchmark production. Đã xác nhận staff fixture còn 0 record sau cleanup.

## File thay đổi

- backend/app/services/StorefrontLoadingShell.php — scope/context endpoint sau auth guard và nhả session lock cho speculative read.
- frontend/views/layouts/header.php, footer.php — response contract, bật theo phiên, đăng ký worker sớm.
- frontend/public/assets/js/product-prefetch.js, product-prefetch-worker.js — intent, RAM scope, guard replay, single flight và invalidation.
- frontend/public/assets/js/storefront-swr-contract.js, home-preview-worker.js, loading-ui.js, loading-shell.js — deadline document chung, API deadline độc lập.
- frontend/public/assets/js/loading-shell-worker.js, assets/loading/shell.html — version assets; sw.js, backend/sw.js, frontend/public/sw.js — version worker đồng bộ.
- backend/tests/prefetch_session_fixture.php; unit/product-prefetch-client.test.cjs, product-prefetch-private.test.cjs.
- e2e/session-prefetch.playwright.cjs, home-prefetch-live-audit.cjs; cập nhật performance-navigation.playwright.cjs cho deadline thực tế.
- docs/ops/prefetch-session-loading-plan-20261203.md và báo cáo này.

GitNexus: index chậm 5 commit; chitiet LOW/lower bound, JS worker và loading methods UNKNOWN. Đã kiểm tra thủ công các consumer/3 entrypoint/3 SW; không coi UNKNOWN là unused. Không commit nên không chạy detect-changes thay cho kiểm chứng browser.

Các lỗi test đã tách riêng: commerce fixture PWA 404 (proxy dùng PWA dev thật); home fixture có card recommendation không tồn tại trong DB audit (chọn SKU fixture 990001 có thật); không tính các lần đó là bug production. Bài test ban đầu đã tái hiện prefetch bị tắt khi đăng nhập. Không thay nguồn recommendation/Atlas trong đợt này.
