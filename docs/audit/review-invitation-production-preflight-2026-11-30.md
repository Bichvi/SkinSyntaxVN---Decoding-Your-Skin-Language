# Preflight pilot lời mời đánh giá trên production — 30/11/2026

**Dữ liệu đủ điều kiện cho 10 khách và 30 dòng. Triển khai lên website và kích hoạt pilot đều BLOCKED.** Atlas xác nhận các dòng trong manifest còn đủ quyền. Kết nối từ workspace tới website và VPS hết thời gian chờ. Cần xác minh build và cấu hình đang chạy, đồng thời thu hẹp các đường ghi của gói ứng viên trước khi đưa vào luồng phục vụ khách.

Lượt này ghi **0 document**, tạo **0 collection/index**, phát **0 lời mời** và cấp **0 Xu**. Manifest gốc giữ `active=false`. Atlas chưa có document batch tương ứng. Git index trống. Chưa commit, push, merge hoặc deploy.

## 1. Git và nguồn đối chiếu

Nhánh workspace `dev`, HEAD `73501698989c517a545b2212798aacbd5f476084`. Lượt `git ls-remote` xác nhận `origin/dev` tại `2e578cde939cdfed408c7ab8fd9fcf198fd69cd7` và `origin/main` tại `7800dd8c3bf2f16c3014803003572ca8664c9cca`. Các ref Git này phản ánh repository.

`git status --porcelain=v1 -uall` được đọc toàn bộ. Snapshot sau bước rà có 35 file tracked sửa, 34 file untracked trước khi tạo báo cáo, và số mục đã stage bằng 0. Ngoài review còn có thay đổi ở AI graph, khảo sát, báo cáo luận văn, CSS, header, navigation và storefront. Bản review đã nghiệm thu cũng nằm trong working tree. Đường dẫn và hash ứng viên bên dưới phục vụ chọn từng file/hunk khi có baseline runtime. Lượt preflight chỉ thêm báo cáo này vào repo. [Nghiệm thu staging](review-invitation-staging-acceptance-2026-11-30.md) · [Baseline dry-run](product-review-customer-invitation-final.md)

## 2. Manifest và kiểm tra từng dòng — VERIFIED-RUNTIME

Manifest gốc `%LOCALAPPDATA%/SkinSyntaxVN/review-pilot/review-pilot-20261130.json`. Batch ID `review-pilot-20261130`, policy `v1`, `active=false`. Hash SHA-256 chính xác là `4daa2cf70c99a4a7a0ee23a93f6a8ba170029c88f36922aa5a656e0cce486a9a`. Có 10 mã khách duy nhất, 30 dòng và 0 cặp `order_id/order_item_id` trùng. Các bí danh KH01–KH10 dùng theo thứ tự xuất hiện. Báo cáo dùng mã đơn, mã dòng và SKU để đối chiếu từng dòng. Quan hệ với mã khách lấy từ manifest riêng.

PHP CLI dùng kết nối SRV Atlas đã cấu hình cho workspace và DB `skinsyntax`. Trong snapshot chung lúc **00:46:19–00:46:39 UTC+7**, mỗi dòng đạt đủ 13 kiểm tra: một đơn, đúng chủ, hoàn tất theo trường nghiệp vụ gốc và không xung đột trạng thái chuẩn hóa, một dòng đơn, đúng SKU, SKU hiển thị duy nhất theo bộ lọc catalog, được model quyền đánh giá chấp nhận, tài khoản ghép duy nhất, không có review chặn, không có lời mời cũ/mới, chưa tắt, chưa bỏ qua, hoàn tất ít nhất 48 giờ. Phép tính dùng mốc hoàn tất lưu tại đơn, theo giờ Việt Nam. Tài khoản QA đã biết và tài khoản gắn cờ test nằm ngoài nhóm pilot. Không có lọc theo domain.

| # | Khách | Mã đơn | Mã dòng | SKU | Ngày hoàn tất UTC+7 | Atlas |
|---:|---|---:|---:|---:|---|---|
| 1 | KH01 | 31 | 37 | 5689 | 2026-05-30 | Đạt |
| 2 | KH02 | 500001 | 500001 | 4637 | 2026-08-19 | Đạt |
| 3 | KH02 | 500001 | 500002 | 835 | 2026-08-19 | Đạt |
| 4 | KH02 | 500001 | 500003 | 45 | 2026-08-19 | Đạt |
| 5 | KH03 | 500002 | 500004 | 4650 | 2026-08-18 | Đạt |
| 6 | KH04 | 500005 | 500013 | 777 | 2026-08-19 | Đạt |
| 7 | KH04 | 500005 | 500014 | 3102 | 2026-08-19 | Đạt |
| 8 | KH05 | 500006 | 500015 | 124 | 2026-08-17 | Đạt |
| 9 | KH06 | 500007 | 500016 | 1816 | 2026-08-19 | Đạt |
| 10 | KH07 | 500008 | 500017 | 2770 | 2026-08-16 | Đạt |
| 11 | KH08 | 500009 | 500018 | 5371 | 2026-08-16 | Đạt |
| 12 | KH08 | 500009 | 500019 | 4476 | 2026-08-16 | Đạt |
| 13 | KH08 | 500009 | 500020 | 3342 | 2026-08-16 | Đạt |
| 14 | KH08 | 500009 | 500021 | 1481 | 2026-08-16 | Đạt |
| 15 | KH09 | 500010 | 500022 | 6358 | 2026-08-16 | Đạt |
| 16 | KH10 | 500011 | 500023 | 2137 | 2026-08-19 | Đạt |
| 17 | KH10 | 500011 | 500024 | 1707 | 2026-08-19 | Đạt |
| 18 | KH04 | 500049 | 500097 | 193 | 2026-08-19 | Đạt |
| 19 | KH04 | 500049 | 500098 | 3086 | 2026-08-19 | Đạt |
| 20 | KH04 | 500049 | 500099 | 1478 | 2026-08-19 | Đạt |
| 21 | KH05 | 500058 | 500112 | 510 | 2026-08-19 | Đạt |
| 22 | KH03 | 500071 | 500135 | 3230 | 2026-08-18 | Đạt |
| 23 | KH03 | 500071 | 500136 | 2748 | 2026-08-18 | Đạt |
| 24 | KH03 | 500071 | 500137 | 2407 | 2026-08-18 | Đạt |
| 25 | KH03 | 500071 | 500138 | 103 | 2026-08-18 | Đạt |
| 26 | KH10 | 500086 | 500168 | 472 | 2026-08-18 | Đạt |
| 27 | KH10 | 500086 | 500169 | 1551 | 2026-08-18 | Đạt |
| 28 | KH10 | 500086 | 500170 | 2770 | 2026-08-18 | Đạt |
| 29 | KH10 | 500104 | 500199 | 195 | 2026-08-20 | Đạt |
| 30 | KH10 | 500104 | 500200 | 60 | 2026-08-20 | Đạt |

**10 khách / 30 dòng hợp lệ. Loại 0 và bổ sung 0.** Quét lại toàn bộ Atlas trong cùng session thấy 2.833 dòng ở 2.118 đơn hoàn tất. Có 2.792 dòng ứng viên cấu trúc của 162 khách, thuộc 2.090 đơn và 1.056 SKU. Bốn dòng có cùng khách/SKU với review lịch sử thiếu liên kết giữ nguyên quyết định tạm giữ. Hai dòng thiếu ngày hoàn tất trong tập 2.792 vẫn nằm ngoài lịch tự động. Cả sáu đều ngoài manifest. Hai nguồn có 10 review chính và 8 legacy. 18 document thiếu cặp đơn/dòng đầy đủ, 7 tham chiếu migration khớp và 0 review có nguồn `customer_order`. Số lời mời trên Atlas là 0. [Read model và phép quét tổng hợp](../../backend/app/services/ReviewInvitationEligibilityAudit.php)

## 3. Production runtime và kiểm tra an toàn

DNS hiện trỏ website tới địa chỉ VPS từng ghi nhận. Hai lượt HEAD tài nguyên tĩnh qua HTTPS hết thời gian kết nối cổng 443. SSH batch mode với kiểm host key chặt tới cổng 22 cũng hết thời gian kết nối, trước bước đăng nhập. Đây là giới hạn kết nối từ workspace. Tài liệu production trước đó ghi VPS `main@490e7c7ebfdf78784c76c6b2365e7cd965ee31c7` kèm nhiều bản vá bind mount thủ công. Cần đọc fingerprint trong container đang phục vụ, kể cả khi Git HEAD VPS vẫn là commit đó. [Bằng chứng production lịch sử](../production-final-acceptance.md)

| Mục | Bằng chứng hiện tại | Trạng thái |
|---|---|---|
| Website đang chạy branch/commit/image nào | Hết thời gian chờ HTTPS và SSH. Ref Git VPS cũ chỉ là bằng chứng lịch sử. Cần branch, HEAD, digest image, mount và hash file đang phục vụ. | **BLOCKED** |
| PHP runtime và MongoDB extension | Dockerfile trong repo khai báo PHP 8.2 FPM và extension MongoDB. Phiên bản PHP, driver, Composer library và khả năng CLI ở production chưa đọc được. | **BLOCKED** |
| Database và kết nối | CLI workspace đọc Atlas `skinsyntax` qua SRV. Việc FPM ở production dùng cùng target và role cần đối chiếu tại container bằng kết quả khớp/không khớp, giữ kín URI. | **PASS** Atlas từ workspace. **BLOCKED** đối chiếu FPM. |
| Topology / transaction | `hello` báo replica set, 3 member, logical session 30 phút và max wire version 25. Transaction chỉ đọc đọc được catalog và đơn rồi hủy. Lệnh đọc FCV bị Atlas từ chối mã 8000. Không kiểm commit ghi hoặc quyền actor production. | **PASS** transaction đọc. **BLOCKED** FCV/quyền ghi production. |
| Storage ảnh | Repo mount `uploads_data` vào `/var/www/html/public/uploads`, Nginx đọc volume. Entrypoint chuẩn bị thư mục và có thể đổi quyền volume khi khởi động. Cần kiểm mount FPM/Nginx, quyền ghi, file tồn tại và URL ảnh thực. | **BLOCKED** runtime. |
| Timezone | PHP code đặt `Asia/Ho_Chi_Minh`. Worker đổi đồng hồ sang timezone này và lưu timestamp BSON UTC. Giờ OS, FPM, scheduler chưa đọc được. | **BLOCKED** runtime. |
| Supervisor, cron, systemd và CLI | Chưa thấy worker review được khai báo trong Compose/workflow của repo. Chưa đọc lịch và tiến trình tại VPS. | **BLOCKED** runtime. |
| Backup | Có hồ sơ backup code/mount của các đợt cũ. Chưa xác nhận snapshot/PITR gần nhất, quyền restore và phạm vi backup volume hiện tại. | **BLOCKED** runtime. |
| Cờ và batch | Source mặc định tắt nếu env không bằng `1`. Atlas chưa có batch/collection lời mời. Giá trị cờ thực tế trong FPM, CLI/scheduler còn thiếu. Code worker dùng thông báo trong tài khoản và không có tác vụ email/SMS. | **PASS** manifest/Atlas. **BLOCKED** env và scheduler. |

Tài liệu MongoDB xác nhận replica set hỗ trợ transaction nhiều document và quyền phải phù hợp với từng thao tác. [MongoDB Production Considerations](https://www.mongodb.com/docs/manual/core/transactions-production-consideration/)

### Điểm chặn xác nhận deploy code-only

- **FAIL theo source cho gói đang có.** Cả hai cờ review tắt chỉ ngăn phát lời mời và Xu review. `RewardLedger::award()` vẫn upsert `reward_day_guards` khi video, điểm danh hoặc mốc nhiệm vụ cấp Xu. Collection này hiện chưa tồn tại trên Atlas. `RewardService::ledger()` còn tạo/kiểm tra hai index khi khởi tạo ledger ở luồng thưởng. Index tương ứng hiện có. [RewardLedger](../../backend/app/models/RewardLedger.php) · [RewardService](../../backend/app/services/RewardService.php)
- `DanhGia::addReview()` vẫn upsert `review_sequences`, insert vào `danh_gia_san_pham`, và thử insert thông báo shop vào `thong_bao` khi chính khách gửi review hợp lệ. Cờ lời mời tắt không ngăn các đường nghiệp vụ review này. Khi bật lời mời, đường gửi review hợp lệ của khách còn ghi khóa trong preferences kể cả ngoài manifest. Luồng bật/tắt và bỏ qua ở tài khoản mở theo cờ toàn site. Giới hạn 10 khách chi phối worker, chưa phải trần chung cho mọi document mới nếu bật nguyên gói PHP. [Writer](../../backend/app/models/DanhGia.php) · [Controller tài khoản](../../backend/app/controllers/TaiKhoanController.php) · [Khóa và xử lý lời mời](../../backend/app/services/ReviewInvitationDelivery.php)
- Entrypoint PHP đã rà ở source và không gọi worker hoặc bootstrap MongoDB. Nó chuẩn bị storage/session, có thể chạy Composer nếu thiếu vendor. Request sau khởi động còn có luồng ghi nghiệp vụ. Bằng chứng source entrypoint chưa đủ để đổi traffic. [Entrypoint PHP](../../backend/docker-entrypoint.sh)
- CI/CD production đang theo gói riêng Recommendation và nhận hash của file Recommendation. Không có luồng release PHP review đã xác minh. Phương án giai đoạn này là đóng gói riêng 22 file dưới đây, dựng candidate cô lập với fixture hoặc quyền DB chỉ đọc, giữ traffic chính ở release hiện tại. Trước khi cutover web, cần cô lập đường Xu dùng chung, writer review và các POST preferences bằng cơ chế giữ tính năng mặc định tắt hoặc đưa chúng vào thay đổi DB đã được phê duyệt, rồi nghiệm thu lại trên bản production. [Workflow](../../.github/workflows/deploy.yml) · [Script release hiện có](../../scripts/deploy.sh)

## 4. Danh sách file ứng viên

19 file ứng dụng và 3 CLI bên dưới đã qua `php -l`. SHA-256 là byte trong working tree Windows lúc audit. Tái xuất hash sau khi chọn hunk theo baseline production. Tests và manifest thật nằm ngoài gói chạy web. CLI đặt ngoài public webroot. Cần so sánh tương thích với PHP router, upload mount, package MongoDB và các file cùng khu vực đã được vá riêng trên VPS.

| File | SHA-256 ứng viên |
|---|---|
| `backend/app/controllers/QuanTriController.php` | `1433c39ec4b6efab9f59ae9badbece76746f80592c0a8e56ff83bcce4c450629` |
| `backend/app/controllers/SanPhamController.php` | `e7cb674a38d4ebf535b5286804967da9a2fdcdbe06f2badaa1c46675446c1b5c` |
| `backend/app/controllers/TaiKhoanController.php` | `d4a44712b1212b0325e160ff3f150e6ebf178cc6f9cff9c173e606a1550848a3` |
| `backend/app/models/DanhGia.php` | `4c8170a0f09b5539a267e8c8c00212a582a04a41e32f3fc9b1a26e6b790fc62a` |
| `backend/app/models/QuanTri.php` | `b67352eae86f2471e20d42dc5c08b9b8af848615cf292a00e2ffcee954cd4e40` |
| `backend/app/models/RewardLedger.php` | `2b01aa71c23bf9c88a7de86905a664d81a1c5b01b76c53a7a5d8ab463d9b7fe2` |
| `backend/app/models/SanPham.php` | `d7d81357db53b5ba5595b7bc7038c470c9a668195deb8bf9f47fcbc9cf19cd65` |
| `backend/app/services/ProductReviewCsrf.php` | `d7508ed906d9d98c4ff9fb91ae04ff7345c99cae209393d9644fd29b845988ff` |
| `backend/app/services/ProductReviewInvitations.php` | `4bb36bc69cd0a45b04273bc7c0c7f4af4e47748c248bbe7d9430497275c0b579` |
| `backend/app/services/ProductReviewMedia.php` | `5fa49c76a40fcaac58eb52e0c48512772af315ff8ad2e7ba46a675feb0a1e7c4` |
| `backend/app/services/ProductReviewReward.php` | `4eb5cf2fa00df62504aa2eecc688bd1687d30255ed81e06dff4d2e4c19df6e71` |
| `backend/app/services/ReviewInvitationDelivery.php` | `67322ce24cb3b57ef437f745a1407c11091c4ecfee88cb302436c84ff56bf535` |
| `backend/app/services/ReviewInvitationEligibilityAudit.php` | `137ed07e30e9f6c67fbecf6daf6e3aa19c8110938cf10dd988568095e3e01870` |
| `frontend/views/admin/dashboard.php` | `5eccd8e9fde18a97b0ceede3922cfa9d2290f31124f0075a440e6b8571a005b1` |
| `frontend/views/admin/reviews.php` | `9c02c2b6ded1fece6cee49d19f51b9a4d698bc706f1be6031352ec787946abad` |
| `frontend/views/admin/review_invitation_metrics.php` | `8f1e3d19f7b2d79dd9cd23bc2347ad3713950403bb49732ad37f3f8bd58c0953` |
| `frontend/views/chitiet.php` | `efa3aa5011dd2c8a7c8438b30a36ba19ea2ba1ff1a8bd626e9e13f21c54e056e` |
| `frontend/views/hoso.php` | `6b77775e99a60ad1aa28825f746ffb2190e2d43f56f1f080402e0bcf4973b276` |
| `frontend/views/review_pending.php` | `1532742d459c8802bfb7a34afa6cc6886f53354390952573d87dbe1abe60b684` |
| `scripts/process_review_invitations.php` | `e74a9293f8b1dbb385f93454b60efc9e673b7511d333876079394ed9c06beeae` |
| `scripts/audit_product_review_invitation_eligibility.php` | `d10808baea022856b545122f1712e2366a41a365b5ee6c457419d7d8672e4aee` |
| `scripts/reconcile_product_review_xu.php` | `79b2a3a609b58b91cb55909b1acca9abc2ec90d8c335dc3c24ae0e5c95a5be93` |

## 5. Cấu hình và thao tác ghi đề xuất sau phê duyệt

| Thành phần | Khi chuẩn bị code tắt | Sau khi phê duyệt pilot |
|---|---|---|
| `PRODUCT_REVIEW_INVITATIONS_ENABLED` | `0` cho FPM và mọi CLI runner. Xác nhận không có executor cũ. | Bật cho build pilot đã kiểm và đúng phạm vi manifest. Dừng bằng tắt cờ ở mọi process và pause batch. |
| `PRODUCT_REVIEW_XU_ENABLED`, `PRODUCT_REVIEW_REWARD_RECONCILIATION_ENABLED` | `0`, `0`. | Giữ `0`, `0`. Khi cờ review tắt, writer lưu `disabled` và không truy lĩnh. Hoạt động Xu từ nguồn khác có kế hoạch rollout riêng theo kết quả về `reward_day_guards`. |
| `REVIEW_UPLOAD_DIR` | Xác minh trỏ đúng volume FPM/Nginx. Path candidate là `/var/www/html/public/uploads/reviews`. | Kiểm quyền và phục vụ ảnh với dữ liệu fixture ở môi trường kiểm thử trước khi mở traffic. |
| Atlas và scheduler | Target lấy từ cấu hình hiện hành. Kiểm tra tên DB và fingerprint khớp giữa process. Job pilot và kênh ngoài website ở trạng thái tắt. | Worker riêng có quyền tối thiểu, truyền tên DB và batch rõ, lịch `prepare` rồi `publish` mỗi 15 phút trong cửa sổ 09:00–<20:00 Việt Nam. Một job/phase tại một thời điểm, dùng lock phía scheduler cùng với khóa DB. Đề xuất theo dõi 48 giờ kể từ lần phát đầu. |

Quyền worker cần `find` theo collection cho `hoa_don`, `chi_tiet_hoa_don`, `san_pham`, `khach_hang`, `nguoidung`, `nhan_vien`, `danh_gia` và `danh_gia_san_pham`, cùng quyền đọc và ghi được liệt kê cho 4 collection lời mời. Worker không cần quyền ghi đơn/catalog/review/Xu hoặc quyền DDL. Quyền tạo collection/index có thể cấp riêng cho người vận hành được duyệt. Kiểm `find/insert/update` cần thiết cho từng process và khả năng transaction majority theo chính sách Atlas. Cấu hình sao lưu, credentials và consent giữ ngoài gói.

| Collection | Có trên Atlas | Ghi dự kiến trong phạm vi batch |
|---|---|---|
| `review_invitation_batches` | Chưa có | Tạo collection với unique `_id` mặc định sau khi duyệt. Insert **1** manifest `active=false`. Bật sau đối chiếu hash và quyền. Worker sửa `revision/recent_customers`. Rollback cập nhật `active=false`. |
| `review_invitations` | Chưa có | Tạo collection và unique `_id` mặc định. Prepare tạo tối đa **30**, khóa tất định theo đơn/dòng. Publish thêm `account_sent_at`, lần nhắc ghi `reminded_at` một lần. Tương tác thật cập nhật `first_displayed_at`, `account_seen_at`, `dismissed_at`, `reviewed_at`. |
| `review_invitation_preferences` | Chưa có | Tạo collection và unique `_id` mặc định. Worker upsert tối đa **10** theo mã khách, cập nhật `revision` và `last_notification_at`. Khách có thể đổi lựa chọn. Với source hiện tại, FPM có thể tạo preferences cho khách ngoài batch, cần xử lý điểm chặn ở mục 3. |
| `review_invitation_events` | Chưa có | Tạo collection và unique `_id` mặc định. Mỗi thông báo gộp thành công thêm một document. Tối đa **10 sự kiện** trong 48 giờ với giới hạn 7 ngày. Qua toàn bộ vòng đời và nếu các dòng phát rải nhiều lượt, chặn trên bảo thủ là 60 sự kiện (30 phát đầu + tối đa 30 nhắc ở cấp dòng). |
| `reward_day_guards` | Chưa có | Nguồn thưởng thông thường có thể tạo một document mỗi khách/ngày sau khi dùng ledger mới. Nằm ngoài ghi của worker. Nếu phát hành đường Xu mới, cần duyệt riêng collection, quyền và thời điểm cutover. |
| `review_sequences`, `danh_gia_san_pham`, `thong_bao` | Sequence chưa có. Hai collection còn lại đã có. | Writer chỉ ghi khi khách chủ động gửi hợp lệ. Upsert một sequence chung, insert review và một thông báo shop nếu thành công. Không thể lấy giới hạn manifest để khẳng định trần ghi của toàn website. |

**Giới hạn riêng worker** là tối đa **51 document mới trong 48 giờ** (1 batch + 30 lời mời + 10 preferences + 10 events), không tính update lặp trên cùng document. Với cả vòng đời và phân bổ sự kiện bảo thủ ở trên, giới hạn là 101. Trong 48 giờ đầu không thể nhắc nếu tất cả lời mời phát từ đầu pilot. Tốc độ tối đa 5 khách/phút trong batch, một thông báo gộp mỗi khách trên cửa sổ 7 ngày, lần nhắc sớm nhất sau 7 ngày và trước ngày 30. Mẫu số chuyển đổi dùng lời mời phát thành công và đủ cửa sổ 30 ngày. Báo cáo 48 giờ theo chỉ số kỹ thuật/sự kiện, chưa dùng tỷ lệ cohort trưởng thành để quyết định.

Unique `_id` mặc định và index hiện hữu đủ cho pilot theo thiết kế. `reward_xu_ledger` có unique `_id`, unique `source_key`, và index thường `{ma_kh:1,date_vn:1}`. Chưa có đề xuất migration dữ liệu hoặc secondary index bắt buộc. Nếu đo tải yêu cầu index mới, trình `explain` và phê duyệt riêng.

## 6. Backup, triển khai và rollback

1. Kiểm tiếp từ kênh SSH đã xác thực hoặc nhận snapshot từ người vận hành. Lấy baseline Git, mount, hash file runtime, digest image, phiên bản PHP/driver, trạng thái cờ đã lọc, volume ảnh, lịch đang hoạt động và quyền actor. Kiểm Atlas Backup/PITR qua control plane, thời điểm phục hồi gần nhất, retention, quyền restore và một lần phục hồi vào đích cô lập. Chuẩn bị backup đúng bản code/mount/config đã chạy và volume ảnh. Giữ checksum, mã ảnh hoặc metadata và dữ liệu batch trong vùng giới hạn quyền truy cập.
2. Chọn đúng hunk review so với bản production. Tách các đường ghi vượt phạm vi ở mục 3. Chạy lại staging theo cùng PHP/MongoDB driver với cả hai cờ off, kiểm cold start và request phổ biến trên build độc lập. Giữ bản web đang chạy cho tới khi chứng minh được cutover phù hợp mục tiêu code-only và có phê duyệt. Nếu dùng gói dormant, để ngoài serving path và không gắn credential ghi Atlas.
3. Trước khi phát, chạy lại chính 30 dòng theo hash, giữ nguyên danh sách thiếu nếu có dòng bị loại. Chuẩn bị snapshot mốc 0 của batch, preferences và ledger, cùng hash catalog, hợp đồng đơn và số review. Ghi nhận lỗi, thời gian giao dịch, duplicate key, số lời mời mỗi khách, Xu và số lần nhắc trong 48 giờ.
4. Nếu cần dừng, khóa scheduler và cờ ở cả FPM/CLI, dùng thao tác pause được duyệt để đặt batch `active=false`, kiểm số events không tăng và thao tác viết review chủ động còn hoạt động. Nếu cần rollback code, trả lại release từ backup hash đã đối chiếu và reload FPM/Nginx theo cấu hình cũ. Giữ dữ liệu review thật, lịch sử gửi, lựa chọn khách và chứng cứ batch. Không dùng restore Atlas diện rộng cho lỗi pilot thông thường. Thao tác restore diện rộng phải xác minh ảnh hưởng và có phê duyệt riêng.

## 7. Kết quả kiểm tra và quyết định

- **PASS** PHP lint 22 file ứng viên, `git diff --check`, và 68 kiểm tra unit chạy mới gồm RewardLedger 14, RewardService 24, ProductReviewReadModel 21 và AdminDashboardAnalytics 9.
- **PASS staging đã có bằng chứng** hai tiến trình review/video kết thúc ở đúng 300 Xu từ 250, review khi tắt vẫn lưu với 0 Xu, Chrome và pause batch đạt. Lượt production preflight không chạy lại worker hoặc Chrome ghi.
- **PASS** Atlas transaction chỉ đọc và đối chiếu 30 dòng. Catalog SHA-256 `6fc9f4bcf5a096d815880587f9477e599149469f3baa1d84348fbae10071273c` khớp baseline staging audit. Sổ Atlas có 5 khoản điểm danh tổng 50 Xu, 0 khoản review, 0 marker thưởng review. Đây là dữ liệu đọc, chưa chứng minh giới hạn ghi đồng thời trong production.
- **A — BLOCKED cutover gói hiện tại.** Có thể chuẩn bị gói cô lập chưa nhận traffic. Cả hai cờ review tắt vẫn để lại các đường ghi bên ngoài worker đã nêu.
- **B — BLOCKED kích hoạt.** Điều kiện nghiệp vụ của manifest và transaction đọc đã đạt. Build runtime, PHP/driver, mount, scheduler, backup, role và cờ production còn thiếu bằng chứng, đồng thời còn phạm vi ghi cần giới hạn.
- **C — Dự kiến tối đa 51 document mới do worker trong 48 giờ**, loại thao tác và field theo bảng mục 5. Bất kỳ quyền/DDL hoặc ghi nào trong bảng đều chờ duyệt riêng.
- **D — 10 khách, 30 dòng.** Loại 0, bổ sung 0. Manifest chưa được nạp vào Atlas.
