# TECHNICAL AUDIT READ-ONLY — Admin Dashboard, khách hàng và review Atlas

> Dự án: SkinSyntaxVN  
> Ngày audit: 2026-11-29 (Asia/Bangkok)  
> Nhánh/commit: `dev` / `73501698989c517a545b2212798aacbd5f476084`  
> Database được cấu hình: MongoDB Atlas, database `skinsyntax`  
> Phạm vi: chỉ đọc; không sửa source, schema, collection, document, rating, tồn kho hoặc thuật toán AI

## 1. Kết luận điều hành

Nguyên nhân tổng thể là **F — có nhiều nguyên nhân cùng lúc**:

- **D đối với SKU 7:** `san_pham` có `diem_danh_gia=4.8`, `so_luong_danh_gia=298`, nhưng cả `danh_gia_san_pham` và `danh_gia` đều không có review chi tiết cho SKU 7. PDP hiển thị aggregate nhưng không có danh sách review là đúng với dữ liệu hiện có.
- **B ở cấp hệ thống:** Dashboard “7 đánh giá mới” chỉ đếm collection `danh_gia_san_pham` theo điều kiện **chưa có phản hồi shop**. PDP đọc cả `danh_gia_san_pham` và `danh_gia`, với filter hiển thị khác. Con số 7 không phải review chờ duyệt.
- **E ở cấp dữ liệu review:** 10 review trong `danh_gia_san_pham` không review nào có `ma_hoa_don` hoặc `ma_chi_tiet_hoa_don`; chỉ 8/10 customer ID còn khớp `khach_hang`; 4/8 SKU được review không còn document sản phẩm tương ứng. Không review nào đạt điều kiện liên kết đầy đủ customer–order–order item–SKU–completed.
- **A với một số SKU còn tồn tại:** model PDP trả review cho SKU 5827, 5936, 6375 và 6376. Với các SKU 5876, 6345, 6377 và 6378, model review có dữ liệu nhưng route chi tiết không thể tới phần review vì product document không tồn tại.
- **CONFLICT trong query ID:** `DanhGia::productIdCandidates()` dùng `array_unique(..., SORT_REGULAR)`, làm mất một trong hai ứng viên `"6375"` và `6375`. Vì review mới lưu SKU dạng chuỗi còn legacy có thể lưu dạng số, legacy review hợp lệ theo raw query có thể không được model PDP trả về.
- **CONFLICT trong thống kê sao:** `DanhGia::getReviewStats()` tự tạo phân bố sao bằng `approximateBreakdown()` từ average/count aggregate rồi cộng review chi tiết. Atlas không lưu phân bố sao aggregate; cách này tạo phân bố không có dữ liệu gốc và có thể cộng trùng count.

Không có thay đổi nào được triển khai. Phương án ít rủi ro được đề xuất tại mục 10.

## 2. Phương pháp và bảo toàn

### 2.1 Bằng chứng

- **VERIFIED-CODE:** đọc trực tiếp controller, model, view, route và script migration tại commit nêu trên.
- **VERIFIED-RUNTIME:** `DB_MODE=atlas`, database `skinsyntax`, `ping=ok`; các số tổng hợp được lấy bằng `find`, `countDocuments` hoặc đọc collection với projection tối thiểu rồi tổng hợp trong bộ nhớ.
- **BLOCKED:** không suy diễn nguồn gốc từng rating aggregate nếu document không có field provenance; không xác nhận account/order “thật” chỉ dựa trên việc thiếu cờ test.
- **CONFLICT:** code hoặc dữ liệu không đáp ứng cùng một contract.

### 2.2 Dữ liệu không được đọc/xuất

Audit không xuất tên, email, số điện thoại, địa chỉ, nội dung review, mật khẩu, token, URI Atlas hoặc credential. Projection chỉ lấy ID quan hệ, trạng thái, số tiền, ngày, rating/count, cờ test và metadata ảnh.

### 2.3 Thao tác không thực hiện

- Không `insert`, `update`, `delete`, `createIndex`, migration, seed, cleanup hoặc reset.
- Không mở PDP qua controller vì `SanPhamController::chitiet()` có thể gọi `DanhGia::resolveCustomerByEmail()` và hàm này có nhánh tạo `khach_hang` nếu tài khoản đăng nhập chưa có record khách hàng.
- Không chạy `scripts/migrate_reviews_to_danh_gia_san_pham.php`; script này có `insertOne`.
- GitNexus `status` không trả dữ liệu sau 20 giây và được dừng; repository vẫn ghi “index pending”. Call graph được bù bằng route/symbol search và đọc code trực tiếp.

## 3. Truy vết doanh thu Admin

### 3.1 Luồng code

| Bước | File/symbol | Hành vi |
|---|---|---|
| Route/controller | `backend/app/controllers/QuanTriController.php::adminDashboard()` | Gọi `QuanTri::getDashboardSummary()` và `getDailySalesTrend(start,end)` |
| KPI tổng doanh thu | `backend/app/models/QuanTri.php::getDashboardSummary()` | Đọc toàn bộ `hoa_don`; cộng `tong_tien` khi `isRevenueOrder()` trả true |
| Quy tắc doanh thu | `QuanTri::isRevenueOrder()` | Chỉ `trang_thai` chuẩn hóa thành `completed`; QR/transfer phải có payment status chuẩn hóa thành `paid`; phương thức khác, gồm COD, được tính khi completed |
| Ngày doanh thu | `QuanTri::getRevenueOrderDate()` | Ưu tiên `ngay_hoan_thanh`, `thoi_gian_hoan_thanh`, sau đó `ngay_dat`, `created_at` |
| Biểu đồ ngày | `QuanTri::getDailySalesTrend()` | Dùng cùng `isRevenueOrder()` nhưng chỉ lấy đơn nằm trong khoảng lọc |
| View | `frontend/views/admin/dashboard.php` | KPI `doanhThu` là lũy kế; `periodRevenue` là tổng các dòng `salesTrend` trong khoảng ngày |

### 3.2 Đối chiếu Atlas

| Chỉ số | Kết quả VERIFIED-RUNTIME |
|---|---:|
| Tổng `hoa_don` | 2.363 |
| `pending` | 11 |
| `confirmed` | 36 |
| `shipping` | 25 |
| `completed` | 2.118 |
| `cancelled` | 173 |
| Đơn được tính doanh thu | 2.117 |
| Tổng doanh thu | **1.007.340.000đ** |
| 23–29/11/2026 | **1 đơn / 39.000đ** |

Phân rã doanh thu:

| Phương thức/trạng thái thanh toán | Số đơn completed | Được tính | Số tiền được tính |
|---|---:|---:|---:|
| COD — `Đã thanh toán` | 1.515 | 1.515 | 723.891.000đ |
| COD — `Chua thanh toan` | 8 | 8 | 6.961.000đ |
| `bank_transfer_qr` — `Đã thanh toán` | 594 | 594 | 276.488.000đ |
| `bank_transfer_qr` — `Cho chuyen khoan` | 1 | 0 | 0đ; đơn có `tong_tien=30.000đ` bị loại |

Atlas có tổng cộng 1.694 đơn COD, 665 QR và 4 VNPAY. Không có đơn VNPAY completed trong dữ liệu được audit nên VNPAY không đóng góp doanh thu hiện tại.

### 3.3 Giải thích chênh lệch KPI và khoảng ngày

Không có mâu thuẫn số học. `1.007.340.000đ` là tổng lũy kế 2.117 đơn đủ điều kiện trong toàn bộ collection; `39.000đ` là đúng một đơn có ngày doanh thu từ 23 đến 29/11/2026. Hai card dùng cùng rule trạng thái/thanh toán nhưng khác phạm vi thời gian.

### 3.4 COD, test, hủy và chưa hoàn tất

- Đơn cancelled/pending/confirmed/shipping không được tính.
- COD completed được tính kể cả `status_thanh_toan` còn “Chua thanh toan”; hiện có 8 đơn như vậy, tổng 6.961.000đ.
- `getDashboardSummary()` không có filter order test. Audit không thấy revenue order nào có cờ test đã biết (`is_test`, `is_test_order`, `data_class=test`, `test_run_id`) hoặc liên kết customer `is_test_account=true`, nhưng điều này không chứng minh không có fixture cũ chưa gắn cờ.
- Khuyến nghị sau audit phải quyết định nghiệp vụ: COD completed có mặc nhiên được coi là đã thu tiền hay không. Không đổi rule trong giai đoạn này.

## 4. Truy vết 185 khách hàng

### 4.1 Nguồn KPI

Dashboard dùng collection `khach_hang`, không dùng `nguoidung`:

```text
khach_hang.countDocuments({ is_test_account: { $ne: true } })
```

Quan hệ order–customer dùng `hoa_don.ma_kh -> khach_hang.ma_kh`.

### 4.2 Đối chiếu Atlas

| Chỉ số | Kết quả |
|---|---:|
| `khach_hang` tổng cộng | 186 |
| `khach_hang` không có `is_test_account=true` | **185** |
| Customer thực có ít nhất một order | 169 |
| Customer thực chưa từng có order | 16 |
| Customer thực có ít nhất một order completed | 165 |
| Customer ID phân biệt xuất hiện trong order | 173 |
| Customer ID trong order không còn khớp `khach_hang` | 4 |
| Order thiếu `ma_kh` | 0 |

Collection `nguoidung` có 179 document: 169 có `vai_tro=khach_hang`, 10 không có role trong field được kiểm tra. Đây là store tài khoản khác với `khach_hang`; không được dùng 179 để thay KPI 185 nếu chưa chuẩn hóa identity.

Không xuất các customer ID orphan vì không cần thiết cho kết luận và tránh lộ định danh nội bộ. Trước khi sửa review/order phải quyết định cách xử lý 4 liên kết orphan; không tự tạo customer để lấp dữ liệu.

## 5. Truy vết 7 đánh giá mới

### 5.1 Dashboard thực sự đếm gì

`QuanTri::getDashboardSummary()` đọc duy nhất `danh_gia_san_pham` và đếm review có:

```text
phan_hoi_shop = null
OR phan_hoi_shop.noi_dung = ""
OR phan_hoi_shop.noi_dung không tồn tại
```

View hiển thị nhãn “7 chưa phản hồi”. Không có điều kiện `trang_thai=cho_duyet`. Vì vậy **7 là review chưa được shop phản hồi, không phải review chờ duyệt**.

### 5.2 Số liệu collection

| Chỉ số | `danh_gia_san_pham` | `danh_gia` legacy |
|---|---:|---:|
| Tổng document | 10 | 8 |
| Visible theo PDP | 10 | PDP đọc legacy nếu chưa migrate |
| Chưa phản hồi shop | **7** | Không dùng trong KPI Dashboard |
| Status `hien_thi` | 10 | Không có contract approval tương đương trong đường PDP |
| Chờ duyệt | 0 | Không xác định bằng status mới |
| Từ chối/ẩn | 0 | Không xác định bằng status mới |
| Có ảnh | 1 | PDP ép ảnh legacy thành mảng rỗng |
| Có sao hợp lệ 1–5 | 10 | 8 |
| Có `legacy_ma_danh_gia` | 7 | 7 legacy ID được tham chiếu |

Một legacy review có `ma_danh_gia=0` nên không được migration script chuyển sang collection mới.

### 5.3 Liên kết và verified purchase

| Kiểm tra 10 review mới | Kết quả |
|---|---:|
| Có customer ref | 10 |
| Customer ref còn tồn tại | 8 |
| Có order ref | **0** |
| Có order-item ref | **0** |
| Order tìm thấy | 0 |
| Order completed xác minh được | 0 |
| Product trong order item khớp SKU | 0 |
| Đủ toàn bộ điều kiện verified purchase | **0** |
| Field `da_mua_hang=true` được lưu | 10 |

`da_mua_hang=true` không phải bằng chứng verified purchase trong dữ liệu hiện tại. `scripts/migrate_reviews_to_danh_gia_san_pham.php` sao chép review legacy, đặt `da_mua_hang=true` và `trang_thai=hien_thi`, nhưng không ghi `ma_hoa_don` hoặc `ma_chi_tiet_hoa_don`. Đây là nguyên nhân trực tiếp của 7 review migrated thiếu liên kết. Ba review còn lại cũng không có order/order-item ref, nhưng audit không suy diễn nguồn tạo nếu thiếu provenance.

### 5.4 SKU có review chi tiết

10 review mới tham chiếu 8 SKU:

| SKU | Review mới | Chưa phản hồi | Có ảnh | Customer khớp | Product document tồn tại | Model PDP trả về |
|---|---:|---:|---:|---:|---:|---:|
| 5827 | 1 | 1 | 1 | 1/1 | Có | 1 |
| 5876 | 1 | 0 | 0 | 1/1 | **Không** | 1 ở model; route PDP không có product |
| 5936 | 1 | 1 | 0 | 1/1 | Có | 1 |
| 6345 | 1 | 1 | 0 | 0/1 | **Không** | 1 ở model; route PDP không có product |
| 6375 | 1 | 0 | 0 | 1/1 | Có | 1 |
| 6376 | 1 | 1 | 0 | 1/1 | Có | 1 |
| 6377 | 2 | 1 | 0 | 2/2 | **Không** | 2 ở model; route PDP không có product |
| 6378 | 2 | 2 | 0 | 1/2 | **Không** | 2 ở model; route PDP không có product |

Tóm lại: có review chi tiết tham chiếu 8 SKU, nhưng chỉ 4 SKU còn product document. Không SKU nào có review được xác minh đầy đủ bằng order item.

## 6. Truy vết PDP `index.php?r=chitiet&id=7`

### 6.1 Luồng code

1. `SanPhamController::chitiet()` đọc sản phẩm bằng `SanPham::find($id, true)`.
2. Khởi tạo `DanhGia`.
3. Filter sao lấy từ `review_star`; filter ảnh lấy từ `review_filter=images`.
4. Gọi `DanhGia::getReviewsByProduct($id, $filter, 1, 8)` — page luôn là 1, limit luôn là 8.
5. Gọi `DanhGia::getReviewStats($id, $p)`.
6. `frontend/views/chitiet.php` render summary, breakdown, filter và danh sách.

### 6.2 Query review

Collection mới:

```text
(ma_san_pham hoặc id) thuộc ứng viên product ID
AND (trang_thai không tồn tại OR hien_thi OR active)
```

Collection legacy:

```text
(ma_san_pham hoặc id) thuộc ứng viên product ID
và bỏ review có ma_danh_gia đã xuất hiện trong legacy_ma_danh_gia của collection mới
```

Legacy review được map thành `da_mua_hang=true`, `trang_thai=hien_thi`, không tái kiểm tra order/customer khi đọc.

### 6.3 Dữ liệu SKU 7

| Field/chỉ số | Giá trị |
|---|---:|
| `san_pham.diem_danh_gia` | 4.8 |
| `san_pham.so_luong_danh_gia` | 298 |
| Review mới | 0 |
| Review legacy | 0 |
| Review visible | 0 |
| Review pending | 0 |
| Review PDP trả về | 0 |

Kết luận cho SKU 7: **D — chỉ có rating aggregate, không có review chi tiết**. Không phải do review đang chờ duyệt và không có review SKU 7 ở collection khác.

### 6.4 Lỗi mapping string/int

`DanhGia::productIdCandidates()` tạo `[$productId, (int)$productId]` nhưng sau đó gọi:

```php
array_unique($ids, SORT_REGULAR)
```

PHP runtime xác nhận:

```text
array_unique(["6375", 6375], SORT_REGULAR) => ["6375"]
```

Vì MongoDB so kiểu, legacy `ma_san_pham: 6375` dạng số không khớp ứng viên chuỗi. Với SKU 6375:

- Raw query chứa cả chuỗi và số trả 2 review logic: một review mới và một legacy `ma_danh_gia=0` chưa migrate.
- Chính `DanhGia::getReviewsByProduct('6375')` chỉ trả 1 review mới.

Đây là bằng chứng trực tiếp PDP có thể bỏ review legacy do kiểu ID, độc lập với SKU 7.

### 6.5 Pagination

Controller hardcode `page=1`, `limit=8`; view không có điều khiển trang review. Model có `array_slice` hỗ trợ page, nhưng route không nhận/chuyển page. Vì vậy pagination review hiện **chưa hoàn chỉnh**. Filter sao/ảnh được áp dụng trước slice, nhưng chỉ trang đầu được hiển thị.

## 7. Bảng đối chiếu SKU

Định nghĩa:

- “Review trong Atlas” là document raw ở hai collection; review legacy đã migrate vẫn được tính raw nhưng PDP khử trùng theo `legacy_ma_danh_gia`.
- “Đã duyệt/visible” là review mới có `trang_thai=hien_thi/active` hoặc không có status; không biến nó thành bằng chứng verified purchase.
- “Hiển thị PDP” là kết quả thực của model trang đầu; nếu product document không tồn tại, route thực tế dừng ở 404.

| SKU | Rating gốc | Lượt đánh giá gốc | Review trong Atlas | Review đã duyệt/visible | Review chờ duyệt | Review hiển thị PDP |
|---|---:|---:|---:|---:|---:|---:|
| 7 | 4.8 | 298 | 0 | 0 | 0 | 0 |
| 1 | 4.9 | 116 | 0 | 0 | 0 | 0 |
| 2 | 5.0 | 57 | 0 | 0 | 0 | 0 |
| 3 | 4.9 | 13 | 0 | 0 | 0 | 0 |
| 4 | 4.8 | 148 | 0 | 0 | 0 | 0 |
| 5827 | 5.0 | 1 | 1 | 1 | 0 | 1 |
| 5936 | 0.0 | 0 | 1 | 1 | 0 | 1 |
| 6375 | 5.0 | 1 | 3 raw (1 mới + 2 legacy) | 1 mới | 0 | 1; legacy ID 0 bị lỗi kiểu ID bỏ qua |
| 6376 | 5.0 | 1 | 2 raw (1 cặp migrated) | 1 mới | 0 | 1 |
| 5876 | Không có product | Không có product | 2 raw (1 cặp migrated) | 1 mới | 0 | 0 ở route; model review trả 1 |
| 6345 | Không có product | Không có product | 2 raw (1 cặp migrated) | 1 mới | 0 | 0 ở route; model review trả 1 |
| 6377 | Không có product | Không có product | 3 raw (2 mới, 1 migrated) | 2 mới | 0 | 0 ở route; model review trả 2 |
| 6378 | Không có product | Không có product | 4 raw (2 cặp migrated) | 2 mới | 0 | 0 ở route; model review trả 2 |

Năm SKU 1, 2, 3, 4, 7 chứng minh aggregate rating/count khác nhau theo từng sản phẩm; không có hardcode chung trong Atlas. Tuy nhiên PDP/view vẫn có fallback hardcode ở một số đường code khác (`4.9`, `128`) đã được technical audit trước ghi nhận; không sửa trong audit này.

## 8. Phân bố sao và thống kê rating

### 8.1 Atlas có lưu breakdown aggregate không?

Audit key trên toàn bộ 2.853 product document chỉ tìm thấy hai field rating liên quan:

- `diem_danh_gia`: có trên 2.853 document.
- `so_luong_danh_gia`: có trên 2.853 document.

Không tìm thấy field non-empty kiểu `rating_distribution`, `star_distribution`, `phan_bo_sao`, `thong_ke_sao`; quét tên field liên quan rating/star/sao/danh_gia cũng chỉ trả hai field trên. Có 2.108 sản phẩm có rating > 0 và count > 0.

Do đó không thể dựng phân bố 1–5 sao cho aggregate. SKU 7 là ví dụ: 4.8/298 nhưng không có review-level records, nên breakdown phải là “không có dữ liệu phân bố”, không được chia giả.

### 8.2 Review-level stars

Review chi tiết có `so_sao` hợp lệ cho 8 SKU tham chiếu. Có thể đếm chính xác trên các document đó, nhưng hiện **0 review đạt liên kết verified purchase đầy đủ**. Vì yêu cầu chỉ tính review nội bộ hợp lệ, các count này chưa đủ điều kiện trở thành phân bố chính thức trên PDP.

### 8.3 Sai lệch trong code thống kê

`DanhGia::getReviewStats()` hiện:

1. Gọi `approximateBreakdown(aggregateAverage, aggregateCount)` để tự phân bổ aggregate vào hai mức sao gần average.
2. Cộng thêm review mới/legacy vào breakdown và tổng count.
3. Tính average kết hợp aggregate và review chi tiết.

Hệ quả:

- Tạo phân bố sao không tồn tại trong Atlas.
- Có nguy cơ cộng trùng nếu `so_luong_danh_gia` đã phản ánh chính các review chi tiết. Ví dụ SKU 5827/6375/6376 đều có aggregate count 1 và một review mới visible; code sẽ xử lý như hai lượt.
- Làm thay đổi số hiển thị PDP nhưng không ghi lại `san_pham`; Recommendation/Bayes vẫn dùng aggregate gốc.

## 9. Bằng chứng truy vấn và kiểm tra đã chạy

| Kiểm tra | Kết quả |
|---|---|
| Atlas ping, chỉ in mode/database | PASS — `atlas`, `skinsyntax`, `ping=ok` |
| Tổng hợp order/status/method/revenue/date | PASS — khớp 1.007.340.000đ và 39.000đ |
| Gọi trực tiếp `QuanTri::getDashboardSummary()` | PASS — 185 khách, 2.363 đơn, 11 pending, 1.007.340.000đ, 7 chưa phản hồi |
| Gọi `getDailySalesTrend(2026-11-23, 2026-11-29)` | PASS — 1 đơn, 39.000đ |
| Tổng hợp customer/order relationship | PASS — 169 có order, 16 chưa mua, 165 có completed, 4 orphan IDs |
| Tổng hợp hai review collection | PASS — 10 mới, 8 legacy, 7 migrated refs |
| Kiểm tra status review | PASS — 10 `hien_thi`, 0 pending/rejected/hidden |
| Kiểm tra order/item/user/product linkage | PASS — 0 order/item refs, 8 customer match, 4/8 SKU có product |
| Gọi `DanhGia::getReviewsByProduct()` cho SKU 7 và 8 SKU review | PASS — SKU 7 trả 0; các count được ghi ở mục 5/7 |
| Kiểm tra kiểu ID `"6375"`/`6375` | PASS — raw query trả cả hai; `SORT_REGULAR` giữ chuỗi và model bỏ legacy numeric |
| Kiểm tra field phân bố sao trên toàn bộ product | PASS — không có breakdown field; chỉ rating/count |
| Kiểm tra cờ test đã biết | PASS giới hạn — 0 revenue review/order được gắn cờ test rõ; fixture không gắn cờ vẫn BLOCKED |
| GitNexus | BLOCKED — CLI không trả output, index pending |

Tất cả truy vấn Atlas dùng thao tác đọc. Không chạy test ghi dữ liệu hoặc browser flow.

## 10. Phương án sửa ít rủi ro nhất — chưa triển khai

### Bước 1 — Sửa read path, không đổi schema/dữ liệu

1. Sửa `productIdCandidates()` để giữ đồng thời string/int mà không dùng `SORT_REGULAR` làm mất kiểu.
2. Bỏ `approximateBreakdown()` khỏi public stats. Nếu không có review-level distribution đủ điều kiện, hiển thị trạng thái “Chưa có dữ liệu phân bố”.
3. Giữ summary `diem_danh_gia`/`so_luong_danh_gia` đúng từng product; không cộng review chi tiết vào aggregate count/average.
4. Danh sách chi tiết chỉ đọc review visible có liên kết hợp lệ. Với dữ liệu legacy chưa đủ linkage, không tự gắn order/user giả.
5. Thêm `review_page` vào controller/view và count riêng để pagination thật; giữ filter sao/ảnh.

### Bước 2 — Làm rõ Admin semantics

- Đổi nhãn/biến thành “chưa phản hồi”, không gọi là “chờ duyệt”.
- Nếu cần moderation state, thiết kế riêng sau khi xác minh nghiệp vụ; không tạo collection/migration trong lần sửa read path.

### Bước 3 — Xử lý dữ liệu legacy bằng audit riêng

- Không chạy migration hiện tại vì nó đặt `da_mua_hang=true` mà không chứng minh order/item.
- Lập danh sách 10 review theo mã kỹ thuật trong môi trường quản trị, đối chiếu 8 customer refs, 4 product refs và order history.
- Chỉ backfill order/item khi có bằng chứng duy nhất; trường hợp không chứng minh được giữ trạng thái legacy/unverified, không hiển thị badge “Đã mua hàng”.
- Không tạo product/customer để lấp 4 SKU và 2 customer orphan.

### Bước 4 — Test trước khi nghiệm thu

- Unit test string/int product ID, legacy dedupe, aggregate-only SKU 7, detail-only SKU 5936, aggregate+detail SKU 5827/6375/6376.
- Test visibility/status, filter sao, ảnh, pagination, quyền completed order và duplicate order item.
- Snapshot trước/sau `diem_danh_gia`, `so_luong_danh_gia` cho nhiều SKU.
- Regression Simple Recommender/Bayes để xác nhận ranking và input fields không đổi.
- Browser test chỉ trên môi trường dev/staging được xác nhận; không tạo review/order trên Atlas hiện tại.

## 11. Quyết định dừng

Audit dừng tại đây theo yêu cầu. Không source file, migration hoặc document Atlas nào được sửa. Trước khi triển khai, cần phê duyệt tối thiểu:

1. Review legacy thiếu order/item có được hiển thị như review thường nhưng không có badge verified, hay phải ẩn hoàn toàn?
2. COD completed nhưng chưa thanh toán có tiếp tục được tính doanh thu không?
3. Bốn SKU review không còn product document là dữ liệu lịch sử cần lưu/ẩn hay lỗi cần đối chiếu backup?

Đề xuất ưu tiên: sửa read path và tính trung thực thống kê trước; không backfill dữ liệu, không migration, không chạm Recommendation/Bayes.
