# Kết quả hoàn thiện thương mại SkinSyntaxVN — 01/12/2026

Đã sửa source và giao diện trong phạm vi chính sách, hủy đơn, đổi trả/hoàn tiền, đánh giá/Xu, vận chuyển nội bộ và SYNA. Các quy định mới vẫn được gắn **đề xuất bản phát triển**, chưa phải chính sách đã được đơn vị vận hành phê duyệt. Không commit, push, deploy hoặc ghi dữ liệu production.

## Chức năng cũ được giữ

Giữ controller/API và form Admin/Staff duyệt, xác nhận, cập nhật đơn; năm trạng thái đơn, giỏ hàng, COD/VNPAY/QR, voucher, điểm và sổ Xu hiện có. Giữ cờ bật thưởng đánh giá và chương trình điểm danh/video. Không mở lại đơn đã hủy bằng override; chuyển trạng thái bị ràng buộc theo trình tự. Không chỉnh livestream, recommendation, Likert hoặc tích hợp shipper.

## Phần bổ sung

- Khách mở **Lịch sử & hậu mãi**, gửi yêu cầu theo dòng/số lượng, lý do, mô tả, seal và tối đa 3 ảnh riêng tư. Chặn sai chủ đơn, CSRF, gửi trùng/vượt số lượng; khiếu nại lỗi ngoài hạn được chuyển nhân viên xem riêng.
- Admin/Staff tiếp nhận, duyệt/từ chối có lý do, nhận/kiểm tra hàng; hàng mở seal không nhập kho bán. Đổi cùng SKU có phiếu xuất, trừ kho một lần, giữ quyền lợi; chuyển sang hoàn tiền cần ghi thỏa thuận và xác nhận của chủ đơn.
- Hoàn tiền ghi phương thức, chứng từ chưa dùng, thời gian, tài khoản nhận nếu chuyển khoản và xác nhận đối chiếu. Số hoàn phân bổ theo thực trả, không vượt tiền đơn. **Nút ghi nhận không chuyển tiền**.
- Hủy/hoàn hàng điều chỉnh kho, lượt voucher, điểm đã dùng/thưởng; giữ hạn mã cũ. Đơn trả tiền bị hủy tạo chờ hoàn. Thanh toán đến sau hủy không mở lại đơn; callback lặp không ghi đè trạng thái đã hoàn tiền.
- Thưởng đánh giá giữ 100–200 Xu theo nội dung/ảnh, độc lập số sao, trần chung 300 Xu/ngày; lịch sử có bút toán âm thu hồi đúng số thực cấp một lần khi trả hoàn tiền hoặc từ chối có lý do. Ẩn bài đơn thuần không thu hồi.
- Giao thất bại/giao lại/nhận hàng hoàn có người cập nhật, thời gian, ghi chú. Khách xem tiến độ; không có tracking vị trí giả hoặc module shipper riêng.
- SYNA lấy cùng SupportKnowledge với website, bỏ cache khi nội dung đổi, trả nguồn/phiên bản; kiểm tra đăng nhập/chủ đơn khi hỏi đơn riêng; không tự sáng tác chính sách thiếu.

## Chính sách và dữ liệu

Giữ tiếp nhận lỗi/sai/hỏng trong 7 ngày và ngoại lệ mỹ phẩm mở seal có lỗi. Đề xuất mới: đổi ý trong 7 ngày, nguyên seal; mục tiêu hoàn tiền 3–7 ngày làm việc sau đủ hồ sơ, nhận hàng và duyệt hoàn. Phí gửi trả cần thống nhất qua hỗ trợ. Phí giao hàng giữ 30.000đ; bỏ lời hứa miễn phí từ 700.000đ trong giỏ vì checkout không áp dụng. Cước ban đầu chỉ hoàn khi toàn bộ hàng trả hoàn tiền đều thuộc nhóm lỗi/sai/hỏng/không đúng mô tả.

Thêm 5 collection nghiệp vụ: `order_aftercare`, `order_refund_references`, `commerce_checkout_keys`, `commerce_checkout_guard`, `commerce_payment_guard`; bổ sung field lịch sử/đối chiếu/thu hồi vào dữ liệu hiện có. Không reset, xóa collection hay backfill dữ liệu cũ. MongoDB cần replica set/transaction. Migration chỉ thêm 2 index truy vấn; đã apply → rollback index → apply lại trên fixture, số document nghiệp vụ giữ nguyên. Script mặc định dry-run và chặn apply ngoài fixture.

## Kiểm thử

| Kiểm tra | Kết quả | Bằng chứng |
|---|---|---|
| 267 assertion unit/regression, 13 suite | PASS | `verification.json`, log từng suite |
| 16 nhóm integration MongoDB thật | PASS | `integration.txt` |
| 4 worker đồng thời, 6 điều kiện kho/voucher/đơn/hoàn tiền/mã thanh toán | PASS | `race-*.json` |
| 14 nhóm Chrome desktop/mobile, gồm quyền/CSRF, hủy, đổi/trả/hoàn, review/Xu, checkout lặp, chính sách SYNA | PASS sau sửa selector/chờ tải của harness | `browser-final-matrix.json`, ảnh chụp; giữ log các lượt fail trước |
| 25 file PHP syntax | PASS | `php-lint.json` |
| Migration và rollback index | PASS, không mất document | `migration-proof.json` |

Kiểm thử ghi trên **http://127.0.0.1:18089**, mount cùng source, MongoDB/Redis fixture riêng và không nạp `.env`; email/AI ngoài bị tắt. Cấu hình 8080 có Atlas nên không dùng để ghi thử. Không sao chép dữ liệu người dùng thật. Các file mobile và thay đổi ngoài phạm vi đang có được để nguyên; một số file thay đổi tiếp từ tác vụ khác trong lúc thực hiện được ghi vào `source-boundary.json`. GitNexus báo CRITICAL ở nhóm service dùng chung và toàn workspace; đây không phải kết quả kiểm thử toàn bộ thay đổi của các tác vụ khác.

## Báo cáo Word

Tạo `KLTN_BaoCao_8Chuong_REVISED_V5.docx` từ V4, giữ V4 và bản gốc. Sửa 74 mục tại UC17, UC18.1, UC18.2, UC19, UC22, UC25, UC28.1, UC28.2, UC40.2, highlight vàng. Giữ số UC/caption hiện có, trình bày luồng hậu mãi trong nhóm quản lý đơn; không khôi phục UC41. Không sửa 222 bảng còn lại.

Đã kiểm tra 82 bảng đặc tả: đủ ba luồng, nguồn bước/quay lại hợp lệ, không trùng mã nhánh, thụt lề chi tiết và một khối cho mỗi bước phát sinh. DOCX còn 8 chương, 231 bảng, 287 hình; 280 part media giữ nguyên từng byte. Word render 708 trang, cập nhật 822 mục số trang của mục lục/danh mục; không có hình tách khỏi caption. Xem `document-qa.json`, `delivery.json`, `report-changes.json`, `word-render/`.

## Cần chốt và giới hạn

- **Cần đơn vị vận hành xác nhận** điều kiện đổi ý, bên chịu phí gửi trả và mục tiêu 3–7 ngày làm việc trước áp dụng chính thức. Các phần này đã hiện là quy định bổ sung bản phát triển, không gắn nhãn chính sách cũ.
- **UNVERIFIED:** chuyển tiền ngân hàng/hoàn VNPAY thật và chứng từ thực tế; kiểm thử mới chứng minh quy trình ghi nhận thủ công bằng fixture. Website chưa tự chuyển tiền hoặc tự hoàn khi hết hạn mục tiêu. Khoản chuyển khoản lệch tiền và vòng đổi/trả tiếp theo của hàng thay thế cần nhân viên đối chiếu.
- **Giới hạn Word:** đã render toàn bộ và kiểm tra cấu trúc tất cả bảng, xem trực quan vùng sửa; chưa đọc thủ công từng trang ảnh của toàn báo cáo. Một số ảnh cũ có giới hạn hiển thị của renderer headless từ baseline, dù mọi part media giữ nguyên. Không khẳng định đã xác minh trực quan mọi ảnh cũ.

Chi tiết thiết kế và rollback: `docs/commerce-aftercare.md`. Bằng chứng và script tái hiện: `_SPEC_AUDIT/08_Commerce_20261201/`.
