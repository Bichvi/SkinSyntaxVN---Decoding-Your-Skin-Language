# Phase 0.5 — Đối chiếu Technical Audit với báo cáo khóa luận SkinSyntaxVN

> Đề tài: **Thương mại điện tử mỹ phẩm tích hợp AI hỗ trợ tư vấn và bán hàng**  
> Ngày đối chiếu: 2026-11-29  
> Phạm vi: website, luồng mua hàng và các ranh giới dữ liệu có thể ảnh hưởng kết quả nghiên cứu  
> Kết quả: **chưa triển khai**; tài liệu này là cổng phê duyệt trước khi sửa code, migration, database hoặc báo cáo khóa luận

## 1. Kết luận điều hành

Hệ thống hiện có mã nguồn cho phần lớn luồng mua hàng trong phạm vi khóa luận: PDP, wishlist đăng nhập, giỏ hàng, checkout, COD/QR/VNPAY, quản lý đơn, đánh giá sau mua, hỏi đáp, livestream, điểm thưởng, Syna, quản trị đánh giá và dashboard. Tuy nhiên, chỉ một phần hợp đồng lõi đã có kiểm thử cô lập; chưa có runtime local để xác minh dữ liệu, tích hợp thanh toán, upload, replica set MongoDB hoặc các use case end-to-end.

Các kết luận quan trọng:

1. **VERIFIED-CODE:** `ma_san_pham` đang là định danh/SKU bán được và được dùng xuyên suốt giỏ hàng, đơn hàng, đánh giá, tìm kiếm và AI. Product Group chưa có mô hình quản trị chính thức. Nếu triển khai, phải là lớp ánh xạ bổ sung, không thay nghĩa `ma_san_pham`.
2. **CONFLICT:** `san_pham.diem_danh_gia` và `so_luong_danh_gia` có nguồn nhập từ dữ liệu Hasaki, đồng thời đang được nhiều module recommendation/search/Syna sử dụng. Giao diện lại trộn nguồn này với đánh giá nội bộ, ước lượng phân bố sao và có fallback `4.9/128`. Không được ghi đè hai field gốc trong Phase triển khai.
3. **VERIFIED-CODE:** quyền đánh giá dựa trên đơn `completed`, đúng quyết định phạm vi của khóa luận. Không cần thêm trạng thái `delivered`.
4. **CONFLICT:** form đánh giá chọn sẵn 5 sao; controller có đường mặc định 5 sao; upload chỉ kiểm tra extension, cho GIF và chưa thấy giới hạn số lượng/dung lượng/MIME/kích thước/re-encode/dọn file mồ côi. Điều này không đáp ứng chính sách Phase 0.5.
5. **VERIFIED-CODE + VERIFIED-TEST:** checkout, tồn kho event, tab đơn hàng, payment boundary, similar products, routine, home reason, search ranking và catalog events có 242 assertion/pass trong 10 test cô lập. Kết quả này không thay thế kiểm thử runtime hoặc end-to-end.
6. **BLOCKED:** chưa xác minh được database đích, index runtime, provenance từng document, tài khoản test, dữ liệu sản phẩm 13/1000, public upload mapping, thanh toán thật, email, Redis, Neo4j/Chroma hoặc production.
7. **PROPOSED:** phạm vi an toàn là tách read model hiển thị đánh giá nội bộ, bổ sung Product Group dưới dạng mapping riêng, harden review/upload/order và bổ sung ranh giới dữ liệu test. Không thay thuật toán, trọng số, field đầu vào hoặc kết quả thực nghiệm AI.

**Khuyến nghị Go/No-Go:** `NO-GO` cho việc sửa đồng loạt hoặc chạy migration trên dữ liệu thật. Có thể chuyển sang triển khai theo từng phase nhỏ sau khi trả lời các câu hỏi còn `BLOCKED` ở mục 16 và phê duyệt kế hoạch tại mục 15.

## 2. Nguồn bằng chứng và mốc phiên bản

### 2.1 Mốc Git

| Đối tượng | Giá trị | Phân loại |
|---|---|---|
| Nhánh làm việc | `dev` | VERIFIED-CODE |
| HEAD | `73501698989c517a545b2212798aacbd5f476084` | VERIFIED-CODE |
| `origin/dev` | `2e578cde939cdfed408c7ab8fd9fcf198fd69cd7` | VERIFIED-CODE |
| `origin/syna` | `25b1fb5d51a2f1c3c3f85ea540296777a95831ad` | VERIFIED-CODE |
| Ba commit sau `origin/dev` | Chỉ phục hồi/bàn giao thư mục `report/`; `git diff origin/dev..HEAD -- . ':!report'` không trả file | VERIFIED-CODE |
| Blob khóa luận local | `c504299daa4afd0fa9871be9d1e3a24b571a9da0` | VERIFIED-CODE |
| Blob khóa luận tại `origin/syna` | `c504299daa4afd0fa9871be9d1e3a24b571a9da0` | VERIFIED-CODE |

Do blob trùng nhau, báo cáo được đối chiếu là `report/khoa-luan/KLTN_BaoCao_8Chuong.docx` đúng bản trên `origin/syna`. Mã ứng dụng tại HEAD không khác `origin/dev`; do đó technical audit ở `docs/audit/customer-shopping-flow-technical-audit.md` vẫn dùng được làm baseline tĩnh, nhưng các câu hỏi đã được prompt Phase 0.5 quyết định sẽ được cập nhật theo tài liệu này.

### 2.2 Tài liệu và code đã đọc

- Báo cáo khóa luận 8 chương, gồm đặc tả UC06, UC15–UC22, UC25, UC28–UC30, UC34, UC40; mô tả collection/data dictionary; business rule; phần đánh giá thuật toán.
- Entry/router, controller, model, service, view, JavaScript, cấu hình mẫu, script import/crawl, cache và test liên quan trong repository.
- Technical audit trước đó.
- Không đọc secret; không in `.env`; không mở kết nối database; không chạy seed/migration; không tạo đơn hoặc review.

### 2.3 Quy tắc phân loại

| Nhãn | Nghĩa sử dụng trong tài liệu |
|---|---|
| VERIFIED-CODE | Đã xác minh trực tiếp từ source code/file versioned tại mốc trên |
| VERIFIED-RUNTIME | Đã quan sát từ tiến trình/hệ thống đang chạy trong phiên này |
| VERIFIED-TEST | Có lệnh kiểm thử thực tế và kết quả ghi nhận trong phiên này |
| DOCUMENTED | Có trong khóa luận nhưng implementation/runtime chưa đủ bằng chứng |
| PROPOSED | Thiết kế hoặc thay đổi đề xuất, chưa triển khai |
| BLOCKED | Không thể xác minh an toàn vì thiếu môi trường, dữ liệu hoặc quyền |
| CONFLICT | Báo cáo, code, runtime hoặc quyết định Phase 0.5 không khớp nhau |

Một mục có thể mang nhiều nhãn. `DOCUMENTED` không tự động trở thành `VERIFIED`; test case được mô tả trong Chương 6 cũng không được coi là `VERIFIED-TEST` nếu không có log chạy thực tế.

## 3. Bằng chứng runtime và kiểm thử

### 3.1 Runtime

- **VERIFIED-RUNTIME:** tại thời điểm audit, không có listener trên các cổng kiểm tra `80, 443, 3000, 5000, 5173, 6379, 7474, 7687, 8000, 8080, 8081, 27017, 27018, 8002, 8003`; `docker compose ps` không cho thấy stack đang chạy.
- **BLOCKED:** `.env.example` chỉ là mẫu, dù có giá trị mặc định `DB_MODE=atlas`; không thể dùng để kết luận `.env` hiện tại, database đích hoặc production.
- **BLOCKED:** chưa xác minh MongoDB có replica set/transaction, collection/index hiện hữu, Redis namespace, Neo4j/Chroma, đường public của upload, backup/restore, SePay/VNPAY/email và dữ liệu sản phẩm ID 13/1000.
- **BLOCKED:** không có bằng chứng runtime production. Báo cáo khóa luận tự mô tả trạng thái triển khai còn chưa hoàn tất; tài liệu này không nâng trạng thái đó.

### 3.2 Test chạy trong phiên

Các test dưới đây được kiểm tra là test cô lập/in-memory hoặc dùng fake; không mở database thật và không ghi dữ liệu kinh doanh.

| Test | Kết quả | Phạm vi được phép kết luận |
|---|---:|---|
| `backend/tests/unit/CheckoutCoreTest.php` | 6 pass | Một số quy tắc tính/kiểm tra checkout |
| `backend/tests/unit/HoaDonStockEventTest.php` | 26 pass | Hợp đồng stock event đã mô phỏng |
| `backend/tests/order_tabs_test.php` | 52 pass | Phân tab/trạng thái đơn trong fixture |
| `backend/tests/payment_boundary_unit_test.php` | 8/8 | Biên payment trong unit fixture |
| `backend/tests/payment_security_contract_test.php` | 9/9 | Một số contract bảo mật payment |
| `backend/tests/unit/SimilarProductsTest.php` | 41 pass | Logic similar trong fixture |
| `backend/tests/unit/SanPhamRoutineStepTest.php` | 10 pass | Ánh xạ bước routine trong fixture |
| `backend/tests/unit/HomeReasonDetailTest.php` | 34 pass | Reason detail trong fixture |
| `backend/tests/unit/SearchRankingTest.php` | 37 pass | Search ranking trong fixture |
| `backend/tests/unit/CatalogEventsTest.php` | 19 pass | Catalog event trong fixture |
| **Tổng** | **242 pass, 0 fail** | Không phải E2E/runtime/AI experiment rerun |

Thông báo connection-refused/circuit-breaker xuất hiện trong một số test search/similar là lỗi giả được inject; test vẫn pass. Kết quả không chứng minh các service ngoài đang hoạt động.

## 4. Ma trận truy vết khóa luận — implementation — kiểm thử

Mọi nội dung trong cột “Yêu cầu trong khóa luận” bên dưới được phân loại **DOCUMENTED** cho đến khi có bằng chứng code/runtime/test tương ứng ở các cột kế tiếp.

| UC | Yêu cầu trong khóa luận (DOCUMENTED) | Bằng chứng code | Trạng thái/sai lệch | Bằng chứng test/runtime | Hướng xử lý an toàn |
|---|---|---|---|---|---|
| UC06 Xem chi tiết sản phẩm | Ảnh, giá, mô tả, thông số, thành phần, HDSD, review/Q&A/similar/video/routine; ẩn vùng không có dữ liệu | `SanPhamController::chitiet`, `frontend/views/chitiet.php`, `ProductVideo`, routine/similar services | VERIFIED-CODE một phần; Product Group chưa có; nút wishlist trên PDP chưa thấy trong view; rating hiển thị có dữ liệu giả | VERIFIED-TEST cho similar/routine; runtime ID 13/1000 BLOCKED | Giữ contract SKU; thêm group selector chỉ điều hướng SKU; sửa read model rating; test PDP hai trường hợp |
| UC15 Wishlist | Đăng nhập; thêm/xóa từ card và PDP | `FavoriteController`, `ProductFavorite`, `favorites.js`, `product_favorites` | VERIFIED-CODE trên card/list; CONFLICT vì PDP chưa thấy nút và POST chưa có CSRF nhất quán | BLOCKED runtime; chưa chạy test chuyên biệt | Giữ login-only; thêm PDP control dùng route hiện có; CSRF và test ownership/idempotency |
| UC16 Giỏ hàng | Session cart, kiểm tồn, checkout mới yêu cầu login, phân tích xung đột thành phần | `HomeController`, cart store/bridge, checkout services, conflict route | VERIFIED-CODE; module conflict là vùng bảo vệ | VERIFIED-TEST checkout core/stock event; E2E BLOCKED | Chỉ harden biên; không đổi thuật toán xung đột hoặc dữ liệu AI |
| UC17 Đặt hàng/thanh toán | COD và QR/SePay; kiểm tồn; QR hết hạn tự hủy/hoàn tồn | `HomeController`, `HoaDon`, payment services; code còn có VNPAY | VERIFIED-CODE; CONFLICT: khóa luận không mô tả VNPAY; tạo đơn/trừ tồn là multi-write chưa có transaction được xác minh | VERIFIED-TEST checkout/payment; gateway runtime BLOCKED | Giữ VNPAY đến khi có quyết định; ưu tiên atomic stock/transaction hoặc compensation; E2E sandbox |
| UC18 Đơn hàng của tôi | Tab trạng thái, hủy trước vận chuyển, mua lại, trả lại thanh toán online | Order views/controllers/models | VERIFIED-CODE; năm trạng thái đúng quyết định Phase 0.5; cần khóa transition tuần tự | VERIFIED-TEST 52 assertion tab; runtime BLOCKED | Không thêm `delivered`; bổ sung test ma trận transition/ownership/idempotency |
| UC19 Đánh giá sản phẩm | Đơn completed, một review/order item, sao/nội dung/ảnh, hiển thị và thưởng Xu | `DanhGia`, `QuanTriController::customerReviewSave`, PDP form, reward service | VERIFIED-CODE nền tảng; CONFLICT: chọn/mặc định 5 sao, upload policy, trộn rating ngoài/nội bộ, breakdown ước lượng | Không có DB/integration test trong phiên; BLOCKED runtime | Bắt buộc chọn 1–5; read model nội bộ; upload staged; test unique/ownership/reward/idempotency |
| UC20 Hỏi đáp sản phẩm | Khách hàng đăng nhập đặt câu hỏi, nhân viên phản hồi | Q&A controller/model/view | VERIFIED-CODE; CSRF và runtime chưa xác minh | BLOCKED | Giữ phạm vi; bổ sung contract/authorization test nếu đụng PDP |
| UC21 Livestream commerce | Tương tác, thêm giỏ, voucher, mua hàng | Live controllers/services/assets | VERIFIED-CODE; vùng bảo vệ | Không chạy test trong Phase 0.5; runtime BLOCKED | Không refactor cùng PDP; chỉ regression smoke sau thay đổi |
| UC22 Điểm danh/tích điểm | Điểm danh, xem video nhận thưởng | `RewardController`, `RewardService`, video reward assets | VERIFIED-CODE; vùng bảo vệ | Runtime BLOCKED | Không đổi rule/reward; regression chống nhận thưởng lặp |
| UC25 Syna | Chat tư vấn; đặt hàng qua chat khi đăng nhập, draft + OTP | Chat agent controllers/services, Python/graph integration | VERIFIED-CODE; vùng bảo vệ | Runtime/AI service BLOCKED | Không đổi prompt/tool/schema/ranking; chỉ contract regression |
| UC28 Quản lý đơn hàng | Nhân viên/admin xem và cập nhật trạng thái | `QuanTriController`, `QuanTri::updateOrderStatus`, admin order view | VERIFIED-CODE; CONFLICT tiềm tàng: admin có đường override đơn cancelled, trái BR21 “đã hủy không chuyển tiếp” | Chưa có integration test quyền/transition | Bỏ/khóa override trong luồng thường hoặc yêu cầu thao tác phục hồi riêng có audit |
| UC29 Quản lý sản phẩm | CRUD/thuộc tính sản phẩm | Admin/staff product controllers/views, `SanPham` | VERIFIED-CODE; Product Group không được mô hình hóa | Runtime BLOCKED | Mở rộng UC29 bằng mapping group riêng, không sửa nghĩa SKU/AI field |
| UC30 Phản hồi đánh giá | Nhân viên trả lời review | Staff review actions/view | VERIFIED-CODE; CONFLICT: hydrate review có thể gắn đơn gần nhất theo product thay vì order item của review | Chưa có test | Join theo `ma_hoa_don` + `ma_chi_tiet_hoa_don` đã lưu; test sản phẩm mua nhiều lần |
| UC34 Dashboard | Doanh thu/thống kê/lọc/xuất Excel | Dashboard controller/model/view | VERIFIED-CODE | Dữ liệu runtime BLOCKED; chưa có cờ loại test nhất quán | Chỉ đưa dữ liệu `real`; định nghĩa fixture/test tách DB/namespace trước khi E2E |
| UC40 Duyệt/ẩn/xóa đánh giá | Admin moderation | Admin review controller/model/view | VERIFIED-CODE | Runtime/authorization test BLOCKED | Giữ audit trail; read model public chỉ tính review visible, non-test |

## 5. Bảng mâu thuẫn báo cáo — code — runtime

Nội dung lấy từ báo cáo trong cột đầu được phân loại **DOCUMENTED**; quyết định trực tiếp trong yêu cầu Phase 0.5 là ràng buộc phạm vi, không phải bằng chứng implementation.

| Nội dung báo cáo/quyết định (DOCUMENTED/phạm vi) | Bằng chứng source code | Runtime | Nguyên nhân sai lệch | Sửa implementation hay báo cáo | Ảnh hưởng | Cách xác minh |
|---|---|---|---|---|---|---|
| UC17/data dictionary chỉ COD và QR | `HomeController` và cấu hình có VNPAY, return/repay/checksum; admin view hiển thị VNPAY | BLOCKED gateway | Code phát triển vượt đặc tả | Ưu tiên cập nhật báo cáo nếu VNPAY là phạm vi được duyệt; không tự xóa | Cao: checkout, luận văn | Sandbox transaction + đối chiếu quyết định hội đồng |
| BR21: đơn đã hủy không chuyển trạng thái | `QuanTri::updateOrderStatus` có hỗ trợ đường override do admin gọi | BLOCKED DB | Cơ chế phục hồi kỹ thuật chưa được mô tả như nghiệp vụ | Sửa implementation luồng thường; nếu giữ phục hồi, báo cáo/audit trail phải mô tả riêng | Cao: tồn kho, doanh thu | Unit/integration toàn ma trận transition và stock event |
| UC15 có wishlist trên PDP | `favorites.js` và card có hook; không thấy `data-favorite-product-id` trong PDP active | BLOCKED browser | UI chưa nối control | Sửa implementation | Trung bình | Browser test guest/login trên PDP |
| UC19 chọn số sao | PDP chọn sẵn sao 5; controller có fallback 5 | BLOCKED browser/DB | Mặc định UI/controller | Sửa implementation: không preselect, reject thiếu sao | Cao: tính trung thực rating | Form/HTTP test thiếu sao và 1–5 |
| UC19 cho ảnh; luận văn còn nêu GIF | Handler cho JPG/JPEG/PNG/WebP/GIF theo extension, thiếu kiểm tra sâu | BLOCKED storage | Đặc tả cũ và implementation tối thiểu | Sửa implementation; sau nghiệm thu cập nhật báo cáo thành JPEG/PNG/WebP, tối đa 5 ảnh × 5MB | Cao: an toàn upload | Bộ corpus MIME giả, oversized, decompression bomb, orphan cleanup |
| Rating/review là dữ liệu đánh giá sản phẩm | Import/crawler đưa aggregate Hasaki vào `san_pham`; review nội bộ ở collection khác; view trộn hai nguồn | BLOCKED provenance từng record | Hai nguồn dữ liệu dùng chung ngôn ngữ UI | Sửa implementation read model; báo cáo ghi rõ provenance | Rất cao: AI và tính trung thực | Snapshot sanitized + query read model + regression AI |
| Phân bố số sao trên PDP | `DanhGia::approximateBreakdown` suy ra phân bố từ average/count aggregate | Không có review-level data cho aggregate ngoài | Không đủ dữ liệu gốc | Xóa khỏi public UI hoặc chỉ tính từ review nội bộ thực | Rất cao: cấm dữ liệu giả | Test exact aggregation từ fixture review nội bộ |
| Số rating/review hiển thị | PDP/danh sách có fallback `4.9` và `128` | BLOCKED browser | Placeholder bị dùng như dữ liệu | Sửa implementation: “Chưa có đánh giá”/ẩn count | Rất cao | UI snapshot sản phẩm không có review |
| Luận văn mô tả Atlas `skinsyntax` và số lượng sản phẩm | Chỉ có config/script/cache; không phải runtime DB evidence | BLOCKED | Thông tin tại thời điểm viết báo cáo | Không sửa số liệu đến khi query DB được phê duyệt | Trung bình | Read-only query trên đúng environment, lưu ngày/commit |
| Test case Chương 6 | Bảng mô tả kỳ vọng | Chỉ 10 test cô lập được chạy trong phiên | Kỳ vọng khác kết quả thực thi | Báo cáo sau này phải tách test design/test result | Cao: nghiệm thu | Test report có lệnh, commit, environment, timestamp |

## 6. Call graph dữ liệu rating/review và vùng nghiên cứu phải bảo toàn

### 6.1 Nguồn dữ liệu đã xác minh

- **VERIFIED-CODE:** `database/import_mongodb.py` nhập `diem_danh_gia` và `so_luong_danh_gia` từ dữ liệu ban đầu.
- **VERIFIED-CODE:** `spiders/skinSyntaxVN/cao_hasaki_final.py` lấy aggregate từ `ShortRatingInfo` của Hasaki.
- **BLOCKED:** chưa xác minh provenance của từng document runtime hoặc tất cả document đều cùng nguồn.
- **VERIFIED-CODE:** đánh giá nội bộ được ghi ở `danh_gia_san_pham`; `DanhGia::addReview` không cập nhật aggregate product và có chú thích giữ rating crawl gốc.
- **VERIFIED-CODE:** `QuanTri::refreshProductRating` có khả năng ghi đè aggregate product từ collection review legacy và xóa cache recommender, nhưng tìm kiếm call site chỉ thấy định nghĩa. Đây là rủi ro dormant, không phải bằng chứng đã chạy.

### 6.2 Consumer của `diem_danh_gia`/`so_luong_danh_gia`

| Consumer | Cách dùng | Rủi ro nếu thay field |
|---|---|---|
| `SanPham::getSimpleRecommenderProducts` | Weighted rating với `m=21`, `C=4.889`; lọc/sort/cache | Thay ranking và kết quả nghiên cứu |
| Homepage/catalog/similar fallback/best seller | Sort, card data, giải thích | Đổi thứ tự và UI đồng thời |
| `HomeReasonDetail` | Tạo reason detail | Đổi lời giải thích gợi ý |
| `SearchSuggestIndex::KEEP_FIELDS` | Giữ field trong index gợi ý | Mất contract search |
| `AssociationRuleRecommender` | Enrich/sort fallback; có default rating riêng | Đổi association fallback |
| Python `recommendation/mongo_source.py` | Rating; popularity dùng sold/view/review count; Chroma text/metadata | Đổi embedding metadata/ranking |
| Python `recommendation/service.py` | Sort popular và meta score | Đổi kết quả recommendation |
| `recommendation_service/product_repository.py` | Map rating | Đổi API nội bộ |
| `graph_sync/extract.py`/`transform.py` | Project rating sang Neo4j | Đổi Knowledge Graph |
| `ai-idol-service/agents/product_resolver.py` | Map rating/review_count, tie-break popularity | Đổi Syna/KOC output |
| Public views | Hiển thị sao/count | Lộ provenance ngoài và dữ liệu fallback |

### 6.3 Ranh giới bất biến

Các mục sau là **không được thay đổi trong các phase hardening** nếu chưa có protocol thực nghiệm riêng: công thức, `m=21`, `C=4.889`, trọng số, normalization, input fields, cache semantics, Chroma/Neo4j projection, prompt/tool của Syna, thuật toán conflict, Smart Search, RAG/LangGraph/Knowledge Graph, recommendation/routine/similar/association, video reward, livestream và dữ liệu/kết quả thí nghiệm đã công bố.

## 7. Thiết kế read model đánh giá an toàn

### 7.1 Nguyên tắc

1. Giữ nguyên `san_pham.diem_danh_gia` và `san_pham.so_luong_danh_gia` cho các consumer nghiên cứu hiện hữu; không backfill từ review nội bộ.
2. Public UI chỉ đọc thống kê từ review nội bộ hợp lệ, visible, không phải test. Nếu không có review, hiển thị “Chưa có đánh giá”; không dùng `4.9`, `128` hoặc giá trị mặc định khác.
3. Phân bố sao chỉ là phép đếm chính xác các review nội bộ 1–5 sao sau filter; không suy ra từ aggregate.
4. Ranking có thể tiếp tục dùng aggregate nghiên cứu trong phase này, nhưng giá trị đó không được gắn nhãn là review khách hàng SkinSyntaxVN trên UI.
5. Không ghi event/review/order test vào cache/CF/dashboard/dữ liệu nghiên cứu thật.

### 7.2 Read model đề xuất

`InternalReviewStatsReader::forProduct($productId)` là service đọc, chưa cần collection vật lý trong phase đầu:

```text
filter:
  ma_san_pham = productId
  visibility/status = public/approved theo contract hiện có
  data_class != test
  deleted != true

output:
  average_rating: null | decimal(0..5)
  review_count: integer >= 0
  star_counts: {1..5: exact count}
  source: "skinsyntax_internal_verified_purchase"
```

Nếu schema hiện tại chưa có `data_class`, chỉ được triển khai sau migration/additive default rõ ràng. Không dùng suy luận email/Gmail để phân loại tài khoản test.

### 7.3 Tách hiển thị khỏi ranking

```text
san_pham aggregate (legacy/research) ──> recommendation/search/graph/Syna [GIỮ NGUYÊN]

danh_gia_san_pham (internal, visible, real) ──> InternalReviewStatsReader ──> public UI

test DB/namespace + data_class=test ──X──> UI stats / dashboard / CF / experiment
```

`external_product_metrics` có thể là backlog để chuẩn hóa provenance lâu dài, nhưng không nên di chuyển field gốc trong đợt ổn định vì có thể làm lệch toàn bộ consumer.

## 8. Product Group/variant — thiết kế additive

### 8.1 Quy tắc miền

- `ma_san_pham` tiếp tục là SKU/ID bán được, được dùng cho giá, tồn kho, cart, order item, review, AI và URL hiện tại.
- Pack/combo chỉ là variant nếu đã tồn tại như SKU bán được; không tạo giá/tồn kho/SKU giả.
- Dimension cho phép theo quyết định Phase 0.5: `volume`, `color`, `size`, `version`, `pack`.
- Group chỉ phục vụ quản trị/điều hướng PDP trong phase đầu; không tự hợp nhất mô tả, thành phần, rating, giá, tồn kho hay embedding giữa SKU.

### 8.2 Hai phương án

**A — collection mapping riêng (đề xuất):**

```text
product_groups
  group_id: string, unique
  display_name: string
  status: active|inactive
  created_at, updated_at, created_by, updated_by

product_group_members
  group_id: string
  ma_san_pham: existing SKU, unique
  variant_attributes: {
    volume?: string, color?: string, size?: string,
    version?: string, pack?: string
  }
  attribute_signature: canonical string
  sort_order: integer
  is_default: boolean
  created_at, updated_at
```

Index đề xuất: unique `product_groups.group_id`; unique `product_group_members.ma_san_pham`; unique `(group_id, attribute_signature)`; index `(group_id, sort_order)`. Migration phải dry-run, idempotent, kiểm tra SKU tồn tại, không tự nhóm bằng tên và không ghi vào `san_pham`.

**B — thêm `pdp_group_id` và `pdp_variant_attributes` vào `san_pham`:** ít query hơn nhưng tăng nguy cơ CatalogEvents, index/search, Chroma/Neo4j hoặc code serialize toàn document nhìn thấy field mới. Không đề xuất ở phase bảo toàn nghiên cứu.

### 8.3 Hành vi PDP đề xuất

Selector chỉ hiển thị mapping đã duyệt; chọn variant điều hướng tới URL SKU tương ứng. Giá/tồn kho/ảnh/thành phần/review/video/reward tiếp tục lấy từ SKU đích. Nếu mapping thiếu hoặc không hợp lệ, PDP hoạt động như hiện tại. Không dùng heuristic tên sản phẩm ở request path.

## 9. Nghiệp vụ order/review cần khóa

### 9.1 Trạng thái đơn

Giữ đúng năm trạng thái đã thống nhất: `pending`, `confirmed`, `shipping`, `completed`, `cancelled`. `completed` mở quyền review. Không thêm `delivered`.

Ma trận mục tiêu:

```text
pending -> confirmed -> shipping -> completed
pending/confirmed -> cancelled (theo rule hiện có)
shipping/completed/cancelled -> không tự do chuyển ngược
```

Mọi exception phục hồi phải là command riêng, có quyền cao hơn, lý do, audit log và stock reconciliation; không dùng `allowCancelledOverride` như đường cập nhật thường.

### 9.2 Tạo đơn và tồn kho

**VERIFIED-CODE:** hiện có nhiều thao tác ghi giữa order, order items và stock; chưa có bằng chứng transaction runtime. Kế hoạch triển khai phải chọn theo capability đã xác minh:

- Nếu MongoDB replica set hỗ trợ transaction: session transaction cho reserve stock + order + items + payment state; retry lỗi transient.
- Nếu không hỗ trợ: atomic conditional decrement (`stock >= quantity`) từng SKU, idempotency key, compensation có log và reconciliation job. Không dùng read-check-write tách rời.

Không chạy migration hoặc thử order trên database chưa xác nhận là isolated.

### 9.3 Review

- Chỉ tài khoản sở hữu order `completed` và đúng order item mới được review.
- Unique theo order item; retry không tạo review/reward lần hai.
- Người dùng phải tự chọn 1–5 sao; thiếu sao là validation error.
- Review mới visible theo policy hiện hữu/được duyệt, nhưng public stats chỉ tính visible, real, internal.
- Staff/admin hydrate bằng ID order/order item lưu trên review, không tìm “đơn gần nhất có cùng sản phẩm”.
- Tài khoản test chỉ được xác định qua danh sách/cờ được xác nhận; không suy luận từ tên miền email.

## 10. Upload ảnh review

Chính sách mục tiêu đã được chốt:

- Tối đa 5 ảnh/review.
- Tối đa 5MB/file.
- Chỉ JPEG, PNG, WebP; không GIF.
- Kiểm tra MIME thực bằng nội dung, decode ảnh, giới hạn chiều rộng/cao và tổng pixel; không tin extension/Content-Type client.
- Re-encode sang định dạng cho phép, bỏ metadata; tên file random; không dùng tên người dùng.
- Upload vào vùng staging ngoài public trước; chỉ move sang final sau khi review ghi thành công.
- Khi DB write thất bại: xóa staging/final đã tạo. Khi sửa/xóa review: dọn file không còn tham chiếu. Có job reconciliation cho orphan.
- URL public được tạo từ cấu hình storage; không ghép giả định filesystem path.
- Frontend có preview, remove, count, trạng thái loading và lỗi từng file; `accept` chỉ là hỗ trợ UX, không phải validation.

Ngưỡng dimension/pixel chính xác còn cần phê duyệt sau khi đo ảnh thật; đề xuất ban đầu là giới hạn cạnh và pixel hợp lý, nhưng không ghi con số vào policy trước khi review. Đường hiện tại `backend/public/uploads/reviews` và public mapping là **BLOCKED** ở runtime.

## 11. Ranh giới dữ liệu test và migration dự kiến

### 11.1 Ranh giới test

Ưu tiên theo thứ tự:

1. Database/namespace test riêng, credential riêng, chặn bằng environment guard.
2. Mọi document sinh từ E2E có `data_class=test`, `test_run_id`, `created_at`, TTL nếu phù hợp.
3. Query public/dashboard/recommendation/CF/event export mặc định loại `data_class=test`.
4. Fixture review/order/product dùng ID namespace rõ; không trùng SKU thật; không được copy sang dataset thực nghiệm.
5. Cleanup theo `test_run_id`; có preflight target database và dry-run.

Cache `cf_model_cache.json` hiện chứa cả guest/test-like IDs là bằng chứng code/file, nhưng chưa đủ để kết luận nguồn từng event. Không xóa hoặc tái huấn luyện cache trong Phase 0.5; cần protocol riêng để xác định provenance và tái lập mô hình.

### 11.2 Migration dự kiến — chưa chạy

| Migration | Mục đích | Rollback |
|---|---|---|
| M1 `product_groups` + `product_group_members` | Metadata PDP độc lập SKU/AI | Xóa mapping/group do migration tạo; sản phẩm không đổi |
| M2 review provenance/test flags | `data_class`, visibility/status normalization nếu thiếu | Bỏ field additive sau export/backup; không sửa rating product |
| M3 index review/order ownership | Unique order item review và query public stats | Drop index mới sau kiểm tra duplicate preflight |
| M4 upload metadata/lifecycle nếu cần | Theo dõi staged/final/orphan | Giữ file, ngừng writer mới, export mapping trước khi rollback |
| M5 idempotency/order audit | Chống tạo order/payment/reward lặp | Disable writer mới; không xóa lịch sử audit |

Trước mỗi migration: backup đã thử restore, xác nhận target DB, thống kê duplicate, dry-run report, kế hoạch rollback và thời gian bảo trì. Không suy diễn collection/index runtime từ code tạo index lazy.

## 12. Danh sách file dự kiến thay đổi khi được phê duyệt

Đây là `PROPOSED`, không phải cam kết mọi file đều phải sửa:

- Product Group: model/service/controller/view admin mới hoặc mở rộng trong `backend/app`, `frontend/views/admin`, migration idempotent trong `database/`.
- PDP/wishlist/rating/review: `backend/app/controllers/SanPhamController.php`, `backend/app/controllers/FavoriteController.php`, `backend/app/controllers/QuanTriController.php`, `backend/app/models/DanhGia.php`, `frontend/views/chitiet.php`, `frontend/public/assets/js/favorites.js`, asset review chuyên biệt.
- Order hardening: `backend/app/models/HoaDon.php`, checkout/payment services và test tương ứng.
- Upload: service mới kiểu `ReviewMediaService`, controller review, cấu hình storage, test corpus.
- Data isolation: helper/query scope chung và script migration; tuyệt đối không chèn filter rời rạc thiếu test ở từng dashboard/recommender.
- Thesis: chỉ cập nhật sau khi implementation + runtime/test đã xác minh; file DOCX không sửa trong Phase 0.5.

Không đề xuất sửa thuật toán/research module trong danh sách này.

## 13. Ma trận kiểm thử bắt buộc trước nghiệm thu

| Nhóm | Kiểm thử tối thiểu | Tiêu chí |
|---|---|---|
| Product Group | mapping CRUD, duplicate signature, SKU không tồn tại, default, fallback không mapping | Không sửa product document; selector điều hướng đúng SKU |
| PDP | ID 13 không video; ID 1000 có carousel/floating/reward; desktop/mobile; keyboard/reduced motion | Không lỗi JS; video/reward giữ nguyên; bằng chứng screenshot/log |
| Wishlist | guest/login, card/PDP/list, CSRF, ownership, idempotency | Không có guest wishlist; trạng thái đồng bộ |
| Cart/checkout | stock boundary, concurrent order, partial failure, idempotency, COD/QR/VNPAY sandbox | Không oversell/partial order; payment verified |
| Order | toàn ma trận transition, cancel/restock, repay, reorder current price/stock | Cancelled không chuyển tiếp thường; stock event đúng một lần |
| Review | completed/not completed, ownership, one/order item, thiếu sao, 1–5, duplicate retry, reward once | Không default 5; không review sai đơn |
| Rating UI | 0 review, 1–5 review, hidden/test review, exact breakdown | Không `4.9/128`; không approximate; test bị loại |
| Upload | MIME giả, polyglot, oversize, >5, dimension/pixel, corrupt, orphan, delete | Chỉ JPEG/PNG/WebP hợp lệ; không orphan |
| Dashboard/data | real/test mix, export | Không tính fixture/test |
| AI regression | golden input/output/ranking snapshot cho recommendation/search/RAG/LangGraph/KG/conflict/Syna | Không đổi contract/trọng số; mọi chênh lệch phải được giải thích/phê duyệt |
| Protected commerce | livestream, video reward, chatbot draft+OTP | Không hồi quy chức năng hiện có |
| Security | CSRF, authz/IDOR, upload path, payment checksum/replay, log PII | Không bypass quyền; không lộ secret/PII |

Khi báo nghiệm thu phải lưu: commit, lệnh, environment, fixture version, thời điểm, pass/fail và artifact. Không ghi số liệu test chưa chạy vào luận văn.

## 14. Nội dung khóa luận cần cập nhật sau implementation

Chưa sửa file khóa luận ở giai đoạn này. Sau khi có bằng chứng, cần xem xét:

1. UC06/UC29: mô tả Product Group là lớp nhóm SKU, không đổi `ma_san_pham`.
2. UC15: xác nhận wishlist trên PDP và CSRF sau triển khai.
3. UC17/data dictionary: quyết định chính thức về VNPAY; mô tả transaction/idempotency đã triển khai, không viết trước.
4. UC18/BR21: khóa transition và cơ chế phục hồi ngoại lệ nếu có.
5. UC19: không chọn sẵn sao; JPEG/PNG/WebP, 5 ảnh, 5MB; verified purchase/order item; read model nội bộ.
6. Data dictionary: provenance `diem_danh_gia`/`so_luong_danh_gia`, phân biệt dữ liệu ngoài và review SkinSyntaxVN.
7. Chương thực nghiệm AI: giữ nguyên thuật toán/trọng số/kết quả; chỉ bổ sung ranh giới dữ liệu test nếu đã được chứng minh.
8. Chương kiểm thử: tách test case dự kiến khỏi kết quả thực chạy; đính kèm environment/commit/evidence.
9. Chương triển khai: chỉ ghi production khi có bằng chứng deployment/runtime; không suy diễn từ config.
10. Giới hạn/hướng phát triển: mobile checkout/review, carrier, return/refund system, guest wishlist nằm ngoài phạm vi hiện tại.

## 15. Kế hoạch triển khai an toàn và cổng nghiệm thu

### Phase 1 — Khóa bằng chứng và môi trường

- Trả lời `QUESTIONS_FOR_REVIEW` bắt buộc.
- Xác nhận DB test riêng, replica set, storage mapping và backup/restore.
- Chụp baseline AI golden set và contract API.

**Cổng:** không có kết nối production ngoài ý muốn; baseline tái lập được; mọi fixture được nhận diện.

### Phase 2 — Review/rating truthfulness

- Bỏ fallback/approximation/preselected 5.
- Thêm read model review nội bộ và test-data filter.
- Sửa hydrate staff theo order item.

**Cổng:** exact stats; AI/ranking snapshot không đổi; review test không vào dashboard/CF.

### Phase 3 — Upload và wishlist/PDP

- Upload staged/validated/re-encoded/cleanup.
- Nối wishlist PDP với route hiện có + CSRF.
- Regression PDP/video/reward trên desktop/mobile.

**Cổng:** corpus upload pass; ID 13/1000 được xác minh trên runtime test.

### Phase 4 — Order consistency/payment

- Atomic stock/transaction hoặc compensation theo capability thật.
- Idempotency và transition matrix; sandbox COD/QR/VNPAY theo quyết định.

**Cổng:** concurrent test không oversell; failure injection không để partial state; payment replay bị chặn.

### Phase 5 — Product Group additive

- Migration mapping riêng; import mapping do người có thẩm quyền duyệt.
- Selector điều hướng SKU, không tác động AI field.

**Cổng:** zero mutation trên `san_pham`; golden AI không đổi; rollback mapping không ảnh hưởng mua hàng.

### Phase 6 — Nghiệm thu và cập nhật khóa luận

- Full regression website; evidence pack; cập nhật báo cáo theo kết quả đã xác minh.
- Mục chưa kiểm chứng giữ `BLOCKED`/giới hạn, không tô thành đã hoàn thành.

## 16. QUESTIONS_FOR_REVIEW

### Q1 — Database/runtime nào được phép dùng cho Phase 1–5?

- **Bối cảnh:** `.env.example` mặc định Atlas nhưng không chứng minh `.env`; không có Mongo listener/runtime.
- **File/symbol:** `backend/app/config/db.php`, `.env.example`.
- **Đoạn đã loại secret:** `DB_MODE=atlas`; URI lấy từ environment.
- **Schema mẫu:** không đọc document runtime trong audit.
- **A:** cấp database/namespace test riêng, credential tối thiểu, snapshot sanitized và replica-set status.
- **B:** chỉ dùng fake/in-memory, hoãn integration/migration.
- **Ưu/nhược:** A cho bằng chứng thật nhưng cần kiểm soát dữ liệu; B an toàn hơn nhưng không nghiệm thu transaction/index/upload.
- **Đề xuất:** A, với preflight bắt buộc kiểm tra tên DB/host và chặn mọi target production.

### Q2 — VNPAY là phạm vi chính thức hay code ngoài đặc tả?

- **Bối cảnh:** khóa luận UC17/data dictionary nêu COD/QR; code có VNPAY khá đầy đủ và có unit contract.
- **File/symbol:** `HomeController` các nhánh tạo/return/repay VNPAY; `backend/app/config/config.php`; payment tests.
- **Đoạn code rút gọn:** `allowedMethods += vnpay` khi cấu hình; return kiểm checksum/order/amount.
- **A:** giữ VNPAY, kiểm thử sandbox, cập nhật khóa luận sau nghiệm thu.
- **B:** tắt khỏi UI/phạm vi khóa luận, giữ code dormant hoặc loại bỏ ở đợt riêng.
- **Ưu/nhược:** A giữ chức năng đã đầu tư nhưng tăng phạm vi nghiệm thu; B thu hẹp phạm vi nhưng có nguy cơ phá checkout/chat/admin contract.
- **Đề xuất:** A nếu có tài khoản sandbox và giảng viên duyệt; nếu không, B theo feature flag, không xóa vội.

### Q3 — Ai là nguồn có thẩm quyền xác nhận mapping Product Group?

- **Bối cảnh:** tên/dung tích có thể gợi ý nhóm nhưng auto-group có thể ghép sai công thức/phiên bản.
- **File/symbol:** `SanPham` và heuristic/deduplicate hiện hữu; `ma_san_pham` được nhiều module dùng.
- **Mẫu ẩn PII:** `{group_id, ma_san_pham, variant_attributes}`; không có khách hàng.
- **A:** mapping thủ công/CSV được người phụ trách dữ liệu duyệt, lưu collection riêng.
- **B:** auto-suggest bằng heuristic, nhưng bắt buộc review trước publish.
- **Ưu/nhược:** A chậm nhưng kiểm soát cao; B nhanh hơn nhưng có false positive và cần tooling/audit.
- **Đề xuất:** A cho khóa luận; heuristic chỉ dùng tạo đề xuất offline, không ghi thẳng DB.

### Q4 — Provenance review legacy/runtime được phân loại thế nào?

- **Bối cảnh:** có `danh_gia_san_pham`, model review legacy và aggregate product; chưa query được document thật.
- **File/symbol:** `DanhGia`, `QuanTri::refreshProductRating`, script import/crawler.
- **Document mẫu sanitized cần cung cấp:** chỉ field schema/nguồn như `{ma_san_pham, so_sao, ma_hoa_don, ma_chi_tiet_hoa_don, status, source, data_class}`; bỏ tên/email/nội dung cá nhân.
- **A:** chỉ record đủ order item + ownership được coi là internal verified purchase.
- **B:** giữ legacy review ở vùng riêng với nhãn provenance, không tính public stats cho đến khi backfill được chứng minh.
- **Ưu/nhược:** A sạch nhưng có thể loại dữ liệu cũ; B bảo toàn dữ liệu nhưng UI/query phức tạp hơn.
- **Đề xuất:** kết hợp A+B: public verified stats chỉ A; B lưu riêng/ẩn, không bịa liên kết.

### Q5 — Public mapping và ownership của file upload hiện tại?

- **Bối cảnh:** code ghi dưới `backend/public/uploads/reviews`; không có runtime web server để xác minh URL/volume/backup.
- **File/symbol:** `QuanTriController::customerReviewSave` và cấu hình web server/deploy ngoài repo nếu có.
- **A:** filesystem/volume riêng, staging ngoài public, URL qua cấu hình.
- **B:** object storage với signed/internal write và public/CDN read.
- **Ưu/nhược:** A ít dependency, hợp local; B lifecycle/scaling tốt hơn nhưng tăng hạ tầng.
- **Đề xuất:** A cho phạm vi khóa luận nếu volume/backup được xác minh; thiết kế interface để đổi B sau này.

### Q6 — Hạ tầng Mongo có hỗ trợ transaction không?

- **Bối cảnh:** order/stock đang multi-write; chọn chiến lược sai có thể gây oversell hoặc code phức tạp không cần thiết.
- **File/symbol:** `HoaDon::taoDonHang`, stock mutation/event services, `backend/app/config/db.php`.
- **A:** replica set/Atlas transaction, dùng session transaction.
- **B:** không transaction, dùng conditional atomic decrement + idempotency + compensation/reconciliation.
- **Ưu/nhược:** A nhất quán mạnh nhưng phụ thuộc topology; B chạy rộng hơn nhưng cần thiết kế phục hồi kỹ.
- **Đề xuất:** xác minh topology trước; chọn A nếu được hỗ trợ ổn định, nếu không chọn B. Không giả lập transaction bằng nhiều write thường.

### Q7 — Các tuyên bố chính sách thương mại trên PDP có nguồn phê duyệt nào?

- **Bối cảnh:** PDP có thể hiển thị badge/copy giao hàng, đổi trả, chính hãng hoặc ưu đãi; prompt cấm bịa chính sách bán hàng.
- **File/symbol:** `frontend/views/chitiet.php` và partial/policy copy liên quan.
- **A:** cung cấp văn bản chính sách đã duyệt và owner/ngày hiệu lực.
- **B:** gỡ/đổi thành copy trung tính cho đến khi có nguồn.
- **Ưu/nhược:** A giữ UX nhưng cần vận hành thực; B trung thực hơn nhưng ít thông tin bán hàng.
- **Đề xuất:** B với mọi claim không có tài liệu phê duyệt; không sao chép chính sách website tham khảo.

## 17. Phạm vi được đề xuất chốt

**Trong phạm vi:** hoàn thiện website; sự thật rating/review; review/upload; wishlist PDP; consistency order/payment; Product Group additive; test-data isolation; regression các module được bảo vệ; cập nhật khóa luận sau khi có bằng chứng.

**Ngoài phạm vi/backlog:** Expo mobile checkout/review, guest wishlist, carrier integration, hệ thống return/refund mới, mở rộng tính năng theo website tham khảo, thay thuật toán/trọng số AI, thay dataset/kết quả thực nghiệm, tái cấu trúc lớn toàn hệ thống.

Tài liệu này không xác nhận chức năng production, không tạo review/rating/SKU/giá/tồn kho/chính sách/số liệu thử nghiệm và không thay thế bằng chứng runtime. Mọi thay đổi tiếp theo phải đi qua cổng phase tương ứng và giữ nguyên nhãn `BLOCKED`/`CONFLICT` cho đến khi có bằng chứng mới.
