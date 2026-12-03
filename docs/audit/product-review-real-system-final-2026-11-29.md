# SkinSyntaxVN — Hệ thống đánh giá sản phẩm thực tế

Ngày 29/11/2026 (UTC+7). Nhánh `dev`, HEAD `73501698989c517a545b2212798aacbd5f476084`. Bản sửa nằm trong working tree. Căn cứ đối chiếu là [audit danh mục và đơn hàng](product-review-chrome-demo-implementation-2026-11-29.md) và [hồi quy đọc review](atlas-review-final-regression-2026-11-29.md).

## 1. Nguyên nhân có bằng chứng

- **Lịch sử đơn không giữ đúng lần mua.** Link cũ chỉ mở PDP theo SKU. Khi SKU được mua nhiều lần, form tự chọn một dòng hợp lệ khác. Vòng lặp gán quyền cho item cũng duyệt biểu thức `$order['items'] ?? []` theo tham chiếu, nên giá trị gán không được truyền về dữ liệu đơn. Fallback phía giao diện còn có thể hiện nút dù dòng đó chưa qua kiểm quyền.
- **Legacy có thể chặn nhầm lần mua.** Những review không có mã đơn và dòng đơn trước đây bị gán ngầm vào các lần mua cũ nhất. Atlas hiện có 18 document ở hai collection review, nhưng cả 18 đều thiếu tham chiếu đủ để quy về một dòng đơn. Cờ hoặc nhãn cũ không đủ làm bằng chứng đã mua hàng.
- **Luồng ghi có cửa sổ tranh chấp và ảnh mồ côi.** Luồng cũ kiểm quyền rồi insert riêng, cố tạo index trong submit và tiếp tục khi tạo index thất bại. Atlas chỉ có `_id_`, `ma_san_pham_1`, `id_1`. Upload cũ chạy trước khi model xác minh quyền hoặc phát hiện trùng.
- **Không có căn cứ đo tỷ lệ khách được mời.** Số đơn hoàn tất là số giao dịch, không phải số lời mời. Các lỗi trên giải thích ma sát và khả năng chặn nhầm. Dữ liệu hiện có chưa chứng minh được mức độ từng lỗi gây ra chênh lệch giữa 2.118 đơn hoàn tất và 4 SKU có review.

## 2. Atlas trước và sau

Hai lần đọc projection giới hạn từ `san_pham`, `hoa_don`, `chi_tiet_hoa_don`, `khach_hang`, `nguoidung`, `danh_gia_san_pham` và `danh_gia`. Join SKU, khách, đơn và dòng đơn bằng mã kỹ thuật trong bộ nhớ. Chỉ xuất tổng hợp. Dòng đủ quyền trong audit nghĩa là SKU tồn tại, đơn hoàn tất, có định danh dòng và nối được hồ sơ khách. Thống kê này chưa đo việc đăng nhập thành công hay lời mời qua kênh bên ngoài.

| Chỉ số | Atlas trước | Atlas sau |
|---|---:|---:|
| SKU catalog | 2.853 | 2.853 |
| Hồ sơ khách / tài khoản đăng nhập | 186 / 179 | 186 / 179 |
| Tổng đơn / hoàn tất | 2.363 / 2.118 | 2.363 / 2.118 |
| Khách có hồ sơ và có đơn hoàn tất | 165 | 165 |
| Dòng hoàn tất khớp SKU catalog | 2.824 | 2.824 |
| Khách có ít nhất một dòng đủ điều kiện theo join | 164 | 164 |
| Dòng đủ điều kiện / chưa xác minh có review | 2.823 / 2.823 | 2.823 / 2.823 |
| Dòng đã đánh giá, xác minh được đúng dòng | 0 | 0 |
| SKU có review chi tiết / chưa có | 4 / 2.849 | 4 / 2.849 |
| Document review collection chính / legacy | 10 / 8 | 10 / 8 |

Nhóm thiếu liên kết có thể chồng lấp. Collection chính có 6 document không khớp SKU, 2 không khớp hồ sơ khách, 7 có tham chiếu migration legacy và 3 thiếu trường nguồn. Collection legacy có 5 không khớp SKU, 2 không khớp hồ sơ khách và 8 thiếu trường nguồn tường minh. Các số này không đồng nghĩa review giả. Bốn SKU có review chi tiết khớp catalog là 5827, 5936, 6375 và 6376.

## 3. Phần đã sửa

- Lịch sử mua hàng truyền đúng mã đơn và dòng đơn vào form PDP. Quyền trên từng dòng dựa vào kết quả server, với trạng thái gốc được ưu tiên khi khác trạng thái chuẩn hoá. Chỉ chủ đơn hoàn tất có dòng đúng SKU mới được gửi. Review thiếu liên kết lịch sử không tự chiếm một dòng mua.
- Form nhận 1–5 sao do khách chọn, tiêu đề tối đa 120 ký tự, nội dung tối đa 2.000 ký tự, ảnh tuỳ chọn và CSRF riêng cho review. Tên và ngày do server lấy từ hồ sơ/giờ hệ thống. Review mới lưu `review_source=customer_order` cùng mã khách, mã đơn, mã dòng và mã lần ghi.
- Một review trên mỗi cặp đơn và dòng đơn. `DanhGia::addReview()` dùng `_id` tất định trên MongoDB. `review_sequences` cấp mã số tương thích Admin bằng thao tác atomic. Trạng thái ẩn hoặc xoá mềm vẫn giữ lượt đã dùng. Kiểm tra `collStats` cho collection review hiện tại xác nhận unsharded. Chỉ lượt insert thành công mới vào bước tạo thông báo/cấp Xu review.
- `ProductReviewMedia` kiểm quyền trước khi xử lý upload, kiểm MIME và ảnh thật, tối đa 5 ảnh JPG/PNG/WebP, 5 MB và 16 triệu pixel mỗi ảnh. Khi xác nhận lưu thất bại, controller dọn các ảnh đã ghi của lần gửi. Khi driver mất xác nhận và phép đọc đối soát cũng lỗi, ảnh được giữ để tránh làm hỏng một review có thể đã ghi. Trường hợp này được ghi log để đối soát.
- PDP giữ điểm và lượt catalog. Điểm trung bình chi tiết, mẫu số, số lượng và tỷ lệ từng mức sao chỉ dựa trên review chi tiết đang hiển thị. Tiêu đề, nội dung, người gửi, ngày, ảnh và phản hồi hiển thị theo dữ liệu thật. Badge “Đã mua hàng” dựa trên khách, đơn hoàn tất và đúng dòng SKU.
- Admin có số tổng, chờ duyệt và đã phản hồi; lọc SKU, sao, phản hồi và trạng thái; xem ảnh, nội dung, phản hồi, ẩn hoặc cho hiển thị lại. Thao tác dùng tham chiếu document chính xác khi có, thay vì dựa vào mã số legacy có thể trùng. Review mới hợp lệ tiếp tục hiển thị ngay theo chính sách hiện có. “Chờ duyệt” là nhóm quản lý riêng với “chưa phản hồi”.

## 4. Nguồn thật có thể khôi phục

**0 review mới khôi phục và 0 review thật mới tiếp nhận trong phiên này.**

- `database/skinsyntax1_3.sql` có định nghĩa/COPY bảng legacy nhưng phần COPY review có 0 dòng.
- `feature_feedback` có 2 phản hồi theo tính năng, không có liên kết SKU hoặc dòng đơn. `review_images` và `danh_gia_like` rỗng. Script migration lịch sử có thể giải thích trường tham chiếu của 7 document, nhưng không cung cấp liên kết purchase đáng tin cậy.
- Cần bản sao lưu hoặc file xuất có chủ sở hữu xác nhận, quyền tái sử dụng, mapping SKU và bằng chứng giao dịch nếu muốn gắn badge. Trước khi nhập cần đối chiếu bản trùng và chạy dry-run. Phiên này không có nguồn đáp ứng đủ.

## 5. Chrome và kiểm thử quyền

Chạy Chrome qua Playwright CLI với ứng dụng PHP thật trên loopback và MongoDB 7 container riêng. Fixture tạo riêng khách có đơn, khách không có đơn, Admin, SKU và dòng đơn. Không sao chép dữ liệu cá nhân, đơn thật hoặc review Atlas. Các thao tác ghi dưới đây chỉ diễn ra trong staging.

| Trạng thái | Bằng chứng |
|---|---|
| PASS | Chrome đăng nhập bằng form thật, mở lịch sử và chọn đúng dòng 990202 thay vì dòng khác cùng SKU. Gửi 4 sao, tiêu đề tiếng Việt và ảnh PNG test. Review và ảnh đọc được trên PDP, đúng badge và đúng phân bố 4 sao |
| PASS | Gửi lại từ form đã mở trước đó. Staging xác nhận đúng 1 review, 1 giao dịch Xu cho dòng đó và 1 file ảnh |
| PASS | Chrome từ chối khách không có đơn, đơn pending dù snapshot chuẩn hoá cũ ghi completed, và SKU không khớp dòng. PHP kiểm quyền cũng từ chối sai khách, sai SKU và sao ngoài phạm vi trước khi gọi upload |
| PASS | Hai tiến trình PHP dừng đồng thời tại barrier trước insert trên MongoDB staging. Cả hai qua bước kiểm quyền, chỉ một insert và một khoản Xu thành công. Review ẩn vẫn giữ quyền chống trùng |
| PASS | Ảnh giả MIME và lỗi insert do validator staging được thử qua form Chrome. Sau hai lần lỗi, số file ảnh vẫn là 1, dòng lỗi có 0 review và 0 khoản Xu theo khóa của dòng |
| PASS | Chrome lọc 4/5 sao và ảnh, phân trang 8+1 với dữ liệu đã ghi qua model, giữ filter lúc chuyển trang, phản hồi từ Admin hiển thị trên PDP, ẩn và cho hiển thị lại |
| PASS | Chrome ở 1440×900 và 390×844, xem ảnh và khối review; không tràn ngang trong kiểm tra. [Desktop](../../output/playwright/product-review-real-desktop.png) · [Mobile](../../output/playwright/product-review-real-mobile.png) |
| PASS | PHP lint 12 file; `ProductReviewReadModelTest.php` 21/21; Admin analytics 9/9; route wiring 87 assertions; Similar Products, Routine, Video Reward, Livestream, Search và Home Recommendation client exit 0 |
| NOT RUN | Gửi review, phản hồi hoặc upload trên Atlas/production. Không có tài khoản thật nào được sử dụng |
| BLOCKED | GitNexus trả target không tìm thấy. Đã rà caller bằng truy vết source và xác nhận trong test PHP/Chrome |

Lần đầu script Chrome đọc kết quả lọc trước khi trang mới load. Điều kiện đợi URL và DOM đã được bổ sung và phép kiểm lọc đạt khi chạy lại. Phép đối soát Xu sau lỗi dùng đúng khóa dòng đơn vì trần Xu ngày khiến số review thành công và số dòng thưởng có thể khác nhau.

Các lệnh chính gồm `php backend/tests/unit/ProductReviewReadModelTest.php`, `php backend/tests/unit/AdminDashboardAnalyticsTest.php`, `php backend/tests/unit/BrokenRoutesWiringTest.php`, `php -l <file>` và `git diff --check`. Luồng trình duyệt chạy bằng `playwright-cli --browser=chrome` trên `127.0.0.1:18979`. Server staging dùng entry point thật, Mongo chỉ nối `127.0.0.1:27097` và thư mục ảnh tạm riêng.

Kết thúc kiểm thử, server PHP đã dừng và container MongoDB staging với kho dữ liệu tạm đã được gỡ khi dừng. Ảnh chụp kết quả được giữ ở `output/playwright/`.

## 6. Tác động và phần còn lại

- Atlas chỉ đọc. Fingerprint rating/count của 2.853 SKU trước/sau cùng SHA-256 `cf18a06c083b7d42110cf34b308b80c1eb6d37d6f317244f93f25601a8db8962`. Top 24 Bayes tính từ pipeline chỉ đọc khớp snapshot `d7a88e9032618c538ba99ab846c8c0cf141ce632f13e2ee75a14700e1ed837f1`; 60 điểm khớp phép tính PHP. Cache cục bộ không đổi. Admin Atlas còn 7 chưa phản hồi và doanh thu 1.007.340.000 ₫. SYNA, Routine, Livestream, Video Reward, catalog, đơn và sổ Xu thật nằm ngoài phần ghi.
- Chưa gửi lời mời tự động hoặc hiển thị tỷ lệ phản hồi lời mời. Trước khi triển khai chỉ số này, nên lưu sự kiện gửi thành công cho đúng khách và dòng đơn, khử trùng theo dòng/kênh, áp dụng consent và đối soát phản hồi chính xác trên cùng cohort thời gian. Phase tiếp theo có thể thêm khu vực “Chờ bạn đánh giá” lấy từ cùng model quyền cho khách đăng nhập.
- Khi triển khai thực tế, cần xác nhận quyền write/upsert collection `review_sequences`, volume phục vụ `/uploads/reviews/` và giới hạn PHP/proxy tương ứng với 5 ảnh. Dùng một phiên bản writer trong lúc chuyển giao để tránh writer cũ bỏ qua khoá mới. Cần theo dõi và đối soát những lần mất xác nhận MongoDB hoặc tiến trình dừng giữa lúc lưu ảnh và insert.
- Giữ các báo cáo và thay đổi có sẵn. Git chưa commit, push, merge hoặc deploy.
