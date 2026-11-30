# -*- coding: utf-8 -*-
# Bảng kiểm thử cho 27 use case. Dùng các hàm H3, P, T của build_ch12.py.
# Cột Kết quả chỉ ghi "Đạt" khi có bằng chứng chạy thật trong repo; còn lại ghi "Chưa chạy".

P("Mỗi use case ở mục đặc tả có một bảng kiểm thử gồm các kịch bản theo luồng chính, luồng thay thế và ngoại lệ. "
  "Cột Kết quả chỉ ghi “Đạt” khi nhóm có bằng chứng đã chạy thật, kèm nguồn viết ngắn trong ngoặc. "
  "Các nguồn gồm: kết quả chạy tự động pytest của dịch vụ Flask (nhóm chạy lại ngày 27/11/2026: 354 ca đạt trong các thư mục label_service, agent_graph/test_router, agent_graph/test_auth, search_service/test_cart_analyze và search_service/test_similar), "
  "kết quả kiểm thử đầu cuối (E2E) lưu trong thư mục report (các tệp result.json, results.md và ảnh chụp màn hình), "
  "và báo cáo ADMIN_TEST_EXECUTION_2026-09-28.md (kiểm tra tĩnh 310/310 và kiểm tra nhanh 74/74 đường dẫn quản trị khi chưa đăng nhập). "
  "Các kịch bản còn lại ghi “Chưa chạy”; nhóm chưa có bằng chứng chạy nên không ghi đạt. "
  "Riêng bộ kiểm thử PHP trong backend/tests ghi vào cơ sở dữ liệu thật nên nhóm không chạy hàng loạt.")

# Nguồn bằng chứng
E_AGENT = "Đạt (E2E chat-agent-e2e/result.json)"
E_LABEL = "Đạt (E2E label-scan-e2e/results.md)"
E_PYL = "Đạt (pytest label_service)"
E_PYC = "Đạt (pytest test_cart_analyze)"
E_PYS = "Đạt (pytest test_similar)"
E_PYR = "Đạt (pytest agent_graph/test_router)"
E_SM = "Đạt (smoke 74/74, ADMIN_TEST_EXECUTION)"
NO = "Chưa chạy"

_cnt = {"n": 0}

def _tc(code, name, cases):
    H3("Kiểm thử %s: %s" % (code, name))
    rows = []
    for i, c in enumerate(cases):
        rows.append(["TC%s_%02d" % (code[2:], i + 1)] + list(c))
    T("Bảng 6.x Kiểm thử %s – %s" % (code, name),
      ["Mã TC", "Kịch bản", "Tiền điều kiện", "Các bước", "Dữ liệu test", "Kết quả mong đợi", "Kết quả"],
      rows, [1.6, 2.2, 2.4, 3, 2.2, 2.8, 1.3], size=9)

# ---------------------------------------------------------------- UC01
_tc("UC01", "Tìm kiếm và lọc sản phẩm", [
    ("Tìm theo từ khóa có kết quả (luồng chính)", "Cửa hàng có dữ liệu", "1. Gõ từ khóa\n2. Bấm Tìm", "Từ khóa: “sữa rửa mặt Torriden”", "Hiển thị danh sách sản phẩm khớp, tối đa 24 sản phẩm mỗi trang", "Đạt (ảnh search-final-e2e/01-torriden-sua-rua-mat.png)"),
    ("Tìm kết hợp bộ lọc loại da", "Cửa hàng có dữ liệu", "1. Gõ từ khóa\n2. Chọn loại da dầu\n3. Bấm Tìm", "“sữa rửa mặt”, loại da: dầu", "Danh sách chỉ gồm sản phẩm phù hợp da dầu", "Đạt (ảnh search-final-e2e/04-srm-cho-da-dau.png)"),
    ("Từ khóa không có kết quả (ngoại lệ 6.1)", "Cửa hàng có dữ liệu", "1. Gõ từ khóa vô nghĩa\n2. Bấm Tìm", "Từ khóa: “xyzabc”", "Hiển thị thông báo không tìm thấy hoặc khối gợi ý thay thế", "Đạt (ảnh search-final-e2e/03-xyzabc.png)"),
    ("Giá từ lớn hơn giá đến (luồng 4a)", "Mở trang cửa hàng", "1. Nhập giá từ 500000, giá đến 100000\n2. Lọc", "gia_tu=500000, gia_den=100000", "Hệ thống đổi chỗ hai giá trị, có kết quả hợp lý", NO),
    ("Ô tìm kiếm trống (luồng 1a)", "Chưa gõ gì", "1. Bấm vào ô tìm kiếm", "Từ khóa rỗng", "Hiển thị từ khóa gần đây và từ khóa đang được quan tâm", NO),
])

# ---------------------------------------------------------------- UC02
_tc("UC02", "Xem chi tiết và sản phẩm tương tự", [
    ("Xem chi tiết sản phẩm hợp lệ", "Sản phẩm đang hiển thị", "1. Mở trang chi tiết", "Mã sản phẩm hợp lệ", "Hiển thị ảnh, giá, thành phần; lượt xem tăng 1", NO),
    ("Khối sản phẩm tương tự có kết quả", "Dịch vụ tìm kiếm chạy", "1. Mở trang chi tiết\n2. Chờ khối tương tự tải", "Mã sản phẩm hợp lệ", "Hiển thị từ 2 sản phẩm tương tự có lý do", E_PYS),
    ("Mã sản phẩm không tồn tại", "Không", "1. Mở chitiet với mã sai", "id=khong_ton_tai", "Hiển thị trang 404", NO),
    ("Thiếu mã sản phẩm", "Không", "1. Mở chitiet không kèm id", "id rỗng", "Hiển thị trang 404", NO),
    ("Mã sản phẩm sai định dạng ở khối tương tự", "Không", "1. Gọi similar_products với mã chứa ký tự lạ", "id=a b!", "Trả mã 400", NO),
])

# ---------------------------------------------------------------- UC03
_tc("UC03", "Làm khảo sát loại da", [
    ("Khảo sát đầy đủ thành công", "Vừa đăng ký hoặc đã đăng nhập", "1. Mở khảo sát\n2. Trả lời đủ câu\n3. Tích xác nhận\n4. Gửi", "Da dầu, năm sinh 2000, ngân sách 200–500k", "Lưu hồ sơ, báo cảm ơn, chuyển tới trang gợi ý", NO),
    ("Bỏ qua khảo sát", "Đã đăng nhập", "1. Mở khảo sát\n2. Bấm Bỏ qua", "skip=1", "Không lưu hồ sơ, báo đã bỏ qua", NO),
    ("Chưa đăng nhập mở khảo sát", "Không có phiên", "1. Mở r=khaosat", "Không", "Báo yêu cầu đăng ký hoặc đăng nhập, chuyển tới đăng nhập", NO),
    ("Thiếu câu bắt buộc", "Đã đăng nhập", "1. Bỏ trống loại da\n2. Gửi", "q3 rỗng", "Báo trả lời đầy đủ, giữ ở trang khảo sát", NO),
    ("Năm sinh ngoài khoảng", "Đã đăng nhập", "1. Nhập năm sinh 1950\n2. Gửi", "q2=1950", "Báo “Năm sinh không hợp lệ”", NO),
    ("Khảo sát nhanh không lưu vĩnh viễn", "Hồ sơ đã có loại da", "1. Mở khảo sát nhanh\n2. Trả lời 4 câu\n3. Gửi", "Không bật lưu vĩnh viễn", "Tạo phiên tư vấn tạm thời; hồ sơ lâu dài không đổi", NO),
])

# ---------------------------------------------------------------- UC04
_tc("UC04", "Trò chuyện với chatbot", [
    ("Phân loại ý định tư vấn và hỏi tra đơn", "Bộ định tuyến sẵn sàng", "1. Gửi câu hỏi tư vấn\n2. Gửi câu hỏi tra đơn", "“da dầu nên dùng gì?”, “đơn #DH123 tới đâu rồi”", "Ý định lần lượt là ADVISE và ORDER_STATUS", E_PYR),
    ("Khách chưa đăng nhập muốn mua", "Chưa đăng nhập", "1. Nhắn yêu cầu mua sản phẩm", "“mua giúp mình serum này”", "Trợ lý yêu cầu đăng nhập, không tạo bản nháp", E_AGENT),
    ("Tin nhắn trống hoặc quá 2000 ký tự", "Khung chat mở", "1. Gửi tin nhắn rỗng\n2. Gửi tin 2001 ký tự", "Chuỗi rỗng; chuỗi 2001 ký tự", "Báo “Tin nhắn phải có từ 1 đến 2000 ký tự.”", NO),
    ("Vượt giới hạn 20 tin mỗi phút", "Khung chat mở", "1. Gửi 21 tin trong 1 phút", "21 tin ngắn", "Tin thứ 21 nhận mã 429", NO),
    ("Trợ lý tác tử lỗi, chuyển đường dự phòng", "Tắt dịch vụ tác tử", "1. Gửi câu hỏi", "Câu hỏi bất kỳ", "Giao diện tự chuyển sang chatbot cũ và vẫn trả lời", NO),
])

# ---------------------------------------------------------------- UC05
_tc("UC05", "Xem video và livestream của Syna", [
    ("Xem hàng video ở trang sản phẩm", "Sản phẩm có video đã xuất bản", "1. Mở trang chi tiết\n2. Bấm một video", "Sản phẩm có video", "Hiển thị hàng video và phát được video", "Đạt (ảnh product-video-e2e/01-desktop-5689-row-and-mini.png)"),
    ("Trang chi tiết không có video", "Sản phẩm chưa có video", "1. Mở trang chi tiết", "Sản phẩm 285", "Không hiển thị hàng video", "Đạt (ảnh product-video-e2e/05-desktop-no-video-285.png)"),
    ("Xem phòng livestream đang phát", "Có phiên đang phát", "1. Mở trang Livestream\n2. Vào phiên", "Phiên đang phát", "Hiển thị video, sản phẩm ghim, bình luận", "Đạt (ảnh live-full-e2e/D-viewer-live.png)"),
    ("Phiên chưa phát", "Phiên ở trạng thái sẵn sàng", "1. Mở phiên", "Phiên sẵn sàng", "Hiển thị “Buổi live sắp bắt đầu”", "Đạt (ảnh live-full-e2e/C-viewer-before-live.png)"),
    ("Bình luận khi chưa đăng nhập", "Phiên đang phát, chưa đăng nhập", "1. Gửi bình luận", "“Xin chào”", "Báo yêu cầu đăng nhập để bình luận", NO),
])

# ---------------------------------------------------------------- UC06
_tc("UC06", "Đăng ký tài khoản", [
    ("Đăng ký thành công", "Email chưa dùng", "1. Nhập họ tên, email\n2. Nhập captcha, lấy OTP\n3. Nhập OTP, mật khẩu\n4. Tích đồng ý, gửi", "Mật khẩu: Abcd@1234", "Tạo tài khoản, chuyển tới khảo sát da", NO),
    ("Email đã tồn tại", "Email đã có tài khoản", "1. Lấy OTP với email đã dùng", "Email có sẵn", "Báo “Email này đã tồn tại trong hệ thống.”", NO),
    ("Captcha sai", "Mở trang đăng ký", "1. Nhập captcha sai\n2. Bấm lấy OTP", "Captcha: aaaa", "Báo captcha không đúng, cấp captcha mới", NO),
    ("OTP sai", "Đã lấy OTP", "1. Nhập OTP sai\n2. Gửi", "OTP: 000000", "Báo “OTP không đúng”, không tạo tài khoản", NO),
    ("Mật khẩu yếu", "OTP đúng", "1. Nhập mật khẩu 12345678\n2. Gửi", "12345678", "Báo lỗi độ mạnh mật khẩu", NO),
    ("Gửi lại OTP trước 60 giây", "Vừa lấy OTP", "1. Bấm lấy OTP lần hai ngay", "Cùng email", "Báo chờ N giây rồi thử lại", NO),
])

# ---------------------------------------------------------------- UC07
_tc("UC07", "Đăng nhập, khôi phục mật khẩu", [
    ("Đăng nhập đúng", "Tài khoản khách hàng có sẵn", "1. Nhập email, mật khẩu\n2. Bấm Đăng nhập", "Tài khoản thử nghiệm", "Đăng nhập thành công, về trang chủ", "Đạt (E2E chat-agent-e2e/result.json, bước customer login)"),
    ("Sai mật khẩu", "Tài khoản có sẵn", "1. Nhập sai mật khẩu", "Mật khẩu sai", "Báo “Email hoặc mật khẩu không đúng.”", NO),
    ("Đăng nhập quá nhiều lần", "Không", "1. Thử đăng nhập sai 11 lần trong 15 phút", "Một email", "Báo thao tác quá nhiều lần", NO),
    ("Quên mật khẩu với email không tồn tại", "Không", "1. Nhập email lạ ở trang quên mật khẩu", "nobody@example.com", "Vẫn báo trung tính “Nếu email tồn tại…”", NO),
    ("Đặt lại mật khẩu với liên kết hết hạn", "Có liên kết quá 30 phút", "1. Mở liên kết\n2. Nhập mật khẩu mới", "Mật khẩu 8 ký tự", "Báo liên kết không hợp lệ hoặc hết hạn", NO),
])

# ---------------------------------------------------------------- UC08
_tc("UC08", "Quản lý hồ sơ da", [
    ("Cập nhật thông tin cá nhân", "Đã đăng nhập", "1. Sửa họ tên, năm sinh\n2. Lưu", "Năm sinh 1998", "Báo “Đã cập nhật thông tin tài khoản.”", NO),
    ("Họ tên trống", "Đã đăng nhập", "1. Xóa họ tên\n2. Lưu", "Họ tên rỗng", "Báo “Họ tên không được để trống.”", NO),
    ("Thêm địa chỉ với số điện thoại sai", "Đã đăng nhập", "1. Nhập số điện thoại 12345\n2. Lưu địa chỉ", "SĐT: 12345", "Báo số điện thoại phải gồm 10 số", NO),
    ("Đổi mật khẩu không khớp", "Đã đăng nhập", "1. Nhập mật khẩu mới và xác nhận khác nhau", "abc123 / abc124", "Báo xác nhận mật khẩu không khớp", NO),
    ("Tải ảnh đại diện quá lớn", "Đã đăng nhập", "1. Chọn ảnh 1 MB\n2. Tải lên", "Ảnh 1 MB", "Báo chọn ảnh tối đa 512 KB", NO),
    ("Tạo hồ sơ da mới", "Đã đăng nhập", "1. Nhập tên hồ sơ\n2. Tạo", "Tên: “Da mùa hè”", "Hồ sơ mới xuất hiện trong danh sách", NO),
])

# ---------------------------------------------------------------- UC09
_tc("UC09", "Nhận gợi ý sản phẩm cá nhân hóa", [
    ("Khách có hồ sơ da", "Đã đăng nhập, có hồ sơ", "1. Mở trang Gợi ý", "Hồ sơ da dầu, mụn", "Hiển thị chu trình sản phẩm theo bước và nhãn lý do", NO),
    ("Mở “Vì sao phù hợp?”", "Đang xem gợi ý", "1. Bấm “Vì sao phù hợp?”", "Một sản phẩm gợi ý", "Hiển thị giải thích loại da và thành phần", NO),
    ("Khách chưa đăng nhập", "Chưa đăng nhập", "1. Mở trang Gợi ý", "Không", "Chỉ hiển thị khám phá công khai", NO),
    ("Đăng nhập nhưng chưa có hồ sơ", "Chưa làm khảo sát", "1. Mở trang Gợi ý", "Không", "Hiển thị lời mời làm khảo sát da", NO),
    ("Gợi ý khi có phiên tư vấn tạm thời", "Đã làm khảo sát nhanh", "1. Mở trang Gợi ý", "Check-in: da nhạy cảm", "Gợi ý dùng dữ liệu check-in", NO),
])

# ---------------------------------------------------------------- UC10
_tc("UC10", "Quản lý giỏ hàng và nhận cảnh báo xung đột", [
    ("Thêm sản phẩm còn hàng vào giỏ", "Sản phẩm còn hàng", "1. Bấm Thêm vào giỏ", "Số lượng 1", "Báo “Đã thêm sản phẩm vào giỏ hàng”, số lượng giỏ tăng", NO),
    ("Cảnh báo cặp hoạt chất xung đột", "Giỏ có sản phẩm retinol và sản phẩm AHA/BHA", "1. Mở trang giỏ hàng", "Hai sản phẩm có hoạt chất xung đột", "Khối phân tích hiển thị mức độ và lời khuyên tách buổi", E_PYC),
    ("Gợi ý bước còn thiếu của quy trình", "Giỏ chỉ có sữa rửa mặt", "1. Mở trang giỏ hàng", "Giỏ thiếu kem chống nắng", "Khối phân tích gợi ý tối đa vài bước còn thiếu", E_PYC),
    ("Thêm sản phẩm hết hàng", "Sản phẩm hết hàng", "1. Bấm Thêm vào giỏ", "Sản phẩm tồn kho 0", "Báo “Sản phẩm hiện đã tạm hết hàng.”", NO),
    ("Thêm vượt tồn kho", "Sản phẩm tồn 2", "1. Thêm số lượng 3", "Số lượng 3", "Báo “Số lượng vượt quá tồn kho hiện có.”", NO),
    ("Dịch vụ phân tích lỗi", "Tắt dịch vụ Flask", "1. Mở trang giỏ hàng", "Không", "Khối phân tích bị ẩn, giỏ vẫn dùng bình thường", NO),
])

# ---------------------------------------------------------------- UC11
_tc("UC11", "Đặt hàng và thanh toán", [
    ("Đặt hàng COD thành công", "Đã đăng nhập, giỏ có hàng", "1. Chọn sản phẩm, bấm thanh toán\n2. Chọn COD\n3. Đặt hàng", "Địa chỉ đầy đủ", "Tạo đơn “Chờ xử lý”, trừ kho, hiển thị trang cảm ơn", NO),
    ("Áp dụng voucher hợp lệ", "Có voucher còn hạn", "1. Nhập mã voucher\n2. Áp dụng", "Mã còn hiệu lực", "Tổng tiền giảm đúng giá trị voucher", NO),
    ("Voucher hết hạn", "Có voucher hết hạn", "1. Nhập mã\n2. Áp dụng", "Mã hết hạn", "Báo “Mã giảm giá đã hết hạn.”, giữ nguyên giá", NO),
    ("Thanh toán khi chưa đăng nhập", "Chưa đăng nhập", "1. Bấm thanh toán", "Không", "Chuyển tới đăng nhập, sau đó quay lại thanh toán", NO),
    ("Hết hàng lúc đặt", "Tồn kho đổi về 0", "1. Bấm đặt hàng", "Sản phẩm vừa hết", "Báo lỗi và quay lại giỏ hàng", NO),
    ("Chuyển khoản QR số tiền đúng", "QR đang bật", "1. Chọn QR\n2. Đặt hàng\n3. Cổng đối soát báo đủ tiền", "Số tiền bằng tổng tiền", "Đơn đánh dấu đã thanh toán và chuyển “Đã xác nhận”", NO),
])

# ---------------------------------------------------------------- UC12
_tc("UC12", "Đặt hàng qua chatbot", [
    ("Khách chưa đăng nhập muốn mua", "Chưa đăng nhập", "1. Nhắn yêu cầu mua", "Câu mua hàng", "Hiện nút đăng nhập, không có bản nháp", E_AGENT),
    ("Hiện thẻ bản nháp, chưa tạo đơn", "Đã đăng nhập", "1. Nhắn yêu cầu mua\n2. Xem thẻ bản nháp", "Sản phẩm bất kỳ", "Thẻ có nút xác nhận; chưa có đơn nào được tạo", E_AGENT),
    ("Xác nhận khi chưa có OTP", "Có bản nháp", "1. Gọi xác nhận không kèm OTP", "otp rỗng", "Mã 428 otp_required, không tạo đơn", E_AGENT),
    ("OTP sai", "Đã gửi OTP", "1. Nhập OTP sai", "OTP sai", "Báo otp_invalid, không tạo đơn", E_AGENT),
    ("OTP đúng, bấm hai lần", "Đã gửi OTP", "1. Nhập OTP đúng\n2. Bấm xác nhận hai lần", "OTP đúng", "Chỉ tạo đúng một đơn; đơn hiện trong danh sách đơn", E_AGENT),
    ("Dùng lại OTP đã dùng", "Đã tạo đơn", "1. Gửi lại xác nhận với OTP cũ", "OTP đã dùng", "Mã 428, không tạo đơn thứ hai", E_AGENT),
])

# ---------------------------------------------------------------- UC13
_tc("UC13", "Đọc thành phần từ ảnh nhãn", [
    ("Đọc ảnh nhãn có danh sách thành phần", "Tính năng bật", "1. Gửi ảnh mặt sau chai", "Ảnh serum Pharmaform", "Trả trạng thái ok, tên sản phẩm và 21 thành phần (16 nhận dạng)", E_LABEL),
    ("Ảnh không phải bảng thành phần", "Tính năng bật", "1. Gửi ảnh không có danh sách INCI", "Ảnh Rivaj", "Trả not_label và câu hướng dẫn chụp lại", E_LABEL),
    ("Nhận dạng thấp", "Tính năng bật", "1. Gửi ảnh danh sách đọc được ít", "Ảnh kem HA một phần", "Có cảnh báo low_recognition, mức phù hợp không là “hợp”", E_LABEL),
    ("Xung đột với sản phẩm trong giỏ", "Giỏ có retinol", "1. Dán thành phần có AHA/BHA", "Văn bản AHA/BHA", "Báo xung đột mức cao và gợi ý dùng cách ngày", E_LABEL),
    ("Chữ thành phần quá ngắn", "Tính năng bật", "1. Dán 10 ký tự", "“aqua, glycerin”", "Báo danh sách cần từ 20 đến 6000 ký tự", NO),
    ("Ảnh quá lớn", "Tính năng bật", "1. Gửi ảnh trên 4 MB", "Ảnh 6 MB", "Báo ảnh quá lớn (mã 413)", E_PYL),
])

# ---------------------------------------------------------------- UC14
_tc("UC14", "Đánh giá, hỏi đáp, nhắn tin", [
    ("Đánh giá sản phẩm từ đơn hoàn thành", "Có đơn hoàn thành", "1. Mở tab Đánh giá\n2. Chọn 5 sao, nhập nội dung\n3. Gửi", "5 sao, “Dùng rất ổn”", "Lưu đánh giá, báo cộng xu thưởng", NO),
    ("Đánh giá khi chưa mua", "Chưa có đơn hoàn thành", "1. Gửi đánh giá", "Nội dung bất kỳ", "Báo “Chỉ đơn Hoàn thành mới được đánh giá.”", NO),
    ("Đánh giá lần hai cùng lần mua", "Đã đánh giá", "1. Gửi đánh giá lại", "Nội dung bất kỳ", "Báo đã đánh giá tất cả các lần mua", NO),
    ("Gửi câu hỏi sản phẩm", "Đã đăng nhập", "1. Mở tab Hỏi đáp\n2. Nhập câu hỏi, gửi", "“Dùng buổi sáng được không?”", "Báo “Đã gửi câu hỏi…”", NO),
    ("Câu hỏi trống", "Đã đăng nhập", "1. Gửi câu hỏi rỗng", "Rỗng", "Báo “Vui lòng nhập câu hỏi cho sản phẩm.”", NO),
    ("Nhắn tin với nhân viên", "Đã đăng nhập", "1. Mở trang Chat\n2. Gửi tin", "“Cho mình hỏi đơn hàng”", "Báo “Đã gửi tin nhắn hỗ trợ.”", NO),
])

# ---------------------------------------------------------------- UC15
_tc("UC15", "Theo dõi và hủy đơn hàng", [
    ("Xem lịch sử đơn theo tab", "Khách có đơn", "1. Mở tab Lịch sử đơn hàng\n2. Chọn tab Đã hủy", "Tab da_huy", "Chỉ hiển thị đơn đã hủy", NO),
    ("Hủy đơn Chờ xử lý có lý do", "Có đơn Chờ xử lý", "1. Bấm hủy\n2. Chọn lý do\n3. Xác nhận", "Lý do: khách đổi ý", "Đơn chuyển “Đã hủy”, hoàn tồn kho", "Đạt (E2E chat-agent-e2e/result.json, bước test order cancelled)"),
    ("Hủy không chọn lý do", "Có đơn Chờ xử lý", "1. Bấm hủy không chọn lý do", "Rỗng", "Báo “Vui lòng chọn lý do hủy đơn hàng.”", NO),
    ("Hủy đơn đang giao", "Đơn Đang giao", "1. Bấm hủy", "Đơn đang giao", "Báo đơn ở trạng thái không thể hủy", NO),
    ("Hủy đơn của người khác", "Đăng nhập tài khoản B", "1. Gửi hủy mã đơn của A", "Mã đơn của A", "Báo “Không thể hủy đơn hàng này.”", NO),
])

# ---------------------------------------------------------------- UC16
_tc("UC16", "Nhận thưởng (điểm danh, xem video)", [
    ("Điểm danh sau khi xem đủ 1 phút", "Đã xem video trên 1 phút hôm nay", "1. Mở trang Phần thưởng\n2. Bấm điểm danh", "Ngày 1 của chuỗi", "Cộng 10 xu, ghi chuỗi ngày 1", NO),
    ("Điểm danh khi xem chưa đủ", "Xem dưới 1 phút", "1. Bấm điểm danh", "Không", "Báo cần xem ít nhất 1 phút", NO),
    ("Điểm danh lần hai trong ngày", "Đã điểm danh", "1. Bấm điểm danh lại", "Không", "Báo đã điểm danh hôm nay", NO),
    ("Xem đủ video nhận voucher", "Có chiến dịch, đã đăng nhập", "1. Xem hết video", "Xem từ 95 phần trăm", "Voucher tự cấp vào ví", NO),
    ("Nhận voucher khi chưa đăng nhập", "Chưa đăng nhập", "1. Bấm nhận voucher", "Không", "Báo “Vui lòng đăng nhập để nhận voucher ưu đãi.”", NO),
    ("Nhận thưởng mốc xem không hợp lệ", "Đã đăng nhập", "1. Gửi mốc 7 phút", "Mốc 7", "Báo “Mốc xem không hợp lệ.”", NO),
])

# ---------------------------------------------------------------- UC17
_tc("UC17", "Mua hàng trong livestream", [
    ("Thêm sản phẩm ưu đãi vào giỏ", "Phiên đang phát, có ưu đãi", "1. Vào phòng live\n2. Bấm mua sản phẩm ghim", "Số lượng 1", "Báo thêm vào giỏ thành công, giá ưu đãi", "Đạt (ảnh live-full-e2e/G-buy.png)"),
    ("Gửi bình luận khi đang phát", "Đã đăng nhập, phiên đang phát", "1. Nhập bình luận\n2. Gửi", "“Sản phẩm này dùng sao?”", "Bình luận hiển thị trong phòng", "Đạt (ảnh live-full-e2e/F-chat.png)"),
    ("Mua khi phiên chưa phát", "Phiên sẵn sàng", "1. Gọi thêm vào giỏ", "Phiên chưa phát", "Báo phiên chưa phát hoặc đã kết thúc", NO),
    ("Mua vượt hạn mức", "Hạn mức 5", "1. Thêm số lượng 6", "Số lượng 6", "Báo vượt tồn kho hoặc giới hạn của phiên", NO),
    ("Nhận voucher đã hết lượt", "Voucher hết lượt", "1. Bấm nhận voucher", "Voucher hết", "Báo đã nhận hết số lượng giới hạn", NO),
])

# ---------------------------------------------------------------- UC18
_tc("UC18", "Xử lý đơn hàng", [
    ("Xác nhận đơn COD", "Nhân viên đăng nhập, có đơn Chờ xử lý", "1. Mở danh sách đơn\n2. Chọn đơn\n3. Đổi sang Đã xác nhận", "Đơn COD", "Trạng thái đổi, ghi thông báo", NO),
    ("Hoàn thành đơn COD", "Đơn Đang giao", "1. Đổi sang Hoàn thành", "Đơn COD", "Đơn hoàn thành và đánh dấu đã thanh toán", NO),
    ("Hủy đơn thiếu lý do", "Đơn Chờ xử lý", "1. Chọn Đã hủy không nhập lý do", "Rỗng", "Báo “Vui lòng chọn lý do hủy đơn hàng.”", NO),
    ("Xác nhận đơn chuyển khoản chưa đối soát", "Đơn QR chưa thanh toán", "1. Đổi sang Đã xác nhận", "Đơn QR", "Báo đơn online chưa được đối soát", NO),
    ("Đổi trạng thái đơn đã hủy", "Đơn Đã hủy", "1. Nhân viên đổi sang Đang giao", "Đơn hủy", "Báo đơn đã hủy không thể chuyển trạng thái", NO),
    ("In hóa đơn đơn chưa xác nhận", "Đơn Chờ xử lý", "1. Bấm in hóa đơn", "Đơn chờ", "Báo không thể xuất hóa đơn", NO),
])

# ---------------------------------------------------------------- UC19
_tc("UC19", "Quản lý sản phẩm", [
    ("Khách chưa đăng nhập vào trang sản phẩm quản trị", "Chưa đăng nhập", "1. Mở r=admin_sp, admin_sp_them, admin_sp_sua", "Không", "Bị chặn và chuyển về đăng nhập", E_SM),
    ("Thêm sản phẩm hợp lệ", "Nhân viên đăng nhập", "1. Mở thêm sản phẩm\n2. Nhập đủ thông tin\n3. Lưu", "Mã mới, tên mới, giá 150000", "Báo “Đã thêm sản phẩm thành công.”", NO),
    ("Thiếu mã hoặc tên", "Nhân viên đăng nhập", "1. Bỏ trống tên\n2. Lưu", "Tên rỗng", "Báo mã và tên là bắt buộc", NO),
    ("Giá bán bằng 0", "Nhân viên đăng nhập", "1. Nhập giá 0\n2. Lưu", "Giá 0", "Báo “Giá bán phải lớn hơn 0.”", NO),
    ("Trùng tên sản phẩm", "Đã có sản phẩm cùng tên", "1. Nhập tên đã có\n2. Lưu", "Tên trùng", "Báo tên đã tồn tại", NO),
    ("Ẩn sản phẩm", "Sản phẩm đang hiển thị", "1. Chọn ẩn", "Một sản phẩm", "Sản phẩm không còn hiện ở cửa hàng", NO),
])

# ---------------------------------------------------------------- UC20
_tc("UC20", "Trả lời đánh giá, hỏi đáp, tin nhắn", [
    ("Khách chưa đăng nhập vào trang đánh giá, hỏi đáp", "Chưa đăng nhập", "1. Mở r=admin_reviews, admin_questions, admin_review_reply", "Không", "Bị chặn và chuyển về đăng nhập", E_SM),
    ("Phản hồi đánh giá", "Có đánh giá", "1. Mở đánh giá\n2. Nhập phản hồi\n3. Gửi", "“Cảm ơn bạn đã ủng hộ”", "Báo “Đã phản hồi đánh giá.”", NO),
    ("Phản hồi quá 1000 từ", "Có đánh giá", "1. Dán 1001 từ\n2. Gửi", "1001 từ", "Báo không vượt quá 1000 từ", NO),
    ("Trả lời câu hỏi sản phẩm", "Có câu hỏi", "1. Nhập câu trả lời\n2. Gửi", "Nội dung trả lời", "Báo “Đã trả lời câu hỏi.”", NO),
    ("Gửi tin cho khách", "Khách đã nhắn", "1. Mở trang Chat\n2. Chọn khách, gửi tin", "“Shop đã nhận”", "Báo “Đã gửi phản hồi cho khách hàng.”", NO),
])

# ---------------------------------------------------------------- UC21
_tc("UC21", "Quản lý danh mục và tồn kho", [
    ("Khách chưa đăng nhập vào danh mục và lô hàng", "Chưa đăng nhập", "1. Mở r=admin_categories, admin_inventory_batches", "Không", "Bị chặn và chuyển về đăng nhập", E_SM),
    ("Thêm danh mục hợp lệ", "Quản trị viên đăng nhập", "1. Nhập tên danh mục\n2. Lưu", "Tên mới", "Báo “Đã lưu danh mục.”", NO),
    ("Tên danh mục trống", "Quản trị viên đăng nhập", "1. Bỏ trống tên\n2. Lưu", "Rỗng", "Báo “Vui lòng nhập tên danh mục.”", NO),
    ("Chọn chính mình làm danh mục cha", "Có danh mục", "1. Sửa danh mục, chọn cha là chính nó", "Cha = chính nó", "Báo không thể chọn chính nó", NO),
    ("Xóa danh mục cha còn danh mục con", "Danh mục có con", "1. Xóa danh mục", "Danh mục cha", "Báo không thể xóa danh mục cha", NO),
    ("Thêm lô hàng và hạn dùng", "Có sản phẩm", "1. Mở trang lô hàng\n2. Lưu lô mới", "Số lượng 50, hạn 12 tháng", "Lô được lưu, tồn kho cập nhật", NO),
])

# ---------------------------------------------------------------- UC22
_tc("UC22", "Quản lý người dùng và nhân viên", [
    ("Khách chưa đăng nhập vào quản lý người dùng", "Chưa đăng nhập", "1. Mở r=admin_users, admin_customer_save, admin_staff_save", "Không", "Bị chặn và chuyển về đăng nhập", E_SM),
    ("Thêm khách hàng hợp lệ", "Quản trị viên đăng nhập", "1. Nhập họ tên, email, mật khẩu\n2. Lưu", "Mật khẩu 8 ký tự", "Báo “Đã lưu khách hàng.”", NO),
    ("Email khách trùng", "Email đã có tài khoản", "1. Nhập email trùng\n2. Lưu", "Email trùng", "Báo email đã có tài khoản", NO),
    ("Thêm nhân viên thiếu mật khẩu", "Quản trị viên đăng nhập", "1. Nhập họ tên, email, vai trò\n2. Lưu", "Mật khẩu rỗng", "Báo cần nhập mật khẩu khi tạo nhân viên", NO),
    ("Khóa nhân viên", "Có nhân viên", "1. Chọn khóa", "Một nhân viên", "Nhân viên đăng nhập bị báo tạm khóa", NO),
    ("Tự xóa tài khoản đang đăng nhập", "Quản trị viên đăng nhập", "1. Xóa chính mình", "Mã của mình", "Báo không thể tự xóa", NO),
])

# ---------------------------------------------------------------- UC23
_tc("UC23", "Quản lý khuyến mãi", [
    ("Khách chưa đăng nhập vào khuyến mãi", "Chưa đăng nhập", "1. Mở r=admin_vouchers, admin_voucher_save, admin_flash_sales", "Không", "Bị chặn và chuyển về đăng nhập", E_SM),
    ("Tạo voucher hợp lệ", "Quản trị viên đăng nhập", "1. Nhập mã, tên, giá trị\n2. Lưu", "Mã SALE10, giảm 10 phần trăm", "Báo “Đã lưu voucher.”", NO),
    ("Mã voucher có chữ thường", "Quản trị viên đăng nhập", "1. Nhập mã “sale 10”\n2. Lưu", "sale 10", "Báo mã chỉ gồm chữ in hoa, số, gạch", NO),
    ("Phần trăm vượt 100", "Quản trị viên đăng nhập", "1. Nhập giảm 150 phần trăm\n2. Lưu", "150", "Báo chỉ từ 1 đến 100", NO),
    ("Thời gian bắt đầu sau kết thúc", "Quản trị viên đăng nhập", "1. Nhập ngày đảo\n2. Lưu", "Bắt đầu 10/12, kết thúc 01/12", "Báo thời gian bắt đầu phải sớm hơn", NO),
    ("Mã voucher trùng", "Đã có mã", "1. Tạo mã đã dùng", "SALE10", "Báo “Mã voucher đã tồn tại.”", NO),
])

# ---------------------------------------------------------------- UC24
_tc("UC24", "Kiểm duyệt đánh giá và hỏi đáp", [
    ("Khách chưa đăng nhập vào duyệt đánh giá", "Chưa đăng nhập", "1. Mở r=admin_review_an, admin_review_xoa, admin_question_hide", "Không", "Bị chặn và chuyển về đăng nhập", E_SM),
    ("Ẩn đánh giá", "Có đánh giá hiển thị", "1. Mở chi tiết\n2. Bấm ẩn", "Một đánh giá", "Báo “Đã ẩn đánh giá.”, trang sản phẩm không còn hiện", NO),
    ("Duyệt lại đánh giá đã ẩn", "Có đánh giá ẩn", "1. Bấm duyệt", "Một đánh giá", "Báo “Đã duyệt đánh giá.”", NO),
    ("Xóa đánh giá", "Có đánh giá", "1. Bấm xóa, xác nhận", "Một đánh giá", "Báo “Đã xóa đánh giá.”", NO),
    ("Nhân viên bấm ẩn đánh giá", "Nhân viên đăng nhập", "1. Gọi admin_review_an", "Một đánh giá", "Trang 403", NO),
    ("Ẩn câu hỏi", "Có câu hỏi", "1. Bấm ẩn câu hỏi", "Một câu hỏi", "Báo “Đã ẩn câu hỏi.”", NO),
])

# ---------------------------------------------------------------- UC25
_tc("UC25", "Xem báo cáo", [
    ("Khách chưa đăng nhập vào báo cáo", "Chưa đăng nhập", "1. Mở r=admin_reports, admin_dashboard", "Không", "Bị chặn và chuyển về đăng nhập", E_SM),
    ("Xem báo cáo theo khoảng ngày", "Quản trị viên đăng nhập", "1. Mở báo cáo\n2. Chọn khoảng ngày\n3. Lọc", "01/11–30/11", "Hiển thị doanh thu theo tháng và 8 sản phẩm hàng đầu", NO),
    ("Ngày lọc sai định dạng", "Quản trị viên đăng nhập", "1. Nhập ngày sai", "start=abc", "Báo “Ngày lọc báo cáo không hợp lệ.”", NO),
    ("Khoảng ngày đảo thứ tự", "Quản trị viên đăng nhập", "1. Chọn ngày bắt đầu sau ngày kết thúc", "Bắt đầu 30/11, kết thúc 01/11", "Báo khoảng thời gian không hợp lệ", NO),
    ("Xuất Excel", "Quản trị viên đăng nhập", "1. Bấm xuất Excel", "Khoảng ngày hợp lệ", "Tải về tệp báo cáo nhiều trang tính", NO),
])

# ---------------------------------------------------------------- UC26
_tc("UC26", "Tạo video sản phẩm bằng Syna AutoStudio", [
    ("Khách chưa đăng nhập vào Syna AutoStudio", "Chưa đăng nhập", "1. Mở r=admin_ai_idol, admin_ai_idol_agent_create", "Không", "Bị chặn, không tạo được việc", E_SM),
    ("Syna hiểu lệnh giao việc", "Dịch vụ Syna chạy, tắt mô hình ngôn ngữ", "1. Nhập 100 lệnh mẫu", "Bộ 100 lệnh trong prompt-test-100.md", "Hiểu lệnh, lọc và chọn sản phẩm, lịch, nền tảng (không tạo video thật)", "Đạt (report/ai-idol-testcases/prompt-test-100-ketqua.md)"),
    ("Duyệt kịch bản ở chế độ thủ công", "Công việc ở trạng thái chờ duyệt", "1. Mở thẻ duyệt\n2. Xem, sửa hoặc viết lại kịch bản", "Một kịch bản", "Hiển thị thẻ duyệt kịch bản và menu viết lại", "Đạt (ảnh syna-self-healing-e2e/desktop-04-approval-card.png)"),
    ("Duyệt kịch bản thiếu dữ liệu", "Công việc chờ duyệt", "1. Gọi duyệt không kèm nội dung", "Rỗng", "Báo thiếu job hoặc nội dung kịch bản", NO),
    ("Nhân viên mở Syna AutoStudio", "Nhân viên đăng nhập", "1. Mở r=admin_ai_idol", "Không", "Trang 403", NO),
    ("Ẩn video đã xuất bản", "Có video xuất bản", "1. Chọn ẩn video", "Một video", "Video không còn hiện ở trang sản phẩm", NO),
])

# ---------------------------------------------------------------- UC27
_tc("UC27", "Quản lý livestream và chiến dịch", [
    ("Khách chưa đăng nhập vào quản lý livestream", "Chưa đăng nhập", "1. Mở r=admin_lives, admin_live_create, admin_live_pin_product", "Không", "Bị chặn và chuyển về đăng nhập", E_SM),
    ("Tạo phiên livestream", "Quản trị viên đăng nhập", "1. Mở hộp tạo phiên\n2. Nhập thông tin, lưu", "Tiêu đề, giờ phát", "Phiên mới ở trạng thái đã lên lịch", "Đạt (ảnh live-full-e2e/A-create-modal.png)"),
    ("Đưa việc vào hàng đợi", "Có phiên", "1. Đưa phiên vào hàng đợi", "Một phiên", "Phiên hiển thị trong hàng đợi", "Đạt (ảnh live-full-e2e/B-after-queue.png)"),
    ("Đổi sản phẩm ghim khi đang phát", "Phiên đang phát", "1. Chọn sản phẩm khác để ghim", "Sản phẩm mới", "Khách thấy sản phẩm ghim đổi", "Đạt (ảnh live-full-e2e/E-pin-switched.png)"),
    ("Nhân viên không được phân công điều hành", "Nhân viên khác đăng nhập", "1. Gọi bắt đầu phát phiên", "Phiên của người khác", "Từ chối thao tác", NO),
])
