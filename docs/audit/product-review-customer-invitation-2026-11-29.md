# Thu thập đánh giá từ đơn hàng SkinSyntaxVN

Ngày kiểm tra 29/11/2026, múi giờ Việt Nam. Nhánh `dev` tại `73501698989c517a545b2212798aacbd5f476084` khi bắt đầu. Phần triển khai tiếp nối working tree của [báo cáo review trước](product-review-real-system-final-2026-11-29.md). Các kiểm thử ghi chỉ dùng MongoDB staging tạm trên loopback, với tài khoản và đơn fixture riêng. MongoDB Atlas `skinsyntax` được truy vấn chỉ đọc. Mã nguồn và tài liệu đang ở working tree, chưa merge hoặc deploy.

## Triển khai

| Hạng mục | Bằng chứng source |
| --- | --- |
| Sản phẩm chờ đánh giá | `TaiKhoanController::hoso()` mở tab từ tài khoản, hiển thị ảnh, tên, phân loại hoặc dung tích nếu có, ngày mua, mã đơn và liên kết tới form của đúng dòng đơn. Phân trang 12 dòng. |
| Quyền đánh giá | `DanhGia::reviewPurchaseRows()` dùng cùng chính sách trạng thái hoàn tất, ID BSON chuỗi/số và khóa dòng đơn như writer. Catalog phải còn SKU trên PDP, hồ sơ khách phải tồn tại. Review hiện đại và legacy có liên kết đúng khách, SKU, đơn và dòng sẽ tiêu thụ quyền, kể cả khi shop đã ẩn chúng. |
| Gửi lời mời trong tài khoản | `QuanTri::updateOrderStatus()` gọi `ProductReviewInvitations::inviteCompletedOrder()` sau khi hoàn tất cập nhật đơn từ Admin/Staff. Upsert theo khóa dòng đơn. Tài khoản phải tồn tại. Mở lời mời từ tài khoản xác thực CSRF và bộ khách/đơn/dòng/SKU trước khi ghi nhận lượt xem. |
| Form và phản hồi | CTA dẫn tới form PDP hiện tại với `review_order` và `review_item`. Form tiếp tục kiểm phía server quyền sở hữu, trạng thái đơn, SKU và chống trùng. Giữ số sao, tiêu đề, nội dung, ảnh, bộ lọc, phân trang và phản hồi shop hiện có. |
| Xu | `DanhGia::addReview()` lưu marker thưởng ngay trong review. `ProductReviewReward::settle()` chỉ đọc marker của review đã lưu đúng khách và khóa dòng. Sổ Xu ghi atomic một dòng theo khóa duy nhất. `scripts/reconcile_product_review_xu.php` phục hồi marker hoặc khoản thưởng dang dở. |
| Admin | Báo cáo nằm trong mục Đánh giá sản phẩm. `ProductReviewInvitations::summary()` lọc SKU, trạng thái và ngày theo giờ Việt Nam. Trang tổng quan hiện hữu tiếp tục dùng KPI doanh thu và review chưa phản hồi riêng. |

Một SKU được mua nhiều lần tạo nhiều quyền độc lập theo cặp mã đơn và mã dòng. Mục chờ tự đọc đơn lịch sử, kể cả khi tính năng ghi lời mời đang tắt. Hệ thống ghi lời mời đối với luồng hoàn tất đơn qua Admin/Staff khi bật `PRODUCT_REVIEW_INVITATIONS_ENABLED=1`. Đơn hoàn tất trước đó vẫn có CTA bình thường. Có thể thử lại xử lý một đơn qua luồng trạng thái đã hoàn tất khi được duyệt, với dấu thời gian lời mời cũ được giữ nguyên. Lỗi xử lý lời mời được bắt riêng khỏi kết quả cập nhật đơn.

## Schema và index để duyệt

| Dữ liệu | Schema và cách ghi | Index |
| --- | --- | --- |
| `review_invitations` | Một document cho mỗi cặp đơn/dòng. `_id` có dạng `purchase:<SHA-256>` dùng chung với khóa review. `customer_id` là mã nội bộ số, `order_id`, `order_item_id`, `product_id` là chuỗi. `account_sent_at` và `account_seen_at` là BSON Date. Thời điểm gửi chỉ ghi khi upsert tạo lời mời, thời điểm xem chỉ điền lần đầu. | `_id` unique do MongoDB cung cấp. **PROPOSED** `{account_sent_at: 1}` và `{product_id: 1, account_sent_at: 1}` cho báo cáo. Đo `explain` trước khi thêm index thứ cấp. |
| `danh_gia_san_pham` | Trường cộng thêm `xu_reward_status` chỉ trên review tạo qua writer mới. Trạng thái `pending`, `granted` hoặc `capped`. Review cũ giữ nguyên. | `_id` hiện có. **PROPOSED** index phục hồi theo `{review_source: 1, xu_reward_status: 1, _id: 1}` nếu đo được scan đáng kể. |
| `reward_xu_ledger` | Review mới dùng `_id = source_key = review:<purchase key>`. Giữ `source=review`, mức tối đa 100 Xu/review và trần ngày hiện có. Ngày tính theo thời điểm lưu review ở Việt Nam. Giữ cơ chế kiểm tra `source_key` của sổ hiện tại. | **VERIFIED-RUNTIME** Atlas có `{_id: 1}` và `{source_key: 1}` unique, cùng `{ma_kh: 1, date_vn: 1}` thường. Tác vụ review sử dụng ledger với tạo index tự động tắt. |

**Luồng dữ liệu.** Đơn hoàn tất → lấy các dòng đủ quyền → lưu lời mời trong tài khoản → khách mở CTA có CSRF → form PDP kiểm quyền lại → lưu review → ghi Xu nếu tới hạn. `Đã đánh giá` được xác định từ review `customer_order` của đúng khách, SKU, đơn và dòng tại hoặc sau thời điểm gửi. `Chưa gửi` là dòng còn quyền với lời mời chưa được lưu.

**Định nghĩa báo cáo.** Sản phẩm chờ đánh giá được đếm theo dòng còn đủ quyền và theo ngày mua. Khách đã mời được đếm distinct trong nhóm lời mời đã gửi. Ngày của nhóm lời mời là ngày gửi thành công trong tài khoản. Đánh giá nhận được tính review mua hàng theo ngày nhận, kể cả khách tự mở form. Số phản hồi trong nhóm tính theo cùng dòng đã gửi. Tỷ lệ là số dòng phản hồi chia cho số lời mời đã gửi trong nhóm lọc, hiển thị trống nếu mẫu số bằng 0. Bộ lọc trạng thái áp dụng lên dòng chờ và nhóm lời mời. Review được tính là phản hồi lịch sử nếu shop ẩn sau đó.

**Tính nhất quán Xu.** Lưu review và marker là cùng một ghi atomic. Mỗi khoản Xu cho một dòng review có một khóa sổ duy nhất. Ghi sổ và cập nhật marker là hai bước có thể khôi phục. Lệnh phục hồi mặc định chỉ đếm pending. Chế độ ghi cần `PRODUCT_REVIEW_REWARD_RECONCILIATION_ENABLED=1`, đúng tên database qua `--apply-to` và giới hạn 100 dòng mỗi lượt. Bảo đảm một khoản Xu áp dụng theo từng review. Trần ngày bước đọc/tính của ledger hiện hữu chưa được chứng minh atomic giữa nhiều khoản thưởng khác khóa. Chu kỳ của điểm danh và Video Reward giữ nguyên.

**Điều kiện kích hoạt và rollback.** Duyệt schema, rollout, truy vấn và index trên staging trước khi cấp quyền ghi Atlas. Xác minh tên database, runtime, quyền truy cập và snapshot chỉ đọc. Giữ cờ lời mời tắt khi phát hành thử code, bật có kiểm soát rồi theo dõi số lần gửi, trùng, tỷ lệ phản hồi và số Xu pending. Nếu cần rollback, tắt cờ phát lời mời và cờ CLI phục hồi, sau đó phục hồi phiên bản ứng dụng trước. Giữ collection, review, lịch sử lời mời và các khoản Xu đã ghi. Khoản pending được rà soát bằng dry-run, sau đó chỉ xử lý có chủ đích khi được duyệt. Không có thao tác rollback xóa dữ liệu.

## Email

**VERIFIED-CODE** `AuthController` nhận `email_opt_in` từ form đăng ký. `NguoiDung::insertCustomerAccount()` lưu chính sách và quyền riêng tư nhưng chưa lưu bằng chứng consent cụ thể cho email đánh giá. Chế độ hiện tại triển khai chỉ lời mời trong tài khoản.

**PROPOSED** Lưu opt-in riêng với mục đích nhận email đánh giá, thời điểm, phiên bản nội dung đồng ý và thời điểm rút lại. Worker dùng khóa riêng theo dòng đơn và kênh email, kiểm consent ngay trước khi giao cho nhà cung cấp và chỉ ghi `email_sent_at` sau xác nhận nhận gửi. Khi trạng thái nhà cung cấp không xác định, đối soát bằng mã idempotency của nhà cung cấp trước khi thử lại. Có thể gửi một email gom nhiều dòng của cùng đơn và gắn từng dòng với lần gửi đó. Liên kết dẫn vào tab yêu cầu đăng nhập, dùng CTA kiểm quyền để xác nhận đã xem. Hiển thị riêng số lần gửi theo kênh để một khách nhận hai kênh chỉ đóng góp một lần cho mẫu số theo dòng.

**BLOCKED** Gửi email thực tế cần cơ chế consent đã lưu, phương tiện gửi có đối soát và phê duyệt riêng. Lượt phát triển này gửi 0 email.

## Đối chiếu catalog Hasaki

**VERIFIED-CODE** Crawler `spiders/skinSyntaxVN/cao_hasaki_final.py` lấy mã nguồn từ nhãn mã sản phẩm, tên, thương hiệu, dung tích, giá và URL ảnh. File `data_hasaki_v9_complete.csv` có 9.199 dòng, 6.388 mã nguồn khác nhau và 1.093 mã lặp. CSV có 9.173 dòng có mã, tên và giá, 9.171 dòng có thương hiệu, 8.799 dòng có dung tích và 9.188 dòng có URL ảnh. CSV có ngành hàng/loại sản phẩm, thiếu cột phân loại biến thể độc lập. Importer `database/import_mongodb.py` mô tả một luồng nhập từ file, chưa đủ để chứng minh mã tương đương với catalog hiện hành.

**VERIFIED-RUNTIME** So trùng chính xác `ma_san_pham` trên 2.853 document Atlas và các mã của CSV được 0 kết quả. Ghép `san_pham.ma_thuong_hieu` với `thuong_hieu.ten_thuong_hieu`, chuẩn hóa tên/thương hiệu/dung tích và đếm theo mã Hasaki khác nhau cho 2.793 sản phẩm có một ứng viên, 1 có nhiều ứng viên và 59 thiếu ứng viên theo bộ tiêu chí này. Tên chuẩn hóa riêng lẻ có ứng viên cho 2.853 sản phẩm. Đây là khả năng tạo danh sách đối chiếu, chưa phải xác nhận biến thể hay mã nguồn hiện hành.

| Trường | Điều kiện xác minh trước khi dùng |
| --- | --- |
| Tên và thương hiệu | Chuẩn hóa Unicode, khoảng trắng, dấu câu, chữ hoa/thường. Đối chiếu thương hiệu đã resolve từ bảng thương hiệu. |
| SKU | Lưu mã Hasaki ngoài mã nội bộ nếu triển khai mapping sau này, ưu tiên đối chiếu barcode khi có, duyệt thủ công cụm nhiều kết quả. |
| Dung tích và phân loại | Kiểm đơn vị, số lượng đóng gói, phiên bản/màu và biến thể thực tế. Loại sản phẩm trong CSV chưa đủ để xác minh biến thể. |
| Giá | `gia_ban` là giá tại thời điểm chụp file đối chiếu. Cần thời điểm và đúng biến thể mới so giá. |
| Hình ảnh | Có thể so URL/nhận dạng sản phẩm trên ảnh. Quyền dùng ảnh cần được xác minh riêng. |

**NOT RUN** Truy xuất giá và ảnh từ website Hasaki hiện tại, xác minh giấy phép hoặc nhập dữ liệu. Không chỉnh giá, hình ảnh catalog hoặc các review hiện có.

## Kiểm thử và tình trạng Atlas

| Trạng thái | Kiểm tra và kết quả |
| --- | --- |
| PASS | Integration staging `prepare` và `verify` trong `backend/tests/integration/ProductReviewInvitationStagingTest.php`. Khách không có đơn, đơn chưa hoàn tất, SKU lặp, ID BSON hỗn hợp, dòng đã đánh giá, SKU ẩn/thiếu, sai khách/SKU, phát lời mời sau hoàn tất và thử lại đều có kiểm chứng. Snapshot review, ảnh, phản hồi, ledger và cohort được kiểm sau khi chạy Chrome. |
| PASS | Chrome/Playwright trên PHP staging ở 1440×900 và 390×844 đạt 18 kiểm tra. Dùng UI đăng nhập fixture, chuyển tab tài khoản, mở đúng lời mời, gửi review 5 sao có ảnh và tiếng Việt, thử gửi trùng, lọc sao/ảnh, kiểm trang trống, mở báo cáo Admin và trả lời review. Dashboard fixture có 1 khách, 1 lời mời đã gửi và 1 phản hồi trong nhóm. Chạy riêng phân trang tài khoản với 14 dòng fixture, kiểm trang 1 có 12 dòng, trang 2 có 2 dòng và quay lại giữ đúng tab. |
| PASS | Integration staging `prepare-recovery` và `verify-recovery`. Gây lỗi một lần sau ghi ledger và một lần trước ghi ledger. Dry-run thấy 2 pending. Hai tiến trình CLI apply cùng database staging đều hoàn thành, mỗi review có đúng một dòng ledger. Dry-run sau phục hồi thấy 0 pending. Lệnh chỉ định sai database trả exit 2. |
| PASS | `ProductReviewReadModelTest` kiểm pagination và giữ bộ lọc PDP. `RewardRulesTest`, `RewardLedgerTest`, `RewardServiceTest`, `RewardControllerTest`, `SearchRankingTest` và `home_graph_recommender_test.php` đạt. Lint PHP cho các file sửa và `git diff --check` đạt. |
| PASS | Snapshot staging trước/sau gồm SKU 990001 là 4,8/298, 990002 là 4,1/23 và 990003 là 4,5/9. Giá 39.000 ₫ và tồn 20 của mỗi fixture trùng trước/sau khi gửi review và shop phản hồi. |
| NOT RUN | Phân trang PDP nhiều trang trên Chrome, đã có kiểm thử read model và view PHP. Luồng đầy đủ Recommendation production qua HTTP/cache, BPR experiment và các E2E AI ngoài phạm vi. Router staging giới hạn endpoint, console có cảnh báo preload font và 404 service worker/AI Idol bên ngoài luồng review. |
| BLOCKED | Email thật và ghi Atlas chờ phê duyệt. Trần Xu ngày giữa các nguồn thưởng khác khóa chưa được kiểm chứng atomic. |

Ảnh từ môi trường staging cô lập gồm [desktop](../../output/playwright/product-review-invitation-desktop.png), [mobile](../../output/playwright/product-review-invitation-mobile.png) và [Admin](../../output/playwright/product-review-invitation-admin.png). Ảnh nằm trong thư mục output được Git ignore. Quy trình staging dùng MongoDB 7 tạm, cổng loopback `27097`, PHP `18979`, tắt cache ứng dụng và tách thư mục ảnh. Bộ test kiểm URI, tên database và cờ trước khi thao tác fixture.

**VERIFIED-RUNTIME Atlas chỉ đọc.** Hai lượt đọc có cùng 2.853 sản phẩm, SHA-256 của bộ `[SKU, rating, count]` là `6fc9f4bcf5a096d815880587f9477e599149469f3baa1d84348fbae10071273c`. Top 24 Bayes có SHA-256 `9aef9ad19ad69e15df5d4dc9dd6e0798086860b78deb258c8a5f5a95fee6c713` theo biểu diễn `[SKU, lượt, điểm làm tròn]` của lượt audit này. Pipeline MongoDB lấy 60 ứng viên và xếp lại theo quy tắc sản phẩm, đối chiếu Top 24 khớp tính lại ở PHP. Hai lượt đọc cùng cho 1.007.340.000 ₫ doanh thu và 7 review chưa phản hồi. Các truy vấn dùng projection, tổng hợp chỉ đọc và KPI hiện hữu, không gọi API Recommendation hoặc làm mới cache.

**VERIFIED-RUNTIME Atlas theo logic mới.** Đọc 2.823 dòng còn quyền đánh giá, 0 khách được mời, 0 lời mời đã gửi, 0 review khớp nguồn `customer_order` và mẫu số bằng 0. Catalog vẫn có đánh giá legacy như báo cáo trước. Collection `review_invitations` chưa tồn tại và số marker `xu_reward_status` trên Atlas là 0 qua hai lượt đọc. Lượt này không thực hiện ghi Atlas, tạo index, migration, seed, backfill hay sửa giá, rating/count, tồn kho và lịch sử Xu chính thức.

GitNexus trả `UNKNOWN` cho các symbol PHP lần này. Caller được truy vết trực tiếp từ hai front controller tới `TaiKhoanController::hoso()`, `QuanTriController::staffReviews()`, route gửi review và luồng cập nhật đơn Admin/Staff. Thay đổi trong model sản phẩm là phương thức đọc riêng cho review. Hàm Bayes, mô hình AI và lịch sử kết quả nghiên cứu giữ nguyên. Git index trống, HEAD không đổi.

