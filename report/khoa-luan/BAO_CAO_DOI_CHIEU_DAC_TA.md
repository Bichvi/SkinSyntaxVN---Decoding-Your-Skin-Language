# Báo cáo đối chiếu đặc tả SkinSyntaxVN

Ngày đối chiếu 30/11/2026. Mốc Git `73501698989c517a545b2212798aacbd5f476084`, nhánh `dev` và các thay đổi sẵn có trong cây làm việc. Bản đối chiếu dùng `KLTN_BaoCao_8Chuong.docx` làm tài liệu chính. Bốn DOCX còn lại, PDF và các sơ đồ đi kèm dùng để truy vết phiên bản và bố cục. Mục 3.2 có **46 nhóm UC và 84 bảng đặc tả**. Script dựng 27 UC là hiện vật phiên bản cũ.

## Phạm vi đã kiểm chứng

- Quan sát giao diện công khai tại `http://localhost:8080` ở 390 và 1440 px. PHP 8.2.33 chạy sau Nginx trên Docker 29.9.3. Cấu hình của cổng này trỏ tới Atlas, nên thao tác ghi mới được thực hiện qua hai bản PHP cô lập dùng cùng `backend/public/index.php` và cùng thư mục frontend. [Bằng chứng localhost](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/public-8080.json)
- Chrome qua Playwright dùng dữ liệu giả cho khách hàng, nhân viên, quản trị viên và phiên khách vãng lai. Môi trường standalone chạy ở cổng 18084. Replica set chạy ở cổng 18085 cho ca điểm danh và checkout. Cổng 18086 dùng Redis cô lập để kiểm tra tần suất. Hộp thư OTP trong container ghi mail fixture vào tệp cục bộ. [Các ca storefront](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json)
- Đã truy vết điểm vào PHP, controller, view, JavaScript, model MongoDB và cấu hình Docker của các chức năng sửa. Kiểm kê toàn repo và danh mục tài liệu hỗ trợ định vị nguồn. Việc đọc từng tệp của mọi service và chạy đầu cuối mọi nhánh của 84 bảng vẫn chưa hoàn tất. [Kiểm kê nguồn](_SPEC_AUDIT/05_BangChung_KiemThu/source_inventory.json)
- Những hiện vật ghi `local-account-tests` thuộc lần chạy trước. Báo cáo chỉ dùng thư mục `thesis-revision` để kết luận về những ca vừa chạy trên database cô lập. [Chỉ mục bằng chứng](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/README.md)
- `MATCH` là phù hợp trong phạm vi đã chạy. `PARTIAL` là đã kiểm chứng một phần. `UNVERIFIED` là chưa có bằng chứng thực thi phù hợp. `MISSING` đánh dấu mục source có mà phạm vi đặc tả hiện tại còn thiếu. Ma trận có **50 hàng**, gồm MATCH 2, MISSING 3, PARTIAL 40, UNVERIFIED 5. [Ma trận đối chiếu](_SPEC_AUDIT/02_MaTran_DoiChieu.xlsx)

## Nội dung đã sửa trong bản Word

| Nơi sửa | Thay đổi | Căn cứ |
|---|---|---|
| Chương 1 và 2 | Giới hạn tuyên bố về độ bao phủ và sửa cách áp dụng bộ đếm xác thực. | `AuthController.php`, `AuthThrottle.php` |
| UC01, Hình 3.10, 4.1, 4.90 và TC-UC01 | Dùng nhãn “Gửi mã OTP”, kiểm tra dữ liệu bắt buộc trước khi gửi, tách đồng ý điều khoản và dữ liệu cá nhân, ghi lỗi bên trường tương ứng. Tách từng ca thay thế và ngoại lệ. | `signup-form.php`, `signup-form.js`, `AuthController.php`, [Chrome](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json) |
| UC17, UC18.1, Hình 3.26, 4.24, 4.113 và TC-UC17 | Thêm lựa chọn VNPAY và điều kiện cấu hình QR. Ghi trình tự từ giỏ tới xác nhận COD. Sửa tiền điều kiện xem lịch sử đơn. | `thanhtoan.php`, `HomeController.php`, `hoso.php`, [Checkout](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/checkout-cod-retry/runtime.json) |
| UC19, BR25, Hình 3.28, 4.29, 4.118 và TC-UC19 | Thêm tiêu đề bắt buộc, quyền theo dòng đơn, giới hạn nội dung và ảnh, điều kiện thưởng. Ảnh sai làm từ chối lượt gửi theo mã nguồn. | `DanhGia.php`, `ProductReviewMedia.php`, `ProductReviewReward.php`, [Chrome](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json) |
| UC20, UC31.1, UC31.2, Hình 3.29, 4.30, 4.119 và TC-UC20 | Phân biệt ô trống do trình duyệt chặn và nội dung toàn khoảng trắng do máy chủ từ chối. Làm rõ quyền nhân viên, quản trị viên và trạng thái hiển thị sau phản hồi/ẩn. | `HoiDap.php`, `QuanTriController.php`, [Gửi](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json), [Trả lời và ẩn](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/question-moderation/runtime.json) |
| UC22, Hình 3.31, 4.32 và TC-UC22 | Mô tả khóa nút khi thiếu thời gian hay đã điểm danh. Ghi kết quả 10 Xu với fixture đủ 65 giây và điều kiện MongoDB. | `phan-thuong.js`, `RewardService.php`, `RewardLedger.php`, [Replica set](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/reward-replicaset/runtime.json) |
| Chương 3, 4, 6, 7 và 8 | Chỉnh đánh số nhánh thay thế, từ điển dữ liệu, hình minh họa, bảng kiểm thử và đánh giá mức đáp ứng theo bằng chứng. Số liệu thực nghiệm AI cũ dùng phạm vi của các thử nghiệm đã nêu trong báo cáo. | Bảng trong DOCX và bằng chứng theo từng UC bên dưới |

## Các điểm cần giữ trạng thái UNVERIFIED

- Đăng ký xác minh cooldown trong một phiên, hạn dùng bằng fixture chủ động đặt mốc hết hạn, khóa ở lần nhập sai thứ 5 và chặn yêu cầu thứ tư theo email với Redis. Các ngưỡng theo IP/phiên, lỗi gửi qua nhà cung cấp thật và lỗi lưu còn UNVERIFIED. [Hạn và khóa](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/signup-otp-edge/runtime.json), [Giới hạn Redis](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/signup-otp-redis/runtime.json)
- Checkout COD tạo đơn thành công. VNPAY, SePay, callback, thanh toán lại, đối soát chuyển thiếu/thừa và xử lý đơn quá hạn chưa chạy với hệ thống bên ngoài.
- Đánh giá storefront chạy với nội dung text và ca từ chối tệp văn bản. Giới hạn byte/pixel, tranh chấp ghi đồng thời và Xu thưởng storefront còn UNVERIFIED trong lượt này. Bộ review invitation staging dùng fixture riêng. [Ca tệp sai loại](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/review-media/runtime.json)
- Điểm danh kiểm tra bằng số giây xem đã seed. Lần chạy standalone trả HTTP 503 và ghi log `BulkWriteException`, trong khi cùng chức năng trên replica set ghi một lượt điểm danh và 10 Xu. Quy trình phát video thật, mốc xem và nhận voucher còn UNVERIFIED trong lượt này.
- Mười bốn màn hình admin đã render. Tạo/sửa/xóa cấu hình ngoài ca hỏi đáp cần fixture và bằng chứng độc lập. Các luồng livestream, khảo sát lưu hồ sơ, nhãn ảnh, chat nhân viên, AI, chiến dịch video và đồng bộ chỉ mục có giới hạn theo bảng dưới.
- Mã nguồn hiện có luồng review invitation, đồng bộ danh mục và mobile Expo. Cẩm nang cũng có tuyến công khai `cam_nang`, `cam_nang_bai_viet` và quản trị `admin_content_articles`. Những khả năng này có mặt trong mã nguồn. Bằng chứng bao phủ vòng đời CMS, mobile và các worker chưa đủ để thêm tuyên bố đã vận hành vào báo cáo.

## Đối chiếu từng bảng đặc tả

Các hàng UNVERIFIED của bảng con áp dụng cho chính thao tác được đặt tên. Bằng chứng mở màn hình ở cấp nhóm được giữ để truy vết.

| Mã | Use case | Trạng thái | Phạm vi kiểm chứng | Nguồn truy vết |
|---|---|---|---|---|
| UC01 | Đăng ký tài khoản | PARTIAL | Chrome đăng ký thành công, OTP hết hạn, lần sai thứ 5 và giới hạn theo email qua Redis đều đã xác minh. Còn lỗi email thật và ngưỡng IP/phiên. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json, 05_BangChung_KiemThu/thesis-revision/signup-otp-edge/runtime.json, 05_BangChung_KiemThu/thesis-revision/signup-otp-redis/runtime.json |
| UC02 | Thực hiện khảo sát da | PARTIAL | Survey route and view are present. Persisting a profile was not executed. | Static source evidence only |
| UC03 | Tìm kiếm sản phẩm thông minh | PARTIAL | Local storefront and responsive search surface loaded. Search interaction was not exercised. | Local Playwright manifest and screenshots |
| UC04 | Xem sản phẩm theo danh mục | PARTIAL | Catalog pages loaded locally. Category mutation and complete filter behavior were not exercised. | 05_BangChung_KiemThu/thesis-revision/public-8080.json, 05_BangChung_KiemThu/playwright-manifest.json |
| UC05 | Xem chương trình Flash Sale | PARTIAL | Flash Sale page loaded locally. Active campaign state was not independently verified. | 05_BangChung_KiemThu/thesis-revision/public-8080.json, 05_BangChung_KiemThu/playwright-manifest.json |
| UC06 | Xem chi tiết sản phẩm | PARTIAL | Product 6376 detail page returned HTTP 200 locally. Review eligibility was visible, while purchase-only interactions were not available. | Static source evidence only |
| UC07 | Quét nhãn thành phần mỹ phẩm | PARTIAL | Controller exists. Upload and model response were not executed. | Static source evidence only |
| UC08 | Xem livestream bán hàng | PARTIAL | Live page loaded locally. Playback/provider state was not verified. | 05_BangChung_KiemThu/thesis-revision/public-8080.json, 05_BangChung_KiemThu/playwright-manifest.json |
| UC09 | Xem hệ thống cửa hàng | MATCH | Trang công khai HTTP 200, đã xem ở nhiều kích thước. | 05_BangChung_KiemThu/thesis-revision/public-8080.json, 05_BangChung_KiemThu/playwright-manifest.json |
| UC10 | Đăng nhập | PARTIAL | Ba vai trò đăng nhập thành công. Mật khẩu sai bị từ chối. OAuth, khôi phục và khóa tài khoản còn UNVERIFIED. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json, 05_BangChung_KiemThu/thesis-revision/checkout-cod/runtime.json |
| UC11 | Đăng xuất | MATCH | Đăng xuất khách hàng và chuyển về trang chủ trong lần kiểm thử trước. | Static source evidence only |
| UC12.1 | Cập nhật thông tin cá nhân | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | Static source evidence only |
| UC12.2 | Tải ảnh đại diện | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | Static source evidence only |
| UC12.3 | Cập nhật hồ sơ da | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | Static source evidence only |
| UC12.4 | Đổi mật khẩu | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | Static source evidence only |
| UC13 | Xem gợi ý "Dành cho bạn" | PARTIAL | Recommendation page returned HTTP 200 locally. Personalized result quality was not verified. | 05_BangChung_KiemThu/thesis-revision/public-8080.json, 05_BangChung_KiemThu/playwright-manifest.json |
| UC14 | Xây dựng chu trình dưỡng da | PARTIAL | Routine partial and route exist. Saved routine behavior was not executed. | Static source evidence only |
| UC15.1 | Thêm sản phẩm yêu thích | PARTIAL | Bật yêu thích và kiểm tra còn sau khi tải lại. | 05_BangChung_KiemThu/thesis-revision/checkout-cod-retry/runtime.json |
| UC15.2 | Bỏ sản phẩm yêu thích | PARTIAL | Tắt yêu thích từ trang sản phẩm. | 05_BangChung_KiemThu/thesis-revision/checkout-cod-retry/runtime.json |
| UC16.1 | Thêm sản phẩm vào giỏ | PARTIAL | Thêm SKU 990001 từ trang sản phẩm và kiểm tra dòng hàng trong giỏ. | 05_BangChung_KiemThu/thesis-revision/checkout-cod-retry/runtime.json, 05_BangChung_KiemThu/local-account-tests/cart-cleanup.json |
| UC16.2 | Cập nhật số lượng trong giỏ | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | 05_BangChung_KiemThu/thesis-revision/checkout-cod-retry/runtime.json, 05_BangChung_KiemThu/local-account-tests/cart-cleanup.json |
| UC16.3 | Xóa sản phẩm khỏi giỏ | PARTIAL | Có ca dọn toàn bộ giỏ qua POST từ lần kiểm thử trước. Xóa riêng một dòng còn UNVERIFIED. | 05_BangChung_KiemThu/thesis-revision/checkout-cod-retry/runtime.json, 05_BangChung_KiemThu/local-account-tests/cart-cleanup.json |
| UC16.4 | Kiểm tra xung đột thành phần | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | 05_BangChung_KiemThu/thesis-revision/checkout-cod-retry/runtime.json, 05_BangChung_KiemThu/local-account-tests/cart-cleanup.json |
| UC17 | Đặt hàng và thanh toán | PARTIAL | Tạo đơn COD từ giỏ và mở trang cảm ơn. Giao dịch VNPAY, SePay và đối soát UNVERIFIED. | 05_BangChung_KiemThu/thesis-revision/checkout-cod-retry/runtime.json |
| UC18.1 | Theo dõi trạng thái đơn hàng | PARTIAL | Mở danh sách, thấy đơn hoàn thành và nút đánh giá của dòng mua. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC18.2 | Hủy đơn hàng của tôi | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC18.3 | Mua lại đơn hàng | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC18.4 | Thanh toán lại đơn hàng | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC19 | Đánh giá sản phẩm | PARTIAL | Gửi đánh giá 5 sao có tiêu đề và nhận xét. Tệp text bị từ chối. Phần thưởng và giới hạn dung lượng/pixel còn UNVERIFIED. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json, 05_BangChung_KiemThu/thesis-revision/review-media/runtime.json, 05_BangChung_KiemThu/review-staging-summary.json |
| UC20 | Đặt câu hỏi về sản phẩm | PARTIAL | Khách chưa đăng nhập thấy hướng dẫn. Nội dung toàn khoảng trắng bị từ chối. Gửi hợp lệ hiện công khai. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json, 05_BangChung_KiemThu/thesis-revision/question-moderation/runtime.json |
| UC21 | Tương tác và mua hàng trong livestream | UNVERIFIED | Requires authenticated live session and write-capable fixture. | Static source evidence only |
| UC22 | Điểm danh và tích điểm thưởng | PARTIAL | Ghi điểm danh, lịch sử 10 Xu và khóa nút sau lần đầu trên replica set. Fixture cung cấp thời gian đã xem. | 05_BangChung_KiemThu/thesis-revision/reward-replicaset/runtime.json, 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC23 | Đánh giá tính năng hệ thống | PARTIAL | Feedback route and current UI are present. Submission and admin aggregation were not executed. | Local Playwright manifest and screenshots |
| UC24 | Chat với nhân viên tư vấn | UNVERIFIED | Requires authenticated customer/staff interaction. | Static source evidence only |
| UC25 | Chat với trợ lý AI Syna | PARTIAL | Chat widget opened and remained within viewport. A live AI response was not requested. | Local Playwright manifest and screenshots |
| UC26 | Xem dashboard nhân viên | PARTIAL | Staff test account loaded staff_dashboard with HTTP 200. Dashboard actions were not executed. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC27 | Xem thông báo | PARTIAL | Admin test session received JSON HTTP 200 from the notification-seen route. Notification state mutation was not asserted. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC28.1 | Xem chi tiết đơn hàng | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC28.2 | Cập nhật trạng thái đơn hàng | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC29.1 | Thêm sản phẩm | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC29.2 | Sửa sản phẩm | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC29.3 | Xóa sản phẩm | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC29.4 | Ẩn hoặc hiện sản phẩm | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC30.1 | Phản hồi đánh giá | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC31.1 | Trả lời câu hỏi sản phẩm | PARTIAL | Nhân viên gửi phản hồi, storefront hiện nội dung cửa hàng trả lời. | 05_BangChung_KiemThu/thesis-revision/question-moderation/runtime.json, 05_BangChung_KiemThu/thesis-revision/checkout-cod/runtime.json |
| UC31.2 | Ẩn câu hỏi | PARTIAL | Quản trị viên xác nhận ẩn, câu hỏi biến mất trên storefront. | 05_BangChung_KiemThu/thesis-revision/question-moderation/runtime.json, 05_BangChung_KiemThu/thesis-revision/checkout-cod/runtime.json |
| UC32.1 | Trả lời tin nhắn khách hàng | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC32.2 | Xem lịch sử hội thoại | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/local-account-tests/staff-pages.json, 05_BangChung_KiemThu/local-account-tests/account-test-results.json, 05_BangChung_KiemThu/local-account-tests/logout-notification.json |
| UC33.1 | Ghim sản phẩm trong live | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | Static source evidence only |
| UC33.2 | Thêm deal trong live | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | Static source evidence only |
| UC33.3 | Xóa deal trong live | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | Static source evidence only |
| UC34 | Xem dashboard và báo cáo thống kê | PARTIAL | PASS mở admin_reports bằng Chrome với quản trị viên fixture. Thao tác chức năng cụ thể ở các bảng con và ca ngoại lệ cần bằng chứng riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC35.1 | Thêm người dùng | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC35.2 | Sửa người dùng | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC35.3 | Xóa người dùng | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC36.1 | Thêm danh mục | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC36.2 | Sửa danh mục | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC36.3 | Xóa danh mục | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC37.1 | Thêm voucher | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC37.2 | Sửa voucher | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC37.3 | Xóa voucher | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC38.1 | Tạo Flash Sale | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC38.2 | Sửa Flash Sale | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC38.3 | Bật hoặc tắt Flash Sale | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC38.4 | Xóa Flash Sale | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC39 | In hóa đơn / phiếu giao hàng | PARTIAL | PASS mở admin_orders bằng Chrome với quản trị viên fixture. Thao tác chức năng cụ thể ở các bảng con và ca ngoại lệ cần bằng chứng riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC40.1 | Duyệt đánh giá | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC40.2 | Ẩn đánh giá | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC40.3 | Xóa đánh giá | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC41.1 | Gắn tag cho sản phẩm | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | Static source evidence only |
| UC41.2 | Duyệt tag đề xuất | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | Static source evidence only |
| UC42.1 | Tạo phiên livestream | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC42.2 | Sửa phiên livestream | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC42.3 | Xóa phiên livestream | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC42.4 | Cập nhật trạng thái livestream | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC42.5 | Phát voucher trong livestream | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC43.1 | Thiết lập chiến dịch thưởng | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | Đối chiếu mã nguồn |
| UC43.2 | Bật hoặc tắt chiến dịch thưởng | UNVERIFIED | Chưa có bằng chứng trực tiếp cho thao tác của bảng này. | Đối chiếu mã nguồn |
| UC44.1 | Tạo chiến dịch video | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC44.2 | Duyệt kịch bản video | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC44.3 | Xuất bản video sản phẩm | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC44.4 | Hủy chiến dịch video | UNVERIFIED | Mới có bằng chứng cấp nhóm hoặc mở màn hình. Thao tác của bảng này cần xác minh riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC45 | Giám sát chất lượng tìm kiếm | PARTIAL | PASS mở admin_search_ops bằng Chrome với quản trị viên fixture. Thao tác chức năng cụ thể ở các bảng con và ca ngoại lệ cần bằng chứng riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |
| UC46 | Xem và xuất báo cáo phản hồi | PARTIAL | PASS mở admin_feature_feedback bằng Chrome với quản trị viên fixture. Thao tác chức năng cụ thể ở các bảng con và ca ngoại lệ cần bằng chứng riêng. | 05_BangChung_KiemThu/thesis-revision/verified-run/runtime.json |

## Bản Word và bằng chứng

Bản chỉnh sửa lưu tại `KLTN_BaoCao_8Chuong_REVISED.docx`. Tô vàng phần chữ cập nhật và chú thích của 14 hình thay. Bản xuất Microsoft Word có 636 trang, giữ 235 bảng và 293 hình. Đã xác nhận số trang của 33 mục được kiểm tra trong mục lục, danh mục hình và danh mục bảng. Kiểm tra bố cục dùng bản tổng quan và xem riêng các trang chứa thay đổi chính. Một số trang nối bảng hoặc chú thích của các hình ngoài phạm vi cập nhật vẫn có nhiều khoảng trắng. [Kiểm tra cấu trúc và phân trang](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/document-qa.json)

Hai cơ sở dữ liệu fixture đã được dọn và các container kiểm thử tạm đã được gỡ. Cổng 8080 tiếp tục trả HTTP 200 sau lượt đối chiếu. [Môi trường và kết quả dọn fixture](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-revision/environment-and-cleanup.json)
