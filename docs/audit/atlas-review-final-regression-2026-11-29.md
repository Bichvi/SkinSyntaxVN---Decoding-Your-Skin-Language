# SkinSyntaxVN — Hồi quy cuối trước khi merge

Ngày 29/11/2026 (UTC+7). Nhánh `dev`, HEAD `73501698989c517a545b2212798aacbd5f476084`. Kiểm tra bản review trong working tree theo [báo cáo triển khai](atlas-review-implementation-report-2026-11-29.md).

## Diff và phạm vi

`git status --short --branch --untracked-files=all`, `git diff`, `git diff --cached --stat` và `git diff --check` được dùng để rà các file. Index Git trống. Baseline có 4 file tracked sửa và 5 file untracked đã tồn tại.

| File ở baseline | Phần thay đổi đã rà |
|---|---|
| `backend/app/controllers/SanPhamController.php` | Khối review trong `chitiet()`: mã SKU, hồ sơ quyền đọc, `review_page`, dữ liệu phân trang cho view |
| `backend/app/models/DanhGia.php` | Truy vấn ID chuỗi/số, nguồn mới/legacy, thống kê và badge, quyền review theo lô. Thân writer `addReview()` giữ nguyên |
| `frontend/views/chitiet.php` | Render thống kê review, trạng thái rỗng, sửa markup trong thẻ review, link phân trang |
| `frontend/views/admin/dashboard.php` | Hai dòng chữ của thẻ review chưa phản hồi |
| `backend/tests/unit/ProductReviewReadModelTest.php` | Test fixture review và render template |
| `docs/audit/atlas-admin-review-readonly-audit-2026-11-29.md` | Audit sẵn có |
| `docs/audit/atlas-review-implementation-report-2026-11-29.md` | Báo cáo triển khai sẵn có |
| `docs/audit/customer-shopping-flow-phase0-validation.md` | Tài liệu sẵn có |
| `docs/audit/customer-shopping-flow-technical-audit.md` | Tài liệu sẵn có |

Hai báo cáo kiểm tra là file mới duy nhất trong Git status của lượt này, gồm tài liệu này và [audit demo](product-review-chrome-demo-implementation-2026-11-29.md). Hai ảnh Chrome nằm trong `output/playwright/` đã được Git ignore. `git diff --exit-code HEAD` với các đường dẫn model catalog và Admin, controller ghi review, AI, nội dung cache, thực nghiệm và luận văn trả exit 0. Routine, livestream, video reward và các module khác nằm ngoài diff.

## Kết quả kiểm tra

| Trạng thái | Kiểm tra và căn cứ |
|---|---|
| PASS | PHP syntax 5 file. `ProductReviewReadModelTest.php` 16/16. `AdminDashboardAnalyticsTest.php` 9. `SimilarProductsTest.php` 41. `SanPhamRoutineStepTest.php` 10. `VideoWatchXuGateTest.php` 8. `live_logic_test.php` 16. `SearchRankingTest.php` 37. `HomeReasonDetailTest.php` 34. `home_recommend_client_test.php` 11 dòng PASS. `BrokenRoutesWiringTest.php` exit 0. Tất cả chạy bằng PHP CLI cục bộ |
| PASS | Atlas chỉ đọc qua model. SKU 7 giữ 4.8 / 298, 0 review và không tạo phân bố. SKU 6375 có 2 review đã khử trùng, lọc 5 sao trả 2, lọc 4 sao trả 0. Hai trang cấu hình 1 review/trang trả nguồn mới và legacy. SKU 5827 có 1 review với ảnh hợp lệ theo model |
| PASS | Chrome qua Playwright CLI, 16 kiểm tra ở 1440×900 và 390×844. Render đúng SKU 7 và 6375 bằng fixture. Nhấp lọc sao, lọc ảnh và ảnh tải xong. Fixture 9 review thử giới hạn 8/trang, trang 2 trả 1 và giữ cả hai bộ lọc. Không có tràn ngang ở khối review trong kiểm tra. [Desktop](../../output/playwright/atlas-review-regression-sku7-desktop.png) · [Mobile](../../output/playwright/atlas-review-regression-sku7-mobile.png) |
| PASS | PHP CLI với collection giả trong bộ nhớ. 7 kiểm tra quyền gồm đúng chủ đơn completed, từ chối pending, sai chủ, sai SKU, dòng đơn của SKU khác, từ chối lặp tuần tự và quyền batch với SKU chuỗi/số |
| PASS | Review hiển thị và số liệu thống kê đọc đúng. Trạng thái Atlas hiện có 10 review `hien_thi` trong collection chính. Test xác nhận badge chỉ bật khi khớp khách/đơn completed/dòng SKU, phân bố chỉ đếm review chi tiết và aggregate giữ nguyên |
| PASS | Admin `QuanTri::getDashboardSummary()` chỉ đọc trả 7 review chưa phản hồi và doanh thu **1.007.340.000 ₫**, khớp snapshot audit. Thẻ giao diện lấy chỉ số chưa phản hồi, với bộ lọc theo `phan_hoi_shop`. Tại thời điểm đọc có 2.363 đơn, 8 đang chờ xử lý |
| PASS | Top 24 Bayes chỉ đọc. Áp dụng bộ lọc catalog, 60 ứng viên và công thức `m=21, C=4.889` như lần trước. Điểm MongoDB khớp PHP trong sai số `1e-9`. Hash danh sách đúng thứ tự, SKU, lượt và điểm của Top 24 khớp báo cáo triển khai `d7a88e9032618c538ba99ab846c8c0cf141ce632f13e2ee75a14700e1ed837f1`. Hash file cache cục bộ trước/sau bằng `80106FB7DACC7FFD5CEE6DE20B615B907B32172FD3B5E09C55BFA9FDA79CEF64` |
| NOT RUN | POST, upload thật, ghi trạng thái, dữ liệu thống kê sau insert, thông báo và cấp Xu. GET qua ứng dụng thật có tác dụng phụ ghi theo dõi lượt xem. Browser dùng route fixture chỉ GET, đúng template PDP và CSS repo. Mọi dữ liệu review trong fixture chỉ tồn tại trong bộ nhớ |
| BLOCKED | Xác minh chống trùng đồng thời với Atlas. `listIndexes()` chưa có unique index review theo order/item. Không truy vấn ghi index và không gửi đồng thời. Code hiện thử tạo index tại thời điểm ghi và tiếp tục sau lỗi tạo index |
| NOT RUN | Endpoint và cache Recommendation production, BPR experiment, toàn bộ AI E2E |
| BLOCKED | GitNexus impact theo audit trước không ra kết quả. Lượt này dùng diff và truy vết caller thực tế bằng `rg` |

Không còn **FAIL** ở các phép kiểm đã chạy lại. Lần đầu Chrome fixture dùng đường dẫn tương đối sai cho ảnh nên ảnh trả 404. Sửa URL của fixture sang đường dẫn tuyệt đối cục bộ và chạy lại đạt 16/16. CSP của fixture chặn font ngoài và request similar-products theo thiết kế, nên phần này không dùng để xác nhận asset từ mạng hoặc module similar qua browser.

## Caller và kiểm tra luồng ghi

- `SanPhamController::chitiet()` là caller ứng dụng của `getReviewPage()` và `getReviewStats()`. `TaiKhoanController` dùng `canUserReviewProductsBatch()`. `QuanTri` và `DanhGia::addReview()` gọi quyền theo sản phẩm. Thay đổi chọn kiểu mã được kiểm tra ở cả singleton và batch.
- Recommendation chạy từ `SanPham::getSimpleRecommenderProducts()` và các caller trong `SanPham`, dựa trên `san_pham.diem_danh_gia` và `so_luong_danh_gia`. Không có call trực tiếp tới read model review mới. So sánh Top 24 là so pipeline chỉ đọc, chưa qua HTTP hoặc cache production.
- Qua đọc code, `customerReviewSave()` xử lý upload trước khi `addReview()` trả kết quả kiểm quyền. Có khả năng để lại file nếu phần ghi bị từ chối. Đây là hành vi có sẵn, chưa tái hiện bằng upload và chưa sửa trong hồi quy đọc. `addReview()` đặt trạng thái `hien_thi`; phần thống kê đọc kiểm tra tách riêng số review chi tiết khỏi rating/count catalog.

Không có thao tác migration, seed hoặc ghi Atlas. Giữ thay đổi sẵn có và dừng ở bản kiểm chứng cục bộ để chủ dự án rà trước khi merge.
