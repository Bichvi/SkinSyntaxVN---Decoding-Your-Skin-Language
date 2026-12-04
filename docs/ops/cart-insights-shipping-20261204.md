# Giỏ hàng: cảnh báo hoạt chất, loading và phí giao hàng

## Phạm vi và trạng thái ban đầu

- Nhánh `dev`, HEAD ban đầu `acbee35`; workspace có nhiều sửa đổi sẵn ở chat, label scan, tài liệu và nghiên cứu. Giữ nguyên các sửa đổi đó.
- Đây là bản sửa sau tích hợp, không thực hiện merge mới, commit, push, deploy hoặc migration.
- Đối chiếu `origin/syna` đang có tại local. JS phân tích giỏ, partial cảnh báo và `CartInsights` vẫn có đầy đủ; không có bằng chứng chúng bị bỏ khi merge.
- Lịch sử `5b68e98` thay phí giỏ hàng từ miễn phí khi đạt 700.000đ sang 30.000đ cố định để theo cách tính thanh toán lúc đó.

## Nguyên nhân đã tái hiện

1. Môi trường localhost tắt `SEARCH_FALLBACK_ENABLED=0`. `SanPhamController::cartInsights()` dùng `SearchRecommendClient::fromEnv()`, nên bị tắt cùng tìm kiếm dù giỏ có cờ riêng. Thử với sản phẩm `1624` và `299` nhận HTTP 204 trong 24–26ms, không có cảnh báo.
2. JS cũ ẩn toàn bộ khối khi API lỗi/rỗng và không hiện loading. Người dùng không phân biệt được chưa có cảnh báo với chưa kiểm tra được.
3. Phí vận chuyển ở giỏ, thanh toán, bản nháp và xác nhận đơn qua Syna có các giá trị viết riêng.

## Quyết định và tiêu chí hoàn thành

| Quyết định | Bằng chứng / thay đổi |
| --- | --- |
| KEEP CURRENT | Giữ luật hoạt chất, cách escape tên sản phẩm/lời khuyên, partial, API HTML 200/204, rate limit và quyền thanh toán. |
| COMBINE | Client giỏ dùng `forIndependentFeatureFromEnv()` có sẵn; vẫn tuân theo `CART_INSIGHTS_ENABLED`. Không bật lại tìm kiếm. |
| ADD FEATURE | Loading có spinner, skeleton và `aria-busy`; giảm chuyển động; retry tự động một lần với lỗi tạm thời, nút thử lại bằng bàn phím; không chặn thanh toán. |
| COMBINE | Thêm header `X-Cart-Insights-State` phân biệt `disabled`, `empty`, `complete`, `unavailable`, giữ status và body tương thích. |
| COMBINE | Hủy / bỏ phản hồi cũ ngay khi giỏ thay đổi; cập nhật hàng, tổng tiền, số lượng header và cảnh báo sau AJAX hoặc quay lại trang có bfcache; giữ checkbox đã bỏ chọn. |
| USE SYNA + COMBINE | Người dùng giao lựa chọn chính sách phù hợp. Khôi phục ngưỡng 700.000đ và phí dưới ngưỡng 30.000đ; gom vào `ShippingPolicy`, áp dụng giỏ, thanh toán web, payload tạo đơn và luồng đặt đơn qua Syna. |

Ngưỡng dùng tổng tiền sản phẩm **được chọn**, sau giá ưu đãi sản phẩm và trước voucher/điểm. Không tính phí cho giỏ hoặc tổng tiền rỗng. Đơn đã lưu không bị sửa. Bản nháp Syna có phí cũ được thay bằng bản nháp có tổng mới và yêu cầu người dùng xác nhận lại.

Đồng bộ mô tả phí tại thanh toán và `support.json` (version `2026-12-04-shipping-v3`) để Syna / Trung tâm trợ giúp không tiếp tục mô tả phí cố định.

## File chính

- `backend/app/controllers/SanPhamController.php`: client độc lập và trạng thái phân tích.
- `frontend/public/assets/js/cart-insights.js`, `frontend/public/assets/css/cart-insights.css`: loading, retry, AJAX và loại phản hồi cũ.
- `frontend/views/giohang.php`: chính sách phí và đồng bộ số lượng header.
- `backend/app/services/ShippingPolicy.php`: ngưỡng và phí dùng chung.
- `backend/app/controllers/HomeController.php`, `frontend/views/thanhtoan.php`: phí preview và tạo đơn web.
- `backend/app/services/ChatDraftService.php`, `ChatOrderConfirmService.php`: bản nháp và xác nhận đơn Syna.
- `backend/app/content/support.json`: mô tả chính sách vận chuyển.

## Kiểm chứng

### Giỏ hàng và loading

- `node e2e/cart-insights.playwright.cjs`: PASS trên Chromium, viewport 1440px và 390px, website localhost:8080.
- Dùng giỏ khách thử riêng và catalog thật: Paula's Choice AHA (`1624`) + Obagi Retinol 0,5% (`299`). Sau sửa, API trả 200 với cảnh báo `Glycolic Acid + Retinol + Salicylic Acid`.
- PASS: loading; checkout vẫn hoạt động khi chờ/lỗi; lỗi unavailable và một lần tự retry; thử lại bằng Enter; thêm/xóa AJAX không điều hướng trang; giữ checkbox; phản hồi cũ không ghi đè giỏ mới; reduced motion.
- Ảnh đã mở xem: `output/playwright/cart-insights/loading-1440.png`, `conflicts-390.png`. Bộ kiểm thử lưu cả loading, cảnh báo và lỗi ở hai kích thước.
- `php backend/tests/unit/CartInsightsIndependentClientTest.php`: PASS. Controller và client thật gọi HTTP fixture localhost, vẫn phát hiện xung đột khi search tắt; cờ riêng giỏ vẫn tắt được tính năng. Không dùng DB.
- `php backend/tests/unit/CartInsightsTest.php`: 48 PASS, 0 FAIL.

### Phí giao hàng và thanh toán

- E2E trên dùng sản phẩm `191` để tăng/giảm số lượng vượt ngưỡng; phí PHP render và JS đều khớp, bỏ chọn toàn bộ cho tổng 0 và vô hiệu nút thanh toán.
- `php backend/tests/unit/ShippingPolicyTest.php`: PASS các giá trị âm/rỗng, dưới, đúng và trên ngưỡng, gồm tổng 2.224.000đ trong ảnh người dùng.
- `php backend/tests/unit/CartCheckoutShippingTest.php`: PASS controller và view thanh toán web thật với fixture trong bộ nhớ; preview và payload tạo đơn khớp dưới/đúng/trên ngưỡng, kể cả dùng điểm. Không tạo đơn trong DB.
- `php backend/tests/unit/ChatDraftServiceTest.php`: 83 PASS, 0 FAIL; gồm ngưỡng trước voucher.
- `php backend/tests/unit/ChatOrderConfirmTest.php`: 50 PASS, 0 FAIL; gồm miễn phí khi tạo đơn và yêu cầu xác nhận lại bản nháp có phí cũ.
- `php backend/tests/unit/CheckoutCoreTest.php`: 6 PASS, 0 FAIL.
- `php backend/tests/unit/HoaDonVideoXuLoyaltyTest.php`: 5 PASS, 0 FAIL.
- `php backend/tests/unit/SupportContentTest.php`: 38 PASS, 0 FAIL.
- `php backend/tests/unit/SupportRankTest.php`: 56 PASS, 0 FAIL.

### Cú pháp, ảnh hưởng và giới hạn

- `php -l` với các PHP đã sửa, `node --check` cho JS và E2E, `git diff --check`: PASS.
- GitNexus impact trước sửa: cart controller LOW, các route thanh toán UNKNOWN do dynamic dispatch; đã đối chiếu route trong cả `backend/public/index.php` và `frontend/public/index.php`. Xác nhận đơn Syna CRITICAL (nhiều caller/luồng); đã báo trước khi sửa và chạy suite xác nhận/OTP/VNPAY. Chỉ đổi nguồn tính phí, không đổi quyền, OTP, giao thức cổng thanh toán hay schema.
- Chỉ mục ban đầu chậm 3 commit, đã chạy lại CLI `analyze --index-only` thành công. Công cụ cảnh báo giới hạn phân giải/trace một số luồng; không coi kết quả đồ thị là bằng chứng đầy đủ.
- Impeccable detector báo 2 cảnh báo border dày đã có sẵn ở khối conflict/overlap. Giữ giao diện cảnh báo hiện hữu theo ảnh tham chiếu, không mở rộng sang thiết kế lại.
- Không chạy một giao dịch thanh toán thật, không tạo đơn trên Atlas và không gọi cổng thanh toán bên ngoài. Checkout web / tạo đơn được kiểm tra bằng fixture, còn giỏ được chạy qua HTTP và trình duyệt thật.
