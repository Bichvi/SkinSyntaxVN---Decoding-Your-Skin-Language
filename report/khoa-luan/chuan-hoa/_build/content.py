"""Use-case content aligned with the 46 identifiers in the user's report.

A/S distinguish actor and system responsibilities. Branches store the source
step, condition, response and rejoin point separately, to avoid invalid numbering.
"""
import json
from pathlib import Path

SOURCE = json.loads((Path(__file__).parent / 'source_data.json').read_text(encoding='utf-8'))
CATALOG = {int(row[0][2:]): row for row in SOURCE['canonical']}
SPECS = []


def uc(n, page, desc, pre, post, flow, alternate, failure, ui, entity, query, save=None, data='Dữ liệu hợp lệ theo biểu mẫu'):
    code, name, actor, _ = CATALOG[n]
    item = dict(n=n, code=code, name=name, actor=actor, secondary='Không', page=page,
                description=desc, pre=f'{pre} Tác nhân đang ở {page}.', post=post,
                flow=[(s[0], s[2:]) for s in flow], alternate=alternate,
                failure=failure, ui=ui, entity=entity, query=query, save=save, data=data)
    SPECS.append(item)


uc(1, 'giao diện Đăng ký',
   'Cho phép khách tạo tài khoản bằng email và xác thực mã OTP.',
   'Khách chưa có tài khoản với email đăng ký.',
   'Tài khoản được tạo; mật khẩu được băm; hệ thống chuyển đến khảo sát da.',
   ['A Nhập họ tên, email và mã captcha, rồi nhấn Lấy mã OTP.', 'S Kiểm tra email, captcha và giới hạn gửi; gửi OTP 6 số có hiệu lực 10 phút.', 'A Nhập OTP, mật khẩu, xác nhận mật khẩu và tích đồng ý chính sách.', 'A Nhấn Đăng ký.', 'S Kiểm tra OTP, mật khẩu và thông tin bắt buộc.', 'S Tạo tài khoản, thông báo kết quả và hiển thị khảo sát da.'],
   [(2, 'Email đã tồn tại hoặc captcha sai', 'Hiển thị lỗi tương ứng; cấp captcha mới khi captcha sai.', 1, 'Email đã có tài khoản; captcha sai'), (5, 'OTP sai hoặc hết hạn; mật khẩu chưa đạt yêu cầu', 'Không tạo tài khoản; yêu cầu nhập lại hoặc lấy OTP mới.', 3, 'OTP 000000; mật khẩu 12345678')],
   (2, 'Dịch vụ email không gửi được OTP', 'Báo không gửi được mã; cho phép khách thử lại sau thời gian chờ.', 1),
   ('form', ['Họ tên', 'Email', 'Captcha', 'Mã OTP', 'Mật khẩu', 'Nhập lại mật khẩu'], ['Lấy mã OTP', 'Đăng ký']), 'TaiKhoan', 'kiemTraEmail(email)', 'taoTaiKhoan(thongTin)', 'Email mới; OTP hợp lệ; mật khẩu Abcd@1234')

uc(2, 'giao diện Khảo sát da', 'Thu thập câu trả lời để xác định hồ sơ da phục vụ gợi ý sản phẩm.',
   'Khách vừa đăng ký xong hoặc có phiên đăng nhập hợp lệ.', 'Hồ sơ da được lưu sau khi khách đồng ý; kết quả được dùng cho gợi ý.',
   ['A Chọn Bắt đầu khảo sát.', 'S Hiển thị bộ câu hỏi về loại da, độ nhạy cảm, vấn đề da, mục tiêu và ngân sách.', 'A Trả lời các câu hỏi, tích xác nhận lưu và nhấn Hoàn thành.', 'S Kiểm tra câu trả lời bắt buộc và tính hợp lệ của thông tin.', 'S Lưu hồ sơ da và hiển thị kết quả khảo sát.', 'A Chọn Xem sản phẩm gợi ý.'],
   [(3, 'Khách chọn Bỏ qua', 'Không lưu hồ sơ; kết thúc khảo sát và cho phép thực hiện lại sau.', None, 'Nhấn Bỏ qua'), (4, 'Chưa trả lời đủ hoặc chưa xác nhận lưu', 'Đánh dấu nội dung còn thiếu; giữ các câu đã trả lời.', 3, 'Bỏ trống loại da; chưa tích xác nhận')],
   (5, 'Không lưu được hồ sơ', 'Thông báo lỗi, giữ câu trả lời trên giao diện để khách thử lại.', 3),
   ('form', ['Giới tính', 'Năm sinh', 'Loại da', 'Độ nhạy cảm', 'Vấn đề da', 'Ngân sách'], ['Bỏ qua', 'Hoàn thành']), 'HoSoDa', 'layCauHoi()', 'luuHoSoDa(cauTraLoi)', 'Loại da dầu; nhạy cảm nhẹ; ngân sách 500.000 đồng')

uc(3, 'trang Cửa hàng', 'Tìm sản phẩm theo từ khóa và các bộ lọc.', 'Danh mục sản phẩm có dữ liệu.',
   'Kết quả tìm kiếm được hiển thị; từ khóa tìm kiếm được ghi nhận theo phiên.',
   ['A Nhập từ khóa vào ô tìm kiếm.', 'S Hiển thị gợi ý khi từ khóa có từ 2 ký tự.', 'A Chọn bộ lọc, cách sắp xếp và nhấn Tìm kiếm.', 'S Kiểm tra từ khóa và bộ lọc; truy vấn sản phẩm phù hợp.', 'S Hiển thị số kết quả và danh sách phân trang.', 'A Chọn một sản phẩm để xem chi tiết.'],
   [(4, 'Không có sản phẩm khớp', 'Hiển thị trạng thái không có kết quả và các gợi ý thay thế nếu có.', 1, 'Từ khóa xyzabc'), (4, 'Giá từ lớn hơn giá đến', 'Đổi chỗ hai giá trị trước khi lọc.', 5, 'Giá từ 500000; giá đến 100000')],
   (2, 'Không tải được gợi ý tức thì', 'Thông báo không tải được gợi ý; khách vẫn có thể nhấn Tìm kiếm.', 3),
   ('catalog', ['Từ khóa', 'Danh mục', 'Thương hiệu', 'Loại da', 'Khoảng giá', 'Sắp xếp'], ['Tìm kiếm', 'Xóa bộ lọc']), 'SanPham', 'timKiem(tuKhoa,boLoc)', None, 'Từ khóa sữa rửa mặt; loại da dầu')

uc(4, 'trang danh mục sản phẩm', 'Xem sản phẩm theo danh mục và bộ sưu tập.', 'Danh mục đang được công bố.',
   'Danh sách sản phẩm thuộc danh mục hoặc bộ sưu tập đã chọn được hiển thị.',
   ['A Chọn danh mục cần xem.', 'S Truy vấn danh mục và các sản phẩm đang hiển thị.', 'S Hiển thị tên danh mục, danh sách sản phẩm và phân trang.', 'A Chọn bộ lọc hoặc cách sắp xếp.', 'S Cập nhật danh sách theo lựa chọn.', 'A Chọn sản phẩm để xem chi tiết.'],
   [(2, 'Danh mục chưa có sản phẩm', 'Hiển thị thông báo danh mục trống; cho phép chọn danh mục khác.', 1, 'Danh mục chưa có sản phẩm'), (1, 'Khách chọn bộ sưu tập', 'Hiển thị sản phẩm thuộc bộ sưu tập đã chọn.', 3, 'Chọn một bộ sưu tập đang hiển thị')],
   (2, 'Không đọc được danh mục', 'Thông báo không tải được dữ liệu và cung cấp thao tác thử lại.', 1),
   ('catalog', ['Danh mục', 'Bộ sưu tập', 'Thương hiệu', 'Khoảng giá', 'Sắp xếp'], ['Áp dụng', 'Xem chi tiết']), 'DanhMuc', 'laySanPhamTheoDanhMuc(maDM)', None, 'Danh mục Sữa rửa mặt')

uc(5, 'trang Flash Sale', 'Xem chương trình giảm giá và các sản phẩm còn hiệu lực.', 'Chức năng Flash Sale đang được cung cấp.',
   'Khách xem được giá ưu đãi, thời gian và trạng thái sản phẩm trong chương trình.',
   ['A Chọn chương trình Flash Sale cần xem.', 'S Kiểm tra thời gian và trạng thái chương trình.', 'S Hiển thị sản phẩm, giá ưu đãi và thời gian còn lại.', 'A Chọn một sản phẩm.', 'S Hiển thị chi tiết sản phẩm cùng giá đang có hiệu lực.'],
   [(2, 'Chưa có chương trình đang diễn ra', 'Hiển thị trạng thái chưa có Flash Sale khả dụng.', None, 'Không có chương trình đang bật'), (2, 'Chương trình đã kết thúc', 'Không hiển thị giá ưu đãi hết hạn; cập nhật trạng thái chương trình.', None, 'Thời điểm hiện tại sau ngày kết thúc')],
   (2, 'Không tải được chương trình', 'Thông báo lỗi tải dữ liệu và cho phép tải lại.', 1),
   ('catalog', ['Chương trình', 'Thời gian còn lại', 'Giá ưu đãi', 'Số lượng còn lại'], ['Xem sản phẩm']), 'FlashSale', 'layChuongTrinhHieuLuc()', None, 'Chương trình đang bật và còn thời gian')

uc(6, 'danh sách sản phẩm', 'Xem thông tin chi tiết, đánh giá, hỏi đáp và nội dung liên quan của sản phẩm.', 'Danh sách có sản phẩm đang được hiển thị.',
   'Thông tin sản phẩm được hiển thị; lượt xem và danh sách đã xem gần đây được cập nhật.',
   ['A Nhấn vào sản phẩm cần xem.', 'S Đọc thông tin sản phẩm và ghi nhận lượt xem.', 'S Hiển thị ảnh, giá, thành phần, công dụng, cách dùng, đánh giá và hỏi đáp.', 'S Tải sản phẩm tương tự, video và gợi ý chu trình nếu có.', 'A Chọn một nội dung liên quan hoặc nhấn Thêm vào giỏ.', 'S Mở nội dung đã chọn hoặc chuyển sang xử lý giỏ hàng.'],
   [(4, 'Không có sản phẩm tương tự hoặc video', 'Ẩn phần nội dung tương ứng; giữ nguyên thông tin chính.', 5, 'Sản phẩm chưa có video'), (2, 'Sản phẩm vừa bị ngừng hiển thị', 'Thông báo sản phẩm không còn khả dụng.', None, 'Mã sản phẩm vừa bị ẩn')],
   (2, 'Lỗi truy vấn sản phẩm', 'Thông báo chưa thể tải chi tiết; cho phép quay lại hoặc tải lại.', 1),
   ('detail', ['Ảnh sản phẩm', 'Tên sản phẩm', 'Giá bán', 'Thành phần', 'Công dụng', 'Số lượng'], ['Thêm vào giỏ', 'Yêu thích']), 'SanPham', 'layChiTiet(maSP)', 'ghiNhanLuotXem(maSP)', 'Sản phẩm đang bán và còn hàng')

uc(7, 'khung Quét nhãn thành phần', 'Đọc ảnh nhãn hoặc văn bản thành phần và hiển thị phân tích.', 'Tính năng quét nhãn được bật.',
   'Kết quả phân tích được hiển thị; ảnh tải lên không được lưu lâu dài trên máy chủ.',
   ['A Chọn ảnh nhãn thành phần và nhấn Phân tích.', 'S Kiểm tra định dạng, dung lượng và giới hạn gửi.', 'S Đọc chữ, chuẩn hóa danh sách thành phần và đối chiếu dữ liệu thành phần.', 'S Phân tích mức phù hợp với hồ sơ da, giỏ hàng nếu có.', 'S Hiển thị thành phần nhận diện, lưu ý sử dụng và kết quả phân tích.'],
   [(1, 'Khách dán văn bản thay cho ảnh', 'Kiểm tra văn bản từ 20 đến 6000 ký tự rồi phân tích thành phần.', 3, 'Danh sách thành phần dạng văn bản hợp lệ'), (2, 'Ảnh sai định dạng hoặc lớn hơn 4 MB', 'Yêu cầu chọn ảnh JPG, PNG hoặc WebP tối đa 4 MB.', 1, 'Ảnh PNG 5 MB')],
   (3, 'Dịch vụ đọc ảnh lỗi hoặc không đọc được chữ', 'Thông báo không đọc được ảnh; đề nghị chụp rõ hơn hoặc dán văn bản.', 1),
   ('form', ['Ảnh nhãn thành phần', 'Hoặc dán danh sách thành phần', 'Kết quả nhận diện', 'Lưu ý sử dụng'], ['Chọn ảnh', 'Phân tích']), 'ThanhPhan', 'doiChieuThanhPhan(danhSach)', None, 'Ảnh nhãn JPG rõ chữ, dưới 4 MB')

uc(8, 'danh sách livestream', 'Xem phiên livestream hoặc bản xem lại.', 'Chức năng xem livestream đang được cung cấp.',
   'Nội dung phiên được hiển thị theo trạng thái phát và khả năng có bản ghi.',
   ['A Chọn một phiên livestream.', 'S Đọc thông tin và trạng thái của phiên.', 'S Mở phòng xem; phát nội dung nếu phiên đang phát.', 'S Hiển thị sản phẩm đang ghim và khung bình luận.', 'A Xem phiên hoặc chọn nội dung liên quan.'],
   [(3, 'Phiên chưa bắt đầu', 'Hiển thị lịch phát và thông báo chờ.', None, 'Phiên ở trạng thái đã lên lịch'), (3, 'Phiên đã kết thúc và có bản ghi', 'Hiển thị nút Xem lại và phát bản ghi khi được chọn.', 5, 'Phiên có bản ghi khả dụng')],
   (3, 'Mất kết nối phát nội dung', 'Thông báo gián đoạn; cho phép kết nối lại.', 1),
   ('live', ['Video livestream', 'Sản phẩm đang ghim', 'Bình luận', 'Trạng thái phiên'], ['Xem lại', 'Xem sản phẩm']), 'Livestream', 'layPhien(maPhien)', None, 'Phiên đang phát hoặc có bản ghi')

uc(9, 'trang Hệ thống cửa hàng', 'Tra cứu thông tin về kênh phục vụ và các điểm hỗ trợ được công bố.', 'Thông tin kênh phục vụ đã được hệ thống công bố.',
   'Thông tin kênh phục vụ và cách liên hệ được hiển thị.',
   ['A Chọn kênh phục vụ hoặc mục hỗ trợ cần xem.', 'S Đọc nội dung đã công bố cho mục được chọn.', 'S Hiển thị mô tả kênh, hướng dẫn và liên kết hỗ trợ.', 'A Chọn liên kết liên hệ hoặc quay lại trang trước.'],
   [(2, 'Chưa công bố điểm hỗ trợ trực tiếp', 'Hiển thị thông tin phục vụ trực tuyến và hướng dẫn liên hệ.', 4, 'Không có điểm hỗ trợ trực tiếp được công bố'), (4, 'Khách chọn tư vấn trực tuyến', 'Mở khung tư vấn tương ứng.', None, 'Chọn Chat hỗ trợ')],
   (2, 'Không tải được nội dung', 'Thông báo chưa thể tải thông tin và cho phép thử lại.', 1),
   ('info', ['Thông tin cửa hàng', 'Kênh phục vụ trực tuyến', 'Hướng dẫn liên hệ', 'Liên kết hỗ trợ'], ['Chat hỗ trợ', 'Quay lại']), 'ThongTinCuaHang', 'layThongTinCongBo()', None, 'Chọn kênh hỗ trợ trực tuyến')

uc(10, 'giao diện Đăng nhập', 'Xác thực tài khoản và chuyển người dùng đến giao diện theo vai trò.', 'Tài khoản đã được tạo.',
   'Phiên đăng nhập được tạo và đổi mã phiên; giao diện đúng vai trò được mở.',
   ['A Nhập email và mật khẩu, rồi nhấn Đăng nhập.', 'S Kiểm tra giới hạn đăng nhập và tìm tài khoản.', 'S Kiểm tra mật khẩu và trạng thái tài khoản.', 'S Tạo phiên, đổi mã phiên và chuyển đến trang phù hợp với vai trò.'],
   [(3, 'Sai email hoặc mật khẩu', 'Báo thông tin đăng nhập không đúng; không tạo phiên.', 1, 'Mật khẩu sai'), (1, 'Người dùng chọn Quên mật khẩu', 'Nhận email, gửi liên kết đặt lại có hạn 30 phút; kiểm tra liên kết và mật khẩu mới khi người dùng xác nhận.', None, 'Email đã có tài khoản')],
   (2, 'Không kết nối được cơ sở dữ liệu', 'Thông báo lỗi kết nối và yêu cầu thử lại sau.', 1),
   ('form', ['Email', 'Mật khẩu', 'Quên mật khẩu', 'Google hoặc Facebook'], ['Đăng nhập']), 'TaiKhoan', 'timTaiKhoan(email)', 'taoPhien(taiKhoan)', 'Email và mật khẩu đúng; tài khoản đang hoạt động')

uc(11, 'một giao diện có menu tài khoản', 'Kết thúc phiên đăng nhập hiện tại.', 'Người dùng có phiên đăng nhập hợp lệ.',
   'Phiên đăng nhập bị hủy; trang công khai được hiển thị.',
   ['A Chọn Đăng xuất trong menu tài khoản.', 'S Tiếp nhận yêu cầu và hủy dữ liệu xác thực của phiên.', 'S Chuyển đến trang công khai.', 'A Truy cập lại một trang yêu cầu đăng nhập.', 'S Yêu cầu đăng nhập trước khi tiếp tục.'],
   [(1, 'Người dùng không chọn Đăng xuất', 'Giữ nguyên phiên hiện tại.', None, 'Đóng menu tài khoản'), (2, 'Phiên đã hết hạn trước yêu cầu', 'Đưa người dùng về trạng thái chưa đăng nhập.', 3, 'Phiên đã hết hạn')],
   (3, 'Mất kết nối khi chuyển trang', 'Phiên đã hủy vẫn không còn quyền truy cập; người dùng tải lại trang.', 3),
   ('info', ['Menu tài khoản', 'Họ tên người dùng', 'Trạng thái phiên'], ['Đăng xuất']), 'PhienDangNhap', 'layPhienHienTai()', 'huyPhien()', 'Chọn Đăng xuất từ menu tài khoản')

uc(12, 'trang Tài khoản', 'Xem và cập nhật thông tin cá nhân, ảnh đại diện, mật khẩu và hồ sơ da.',
   'Khách hàng đã đăng nhập bằng tài khoản của mình.', 'Thông tin hợp lệ được cập nhật; giao diện phản ánh dữ liệu mới.',
   ['A Nhấn Sửa thông tin tài khoản.', 'S Hiển thị biểu mẫu với thông tin hiện có.', 'A Sửa thông tin cần thay đổi và nhấn Lưu.', 'S Kiểm tra dữ liệu được gửi.', 'S Lưu thông tin của đúng tài khoản hiện tại.', 'S Thông báo cập nhật thành công và hiển thị thông tin mới.'],
   [(4, 'Họ tên trống hoặc năm sinh không hợp lệ', 'Hiển thị lỗi tại trường tương ứng; chưa lưu thay đổi.', 3, 'Họ tên rỗng; năm sinh lớn hơn năm hiện tại'), (3, 'Khách chọn Đổi mật khẩu hoặc Tải ảnh đại diện', 'Kiểm tra xác nhận mật khẩu; ảnh JPG, PNG, WebP tối đa 512 KB trước khi cập nhật.', 4, 'Ảnh JPG 400 KB hoặc mật khẩu mới khớp xác nhận')],
   (5, 'Không lưu được thông tin', 'Thông báo lỗi; giữ nội dung trên biểu mẫu để khách thử lại.', 3),
   ('form', ['Họ tên', 'Email', 'Số điện thoại', 'Năm sinh', 'Địa chỉ', 'Hồ sơ da'], ['Sửa thông tin', 'Lưu', 'Hủy']), 'TaiKhoan', 'layThongTinTaiKhoan()', 'capNhatThongTin(duLieu)', 'Họ tên Nguyễn An; năm sinh 2000')

uc(13, 'trang Dành cho bạn', 'Xem gợi ý cá nhân hóa và lý do phù hợp với hồ sơ da.', 'Khách hàng đã đăng nhập và có hồ sơ da hợp lệ.',
   'Danh sách sản phẩm gợi ý và lý do phù hợp được hiển thị.',
   ['A Chọn hồ sơ da hoặc nhóm nhu cầu cần xem.', 'S Đọc hồ sơ da và phiên tư vấn tạm thời nếu có.', 'S Xếp hạng sản phẩm phù hợp và tạo lý do gợi ý.', 'S Hiển thị sản phẩm theo các bước chăm sóc.', 'A Nhấn Vì sao phù hợp ở một sản phẩm.', 'S Hiển thị giải thích theo loại da, vấn đề da và thành phần.'],
   [(2, 'Có phiên tư vấn tạm thời', 'Dùng thông tin của phiên để điều chỉnh gợi ý hiện tại.', 3, 'Check-in da nhạy cảm trong phiên'), (3, 'Chưa có đủ sản phẩm phù hợp', 'Hiển thị trạng thái chưa đủ gợi ý; cho phép điều chỉnh nhu cầu.', 1, 'Bộ tiêu chí không có sản phẩm phù hợp')],
   (3, 'Không tạo được gợi ý', 'Thông báo chưa thể tải gợi ý và cho phép thử lại.', 1),
   ('catalog', ['Hồ sơ da', 'Vấn đề da', 'Ngân sách', 'Sản phẩm gợi ý', 'Vì sao phù hợp'], ['Xem lý do', 'Khám phá thêm']), 'GoiY', 'goiYTheoHoSo(hoSoDa)', None, 'Hồ sơ da dầu; cần dưỡng ẩm')

uc(14, 'giao diện Routine theo bước', 'Chọn sản phẩm theo chu trình sáng và tối, xem lựa chọn thay thế và thêm vào giỏ.',
   'Khách hàng đã đăng nhập; có kết quả gợi ý theo hồ sơ da.', 'Lựa chọn chu trình được hiển thị; sản phẩm được thêm vào giỏ nếu khách xác nhận.',
   ['A Chọn chu trình buổi sáng hoặc buổi tối.', 'S Hiển thị thứ tự các bước và sản phẩm gợi ý cho từng bước.', 'A Chọn sản phẩm thay thế ở bước cần đổi.', 'S Cập nhật lựa chọn, tổng giá và lưu ý thành phần.', 'A Nhấn Thêm toàn bộ chu trình vào giỏ.', 'S Kiểm tra khả dụng và thêm các sản phẩm hợp lệ vào giỏ.'],
   [(2, 'Chưa đủ sản phẩm cho một bước', 'Hiển thị bước còn thiếu và cho phép xem các bước còn lại.', 3, 'Bước chống nắng chưa có sản phẩm phù hợp'), (4, 'Có cặp thành phần cần lưu ý', 'Hiển thị lưu ý và hướng dẫn tách buổi sử dụng.', 5, 'Hai sản phẩm có hoạt chất cần tách buổi')],
   (6, 'Không thêm được sản phẩm vào giỏ', 'Thông báo sản phẩm không thêm được; yêu cầu kiểm tra lại giỏ trước khi thử tiếp.', 3),
   ('routine', ['Buổi sáng', 'Buổi tối', 'Làm sạch', 'Dưỡng chất', 'Dưỡng ẩm', 'Chống nắng'], ['Đổi sản phẩm', 'Thêm vào giỏ']), 'GoiY', 'layRoutine(hoSoDa,buoi)', 'themChuTrinhVaoGio(luaChon)', 'Chọn chu trình sáng; các sản phẩm còn hàng')

uc(15, 'trang Sản phẩm yêu thích', 'Lưu hoặc bỏ lưu sản phẩm yêu thích của tài khoản.', 'Khách hàng đã đăng nhập.',
   'Danh sách yêu thích của đúng tài khoản được cập nhật.',
   ['A Nhấn biểu tượng Yêu thích tại một sản phẩm.', 'S Kiểm tra mã sản phẩm và tài khoản hiện tại.', 'S Thêm hoặc bỏ sản phẩm khỏi danh sách yêu thích.', 'S Cập nhật biểu tượng và thông báo kết quả.', 'A Chọn một sản phẩm đã lưu để xem chi tiết.'],
   [(3, 'Sản phẩm đã được yêu thích', 'Bỏ sản phẩm khỏi danh sách và cập nhật biểu tượng.', 4, 'Mã sản phẩm đã nằm trong danh sách'), (5, 'Danh sách chưa có sản phẩm', 'Hiển thị danh sách yêu thích trống và liên kết khám phá sản phẩm.', None, 'Tài khoản chưa có sản phẩm yêu thích')],
   (3, 'Không lưu được thay đổi', 'Thông báo thao tác thất bại; giữ trạng thái trước thao tác.', 1),
   ('catalog', ['Sản phẩm đã lưu', 'Tên sản phẩm', 'Giá bán', 'Yêu thích'], ['Bỏ yêu thích', 'Xem chi tiết']), 'YeuThich', 'layDanhSachYeuThich(taiKhoan)', 'doiTrangThaiYeuThich(maSP)', 'Sản phẩm đang hiển thị, chưa được lưu')

uc(16, 'trang Giỏ hàng', 'Cập nhật giỏ hàng và xem cảnh báo xung đột thành phần.', 'Giỏ hàng trong phiên có ít nhất một sản phẩm.',
   'Giỏ hàng và tổng tiền được cập nhật; cảnh báo không khóa thao tác mua hàng.',
   ['A Đổi số lượng hoặc xóa một sản phẩm trong giỏ.', 'S Kiểm tra mã sản phẩm, số lượng và tồn kho.', 'S Cập nhật giỏ, giá hiệu lực và tổng tiền.', 'S Phân tích các cặp hoạt chất và bước chăm sóc còn thiếu.', 'S Hiển thị giỏ mới, cảnh báo và gợi ý nếu có.', 'A Chọn sản phẩm và nhấn Thanh toán.'],
   [(2, 'Số lượng vượt tồn kho', 'Thông báo giới hạn tồn kho; yêu cầu điều chỉnh số lượng.', 1, 'Chọn 5 trong khi tồn kho còn 2'), (4, 'Không có xung đột hoặc phân tích không khả dụng', 'Không hiển thị khối cảnh báo; giỏ hàng vẫn sử dụng được.', 5, 'Giỏ có một sản phẩm')],
   (3, 'Lỗi cập nhật giỏ hàng', 'Thông báo cập nhật thất bại và yêu cầu tải lại giỏ để kiểm tra.', 1),
   ('table', ['Sản phẩm', 'Đơn giá', 'Số lượng', 'Thành tiền', 'Lưu ý thành phần'], ['Cập nhật', 'Xóa', 'Thanh toán']), 'GioHang', 'layGioHang()', 'capNhatGioHang(maSP,soLuong)', 'Tăng số lượng từ 1 lên 2; tồn kho còn 5')

uc(17, 'trang Thanh toán', 'Tạo đơn hàng từ sản phẩm đã chọn, thông tin giao hàng và phương thức thanh toán.',
   'Khách hàng đã đăng nhập bằng tài khoản khách hàng; đã chọn sản phẩm còn hàng từ giỏ.',
   'Đơn hợp lệ được tạo; tồn kho và giỏ được cập nhật; trạng thái thanh toán phản ánh phương thức đã chọn.',
   ['A Nhập hoặc chọn địa chỉ nhận hàng, mã giảm giá và điểm muốn dùng nếu có.', 'S Tính tạm tính, giảm giá, phí vận chuyển và tổng tiền.', 'A Chọn phương thức thanh toán và nhấn Đặt hàng.', 'S Kiểm tra lại thông tin nhận hàng, giá, ưu đãi và tồn kho.', 'S Tạo đơn, cập nhật tồn kho và bỏ sản phẩm đã đặt khỏi giỏ.', 'S Hiển thị mã đơn; với thanh toán trực tuyến, hiển thị hoặc chuyển đến bước thanh toán tương ứng.'],
   [(4, 'Thiếu thông tin nhận hàng hoặc ưu đãi không hợp lệ', 'Hiển thị lỗi tương ứng và tính lại tổng tiền khi điều chỉnh ưu đãi.', 1, 'Bỏ trống số điện thoại; voucher hết hạn'), (4, 'Giá hoặc tồn kho thay đổi', 'Thông báo thay đổi và yêu cầu khách kiểm tra lại trước khi đặt.', 1, 'Tồn kho giảm về 0 hoặc giá Flash Sale thay đổi')],
   (5, 'Không hoàn tất được việc tạo đơn', 'Thông báo lỗi; yêu cầu kiểm tra lịch sử đơn trước khi đặt lại để tránh tạo trùng.', 1),
   ('form', ['Người nhận', 'Số điện thoại', 'Địa chỉ', 'Voucher', 'Điểm thưởng', 'Phương thức thanh toán'], ['Áp dụng', 'Đặt hàng']), 'DonHang', 'kiemTraGiaVaTon(gioHang)', 'taoDonHang(thongTin)', 'Địa chỉ hợp lệ; 2 sản phẩm còn hàng; thanh toán COD')

uc(18, 'trang Đơn hàng của tôi', 'Xem, theo dõi, hủy, mua lại hoặc thanh toán lại đơn thuộc tài khoản.',
   'Khách hàng đã đăng nhập; danh sách đơn của tài khoản đã được hiển thị.', 'Chi tiết đơn được hiển thị; thao tác hợp lệ được cập nhật đúng đơn của khách.',
   ['A Chọn đơn hàng cần xem.', 'S Kiểm tra quyền sở hữu và lấy chi tiết đơn.', 'S Hiển thị sản phẩm, tổng tiền, trạng thái đơn và thanh toán.', 'A Chọn Hủy đơn, nhập lý do và xác nhận.', 'S Kiểm tra trạng thái còn cho phép hủy.', 'S Hủy đơn, hoàn tồn kho theo quy trình và cập nhật giao diện.'],
   [(5, 'Đơn đang giao, hoàn thành hoặc đã hủy', 'Từ chối hủy và giữ nguyên trạng thái.', 3, 'Đơn ở trạng thái Đang giao'), (4, 'Khách chọn Mua lại hoặc Thanh toán lại', 'Chuyển sang giỏ hàng hoặc bước thanh toán nếu đơn còn đáp ứng điều kiện.', None, 'Đơn cũ hợp lệ để mua lại')],
   (6, 'Lỗi xử lý yêu cầu hủy', 'Thông báo lỗi; tải lại chi tiết đơn để kiểm tra trạng thái trước khi thử lại.', 1),
   ('table', ['Mã đơn', 'Ngày đặt', 'Tổng tiền', 'Trạng thái', 'Lý do hủy'], ['Xem chi tiết', 'Hủy đơn', 'Mua lại']), 'DonHang', 'layDonCuaKhach(maDon)', 'huyDonHang(maDon,lyDo)', 'Đơn Chờ xử lý; lý do đổi nhu cầu')

uc(19, 'biểu mẫu Đánh giá sản phẩm', 'Gửi đánh giá và ảnh cho sản phẩm đã mua trong đơn hoàn thành.',
   'Khách hàng đã đăng nhập; đã mua sản phẩm trong đơn Hoàn thành và chưa đánh giá lần mua đó.', 'Đánh giá được lưu, hiển thị và ghi nhận thưởng theo quy định.',
   ['A Chọn số sao, nhập nội dung và chọn ảnh nếu có.', 'A Nhấn Gửi đánh giá.', 'S Kiểm tra số sao, nội dung, ảnh và điều kiện của lần mua.', 'S Lưu đánh giá và ghi nhận thưởng nếu đủ điều kiện.', 'S Hiển thị đánh giá vừa gửi và thông báo kết quả.'],
   [(3, 'Chưa chọn số sao hoặc nội dung không hợp lệ', 'Hiển thị lỗi và giữ nội dung đã nhập.', 1, 'Số sao chưa chọn'), (3, 'Ảnh đính kèm không hợp lệ', 'Yêu cầu chọn lại ảnh phù hợp; không lưu đánh giá lỗi.', 1, 'Tệp không phải ảnh')],
   (4, 'Không lưu được đánh giá', 'Thông báo gửi đánh giá thất bại; cho phép thử lại.', 1),
   ('form', ['Số sao', 'Nội dung đánh giá', 'Ảnh đính kèm'], ['Chọn ảnh', 'Gửi đánh giá']), 'DanhGia', 'kiemTraLanMua(maSP)', 'luuDanhGia(noiDung)', '5 sao; nội dung Sản phẩm dùng phù hợp')

uc(20, 'tab Hỏi đáp của sản phẩm', 'Gửi câu hỏi về sản phẩm cho cửa hàng.', 'Khách hàng đã đăng nhập; sản phẩm đang được hiển thị.',
   'Câu hỏi được lưu; nhân viên có thể xem và trả lời.',
   ['A Nhập câu hỏi về sản phẩm.', 'A Nhấn Gửi câu hỏi.', 'S Kiểm tra nội dung và mã sản phẩm.', 'S Lưu câu hỏi gắn với tài khoản và sản phẩm.', 'S Hiển thị câu hỏi và thông báo tiếp nhận.'],
   [(3, 'Nội dung trống', 'Yêu cầu nhập câu hỏi trước khi gửi.', 1, 'Nội dung rỗng'), (1, 'Khách chỉ xem câu trả lời có sẵn', 'Hiển thị nội dung hỏi đáp đã công bố; không tạo câu hỏi mới.', None, 'Chọn câu hỏi đã có trả lời')],
   (4, 'Không lưu được câu hỏi', 'Thông báo lỗi gửi câu hỏi và giữ nội dung trên giao diện.', 1),
   ('form', ['Sản phẩm đang hỏi', 'Nội dung câu hỏi', 'Câu trả lời của cửa hàng'], ['Gửi câu hỏi']), 'HoiDap', 'layHoiDap(maSP)', 'luuCauHoi(noiDung)', 'Sản phẩm này có phù hợp da dầu không?')

uc(21, 'phòng livestream đang phát', 'Bình luận, thả cảm xúc, nhận voucher và thêm sản phẩm từ live vào giỏ.',
   'Khách hàng đã đăng nhập; phiên đang phát và có sản phẩm được giới thiệu.', 'Tương tác hợp lệ được ghi nhận; sản phẩm hoặc voucher được lưu theo thao tác.',
   ['A Chọn sản phẩm đang ghim và số lượng muốn mua.', 'S Kiểm tra ưu đãi của phiên, hạn mức và tồn kho.', 'A Nhấn Thêm vào giỏ.', 'S Thêm sản phẩm với giá live còn hiệu lực vào giỏ.', 'S Thông báo kết quả và cập nhật số lượng trong giỏ.'],
   [(1, 'Khách nhận voucher đang phát', 'Kiểm tra hiệu lực và hạn mức; lưu voucher khi đủ điều kiện.', None, 'Voucher live còn lượt nhận'), (2, 'Phiên kết thúc hoặc vượt hạn mức mua', 'Từ chối ưu đãi không còn hợp lệ và cập nhật thông tin phiên.', None, 'Mua 3 khi hạn mức của phiên là 2')],
   (4, 'Không thêm được sản phẩm vào giỏ', 'Thông báo lỗi; cho phép khách kiểm tra giỏ và thử lại.', 1),
   ('live', ['Video livestream', 'Sản phẩm đang ghim', 'Ưu đãi', 'Bình luận', 'Voucher'], ['Gửi bình luận', 'Thêm vào giỏ', 'Nhận voucher']), 'Livestream', 'kiemTraUuDai(maPhien,maSP)', 'themSanPhamLiveVaoGio()', 'Một sản phẩm ưu đãi còn hàng; số lượng 1')

uc(22, 'trang Phần thưởng', 'Điểm danh, nhận thưởng theo thời gian xem và tra cứu lịch sử điểm.',
   'Khách hàng đã đăng nhập; dữ liệu xem video trong ngày đã được ghi nhận.', 'Phần thưởng đủ điều kiện được cộng một lần và xuất hiện trong lịch sử.',
   ['A Nhấn Điểm danh.', 'S Kiểm tra thời gian xem tối thiểu, trạng thái nhận thưởng và giới hạn ngày.', 'S Cộng xu theo chuỗi điểm danh và ghi lịch sử.', 'S Hiển thị số xu, điểm thành viên và kết quả nhận thưởng.', 'A Chọn Xem lịch sử điểm thưởng.', 'S Hiển thị các lần nhận hoặc sử dụng điểm của tài khoản.'],
   [(2, 'Chưa xem đủ 1 phút trong ngày', 'Thông báo chưa đủ điều kiện và hướng dẫn xem video.', None, 'Thời gian xem 30 giây'), (2, 'Đã điểm danh trong ngày', 'Thông báo đã điểm danh; không cộng xu lần nữa.', 4, 'Nhấn Điểm danh lần hai trong ngày')],
   (3, 'Không ghi nhận được phần thưởng', 'Thông báo lỗi; tải lại số dư và lịch sử trước khi cho thử lại.', 1),
   ('dashboard', ['Xu hiện có', 'Điểm thành viên', 'Chuỗi điểm danh', 'Mốc xem video', 'Lịch sử thưởng'], ['Điểm danh', 'Nhận thưởng', 'Xem lịch sử']), 'DiemThuong', 'kiemTraDieuKienThuong()', 'ghiNhanThuong()', 'Đã xem 90 giây; chưa điểm danh hôm nay')

uc(23, 'hộp thoại Đánh giá trải nghiệm', 'Gửi đánh giá tính năng theo thang điểm và góp ý tự do.',
   'Khách hàng đã đăng nhập; vừa sử dụng tính năng có mẫu khảo sát phù hợp.', 'Câu trả lời được lưu gắn với lượt trải nghiệm và phiên bản khảo sát.',
   ['A Chọn mức đồng ý cho từng câu hỏi.', 'A Nhập góp ý nếu có và nhấn Gửi đánh giá.', 'S Kiểm tra câu trả lời, độ dài góp ý và lượt trải nghiệm.', 'S Lưu đánh giá của lượt trải nghiệm.', 'S Hiển thị lời cảm ơn và cho phép đóng khảo sát.'],
   [(3, 'Còn câu hỏi chưa được trả lời', 'Yêu cầu trả lời đủ các câu bắt buộc.', 1, 'Bỏ trống một câu hỏi'), (2, 'Khách chọn Bỏ qua', 'Đóng khảo sát; không tạo bản đánh giá.', None, 'Nhấn Bỏ qua')],
   (4, 'Không lưu được đánh giá', 'Hiển thị lỗi gửi và giữ câu trả lời để thử lại.', 2),
   ('form', ['Câu hỏi 1 - mức 1 đến 5', 'Câu hỏi 2 - mức 1 đến 5', 'Góp ý thêm'], ['Bỏ qua', 'Gửi đánh giá']), 'PhanHoiTinhNang', 'layMauKhaoSat(luotTraiNghiem)', 'luuDanhGiaTinhNang(cauTraLoi)', 'Trả lời đầy đủ mức 4; góp ý dưới 1000 ký tự')

uc(24, 'khung Chat hỗ trợ', 'Trao đổi tin nhắn với nhân viên và xem lịch sử hỗ trợ.', 'Khách hàng đã đăng nhập.',
   'Tin nhắn được lưu vào hội thoại của khách và hiển thị cho các bên.',
   ['A Nhập nội dung cần hỗ trợ và nhấn Gửi.', 'S Kiểm tra nội dung tin nhắn và tài khoản hiện tại.', 'S Lưu tin nhắn vào đúng hội thoại.', 'S Hiển thị tin nhắn đã gửi và cập nhật hội thoại phía nhân viên.', 'A Xem phản hồi hoặc gửi tiếp tin nhắn.'],
   [(2, 'Tin nhắn trống', 'Không gửi tin nhắn và yêu cầu nhập nội dung.', 1, 'Nội dung chỉ có khoảng trắng'), (5, 'Chưa có phản hồi mới', 'Giữ hội thoại hiện tại và tiếp tục cập nhật khi có phản hồi.', None, 'Nhân viên chưa trả lời')],
   (3, 'Không gửi được tin nhắn', 'Hiển thị trạng thái gửi thất bại; giữ nội dung để khách gửi lại.', 1),
   ('chat', ['Lịch sử hội thoại', 'Tin nhắn của khách', 'Phản hồi nhân viên', 'Nội dung cần hỗ trợ'], ['Gửi']), 'HoiThoai', 'layHoiThoaiCuaKhach()', 'luuTinNhan(noiDung)', 'Tôi cần hỗ trợ kiểm tra đơn hàng')

uc(25, 'khung chat AI Syna', 'Tư vấn da, sản phẩm và hỗ trợ mua hàng qua hội thoại.', 'Khách hàng đã đăng nhập; khung chat AI đang được bật.',
   'Câu trả lời được hiển thị và hội thoại được lưu; đơn hàng chỉ được tạo sau xác nhận và OTP hợp lệ.',
   ['A Nhập câu hỏi hoặc yêu cầu và nhấn Gửi.', 'S Kiểm tra độ dài, giới hạn gửi và phân loại ý định.', 'S Truy xuất dữ liệu cần thiết và xử lý yêu cầu trong phạm vi được phép.', 'S Hiển thị câu trả lời theo từng đoạn cùng thẻ sản phẩm nếu có.', 'A Chọn thẻ sản phẩm hoặc gửi câu hỏi tiếp theo.', 'S Cập nhật lịch sử hội thoại.'],
   [(3, 'Yêu cầu mua hàng', 'Tạo bản nháp để khách xem; chỉ tạo đơn sau khi khách xác nhận và nhập OTP hợp lệ.', None, 'Mua 1 sản phẩm; xác nhận bản nháp; OTP hợp lệ'), (2, 'Tin nhắn trống hoặc dài hơn 2000 ký tự', 'Yêu cầu nội dung từ 1 đến 2000 ký tự.', 1, 'Tin nhắn 2001 ký tự')],
   (3, 'Các đường trả lời đều lỗi', 'Thông báo AI chưa phản hồi được và cho phép thử lại.', 1),
   ('chat', ['Hội thoại với Syna', 'Câu trả lời', 'Thẻ sản phẩm', 'Nội dung tin nhắn', 'Mã OTP khi đặt hàng'], ['Gửi', 'Hội thoại mới']), 'HoiThoaiAI', 'truyXuatDuLieu(cauHoi)', 'luuHoiThoai(tinNhan,traLoi)', 'Gợi ý sữa rửa mặt cho da dầu')

uc(26, 'dashboard nhân viên', 'Xem công việc chờ xử lý và số liệu hoạt động theo khoảng ngày.', 'Nhân viên đã đăng nhập bằng tài khoản đang hoạt động.',
   'Số liệu trong phạm vi quyền nhân viên được hiển thị.',
   ['A Chọn khoảng ngày và nhấn Xem.', 'S Kiểm tra khoảng ngày và quyền xem dữ liệu.', 'S Tổng hợp đơn chờ, chat, đánh giá và hỏi đáp cần xử lý.', 'S Hiển thị số liệu và danh sách công việc.', 'A Chọn một công việc.', 'S Mở giao diện xử lý tương ứng.'],
   [(2, 'Khoảng ngày không hợp lệ', 'Thông báo lỗi khoảng ngày; giữ bộ lọc để sửa.', 1, 'Ngày bắt đầu sau ngày kết thúc'), (3, 'Không có công việc chờ', 'Hiển thị số lượng 0 và trạng thái danh sách trống.', 5, 'Không có đơn hoặc tin chờ xử lý')],
   (3, 'Không tổng hợp được dữ liệu', 'Thông báo chưa tải được dashboard và cho phép tải lại.', 1),
   ('dashboard', ['Từ ngày', 'Đến ngày', 'Đơn chờ xử lý', 'Chat chờ trả lời', 'Đánh giá', 'Hỏi đáp'], ['Xem', 'Mở công việc']), 'CongViec', 'tongHopCongViec(khoangNgay)', None, 'Khoảng ngày 01/11/2026 đến 07/11/2026')

uc(27, 'giao diện làm việc của nhân viên', 'Xem trung tâm thông báo và mở nội dung liên quan.', 'Nhân viên đã đăng nhập.',
   'Thông báo được hiển thị; trạng thái đã xem được ghi nhận theo cơ chế của hệ thống.',
   ['A Nhấn biểu tượng Thông báo.', 'S Đọc danh sách và số lượng thông báo chưa xem.', 'S Hiển thị thông báo theo nhóm nghiệp vụ.', 'A Chọn một thông báo.', 'S Ghi nhận đã xem và mở nội dung liên quan.'],
   [(2, 'Không có thông báo', 'Hiển thị trạng thái chưa có thông báo.', None, 'Danh sách thông báo trống'), (5, 'Nội dung liên quan không còn khả dụng', 'Thông báo nội dung không còn tồn tại và giữ danh sách thông báo.', 3, 'Thông báo trỏ đến nội dung đã xóa')],
   (2, 'Không tải được thông báo', 'Hiển thị lỗi tải và cho phép thử lại.', 1),
   ('table', ['Thông báo', 'Nội dung', 'Thời gian', 'Đã xem'], ['Xem thông báo']), 'ThongBao', 'layThongBao()', 'danhDauDaXem(maTB)', 'Chọn một thông báo đơn hàng mới')

uc(28, 'trang Quản lý đơn hàng', 'Xem và cập nhật trạng thái đơn theo tiến trình xử lý.',
   'Nhân viên đã đăng nhập và có quyền quản lý đơn hàng; đơn cần xử lý tồn tại.',
   'Trạng thái đơn hợp lệ được cập nhật; các tác động tồn kho và điểm được xử lý theo nghiệp vụ.',
   ['A Chọn đơn cần xử lý trong danh sách.', 'S Hiển thị chi tiết đơn và các trạng thái có thể chuyển.', 'A Chọn trạng thái mới và nhấn Cập nhật.', 'S Kiểm tra trạng thái hiện tại, thanh toán và điều kiện chuyển.', 'S Cập nhật trạng thái và các dữ liệu liên quan.', 'S Thông báo kết quả, làm mới chi tiết đơn.'],
   [(4, 'Đơn trực tuyến chưa đối soát thanh toán', 'Từ chối xử lý giao hàng; giữ nguyên trạng thái.', 2, 'Đơn QR đang chờ thanh toán'), (3, 'Nhân viên chọn hủy đơn', 'Yêu cầu lý do hủy; kiểm tra điều kiện và hoàn tồn kho khi hủy hợp lệ.', 4, 'Lý do khách yêu cầu hủy')],
   (5, 'Không cập nhật được đơn', 'Thông báo lỗi và tải lại trạng thái trước khi thử tiếp.', 1),
   ('table', ['Mã đơn', 'Khách hàng', 'Tổng tiền', 'Thanh toán', 'Trạng thái', 'Lý do hủy'], ['Xem chi tiết', 'Cập nhật']), 'DonHang', 'layChiTietDon(maDon)', 'capNhatTrangThai(maDon,trangThai)', 'Đơn COD Chờ xử lý chuyển sang Đã xác nhận')

uc(29, 'trang Quản lý sản phẩm', 'Thêm, sửa, xóa hoặc thay đổi trạng thái hiển thị sản phẩm.',
   'Nhân viên đã đăng nhập và được cấp quyền quản lý sản phẩm.', 'Dữ liệu sản phẩm hợp lệ được lưu và xuất hiện đúng trạng thái.',
   ['A Nhấn Thêm sản phẩm.', 'S Hiển thị biểu mẫu sản phẩm.', 'A Nhập mã, tên, danh mục, thương hiệu, giá, mô tả và ảnh; nhấn Lưu.', 'S Kiểm tra trường bắt buộc, giá và dữ liệu trùng.', 'S Lưu sản phẩm.', 'S Thông báo thành công và cập nhật danh sách.'],
   [(4, 'Thiếu mã, tên hoặc giá không dương', 'Thông báo lỗi tại trường tương ứng; chưa lưu.', 3, 'Giá bán 0; tên rỗng'), (1, 'Nhân viên chọn sửa, xóa hoặc ẩn hiện sản phẩm', 'Hiển thị thông tin hoặc xác nhận phù hợp; kiểm tra quyền và lưu thao tác hợp lệ.', None, 'Chọn Ẩn ở một sản phẩm đang hiển thị')],
   (5, 'Không lưu được sản phẩm', 'Thông báo lỗi và giữ dữ liệu nhập để thử lại.', 3),
   ('form', ['Mã sản phẩm', 'Tên sản phẩm', 'Danh mục', 'Thương hiệu', 'Giá bán', 'Ảnh'], ['Thêm', 'Lưu', 'Hủy']), 'SanPham', 'kiemTraTrung(maSP,tenSP)', 'luuSanPham(duLieu)', 'Mã mới; tên mới; giá bán 150000')

uc(30, 'trang Quản lý đánh giá', 'Xem đánh giá và trả lời nội dung của khách hàng.',
   'Nhân viên đã đăng nhập; có đánh giá cần phản hồi.', 'Phản hồi được lưu và hiển thị dưới đánh giá của khách.',
   ['A Chọn đánh giá cần phản hồi.', 'S Hiển thị nội dung đánh giá và ô phản hồi.', 'A Nhập phản hồi và nhấn Gửi.', 'S Kiểm tra nội dung phản hồi.', 'S Lưu phản hồi của cửa hàng.', 'S Thông báo kết quả và hiển thị nội dung vừa lưu.'],
   [(4, 'Nội dung phản hồi vượt 1000 từ', 'Thông báo giới hạn; yêu cầu rút gọn nội dung.', 3, 'Nội dung 1001 từ'), (1, 'Nhân viên lọc đánh giá', 'Hiển thị danh sách theo số sao hoặc trạng thái phản hồi.', 1, 'Lọc đánh giá chưa phản hồi')],
   (5, 'Không lưu được phản hồi', 'Thông báo lỗi; giữ nội dung để nhân viên thử lại.', 3),
   ('feedback', ['Sản phẩm', 'Khách hàng', 'Số sao', 'Nội dung đánh giá', 'Phản hồi cửa hàng'], ['Gửi phản hồi', 'Hủy']), 'DanhGia', 'layDanhGia(maDG)', 'luuPhanHoiDanhGia(noiDung)', 'Cảm ơn bạn đã chia sẻ trải nghiệm')

uc(31, 'trang Quản lý hỏi đáp sản phẩm', 'Trả lời câu hỏi và ẩn nội dung không phù hợp theo quyền.',
   'Nhân viên đã đăng nhập; có câu hỏi sản phẩm cần xử lý.', 'Câu trả lời hoặc trạng thái hiển thị của câu hỏi được cập nhật.',
   ['A Chọn câu hỏi cần trả lời.', 'S Hiển thị câu hỏi, sản phẩm và biểu mẫu trả lời.', 'A Nhập nội dung trả lời và nhấn Gửi.', 'S Kiểm tra câu hỏi và nội dung trả lời.', 'S Lưu câu trả lời.', 'S Thông báo thành công và cập nhật hỏi đáp.'],
   [(4, 'Nội dung trả lời chưa hợp lệ', 'Thông báo lỗi và giữ nội dung đang nhập.', 3, 'Nội dung trả lời rỗng'), (1, 'Nhân viên chọn Ẩn câu hỏi', 'Kiểm tra quyền và cập nhật trạng thái ẩn.', None, 'Câu hỏi có nội dung không phù hợp')],
   (5, 'Không lưu được câu trả lời', 'Thông báo lỗi và cho phép thử lại.', 3),
   ('feedback', ['Sản phẩm', 'Khách hàng', 'Câu hỏi', 'Câu trả lời', 'Trạng thái hiển thị'], ['Gửi trả lời', 'Ẩn câu hỏi']), 'HoiDap', 'layCauHoi(maCH)', 'luuTraLoi(noiDung)', 'Sản phẩm phù hợp da dầu theo hướng dẫn sử dụng')

uc(32, 'trang Quản lý chat khách hàng', 'Đọc hội thoại và gửi tin nhắn hỗ trợ khách.', 'Nhân viên đã đăng nhập; có hội thoại khách hàng.',
   'Tin nhắn phản hồi được lưu đúng hội thoại và hiển thị cho khách.',
   ['A Chọn một hội thoại trong danh sách.', 'S Hiển thị lịch sử tin nhắn của hội thoại.', 'A Nhập nội dung trả lời và nhấn Gửi.', 'S Kiểm tra nội dung và hội thoại đích.', 'S Lưu tin nhắn phản hồi.', 'S Cập nhật hội thoại và thông báo kết quả.'],
   [(4, 'Tin nhắn trống', 'Không gửi; yêu cầu nhập nội dung.', 3, 'Nội dung chỉ có khoảng trắng'), (1, 'Nhân viên chỉ xem lịch sử', 'Hiển thị tin nhắn; không tạo phản hồi mới.', None, 'Chọn hội thoại và không gửi tin')],
   (5, 'Không gửi được phản hồi', 'Thông báo lỗi; giữ nội dung chưa gửi để thử lại.', 3),
   ('chat', ['Danh sách khách hàng', 'Lịch sử hội thoại', 'Tin nhắn khách', 'Nội dung trả lời'], ['Gửi phản hồi']), 'HoiThoai', 'layLichSuHoiThoai(maHT)', 'luuPhanHoiChat(noiDung)', 'Chào bạn, cửa hàng sẽ hỗ trợ kiểm tra đơn')

uc(33, 'giao diện điều hành livestream', 'Ghim sản phẩm và quản lý deal trong phiên được phân công.',
   'Nhân viên đã đăng nhập và được phân công điều hành phiên.', 'Danh sách sản phẩm ghim hoặc deal của phiên được cập nhật.',
   ['A Chọn sản phẩm và nhấn Ghim sản phẩm.', 'S Kiểm tra quyền điều hành và sản phẩm thuộc phiên.', 'S Cập nhật sản phẩm đang ghim cho người xem.', 'A Chọn Thêm deal, nhập giá, số lượng, thời gian và nhấn Lưu.', 'S Kiểm tra dữ liệu ưu đãi và lưu deal.', 'S Cập nhật ưu đãi trên trang xem livestream.'],
   [(5, 'Giá, thời gian hoặc số lượng deal không hợp lệ', 'Hiển thị lỗi; chưa lưu deal.', 4, 'Số lượng 0; thời gian kết thúc trước bắt đầu'), (4, 'Nhân viên chọn Xóa deal', 'Kiểm tra quyền và xóa deal đã chọn.', 6, 'Chọn deal đang có trong phiên')],
   (3, 'Không đồng bộ được dữ liệu phiên', 'Thông báo lỗi cập nhật; yêu cầu tải lại trạng thái phiên.', 1),
   ('table', ['Sản phẩm', 'Giá live', 'Số lượng deal', 'Thời gian', 'Đang ghim'], ['Ghim', 'Thêm deal', 'Xóa deal']), 'Livestream', 'laySanPhamTrongPhien(maPhien)', 'capNhatSanPhamLive(duLieu)', 'Sản phẩm thuộc phiên; giá deal hợp lệ; số lượng 10')

uc(34, 'dashboard quản trị', 'Xem số liệu tổng quan và báo cáo doanh thu theo khoảng thời gian.',
   'Quản trị viên đã đăng nhập và có quyền xem báo cáo.', 'Số liệu hoặc tệp báo cáo phù hợp bộ lọc được cung cấp.',
   ['A Chọn khoảng ngày và nhấn Xem báo cáo.', 'S Kiểm tra khoảng ngày và điều kiện thống kê.', 'S Tổng hợp đơn hàng, doanh thu và sản phẩm bán chạy.', 'S Hiển thị bảng và biểu đồ theo bộ lọc.', 'A Nhấn Xuất báo cáo nếu cần.', 'S Tạo tệp báo cáo và gửi về trình duyệt.'],
   [(2, 'Khoảng ngày không hợp lệ', 'Thông báo lỗi; không tạo báo cáo.', 1, 'Ngày bắt đầu sau ngày kết thúc'), (3, 'Không có giao dịch trong khoảng chọn', 'Hiển thị số liệu 0 và trạng thái không có dữ liệu.', 4, 'Khoảng thời gian chưa có đơn hàng')],
   (6, 'Không tạo được tệp báo cáo', 'Thông báo lỗi xuất; giữ kết quả đang xem để thử lại.', 5),
   ('dashboard', ['Từ ngày', 'Đến ngày', 'Tổng đơn', 'Doanh thu', 'Sản phẩm bán chạy'], ['Xem báo cáo', 'Xuất báo cáo']), 'BaoCao', 'tongHopDoanhThu(khoangNgay)', None, 'Báo cáo từ 01/11/2026 đến 07/11/2026')

uc(35, 'trang Quản lý người dùng', 'Thêm, sửa và xóa tài khoản khách hàng hoặc nhân viên theo quyền.',
   'Quản trị viên đã đăng nhập.', 'Thông tin tài khoản hợp lệ được lưu; các ràng buộc quản trị được giữ.',
   ['A Nhấn Thêm người dùng.', 'S Hiển thị biểu mẫu tài khoản.', 'A Nhập họ tên, email, mật khẩu, vai trò nếu cần; nhấn Lưu.', 'S Kiểm tra trường bắt buộc, email trùng và yêu cầu mật khẩu.', 'S Lưu tài khoản và quyền được phép cấp.', 'S Thông báo thành công và làm mới danh sách.'],
   [(4, 'Email đã được sử dụng', 'Thông báo trùng email và yêu cầu đổi email.', 3, 'Email của tài khoản đã tồn tại'), (1, 'Quản trị viên chọn sửa hoặc xóa', 'Hiển thị thông tin hoặc xác nhận; ngăn tự xóa tài khoản quản trị đang dùng.', None, 'Chọn xóa chính tài khoản quản trị hiện tại')],
   (5, 'Không lưu được tài khoản', 'Thông báo lỗi và giữ biểu mẫu để thử lại.', 3),
   ('form', ['Họ tên', 'Email', 'Mật khẩu', 'Vai trò', 'Trạng thái'], ['Thêm', 'Lưu', 'Hủy']), 'TaiKhoan', 'kiemTraEmailVaVaiTro(email)', 'luuNguoiDung(duLieu)', 'Email mới; họ tên hợp lệ; mật khẩu Abcd@1234')

uc(36, 'trang Quản lý danh mục', 'Thêm, sửa và xóa danh mục trong cây phân cấp.', 'Quản trị viên đã đăng nhập.',
   'Danh mục được cập nhật; cấu trúc phân cấp không có vòng lặp.',
   ['A Nhấn Thêm danh mục.', 'S Hiển thị biểu mẫu tên và danh mục cha.', 'A Nhập tên, chọn danh mục cha nếu có và nhấn Lưu.', 'S Kiểm tra tên trùng, danh mục cha và vòng lặp phân cấp.', 'S Lưu danh mục.', 'S Thông báo kết quả và làm mới cây danh mục.'],
   [(4, 'Tên trùng hoặc chọn chính nó làm danh mục cha', 'Thông báo lỗi và yêu cầu chỉnh sửa.', 3, 'Danh mục cha trùng mã danh mục đang sửa'), (1, 'Quản trị viên chọn Xóa danh mục còn ràng buộc', 'Từ chối xóa khi còn danh mục con hoặc sản phẩm.', None, 'Danh mục đang chứa sản phẩm')],
   (5, 'Không lưu được danh mục', 'Thông báo lỗi và giữ dữ liệu trên biểu mẫu.', 3),
   ('form', ['Tên danh mục', 'Danh mục cha', 'Danh sách danh mục'], ['Thêm', 'Lưu', 'Xóa']), 'DanhMuc', 'kiemTraPhanCap(maCha)', 'luuDanhMuc(duLieu)', 'Danh mục mới; danh mục cha hợp lệ')

uc(37, 'trang Quản lý voucher', 'Tạo, sửa và xóa mã giảm giá với điều kiện áp dụng.', 'Quản trị viên đã đăng nhập.',
   'Voucher hợp lệ được lưu và có hiệu lực theo thời gian, trạng thái đã chọn.',
   ['A Nhấn Thêm voucher.', 'S Hiển thị biểu mẫu voucher.', 'A Nhập mã, tên, mức giảm, đơn tối thiểu, số lượng, thời gian và nhấn Lưu.', 'S Kiểm tra mã trùng, mức giảm, số lượng và thời gian.', 'S Lưu voucher.', 'S Thông báo kết quả và cập nhật danh sách.'],
   [(4, 'Mã trùng hoặc phần trăm giảm ngoài 1 đến 100', 'Hiển thị lỗi và không lưu voucher.', 3, 'Mã đã tồn tại; mức giảm 101%'), (1, 'Quản trị viên chọn sửa hoặc xóa voucher', 'Hiển thị biểu mẫu hoặc xác nhận; kiểm tra ràng buộc trước khi lưu.', None, 'Sửa số lượng nhỏ hơn số lượt đã dùng')],
   (5, 'Không lưu được voucher', 'Thông báo lỗi và giữ dữ liệu đã nhập.', 3),
   ('form', ['Mã voucher', 'Tên voucher', 'Loại giảm', 'Giá trị giảm', 'Số lượng', 'Thời gian'], ['Thêm', 'Lưu', 'Hủy']), 'Voucher', 'kiemTraVoucher(ma)', 'luuVoucher(duLieu)', 'Mã VI10 mới; giảm 10%; số lượng 100; thời gian hợp lệ')

uc(38, 'trang Quản lý Flash Sale', 'Tạo, sửa, bật tắt hoặc xóa chương trình Flash Sale.', 'Quản trị viên đã đăng nhập.',
   'Chương trình và sản phẩm ưu đãi được lưu theo thời gian và trạng thái đã chọn.',
   ['A Nhấn Tạo Flash Sale.', 'S Hiển thị biểu mẫu chương trình và chọn sản phẩm.', 'A Nhập tên, thời gian, sản phẩm, giá ưu đãi, số lượng và nhấn Lưu.', 'S Kiểm tra dữ liệu chương trình và từng sản phẩm.', 'S Lưu chương trình cùng các ưu đãi.', 'S Hiển thị chi tiết chương trình vừa lưu.'],
   [(4, 'Giá, số lượng hoặc thời gian không hợp lệ', 'Thông báo lỗi; chưa lưu thay đổi.', 3, 'Giá ưu đãi âm; ngày kết thúc trước ngày bắt đầu'), (1, 'Quản trị viên chọn bật tắt, sửa hoặc xóa', 'Kiểm tra yêu cầu và cập nhật chương trình tương ứng.', None, 'Tắt chương trình đang bật')],
   (5, 'Không lưu được chương trình', 'Thông báo lỗi và yêu cầu kiểm tra dữ liệu trước khi thử lại.', 3),
   ('form', ['Tên chương trình', 'Bắt đầu', 'Kết thúc', 'Sản phẩm', 'Giá ưu đãi', 'Số lượng'], ['Tạo', 'Lưu', 'Bật hoặc tắt']), 'FlashSale', 'kiemTraChuongTrinh(duLieu)', 'luuFlashSale(duLieu)', 'Giá ưu đãi 120000; số lượng 10; thời gian hợp lệ')

uc(39, 'chi tiết đơn hàng trong trang quản trị', 'Xem và in hóa đơn hoặc phiếu giao hàng.', 'Quản trị viên đã đăng nhập; đơn ở trạng thái Đã xác nhận, Đang giao hoặc Hoàn thành.',
   'Bản in hiển thị đúng đơn, mặt hàng, tổng tiền và số tiền thu hộ nếu có.',
   ['A Nhấn In hóa đơn hoặc In phiếu giao hàng.', 'S Kiểm tra đơn và quyền xuất bản in.', 'S Lấy thông tin đơn, người nhận và các dòng sản phẩm.', 'S Hiển thị bản in phù hợp loại chứng từ đã chọn.', 'A Nhấn In và chọn máy in hoặc lưu PDF.', 'S Gửi bản in qua chức năng in của trình duyệt.'],
   [(5, 'Quản trị viên hủy hộp thoại in', 'Đóng hộp thoại; không thay đổi đơn hàng.', None, 'Nhấn Hủy trong hộp thoại in'), (2, 'Trạng thái đơn vừa thay đổi thành Đã hủy', 'Từ chối xuất hóa đơn và thông báo điều kiện không còn phù hợp.', None, 'Đơn bị hủy trước khi xuất bản in')],
   (3, 'Không tải được dữ liệu bản in', 'Thông báo lỗi và cho phép quay lại chi tiết đơn.', 1),
   ('receipt', ['Mã đơn', 'Người nhận', 'Địa chỉ', 'Sản phẩm', 'Tổng tiền', 'Thu hộ'], ['In', 'Quay lại']), 'DonHang', 'layDuLieuBanIn(maDon)', None, 'Đơn COD đã xác nhận; còn số tiền cần thu hộ')

uc(40, 'trang Kiểm duyệt đánh giá', 'Duyệt, ẩn hoặc xóa đánh giá theo quyền quản trị.', 'Quản trị viên đã đăng nhập; có đánh giá cần kiểm duyệt.',
   'Trạng thái hiển thị hoặc sự tồn tại của đánh giá được cập nhật theo thao tác.',
   ['A Chọn đánh giá cần kiểm duyệt.', 'S Hiển thị nội dung, ảnh và trạng thái hiện tại.', 'A Chọn Ẩn đánh giá.', 'S Kiểm tra quyền và đánh giá đích.', 'S Cập nhật trạng thái ẩn.', 'S Thông báo kết quả; nội dung không còn hiển thị công khai.'],
   [(3, 'Quản trị viên chọn Duyệt', 'Đặt đánh giá về trạng thái hiển thị.', 6, 'Đánh giá đang bị ẩn'), (3, 'Quản trị viên chọn Xóa', 'Yêu cầu xác nhận; chỉ xóa khi được xác nhận và hợp lệ.', 6, 'Chọn Xóa rồi xác nhận')],
   (5, 'Không cập nhật được đánh giá', 'Thông báo lỗi và giữ trạng thái dữ liệu chưa thay đổi.', 1),
   ('feedback', ['Khách hàng', 'Sản phẩm', 'Số sao', 'Nội dung', 'Trạng thái'], ['Duyệt', 'Ẩn', 'Xóa']), 'DanhGia', 'layDanhGia(maDG)', 'kiemDuyetDanhGia(maDG,thaoTac)', 'Ẩn một đánh giá đang hiển thị')

uc(41, 'trang Quản lý tag sản phẩm', 'Gắn tag thủ công và duyệt hoặc từ chối nhãn do AI đề xuất.',
   'Quản trị viên đã đăng nhập; sản phẩm hoặc đề xuất tag cần xử lý tồn tại.', 'Nhãn được cập nhật khi được chấp nhận; nhãn nhập tay được ưu tiên.',
   ['A Chọn sản phẩm hoặc đề xuất tag.', 'S Hiển thị nhãn hiện tại, nhãn đề xuất và căn cứ đề xuất.', 'A Chọn Duyệt và xác nhận thao tác.', 'S Kiểm tra đề xuất còn chờ duyệt và quyền xử lý.', 'S Lưu trạng thái duyệt, cập nhật nhãn được phép áp dụng.', 'S Thông báo kết quả và làm mới danh sách.'],
   [(3, 'Quản trị viên chọn Từ chối', 'Ghi nhận từ chối; không áp dụng nhãn đề xuất.', 6, 'Từ chối một đề xuất đang chờ'), (5, 'Sản phẩm đã có nhãn nhập tay', 'Giữ ưu tiên nhãn nhập tay; không ghi đè bằng nhãn AI.', 6, 'Nhãn thủ công khác với nhãn AI')],
   (5, 'Không lưu được kết quả duyệt', 'Thông báo lỗi; tải lại trạng thái đề xuất trước khi thử tiếp.', 1),
   ('table', ['Sản phẩm', 'Nhãn hiện tại', 'Nhãn AI đề xuất', 'Căn cứ', 'Trạng thái'], ['Duyệt', 'Từ chối', 'Gắn tag']), 'TagSanPham', 'layDeXuatTag(maSP)', 'luuKetQuaDuyet(maDeXuat)', 'Đề xuất chờ duyệt; không có nhãn thủ công xung đột')

uc(42, 'trang Quản lý livestream', 'Tạo, sửa, xóa và điều hành trạng thái phiên livestream.', 'Quản trị viên đã đăng nhập.',
   'Phiên và trạng thái phát được lưu; thay đổi hợp lệ được phản ánh cho người xem.',
   ['A Nhấn Tạo phiên livestream.', 'S Hiển thị biểu mẫu tiêu đề, lịch phát và ảnh bìa.', 'A Nhập thông tin và nhấn Lưu.', 'S Kiểm tra dữ liệu và tạo phiên đã lên lịch.', 'A Chọn Sẵn sàng rồi Bắt đầu phát khi đến lịch.', 'S Kiểm tra chuyển trạng thái và cập nhật phiên cho người xem.'],
   [(1, 'Quản trị viên chọn sửa hoặc xóa phiên chưa phát', 'Kiểm tra điều kiện và cập nhật phiên.', None, 'Sửa lịch của phiên đã lên lịch'), (5, 'Quản trị viên kết thúc phiên hoặc phát voucher', 'Xử lý kết thúc hoặc kiểm tra voucher trước khi phát.', 6, 'Kết thúc phiên đang phát')],
   (6, 'Không cập nhật được trạng thái phiên', 'Thông báo lỗi; tải lại trạng thái thực tế để xử lý tiếp.', 1),
   ('form', ['Tiêu đề phiên', 'Lịch phát', 'Ảnh bìa', 'Trạng thái', 'Voucher'], ['Tạo phiên', 'Lưu', 'Bắt đầu phát']), 'Livestream', 'layPhien(maPhien)', 'luuPhienVaTrangThai(duLieu)', 'Tiêu đề hợp lệ; lịch phát trong tương lai')

uc(43, 'trang Quản lý chương trình thưởng', 'Thiết lập và bật tắt chiến dịch thưởng xem video.', 'Quản trị viên đã đăng nhập.',
   'Chiến dịch thưởng được lưu; người xem chỉ nhận thưởng theo điều kiện có hiệu lực.',
   ['A Chọn Tạo chiến dịch thưởng.', 'S Hiển thị biểu mẫu chiến dịch.', 'A Chọn video, thời gian, số xu, voucher nếu có và nhấn Lưu.', 'S Kiểm tra dữ liệu và điều kiện phần thưởng.', 'S Lưu chiến dịch.', 'S Thông báo kết quả và hiển thị trạng thái chiến dịch.'],
   [(4, 'Thời gian hoặc phần thưởng không hợp lệ', 'Thông báo lỗi; chưa lưu chiến dịch.', 3, 'Ngày kết thúc trước bắt đầu; số xu âm'), (1, 'Quản trị viên chọn Bật hoặc Tắt', 'Cập nhật trạng thái chiến dịch sau khi kiểm tra quyền.', 6, 'Tắt chiến dịch đang bật')],
   (5, 'Không lưu được chiến dịch', 'Thông báo lỗi và giữ thông tin nhập để thử lại.', 3),
   ('form', ['Tên chiến dịch', 'Video', 'Thời gian', 'Số xu thưởng', 'Voucher', 'Trạng thái'], ['Tạo', 'Lưu', 'Bật hoặc tắt']), 'ChienDichThuong', 'kiemTraDieuKienChienDich()', 'luuChienDichThuong(duLieu)', 'Video đã xuất bản; số xu 10; thời gian hợp lệ')

uc(44, 'giao diện Syna AutoStudio', 'Tạo chiến dịch video, duyệt kịch bản, xuất bản hoặc hủy chiến dịch.',
   'Quản trị viên đã đăng nhập; sản phẩm đã có thông tin cần thiết để tạo video.', 'Công việc được tạo và theo dõi; video chỉ xuất bản theo thao tác được phép.',
   ['A Nhập lệnh tạo video hoặc chọn sản phẩm, cấu hình chiến dịch.', 'S Hiển thị bản xem trước sản phẩm, nền tảng và lịch.', 'A Nhấn Xác nhận chạy.', 'S Kiểm tra cấu hình, tạo công việc và sinh kịch bản ở chế độ duyệt đã chọn.', 'A Duyệt kịch bản khi chế độ thủ công yêu cầu.', 'S Dựng video, cập nhật tiến độ và cung cấp bản xem trước.', 'A Nhấn Xuất bản khi video sẵn sàng.', 'S Cập nhật trạng thái xuất bản và khả năng hiển thị video.'],
   [(5, 'Chiến dịch dùng chế độ AUTO', 'Tự duyệt kịch bản theo cấu hình và tiếp tục dựng video.', 6, 'Chế độ duyệt AUTO'), (5, 'Quản trị viên yêu cầu viết lại hoặc hủy', 'Tạo lại kịch bản hoặc hủy công việc theo trạng thái được phép.', None, 'Chọn Viết lại kịch bản hoặc Hủy công việc')],
   (6, 'Dịch vụ dựng video lỗi', 'Ghi nhận công việc lỗi; hiển thị nguyên nhân phù hợp và thao tác thử lại khi khả dụng.', None),
   ('studio', ['Lệnh cho Syna', 'Sản phẩm', 'Chế độ duyệt', 'Kịch bản', 'Tiến độ', 'Video xem trước'], ['Xác nhận chạy', 'Duyệt', 'Xuất bản']), 'ChienDichVideo', 'laySanPhamVaCauHinh()', 'taoCongViecVideo(cauHinh)', 'Một sản phẩm đủ dữ liệu; chế độ MANUAL')

uc(45, 'trang Vận hành tìm kiếm', 'Theo dõi trạng thái dịch vụ, đồng bộ dữ liệu và cảnh báo tìm kiếm.',
   'Quản trị viên đã đăng nhập; đây là giao diện giám sát chỉ đọc.', 'Thông tin giám sát được hiển thị; thao tác xem không thay đổi dữ liệu nghiệp vụ.',
   ['A Nhấn Tải lại.', 'S Yêu cầu bản tổng hợp trạng thái dịch vụ và các công việc đồng bộ.', 'S Đọc số liệu, thời điểm cập nhật và cảnh báo.', 'S Hiển thị trạng thái, độ lệch dữ liệu và lịch sử công việc.', 'A Xem một nhóm trạng thái hoặc cảnh báo.'],
   [(3, 'Không có cảnh báo', 'Hiển thị trạng thái không có cảnh báo.', 4, 'Danh sách cảnh báo rỗng'), (3, 'Công việc chưa chạy hoặc số liệu chưa có', 'Hiển thị Chưa chạy hoặc chưa có số liệu; không thay bằng số 0.', 4, 'Một công việc chưa có lượt chạy')],
   (2, 'Dịch vụ giám sát không phản hồi', 'Hiển thị thông báo không tải được trạng thái và cho phép tải lại.', 1),
   ('dashboard', ['Thời điểm cập nhật', 'Trạng thái dịch vụ', 'Độ lệch dữ liệu', 'Cảnh báo', 'Công việc đồng bộ'], ['Tải lại']), 'TrangThaiTimKiem', 'layTrangThaiVanHanh()', None, 'Dịch vụ hoạt động; có bản tổng hợp trạng thái')

uc(46, 'trang Phản hồi tính năng', 'Xem và xuất dữ liệu đánh giá trải nghiệm theo bộ lọc.',
   'Quản trị viên đã đăng nhập và có quyền xem dữ liệu phản hồi.', 'Danh sách phản hồi hoặc tệp CSV được tạo đúng bộ lọc.',
   ['A Chọn tính năng, vai trò, khoảng thời gian hoặc phiên bản khảo sát; nhấn Lọc.', 'S Kiểm tra bộ lọc và quyền xem dữ liệu.', 'S Tổng hợp điểm và danh sách phản hồi phù hợp.', 'S Hiển thị kết quả cùng số lượng phản hồi.', 'A Nhấn Xuất CSV nếu cần.', 'S Tạo và tải tệp CSV theo bộ lọc hiện tại.'],
   [(3, 'Không có phản hồi theo bộ lọc', 'Hiển thị danh sách trống và số lượng 0.', 4, 'Chọn thời gian chưa có phản hồi'), (2, 'Bộ lọc không hợp lệ', 'Thông báo lỗi và yêu cầu điều chỉnh bộ lọc.', 1, 'Khoảng ngày đảo ngược')],
   (6, 'Không xuất được tệp CSV', 'Thông báo lỗi xuất dữ liệu và cho phép thử lại.', 5),
   ('table', ['Tính năng', 'Vai trò', 'Phiên bản khảo sát', 'Điểm đánh giá', 'Góp ý', 'Thời gian'], ['Lọc', 'Xuất CSV']), 'PhanHoiTinhNang', 'layPhanHoiTheoBoLoc(boLoc)', None, 'Tính năng gợi ý; vai trò khách hàng; khoảng ngày hợp lệ')

assert len(SPECS) == 46
assert [s['n'] for s in SPECS] == list(range(1, 47))
