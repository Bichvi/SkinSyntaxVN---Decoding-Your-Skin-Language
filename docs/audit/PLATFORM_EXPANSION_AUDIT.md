# SkinSyntaxVN Platform Expansion Audit

Ngày audit: 2026-11-30 (Asia/Bangkok)  
Repository: `Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language`  
Branch/commit: `dev` / `73501698989c517a545b2212798aacbd5f476084`  
Phạm vi: M1 audit trước khi mở rộng navigation hoặc tạo trang/module mới.

## 1. Kết luận điều hành

SkinSyntaxVN là hệ thống đang vận hành, không phải bộ giao diện trắng. Catalog, tìm kiếm, chi tiết sản phẩm, xác thực, tài khoản, giỏ hàng, checkout, đơn hàng, voucher, đánh giá, yêu thích, chat nhân viên, SYNA, recommendation, hồ sơ da, routine, livestream, AI Idol và Admin đều đã có route/controller/model hoặc service thật. Runtime local đang có MongoDB, Redis, ChromaDB, Neo4j, PHP/Nginx, AI service và AI Idol service hoạt động.

Không được xây lại các nhóm này. Hướng triển khai bắt buộc là mở rộng trực tiếp route, controller, model, view và Admin Portal hiện tại.

Các khoảng trống đã xác minh là: trang khám phá thương hiệu riêng, hệ thống cẩm nang/CMS, trang đối tác, trang tổng hợp ưu đãi, combo thương mại, quyền lợi theo hạng thành viên và floating contact riêng. Việc chúng chưa có trang không đồng nghĩa được phép tạo collection mới: thương hiệu phải dùng `thuong_hieu` và catalog hiện có; trang ưu đãi phải tổng hợp `voucher`, `customer_vouchers`, `flash_sale_campaigns` và reward hiện có; thông tin liên hệ phải đọc từ cấu hình/support hiện có.

## 2. Trạng thái repository và ranh giới an toàn

- `dev` đang ahead `origin/dev` 3 commit.
- Working tree đã dirty trước audit, gồm các thay đổi đang làm về product review/invitation ở controller, model, view, service, test và script.
- Thư mục `docs/audit/` cũng đã có nhiều file untracked của người dùng. File audit này được thêm mới, không ghi đè file audit khác.
- Không switch branch, merge, reset, clean, stash, commit, push, deploy hoặc chạy migration.
- Không đọc/ghi nội dung `.env`; chỉ kiểm tra tên biến qua code/config mẫu khi cần.
- Các file review đang dirty không thuộc phạm vi M1 và phải tiếp tục được bảo toàn.

## 3. Kiến trúc và entrypoint đã xác minh

| Lớp | Hiện trạng đã xác minh | Bằng chứng chính |
|---|---|---|
| Web runtime | Nginx phục vụ `/var/www/html/public` và chuyển `/index.php` tới PHP backend | `nginx/nginx.conf:68-105`, `docker-compose.yml:383-417` |
| Router canonical | Runtime Docker dùng `backend/public/index.php` | `nginx/nginx.conf:99-105` |
| PHP MVC/BFF | Router `r=...` gọi controller; controller dùng model/service MongoDB và BFF AI | `backend/public/index.php`, `backend/app/controllers/`, `backend/app/services/` |
| View | PHP views dùng layout/header/footer chung | `frontend/views/layouts/header.php`, `frontend/views/layouts/footer.php` |
| MongoDB | Catalog, khách hàng, đơn hàng, voucher, live, chat, review và dữ liệu quản trị | `backend/app/config/db.php`, các model; runtime collection inventory |
| AI/SYNA | Flask đăng ký chat, agent, recommendation, search, label scan và home recommendation | `ai-service-flask/chatbot_service/chatbot_flask.py`, các `*/routes.py` |
| Vector/search | Chroma `catalog_products_v1`; Neo4j graph; Redis cache/stream/rate-limit | `ai-service-flask/search_service/`, `docker-compose.yml` |
| AI Idol/live | Flask/Celery workers, campaign/script/video, LiveKit và PHP live controller | `ai-idol-service/`, `backend/app/controllers/LiveController.php` |
| Mobile | Expo Router dùng BFF `mobile_api` cho auth, catalog, cart, account, order, voucher | `mobile/package.json`, `backend/app/controllers/MobileApiController.php:68-85` |

### Router drift cần xử lý trước khi mở rộng

Repository có ba router PHP không đồng nhất:

| Router | Số `case` duy nhất | Vai trò |
|---|---:|---|
| `backend/public/index.php` | 227 | Canonical Docker/Nginx runtime |
| `frontend/public/index.php` | 214 | Entrypoint thay thế/legacy |
| `index.php` | 209 | Entrypoint XAMPP/legacy |

Ví dụ route chỉ có ở router canonical gồm inventory Admin, search ops, tag review, `cart_analyze`, `search_more`, reward và skin-profile routes. Đây là `EXISTING_BROKEN` về tính nhất quán entrypoint, không phải lý do tạo route thứ tư. Mọi thay đổi route sau audit phải có test contract trên cả entrypoint còn được hỗ trợ hoặc hợp nhất dispatch theo một nguồn dùng chung trong milestone riêng.

GitNexus được rebuild tại commit hiện tại và ghi nhận 29.264 node, 71.257 edge, 1.459 cluster, 565 flow. Graph có cảnh báo giới hạn flow động/cross-language; vì vậy audit luôn đối chiếu trực tiếp router/source/runtime và không coi kết quả graph rỗng là bằng chứng “không tồn tại”.

## 4. Dữ liệu runtime đã xác minh (chỉ metadata/count, không đọc PII)

| Dữ liệu | Runtime local | Nhận định |
|---|---:|---|
| `san_pham` | 6.377 | Catalog thật |
| `thuong_hieu` | 432 | Phải tái sử dụng cho trang thương hiệu |
| `danh_muc` | 125 | Catalog/category tree thật |
| `voucher` | 2 | Voucher thật, Admin và checkout đã dùng |
| `customer_vouchers` | 0 | Wallet có model/route nhưng chưa có entitlement trong runtime hiện tại |
| `flash_sale_campaigns` | collection chưa tồn tại | Code/Admin/page có nhưng chưa có campaign runtime |
| `phien_live` | 17 | Live có dữ liệu thật |
| review (2 collection legacy/current) | 8 + 10 | Đang có dữ liệu và có thay đổi người dùng chưa commit |
| `product_favorites` | 2 | Yêu thích có dữ liệu |
| `hoa_don` | 51 | Đơn hàng có dữ liệu |
| `lich_su_chat` | 34 | Chat nhân viên có lịch sử |
| Chroma `catalog_products_v1` | 6.376 vector | Smart search canonical có dữ liệu |
| Chroma `products` | 0 vector | Collection legacy/chatbot rỗng; không được dùng để kết luận catalog rỗng |

Mongo runtime hiện có 37 collection. Một số collection được code tạo/lazy-use như `flash_sale_campaigns`, `ai_video_watch_sessions`, `review_invitations`, `search_events`, `tag_suggestions` không xuất hiện trong snapshot runtime. Trạng thái này phải được phân biệt với “không có code” và không được tự động tạo bằng seed giả.

## 5. Bảng đối chiếu bắt buộc

Quy ước trạng thái: `EXISTING_FUNCTIONAL`, `EXISTING_PARTIAL`, `EXISTING_BROKEN`, `EXISTING_MOCK`, `MISSING`, `UNKNOWN`. Trạng thái chức năng cần được đọc cùng phạm vi kiểm chứng ở mục 9. Với các luồng yêu cầu đăng nhập, giao dịch hoặc gọi AI, bảng xác nhận phần triển khai đã tìm thấy. Kết quả nghiệp vụ đầu cuối vẫn là `UNKNOWN` cho đến khi chạy thử luồng tương ứng.

| Trang/chức năng | Route hiện tại | Trạng thái | Phương án | Có tạo mới? |
|---|---|---|---|---|
| Trang chủ | `home` | EXISTING_FUNCTIONAL | Giữ controller/view và tích hợp navigation | Không |
| Catalog tất cả sản phẩm | `tatca` | EXISTING_FUNCTIONAL | Dùng làm “Tất cả sản phẩm”; giữ filter/pagination hiện tại | Không |
| Danh mục | `danhmuc`, `tatca&ma_danh_muc=...` | EXISTING_FUNCTIONAL | Dùng taxonomy `danh_muc`, không tạo catalog mới | Không |
| Product collection (mới/bán chạy/nổi bật) | `product_collection&type=...` | EXISTING_FUNCTIONAL | Dùng các collection type hiện có cho mega menu | Không |
| Tìm kiếm | `timkiem` alias sang catalog; `live_search`, `api_smart_search`, `search_more` | EXISTING_FUNCTIONAL | Giữ smart-search BFF và Chroma/Neo4j | Không |
| Chi tiết sản phẩm | `chitiet&id=...` | EXISTING_FUNCTIONAL | Giữ PDP; runtime product `6376` trả 200 | Không |
| Thương hiệu trong catalog | filter `tatca&thuong_hieu[]=...`; collection `thuong_hieu` | EXISTING_PARTIAL | Tách read model dùng catalog/collection hiện có | Không |
| Danh sách thương hiệu riêng | chưa có; `thuong_hieu` trả 404 | MISSING | Được phép thêm route/view trên controller/model hiện có, không tạo collection | Có, sau M1 |
| Chi tiết thương hiệu | chưa có | MISSING | Route mới phải lọc `san_pham` theo brand canonical, giữ URL catalog cũ | Có, sau M1 |
| Đăng ký/đăng nhập/OAuth/reset | `dangky`, `dangnhap`, `auth_social`, `quen_mat_khau`, ... | EXISTING_FUNCTIONAL | Giữ AuthController và rate-limit/OTP | Không |
| Hồ sơ/tài khoản | `hoso` | EXISTING_FUNCTIONAL | Dùng tab/profile hiện có | Không |
| Hồ sơ da | `hoso`, `khaosat`, `khaosatnhanh`, `tao_hoso_da`, `chon_hoso_da`, `capnhat_loaida` | EXISTING_FUNCTIONAL | Tích hợp menu “Tư vấn làn da” tới luồng hiện có | Không |
| Routine cá nhân | `home_routine`, `goiy`, partial routine views | EXISTING_FUNCTIONAL | Dùng route hiện có; không tạo routine engine khác | Không |
| Giỏ hàng | `giohang`, add/update/remove routes | EXISTING_FUNCTIONAL | Giữ session/account cart bridge | Không |
| Checkout | `chuandaithanhtoan`, `thanhtoan`, `xulydathang` | EXISTING_FUNCTIONAL | Giữ server-side price/stock validation | Không |
| Đơn hàng | tab `hoso`; Admin/staff order routes | EXISTING_FUNCTIONAL | Không tạo trang quản lý đơn khác | Không |
| Thanh toán | VNPay, bank/SePay handlers | EXISTING_FUNCTIONAL | Giữ contract; E2E giao dịch thật chưa chạy trong audit | Không |
| Voucher checkout | `apdung_voucher`, `bo_voucher` | EXISTING_FUNCTIONAL | Dùng `Voucher::validateForCheckout()` và consume atomic | Không |
| Ví voucher | tab `hoso`, `customer_vouchers` API | EXISTING_PARTIAL | UI/model có; runtime hiện 0 entitlement | Không |
| Admin voucher | `admin_vouchers`, save/delete aliases | EXISTING_FUNCTIONAL | Mở rộng trực tiếp nếu thêm điều kiện; không tạo module mới | Không |
| Flash Sale storefront | `flash_sale` | EXISTING_PARTIAL | Giữ trang/model; runtime hiện empty state vì chưa có collection/campaign | Không |
| Admin Flash Sale | `admin_flash_sales` và create/edit/toggle/delete/detail | EXISTING_FUNCTIONAL | Dùng module hiện tại cho promotion campaign | Không |
| Ưu đãi & Khuyến mãi | `flash_sale`, checkout, reward và ví voucher | EXISTING_PARTIAL | Mở rộng trang Flash Sale hiện tại thành điểm vào ưu đãi, giữ URL và hợp đồng tính giá | Không |
| Combo tiết kiệm thương mại | chưa có model/route; “combo” trong AI chỉ là tổ hợp ngân sách | MISSING | Chưa tạo cho tới khi chốt nghiệp vụ giá/checkout/Admin | Chưa |
| Điểm thưởng | `phan_thuong`, reward APIs, áp/bỏ điểm checkout | EXISTING_FUNCTIONAL | Tái sử dụng RewardService/ledger | Không |
| Hạng thành viên/quyền lợi hạng | chưa có contract rõ | MISSING | Cần thiết kế nghiệp vụ và dữ liệu trước; không suy ra từ điểm | Chưa |
| Đánh giá sản phẩm | `guidanhgia`, `danhgia_sanpham`; Admin/staff review | EXISTING_FUNCTIONAL | Bảo toàn thay đổi review đang dirty | Không |
| Yêu thích | `favorite_list`/`yeu_thich`, `favorite_toggle` | EXISTING_FUNCTIONAL | Giữ model `product_favorites` | Không |
| Hỏi đáp sản phẩm | `guicauhoi`, `hoidap_sanpham`; Admin questions | EXISTING_FUNCTIONAL | Giữ module hiện tại | Không |
| Chat hỗ trợ nhân viên | `lichsuchat`, `chat_send`; `staff_chats` | EXISTING_FUNCTIONAL | Giữ widget/history/assignment hiện tại | Không |
| Chatbot SYNA | widget chung; `ai_chat_*`, `ai_chat_agent_stream` | EXISTING_FUNCTIONAL | Giữ một instance trong footer; mascot gọi cùng opener | Không |
| Recommendation popup/API | `goiy_api`, `routine_recommendations`, AI `/api/recommend/*` | EXISTING_FUNCTIONAL | Mở rộng response tương thích, không viết engine thứ hai | Không |
| Trang `/goiy` | `goiy` | EXISTING_FUNCTIONAL | Nâng cấp trực tiếp loading/error/filter/pagination nếu API hỗ trợ | Không |
| Smart intent/semantic/graph ranking | AI search service + Chroma/Neo4j | EXISTING_FUNCTIONAL | Giữ service hiện tại; bổ sung contract test khi mở rộng | Không |
| Livestream storefront | `live` + live APIs | EXISTING_FUNCTIONAL | Dùng 17 phiên live hiện có | Không |
| Live studio/Admin live | `live_studio`, `admin_lives` | EXISTING_FUNCTIONAL | Giữ RBAC và module hiện tại | Không |
| AI Idol | `admin_ai_idol*`, AI Idol services/workers | EXISTING_FUNCTIONAL | Không tạo portal/service thứ hai | Không |
| Cẩm nang skincare | `cam_nang` trả 404; không có article/CMS model | MISSING | Được phép thiết kế sau khi có schema/nguồn nội dung được duyệt | Có, sau thiết kế |
| CMS Admin | chưa có | MISSING | Chỉ mở rộng Admin Portal hiện tại; không tạo Admin mới | Có, sau thiết kế |
| Trang đối tác | `doi_tac` trả 404 | MISSING | Chỉ tạo khi có dữ liệu đối tác xác minh; footer link sau đó | Có, khi có dữ liệu |
| Form hợp tác | chưa có | MISSING | BLOCKED cho tới khi có owner/lưu trữ/quyền xử lý dữ liệu | Chưa |
| Header/navigation | layout dùng chung, category mega menu + mobile drawer đã có | EXISTING_PARTIAL | Tổ chức thành 7 mục bằng route thật; không tạo trang vì menu | Không |
| Footer | layout dùng chung, support/policy aliases hoạt động | EXISTING_PARTIAL | Bổ sung link chỉ khi route/nội dung xác minh tồn tại | Không |
| Chính sách/support | alias qua `store_assistance.php` | EXISTING_FUNCTIONAL | Giữ alias/backward compatibility | Không |
| Floating contact riêng | chưa có; hiện có 2 chat widget | MISSING | Dùng contact config thật; tránh chồng widget | Có, sau M2 audit |
| Ba entrypoint router | 227/214/209 case | EXISTING_BROKEN | Đồng bộ/hợp nhất dispatch trước khi thêm nhiều route | Không tạo router mới |

Không tìm thấy `EXISTING_MOCK` trong các trang lõi đã kiểm tra. Một số fallback catalog/AI tồn tại để degradation an toàn; chúng phải được hiển thị đúng nguồn và không được dùng để tuyên bố recommendation AI thành công khi AI thất bại.

## 6. Danh sách A–E

### A. Giữ nguyên và tái sử dụng

- Home, catalog, category tree, search, PDP.
- Auth/OAuth/OTP, profile, skin profile, survey.
- Cart, checkout, order, payment handlers.
- Voucher validation/consumption, reward points.
- Favorites, review, product Q&A.
- Staff support chat và lịch sử chat.
- SYNA widget, agent/BFF, conversation endpoints.
- Recommendation/search/graph/semantic services và `/goiy`.
- Livestream, studio, AI Idol và Admin Portal hiện tại.
- Header/footer layouts, support aliases, category mega menu/mobile drawer hiện có.

### B. Cần sửa lỗi/rủi ro trước hoặc trong M1

1. Router drift giữa ba entrypoint. Canonical runtime có route mà XAMPP/legacy entrypoint thiếu.
2. Cần test tự động xác nhận mọi link Header/Footer resolve qua switch hoặc route alias; không chỉ grep switch.
3. Chroma `products` đang rỗng trong khi `catalog_products_v1` có 6.376 vector. Các consumer phải dùng đúng collection hoặc báo degraded, không âm thầm trả catalog giả.
4. Working tree review đang dirty; không được chỉnh chồng hoặc dùng kết quả test review làm baseline của platform expansion.

### C. Nâng cấp trực tiếp

- Navigation 7 mục trên header hiện tại, sử dụng category mega menu/mobile drawer hiện có.
- Trang Flash Sale hiện tại thành một phần của trang tổng hợp ưu đãi; không thay module pricing.
- `/goiy` và popup recommendation theo contract API hiện có.
- Hồ sơ account: gom order, address, voucher, points, favorites, review, consultation history và routine theo tab hiện có.
- Footer hiện tại với route chính sách/support đã xác minh.
- Admin hiện tại: chỉ thêm capability còn thiếu vào sidebar/RBAC hiện tại.

### D. Thực sự chưa tồn tại, được phép tạo mới có điều kiện

- Brand index và brand detail: dùng `thuong_hieu` + `san_pham`, không collection mới.
- Cẩm nang skincare + article detail: chỉ sau khi có schema/nguồn nội dung/cơ chế duyệt.
- Trang Đối tác: chỉ hiển thị dữ liệu đã xác minh.
- Floating contact: chỉ dùng thông tin từ cấu hình thật.

### E. Cần backend/Admin bổ sung hoặc quyết định nghiệp vụ

- Brand Admin dedicated capability: hiện product Admin có thể map/tạo brand theo tên nhưng chưa có module quản lý brand độc lập. Nên mở rộng Admin hiện tại và collection `thuong_hieu`.
- CMS content + category/media/SEO/publish workflow trong Admin hiện tại.
- Partner data ownership, approval và cooperation request retention/RBAC.
- Combo pricing, stackability với voucher/flash sale, inventory allocation và order line representation.
- Membership tiers, qualification, downgrade/expiry và benefit application.
- Promotion umbrella API/read model nếu UI không thể tổng hợp an toàn từ service hiện có; phải mở rộng API cũ trước khi cân nhắc endpoint mới.

## 7. Admin và RBAC

Admin Portal hiện tại có dashboard, product, tag review, search ops, inventory, category, voucher, flash sale, order, live, AI Idol, users/staff, reviews, Q&A, staff chat, reports và feature feedback. Sidebar dùng `user_can_access_route()`; controller tiếp tục kiểm tra `requireRole(['admin'])` hoặc `requireRole(['admin','nhanvien'])` theo thao tác.

Không có bằng chứng cho Admin brand riêng, CMS content, partner hoặc commercial combo. Các capability này nếu được duyệt phải đi vào layout/sidebar/RBAC/controller hiện tại. Không được tạo portal, auth hoặc role system thứ hai.

## 8. API/AI contract hiện có cần giữ

- PHP public/BFF: smart search, live search, goiy, recommendation, cart analysis, label scan, chat/conversation, live APIs, mobile API.
- AI service: `/api/chat`, `/api/chat/auto`, `/api/agent/chat`, `/api/recommend*`, `/api/search/recommend`, `/api/search/intent`, `/api/products/<id>/similar`, `/api/cart/analyze`, `/api/home/recommend`, `/api/label/analyze`, health endpoints.
- Search/recommendation dùng Mongo catalog, Chroma, Neo4j và Redis; consumer PHP nằm trong `RecommendationClient`, `SearchRecommendClient`, `HomeRecommendClient` và controller/service liên quan.
- Không expose AI service trực tiếp cho browser trong production; giữ BFF/internal network boundary.

## 9. Kiểm chứng đã chạy

| Kiểm tra | Kết quả |
|---|---|
| Git status/commit/branch/remotes | PASS; dirty tree được ghi nhận và bảo toàn |
| GitNexus rebuild `--index-only` | PASS tại commit `7350169`; có cảnh báo graph truncation/cross-language |
| `docker compose ps` | PASS; Mongo/Redis/Neo4j/Chroma/AI/AI Idol healthy, PHP/Nginx up |
| AI `/api/health` nội bộ | HTTP 200 |
| Public smoke: home/catalog/category/search/PDP/goiy/flash sale/live/cart/support | HTTP 200 |
| Product detail với ID lấy từ catalog thật | HTTP 200 |
| Auth-gated profile/checkout/favorites/chat/Admin | redirect về login đúng kỳ vọng |
| Missing route probes: brand/guide/partner | HTTP 404 |
| Mongo collection inventory/count | PASS read-only; không đọc document PII |
| Chroma collection/count | PASS read-only |
| Authenticated checkout/payment/Admin E2E | NOT RUN trong audit; không có phiên test được cấp |
| Responsive/browser visual matrix | NOT RUN trong audit; thực hiện ở M1 sau khi navigation thay đổi |

Các smoke HTTP 200 chỉ chứng minh route render/redirect, không thay thế kiểm thử nghiệp vụ có đăng nhập hoặc payment end-to-end.

## 10. Quyết định và tiêu chí cho M1 Navigation

1. `KEEP CURRENT`: dùng `frontend/views/layouts/header.php` và CSS/JS hiện có.
2. `COMBINE`: liên kết các nhóm có đích điều hướng đã xác minh. Category tree tiếp tục sinh từ `danh_muc`. Menu đầy đủ được hoàn thiện khi các điểm vào còn thiếu có dữ liệu và qua kiểm thử.
3. `KEEP CURRENT`: search, cart, account, live action và hai widget chat không đổi contract.
4. Chỉ hiển thị mục con có route thật. Brand/guide/promotion umbrella chưa được đưa vào link công khai cho tới khi route triển khai và test.
5. Active state phải dựa trên `r` và các alias/collection type hiện có.
6. Desktop/tablet/mobile phải giữ search/cart/account không bị che; drawer dùng lại component hiện có.
7. Trước khi chỉnh symbol/header: chạy GitNexus impact analysis; HIGH/CRITICAL phải cảnh báo trước.
8. Acceptance M1: không link chết, không route mới trùng, router contract rõ, keyboard/focus/reduced-motion, viewport 390/430/768/1024/1440/1920 được kiểm tra bằng app thật.

## 11. Blocker và câu hỏi không được tự suy đoán

- Không có dữ liệu campaign Flash Sale runtime: giữ empty state, không seed giả.
- Không có nội dung cẩm nang đã duyệt: không sinh bài y khoa tự động.
- Không có danh sách đối tác đã xác minh: không hiển thị logo/tên đối tác.
- Combo và membership tier chưa có contract nghiệp vụ: không thiết kế schema hoặc áp giá ở frontend.
- Không có phiên đăng nhập test riêng cho audit: các flow authenticated được đánh dấu chưa E2E thay vì PASS giả.

## 12. Lệnh tái lập (read-only)

```powershell
git status --short --branch
git rev-parse HEAD
node .gitnexus/run.cjs status
docker compose ps
curl.exe -sS -L -o NUL -w '%{http_code}|%{url_effective}' --max-time 20 'http://127.0.0.1:8080/index.php?r=home'
curl.exe -sS -L -o NUL -w '%{http_code}|%{url_effective}' --max-time 20 'http://127.0.0.1:8080/index.php?r=tatca'
curl.exe -sS -L -o NUL -w '%{http_code}|%{url_effective}' --max-time 20 'http://127.0.0.1:8080/index.php?r=goiy'
```

Không chạy script migration/seed hoặc test có thể ghi MongoDB trong giai đoạn audit.

## 13. Tái kiểm tra sau M1

- Thương hiệu: đã có chế độ danh sách trên `danhmuc&view=brands`, dẫn tới catalog hiện có theo hãng. Ba router dùng chung controller.
- Cẩm nang: `cam_nang` vẫn trả 404 tại runtime local. Kho nội dung tĩnh của Trung tâm hỗ trợ có bài hướng dẫn thao tác, chưa có CMS biên tập skincare hoặc luồng xuất bản bài viết. Thiết kế CMS nằm trong báo cáo triển khai.
- Ưu đãi: `flash_sale` đã là điểm vào dùng chung. Ví voucher và điểm thưởng giữ quyền truy cập của hồ sơ, mã voucher quản trị không được đưa ra công khai.
- Liên hệ: đã xác nhận nguồn hotline. Hai URL Zalo/Messenger chưa có nguồn cấu hình chính thức được xác minh.
- `goiy`: phân trang lọc catalog và gợi ý cá nhân là hai hợp đồng riêng. API tư vấn hiện chưa cung cấp phân trang ứng viên.
