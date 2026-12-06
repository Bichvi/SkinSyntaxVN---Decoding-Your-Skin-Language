# Báo cáo đối chiếu đặc tả SkinSyntaxVN V4

Ngày đối chiếu: 30/11/2026. Bản chỉnh sửa là `KLTN_BaoCao_8Chuong_REVISED_V4.docx`, xây dựng từ V3 đã lưu; giữ nguyên bản gốc và V3. Nội dung sửa, bổ sung được tô vàng theo yêu cầu mới nhất. UC41 Quản lý tag sản phẩm tiếp tục được loại khỏi báo cáo; không đánh lại mã các UC còn lại.

Đã đối chiếu 82 bảng đặc tả, gồm các UC chính và UC con, với các điểm vào, view, JavaScript, controller, model và service liên quan. Hồ sơ nguồn ghi hash 107 tệp tại commit `f81acd7718f44b235f3784fd75afe89b4a544294`. Những đoạn đã đúng được giữ lại. PDF Avengers Coffee được dùng để tham khảo cách trình bày bảng; nội dung nghiệp vụ lấy từ SkinSyntax hiện hành.

| Mức kiểm chứng | Số bảng | Cách hiểu |
|---|---:|---|
| Có thao tác kiểm thử (`ACTION_TESTED`) | 62 | Chỉ xác nhận thao tác cụ thể trong JSON; không chứng nhận mọi nhánh của UC. |
| Mới quan sát trang (`VIEW_ONLY`) | 15 | Có thể gồm trang rỗng; phần xử lý còn lại mới xác nhận từ source. |
| Mới thử mở điểm vào (`ENTRY_ATTEMPT_ONLY`) | 2 | UC42.4 và UC45; chưa kiểm chứng chức năng đầu cuối. |
| Chưa có điều khiển trên giao diện (`UI_NOT_AVAILABLE`) | 2 | UC29.3 và UC40.3; không viết thành thao tác xóa đã hoạt động. |
| Có lỗi khi thao tác (`FAIL_IMPLEMENTATION`) | 1 | UC29.4, nút Ẩn/Hiện sản phẩm trả HTTP 404. |

Toàn bộ trạng thái và giới hạn từng bảng nằm trong [ma trận 82 UC](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/MA_TRAN_82_UC.md). “UNVERIFIED” trong hồ sơ đối chiếu có nghĩa là chưa có bằng chứng thực thi cho phạm vi được nêu, không đồng nghĩa với không có code. Các nhánh có căn cứ source được mô tả theo source; không thêm thông báo hay kết quả kiểm thử giả và không xóa nhánh chỉ vì chưa chạy được.

| Phạm vi sửa | Nội dung và căn cứ |
|---|---|
| UC01 | Làm rõ trường có trên form và dữ liệu thực sự được handler lưu: giới tính, ngày sinh, nhận khuyến mãi chưa được handler truyền vào phần lưu tài khoản. Đã chạy 8 ca biên, gồm chưa có OTP, email trùng lúc lưu, gửi lại quá nhanh, lỗi captcha/mạng/mail và lỗi ghi tài khoản; có ca phục hồi đăng ký thành công. [Kết quả](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/signup-edge-verification.json) |
| UC02 | Sửa các thông báo thiếu dữ liệu theo guard thật của nút Kế tiếp: “Vui lòng điền đầy đủ thông tin để qua bước mới.”; phân biệt aria-disabled với khóa native. [Khảo sát hoàn tất](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/survey-complete.json) |
| UC03 | Sửa điểm vào, tự cập nhật khi nhập/lọc, xác nhận bằng Enter và việc ghi lịch sử khi commit. Tách trạng thái không có kết quả khỏi trạng thái có gợi ý thay thế; bổ sung lỗi fetch giữ kết quả cũ mà không có thông báo giao diện riêng. [Kiểm thử lại](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/search-retry-final.json) |
| UC08, UC09 | Sửa điều kiện xuất hiện bộ lọc Live, trạng thái không có phiên/bản ghi; trang Hệ thống cửa hàng thể hiện mô hình online-first và các liên kết đang có. Không thêm bản đồ hay luồng chọn chi nhánh. |
| UC10, UC17 | Dùng đầy đủ chuỗi giới hạn đăng nhập có số phút động; bổ sung đúng các trường địa chỉ checkout. Không coi đăng nhập mật khẩu hoặc COD là đã kiểm thử OAuth hay thanh toán ngân hàng. |
| UC13, UC14 | Giữ cách xem routine buổi sáng/buổi tối trên trang Gợi ý routine; giải thích “Vì sao Syna chọn cho bạn” nằm trong thẻ sản phẩm, không tạo nút hoặc trang “Vì sao phù hợp?” cũ. Kết quả AI mới đầy đủ trên fixture vẫn chưa kiểm thử đầu cuối. |
| UC22, UC23 | Phân biệt thông báo ngày điểm danh với hậu tố số Xu do JavaScript ghép; không dùng 10 Xu của một ca thử làm quy tắc chung. Bổ sung lỗi thiếu khóa bảo vệ danh tính khảo sát, đã quan sát trước khi cấu hình khóa giả trên fixture. [Điểm danh](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/storefront/runtime.json), [Khảo sát phản hồi](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/feedback-configured.json) |
| UC24, UC31 | Khách tải lại trang để nhận phản hồi hỗ trợ; không mô tả polling khách chưa tồn tại. Đã thử khách gửi câu hỏi, nhân viên trả lời, khách thấy câu trả lời, admin ẩn và câu hỏi biến mất trên storefront. [Chat hỗ trợ](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/final-ui.json), [Hỏi đáp hoàn tất](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/qa-retry-final.json) |
| UC29.3, UC29.4, UC40.3 | Ghi rõ chưa có nút Xóa sản phẩm/đánh giá. Nút Ẩn/Hiện sản phẩm đang trả “Không tìm thấy sản phẩm.” với HTTP 404 do đường gọi không hoàn tất qua router; không viết rằng đã cập nhật trạng thái. [Bằng chứng 404](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/visibility-route-404.json) |
| UC33.2 | Thay mô tả form cũ bằng checkbox chọn nhiều sản phẩm, giá Live/số lượng/thời gian từng dòng và nút “Thêm {n} sản phẩm vào phiên”. Sửa cả thông báo ngoại lệ và bước phục hồi theo batch. Đã thử thêm/ghim/bỏ ghim/gỡ; chọn hai sản phẩm, một dòng lỗi giá, chỉ thêm dòng hợp lệ rồi sửa/gửi lại dòng lỗi; CSRF sai được máy chủ fixture từ chối. Phản hồi lỗi lưu, không phải JSON, JSON lỗi và mất mạng được giả lập có kiểm soát để kiểm tra hiển thị/phục hồi. [Thêm và ghim](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/live-ui.json), [Thành công một phần và lỗi](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/batch-verified.json) |
| UC35.1 | Phân biệt hồ sơ khách hàng với tài khoản đăng nhập: khi nhập email phải có mật khẩu; bổ sung nguyên văn “Mật khẩu là bắt buộc khi điền email khách hàng.”. [Thêm/sửa/xóa fixture](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/customer-crud-retry.json) |
| UC46 | Bổ sung riêng chưa đăng nhập và sai vai trò: endpoint trả JSON 403 “Bạn không có quyền xem dữ liệu khảo sát.”, không áp dụng máy móc luồng chuyển hướng đăng nhập của màn hình khác. [30 lượt kiểm tra quyền](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/role-permissions.json) |
| Định dạng và phần liên quan | Giữ nhóm nhánh cùng bước trong một khối; dòng chi tiết thụt lề; chỉ phân cách khi đổi nhóm bước. Đồng bộ một số kịch bản/kỳ vọng kiểm thử và ghi rõ phạm vi sơ đồ có handler chưa có nút UI. Không biến bảng “Kết quả mong muốn” thành kết quả đã chạy. |

Có 164 bản ghi thay đổi, gồm nội dung, định dạng và đồng bộ phần liên quan; chi tiết trước/sau và lý do nằm trong [nhật ký sửa](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/thay-doi-v4.json). [Ghi chú handler đang được gọi](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/active-handler-notes.json) giải thích các trường hợp có code cũ nhưng giao diện dùng đường xử lý khác.

Kiểm thử dùng Chrome qua Playwright, với khách vãng lai, khách hàng, nhân viên và quản trị viên. `localhost:8080` được xác định đang kết nối MongoDB Atlas nên chỉ quan sát; các thao tác tạo/sửa/xóa dùng cùng source gắn chỉ đọc tại `127.0.0.1:18088`, database `skinsyntax_v4_audit`, Mongo/Redis cô lập và hộp nhận thư giả. Không chạy giao dịch ngân hàng hay gửi thư/SMS thật. Docker Desktop đã được khôi phục và ba container fixture đã chạy lại; [biên bản môi trường](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/runtime-recovery.json) ghi trạng thái sau khôi phục.

Các ca ngoại lệ đăng ký dùng chặn mạng trong trình duyệt, bộ gửi thư giả hoặc lỗi ghi được chủ động tạo trong MongoDB fixture để đi vào nhánh lỗi đang có trong code. Những ca này xác nhận phản hồi của nhánh xử lý; không phải bằng chứng rằng hệ thống đang vận hành thường xuyên bị các lỗi đó.

Phần còn thiếu bằng chứng đầu cuối gồm OCR/AI trên ảnh thật, tạo routine mới và phân tích giỏ bằng dịch vụ AI, OAuth/SMS, VNPAY/SePay, mua trong Live có media thực, camera/micro/LiveKit, chuỗi LLM–TTS–render–worker và xuất bản video. Rewards đã thử bằng 65 giây xem được cấp trong fixture; chưa chứng nhận thời gian xem media thật hoặc mọi mốc thưởng. Các lỗi selector, chờ sai URL và timeout của bộ kiểm thử được giữ trong [toàn bộ lần thử](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/all-attempts.json); chỉ gán lỗi website khi có bằng chứng riêng.

Kiểm tra tài liệu: còn đủ 8 chương, 231 bảng, 287 vị trí ảnh và 82 bảng đặc tả. Cả 82 bảng có ba phần luồng; kiểm tra tự động không phát hiện mã nhánh trùng, bước quay lại không tồn tại hoặc nhóm bước sai thứ tự. Có 211 run tô vàng. Đã cập nhật 660/822 số trang cần đổi trong mục lục/danh mục. Word phân trang bản cuối thành 703 trang.

Đã giữ nguyên từng byte của 280 part media, các hình, bảng, tiêu đề và quan hệ gói Word; chỉ sửa `word/document.xml` và số liệu thống kê trong `docProps/app.xml`. Đã điều chỉnh tỷ lệ hiển thị 20 hình quá cao để chú thích đi cùng hình; kiểm tra phân trang cuối không còn trường hợp tách hình/chú thích theo quy tắc kiểm tra. [Kiểm tra cấu trúc](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/document-qa.json), [Thông tin bản bàn giao](_SPEC_AUDIT/07_KiemThu_VaDoiChieu_V4/delivery.json).

Giới hạn kiểm tra hình thức: renderer LibreOffice đóng gói không khả dụng; đã dùng Word print layout → EMF → PNG để rà bố cục, đường viền và phân trang. Có lần renderer headless hiện một số PNG thành khung trắng dù ảnh trích xuất hợp lệ và media không đổi. Vì vậy chưa chứng nhận việc hiển thị mọi ảnh trong Word tương tác; không khẳng định tài liệu đã được kiểm tra trực quan hoàn hảo từng trang ở mức 100%. Các khoảng trắng cuối bảng dài được giữ theo bố cục gốc, không ép dồn bảng để giảm số trang.

Bản V3 vẫn có SHA-256 `e45b2308b62688ab858088d5fb8bd890cc3ce71554cfb90e621967a310e9f7d6`. Bản V4 có SHA-256 `e4a141d409346173046b975024f632fb36870ce5a139c43db8ce018b9ea11834`. Source ứng dụng được đối chiếu không thay đổi; không commit, push hoặc deploy.
