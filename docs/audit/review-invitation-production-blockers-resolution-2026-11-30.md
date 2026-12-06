# Resolve production blockers cho pilot Review Invitation — 30/11/2026

## Kết luận

| Câu hỏi | Kết quả |
|---|---|
| Candidate đã an toàn để deploy code-only chưa? | **BLOCKED**. Chưa xác minh được baseline đang phục vụ và network không vào được VPS. Candidate còn các đường ghi dùng chung với RewardLedger và review. |
| Các chức năng cũ có còn hoạt động không? | **PASS trong staging cô lập**. Unit, integration và Chrome staging đạt các luồng review, Xu, tài khoản, Admin, filter và responsive. Production chưa thể xác nhận. |
| Còn blocker nào? | Baseline/runtime production, backup/PITR, quyền Atlas, scheduler, upload volume, PHP/driver và giới hạn đường ghi ngoài batch. |
| Cần chủ dự án thực hiện gì trên VPS? | Chạy script read-only ở mục 1, gửi output đã lọc secret, rồi cung cấp bằng chứng backup/PITR và quyền transaction. Chưa bật batch hoặc scheduler. |

Lượt này chỉ đọc Atlas. Không insert/update/delete, không tạo collection/index, không migration, không worker, không deploy, không commit, push hoặc merge.

## 1. Kết quả kết nối production

DNS skinsyntaxvn.app phân giải thành 3.25.6.79. Windows dùng Wi-Fi, source 192.168.0.112, next hop 192.168.0.1. TCP 22 và 443 đều thất bại, ping timeout, curl HTTPS timeout trước TLS handshake, SSH timeout trước SSH handshake. SSH config không có alias riêng, dùng user mặc định acer, port 22 và identity mặc định. SSH agent không có socket hoạt động.

Bằng chứng hiện tại cho thấy timeout xảy ra trước SSH/TLS. Chưa đủ dữ liệu để phân biệt firewall VPS, security group, listener, tuyến mạng hoặc chặn outbound từ mạng hiện tại. Không thay đổi firewall, SSH config, security group hoặc route.

Đã tạo scripts/inspect_review_pilot_production.sh. Script chỉ đọc branch/HEAD/status, container/image digest, PHP/MongoDB extension/Composer, tên và trạng thái cờ, topology MongoDB, upload mount, scheduler và trạng thái backup cần operator cung cấp. Script không in environment value, URI, mật khẩu, token hoặc private key. Đã kiểm cú pháp bằng Alpine sh -n.

Chạy tại VPS từ thư mục ứng dụng:

    chmod 700 scripts/inspect_review_pilot_production.sh
    SKINSYNTAX_APP_DIR="$HOME/SkinSyntaxVN---Decoding-Your-Skin-Language" ./scripts/inspect_review_pilot_production.sh | tee /tmp/review-pilot-inspection.txt

Không chạy process_review_invitations.php, không bật cờ, không kích hoạt batch.

## 2. Manifest và Atlas

Atlas skinsyntax được đọc bằng snapshot lúc 01:28:52–01:29:07 UTC+7.

- Hash manifest là 4daa2cf70c99a4a7a0ee23a93f6a8ba170029c88f36922aa5a656e0cce486a9a.
- Có 10 customer ID distinct, 30 dòng và 0 cặp order_id/order_item_id trùng.
- 30/30 dòng đạt kiểm tra owner, completed status, item, SKU, account, review, invitation, opt-out/dismiss và điều kiện 48 giờ.
- 0 dòng bị loại, 0 dòng bổ sung.
- Atlas vẫn có 2.118 đơn hoàn tất, 2.833 dòng hoàn tất, 0 invitation document, 0 marker Xu review.
- Catalog có 2.853 SKU, rating/count hash 6fc9f4bcf5a096d815880587f9477e599149469f3baa1d84348fbae10071273c.
- Ledger có 5 document nguồn điểm danh, tổng 50 Xu, 0 nguồn review.
- Atlas báo replica set 3 member, logical session 30 phút, max wire version 25. Transaction đọc catalog/order rồi abort thành công. Lệnh đọc FCV bị Atlas từ chối mã 8000.
- Các collection pilot và reward_day_guards chưa tồn tại.

## 3. Candidate

Baseline production chưa xác minh, nên chưa tạo gói deploy và chưa gọi toàn bộ working tree là release. Danh sách dưới đây là hash working tree tham khảo, không phải hash production.

| File | SHA-256 |
|---|---|
| backend/app/controllers/QuanTriController.php | d86b97a3d1fbaef356255231138d00209e0fb47a06be696043ae829b32b53b9a |
| backend/app/controllers/SanPhamController.php | e7cb674a38d4ebf535b5286804967da9a2fdcdbe06f2badaa1c46675446c1b5c |
| backend/app/controllers/TaiKhoanController.php | d4a44712b1212b0325e160ff3f150e6ebf178cc6f9cff9c173e606a1550848a3 |
| backend/app/models/DanhGia.php | 4c8170a0f09b5539a267e8c8c00212a582a04a41e32f3fc9b1a26e6b790fc62a |
| backend/app/models/QuanTri.php | b67352eae86f2471e20d42dc5c08b9b8af848615cf292a00e2ffcee954cd4e40 |
| backend/app/models/RewardLedger.php | 2b01aa71c23bf9c88a7de86905a664d81a1c5b01b76c53a7a5d8ab463d9b7fe2 |
| backend/app/models/SanPham.php | d7d81357db53b5ba5595b7bc7038c470c9a668195deb8bf9f47fcbc9cf19cd65 |
| backend/app/services/ProductReviewCsrf.php | d7508ed906d9d98c4ff9fb91ae04ff7345c99cae209393d9644fd29b845988ff |
| backend/app/services/ProductReviewInvitations.php | 5a892d1e5dae9242b6605ea4877ae1f61d0613ba719eccdce7de0b986b75f000 |
| backend/app/services/ProductReviewMedia.php | 5fa49c76a40fcaac58eb52e0c48512772af315ff8ad2e7ba46a675feb0a1e7c4 |
| backend/app/services/ProductReviewReward.php | 4eb5cf2fa00df62504aa2eecc688bd1687d30255ed81e06dff4d2e4c19df6e71 |
| backend/app/services/ReviewInvitationDelivery.php | d794eca50525a1cbd4bfbf5d3bc1ff33199957635bd45becacbd2b6d8bfcb46f |
| backend/app/services/ReviewInvitationEligibilityAudit.php | 137ed07e30e9f6c67fbecf6daf6e3aa19c8110938cf10dd988568095e3e01870 |
| frontend/views/admin/dashboard.php | 5eccd8e9fde18a97b0ceede3922cfa9d2290f31124f0075a440e6b8571a005b1 |
| frontend/views/admin/reviews.php | 9c02c2b6ded1fece6cee49d19f51b9a4d698bc706f1be6031352ec787946abad |
| frontend/views/admin/review_invitation_metrics.php | 8f1e3d19f7b2d79dd9cd23bc2347ad3713950403bb49732ad37f3f8bd58c0953 |
| frontend/views/chitiet.php | efa3aa5011dd2c8a7c8438b30a36ba19ea2ba1ff1a8bd626e9e13f21c54e056e |
| frontend/views/hoso.php | 6b77775e99a60ad1aa28825f746ffb2190e2d43f56f1f080402e0bcf4973b276 |
| frontend/views/review_pending.php | 1532742d459c8802bfb7a34afa6cc6886f53354390952573d87dbe1abe60b684 |
| scripts/process_review_invitations.php | deb31e0f29233e57bba33d3787db938b177869572e1edeab400415ae11add38d |
| scripts/audit_product_review_invitation_eligibility.php | d10808baea022856b545122f1712e2366a41a365b5ee6c457419d7d8672e4aee |
| scripts/reconcile_product_review_xu.php | 79b2a3a609b58b91cb55909b1acca9abc2ec90d8c335dc3c24ae0e5c95a5be93 |

Ngoài candidate review còn có thay đổi AI graph, khảo sát, thesis, CSS, header/navigation, brand directory và các E2E khác. Các thay đổi đó được giữ nguyên và không đưa vào candidate review.

## 4. Đường ghi và blocker đã xử lý

RewardLedger có thể tạo index khi caller khởi tạo ledger mặc định. Transaction reward dùng reward_day_guards, vì vậy khoản Xu đầu tiên có thể tạo collection này nếu production chưa có. Cờ PRODUCT_REVIEW_XU_ENABLED=0 chặn review reward và marker review mới là disabled. Video, điểm danh và watch milestone vẫn dùng ledger chung. Migration và rollback reward_day_guards chưa được thực hiện.

DanhGia::addReview vẫn tạo sequence, insert review và thông báo shop khi khách chủ động gửi. Upload kiểm MIME, kích thước và dọn file. Khi invitation flag bật, writer cập nhật reviewed_at cùng customer lock.

Worker không quét toàn bộ khách hàng. Đã thêm REVIEW_INVITATION_BATCH_ID và kiểm tra fail-closed. Khi biến này trống, batch bị từ chối. Production phải đặt đúng review-pilot-20261130. CLI cũng chỉ nhận batch bằng biến này, mặc định review-pilot-20261130. Worker không email/SMS và không cộng Xu.

GitNexus đánh dấu ProductReviewInvitations ở mức HIGH, ảnh hưởng 15 caller trong account, Admin và cập nhật trạng thái đơn. Thay đổi chỉ thêm hàng rào batch ID, giữ nguyên contract caller. Staging sau thay đổi vẫn đạt.

## 5. Kiểm thử

- PASS PHP lint cho candidate và fixture.
- PASS git diff --check.
- PASS Node syntax.
- PASS RewardLedger 14, RewardService 24, ProductReviewReadModel 21, AdminDashboardAnalytics 9, RewardController 11, VideoWatchXuGate 8.
- PASS hai tiến trình review/video từ 250 Xu kết thúc 300 Xu.
- PASS review khi reward tắt và retry sau bật cho 0 Xu.
- PASS hai worker prepare/publish cùng batch tạo 6 invitation duy nhất.
- PASS Chrome desktop 1440, tablet 768 và mobile 390, gồm login, đúng order item, ảnh, 5 mức sao, duplicate POST, owner check và Admin filter.
- PASS mute, dismiss, viewed, reminder 7/30 ngày và pause.
- PASS Atlas read-only audit sau staging, 0 invitation và 0 marker.
- NOT RUN production Chrome, production worker, scheduler, backup restore drill, BPR và Recommendation production endpoint/cache.
- BLOCKED production runtime vì TCP 22/443 timeout.

## 6. Backup và rollback

Chưa thể xác minh Atlas PITR, database backup, upload backup, release code đang chạy hoặc restore drill vì VPS không truy cập được.

Sau khi operator khôi phục quyền truy cập, cần chụp backup/PITR status, hash Git/runtime/image/mount, PHP/driver/timezone, scheduler và role Atlas. Restore thử vào database cô lập. Code-only giữ ba cờ review/Xu/reconcile ở OFF và không truyền batch ID. Pilot riêng mới nạp manifest, bật đúng batch ID, chạy prepare rồi publish theo cửa sổ 09:00 đến trước 20:00. Pause batch trước rollback code. Giữ review, invitation history và customer preference. Không restore Atlas diện rộng cho lỗi pilot thông thường.

## 7. Điều kiện còn thiếu

- SSH hoặc output script VPS.
- Branch/HEAD, image digest và hash runtime.
- PHP, MongoDB extension, Composer và timezone thực tế.
- Atlas role, FCV, transaction majority và backup/PITR.
- Upload volume dùng chung FPM/Nginx.
- Cron/systemd/supervisor không có worker cũ.
- Quyết định riêng về reward_day_guards và rollback.
- Candidate diff hunk-level so với baseline runtime.
- Code-only cold start và smoke test trên candidate cô lập.

Không deploy hoặc kích hoạt pilot khi các mục này chưa có bằng chứng.

## 8. Đọc Atlas cuối lượt

Lượt đọc sau khi thêm hàng rào batch ID chạy lúc 01:43:43–01:44:00 UTC+7, exit 0. Kết quả vẫn là 2.792 dòng ứng viên cấu trúc, 162 khách, 0 invitation document, 0 reward marker và collection invitation chưa tồn tại. Thay đổi local không tạo ghi production.
