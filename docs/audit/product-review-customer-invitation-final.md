# SkinSyntaxVN — Đối soát lời mời đánh giá toàn bộ khách hàng

**Rollout đang dừng ở bước dry-run, ngày 30/11/2026 (UTC+7).** Trên Atlas `skinsyntax`, 2.792 dòng mua của 162 khách hàng qua được các bước đối chiếu để xét mời trong tài khoản. Số lời mời được phát, review được gửi và Xu được cấp bởi đợt này đều bằng **0**. Hai điều kiện còn chặn phát thật là lỗi trần Xu và việc người dùng chưa thể tắt hoặc bỏ qua lời mời. Báo cáo Admin cũng cần sửa mẫu số trước khi dùng để quyết định mở rộng.

## 1. Kết quả quét Atlas — VERIFIED-RUNTIME

Quét toàn bộ dữ liệu, không lọc domain. CLI mở một MongoDB snapshot session cho các phép đọc nghiệp vụ, dùng projection và ghép định danh trong bộ nhớ. Chỉ xuất tổng hợp. Kiểm tra sự tồn tại của collection theo tên thực hiện riêng sau snapshot. Tái lập từ root repo bằng `php scripts/audit_product_review_invitation_eligibility.php`. Công cụ chỉ chấp nhận chế độ đọc và không có tham số apply. [Mã dry-run](../../scripts/audit_product_review_invitation_eligibility.php)

| Trạng thái theo đơn | Số đơn | Số dòng sản phẩm |
|---|---:|---:|
| Hoàn tất | 2.118 | 2.833 |
| Đã hủy | 176 | 249 |
| Đang giao | 25 | 29 |
| Đã xác nhận | 36 | 56 |
| Chờ xử lý | 8 | 15 |
| **Tổng** | **2.363** | **3.182** |

Đối chiếu `hoa_don.ma_hoa_don/ma_kh/trang_thai` với `chi_tiet_hoa_don` theo mã đơn, mã dòng và SKU. Ưu tiên trạng thái nghiệp vụ gốc theo writer. Không có đơn nào xung đột giữa trạng thái gốc và trạng thái chuẩn hóa trong lần quét. Có 497 đơn hoàn tất có nhiều dòng. Số nhóm trùng mã đơn, trùng cặp đơn/dòng và nhóm có nhiều dòng cùng SKU trong một đơn hoàn tất đều bằng 0. Trường hợp mua lặp cùng SKU vẫn cần fixture trong staging. Dữ liệu có ngày hoàn tất đọc được ở 2.109 đơn, thiếu ở 9 đơn.

| Đối soát dòng hoàn tất | Số dòng |
|---|---:|
| Dòng do `DanhGia::reviewPurchaseRows()` trả | 2.833 |
| Có hồ sơ và SKU hiển thị, chưa có review gắn đúng dòng theo read model của mục Chờ | 2.823 |
| Còn lại sau khi kiểm thêm tài khoản khách duy nhất, SKU và định danh | 2.796 |
| Tạm giữ vì có review cũ cùng khách/SKU, chưa xác định được lần mua | 4 |
| **Ứng viên xét mời trên website** | **2.792** |
| Trong số ứng viên có / thiếu ngày hoàn tất | 2.790 / 2 |

Các lý do loại trừ được đếm một lần theo thứ tự kiểm tra. Từ 2.833 dòng, loại 2 dòng thiếu hồ sơ, 28 dòng thuộc các hồ sơ có email trùng nhau khi so sánh không phân biệt hoa thường, 7 dòng không có SKU khả dụng, và tạm giữ 4 dòng liên quan review chưa xác minh được. Tổng 41 dòng. Con số 2.823 ở báo cáo trước đo điều kiện của mục Chờ, có thể bao gồm hồ sơ chưa có tài khoản đăng nhập tương ứng. Trước và sau khi tạm giữ 4 dòng đều có 162 khách distinct. 2.792 ứng viên thuộc **2.090 đơn và 1.056 SKU**. Số ứng viên mang cờ `is_test_account=true` ở profile hoặc login là 0. Chủ dự án đã xác nhận có đơn QA trong lịch sử; cần tách danh sách QA đã biết khi chốt pilot và KPI, không phân loại người thật bằng domain hoặc bằng sự vắng mặt của cờ. Số này phản ánh quan hệ dữ liệu, chưa chứng minh khách có thể đăng nhập thành công, đã đồng ý nhận nhắc hoặc đã xem trang.

CLI dùng cùng logic chọn dòng với writer, kiểm tra SKU khả dụng bằng `SanPham::findReviewProductsBySkus()`, đối chiếu email trong bộ nhớ giữa `khach_hang` và `nguoidung` theo cách ứng dụng giải quyết danh tính, loại trường hợp có tài khoản nhân viên xung đột. CLI kiểm tra cả khóa tất định lẫn tham chiếu đơn/dòng ở lời mời hiện có. Chỉ một document hiện hữu cũng đủ giữ lại dòng để tránh phát lại trong dry-run. Khi triển khai phải kiểm tra thêm sở thích nhận lời mời ngay tại thời điểm phát.

| Review và lời mời | Số quan sát |
|---|---:|
| Document trong `danh_gia_san_pham` / `danh_gia` | 10 / 8 |
| Document chính tham chiếu được một mã review legacy | 7 |
| Document ở hai nguồn thiếu cặp đơn/dòng đầy đủ | 18 |
| Dòng hoàn tất đã xác minh có review đúng giao dịch | 0 |
| Review do writer lưu nguồn `customer_order` | 0 |
| Document lời mời / có mốc gửi / có mốc mở | 0 / 0 / 0 |

`review_invitations` chưa tồn tại tại lúc kiểm tra. Tỷ lệ chuyển đổi hiện là **—** (mẫu số 0). Lượt hiển thị thật và hành động bỏ qua chưa có sự kiện đo. Bốn dòng tạm giữ là quyết định thận trọng của dry-run. Khách vẫn có quyền theo chính sách hiện hành, và các review chưa liên kết vẫn giữ nguyên trạng thái trên PDP. Không suy ra khách đã đánh giá một dòng chỉ từ khách và SKU trùng nhau.

Ba lần chạy cùng bản CLI lúc **00:02:38–00:02:58**, **00:03:19–00:03:36** và **00:05:15–00:05:33** ngày 30/11/2026 (UTC+7) đều exit 0 và cho cùng toàn bộ số liệu. SHA-256 của file CLI là `ed89bfff67b1cba5753de7ba208e60326100ec6ef7e5bfaf82dc54fcdd6f81a4`. PHP lint đạt. CLI từ chối `--execute` và cấu hình DB local.

## 2. Đối chiếu working tree — VERIFIED-CODE

Nhánh `dev`, HEAD `73501698989c517a545b2212798aacbd5f476084`, đi trước `origin/dev` 3 commit theo Git cục bộ, index trống. Khi bắt đầu có 11 file tracked đã sửa và 18 file untracked. Các file mới thuộc lượt này là CLI dry-run, báo cáo này và hai ảnh Chrome trong thư mục output được Git ignore. Công cụ chạy độc lập với router và không được đăng ký làm job. Không sửa file nghiệp vụ có sẵn.

| Luồng | Code đang có | Việc còn thiếu để rollout |
|---|---|---|
| Tạo lời mời | `QuanTri::updateOrderStatus()` gọi `ProductReviewInvitations::inviteCompletedOrder()` sau cập nhật hoàn tất. Upsert theo khóa `purchase:<SHA-256(JSON([order,item]))>`, lưu bộ khách/đơn/dòng/SKU và `account_sent_at`. Bắt trùng khóa, giữ mốc gửi ban đầu. | Chưa có worker lịch sử, retry bền vững, cơ chế giới hạn, hoặc kiểm tra lựa chọn của khách. Không gọi lại API đổi trạng thái để phát cho đơn cũ vì API đó còn cập nhật thanh toán và có tác dụng phụ hậu xử lý. |
| Mục Chờ | `TaiKhoanController::hoso()`, `pendingItems()` và `frontend/views/review_pending.php` hiển thị ảnh, tên, phân loại nếu có, ngày đặt, mã đơn, CTA theo đúng cặp đơn/dòng. 12 dòng/trang. Danh sách đọc được ngay cả khi tắt ghi lời mời. | Thiếu tab Đã đánh giá, lịch sử, ngày hoàn tất, bỏ qua từng dòng và tắt nhắc toàn tài khoản. |
| Trạng thái | `state()` suy ra `not_sent/sent/seen/reviewed`. `account_seen_at` được ghi khi khách mở CTA đã xác thực và có CSRF. Cờ `PRODUCT_REVIEW_INVITATIONS_ENABLED` tắt trong PHP CLI được kiểm. | Chưa đo viewport. Cờ cũ bật sẽ đồng thời kích hoạt hook cho đơn mới, ngoài giới hạn batch. Tắt cờ vẫn có thể hiện badge cho document đã gửi. Pilot cần cờ phát hành và công tắc dừng thực sự chi phối cả worker và badge. |
| Gửi review | `QuanTriController::customerReviewSave()`, `DanhGia::addReview()` và `ProductReviewMedia` kiểm phiên khách, CSRF, đơn hoàn tất, đúng dòng/SKU, nội dung và ảnh. Writer ấn định `customer_order`, khóa dòng tất định và ngày giờ phía server. Ưu tiên ràng buộc một lượt dù shop ẩn review. | Staging phải kiểm lại lỗi mạng sau insert, cạnh tranh với worker, hai POST đồng thời, quyền đọc ảnh và dọn file. Form có input tối đa 5 ảnh theo validation phía server, chưa có xem trước và gỡ từng ảnh. |
| PDP | `DanhGia::getReviewStats()` giữ nguyên điểm/lượt gốc trong catalog. Điểm trung bình chi tiết, số sao và mẫu số phân bố lấy từ review chi tiết hợp lệ đang hiển thị. Trang có lọc sao/ảnh, phân trang, tên, ngày, nội dung, ảnh và phản hồi shop. Badge xác minh giao dịch ở backend. | Duy trì hai đại lượng trong báo cáo nghiệm thu. SKU 7 có điểm catalog 4,8/298 nhưng chưa có mẫu chi tiết để tính phân bố. |
| Admin | `QuanTriController::adminReviews()/staffReviews()` cùng `QuanTri` quản lý review, lọc SKU/sao/trạng thái/phản hồi, xem nguồn đơn nếu có, ảnh và phản hồi shop. 7 review đang cần shop trả lời theo KPI thực tế. | Hoàn thiện lọc ngày cho bảng review, định nghĩa “mới” theo ngày nhận, thêm các sự kiện lời mời và sửa mẫu số. Không lấy 7 làm số review chờ duyệt. |

Đã đối chiếu bốn báo cáo với source hiện tại. Báo cáo về batch QA cũ chỉ mô tả kế hoạch chờ duyệt. Phạm vi mới chỉ thu thập review do khách chủ động gửi. [Kế hoạch batch cũ](product-review-final-implementation-2026-11-29.md) · [Kiểm thử luồng khách gửi review](product-review-real-system-final-2026-11-29.md) · [Lời mời và staging](product-review-customer-invitation-2026-11-29.md) · [Read model và Atlas](atlas-review-implementation-report-2026-11-29.md)

## 3. Hai lỗi đã tái hiện — VERIFIED-TEST

| Kiểm tra | Kết quả | Tác động và điều kiện đóng lỗi |
|---|---|---|
| Trần Xu khi review và video ghi đồng thời | **FAIL**, bộ nhớ cô lập. Từ 200 Xu, hai lần cấp khác khóa cùng nhìn thấy còn 100 Xu. Cả hai cấp 100, tổng thành **400/300 Xu**. | `RewardLedger::award()` đọc tổng rồi mới insert. Unique `source_key` chống cùng khoản hai lần, chưa bảo vệ trần chung. `DanhGia::addReview()` tạo marker pending và gọi settle cả khi retry; CLI đối soát cũng gọi settle. Trước pilot, tạm ngừng Xu review ở cả luồng ghi, retry và đối soát; review phát sinh trong thời gian tắt cần trạng thái không phát thưởng để tránh truy lĩnh khi bật lại. Giữ marker và lịch sử cũ. Sửa lời hứa thưởng tại trang tài khoản. Chỉ mở lại sau khi các nguồn ghi đồng thời dùng cùng cơ chế atomic và staging chứng minh tổng ≤300. |
| Tỷ lệ Admin khi chọn trạng thái | **FAIL**, fixture gồm 2 lời mời đã gửi, 1 review khớp. `ProductReviewInvitations::summary()` trả **1/2 = 50%** ở “Tất cả” nhưng **1/1 = 100%** khi lọc `reviewed`. | `countCohort()` lọc trạng thái trước khi đếm mẫu số và thiếu hạn cuối quy kết phản hồi. Cần khóa cohort và cửa sổ quan sát trước bộ lọc của danh sách. |

Việc tắt cờ lời mời hoặc cờ reconcile không tắt Xu trong writer hiện hành. **BLOCKED** phát lời mời thật bằng build này. Phép lỗi trên chạy trong bộ nhớ và không cấp Xu chính thức.

## 4. Schema, chính sách nhắc và kế hoạch rollout — PROPOSED

1. **Phase 1, code và staging.** Hoàn thiện cờ tạm ngừng Xu review, quyền xem/bỏ qua/tắt, lịch sử và bộ đếm. Dùng chung kiểm tra dòng của writer cho hook đơn mới và worker lịch sử. Tách công tắc worker, phạm vi batch được duyệt và công tắc hiển thị/nhắc khỏi mục Chờ tự nhiên. Chứng minh tắt công tắc có hiệu lực với cả lời mời đã xếp hàng. Kiểm toán consent lưu trữ trước khi xem xét email. Pilot chỉ dùng website.
2. **Phase 2, giao dịch và chống trùng.** Đề xuất collection `review_invitations` với `_id` tất định theo cặp đơn/dòng, `customer_id` số, `order_id/order_item_id/product_id` chuỗi. Duy trì tương thích `account_sent_at/account_seen_at`. Bổ sung `state`, `created_at`, `first_displayed_at`, `reviewed_at`, `dismissed_at`, `next_reminder_at`, `reminder_count`, `batch_id`, `policy_version`. Tất cả timestamp lưu UTC. Trạng thái **pending** là đã xếp hàng, **sent** là phát thành công trong tài khoản, **viewed** là khách chủ động mở, **reviewed** là có review đúng giao dịch, **dismissed** là khách đã bỏ qua. Tách mốc hiển thị khỏi thao tác mở. Bỏ qua dừng nhắc ngay, khách vẫn tự viết từ lịch sử đơn. Nếu sau khi bỏ qua khách tự gửi review, giữ cả hai mốc sự kiện.
3. **Quyền và đồng thời.** Trước khi tạo, phát, hiển thị hoặc nhắc, kiểm lại hoàn tất, chủ đơn, dòng/SKU, nguồn review, opt-out và batch còn hoạt động. Hook, quét lại và retry dùng cùng khóa; cập nhật có điều kiện theo trạng thái hiện tại, chỉ ghi mốc lần đầu. Kiểm tra trường hợp review và worker tranh cùng dòng; yêu cầu tuần tự hóa theo khóa dòng tại điểm phát và từ chối hiển thị khi đã review. Kiểm tra mute/giới hạn đồng thời theo khách, kể cả khi hai worker xử lý hai dòng khác nhau. Dùng lịch sử gửi thành công để khôi phục sau mất xác nhận, tránh tăng bộ đếm hai lần.
4. **Quyền lựa chọn và index.** Đề xuất lưu sở thích riêng theo `customer_id` với `in_app_enabled`, mốc đổi lựa chọn và mốc sớm nhất được nhắc tiếp theo. Chỉ tài khoản đã xác thực sửa được tùy chọn của mình qua CSRF. Index dự kiến trên lời mời gồm `_id` unique, `{state, next_reminder_at}` cho worker, `{customer_id, state}` cho trang tài khoản và `{account_sent_at, product_id}` cho cohort. Đo `explain` trên staging và trình danh sách chính xác trước khi tạo. Giữ email/SMS và kênh ngoài web tắt; lựa chọn marketing hoặc quyền riêng tư chung chưa xác minh là consent mời đánh giá.
5. **Phase 3, pilot sau duyệt riêng.** Chạy lại dry-run, lập manifest hạn chế quyền truy cập gồm khóa dòng, collection, hành động và số lượng dự kiến. Loại dòng đã thay đổi kể từ snapshot. Đề xuất nhóm đầu tối đa **10 khách, 30 dòng, 5 khách/phút**, quan sát **48 giờ** trước khi xét batch tiếp theo. Không bật hook mọi khách chỉ để chạy pilot. Đơn hoàn tất trước đây được xử lý bằng phép đọc lịch sử. Đơn mới và lịch sử dùng chung khóa.
6. **Nhịp thông báo để duyệt.** Đơn có ngày hoàn tất bắt đầu xét sau **48 giờ**, hiển thị lời mời mới từ **09:00 đến trước 20:00 giờ Việt Nam**. Cho phép tối đa **1 thông báo gộp/khách trong 7 ngày trượt**, các dòng khác vẫn có trong mục Chờ. Đề xuất tối đa **1 lần nhắc**, sớm nhất 7 ngày sau lần phát thành công và trước ngày 30, chỉ với lời mời ở trạng thái `sent` chưa được mở, khi khách chưa tắt, bỏ qua hoặc đánh giá. Duy trì nhắc lại ở trạng thái tắt đến khi chính sách được duyệt. Hai dòng thiếu mốc hoàn tất vẫn xuất hiện trong danh sách xét quyền, tách khỏi lịch phát tự động chờ quyết định riêng. Không dùng ngày đặt hoặc ngày thanh toán để điền mốc thiếu.
7. **Tạm dừng và rollback.** Mỗi batch có mã lần chạy, phiên bản chính sách, danh sách tác động nội bộ và số dự kiến/thực tế cho từng trạng thái. Log vận hành chỉ ghi mã batch và tổng theo lý do. Chụp trước/sau số dòng đủ điều kiện, số mời unique, các mốc trạng thái, số review/Xu và checksum bảo toàn. Dừng ngay khi xuất hiện lời mời trùng, sai chủ/SKU, phát sau mute/dismiss, cấp Xu, hoặc đối soát lệch. Dừng worker và badge/nhắc theo batch, giữ document đã phát và sự lựa chọn của khách để đối soát; chỉ vô hiệu hóa các lời mời của chính batch bằng điều kiện so khớp phiên bản sau phê duyệt. Khách tiếp tục tự đánh giá từ lịch sử. Mở rộng batch cần số liệu và quyết định tiếp theo của chủ dự án.

## 5. Cách đo Admin để duyệt — PROPOSED

| Chỉ số | Đơn vị và thời điểm |
|---|---|
| Khách đủ điều kiện, dòng chờ | Số khách distinct và số khóa đơn/dòng còn quyền ở cùng snapshot. Tách số xét được để phát, số đang mute, số tạm giữ và số thiếu mốc gửi. |
| Lời mời tạo / phát / hiển thị / xem / bỏ qua | Đếm khóa lời mời distinct theo mốc tạo, phát thành công, hiển thị lần đầu, mở CTA và bỏ qua. Đếm khách mời bằng distinct customer trong nhóm đã phát. Đề xuất ghi nhận hiển thị khi mục mời ở trong viewport ít nhất 50% trong 1 giây, qua request đã xác thực chỉ ghi lần đầu. |
| Tổng review được gửi | Đếm review nguồn `customer_order` hợp lệ theo thời điểm gửi, kể cả khách tự vào PDP. Review nguồn cũ thiếu liên kết giữ riêng. Shop ẩn review sau đó vẫn giữ sự kiện khách đã gửi. |
| Chuyển đổi lời mời thành review | Mẫu số là số lời mời distinct phát thành công trong khoảng chọn `[từ, đến)`, theo SKU và batch. Tử số là các khóa trong mẫu số có review cùng khách/đơn/dòng/SKU trong `[lần gửi đầu, lần gửi đầu + 30 ngày)`. Chốt tỷ lệ ở các cohort đã đủ 30 ngày tại thời điểm báo cáo, ghi riêng cohort còn mở. Nhắc lại không tạo mẫu số mới. Lọc bảng theo trạng thái, bỏ qua hoặc shop ẩn không loại khách khỏi mẫu số lịch sử. Mẫu số 0 hiển thị **—**. |

## 6. Kiểm thử và bằng chứng bảo toàn

- **PASS, dry-run Atlas.** Kiểm được tổng số dòng theo trạng thái, phân hoạch lý do loại, tập ứng viên theo khóa dòng, review legacy và trạng thái collection. Không đưa định danh khách, email hay nội dung review vào output.
- **PASS, test cô lập.** Chạy 9 bộ PHP với 249 kiểm tra đạt. Kết quả từng bộ gồm `ProductReviewReadModelTest` 21, `RewardRulesTest` 16, `RewardLedgerTest` 14, `RewardServiceTest` 24, `RewardControllerTest` 11, `AdminDashboardAnalyticsTest` 9, `BrokenRoutesWiringTest` 87, `SearchRankingTest` 37 và `home_graph_recommender_test` 30. Hai lỗi tái hiện trong mục 3 là các phép thử riêng.
- **PASS, Chrome trên template PDP với fixture GET-only.** Chrome 158.0.8127.38 qua Playwright chạy 16 kiểm tra tại 1440×900 và 390×844, gồm SKU 7 và 6375 theo fixture, lọc sao/ảnh, tải ảnh, điều hướng 8+1 giữ bộ lọc và giới hạn chiều rộng. Lần đầu assertion lọc 5 sao chạy trước khi trang đích tải xong; chạy lại chờ đúng URL và sự kiện load rồi cả 16 đạt. Đây là kiểm tra browser của template hiện tại. [Ảnh desktop](../../output/playwright/review-invitation-dryrun-pdp-sku7-20261130-desktop.png) · [Ảnh mobile](../../output/playwright/review-invitation-dryrun-pdp-sku7-20261130-mobile.png)
- **DOCUMENTED, staging đã chạy ở đợt trước.** Báo cáo ghi 18 kiểm tra Chrome qua luồng đăng nhập fixture, mục Chờ, CTA, gửi và phản hồi trên staging cô lập. Ảnh là phần màn hình được cắt từ viewport staging. [Ảnh mục Chờ desktop](../../output/playwright/product-review-invitation-desktop.png) · [Ảnh mục Chờ mobile](../../output/playwright/product-review-invitation-mobile.png) · [Ảnh Admin](../../output/playwright/product-review-invitation-admin.png)
- **NOT RUN trong lượt này.** Chrome đăng nhập với tài khoản khách, POST đánh giá, upload hoặc phản hồi shop vào Atlas, kích hoạt worker, phát lời mời, tắt/nhắc hoặc gửi qua kênh ngoài. Chuỗi E2E mới trên staging, dọn ảnh sau lỗi, đồng thời, đăng nhập sai chủ/SKU và đo cohort đủ 30 ngày cần thực hiện trước pilot. Chưa chạy lại BPR, cache hay endpoint Recommendation production.
- **BLOCKED trước phát thật.** Chưa có worker/opt-out/giới hạn chạy được, chưa khóa toàn bộ đường cấp Xu review, KPI chuyển đổi còn sai theo trạng thái. Chưa có cơ sở để báo PASS cho rollout toàn hệ thống.

Bộ chỉ số bảo toàn đọc hai lần, lần thứ hai lúc **00:02:47–00:02:52 (UTC+7)**. Các giá trị và hash trùng nhau giữa hai lần đọc. Kết quả gồm 2.853 sản phẩm, SHA-256 của bộ [SKU, rating, count] `6fc9f4bcf5a096d815880587f9477e599149469f3baa1d84348fbae10071273c`; Top 24 Bayes `9aef9ad19ad69e15df5d4dc9dd6e0798086860b78deb258c8a5f5a95fee6c713` với pipeline 60 ứng viên khớp khi tính lại bằng PHP. Doanh thu theo dashboard 1.007.340.000 ₫, 7 đánh giá chưa phản hồi. Ledger có 5 document, tổng 50 Xu, 0 nguồn review. Số marker Xu trên review bằng 0. Cả `review_invitations` và `review_sequences` chưa tồn tại khi đọc. Index Atlas hiện có unique `_id` trên các collection đã kiểm, thêm unique `source_key` trên ledger và index thường `{ma_kh, date_vn}`. Không có unique index theo cặp đơn/dòng trên `chi_tiet_hoa_don`; dry-run đã kiểm dữ liệu trùng trực tiếp.

## 7. QUESTIONS_FOR_REVIEW

| Quyết định của chủ dự án | Phương án A (đề xuất) | Phương án B và đánh đổi |
|---|---|---|
| Có phát thông báo chủ động cho 4 dòng cùng khách/SKU với review cũ nhưng thiếu khóa đơn/dòng không? | Giữ ngoài danh sách phát chủ động, vẫn cho phép khách tự vào mục Chờ. Giảm nguy cơ mời đánh giá lại; có thể bỏ lỡ lần mua khác hợp lệ. | Phát theo quyền hiện hành của writer. Bao phủ đủ 2.796 dòng đạt kiểm tra tài khoản/SKU, nhưng 4 dòng có khả năng gây lời mời lặp về cùng giao dịch. |
| Có đưa 2 dòng thiếu ngày hoàn tất vào lịch phát không? | Giữ ở mục Chờ và chờ phê duyệt nhóm lịch sử riêng. Không thể xác minh điều kiện chờ 48 giờ. | Khi duyệt batch lịch sử, bắt đầu đếm 48 giờ từ lần đầu quan sát trạng thái hoàn tất và dùng trường thời gian quan sát riêng. Bao phủ thêm dòng mua, nhưng mốc gửi không đo độ trễ kể từ ngày mua hoàn tất trong thực tế. |

Dữ liệu tối thiểu để phản biện gồm `{ma_hoa_don, ma_chi_tiet_hoa_don, ma_kh, ma_san_pham}` của dòng mua và `{ma_khach_hang, ma_san_pham}` có trên những review thiếu cặp đơn/dòng. Không có cơ sở tự điền giá trị cho hai trường thiếu. `DanhGia::reviewPurchaseKey()` kiểm `$orderId !== '' && $orderItemId !== ''` trước khi sinh khóa. `auditReviews()` và `runInvitationAudit()` giữ các trường hợp chưa phân giải cho chủ dự án quyết định. [Model review](../../backend/app/models/DanhGia.php) · [Truy vấn dry-run](../../scripts/audit_product_review_invitation_eligibility.php)

**Bước cần quyết định.** Duyệt chính sách phát/nhắc và cách xử lý 4 dòng legacy cùng 2 dòng thiếu ngày. Tiếp theo là triển khai, kiểm thử trên staging và trình manifest trước/sau có phạm vi cụ thể cho pilot. Việc duyệt chính sách chưa kích hoạt tác vụ nào trên Atlas.
