# Technical audit: luồng mua hàng và đánh giá khách hàng

> Dự án: SkinSyntaxVN  
> Phạm vi: audit tĩnh source code; không sửa mã nguồn, migration, database hoặc dữ liệu  
> Nhánh/commit được kiểm tra: `dev` / `2e578cde939cdfed408c7ab8fd9fcf198fd69cd7`  
> Ngày audit: 2026-11-29  
> Trạng thái: **tạm dừng trước triển khai, cần phản biện và xác nhận các câu hỏi ở mục 12**

## 1. Phương pháp, phạm vi và giới hạn bằng chứng

Audit này đọc trực tiếp entry point, controller, model, service, view, JavaScript, cấu hình mẫu, migration/script dữ liệu và test liên quan. Không đăng nhập, không đặt hàng, không gửi email, không chạy script seed/migration và không kết nối MongoDB runtime.

Ba mức bằng chứng được dùng trong tài liệu:

- **VERIFIED-CODE**: đã xác minh từ mã nguồn tại commit nêu trên.
- **HISTORICAL**: chỉ thấy trong backup, SQL cũ, script import/migration; không được coi là trạng thái database runtime.
- **UNVERIFIED-RUNTIME**: cần môi trường local/staging an toàn để kiểm tra. Không được suy diễn thành production.

Giới hạn quan trọng:

- `.env.example` cho phép `DB_MODE=atlas`, còn `backend/app/config/db.php` ưu tiên cấu hình môi trường/Atlas nếu không chỉ định local rõ ràng. Vì chưa xác nhận `.env` hiện tại trỏ vào đâu, audit không mở kết nối database. Do đó số lượng collection/document, index thực tế, tài khoản test thực tế và dữ liệu đơn hàng hiện có là **UNVERIFIED-RUNTIME**.
- GitNexus có cấu hình trong repository nhưng lệnh truy vấn index không trả kết quả và bị treo trong phiên audit. Call graph ở mục 9 được dựng bằng tìm kiếm symbol/route và đọc code tĩnh; cần chạy lại GitNexus trước khi triển khai.
- Working tree ban đầu sạch theo `git status --short --branch`; Git cảnh báo không đọc được hai thư mục cache `.pytest_cache`. Không có thay đổi tracked/untracked nào được Git báo ngoài giới hạn quyền này.
- Hai sơ đồ trong tài liệu là Mermaid nhúng trực tiếp để báo cáo tự chứa trong đúng một file; chúng mô tả code hiện tại và đề xuất có nhãn riêng, không khẳng định schema runtime chưa kiểm tra.

## 2. Kết luận điều hành

Luồng web hiện đã có phần lớn nền tảng: danh mục/PDP, giỏ hàng session đồng bộ tài khoản, checkout, COD/VNPAY/chuyển khoản QR, đơn hàng, tồn kho, wishlist theo tài khoản, review sau mua, moderation và phản hồi review. Tuy nhiên chưa nên triển khai mở rộng ngay vì còn các vấn đề kiến trúc và toàn vẹn dữ liệu sau:

1. Product variant chưa có mô hình chuẩn. Mỗi document `san_pham` đang là một mặt hàng bán được; một số field nhóm chỉ được đọc tùy chọn và discovery còn suy luận cùng dòng từ tên.
2. Rating ngoài từ Hasaki đang nằm chung trên product với review nội bộ; breakdown sao hiện được ước lượng từ trung bình/tổng số thay vì dữ liệu từng review. PDP còn có fallback hiển thị `4.9` và `128`, tạo số liệu không có bằng chứng.
3. “Đã giao” không phải trạng thái riêng. Quyền review dựa trên `completed`, trạng thái này hiện do admin/staff chuyển thủ công; chưa có bằng chứng giao vận/webhook xác nhận giao thành công.
4. Tạo đơn và trừ tồn kho là nhiều thao tác MongoDB không nằm trong transaction. Kiểm tra rồi cập nhật tồn kho không dùng conditional atomic decrement, nên có rủi ro oversell và partial write.
5. Wishlist/review có tạo index lazily trong request. Nhiều POST thuộc luồng khách hàng chưa có CSRF nhất quán.
6. Upload ảnh review/product chỉ kiểm tra extension, thiếu MIME thực, dung lượng, kích thước, re-encode và cơ chế dọn file mồ côi.
7. Mobile BFF có catalog/favorite/cart/order list nhưng chưa có checkout/place-order/review, nên “toàn bộ luồng” chưa đồng nhất web/mobile.
8. PDP `frontend/views/chitiet.php` là file lớn, ghép UI, CSS và JS; thay đổi sticky header/gallery/review dễ tác động tới video reward, SYNA và recommendation cùng trang.

Khuyến nghị: triển khai theo hướng **additive và tương thích ngược**, giữ `ma_san_pham` là SKU/ID bán hàng, thêm Product Group như lớp hiển thị/quản trị, tách provenance rating, harden order/review trước khi đổi UI. Không đổi contract đầu vào của recommendation/routine/similar/search/SYNA/livestream/video reward trong các phase đầu.

## 3. A — Kiến trúc, môi trường và dữ liệu hiện tại

### 3.1 Kiến trúc và entry point

| Thành phần | Hiện trạng thực tế | Bằng chứng |
|---|---|---|
| Web entry/router | Front controller PHP, route bằng `?r=...`; vừa render MVC vừa đóng vai trò BFF | `index.php` |
| Controller | Controller nghiệp vụ trong `backend/app/controllers` | `SanPhamController`, `HomeController`, `FavoriteController`, `QuanTriController`, `MobileApiController` |
| Model/data access | Model truy cập Mongo collection trực tiếp; không có repository layer thống nhất | `backend/app/models/SanPham.php`, `HoaDon.php`, `DanhGia.php`, `ProductFavorite.php` |
| Service | Service dùng cho checkout, cart bridge, cache/event, payment, reward và AI | `backend/app/services/CheckoutCore.php`, `CustomerCartStore.php`, `AccountCartBridge.php`, `CatalogEvents.php` |
| View | PHP server-rendered trong `frontend/views`; asset trong `frontend/public/assets` | `frontend/views/chitiet.php`, `giohang.php`, `thanhtoan.php`, `favorite.php` |
| Mobile | Expo/React Native gọi một BFF route `mobile_api&action=...` | `mobile/package.json`, `backend/app/controllers/MobileApiController.php` |
| Database | MongoDB qua `MongoDatabaseCompat`/`MongoCollectionGuard`; Redis/Valkey cho cache/event | `backend/app/config/db.php`, `backend/app/services/RedisLite.php` |

Không thấy ORM hay repository abstraction cho domain mua hàng. Đây không phải lỗi tự thân, nhưng mọi migration phải xét toàn bộ model/controller đang truy cập collection trực tiếp.

### 3.2 Authentication, session và phân quyền

- `index.php` khởi tạo session; `frontend/views/helpers.php` cung cấp `is_logged_in()`, `current_user()` và `current_role()`.
- `AuthController::loginCustomerSession()` gọi regenerate session ID và ghi role `khach_hang`. Đăng nhập nhân viên/admin cũng regenerate session và ánh xạ role.
- `QuanTriController::requireRole()` và `AdminController::checkAdmin()` là guard chính cho quản trị.
- Checkout yêu cầu đăng nhập và chặn role admin/staff mua hàng trong `HomeController`.
- CSRF không nhất quán: avatar/admin AI có guard, cart clear có token; `favorite_toggle` và một số POST khách hàng không thấy kiểm tra token tại controller/route. Cần inventory toàn bộ state-changing route trước implementation.

### 3.3 Collection và quan hệ logic

MongoDB không có khóa ngoại vật lý trong code runtime. Quan hệ được giữ bằng ID và query ứng dụng:

- `san_pham.ma_san_pham`: ID/SKU bán hàng thực tế, được controller/model chấp nhận dưới dạng string/int; một số đường đọc hỗ trợ Mongo `_id`.
- `hoa_don.ma_hoa_don` → `chi_tiet_hoa_don.ma_hoa_don`.
- `hoa_don.ma_kh` → khách hàng/tài khoản; code có cả identity legacy và mới, cần xác minh collection runtime.
- `chi_tiet_hoa_don.ma_san_pham` → `san_pham.ma_san_pham`.
- `danh_gia_san_pham.ma_hoa_don`, `ma_chi_tiet_hoa_don`, `ma_san_pham`, `ma_khach_hang` tạo quan hệ xác minh mua hàng.
- `product_favorites.account_key`, `product_id` liên kết tài khoản và sản phẩm.
- `customer_carts.account_key` chứa items theo product ID.

Các file SQL/backup dưới `database/` là **HISTORICAL**, không phải bằng chứng database Mongo runtime. `database/migrate_phase3_transactional.py` là script migration có dry-run mặc định nhưng có khả năng ghi/xóa target khi bật flag; audit không chạy.

### 3.4 Migration và index

- Không có framework migration Mongo versioned thống nhất. Có các script Python/PHP riêng lẻ trong `database/` và nhiều model tạo index lazily trong request.
- `ProductFavorite` tạo unique index `(account_key, product_id)` và index `saved_at`.
- `DanhGia::addReview()` tạo index unique cho order item/review trong lúc ghi review.
- Migration identity/transactional hiện có cho một số phase, nhưng không đủ để coi schema mới đã triển khai ở runtime.

Khuyến nghị bắt buộc trước implementation: đưa index/schema change vào migration idempotent, dry-run được, có preflight/validation/rollback; không tạo index trong request path.

## 4. B — Product Group / Product Variants

### 4.1 Hiện trạng

- `san_pham` là collection mặt hàng bán được. `SanPham::normalizeAdminPayload()` quản lý `ma_san_pham`, tên, thương hiệu, danh mục, giá, `dung_tich`, loại da, mô tả, thành phần, HDSD, ảnh và trạng thái.
- Không thấy field quản trị chuẩn cho màu, size, combo, variant dimension, group ID hay parent ID trong form/model admin.
- Stock nằm trên từng product: `so_luong_ton_kho`, `trang_thai_kho`. Một số code fallback tồn kho `300` khi field thiếu; đây là rủi ro vì biến dữ liệu thiếu thành tồn kho giả.
- Import Hasaki (`database/import_mongodb.py`) ánh xạ SKU vào `ma_san_pham`, có `dung_tich`, rating/count và ảnh. Spider lấy “Mã sản phẩm” từ nguồn trong `spiders/skinSyntaxVN/cao_hasaki_final.py`.
- Ảnh nhiều tấm được lưu trong chuỗi `link_hinh_anh`, phân cách bằng `" | "`; helper/view tách chuỗi. Upload admin thường ghi một filename, có nguy cơ làm mất gallery nguồn ngoài khi update.
- `SanPham::deduplicateProductVariants()` đọc tùy chọn `parent_product_id`, `product_group`, `ma_dong_san_pham`, `dong_san_pham`; nếu không có thì bỏ token dung tích/tone/size khỏi tên để dedupe discovery. Đây là heuristic hiển thị, không phải ràng buộc product group.
- `SanPhamController::chitiet()` nhận `id` từ query, dùng `SanPham::find($id, true)`; model tìm qua `ma_san_pham`, `id`, `_id`.
- Web cart dùng `$_SESSION['gio_hang'][product_id] = quantity`; `AccountCartBridge` đồng bộ vào `customer_carts`. Mobile dùng cùng product ID trong `CustomerCartStore`.

### 4.2 Trả lời quyết định kiến trúc

**Có thể triển khai Product Group mà không phá cấu trúc hiện tại**, nếu giữ mỗi document `san_pham` là một SKU bán được và giữ nguyên `ma_san_pham` cho cart, order detail, stock, review và các module AI/search. Không nên biến group thành sản phẩm mua trực tiếp.

Phương án khuyến nghị:

- Tạo collection mới `product_groups` cho nội dung dùng chung, nhãn nhóm, gallery chung/tùy chọn và định nghĩa variant dimensions.
- Thêm field additive vào `san_pham`: `product_group_id`, `variant_attributes` (ví dụ `volume`, `color`, `size`, `pack`) và tùy chọn `variant_sort_order`.
- Product không có `product_group_id` được coi là group một SKU. Reader tương thích ngược không yêu cầu backfill toàn bộ ngay.
- Order detail phải snapshot tên SKU, giá và `variant_attributes` lúc mua; không dựng lịch sử từ product hiện tại.
- Backfill nhóm phải có file mapping được review thủ công. Không dùng regex tên sản phẩm làm nguồn sự thật duy nhất.

Không khuyến nghị chỉ tận dụng các field tùy chọn hiện có vì chúng không có schema/canonical semantics và admin không quản lý được nội dung dùng chung. Cũng không khuyến nghị gộp nhiều SKU thành một document vì sẽ phá cart/order/stock/recommendation contract.

## 5. C — Wishlist

### 5.1 Chức năng đã có

- Collection production code: `product_favorites`; model `backend/app/models/ProductFavorite.php`.
- API web: `POST ?r=favorite_toggle`; danh sách `GET ?r=favorite_list`/`?r=yeu_thich`; controller `FavoriteController`.
- Mobile BFF: `favorites.list`, `favorites.set` trong `MobileApiController`.
- Đồng bộ theo `account_key`: ưu tiên email lowercase, fallback user ID. Unique index ngăn trùng `(account_key, product_id)`.
- Trang sử dụng: `frontend/views/favorite.php`, product cards/PDP và `frontend/public/assets/js/favorites.js`.

### 5.2 Thiếu/chưa hoàn chỉnh

- Guest không có wishlist local; JavaScript yêu cầu đăng nhập. Không có merge guest → account sau login.
- Web toggle là POST JSON nhưng chưa thấy CSRF validation.
- Index được tạo trong request/model thay vì migration.
- Có tên collection legacy xuất hiện trong test/artifact (`yeu_thich`, `san_pham_yeu_thich`), nhưng code hiện hành dùng `product_favorites`; runtime có dữ liệu legacy hay không là **UNVERIFIED-RUNTIME**.

Khuyến nghị không tạo bảng/collection wishlist mới. Tận dụng `product_favorites`, chuẩn hóa identity và thêm CSRF/migration index. Guest wishlist chỉ thêm nếu người dùng xác nhận yêu cầu; có thể lưu localStorage và merge idempotent khi login.

## 6. D — Review, rating và provenance dữ liệu

### 6.1 Hiện trạng review nội bộ

- `DanhGia` đọc cả `danh_gia_san_pham` (mới) và `danh_gia` (legacy), gắn `_source` để phân biệt.
- Review mới lưu: `ma_danh_gia`, `ma_san_pham`, `ma_khach_hang`, tên, `ma_hoa_don`, `ma_chi_tiet_hoa_don`, số sao, nội dung, mảng `hinh_anh`, thời gian, `da_mua_hang=true`, reply và trạng thái hiển thị.
- Route gửi review: `guidanhgia`/`danhgia_sanpham` → `QuanTriController::customerReviewSave()`; lấy review qua render PDP/model. Không thấy customer API chỉnh sửa review.
- Quyền review: `DanhGia::completedPurchasesForProduct()` tìm order của khách có normalized status `completed`, đối chiếu order detail và ngăn một order item review nhiều lần bằng unique index.
- Không có collection ảnh review riêng; path ảnh nhúng trong document review.
- Admin có list, approve/hide/delete/reply review trong `QuanTriController`/`QuanTri`.

### 6.2 Rating ngoài Hasaki và lỗi trộn nguồn

- Spider lấy aggregate rating/count và một số review text từ Hasaki. Importer ghi `diem_danh_gia` và `so_luong_danh_gia` vào `san_pham`, nhưng không import review text thành `danh_gia_san_pham`. Vì vậy hiện có aggregate nguồn ngoài, không có review chi tiết nguồn ngoài được render như review nội bộ.
- `DanhGia::getReviewStats()` lấy aggregate product, ước lượng phân bố 1–5 sao từ average/count rồi cộng review nội bộ/legacy. Phân bố này không phải dữ liệu thật.
- PDP dùng fallback `$p['diem_danh_gia'] ?? 4.9` và `$p['so_luong_danh_gia'] ?? 128`. Hai giá trị phải được loại bỏ trong phase sửa rating; nếu thiếu dữ liệu phải hiển thị “Chưa có đánh giá”.
- `QuanTri::hydrateReviewForStaff()` tìm order detail gần nhất theo product rồi mới tìm order của customer, thay vì dùng `ma_hoa_don`/`ma_chi_tiet_hoa_don` đã snapshot trên review. Bộ lọc/trạng thái đơn trong admin có thể sai khi khách mua cùng SKU nhiều lần.

### 6.3 Mô hình tách nguồn đề xuất

Không tạo rating tổng hợp giả. Đề xuất tách rõ:

1. **Rating nguồn ngoài**: collection `external_product_metrics` với `(product_id, source)`, `rating_average`, `rating_count`, `source_url`, `collected_at`, `import_run_id`. Hoặc subdocument có provenance tương đương; collection riêng dễ audit/history hơn.
2. **Review nội bộ**: chỉ tính từ review public trong `danh_gia_san_pham`; average/count và star distribution được aggregate từ document thật.
3. **Demo/test**: document có `data_class=test`, `is_test_data=true`, `test_run_id`; query public/admin metric mặc định loại trừ. Không dùng email/tên để suy đoán dữ liệu test.

PDP nên hiển thị hai khối/nhãn: “Đánh giá từ khách SkinSyntaxVN” và “Điểm tham khảo từ Hasaki (thời điểm …)”. Không cộng hai nguồn thành một headline ở phase đầu. Nếu sau này cần blended score, phải có policy và công thức được duyệt, vẫn hiển thị provenance/count từng nguồn.

## 7. E — Đơn hàng, verified purchase và dữ liệu test

### 7.1 Luồng đơn hàng hiện tại

- Cart/checkout: `HomeController`, `CheckoutCore`, `frontend/views/giohang.php`, `frontend/views/thanhtoan.php`.
- `checkout_items` trong session giới hạn các item thanh toán; preview đọc lại product/giá/tồn kho.
- Payment method thấy trong code: COD, VNPAY, bank transfer QR; còn voucher/điểm thưởng/live offer/flash sale tham gia tính giá.
- `HoaDon::taoDonHang()` trừ tồn kho, insert `hoa_don`, rồi insert `chi_tiet_hoa_don`; lỗi sẽ cố hoàn kho nhưng không có Mongo transaction bao trùm toàn bộ.
- Trạng thái normalized: `pending`, `confirmed`, `shipping`, `completed`, `cancelled`. Không có `delivered` độc lập; “Hoàn thành” được xem như đã giao và mở quyền review.
- Admin/staff cập nhật trạng thái qua `QuanTri::updateOrderStatus()`. COD khi completed được đánh dấu paid. Online order không được đi tiếp nếu chưa paid.
- Hủy đơn gọi hoàn tồn kho; admin path có khả năng override cancelled, cần khóa transition vì đảo trạng thái sau khi đã hoàn kho có thể sai tồn/kế toán.

### 7.2 Rủi ro toàn vẹn

- `reserveStockForItems()` đọc số tồn rồi update; không thấy filter `stock >= quantity` kèm `$inc` nguyên tử. Hai checkout đồng thời có thể cùng vượt kiểm tra.
- Sinh mã kiểu max + 1 có race condition.
- Order, detail, voucher, points, stock và payment state không cùng transaction/idempotency boundary.
- Fallback tồn kho 300 che giấu dữ liệu thiếu.
- “Đã giao” là thao tác nội bộ, chưa có shipment/carrier proof. Verified purchase hiện đúng với rule code nhưng chưa đủ mạnh về bằng chứng giao thực tế.

### 7.3 Tài khoản và đơn test

- `scripts/e2e/seed_test_accounts.php` tạo idempotent hai account từ biến `.env`, bắt buộc domain `@skinsyntax.test` và gắn `is_test_account=true`; script remove chỉ xóa account có cờ. Không chạy trong audit.
- `database/seed_demo_user.js` là seed legacy và chứa credential demo hard-coded; không nên tái sử dụng.
- `backend/scripts/seed_pb_fixture_accounts.php` tạo fixture dataset riêng và file secret; không phù hợp để chạy trên DB không xác định.

Môi trường test an toàn đề xuất: `DB_MODE=local` bắt buộc, database riêng (ví dụ `skinsyntax_shopping_audit`), Redis namespace riêng, mailer fake/capture, VNPAY sandbox hoặc fake gateway, feature flag tắt external side effects. Mọi account/order/review fixture có `is_test_data`, `test_run_id`, TTL/cleanup idempotent. Không chạy seed nếu URI/database name không qua allowlist local/staging.

## 8. F — Upload hình ảnh

### 8.1 Hiện trạng

- Product upload trong admin kiểm tra extension `jpg/jpeg/png/webp/gif`, sinh tên file và ghi vào upload directory. Không thấy `finfo`, `getimagesize`, size cap, pixel cap hoặc re-encode.
- `QuanTriController::handleReviewImageUploads()` cũng chủ yếu kiểm tra extension; không thấy giới hạn số file/dung lượng/MIME thực. PHP upload limit phục vụ module khác có thể lớn, không thể coi là policy review.
- Nếu upload thành công rồi insert review thất bại, file có thể mồ côi. Xóa review không thấy xóa media. Không thấy job orphan cleanup.
- Có dấu hiệu hai upload root (`backend/public/uploads/...` theo path controller và asset/view dưới `frontend/public/uploads/...`); cần xác minh deployment/nginx mapping trước khi đổi.
- Avatar upload có guard tốt hơn: CSRF, cap dung lượng, `finfo` + `getimagesize`, whitelist MIME và dimension. Có thể tái sử dụng nguyên tắc validation, không nhất thiết tái sử dụng nơi lưu binary.

### 8.2 Đề xuất

Tạo `ReviewMediaService` dùng chung cho web/API: CSRF/auth/ownership, tối đa N ảnh, whitelist JPEG/PNG/WebP, cap dung lượng và pixel, decode/re-encode để bỏ metadata/payload, tên ngẫu nhiên, storage không executable, metadata owner/review/test-run. Upload vào trạng thái staged; chỉ promote/link khi review insert thành công. Delete review phải soft-delete metadata và enqueue file cleanup; có orphan sweep theo tuổi. Các ngưỡng N/dung lượng cần người dùng xác nhận.

## 9. G — Trang chi tiết sản phẩm và H — module phải bảo vệ

### 9.1 PDP thực tế

| Khu vực | Hiện trạng | File/symbol chính |
|---|---|---|
| Thông tin mua hàng | Tên, rating, giá, chip, số lượng, CTA | `frontend/views/chitiet.php`, `SanPhamController::chitiet()` |
| Gallery | Parse ảnh phân cách `|`, thumbnails/arrows/auto-rotate | `chitiet.php`, `frontend/views/helpers.php` |
| Video nhận thưởng/SYNA | Modal/player, watch/reward flow cùng trang | `chitiet.php`, `ProductVideo*`, `VideoWatch*` |
| Quyền lợi | Benefit/chính sách mua hàng | `chitiet.php` |
| Nội dung | Tab mô tả, thông số, thành phần, HDSD | `chitiet.php`, fields `san_pham` |
| Review/Q&A | Summary, list/form ảnh, hỏi đáp | `chitiet.php`, `DanhGia`, `HoiDap`, `QuanTriController` |
| Similar/routine | Client assets và API recommendation | `similar-products.js`, `detail-recommendation-refresh.js`, route `similar_products`, `routine_recommendations` |
| Sticky product header | **Không thấy** sticky header sản phẩm; sticky tìm thấy thuộc header của video sheet | `chitiet.php` |
| Responsive/a11y | Có media query, label/focus; cần browser QA thực tế | `chitiet.php` |

`chitiet.php` chứa lượng lớn HTML/CSS/JS inline. Có dấu hiệu markup review đóng thẻ lặp gần vùng metadata review; cần xác minh bằng render/browser trước khi sửa. Gallery auto-rotate cần kiểm tra `prefers-reduced-motion` và thao tác bàn phím/touch trong phase UI.

### 9.2 Dependency/call graph bảo vệ

Các thay đổi product ID/field có blast radius lớn:

- `SanPham` → catalog/home/PDP/admin/mobile/search/recommendation.
- Product mutation → `CatalogEvents` → cache/search/graph consumers.
- PDP → similar products, routine recommendations, Association Rule recommender, video/reward, SYNA content.
- Checkout → cart bridge, stock, voucher, loyalty, live offer, flash sale, payment.
- `ma_san_pham` còn được dùng trong AI service, Chroma/Neo4j/import scripts và mobile.

Biện pháp bảo vệ:

- Không đổi nghĩa/kiểu `ma_san_pham`; Product Group chỉ bổ sung metadata/read model.
- Không sửa thuật toán/query/filter/input schema của Recommendation Engine, routine, similar, Smart Search, SYNA, livestream và video reward.
- Tách PDP component theo seam, giữ DOM hook/route/JSON contract của các module bảo vệ; dùng contract test và screenshot regression.
- Group update phát invalidation qua cơ chế hiện hữu chỉ sau khi xác minh consumer; phase đầu có thể invalidate PDP/catalog cache riêng, không phát event mới tới AI consumers.
- Feature flag theo capability: group selector, rating provenance, review upload, sticky header; rollback bằng tắt flag trước khi rollback migration additive.
- Trước mỗi implementation PR, khôi phục/chạy GitNexus index và impact analysis; audit này chưa có call graph động/đầy đủ từ GitNexus.

## 10. Sơ đồ quan hệ dữ liệu

Nét/collection “đề xuất” không khẳng định đã tồn tại. MongoDB giữ quan hệ logic, không có FK vật lý được xác minh.

```mermaid
erDiagram
    CUSTOMER ||--o{ ORDER : "ma_kh"
    ORDER ||--|{ ORDER_DETAIL : "ma_hoa_don"
    PRODUCT ||--o{ ORDER_DETAIL : "ma_san_pham (SKU)"
    CUSTOMER ||--o{ REVIEW : "ma_khach_hang"
    ORDER ||--o{ REVIEW : "ma_hoa_don"
    ORDER_DETAIL ||--o| REVIEW : "ma_chi_tiet_hoa_don"
    PRODUCT ||--o{ REVIEW : "ma_san_pham"
    CUSTOMER ||--o{ FAVORITE : "account_key"
    PRODUCT ||--o{ FAVORITE : "product_id"
    CUSTOMER ||--o| CUSTOMER_CART : "account_key"
    PRODUCT ||--o{ CUSTOMER_CART_ITEM : "product_id"

    PRODUCT_GROUP ||--o{ PRODUCT : "product_group_id (đề xuất)"
    PRODUCT ||--o{ EXTERNAL_PRODUCT_METRIC : "product_id (đề xuất)"
    REVIEW ||--o{ REVIEW_MEDIA : "review_id (đề xuất metadata)"

    PRODUCT {
      string ma_san_pham PK
      int so_luong_ton_kho
      string dung_tich
      string link_hinh_anh
      string product_group_id "đề xuất"
      object variant_attributes "đề xuất"
    }
    ORDER {
      mixed ma_hoa_don PK
      mixed ma_kh
      string trang_thai_normalized
      string payment_status
    }
    ORDER_DETAIL {
      mixed ma_chi_tiet_hoa_don PK
      mixed ma_hoa_don
      string ma_san_pham
      int so_luong
      number don_gia
      object variant_snapshot "đề xuất"
    }
    REVIEW {
      string ma_danh_gia PK
      string ma_san_pham
      mixed ma_hoa_don
      mixed ma_chi_tiet_hoa_don
      bool da_mua_hang
      string data_class "đề xuất"
    }
```

## 11. Sơ đồ luồng mua hàng và review

```mermaid
flowchart TD
    A[Catalog / Search / Recommendation] --> B[PDP theo ma_san_pham]
    B --> C{Chọn biến thể}
    C -->|Hiện tại: mỗi URL là SKU| D[Thêm SKU vào cart]
    C -->|Đề xuất: group selector map sang SKU| D
    D --> E[Session cart]
    E --> F[AccountCartBridge / customer_carts]
    F --> G[Checkout preview: giá, tồn, voucher, điểm]
    G --> H{Đăng nhập customer và dữ liệu hợp lệ?}
    H -->|Không| G
    H -->|Có| I[Place order]
    I --> J[Reserve stock + hoa_don + chi_tiet_hoa_don]
    J --> K{Payment}
    K -->|COD| L[pending]
    K -->|VNPAY/QR| M[Chờ/đối soát thanh toán]
    M --> L
    L --> N[confirmed]
    N --> O[shipping]
    O --> P[completed hiện tại]
    P --> Q{Order item thuộc customer và chưa review?}
    Q -->|Không| R[Từ chối review]
    Q -->|Có| S[Upload staged + gửi review]
    S --> T[danh_gia_san_pham]
    T --> U[Moderation/hiển thị]
    U --> V[Rating nội bộ tính từ review thật]

    P -. "cần xác nhận: completed có đồng nghĩa delivered?" .-> Q
    J -. "cần harden: transaction + atomic stock + idempotency" .-> K
```

## 12. Kiến trúc đề xuất theo hạng mục

| Hạng mục | Tận dụng hiện có | Migration | File dự kiến thay đổi | Dependency/rủi ro | Rollback | Test chính |
|---|---|---|---|---|---|---|
| Product Group | `SanPham`, admin product, `ma_san_pham` SKU | Có, additive `product_groups` + field/index/backfill reviewable | `SanPham.php`, admin controller/view, PDP read model/view, migration mới | Search/recommendation/cache/cart | Feature flag; fields/collection được bỏ qua bởi reader cũ | SKU mapping, groupless fallback, stock/price per variant, cache contract |
| Wishlist | `product_favorites`, `FavoriteController`, JS/mobile BFF | Chỉ index migration; guest merge nếu duyệt | `ProductFavorite.php`, `FavoriteController.php`, favorites JS, migration | Identity/CSRF; legacy duplicates | Tắt guest merge; giữ collection cũ | auth, CSRF, duplicate race, web/mobile parity, merge idempotent |
| Review/provenance | `DanhGia`, moderation, verified order item | Có: external metrics, data classification/index | `DanhGia.php`, controller/admin, PDP review component, importer, migration | Public metrics, legacy reviews | Dual-read + feature flag; không xóa field cũ phase đầu | exact aggregates, source separation, legacy adapter, no fake fallback |
| Review Images | Review `hinh_anh`, avatar validation pattern | Có metadata nếu dùng `review_media`; storage prep | `QuanTriController.php`, `ReviewMediaService` mới, review/admin views | Upload security/storage | Tắt upload; retain old path reader | MIME spoof, size/pixel/count, EXIF strip, ownership, orphan cleanup |
| Verified Purchase | Order/detail refs trên review | Có thể thêm shipment/delivered timestamps và indexes | `HoaDon.php`, `DanhGia.php`, order transition service/controller | Payment/shipping/stock | Giữ completed rule sau flag nếu migration additive | ownership, completed/delivered policy, one review/item, return/cancel cases |
| Test data | E2E account seed pattern | Không production; fixture schema flags | seed/cleanup scripts, test config | Sai DB target, email/payment side effects | Cleanup theo `test_run_id`; DB disposable | allowlist DB, idempotent seed/cleanup, no external calls |
| PDP UI | `chitiet.php`, helpers, existing JS hooks | Không | Tách partial/assets, controller/read model | Video/SYNA/similar/routine cùng DOM | Feature flag/partial fallback | desktop/mobile, keyboard, reduced motion, screenshot/contract regression |
| Sticky header | Product title/price/CTA hiện có | Không | PDP partial/CSS/JS | Trùng video sticky, mobile viewport | CSS/feature flag | scroll thresholds, safe-area, focus, reduced motion, no layout shift |
| Admin | Product/review/order admin hiện có | Theo group/provenance | `QuanTriController`, `QuanTri`, admin views | RBAC/CSRF/audit log | Hide new screens/dual-read | role matrix, CSRF, validation, audit trail |
| Order hardening | `CheckoutCore`, `HoaDon`, payment services | Có thể cần fields idempotency/transition/version | order/checkout/payment services, migration | Rủi ro cao nhất: stock/payment/loyalty | rollout nhỏ, idempotency, compensating job | concurrency, partial failure, replay/webhook, cancellation/restock |

Tên file mới và schema cuối cùng chưa được chốt; bảng trên là inventory dự kiến để ước lượng tác động, không phải quyền triển khai.

## 13. Kế hoạch triển khai theo phase và tiêu chí hoàn thành

### Phase 0 — Chốt môi trường và baseline

- Xác nhận DB local/staging, backup/restore, mail/payment fake, index runtime và data provenance.
- Khôi phục GitNexus index; lập route/POST/CSRF inventory; chụp contract/screenshot baseline PDP/cart/checkout/review và protected modules.
- Hoàn thành khi không có lệnh test/seed nào có thể trỏ Atlas/production và baseline test chạy được.

### Phase 1 — Data correctness và security guard

- Loại fake rating fallback; tách query rating nội bộ/ngoài; thêm test-data exclusion.
- Di chuyển index creation khỏi request; CSRF cho wishlist/review/cart state changes.
- Harden review upload qua service staged.
- Hoàn thành khi metric đối chiếu đúng document thật, upload spoof bị chặn, không ảnh hưởng recommendation/video.

### Phase 2 — Order integrity và verified purchase

- Định nghĩa state machine, điều kiện delivered/completed, idempotency và atomic stock reservation/transaction strategy.
- Snapshot variant vào detail; sửa admin review hydration dùng đúng order/item của review.
- Hoàn thành khi concurrency/partial-failure/replay/cancel tests đạt và review permission có provenance rõ.

### Phase 3 — Product Group additive

- Migration dry-run + mapping review; dual-read; admin group/variant; PDP selector map group → SKU.
- Giữ mọi downstream contract ở SKU; không đổi recommendation/routine/similar/search.
- Hoàn thành khi groupless/grouped products, cart/order/stock và URL deep-link đều tương thích ngược.

### Phase 4 — PDP/sticky header

- Tách partial/assets theo seam, giữ hook của protected modules; thêm sticky product header responsive/accessibility.
- Browser QA desktop/narrow, keyboard/touch, reduced motion và visual regression.
- Hoàn thành khi protected module contract/screenshot và checkout smoke không regression.

### Phase 5 — Mobile parity và vận hành

- Chỉ thực hiện nếu phạm vi yêu cầu mobile: checkout/place-order/review API và màn hình tương ứng.
- Observability cho order transition, upload cleanup, aggregate rating và group mapping.
- Hoàn thành khi web/mobile dùng cùng rule domain và rollback drill thành công.

## 14. Danh sách file liên quan trọng yếu

### Entry/config/auth

- `index.php`
- `backend/app/config/db.php`
- `frontend/views/helpers.php`
- `backend/app/controllers/AuthController.php`
- `backend/app/controllers/MobileApiController.php`

### Product/PDP/group/search/recommendation boundary

- `backend/app/models/SanPham.php`
- `backend/app/controllers/SanPhamController.php`
- `frontend/views/chitiet.php`
- `frontend/public/assets/js/similar-products.js`
- `frontend/public/assets/js/detail-recommendation-refresh.js`
- `backend/app/services/CatalogEvents.php`
- `database/import_mongodb.py`
- `spiders/skinSyntaxVN/cao_hasaki_final.py`

### Cart/order/payment

- `backend/app/controllers/HomeController.php`
- `backend/app/models/HoaDon.php`
- `backend/app/services/CheckoutCore.php`
- `backend/app/services/CustomerCartStore.php`
- `backend/app/services/AccountCartBridge.php`
- `frontend/views/giohang.php`
- `frontend/views/thanhtoan.php`
- `frontend/views/camon.php`

### Wishlist/review/Q&A/upload/admin

- `backend/app/models/ProductFavorite.php`
- `backend/app/controllers/FavoriteController.php`
- `frontend/views/favorite.php`
- `frontend/public/assets/js/favorites.js`
- `backend/app/models/DanhGia.php`
- `backend/app/models/HoiDap.php`
- `backend/app/models/QuanTri.php`
- `backend/app/controllers/QuanTriController.php`
- `backend/app/controllers/AdminController.php`

### Migration/test/fixture đáng chú ý

- `database/migrate_phase3_transactional.py`
- `scripts/e2e/seed_test_accounts.php`
- `scripts/e2e/remove_test_accounts.php`
- `backend/tests/unit/CheckoutCoreTest.php`
- `backend/tests/unit/HoaDonStockEventTest.php`
- `backend/tests/unit/MobileApiStoresTest.php`
- `backend/tests/unit/SimilarProductsTest.php`
- `backend/tests/unit/SanPhamRoutineStepTest.php`
- `backend/tests/order_tabs_test.php`
- `backend/tests/payment_security_contract_test.php`

Một số test trong `backend/tests` kết nối DB thật và thậm chí tạo/xóa dữ liệu/campaign; không được chạy theo glob. Test plan phải allowlist từng test in-memory/static trước, sau đó chỉ chạy integration trong DB disposable.

## 15. Test matrix tối thiểu trước khi merge implementation

1. **Static/unit không DB**: PHP syntax; `CheckoutCoreTest`, order tabs, fake Mongo order stock, favorite/review aggregate service mới, product group mapper; mobile typecheck/test.
2. **Contract protected modules**: similar products, routine steps, search result schema, product video stream/reward, livestream/SYNA hooks, catalog event payload.
3. **Integration DB disposable**: migration dry-run/apply/rollback; unique indexes; group mapping; wishlist races; order transaction/atomic stock; verified review; cleanup.
4. **Security**: CSRF, RBAC, IDOR review/media/order, MIME spoof/polyglot, size/pixel bomb, executable upload, rate limit.
5. **Payment/order failure**: duplicate submit, duplicate callback, gateway timeout, partial insert, insufficient concurrent stock, cancel after reserve, forbidden cancelled transition.
6. **Browser**: PDP desktop/narrow, gallery, variant selector, sticky header, cart/checkout, review upload/moderation; keyboard, focus, contrast, reduced motion.
7. **Data reconciliation**: sums/counts internal reviews match documents; external metrics match source import metadata; test data excluded; no fallback/fabricated numbers.

## 16. Câu hỏi cần người dùng xác nhận trước triển khai

1. **Môi trường**: DB nào là local/staging được phép dùng, URI/database name nào phải nằm trong allowlist? Có thể cung cấp snapshot đã ẩn dữ liệu nhạy cảm hoặc schema/index dump không?
2. **Trạng thái giao hàng**: `completed` hiện có được nghiệp vụ coi là “đã giao” không, hay cần trạng thái `delivered`/`delivered_at` riêng và ai là nguồn xác nhận (nhân viên, hãng vận chuyển, webhook)?
3. **Rating public**: đồng ý hiển thị riêng rating SkinSyntaxVN và rating tham khảo Hasaki, không blended score ở phase đầu chứ? Có được tiếp tục crawl/hiển thị nguồn Hasaki về mặt quyền sử dụng dữ liệu không?
4. **Legacy review**: collection `danh_gia` cũ là dữ liệu thật, demo hay import? Có khóa/field nào giúp phân loại chắc chắn không?
5. **Product Group**: những dimension cần hỗ trợ chính thức là dung tích, màu, size, pack/combo hay thêm dimension nào? Giá/tồn kho/ảnh có luôn thuộc từng SKU không?
6. **Grouping source**: có danh sách master hoặc mapping thủ công các SKU cùng dòng không? Nếu không, ai duyệt đề xuất grouping trước khi apply?
7. **Guest wishlist**: có yêu cầu lưu wishlist cho khách chưa đăng nhập và merge sau login không, hay giữ login-only?
8. **Review media policy**: tối đa bao nhiêu ảnh, dung lượng mỗi ảnh, định dạng cho phép và thời hạn giữ ảnh khi review bị ẩn/xóa?
9. **Sửa review**: khách có được sửa nội dung/sao/ảnh sau khi gửi không? Nếu có, có cần version history và moderation lại không?
10. **Hoàn/đổi/trả**: review có còn verified khi đơn đã hoàn tiền/trả hàng một phần/toàn phần không? Hệ thống hiện chưa thể hiện policy này trong rule review.
11. **Mobile scope**: “toàn bộ luồng mua hàng” có bao gồm Expo mobile ngay trong đợt triển khai này không? Hiện mobile thiếu checkout/place-order/review.
12. **Transaction support**: Mongo deployment local/staging/production có replica set để dùng multi-document transaction không? Nếu không, cần chấp nhận saga/compensation + idempotency.
13. **Upload storage**: deployment đang serve upload từ `backend/public/uploads` hay `frontend/public/uploads`; có object storage/CDN không?
14. **Admin workflow**: ai được tạo/sửa group, moderate review và override order state? Có yêu cầu audit log/bốn mắt không?

## 17. Quyết định tạm thời và điểm dừng

Audit không thực hiện migration, seed, DB query, đăng nhập, đặt hàng, gửi mail hay sửa source. Phương án kiến trúc ở trên là đề xuất để phản biện, chưa phải approval triển khai. Bước tiếp theo chỉ nên bắt đầu sau khi trả lời tối thiểu các câu hỏi 1, 2, 3, 5, 11, 12 và 13, đồng thời xác minh schema/index runtime trong môi trường an toàn.
