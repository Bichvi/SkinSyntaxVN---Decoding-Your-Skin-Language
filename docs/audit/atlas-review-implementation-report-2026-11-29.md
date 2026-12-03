# SkinSyntaxVN — Sửa luồng đọc và hiển thị đánh giá

Ngày kiểm chứng 29/11/2026 (UTC+7). Nhánh `dev`, baseline `73501698989c517a545b2212798aacbd5f476084`. Căn cứ triển khai là [audit Atlas chỉ đọc](atlas-admin-review-readonly-audit-2026-11-29.md). Ba báo cáo audit có sẵn trong working tree đã được giữ nguyên.

## Đã sửa

- `backend/app/models/DanhGia.php` giữ cả kiểu chuỗi và số nguyên khi tìm SKU, kể cả truy vấn review theo lô. Bộ lọc sử dụng trạng thái đang hiển thị `hien_thi/active` hoặc trạng thái vắng mặt theo quy ước cũ. Bản legacy đã có `legacy_ma_danh_gia` tương ứng vẫn được khử trùng. Ảnh từ mảng BSON được chuẩn hóa để render.
- `getReviewStats()` đọc nguyên `san_pham.diem_danh_gia` và `so_luong_danh_gia` làm điểm và lượt tổng hợp. `approximateBreakdown()` đã bị bỏ. Khi có review chi tiết, biểu đồ chỉ đếm số sao hợp lệ từ những bản ghi chi tiết đang hiển thị, với mẫu số riêng được ghi rõ trên giao diện. Khi thiếu dữ liệu chi tiết, PDP hiển thị trạng thái thiếu phân bố.
- Badge “Đã mua hàng” yêu cầu tham chiếu khách, đơn và dòng đơn. Đơn phải thuộc khách ghi trên review, ở trạng thái hoàn thành và có dòng đơn cùng SKU. Badge được tính cho các review trên trang đang xem. Luồng xem PDP chỉ tìm hồ sơ khách đã có khi kiểm tra quyền viết đánh giá. Cách xử lý của các caller khác giữ mặc định cũ.
- `SanPhamController::chitiet()` dùng SKU của product document đã tìm được, đọc `review_page`, trả 8 review mỗi trang và giữ tab, sao, bộ lọc ảnh trong link phân trang. Bước tìm product đang bán trên website vẫn diễn ra trước truy vấn review. Chỉnh sửa template giới hạn ở khối review.
- `frontend/views/admin/dashboard.php` đổi nhãn thành “Đánh Giá Chưa Phản Hồi” và “cần shop phản hồi”. Truy vấn đếm, dữ liệu Admin và logic doanh thu giữ nguyên.

## Bằng chứng Atlas trước và sau

Kết nối tới Atlas, database `skinsyntax`. Snapshot lấy hai field rating/count từ `san_pham` bằng `findOne` với projection theo SKU chuỗi và số. Sau sửa, phép tích hợp gọi thêm `getReviewStats()`, `getReviewPage()` và truy vấn đếm KPI. Output chỉ có aggregate, số review, số sao, nguồn collection và số badge.

| SKU | Rating / lượt trước | Rating / lượt sau | Review chi tiết PDP (model) | Phân bố từ review chi tiết | Badge đã mua |
|---|---|---|---:|---|---:|
| 7 | 4.8 / 298 | 4.8 / 298 | 0 | Thiếu dữ liệu | 0 |
| 5827 | 5.0 / 1 | 5.0 / 1 | 1 | 5 sao × 1 | 0 |
| 5936 | 0 / 0 | 0 / 0 | 1 | 4 sao × 1 | 0 |
| 6375 | 5.0 / 1 | 5.0 / 1 | 2 | 5 sao × 2 | 0 |
| 6376 | 5.0 / 1 | 5.0 / 1 | 1 | 5 sao × 1 | 0 |

- **SKU 6375:** Atlas có một review mới và hai document legacy. Bản đã migrate bị khử trùng. Bản legacy có SKU dạng số được đọc. Lọc 5 sao trả 2, lọc 4 sao trả 0. Với cấu hình tích hợp 1 mục/trang, hai trang trả lần lượt bản mới và bản legacy.
- **SKU 5827:** Lọc ảnh trả một review với một phần tử ảnh sau chuẩn hóa BSON. Render template với fixture xác nhận thẻ ảnh xuất hiện.
- **SKU 6377:** `SanPham::find('6377', true)` trả `false`. Với guard hiện hữu của controller, SKU này không đến bước đọc review cho PDP.
- **Admin:** 7 trước và 7 sau. Truy vấn `danh_gia_san_pham.countDocuments` kiểm tra `phan_hoi_shop=null`, `phan_hoi_shop.noi_dung=''` hoặc field nội dung vắng mặt.

## Đã kiểm thử

Mọi lệnh PHP chạy bằng `D:/xampp/php/php.exe` tại root repository.

| Phép kiểm tra | Kết quả |
|---|---|
| `php -l` cho 5 file PHP thay đổi/thêm | PASS, cả 5 exit 0 |
| `php backend/tests/unit/ProductReviewReadModelTest.php` | PASS, 16 kiểm tra, 0 lỗi. ID kiểu hỗn hợp, review trùng/ẩn, phân trang, lọc sao/ảnh, aggregate, badge, render PDP SKU 7 và link giữ bộ lọc |
| `php backend/tests/unit/AdminDashboardAnalyticsTest.php` | PASS, 9 kiểm tra |
| `php backend/tests/unit/SimilarProductsTest.php` | PASS, 41 kiểm tra |
| `php backend/tests/unit/SanPhamRoutineStepTest.php` | PASS, 10 kiểm tra |
| `php backend/tests/unit/VideoWatchXuGateTest.php` | PASS, 8 kiểm tra |
| `php backend/tests/unit/live_logic_test.php` | PASS, 16 kiểm tra |
| `php backend/tests/unit/SearchRankingTest.php` | PASS, 37 kiểm tra |
| `php backend/tests/unit/HomeReasonDetailTest.php` | PASS, 34 kiểm tra |
| `php backend/tests/home_recommend_client_test.php` | PASS, 11 dòng PASS, exit 0 |
| PHP CLI đọc Atlas qua model review đã sửa | PASS, exit 0. Bao gồm 5 SKU, kiểm tra orphan, bộ lọc, phân trang và KPI Admin như trên |
| PHP CLI chạy pipeline Bayes chỉ đọc trên Atlas | PASS, exit 0. Với `m=21`, `C=4.889`, 60 điểm từ MongoDB khớp phép tính PHP trong sai số `1e-9`. Áp dụng cùng quy tắc sắp xếp và thu được 24 SKU. SHA-256 của danh sách kết quả là `d7a88e9032618c538ba99ab846c8c0cf141ce632f13e2ee75a14700e1ed837f1` |

Phép Bayes dùng điều kiện lọc của `SanPham` và chạy lại pipeline trực tiếp trên `san_pham`. Hai field đầu vào của 5 SKU đã được đối chiếu trước/sau. Các file thuật toán, dữ liệu thực nghiệm và cache Recommendation nằm ngoài diff.

## Chưa kiểm thử

- **NOT RUN — browser E2E và gửi review.** GET PDP thông thường ghi lượt xem. POST ghi review, có thể tạo index và cộng Xu. Phạm vi Atlas chỉ đọc cho phép kiểm tra model và render HTML với fixture.
- **NOT RUN — so sánh Top 24 trước/sau qua endpoint hoặc cache Recommendation, full BPR experiment và E2E AI.** Pipeline Bayes chỉ đọc kiểm tra công thức hiện tại, chưa xác nhận cache/endpoint hoặc chạy lại kết quả nghiên cứu. Các script chạy ứng dụng hoặc tái tạo cache được giữ ngoài lần kiểm tra này.
- **BLOCKED — GitNexus.** Lệnh impact không trả kết quả sau 20 giây. Phạm vi caller đã được truy vết thủ công, bao gồm đường quyền review theo lô.

## Còn tồn đọng

- Review legacy thiếu order/item vẫn có thể hiển thị như review thông thường khi SKU và trạng thái hợp lệ. Audit chưa có căn cứ backfill các liên kết này.
- Mỗi lần tải trang review hiện gom hai nguồn trước khi phân trang trong PHP. Với tập dữ liệu lớn hơn đáng kể, cần đo chi phí truy vấn và bộ nhớ trước khi thay đổi cách phân trang.
- Màn hình thật chưa được xác nhận ở kích thước rộng và hẹp. Các kiểm tra template chỉ bao phủ nội dung và URL điều hướng.

Phiên triển khai sử dụng các phép đọc trên Atlas. Working tree giữ các thay đổi code, test và báo cáo cục bộ. Không tạo database, sửa schema, migration, seed, backfill, reset, xóa hoặc ghi document Atlas. Không commit, merge, push hoặc deploy.
