# Rà soát đặc tả SkinSyntaxVN

Đã chỉnh trực tiếp `KLTN_BaoCao_8Chuong_REVISED_V3.docx`, gồm UC01–UC12 đã được người dùng cho phép rà soát lại và các Use Case còn lại. Bổ sung các nhánh có căn cứ từ mã nguồn, không dùng việc chưa chạy trình duyệt làm lý do xóa cả phần thay thế hoặc ngoại lệ. Giữ yêu cầu bỏ UC41 và bỏ highlight.

## Các phần đã sửa

- Rà 82 bảng đặc tả còn lại; mỗi bảng có phần luồng chính, thay thế và ngoại lệ. Nhánh cùng bước nằm chung một hàng, nhánh con thụt lề, không chèn đường kẻ giữa các nhánh cùng nhóm.
- UC01: giữ các kiểm tra captcha, email, OTP, mật khẩu và đồng ý đã có căn cứ; đổi câu mô tả giới hạn OTP thành thông báo có số phút chờ thực tế, không gắn một lần kiểm thử cụ thể vào đặc tả.
- UC02–UC09: bổ sung validation khảo sát, tìm kiếm không có kết quả/sửa từ khóa/lỗi gợi ý, trạng thái danh mục, dữ liệu sản phẩm thiếu, hai tầng lỗi ảnh OCR và các trạng thái livestream. Trang thông tin tĩnh không được gán thêm thông báo lỗi do tài liệu tự đặt.
- UC10–UC12: bổ sung quên/đặt lại mật khẩu, liên kết Google/Facebook, validation đăng nhập, xác minh điện thoại bằng SMS, sổ địa chỉ và các trường hợp khảo sát nhanh. Phân biệt “Đổi mật khẩu thành công.” của model `TaiKhoan` tại UC12.4 với thông báo “Đặt lại mật khẩu…” của luồng Quên mật khẩu dùng model `NguoiDung`.
- UC13–UC14: giữ nội dung Gợi ý routine đã sửa theo giao diện mới; không khôi phục nút “Vì sao phù hợp?” của bản cũ.
- UC15–UC25: hoàn thiện yêu thích, giỏ, voucher/điểm ở checkout, mua lại từng sản phẩm, QR/VNPAY, review, hỏi đáp, live, rewards và chat. Không mặc định ngoại lệ luôn hoàn tác dữ liệu nếu code không thực hiện rollback.
- UC26–UC46: bổ sung kiểm tra quyền và các validation/lỗi lưu có thật; sửa riêng ghim, thêm và gỡ deal trong Studio, cấu hình voucher xem video, duyệt kịch bản và xuất bản video. Phân biệt thông báo hiển thị với phản hồi chỉ có trong API.
- Đồng bộ 77 bảng kết quả mong đợi trong chương kiểm thử, 40 đoạn kịch bản giao diện và các đoạn bước kiểm tra liên quan. Các kết quả mong đợi được sửa theo đặc tả; đây không phải 77 kết quả kiểm thử mới.

## Những chỗ bất hợp lý cần lưu ý

| Vị trí | Hiện trạng có căn cứ từ code/giao diện |
|---|---|
| UC01 – Thông tin bổ sung | Form có giới tính, ngày sinh và lựa chọn nhận thông tin khuyến mãi. Đường tạo tài khoản đang gọi `taoMoi` với họ tên, email, mật khẩu, đồng ý điều khoản và dữ liệu; chưa truyền các giá trị bổ sung này vào payload tài khoản. Đặc tả chỉ ghi các trường hiển thị, không cam kết chúng đã được lưu lâu dài ở bước đăng ký. |
| UC10 – Nhớ mật khẩu | Form có `remember_login`, nhưng đường đăng nhập đang dùng không đọc lựa chọn này để tạo cơ chế đăng nhập lâu dài. Không cam kết thời hạn ghi nhớ trong đặc tả. |
| UC12.4 – Mật khẩu hiện tại | Giao diện cho bỏ trống; backend nhận trường này nhưng không xác minh trước khi đặt mật khẩu mới cho phiên đã đăng nhập. Báo cáo mô tả đúng hiện trạng, chưa sửa code. |
| UC29.3 – Xóa sản phẩm | Handler tồn tại, danh sách nhân viên chưa có nút gọi xóa. Không mô tả một chuỗi bấm Xóa/Xác nhận chưa có. |
| UC29.4 – Ẩn/Hiện sản phẩm | Form gửi `staff_product_visibility`, router thiếu route này; bằng chứng V3 trước đã ghi HTTP 404. Có thể đổi hiển thị qua form Sửa, nhưng nút riêng chưa hoàn tất luồng. |
| UC40.3 – Xóa đánh giá | Có route xóa, nhưng khối kiểm duyệt giao diện chỉ có Cho hiển thị/Ẩn đánh giá. |
| UC33.3 – Gỡ deal | API có lỗi `ok=false`; JavaScript chỉ cập nhật ở nhánh thành công, không có nhánh hiển thị lỗi riêng cho mọi phản hồi JSON bị từ chối. Không ghi rằng người dùng luôn được thấy thông báo lỗi từ API. |

## Bằng chứng và giới hạn

- [Ma trận nguồn cho đủ 82 bảng](_SPEC_AUDIT/06_RaSoat_Source_DacTa/ma-tran-source.md), [tra thông báo theo tệp và dòng](_SPEC_AUDIT/06_RaSoat_Source_DacTa/doi-chieu-thong-bao.json), [mã băm nguồn local](_SPEC_AUDIT/06_RaSoat_Source_DacTa/source-manifest.json).
- Lượt này đối chiếu code theo yêu cầu cho phép không dùng tool giao diện. Việc SMS/email thực sự đến hộp thư, giao dịch VNPAY/SePay, OCR/AI, phát live và dựng video đầu cuối vẫn phụ thuộc cấu hình/dịch vụ. Không ghi các luồng đó là đã kiểm thử đầu cuối thành công. [Bằng chứng trình duyệt các lượt trước](_SPEC_AUDIT/05_BangChung_KiemThu/thesis-v3/ma-tran-pham-vi.md).
- Giữ hình ảnh và nội dung người dùng đã lưu, ngoại trừ các đoạn cần sửa để khớp đặc tả. Lượt này không chụp lại toàn bộ màn hình. Sơ đồ và ảnh cũ chưa được thiết kế lại cho mọi thay đổi của source; chi tiết thao tác và thông báo hiện hành nằm ở bảng đặc tả đã sửa.
- Không sửa source ứng dụng, không commit/push/deploy và không ghi dữ liệu production.

## Kiểm tra Word

Giữ 8 chương, 231 bảng và 287 hình hiện có. Giữ nguyên bookmark và các phần của gói DOCX ngoài `word/document.xml`. Kiểm tra cách đánh số nhánh, bước tham chiếu, thụt lề, lưới bảng, highlight và UC41; cập nhật số trang mục lục/danh mục bằng Microsoft Word. Kết quả cụ thể: [document-qa.json](_SPEC_AUDIT/06_RaSoat_Source_DacTa/document-qa.json).

Word đã phân trang thành 709 trang và cập nhật 822 số trang trong mục lục/danh mục. Chưa hoàn tất kiểm tra trực quan bằng bản xuất: công cụ chuẩn thiếu LibreOffice; các lượt xuất PDF bằng Word không trả kết quả, kể cả khi chỉ xuất riêng UC01. Đã dừng các tiến trình xuất phục vụ kiểm tra; không có bản PDF mới đủ điều kiện để xác nhận tràn dòng, ngắt trang hoặc toàn bộ liên kết mục lục. Các kiểm tra cấu trúc OOXML nêu trên đã đạt, nhưng không thay thế việc xem bản dàn trang thực tế.
