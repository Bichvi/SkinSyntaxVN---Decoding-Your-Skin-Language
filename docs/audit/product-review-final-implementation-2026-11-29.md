# SkinSyntaxVN — Đối chiếu cuối và kế hoạch batch đánh giá

Ngày 29/11/2026, giờ Việt Nam. Nhánh `dev` tại `73501698989c517a545b2212798aacbd5f476084`, ahead 3 so với `origin/dev` theo trạng thái Git cục bộ. Git index trống. Lượt này chỉ thêm báo cáo, kiểm thử không ghi và đọc Atlas `skinsyntax`. Số review thật mới gửi, review kiểm thử mới gửi, lời mời mới và Xu cấp trong lượt này đều bằng **0**.

## 1. Trạng thái code hiện tại

Đã đọc [báo cáo sửa luồng đọc](atlas-review-implementation-report-2026-11-29.md), [hồi quy đọc](atlas-review-final-regression-2026-11-29.md), [luồng ghi review](product-review-real-system-final-2026-11-29.md) và [luồng lời mời](product-review-customer-invitation-2026-11-29.md). Nhận xét về writer chưa đổi, upload trước kiểm quyền và lời mời chưa triển khai ở các báo cáo cũ thuộc các mốc trước. Các kết luận dưới đây dựa trên code của working tree hiện tại.

| Hạng mục | Bằng chứng và phạm vi |
| --- | --- |
| Điểm, số lượt và phân bố | **VERIFIED-CODE** `DanhGia::getReviewStats()` giữ `san_pham.diem_danh_gia` và `so_luong_danh_gia`. Phân bố chỉ dùng điểm 1–5 hợp lệ của review chi tiết đang hiển thị sau khi khử bản legacy đã migrate. Mẫu số phân bố riêng. SKU thiếu review chi tiết giữ aggregate và trạng thái trống. |
| Trang chi tiết | **VERIFIED-CODE** `SanPhamController::chitiet()`, `DanhGia::getReviewPage()` và `frontend/views/chitiet.php` hiển thị tiêu đề, nội dung, tên hồ sơ khách, thời điểm, ảnh và phản hồi shop. PDP phân trang 8 dòng, giữ filter sao và ảnh khi chuyển trang. Badge mua hàng kiểm chủ đơn, trạng thái và dòng SKU. |
| Đăng nhập, lịch sử và form | **VERIFIED-CODE** `AuthController::xulydangnhap()` xác thực thông tin đăng nhập, ưu tiên vai trò nhân viên nếu email trùng. `TaiKhoanController::hoso()` gửi đúng đơn/dòng cho PDP. `QuanTriController::customerReviewSave()` yêu cầu role khách và CSRF, dùng `DanhGia::addReview()` kiểm quyền trước upload. Review mới dùng khóa `purchase:<sha256>`, cấp ID số cho Admin và xử lý ảnh khi gặp lỗi. |
| Danh sách chờ và lời mời | **VERIFIED-CODE** `ProductReviewInvitations` đọc quyền theo từng dòng, account phân trang 12 dòng, biết trạng thái gửi/xem/đã đánh giá. Cờ `PRODUCT_REVIEW_INVITATIONS_ENABLED` mặc định tắt. Lời mời trong tài khoản được tạo sau khi Admin/Staff hoàn tất đơn và bật cờ. Email đang **BLOCKED** vì chưa có consent email đánh giá đã lưu và luồng gửi đã xác minh. |
| Admin | **VERIFIED-CODE** `QuanTriController::staffReviews()` và các handler quản trị hỗ trợ lọc, phản hồi và quản lý hiển thị. Báo cáo lời mời dùng số dòng gửi thành công của cohort làm mẫu số. Số review chưa phản hồi của dashboard chính là KPI riêng. |
| Nguồn review | **CONFLICT với yêu cầu tự động mới**. Writer hiện gắn mọi lần gửi `review_source=customer_order`, `trang_thai=hien_thi` và `xu_reward_status=pending`. Cùng một POST của tài khoản kiểm thử hiện có thể hiện như review mua hàng và chạy thưởng. Chưa có nhánh server dành riêng cho automation, metadata batch hoặc chặn điểm, badge, cohort, thông báo và Xu cho nguồn đó. |

**Bằng chứng staging từ trước.** Các báo cáo đã ghi Chrome qua ứng dụng PHP với tài khoản/đơn fixture, gồm đăng nhập, chọn đúng dòng ở lịch sử và tab chờ, gửi tiếng Việt và ảnh, chặn gửi trùng, lọc và phân trang, shop phản hồi, desktop 1440 px và mobile 390 px. Staging cũng đã ghi nhận một khoản theo khóa review và kiểm phục hồi pending. Đây là bằng chứng trên fixture của các lần trước. Luồng này chưa được xác minh với tài khoản và đơn do chủ dự án xác nhận ở batch này.

## 2. Kiểm tra Xu

- `RewardRules` đặt trần 300 Xu theo ngày Việt Nam. `RewardService` đưa video, điểm danh và mốc thời gian xem qua `RewardLedger::award()`. Video có mức tối đa 100 Xu theo cấu hình, điểm danh 10–50 Xu theo ngày chuỗi, mốc xem 5/15/30 phút tương ứng 10/20/40 Xu. Khoản review tối đa 100 Xu theo khóa một lần mua, có thể được cắt theo phần còn lại của trần.
- `ProductReviewReward::settle()` chỉ xử lý review mua hàng có marker `pending` đã lưu và khớp mã khách cùng khóa dòng. Review mới đi qua khóa sổ `review:purchase:<sha256>`. Unique `source_key` và khóa `_id` chặn cấp lại cùng khoản. Ghi review kèm marker và ghi ledger là hai bước. Nếu mất phản hồi giữa chừng, retry đúng dòng hoặc CLI đối soát có thể đọc khóa đã cấp rồi cập nhật marker. CLI mặc định chỉ đếm pending, chế độ ghi cần cờ và database đích rõ ràng. CLI hiện chọn theo nguồn và trạng thái, chưa giới hạn theo batch.
- **FAIL trên phép thử mô phỏng đồng thời.** Bắt đầu ở 200 Xu, dừng lần cấp 100 Xu review ngay trước insert rồi chạy xen một lần cấp 100 Xu video. Cả hai lần trả `OK`, tổng thành 400 Xu với trần 300. Phép thử dùng `FakeMongo` trong bộ nhớ, exit 1. Unique key bảo vệ từng giao dịch, còn `sumXu()` và insert tách rời giữa các nguồn hoặc các review khác khóa. Atlas không được dùng để tái hiện lỗi.
- **PROPOSED ngoài batch đầu.** Nếu duyệt sửa trần, dùng một tài liệu điều phối theo khách/ngày và giao dịch với ghi ledger. Phải kiểm tra topology, quyền transaction, xung đột, retry khi kết quả commit chưa rõ, lịch sử hiện có và tất cả caller chung. Giữ quy tắc của video, điểm danh, mốc xem và giữ ledger lịch sử. Chưa duyệt thay đổi chung này. Batch thử tự động dự kiến cấp 0 Xu.

## 3. Atlas chỉ đọc và danh sách dự kiến

Hai lần đọc preflight bắt đầu lúc 22:55:33 và 22:57:42 ngày 29/11/2026. Dùng PHP CLI với cấu hình ứng dụng, giới hạn database đích là `skinsyntax` qua Atlas. Phép đọc gọi `find`, `countDocuments`, pipeline tổng hợp, `listCollectionNames` và `listIndexes` với projection. Các phép ghép theo ID được làm trong bộ nhớ. Báo cáo chỉ ghi số tổng hợp, không công bố địa chỉ email hoặc dữ liệu xác thực.

| Hạng mục | Quan sát runtime |
| --- | --- |
| Phạm vi tài khoản | 159 document đăng nhập `nguoidung` và 159 hồ sơ `khach_hang` có email kết thúc chính xác bằng `@example.test`. Ghép được 159 khách duy nhất. Có 0 nhân viên miền này và 0 bản ghi login/hồ sơ mang `is_test_account=true` trong nhóm. |
| Đơn và dòng | 2.295 đơn thuộc nhóm trên. Có 2.785 dòng qua phép đối chiếu đơn hoàn tất, SKU xuất hiện được trên PDP và chưa thấy review tiêu thụ quyền. Trong nhóm này không thấy đơn mang cờ `is_test_order`, `is_test`, `is_fixture`, `data_class=test` hoặc `test_run_id` chuỗi có giá trị. Tên miền và quyền mua chỉ chứng minh hai điều kiện đầu vào. Thông tin đơn do chủ dự án tạo cần đối chiếu riêng. |
| **Danh sách đủ điều kiện cho batch** | **0 tài khoản, 0 dòng đã xác minh nguồn gốc.** Chờ mã đơn hoặc mã đơn và mã dòng do chủ dự án xác nhận. Sau đó đọc lại và xuất chính xác bộ mã khách, đơn, dòng, SKU và kiểm khóa Xu, trong giới hạn 3 tài khoản và 6 dòng. |
| Schema quan sát được | Đơn dùng `ma_hoa_don`, `ma_kh` và trạng thái gốc. Dòng đơn dùng mã đơn, các alias mã dòng và SKU mà writer hiện hỗ trợ. Hai collection review có các alias SKU và liên kết. Cấu hình validator ở Atlas **BLOCKED** vì lệnh metadata đầy đủ `listCollections` bị từ chối với mã 8000. Chưa đủ căn cứ kết luận collection không có validator. |
| Index | Hai collection review có `_id` unique, `ma_san_pham` và `id` thường. Cả đơn và dòng đơn chỉ thấy `_id` unique. Ledger có `_id` và `source_key` unique, `(ma_kh, date_vn)` thường. Catalog có `ma_san_pham` unique. `review_invitations` và `review_sequences` chưa tồn tại. |
| Trùng và provenance | Có 10 document chính và 8 legacy. Cả 18 thiếu ít nhất một trong mã đơn hoặc mã dòng. Có 7 mã migration trỏ tới legacy, 0 tham chiếu migration lặp, và 3 nhóm trùng `ma_danh_gia` trong collection chính. Có 0 cặp đơn/dòng đọc được để xác minh trùng. Có 0 document được gắn `customer_order`, 0 marker Xu mới và 0 metadata automation trong hai collection. Các review lịch sử thiếu provenance cần giữ trạng thái chưa xác minh nguồn gốc. |
| Ledger | Có 5 giao dịch điểm danh, tổng 50 Xu. Có 0 giao dịch nguồn review, video và mốc xem ở snapshot này, 0 nhóm trùng `source_key` và 0 nhóm khách/ngày quan sát được trên 300. Phép kiểm dữ liệu lịch sử khác với phép thử đồng thời đã tái hiện lỗi. |

**Trước và sau các thao tác chỉ đọc.** Hai preflight cùng trả 2.853 SKU, 2.363 đơn, 1.007.340.000 ₫ doanh thu, 7 review chưa phản hồi, 10/8 review chính/legacy, 0 lời mời và 50 Xu lịch sử. Phép đọc lại pipeline Bayes và catalog cho hash rating/count `6fc9f4bcf5a096d815880587f9477e599149469f3baa1d84348fbae10071273c` và Top 24 `9aef9ad19ad69e15df5d4dc9dd6e0798086860b78deb258c8a5f5a95fee6c713`, cùng cách tính với báo cáo lời mời. Pipeline MongoDB khớp phép tính PHP. Số 2.823 dòng đang chờ theo logic chung là thống kê toàn catalog. Số 2.785 ở bảng trên chỉ chứa nhóm email được giới hạn. Snapshot sau triển khai **NOT RUN** vì chưa thực hiện batch hoặc ghi Atlas. BPR, cache/endpoint Recommendation và các luồng AI ngoài phạm vi được giữ nguyên qua kiểm tra diff, chưa chạy lại thực nghiệm.

## 4. Kế hoạch batch để duyệt

1. **Chốt allowlist.** Mỗi dòng phải ghép duy nhất email đúng miền ở `nguoidung` và `khach_hang`, customer là chủ đơn, đơn do chủ dự án xác nhận là đơn kiểm thử, trạng thái gốc là hoàn tất, SKU mở được PDP, đúng dòng và chưa từng có review khớp trong cả hai collection. Kiểm tra khóa Xu hiện có để đối soát. Giới hạn toàn danh sách tối đa 3 tài khoản và 6 dòng, đợt đầu đề xuất 1 tài khoản và 1 dòng.
2. **Triển khai trên staging sau khi duyệt.** Dùng tài khoản `@example.test` và đơn/dòng trong allowlist, môi trường staging cô lập. Xác thực qua form thật bằng secret đã cấp cho chính tài khoản kiểm thử, lấy từ cấu hình staging hoặc trình quản lý secret đã được chủ dự án cho phép. Tự động hóa Chrome bằng browser context riêng, dùng CSRF của ứng dụng và bắt đầu từ lịch sử mua. Không đổi trạng thái đơn, cấp thêm quyền hay đọc hash/mật khẩu từ Atlas.
3. **Tách nguồn ngay phía server.** Đề xuất giữ `customer_order` cho khách tự gửi theo luồng bình thường. Với automation, writer phải nhận ngữ cảnh chạy đã xác thực của staging và allowlist rồi ghi `review_source=automated_test`, `review_batch_id`, khóa dòng và thời điểm server. Không tin provenance do form gửi. Review tự động dùng nội dung và ảnh kiểm thử, chỉ xem được trong staging hoặc công cụ QA được phân quyền. Giao diện công khai không có nhãn DEMO/TEST và không đưa review tự động vào danh sách, phân bố sao, badge, cohort, review notification kinh doanh, dữ liệu AI hay Xu. Kiểm tra Admin mặc định không trộn dữ liệu QA. Cùng một khóa chống trùng theo dòng; cấm ghi public đối với nguồn tự động.
4. **Chạy Chrome và đối soát.** Tách kiểm thử Xu của luồng khách tự gửi thành một ca fixture riêng trên staging. Kiểm tra cả hai nguồn, đăng nhập, lịch sử, tab chờ, gửi và upload, chống trùng tuần tự/đồng thời, Admin phản hồi, lọc sao/ảnh và phân trang ở 1440 px và 390 px. So snapshot rating/count, ledger, review hiển thị, số lời mời và dữ liệu bất biến. Với automation kỳ vọng đúng 1 dòng review được gắn batch, 0 Xu, 0 thay đổi public. Dừng khi sai owner/line/SKU, ghi bất ngờ hoặc có lỗi encoding, ảnh hay quyền.
5. **Atlas là một quyết định riêng.** Kế hoạch hiện chỉ chạy batch trên staging. Nếu sau này cần ghi Atlas, trình duyệt riêng danh sách đã chốt, capability/validator/index trên đích, schema và phương án đối soát. Snapshot ngay trước/sau trên `skinsyntax` theo khóa allowlist và toàn tập rating/count. So review liên quan, số dư/Xu theo ngày, trạng thái đơn, tồn kho, giá, doanh thu và chỉ số cohort. Không cập nhật giá, tồn, tiền, rating/count hoặc dữ liệu nghiên cứu. Không tạo thêm database chính thức.

**Schema được đề xuất để duyệt.** Bổ sung giá trị nguồn và mã batch trên document review QA. Duy trì unique `_id` theo cặp đơn/dòng và unique `reward_xu_ledger.source_key`. Chưa cần migration hay index mới cho đợt đầu. Nếu truy vấn audit theo batch tăng tải, xem `explain` và duyệt riêng index theo nguồn/batch. Chưa tạo collection hoặc index trong lượt đọc.

**Rollback.** Dừng runner và vô hiệu hóa cờ QA, giữ ảnh chụp đối soát. Staging có thể hủy môi trường tạm sau khi giữ bằng chứng. Nếu một đợt ghi Atlas được duyệt trong tương lai, định vị đúng batch bằng metadata và khóa đã chốt rồi đưa chính các document đó vào diện ẩn/cách ly, không xóa review. Không tự xoá ledger hoặc trừ số dư. Bất kỳ khoản Xu phát sinh ngoài kỳ vọng phải được cô lập bằng khóa, báo và duyệt phương án điều chỉnh trước khi ghi.

## 5. Kiểm thử và Git

| Phạm vi | Kết quả lượt này |
| --- | --- |
| Kiểm thử PHP trên fixture/unit | `ProductReviewReadModelTest` 21, `RewardRules/RewardLedger/RewardService/RewardController` lần lượt 16/14/24/11, `AdminDashboardAnalyticsTest` 9, `BrokenRoutesWiringTest` 87 assertion, `SearchRankingTest` 37, `home_graph_recommender_test` 30 dòng xác nhận. Các lệnh exit 0. Chỉ xác nhận phạm vi phép thử, không xác nhận luồng production. |
| Trần Xu nhiều nguồn | **FAIL** trên phép thử xen kẽ có chủ đích trong bộ nhớ. Số dư review hoặc Video Reward chính thức chưa bị tác động. |
| Chrome E2E với đơn do chủ dự án xác nhận | **NOT RUN**. Chưa chạy batch. [Bằng chứng staging đã ghi trước đó](product-review-customer-invitation-2026-11-29.md#kiểm-thử-và-tình-trạng-atlas). |
| Ghi Atlas, production form, upload và Xu | **NOT RUN**. Không ghi Atlas, không login tài khoản, không gửi form hoặc thông báo. |

**11 file tracked đã thay đổi trước lượt này.**

- Controllers gồm `backend/app/controllers/QuanTriController.php`, `SanPhamController.php` và `TaiKhoanController.php`.
- Models gồm `backend/app/models/DanhGia.php`, `QuanTri.php`, `RewardLedger.php` và `SanPham.php`.
- Views gồm `frontend/views/admin/dashboard.php`, `frontend/views/admin/reviews.php`, `frontend/views/chitiet.php` và `frontend/views/hoso.php`.

**17 file untracked đã có trước lượt này.**

- 4 service review trong `backend/app/services/` gồm `ProductReviewCsrf.php`, `ProductReviewInvitations.php`, `ProductReviewMedia.php` và `ProductReviewReward.php`.
- Hai test gồm `backend/tests/integration/ProductReviewInvitationStagingTest.php` và `backend/tests/unit/ProductReviewReadModelTest.php`.
- Hai view gồm `frontend/views/admin/review_invitation_metrics.php` và `frontend/views/review_pending.php`. CLI là `scripts/reconcile_product_review_xu.php`.
- Tám báo cáo trong `docs/audit/` gồm bốn báo cáo đã liên kết, `atlas-admin-review-readonly-audit-2026-11-29.md`, `customer-shopping-flow-phase0-validation.md`, `customer-shopping-flow-technical-audit.md` và `product-review-chrome-demo-implementation-2026-11-29.md`.

File repo duy nhất thêm trong lượt này là báo cáo này. Script đọc và phép thử xen kẽ nằm ở thư mục tạm ngoài Git. Không commit, push, merge hoặc deploy.

## 6. Batch 01 trên Atlas chờ xác nhận lệnh ghi

Chủ dự án đã chọn đúng đơn `502305`, item `503092`, SKU `67`. Đọc lại Atlas ngày 29/11/2026 lúc 23:26 giờ Việt Nam xác nhận `ma_kh=900152`, hồ sơ và tài khoản cùng email đã cung cấp thuộc miền `@example.test`, `trang_thai=Hoàn thành`, COD đã thanh toán. Đơn 228.000 ₫ gồm một sản phẩm 198.000 ₫ và vận chuyển 30.000 ₫. Chủ dự án xác nhận nguồn gốc kiểm thử của đơn. Atlas chưa có cờ kiểm thử cho đơn này.

Kế hoạch này thay thế phương án chạy batch đầu trên staging ở mục 4. Chỉ đề xuất một lần `insertOne` vào collection nội bộ mới `skinsyntax.product_review_qa` trong database Atlas hiện tại. Collection chưa tồn tại tại thời điểm đọc. Nếu được xác nhận, lần insert đầu sẽ tạo collection và index `_id` mặc định. Không cần migration hoặc index thứ cấp. Hai collection review thật phục vụ PDP, phân bố sao, quyền mua hàng và KPI Admin. KPI chưa phản hồi có thể đếm cả document ẩn trong collection chính, nên tách collection là điều kiện để giữ nguyên các chỉ số. Mã ứng dụng hiện tại không có nơi đọc `product_review_qa`. Phép ghi QA đi qua CLI quản trị giới hạn đúng tuple đã duyệt và không gọi writer review của khách, cấp ID review, gửi thông báo, truy cập tài khoản hay chạy thưởng.

### Document và thao tác đề xuất

```javascript
db.getSiblingDB("skinsyntax").product_review_qa.insertOne({
  _id: "purchase:d710caea35b0e9f3bba7f8d70895711a8f392ffcafa48fefaa79c459153e3c4a",
  review_batch_id: "qa-review-502305-503092-v1",
  review_source: "automated_test",
  state: "quarantined",
  customer_id: 900152,
  order_id: 502305,
  order_item_id: 503092,
  product_id: "67",
  so_sao: 4,
  tieu_de: "Kiểm tra lưu đánh giá sản phẩm",
  noi_dung: "Nội dung tự động dùng để kiểm tra lưu tiếng Việt và trường số sao. Bản ghi này chỉ phục vụ kiểm thử nội bộ.",
  hinh_anh: [],
  xu_awarded: 0,
  created_at: new Date()
}, { writeConcern: { w: "majority" } })
```

`created_at` là BSON Date tại thời điểm ghi. Điểm 4 sao là giá trị kiểm thử của document. Payload không lưu tên, email hoặc badge của khách. `_id` tính theo cùng quy tắc khóa đơn/dòng của ứng dụng và do index unique bảo vệ giữa các lần chạy QA. Hai bộ lọc chống trùng khi chạy gồm khóa `_id` và cặp `(order_id, order_item_id)` ở QA, cùng các alias tham chiếu và khóa purchase trong hai collection review chính thức.

### Snapshot và điều kiện dừng

| Đối chiếu | Preflight chỉ đọc | Kỳ vọng sau ghi được duyệt |
| --- | ---: | ---: |
| Document QA theo khóa và theo cặp đơn/dòng | 0 | 1 |
| Review trùng đúng đơn/dòng trong hai collection thật | 0 | 0 |
| Tổng document review chính / legacy | 10 / 8 | 10 / 8 nếu không có thay đổi đồng thời từ người dùng khác |
| Review chi tiết công khai và mẫu số phân bố của SKU 67 | 0 / 0 | 0 / 0 |
| Rating/count gốc SKU 67 | 4,8 / 130 | 4,8 / 130 |
| Tồn kho và giá niêm yết SKU 67 | 300 / 198.000 ₫ | Giữ nguyên |
| Tổng đơn 502305 | 228.000 ₫ | Giữ nguyên |
| Doanh thu và review chưa phản hồi của Admin | 1.007.340.000 ₫ / 7 | Giữ nguyên trong phạm vi batch |
| Lời mời và giao dịch Xu theo khóa của dòng | 0 / 0 | 0 / 0 |

Lấy snapshot ngay trước khi ghi và đối soát lại ngay sau đó. Dừng trước ghi nếu tuple, trạng thái đơn, quyền, danh tính hoặc dữ liệu baseline liên quan đã đổi, nếu đã có document trùng hoặc nếu đích khác `skinsyntax.product_review_qa`. Nếu lỗi duplicate hoặc chưa rõ MongoDB đã nhận ghi, chỉ đọc lại theo khóa và batch để xác định số document. Khi đối soát, ghi riêng tổng document tạo trong lần chạy, trạng thái document, và bất kỳ thay đổi đồng thời nào của hệ thống. Kết quả thực hiện và snapshot sau ghi hiện **NOT RUN**. Đã tạo **0 document** và cấp **0 Xu** trong bước trình duyệt.

**Rollback đề xuất.** Khi phát hiện review thật mới xuất hiện cùng dòng trong lúc chạy, metadata QA sai hoặc bất biến không giữ được, dừng batch và đối soát trước. Nếu rollback cần thực hiện, cập nhật đúng document QA mới bằng điều kiện đồng thời `_id`, `review_batch_id`, `review_source=automated_test` và `state=quarantined`, đặt `state=voided` cùng `voided_at`. Giữ document phục vụ audit, không đụng tới review hiện hữu, đơn, catalog hoặc ledger. Nếu kiểm tra không tìm thấy document mới đúng bộ lọc, không thay đổi gì. Lần xác nhận cuối bao gồm tên collection mới, payload, phương án đối soát và rollback này.
