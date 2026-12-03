# Nghiệp vụ hậu mãi SkinSyntaxVN — bản phát triển 02/12/2026

Đây là phần mở rộng của luồng đơn hàng hiện có. Các chính sách mới được đánh dấu `development_proposal` trong nguồn nội dung; chưa được coi là chính sách đã được đơn vị vận hành phê duyệt. Không có thao tác triển khai hay cập nhật database production trong lượt này.

## Giữ nguyên và mở rộng

- Giữ `adminOrderStatus`, `staffOrderStatus`, `customerOrderCancel`, `QuanTri::updateOrderStatus`, `HoaDon::taoDonHang` và các phương thức thanh toán. Tham số cũ vẫn được chấp nhận; thêm dữ liệu người thao tác/giao hàng ở cuối chữ ký khi cần.
- Giữ năm trạng thái đơn: Chờ xử lý → Đã xác nhận → Đang giao → Hoàn thành; có nhánh hủy hợp lệ. Đơn hoàn thành/đã hủy không được mở lại bằng quyền override cũ.
- Giữ chương trình Xu, ví điểm thành viên, trần 300 Xu/ngày và cờ bật thưởng đánh giá. Không bật cờ này trên môi trường người dùng đang cấu hình.
- Không chỉnh livestream, recommendation, Likert hoặc tạo module shipper/API vận chuyển.

## Nguồn chính sách

`backend/app/content/support.json` cung cấp cùng nội dung cho trang hỗ trợ, trang chính sách và SYNA. `CommercePolicy` đọc thông số nghiệp vụ từ `commerce_policy`; `SupportKnowledge` thay token số ngày và kiểm tra fingerprint nội dung để bỏ cache cũ. `StorePolicyResponder` xử lý câu hỏi chính sách trước đường LLM; câu hỏi sản phẩm/routine giữ đường xử lý cũ.

| Nội dung | Nguồn trước thay đổi | Bản phát triển |
|---|---|---|
| Lỗi/sai/hỏng | Đã công bố tiếp nhận trong 7 ngày, có ngoại lệ cho mỹ phẩm mở seal có lỗi | Giữ thời hạn thông thường; ngoài hạn/không rõ ngày nhận vẫn tiếp nhận để nhân viên xem riêng |
| Đổi ý | Chưa có điều kiện giao dịch thống nhất | Đề xuất 7 ngày, nguyên seal; phí gửi trả thống nhất qua hỗ trợ |
| Tiền hoàn | Chưa công bố thời hạn hoàn tất | Theo dõi số đã hoàn và số còn phải hoàn trên phiếu. Liên hệ nhân viên để kiểm tra thời điểm nhận tiền |
| Tiền hàng | Chưa có dịch vụ hoàn theo dòng/đơn | Phân bổ theo thực trả sau voucher/điểm; làm tròn cộng dồn, không vượt tiền đơn |
| Cước ban đầu | Phí checkout 30.000đ; giỏ từng hứa miễn phí từ 700.000đ | Giữ mức 30.000đ, bỏ thông báo miễn phí không được checkout áp dụng; hoàn cước khi toàn bộ hàng trả hoàn tiền đều thuộc lý do lỗi/sai/hỏng/không đúng mô tả |
| Đổi cùng sản phẩm | Chưa có luồng | Xuất cùng SKU và số lượng một lần, giữ giao dịch/quyền lợi; nếu đổi sang hoàn tiền cần ghi nhận thỏa thuận của chủ đơn |
| Xu đánh giá | 100 + 50 nội dung đủ 100 ký tự không tính khoảng trắng + 50 ảnh; cờ bật chương trình | Giữ công thức, độc lập số sao; thu hồi số thực cấp một lần khi dòng trả hoàn tiền được nhận hoặc đánh giá bị từ chối có lý do. Ẩn đơn thuần không thu hồi |

Phí gửi trả, thông tin tài khoản nhận hoàn và thỏa thuận khác được xác minh qua nhân viên. Website ghi tiền hàng/cước ban đầu theo quy tắc trên; chưa có chức năng tự thanh toán phí gửi trả cho hãng vận chuyển. Không thu OTP/mật khẩu ngân hàng.

## Trạng thái và xử lý

Khách chỉ hủy đơn sở hữu ở Chờ xử lý hoặc Đã xác nhận, phải có lý do. Khác cần nội dung cụ thể. Kho/điểm/lượt voucher được phục hồi một lần trong cùng giao dịch. Voucher không được gia hạn hoặc kích hoạt lại nếu hết hạn/bị tắt. Đơn đã trả tiền tạo `refund_pending`, không tự chuyển tiền.

Đơn đang giao có tình trạng giao/giao lại/thất bại và ghi chú. Muốn kết thúc đơn giao thất bại bằng hủy, nhân viên phải xác nhận đã nhận hàng hoàn và chọn có đủ điều kiện bán lại; hàng không đủ điều kiện không cộng kho bán. Hoàn thành COD ghi đã thanh toán. Lịch sử có người thực hiện, thời gian và ghi chú; dữ liệu cũ thiếu lịch sử được báo rõ, không sinh tracking giả.

| Yêu cầu hậu mãi | Thao tác |
|---|---|
| `requested` | Chờ duyệt. Tiếp nhận hoặc từ chối có ghi chú |
| `accepted` | Duyệt hoặc từ chối. Xác nhận ngoại lệ ngoài hạn/thiếu ngày nhận. Đổi phương án cần thỏa thuận với chủ đơn |
| `approved`, `awaiting_return` | Đã duyệt, chờ hàng trả hoặc ghi kết quả kiểm tra. Hàng lỗi, hỏng, mở seal hoặc chưa xác minh không nhập kho bán |
| `received`, hoàn tiền | Duyệt khoản hoàn hoặc đóng không phát sinh tiền thực trả |
| `received`, đổi hàng | Ghi phiếu xuất cùng SKU, xác nhận và trừ kho một lần. Có thể ghi `exchange_manual` để nhân viên xử lý SKU khác/chênh lệch hoặc thống nhất chuyển sang hoàn |
| `refund_pending` | Phiếu có trạng thái chờ, đang xử lý hoặc thất bại. Mỗi lần chuyển ghi số thực chuyển, mã, thời gian, ảnh chứng từ và người xác nhận |
| `refunded` / `closed` / `rejected` | Trạng thái kết thúc; không xử lý lại bằng nút cũ |

COD chưa thu không tạo khoản hoàn. COD đã thu và đơn QR SePay dùng chuyển khoản thủ công qua ngân hàng. SePay chỉ dùng để nhận và xác minh thanh toán gốc. VNPAY tiếp tục ghi nhận hoàn thủ công. Khi nhân viên đối chiếu chứng từ, hệ thống khóa đơn trong transaction, so sánh số thực chuyển với phần còn lại của phiếu và số thực thu của đơn. Khi tổng các lần chuyển bằng số được duyệt, phiếu chuyển sang hoàn tất. Các tham chiếu thanh toán gốc được giữ lại. Thanh toán hợp lệ đến sau hủy giữ nguyên đơn đã hủy và tạo một phiếu chờ hoàn. Callback lặp không ghi đè khoản đã hoàn.

Các lần hoàn mới chỉ thay đổi `commerce_refunded_amount` và `refund_status` trên đơn. Trạng thái thanh toán gốc, mã giao dịch và tổng đơn vẫn dùng cho báo cáo doanh thu hiện tại. Lịch sử đơn thông báo số đã được ghi nhận cho khách. Phiếu chi tiết hiển thị số duyệt, đã hoàn và còn phải hoàn.

Trả hoàn tiền một phần hoàn điểm đã dùng và thu hồi điểm mua hàng theo tỷ lệ giá trị hàng; hoàn toàn bộ mới phục hồi lượt voucher. Đổi cùng SKU không hoàn quyền lợi như hủy/trả hoàn tiền. Khi một dòng sản phẩm đang có yêu cầu xử lý, khách có thể gửi yêu cầu cho dòng khác đủ điều kiện. Khi phiếu kết thúc, khách có thể gửi cho phần số lượng còn lại. Phiếu bị từ chối không trừ số lượng đủ điều kiện. Phiếu hiện tại không tự mở một vòng đổi/trả tiếp theo cho hàng thay thế đã xuất; trường hợp đó cần nhân viên đối chiếu qua hỗ trợ.

## Theo dõi trong tài khoản khách hàng

Mở **Tài khoản của tôi → Đổi trả & hoàn tiền**. Huy hiệu đếm các phiếu đang xử lý. Tìm theo mã đơn hoặc mã yêu cầu đầy đủ và chọn **Tất cả**, **Đang xử lý**, **Đã trả hàng**, **Đã hoàn tiền** hoặc **Từ chối**. **Đã trả hàng** lọc theo việc shop đã nhận hàng, vì vậy một phiếu có thể xuất hiện cả ở bộ lọc này lẫn **Đang xử lý**. Chọn **Xem chi tiết** để xem sản phẩm, minh chứng đã gửi, phản hồi và số tiền đã đối chiếu. **Lịch sử và hậu mãi** trên thẻ đơn mở phiếu mới nhất khi có phiếu.

Từ đơn đã nhận và hoàn tất, chọn **Gửi yêu cầu đổi trả** rồi chọn dòng hàng còn đủ điều kiện. Nếu đang xem một phiếu cũ, chọn **Xem hậu mãi của đơn** để xem các dòng còn có thể gửi. Nếu chỉ có một dòng đủ điều kiện, số lượng mặc định là 1. Nếu có nhiều dòng, nhập số lượng cho các dòng muốn gửi. Khi xác nhận từ màn xem lại, website mở thẳng chi tiết phiếu vừa tạo. Hệ thống kiểm tra lại quyền, số lượng, trạng thái đơn và điều kiện đổi ý lúc gửi.

## Điểm vào và quyền

| Route | Quyền và hành vi |
|---|---|
| `hoso&tab=aftercare` | Khách hàng, chỉ đọc phiếu của chính tài khoản, phân trang 10 phiếu |
| `order_aftercare&order_id=...` | Chủ đơn hoặc Admin/Staff đang hoạt động; xem lịch sử, yêu cầu và kết quả |
| `admin_aftercare` | Admin/Staff. Tab `refunds` tìm theo mã đơn/phiếu/giao dịch và lọc trạng thái. Phân trang 30 phiếu |
| `aftercare_save` | POST, Commerce CSRF; khách chỉ tạo phiếu đơn của mình, nhân viên mới được xử lý |
| `aftercare_evidence` | Ảnh/video khách gửi cho chủ đơn và Admin/Staff. Chứng từ hoàn tiền chỉ cho Admin/Staff. Kiểm tra quyền mỗi lượt đọc và trả `private, no-store` |
| `review_reward_reject` | POST, Commerce CSRF, chỉ Admin; lý do 10–1.000 ký tự, từ chối + thu hồi đúng Xu thực cấp |

Biểu mẫu có bước xem lại trước khi gửi. Có thể thêm tối đa ba ảnh JPG/PNG/WebP, 2 MB/ảnh và 16 triệu pixel, cùng một video MP4/WebM tối đa 8 MB. Ảnh và video của khách là tùy chọn. Ảnh chứng từ bắt buộc khi xác nhận một lần chuyển. Lưu dưới dạng BSON Binary có giới hạn và phục vụ qua route kiểm tra quyền.

## Dữ liệu và giao dịch

Collection nghiệp vụ mới được tạo bổ sung khi cần:

- `order_aftercare`: phiếu, ảnh riêng tư, dòng/SL, phương án, trạng thái, lịch sử, đối chiếu hoàn/phiếu xuất.
- `order_aftercare_media`: một document riêng cho video của phiếu, có cùng transaction khi gửi.
- `order_refund_references`: một document mỗi lần chuyển. Băm mã giao dịch làm `_id`, lưu số tiền, ảnh chứng từ, ngày và người xác nhận.
- `commerce_checkout_keys`: mã phiên đặt hàng theo tài khoản, ánh xạ về một đơn.
- `commerce_checkout_guard`, `commerce_payment_guard`: điều phối giao dịch để giữ bộ mã số cũ và ngăn dùng mã thanh toán cho hai đơn đồng thời.

`hoa_don` được bổ sung lịch sử, thông tin giao hàng, phiên bản giao dịch, cờ hoàn quyền lợi và tổng đã hoàn. `danh_gia_san_pham` thêm quyết định/lý do/lịch sử từ chối và trạng thái thu hồi Xu. Dữ liệu đánh giá cũ có cờ `commerce_reward_revoked` khi cần; `reward_xu_ledger` giữ bút toán âm `review_reversal`. Vẫn dùng `khach_hang.diemtl`, không tạo ví thứ hai.

`CommerceAftercare` khóa theo đơn trong MongoDB transaction. Checkout dùng `CommerceSessionDatabase` để các model cũ cùng session. Giá/voucher/điểm/tồn kho được đối chiếu lại; gửi lặp dùng mã ổn định. Side effect tương tác/catalog chạy sau commit; lịch sử/notification trong database cùng session khi gọi từ model giao dịch. Cần MongoDB replica set/transaction; không có fallback ghi tài chính từng phần trên standalone.

## Migration và rollback

`backend/scripts/migrate-commerce-aftercare.php` mặc định `--dry-run`. Hai index V1 hỗ trợ truy vấn phiếu và index `commerce_refund_order_created_v2` hỗ trợ xem lịch sử giao dịch hoàn theo đơn. `--rollback-v2-index` chỉ bỏ index V2. Lệnh áp dụng/gỡ index chỉ chạy trên fixture local. Các document cũ vẫn đọc được. Phiếu đã hoàn trước đây lấy số đã hoàn từ số duyệt nếu chưa có trường tổng mới. Chứng từ ảnh chỉ có ở các giao dịch mới đã tải tệp lên.

Index `commerce_customer_created_v3` dùng cho danh sách phiếu theo tài khoản và thứ tự ngày gửi. Danh sách chỉ chiếu các trường tóm tắt. Ảnh, video và nội dung xử lý lấy qua các điểm vào chi tiết hiện có.

Đã kiểm thử tạo index V2 rồi gỡ riêng index V2 trên fixture, giữ index V1. Migration không backfill đơn cũ hay drop collection. Khi lùi code, giữ phiếu, sổ Xu và chứng từ đã phát sinh. Xử lý điều chỉnh nghiệp vụ bằng phiếu hoặc bút toán có đối chiếu riêng.

## Phạm vi kiểm chứng

Bằng chứng baseline tại `report/khoa-luan/_SPEC_AUDIT/08_Commerce_20261201/`. Bản 02/12/2026 dùng lại fixture 127.0.0.1:18089, cùng source với checkout, MongoDB replica set và Redis kiểm thử. Kịch bản cập nhật gồm `CommerceAftercareTest.php`, `CommerceConcurrencyTest.php` và `commerce-aftercare-browser.cjs` trong `backend/tests/integration`. Website 8080 không dùng cho thao tác ghi kiểm thử.

Không khẳng định đã thử chuyển tiền/ngân hàng/VNPAY thật, tự hoàn tiền đúng hạn hoặc toàn bộ ứng dụng ngoài phạm vi. Kiểm thử chatbot chính sách không đo lại chất lượng mô hình tư vấn sản phẩm/routine. Trước vận hành cần đơn vị vận hành chốt chính sách mới và quy trình đối chiếu/chi phí gửi trả.
