  # Nghiệm thu cuối chức năng đổi trả và hoàn tiền

Ngày 02/12/2026. Checkout `chore/production-cicd`, HEAD `f81acd7718f44b235f3784fd75afe89b4a544294`. Nghiệm thu source hiện tại trong worktree, gồm các thay đổi hậu mãi đã có từ trước.

## Môi trường

Chrome/Playwright mở `http://localhost:8080` ở 1440 × 980 và 390 × 844. Proxy riêng của test chuyển đúng origin này vào PHP fixture tại `127.0.0.1:18089` và từ chối origin khác. Cả trình duyệt và API phải nhận header nhận diện fixture trước khi đăng nhập. PHP fixture mount cùng source và dùng MongoDB `skinsyntax_commerce_audit` trên replica set `commerceAudit`. Script xác minh replica set và tài khoản test trước khi tạo hoặc đọc dữ liệu. Listener Nginx đang chiếm cổng 8080 được giữ nguyên. Không dùng dữ liệu thật, không ghi production, không commit, push hoặc deploy.

Đã đối chiếu `docs/commerce-aftercare.md`, route trong `store_assistance.php`, controller, service, policy, các view hậu mãi, callback của `HoaDon` và điều kiện doanh thu trong `QuanTri`. GitNexus không suy ra caller của `AftercareController::save` do route gọi qua bảng ánh xạ. Đã đối chiếu điểm gọi thực tế và kiểm tra chức năng qua route.

## Phát hiện và sửa

| Vấn đề | Thay đổi | Kết quả sau sửa |
|---|---|---|
| Danh sách hoàn tiền ở 390 px đẩy số tiền còn thiếu và nút mở phiếu sang vùng cuộn ngang | Giữ mã đơn, khách hàng, trạng thái, số còn phải hoàn và nút mở trong khung nhìn nhỏ. Giữ các cột đầy đủ ở desktop và dữ liệu chi tiết trong phiếu | PASS qua ảnh Chrome và kiểm tra tọa độ nút ở 390 px |
| Khi chuyển sang xem lại, cuộn mượt có thể để nội dung nằm dưới header cố định | Đưa focus và cuộn tức thì tới tiêu đề xem lại. Thêm khoảng đệm cuộn cho liên kết vào phiếu | PASS qua Chrome ở cả hai kích thước |
| Form nhân viên gửi cả mã đơn và mã phiếu nhưng thao tác chỉ căn cứ mã phiếu | Route kiểm tra vai trò trước xử lý và yêu cầu phiếu thuộc đúng mã đơn đã gửi | PASS khi phiếu và mã đơn không khớp, và khi tài khoản khách gửi thao tác nhân viên |

## Kết quả phần mềm

| Hạng mục | Kết quả | Bằng chứng |
|---|---|---|
| Khách ở 1440 px và 390 px | PASS | Vào từ Hỗ trợ đổi trả, chọn đơn, xem lại, gửi hai ảnh và một video, mở lịch sử và xem tổng hoàn. Kiểm tra MIME sai, thiếu dữ liệu và đổi ý ngoài bảy ngày |
| Staff ở 1440 px và 390 px | PASS | Tiếp nhận, duyệt, chờ hàng, xác nhận đã kiểm tra, duyệt khoản hoàn, từ chối ảnh chứng từ sai, ghi hai lần chuyển 40.000 đ và 60.000 đ, tìm theo mã lần đầu và mở chứng từ trong tab Chrome |
| Admin ở 1440 px và 390 px | PASS | Từ chối khiếu nại ngoài hạn có lý do, duyệt/nhận hàng/ghi xuất đổi cùng SKU và mở Quản lý hoàn tiền |
| Phân quyền và đường bằng chứng | PASS | Sai chủ đơn trả 404, khách vào khu vực Staff hoặc gửi thao tác Staff trả 403, CSRF sai trả 403. Staff đọc chứng từ, chủ đơn không đọc được chứng từ nội bộ. Video đúng MIME và hỗ trợ HTTP 206 |
| Đối chiếu MongoDB | PASS | Mỗi lượt Chrome có đúng hai bản ghi chuyển kèm chứng từ, tổng phiếu và tổng hoàn trên đơn đều 100.000 đ. Trạng thái thanh toán gốc vẫn `paid`, tổng đơn giữ nguyên. Đổi cùng SKU chỉ giảm kho từ 3 xuống 2, không tạo khoản hoàn |
| Ghi trùng và đồng thời | PASS | Chạy bốn tiến trình mỗi nhóm. Chỉ một bản ghi hoàn được tạo cho cùng mã. Cả sáu kiểm tra kho, voucher, checkout, hoàn, mã hoàn và mã thanh toán đạt |
| Đơn hàng, thanh toán, doanh thu, quyền lợi | PASS trong fixture | 19 ca tích hợp. Gồm COD chưa thu, hủy đơn đã trả, giao lại, kết toán COD, thanh toán đến muộn, callback lặp, hoàn SePay nhiều lần, doanh thu QR gốc, điểm/Xu/voucher, rollback và checkout |
| SYNA, checkout, điểm và các test unit liên quan | PASS | 273 kiểm tra qua 14 script. `ChatAgentOrdersTest.php` ban đầu FAIL trên PHP host do output đã gửi trước HTTP status. Chạy lại trong PHP fixture với `output_buffering=4096` đạt 10/10. Ba script Chat Agent còn lại cũng đạt |
| Index hậu mãi | PASS | Dry-run từ source. Tạo rồi gỡ riêng index V2 trong fixture và xác nhận index V1 còn nguyên |
| Cú pháp và diff | PASS | `php -l`, `node --check` và `git diff --check` exit 0. Kiểm tra detector UI nguồn trả danh sách rỗng, có giới hạn với view PHP |
| Nginx hiện hữu và cổng thanh toán thật | BLOCKED | 8080 hiện hữu không được chứng minh dùng DB test. Giao dịch thật, webhook bên ngoài và chuyển tiền thật nằm ngoài phạm vi fixture |
| Thiết bị vật lý | BLOCKED | Kiểm tra bằng Chrome với viewport và touch mô phỏng. Không có thiết bị di động vật lý trong lượt này |

Hai lượt Chrome chạy song song ban đầu dùng cùng mã đơn do bộ test tạo mã theo thời gian với bước quá nhỏ. Đã đổi sang bộ đếm nguyên tử của MongoDB fixture. Kết quả cuối dùng mã riêng cho mỗi lượt.

## DOCX V9 và PDF

- PASS xuất PDF chỉ đọc bằng Microsoft Word với macro tắt. DOCX V9 giữ nguyên hash. So với V8, 168 phần trong gói DOCX trùng byte, chỉ `word/document.xml` thay đổi.
- PASS kiểm tra 575 trang A4. Word và PDF cùng báo 575 trang. Số chân trang 2–575 khớp vị trí trang. Đã xem ảnh thu nhỏ của toàn bộ trang và ảnh 115 DPI của các trang có nội dung đổi: 155–157, 185–188 và 373. Bảng tiếp nối qua trang, đọc được nội dung và thấy highlight vàng ở các đoạn hậu mãi. Các trang phụ lục 555–575 trùng pixel ở 36 DPI với bản xuất V8 cuối. Vị trí và số ảnh hiển thị theo trang khớp kết quả đối chiếu.
- FAIL ở mức đồng bộ nguyên văn thông báo. V9 trang 156, bước 9.7.1 còn trích dẫn câu báo ảnh quá 2 MB của bản cũ. Website hiện dùng câu báo chung tệp không hợp lệ hoặc vượt giới hạn. Hành vi và giới hạn 2 MB đúng. Giữ DOCX gốc để nghiệm thu, chưa sửa câu trích dẫn trong Word.
- Giới hạn kiểm tra trình bày: 575 trang được xem tổng quan. Tám trang thay đổi được xem ở độ phân giải cao. Kết quả không bao hàm việc đọc từng chữ ở độ phóng đại 100% trên 567 trang kế thừa.

## Tái lập

- `node backend/tests/integration/commerce-aftercare-browser.cjs` với `COMMERCE_WIDTH=390` hoặc `1440`, `PLAYWRIGHT_MODULE` trỏ tới Playwright cục bộ và `COMMERCE_SCREENSHOTS` trỏ tới thư mục bằng chứng. Chrome Stable được chọn qua `channel: 'chrome'`.
- `docker exec commerce-audit-web php /var/www/html/tests/integration/CommerceAftercareTest.php`.
- `CommerceConcurrencyTest.php` với `prepare`, bốn worker cho từng thao tác `cancel`, `checkout`, `refund`, `payment` và `verify`. Tất cả bước cùng dùng mã fixture trả về từ `prepare`.
- Unit: `CheckoutCoreTest`, `RewardRulesTest`, `RewardLedgerTest`, `RewardServiceTest`, `HoaDonVideoXuLoyaltyTest`, `TierVoucherTest`, `ProductReviewReadModelTest`, `SupportContentTest`, `SupportRankTest`, `RewardControllerTest`, `ChatAgentOrdersTest`, `ChatAgentGateTest`, `ChatAgentStreamTest`, `ChatAgentInternalControllerTest`.
- Ảnh Chrome: [bằng chứng nghiệm thu](D:/xampp/htdocs/fe/output/playwright/final-aftercare/verified). PDF: [KLTN V9](D:/xampp/htdocs/fe/output/pdf/KLTN_V9_HauMai_Acceptance.pdf). Script kiểm tra PDF: `report/khoa-luan/_SPEC_AUDIT/12_Aftercare_20261202/inspect-acceptance-pdf.py`.
