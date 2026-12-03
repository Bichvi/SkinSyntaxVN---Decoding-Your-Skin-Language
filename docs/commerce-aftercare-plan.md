# Hoàn thiện bán hàng và hậu mãi ngày 01/12/2026

## Phạm vi và tiêu chí hoàn thành

Giữ API và màn hình đơn hàng, cơ chế đánh giá và sổ Xu hiện có. Bổ sung yêu cầu hậu mãi gắn đơn/dòng hàng, duyệt/từ chối, nhận hàng, ghi nhận hoàn tiền có chứng từ, lịch sử giao hàng nội bộ. Không tích hợp shipper, không gọi ngân hàng, không gửi thông báo ngoài, không sửa livestream/RCM/Likert/mobile. Không commit/push/deploy hoặc ghi production.

Chấp nhận khi: kiểm tra chủ sở hữu và quyền; CSRF; chuyển trạng thái hợp lệ; yêu cầu/lưu tiền không bị xử lý hai lần; kho, voucher và điểm nhất quán khi hủy/hoàn; lỗi trong transaction rollback; UI khách và nhân viên dùng được trên desktop/mobile; nguồn chính sách được dùng chung với SYNA; đặc tả chỉ cập nhật phần đã triển khai và kiểm chứng.

## Căn cứ và lựa chọn

- KEEP CURRENT: chính sách 7 ngày đối với lỗi, hư hỏng, giao sai; phí ship 30.000 đồng; lựa chọn lý do hủy; COD/QR/VNPAY; thưởng đánh giá 100 Xu, thêm 50 Xu nội dung >=100 ký tự không tính khoảng trắng, thêm 50 Xu ảnh, trần chung 300 Xu/ngày. Cấp thưởng đang có feature flag, không tự bật ở production.
- ADD FEATURE: phiếu hậu mãi có sản phẩm/số lượng, lý do, mô tả, ảnh không bắt buộc; không mặc định thiếu video/ảnh là mất quyền khiếu nại.
- ĐỀ XUẤT MỚI áp dụng trong bản phát triển: đổi ý chỉ nhận hàng nguyên seal trong 7 ngày, khách chịu cước; lỗi/sai/hỏng vẫn tiếp nhận hàng mở seal và khiếu nại ngoài 7 ngày để nhân viên đánh giá, không tự loại trừ quyền luật định. Không coi dị ứng tự động là lỗi nhà sản xuất.
- ĐỀ XUẤT MỚI: hoàn tiền chuyển khoản thủ công (COD cũng có thể dùng tài khoản ngân hàng do chủ đơn cung cấp), hoặc hoàn qua phương thức gốc sau khi nhân viên đối chiếu. Mục tiêu 3–7 ngày làm việc sau khi đủ hồ sơ/nhận hàng và duyệt hoàn; không đánh dấu đã hoàn khi chỉ mới hứa hoàn.
- ADD FEATURE: hoàn một phần phân bổ tiền voucher và điểm theo giá trị dòng/đơn, không hoàn giá gốc vượt số thực trả; không hoàn voucher thành tiền. Chỉ phục hồi lượt voucher khi hủy toàn đơn hoặc hoàn toàn bộ hàng; giữ nguyên hạn/điều kiện mã, không phát sinh mã mới.
- ADD FEATURE: hàng trả chỉ cộng kho khi nhân viên kiểm tra còn bán được; hàng mở/lỗi ghi nhận không bán lại. Lịch sử sổ Xu có bút toán thu hồi phần thưởng thực cấp khi đánh giá bị từ chối hoặc dòng hàng hoàn; ẩn đơn thuần không mặc định là vi phạm.

## Giai đoạn

1. Baseline, đọc source/tài liệu, phân tích tác động, đối chiếu chính sách và luật từ nguồn chính thức.
2. Mở rộng service/controller/view đang có; bổ sung phiếu hậu mãi độc lập khi thực sự chưa có. Collection/field mới bổ sung, không reset; không chạy migration production.
3. PHP syntax, unit/integration trên DB cô lập, thao tác Chrome, lỗi/quyền/trùng/rollback; cập nhật SupportKnowledge và kiểm tra truy vấn tự nhiên.
4. Cập nhật bản sao báo cáo V4, highlight, kiểm tra cấu trúc/render; bàn giao kết quả và giới hạn.

## Baseline

HEAD f81acd7718f44b235f3784fd75afe89b4a544294, checkout `D:/xampp/htdocs/fe/SkinSyntaxVN---Decoding-Your-Skin-Language-1`. Có thay đổi mobile và search_dictionary từ người dùng trước khi bắt đầu, giữ nguyên. GitNexus index cùng HEAD; impact updateOrderStatus: 3 controller trực tiếp, LOW; impact HoaDon toàn lớp: CRITICAL, đã cảnh báo trước sửa. Cần thu hẹp kiểm tra từng method và xem caller thủ công, không coi UNKNOWN là an toàn.

## Kiểm chứng và giới hạn

Đã triển khai và kiểm thử trên fixture MongoDB replica set/Redis riêng, cùng source PHP/giao diện; không ghi qua cấu hình Atlas của 8080. Đã chạy unit/regression, integration, thao tác đồng thời và Chrome desktop/mobile; log trong `report/khoa-luan/_SPEC_AUDIT/08_Commerce_20261201/`. Migration chỉ bổ sung index, đã kiểm thử rollback index mà không đổi số document. Xem `docs/commerce-aftercare.md` cho thiết kế cuối và giới hạn.

Đã bổ sung phân biệt đổi cùng SKU với trả hoàn tiền: đổi giữ quyền lợi, xuất kho thay thế một lần; chuyển sang hoàn tiền cần ghi thỏa thuận và xác nhận chủ đơn. Callback thanh toán đến sau hủy tạo chờ hoàn, không mở lại đơn; callback lặp không ghi đè khoản đã hoàn. Hoàn cước ban đầu yêu cầu toàn bộ hàng trả hoàn tiền đều thuộc nhóm lỗi/sai/hỏng/không đúng mô tả.

Các quyết định chính sách mới vẫn là đề xuất phát triển, không phải chính sách cũ hoặc chứng nhận pháp lý. Mốc 3–7 ngày làm việc và điều kiện đổi ý cần đơn vị vận hành xác nhận trước khi áp dụng chính thức. Không có chuyển tiền thật hoặc kiểm thử cổng thanh toán bên ngoài; phiếu hoàn là bằng chứng ghi nhận thủ công. Báo cáo Word được sao từ V4, chỉ sửa các đặc tả bị ảnh hưởng và highlight.
