# Nghiệm thu staging lời mời đánh giá, 30/11/2026

Nhánh `dev`, HEAD `73501698989c517a545b2212798aacbd5f476084`. Phạm vi nghiệm thu là batch website với manifest tối đa 10 khách và 30 dòng. Cờ phát và cờ thưởng review mặc định tắt. Các phép thử ghi chỉ dùng MongoDB staging cô lập. [Baseline trước triển khai](product-review-customer-invitation-final.md)

## Thay đổi trong lượt này

| Phạm vi | File | Hành vi |
|---|---|---|
| Sổ Xu | `backend/app/models/RewardLedger.php`, `backend/app/services/ProductReviewReward.php`, `backend/app/models/DanhGia.php`, `scripts/reconcile_product_review_xu.php`, `backend/tests/unit/RewardLedgerTest.php` | Review, video, điểm danh và mốc nhiệm vụ cùng đi qua `RewardLedger::award()`. Transaction ghi vào guard chung theo khách/ngày, đọc cả ledger lịch sử của ngày đó, cắt khoản cấp tại trần 300 rồi insert cùng transaction. Lỗi tranh chấp được driver retry. Review mới lưu `disabled` khi cờ tắt. Chỉ marker `pending` được xét cấp. Retry, ledger và reconcile kiểm cờ. |
| Worker và thống kê | `backend/app/services/ReviewInvitationDelivery.php`, `ProductReviewInvitations.php`, `ReviewInvitationEligibilityAudit.php`, `scripts/process_review_invitations.php`, `scripts/audit_product_review_invitation_eligibility.php` | Audit quét đơn lịch sử. Worker chỉ xử lý các dòng trong manifest đã kích hoạt, kiểm lại quan hệ hồ sơ–login–đơn–dòng–SKU, trạng thái, ngày hoàn tất, legacy, review và lựa chọn của khách. Hook hoàn tất dùng cùng bộ xử lý. Hai phase prepare/publish tách rời. Khóa theo khách đồng bộ worker, xem/bỏ qua/tắt và writer; cập nhật batch bên trong transaction để phối hợp dừng. |
| Tài khoản / Admin | `backend/app/controllers/TaiKhoanController.php`, `frontend/views/hoso.php`, `frontend/views/review_pending.php`, `frontend/views/admin/review_invitation_metrics.php` | Mục Chờ, Đã đánh giá và Lịch sử. Một thông báo gộp cho lần phát, bỏ qua theo dòng và bật/tắt theo tài khoản đã xác thực với CSRF. Ghi nhận hiển thị lần đầu khi mục vào viewport, mở khi khách bấm CTA. Thời gian trên thẻ là mốc sớm nhất có thể nhắc. Admin có số liệu theo sự kiện, số khách tắt và cohort đã đủ/chưa đủ 30 ngày. |
| Hạ tầng test | `backend/tests/integration/reviewPilotFixture.php`, `reviewPilotRouter.php`, `e2e/run-review-invitation-staging.js`, `e2e/review-invitation-pilot.playwright.js` | MongoDB 7 replica set `reviewStage` trên `127.0.0.1:27105`, PHP trên `127.0.0.1:18983`. Tài khoản fixture, mật khẩu ngẫu nhiên, upload tạm. Chrome dùng front controller PHP thực của ứng dụng. |

GitNexus báo CRITICAL cho `RewardLedger` trên index cũ và UNKNOWN với một số symbol PHP. Đã rà caller thực tế trong `RewardService`, `VideoWatchController`, `DanhGia`, `HoaDon`, controller tài khoản và Admin. Việc đọc số dư/điểm từ ledger vẫn tính các khoản lịch sử. Transaction ghi Xu yêu cầu MongoDB hỗ trợ transaction; không hạ xuống đường cấp ngoài transaction khi MongoDB chính thức thiếu khả năng này.

## Bằng chứng staging

| Trạng thái | Phép kiểm chứng | Kết quả |
|---|---|---|
| PASS — VERIFIED-TEST | Hai tiến trình PHP thật, `ProductReviewReward::settle()` và `RewardService::awardVideoXu()` cùng khách/ngày, bắt đầu theo mốc đồng bộ | Từ 250 Xu, review 50, video 0, cuối cùng 300 Xu; chỉ một khoản cấp thêm. Bật thưởng review chỉ trong các tiến trình thử tranh chấp. |
| PASS — VERIFIED-TEST | Hai worker prepare và hai worker publish xử lý cùng manifest | Mỗi cặp trả 0 và 6. DB có 6 lời mời duy nhất, 1 thông báo gộp ban đầu. Retry giữ số lượng. |
| PASS — VERIFIED-TEST | 48 giờ, múi giờ Việt Nam, 7 ngày, giới hạn nhắc và hạn 30 ngày | Trong 48 giờ đầu chưa tạo lời mời. Trước 09:00, từ 20:00, chưa đủ 7 ngày hoặc tới ngày 30 đều phát 0. Một dòng còn quyền nhận đúng một lần nhắc; lượt chạy sau đó phát 0. Kiểm riêng dòng đã xem, đã bỏ qua, đã review và tài khoản tắt nhắc. |
| PASS — VERIFIED-TEST | Chrome thật, desktop 1440×900, tablet 768×1024 và mobile 390×844 | Đăng nhập qua form, mở đúng đơn/dòng, tải ảnh fixture, gửi đủ năm mức sao, thử gửi trùng từ form cũ. Đơn hủy và đang giao vắng khỏi mục Chờ. Cùng SKU ở nhiều lần mua được xử lý độc lập. Tài khoản khác không có form cho dòng của người mua. |
| PASS — VERIFIED-TEST | Khách chủ động đánh giá sau khi bỏ qua | Năm review của tài khoản mua, năm marker disabled, 0 Xu cho tài khoản đó. Review vẫn lưu, giữ cả mốc bỏ qua lẫn mốc đã đánh giá. Thử settle lại sau bật cờ trả 0. |
| PASS — VERIFIED-TEST | Admin và cohort | Chrome đổi filter vẫn giữ 6 lời mời phát. Integration với thời điểm fixture của 2 lời mời đã đủ 30 ngày và 4 chưa đủ cho 1 chuyển đổi đúng hạn, luôn 1/2 = 50% khi lọc tất cả, reviewed, dismissed. Mẫu số 0 hiển thị —. |
| PASS — VERIFIED-TEST | Rollback | Lệnh `pause` cập nhật đúng một batch staging. Sau pause worker trả 0, nhãn mời biến mất, vẫn giữ quyền mua chưa dùng, 5 review và 2 sự kiện gộp (lần đầu và một lần nhắc). Hash đơn, dòng đơn và các trường giá/tồn/rating/count của catalog khớp trước/sau. |
| PASS — VERIFIED-TEST | Hồi quy | PHP lint cho 27 file PHP thay đổi/chưa track tại thời điểm kiểm, `git diff --check`, 2 file Node kiểm cú pháp. Đã chạy unit read model 21, RewardRules 16, RewardLedger 14, RewardService 24, RewardController 11, Admin analytics 9, SearchRanking 37, SimilarProducts 41, Routine 10, VideoWatchXuGate 8, route wiring 87, cùng các bộ live logic và home graph recommender. |
| NOT RUN | Production/Atlas | Luồng gửi review, lời mời, cấp Xu, scheduler, email/SMS, BPR và triển khai production. Không có kết quả E2E production. |

Ảnh là vùng giao diện ứng dụng do Chrome chụp trên staging. [Desktop](../../output/playwright/review-pilot-desktop.png) · [Tablet](../../output/playwright/review-pilot-tablet.png) · [Mobile](../../output/playwright/review-pilot-mobile.png) · [Admin](../../output/playwright/review-pilot-admin.png)

Để chạy lại trên staging có replica set như trên, dùng `node e2e/run-review-invitation-staging.js` tại repo root, giữ cổng 18983 trống. Runner khởi động và dừng PHP, chọn namespace staging mới, gieo fixture và chỉ dùng Chrome trên loopback. Hai snapshot của runner so sánh trực tiếp hash trong cùng lượt. IDs do MongoDB tạo khiến hash giữa hai lượt staging độc lập có thể khác nhau.

### Snapshot sau lượt Chrome và rollback

Runner trả exit 0. Trên staging có 6 lời mời đã phát, 1 lời mời được ghi nhận hiển thị trong viewport, 4 lời mời được khách mở, 1 bị bỏ qua và 5 dòng được đánh giá. Các số này đếm những sự kiện khác nhau và một dòng có thể xuất hiện ở nhiều nhóm. Có 1 dòng nhận nhắc, tổng cộng 2 thông báo gộp. Chrome đã chờ HTTP 204 của hành động ghi nhận hiển thị. Tài khoản mua có 5 review mang trạng thái thưởng `disabled` và 0 Xu. Một phép thử bổ sung dùng dữ liệu riêng xác minh dòng đã xem hoặc bỏ qua vẫn ngừng nhắc ngay cả khi chưa gửi review.

Hash trước và sau trong cùng lượt staging trùng nhau trên `hoa_don` (`7fe02a6dc4d99413978761953a1fe45d5d49d302a6c234c9645528cdbe32f8ee`), `chi_tiet_hoa_don` (`ef57826b3be09b23955a666274b507a6d24fe2abdc0d544fc43bd8a981b7a6e4`) và projection catalog (`a88a4ae0d4672154535a8028cb75faa00897c0c197125fd7e5467fe94c9e92b4`).

## Atlas và manifest chờ phê duyệt

**VERIFIED-RUNTIME.** Hai lượt đọc toàn bộ đến 00:25 và 00:27 giờ Việt Nam cùng cho 2.792 dòng, 162 khách, 2.090 đơn và 1.056 SKU. Có 4 dòng tạm giữ vì chưa xác định được lần mua của review legacy. Trong 2.792 ứng viên có 2 dòng thiếu ngày hoàn tất, 2.790 dòng có ngày. Hai lượt đối chiếu bảo toàn cho kết quả sau.

| Dữ liệu chính thức | Trước | Sau |
|---|---:|---:|
| Catalog | 2.853 | 2.853 |
| Review chính / legacy | 10 / 8 | 10 / 8 |
| Lời mời / marker Xu review | 0 / 0 | 0 / 0 |
| Doanh thu dashboard | 1.007.340.000 ₫ | 1.007.340.000 ₫ |
| Review chưa phản hồi | 7 | 7 |

SHA-256 của [SKU, rating, count] là `6fc9f4bcf5a096d815880587f9477e599149469f3baa1d84348fbae10071273c`. Top 24 Bayes từ 60 ứng viên khớp phép tính PHP ở cả hai lần, SHA-256 `9aef9ad19ad69e15df5d4dc9dd6e0798086860b78deb258c8a5f5a95fee6c713`. Collection lời mời chưa tồn tại trên Atlas. Phiên này ghi 0 document, gửi 0 thông báo, tạo 0 review và cấp 0 Xu trên Atlas.

Manifest riêng lưu ngoài webroot và repo tại `%LOCALAPPDATA%/SkinSyntaxVN/review-pilot/review-pilot-20261130.json`. Đã kiểm file chứa **10 khách, 30 dòng, 0 khóa đơn/dòng trùng**, `active=false`, SHA-256 `4daa2cf70c99a4a7a0ee23a93f6a8ba170029c88f36922aa5a656e0cce486a9a`. Mỗi dòng chỉ có mã khách, đơn, dòng và SKU. Đã loại khách của đơn QA đã biết, cờ tài khoản test, dòng thiếu ngày và legacy chưa phân giải. Không lọc domain. Danh sách này là ảnh chụp để xét duyệt, quyền thực tế phải được kiểm lại ngay khi chạy.

## Kế hoạch pilot chờ duyệt riêng

1. Trước kích hoạt, đối chiếu lại manifest, cờ opt-out, ngày hoàn tất, mã build, backup và quyền transaction trên Atlas. Chạy giới hạn một batch. Giữ `PRODUCT_REVIEW_XU_ENABLED=0`; lịch sử Xu dùng nguyên dữ liệu sổ hiện tại. Không có kênh email/SMS trong worker.
2. Thuộc phạm vi ghi cần duyệt: một document điều khiển trong `review_invitation_batches`; tối đa 30 document `review_invitations`; lựa chọn, khóa và mốc phát theo khách ở `review_invitation_preferences`; sự kiện phát thành công ghi vào `review_invitation_events`. Tất cả dùng khóa `_id` hiện hữu hoặc khóa tất định. Nếu có giao dịch cấp Xu qua các nguồn đang hoạt động, bản mới sử dụng thêm `reward_day_guards` theo khách/ngày. Chưa tạo collection/index nào trên Atlas trong đợt này.
3. Sau phê duyệt và triển khai riêng, nạp duy nhất bản manifest đã đối soát rồi cho phép batch hoạt động. Chạy CLI prepare và publish theo lịch của môi trường website, mỗi lần truyền chính xác batch ID và tên DB. Mỗi lượt kiểm lại điều kiện từ dữ liệu hiện hành. Trần pilot 5 khách/phút trong batch, một thông báo gộp mỗi khách mỗi 7 ngày. Theo dõi 48 giờ; công tắc cấp thưởng review là quyết định độc lập.
4. Khi cần dừng, ngừng scheduler, chạy `php scripts/process_review_invitations.php pause <batch-id> <database>`, kiểm `active=false`, số sự kiện ngừng tăng và mục Chờ vẫn hoạt động. Giữ lại dữ liệu đối soát và lựa chọn của khách. Nếu cần thay đổi hạ tầng hay nâng giới hạn, duyệt đợt riêng.

Chưa có lịch chạy production. Chưa đo tải dài ngày hoặc diễn tập mất primary/failover Atlas. Báo cáo staging dùng thời gian điều khiển cho nhắc sau 7 ngày và cohort 30 ngày. Dữ liệu production không có lời mời nên chưa đo được tỷ lệ chuyển đổi kinh doanh.
