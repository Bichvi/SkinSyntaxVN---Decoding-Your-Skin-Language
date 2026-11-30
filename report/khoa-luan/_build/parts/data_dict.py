# -*- coding: utf-8 -*-
# Từ điển dữ liệu MongoDB. Trường/kiểu lấy từ code model PHP, dịch vụ Python và dữ liệu thật
# trên cơ sở dữ liệu skinsyntax (chỉ đọc). Số bảng 4.1 trở đi; đổi số nếu chèn vào chương khác.
H3("Từ điển dữ liệu MongoDB")
P("Phần này mô tả từng collection nghiệp vụ chính: tên trường, kiểu dữ liệu BSON, ràng buộc và ý nghĩa. "
  "Mọi collection đều có khóa chính _id kiểu ObjectId do MongoDB sinh, trừ khi bảng ghi khác. "
  "Một số tài liệu dùng cho kiểm thử có thêm các trường đánh dấu như test_dataset, data_source, needs_verification; các trường này không thuộc nghiệp vụ nên không liệt kê. "
  "Khóa nghiệp vụ dạng số (ma_san_pham, ma_kh, ma_hoa_don...) được sinh tăng dần trong code và liên kết giữa các collection bằng giá trị này, không dùng khóa ngoại của cơ sở dữ liệu quan hệ.")

# ---------------- san_pham ----------------
P("Collection san_pham lưu thông tin từng sản phẩm mỹ phẩm, gồm giá, thành phần, tồn kho và nhãn tag phục vụ gợi ý.")
T("Bảng 4.1 Từ điển dữ liệu collection san_pham",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_san_pham", "Int64", "Duy nhất (unique index), bắt buộc", "Mã sản phẩm, khóa nghiệp vụ"],
   ["ten_san_pham", "String", "Bắt buộc", "Tên sản phẩm"],
   ["gia_ban", "Int32", "Bắt buộc, đơn vị đồng", "Giá bán hiện hành"],
   ["gia_thi_truong", "Int32", "Bắt buộc", "Giá niêm yết, dùng tính mức giảm"],
   ["tien_tiet_kiem", "Int32", "Bắt buộc", "Chênh lệch gia_thi_truong trừ gia_ban"],
   ["phan_tram_giam", "Int32", "Bắt buộc", "Phần trăm giảm giá"],
   ["dung_tich", "String", "Bắt buộc", "Dung tích hoặc quy cách (ví dụ 50ml)"],
   ["ma_thuong_hieu", "Int32", "Tham chiếu thuong_hieu.ma_thuong_hieu", "Thương hiệu"],
   ["ma_danh_muc", "Int32", "Tham chiếu danh_muc.ma_danh_muc", "Danh mục sản phẩm"],
   ["ma_xuat_xu", "Int32", "Tham chiếu xuat_xu.ma_xuat_xu", "Xuất xứ thương hiệu"],
   ["ma_noi_san_xuat", "Int32", "Tham chiếu noi_san_xuat.ma_nsx", "Nơi sản xuất"],
   ["ma_loai_da", "Int32", "Tham chiếu loai_da.ma_loai_da", "Loại da phù hợp chính"],
   ["loai_da", "String", "Bắt buộc", "Tên loại da dạng văn bản, dùng hiển thị"],
   ["danh_muc_day_du", "String", "Bắt buộc", "Đường dẫn danh mục đầy đủ"],
   ["diem_danh_gia", "Double", "Mặc định 0", "Điểm sao trung bình"],
   ["so_luong_danh_gia", "Int32", "Mặc định 0", "Số lượt đánh giá"],
   ["hdsd", "String", "", "Hướng dẫn sử dụng"],
   ["mo_ta", "String", "", "Mô tả sản phẩm"],
   ["thanh_phan", "String", "Có thể null", "Thành phần chính"],
   ["thanh_phan_full", "String", "Có thể null", "Bảng thành phần đầy đủ, dùng phát hiện xung đột hoạt chất"],
   ["thanh_phan_sach", "String", "Có thể null", "Thành phần đã chuẩn hóa, dùng tìm kiếm"],
   ["link_hinh_anh", "String", "", "Đường dẫn ảnh sản phẩm"],
   ["luot_xem", "Int32", "Mặc định 0", "Số lượt xem trang sản phẩm"],
   ["so_luong_da_ban", "Int32", "Mặc định 0", "Số lượng đã bán"],
   ["so_luong_ton_kho", "Int32", "Không âm", "Tồn kho hiện tại, trừ khi đặt hàng và cộng lại khi hủy"],
   ["trang_thai_kho", "String", "con_hang hoặc het_hang", "Trạng thái tồn kho, tự cập nhật theo số lượng"],
   ["da_khoi_tao_kho", "Boolean", "", "Đã khởi tạo số liệu tồn kho"],
   ["da_khoi_tao_so_luong_ban", "Boolean", "", "Đã khởi tạo số liệu đã bán"],
   ["trang_thai", "String", "Giá trị active khi hiển thị", "Trạng thái hiển thị"],
   ["cong_dung_keys", "Array", "Danh sách khóa tag", "Nhãn công dụng đã gán"],
   ["loai_da_keys", "Array", "Danh sách khóa tag", "Nhãn loại da đã gán"],
   ["van_de_da_keys", "Array", "Danh sách khóa tag", "Nhãn vấn đề da đã gán"],
   ["tag_source, tag_updated_at, tag_updated_by", "String, Date, String", "", "Nguồn, thời điểm và người cập nhật nhãn"],
   ["ngay_tao, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- danh mục tham chiếu ----------------
P("Collection danh_muc lưu cây danh mục sản phẩm theo cấp, mỗi danh mục trỏ tới danh mục cha.")
T("Bảng 4.2 Từ điển dữ liệu collection danh_muc",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_danh_muc", "Int32", "Duy nhất (unique index)", "Mã danh mục"],
   ["ten_danh_muc", "String", "Bắt buộc", "Tên danh mục"],
   ["danh_muc_day_du, full_path", "String", "", "Đường dẫn đầy đủ từ gốc tới danh mục"],
   ["parent_id", "Int32", "Tham chiếu danh_muc.ma_danh_muc; null ở gốc", "Danh mục cha"],
   ["level", "Int32", "", "Cấp trong cây"],
   ["is_leaf", "Boolean", "", "Là danh mục lá"],
   ["slug", "String", "", "Chuỗi dùng trong đường dẫn"],
   ["thu_tu_hien_thi", "Int32", "", "Thứ tự hiển thị"],
   ["trang_thai, status", "String", "", "Trạng thái hiển thị"],
   ["updated_at", "Date", "", "Thời điểm cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Ba collection thuong_hieu, xuat_xu và noi_san_xuat là bảng tham chiếu đơn giản, mỗi tài liệu gồm một mã và một tên. "
  "Chúng được tách riêng để sản phẩm chỉ lưu mã, tên thương hiệu đổi một nơi là đủ.")
T("Bảng 4.3 Từ điển dữ liệu các collection thuong_hieu, xuat_xu, noi_san_xuat, loai_da",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["thuong_hieu.ma_thuong_hieu", "Int32", "Duy nhất (unique index)", "Mã thương hiệu"],
   ["thuong_hieu.ten_thuong_hieu", "String", "Bắt buộc", "Tên thương hiệu"],
   ["xuat_xu.ma_xuat_xu", "Int32", "Duy nhất (unique index)", "Mã xuất xứ"],
   ["xuat_xu.ten_xuat_xu", "String", "Bắt buộc", "Tên quốc gia hoặc vùng xuất xứ"],
   ["noi_san_xuat.ma_nsx", "Int32", "Duy nhất (unique index)", "Mã nơi sản xuất"],
   ["noi_san_xuat.ten_nsx", "String", "Bắt buộc", "Tên nơi sản xuất"],
   ["loai_da.ma_loai_da", "Int32", "Duy nhất (unique index)", "Mã loại da"],
   ["loai_da.ten_loai_da", "String", "Bắt buộc", "Tên loại da (da dầu, da khô, da hỗn hợp...)"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- tài khoản ----------------
P("Collection khach_hang là hồ sơ nghiệp vụ của khách: thông tin liên hệ, điểm tích lũy và câu trả lời khảo sát da. Tài khoản đăng nhập nằm ở collection nguoidung.")
T("Bảng 4.4 Từ điển dữ liệu collection khach_hang",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_kh", "Int32", "Duy nhất (unique index), bắt buộc", "Mã khách hàng"],
   ["ho_ten", "String", "Bắt buộc", "Họ tên"],
   ["email", "String", "Bắt buộc, tra cứu không phân biệt hoa thường", "Email, liên kết với nguoidung.email"],
   ["so_dien_thoai", "String", "Có thể null", "Số điện thoại"],
   ["dia_chi", "String", "Có thể null", "Địa chỉ mặc định"],
   ["gioi_tinh", "String", "Có thể null", "Giới tính"],
   ["nam_sinh", "Int32", "Có thể null", "Năm sinh"],
   ["diemtl", "Int32", "Mặc định 0", "Điểm tích lũy hiện có"],
   ["loaikh", "String", "Thuong, VIP hoặc Kim Cuong", "Hạng khách hàng, tính theo điểm tích lũy"],
   ["ngan_sach", "Int32", "Có thể null", "Ngân sách mua sắm"],
   ["van_de_da", "String", "Có thể null", "Vấn đề da đã khai báo"],
   ["muc_do_nhay_cam, muc_tieu_cham_soc, so_buoc_skincare, thanh_phan_tranh, tinh_trang_dac_biet", "String", "Có thể null", "Các câu trả lời khảo sát da"],
   ["skin_base_profile, skin_current_state", "Object", "Có thể không có", "Hồ sơ da gốc và tình trạng da hiện tại"],
   ["skin_profile_updated_at", "Date", "", "Lần cập nhật hồ sơ da gần nhất"],
   ["privacy_consent, recommendation_consent, terms_agree", "Boolean", "", "Đồng ý chính sách, gợi ý cá nhân hóa và điều khoản"],
   ["last_chat_read", "Date", "", "Lần cuối khách đọc tin nhắn hỗ trợ"],
   ["created_at, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Collection nguoidung lưu thông tin đăng nhập của khách; mật khẩu chỉ lưu dạng băm.")
T("Bảng 4.5 Từ điển dữ liệu collection nguoidung",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["id", "Int32", "Có thể null ở dữ liệu cũ", "Mã số tài khoản"],
   ["ho_ten", "String", "Bắt buộc", "Họ tên"],
   ["email", "String", "Bắt buộc, không trùng khi đăng ký", "Email đăng nhập"],
   ["mat_khau", "String", "Bắt buộc, lưu dạng băm", "Mật khẩu đã băm"],
   ["vai_tro", "String", "Giá trị khach_hang", "Vai trò của tài khoản"],
   ["terms_agree, privacy_consent, recommendation_consent", "Boolean", "", "Các lần đồng ý khi đăng ký"],
   ["avatar_key, avatar_version", "String", "", "Khóa và phiên bản ảnh đại diện"],
   ["created_at, ngay_tao, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Tài khoản nhân viên và quản trị lưu ở nhan_vien; collection vai_tro cho biết mỗi mã vai trò là gì.")
T("Bảng 4.6 Từ điển dữ liệu collection nhan_vien và vai_tro",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["nhan_vien.ma_nv", "Int32", "Bắt buộc", "Mã nhân viên"],
   ["nhan_vien.ho_ten", "String", "Bắt buộc", "Họ tên"],
   ["nhan_vien.email", "String", "Bắt buộc", "Email đăng nhập"],
   ["nhan_vien.mat_khau", "String", "Bắt buộc, lưu dạng băm", "Mật khẩu đã băm"],
   ["nhan_vien.so_dien_thoai", "String", "Có thể null", "Số điện thoại"],
   ["nhan_vien.ma_vai_tro", "Int32", "Tham chiếu vai_tro.ma_vai_tro", "Vai trò của nhân viên"],
   ["nhan_vien.trang_thai", "String", "Giá trị active", "Trạng thái tài khoản"],
   ["nhan_vien.created_at, updated_at", "Date", "", "Thời điểm tạo và cập nhật"],
   ["vai_tro.ma_vai_tro", "Int32", "Bắt buộc", "Mã vai trò"],
   ["vai_tro.ten_vai_tro", "String", "Bắt buộc", "Tên vai trò (ví dụ admin)"],
   ["vai_tro.mo_ta", "String", "", "Mô tả quyền của vai trò"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Collection skin_profiles lưu hồ sơ da của khách, một khách có thể có nhiều hồ sơ (cho bản thân hoặc người thân).")
T("Bảng 4.7 Từ điển dữ liệu collection skin_profiles",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["profile_id", "String", "Bắt buộc", "Mã hồ sơ, hồ sơ chính có dạng self-<ma_kh>"],
   ["owner_ma_kh", "Int32", "Tham chiếu khach_hang.ma_kh", "Chủ sở hữu hồ sơ"],
   ["owner_email", "String", "Bắt buộc", "Email chủ sở hữu"],
   ["display_name", "String", "", "Tên hiển thị của hồ sơ"],
   ["profile_type", "String", "", "Loại hồ sơ (bản thân hoặc người khác)"],
   ["base_profile", "Array", "", "Thông tin da gốc qua các lần khảo sát"],
   ["current_state", "Array", "", "Tình trạng da hiện tại"],
   ["created_at, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- đơn hàng ----------------
P("Collection hoa_don lưu phần đầu của đơn hàng: người nhận, tiền, thanh toán và trạng thái. Chi tiết từng dòng hàng nằm ở chi_tiet_hoa_don.")
T("Bảng 4.8 Từ điển dữ liệu collection hoa_don",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_hoa_don", "Int32", "Bắt buộc, sinh tăng dần", "Mã đơn hàng"],
   ["ma_kh", "Int32", "Tham chiếu khach_hang.ma_kh", "Khách đặt hàng"],
   ["ten_nguoi_nhan, sdt_nguoi_nhan, dia_chi_giao_hang", "String", "Bắt buộc khi đặt", "Thông tin người nhận"],
   ["tam_tinh", "Int32", "Không âm", "Tổng tiền hàng trước giảm giá"],
   ["so_tien_giam", "Int32", "Không vượt quá tam_tinh", "Số tiền giảm từ voucher"],
   ["ma_giam_gia", "String", "Có thể null", "Mã voucher khách nhập"],
   ["ma_voucher", "Int32", "Có thể null; tham chiếu voucher.ma_voucher", "Voucher đã áp dụng"],
   ["diem_su_dung, tien_giam_diem", "Int32", "Mặc định 0", "Điểm dùng và số tiền được trừ"],
   ["phi_van_chuyen", "Int32", "Mặc định 30000", "Phí vận chuyển"],
   ["tong_tien", "Int32", "Không âm", "Số tiền khách phải trả"],
   ["hinh_thuc_thanh_toan", "String", "cod, vnpay hoặc bank_transfer_qr", "Hình thức thanh toán"],
   ["payment_method", "String", "COD, VNPAY hoặc BANK_TRANSFER_QR", "Hình thức thanh toán dạng chuẩn hóa"],
   ["payment_status", "String", "pending, paid hoặc cancelled", "Trạng thái thanh toán chuẩn hóa"],
   ["status_thanh_toan", "String", "Mặc định Chưa thanh toán", "Trạng thái thanh toán hiển thị cho khách"],
   ["transaction_id, payment_time", "String, Date", "Có thể null", "Mã giao dịch và thời điểm thanh toán"],
   ["payment_expires_at", "Date", "VNPAY 15 phút, chuyển khoản 24 giờ; null với COD", "Hạn thanh toán"],
   ["trang_thai", "String", "Chờ xử lý, Đã xác nhận, Đang giao, Hoàn thành, Đã hủy", "Trạng thái đơn hiển thị"],
   ["trang_thai_normalized", "String", "pending, confirmed, shipping, completed, cancelled", "Trạng thái đơn chuẩn hóa"],
   ["diem_cong, da_tich_diem", "Int32, Boolean", "Mặc định 0, false", "Điểm cộng khi hoàn thành và cờ đã cộng"],
   ["da_hoan_diem", "Boolean", "Mặc định false", "Đã hoàn điểm khi hủy đơn"],
   ["da_tru_ton_kho, da_hoan_ton_kho, da_hoan_kho", "Boolean", "", "Cờ đã trừ và đã hoàn tồn kho"],
   ["ly_do_huy, cancel_reason", "String", "Bắt buộc khi hủy", "Lý do hủy đơn"],
   ["cancelled_at, ngay_hoan_thanh, thoi_gian_hoan_thanh", "Date", "", "Thời điểm hủy và hoàn thành"],
   ["analytics_sid", "String", "Chuỗi băm 64 ký tự hoặc null", "Mã phiên ẩn danh dùng thống kê"],
   ["ngay_dat, updated_at", "Date", "", "Thời điểm đặt và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

T("Bảng 4.9 Từ điển dữ liệu collection chi_tiet_hoa_don",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["id", "Int32", "Bắt buộc, sinh tăng dần", "Mã dòng chi tiết"],
   ["ma_hoa_don", "Int32", "Tham chiếu hoa_don.ma_hoa_don", "Đơn hàng chứa dòng này"],
   ["ma_san_pham", "String", "Tham chiếu san_pham.ma_san_pham (lưu dạng chuỗi)", "Sản phẩm đã mua"],
   ["so_luong", "Int32", "Từ 1 trở lên", "Số lượng mua"],
   ["don_gia", "Int32", "Giá tại thời điểm đặt", "Đơn giá đã chốt, không đổi khi giá sản phẩm đổi sau này"],
   ["status_thanh_toan, hinh_thuc_thanh_toan", "String", "", "Bản sao trạng thái và hình thức thanh toán của đơn"],
   ["created_at", "Date", "", "Thời điểm tạo dòng"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Giỏ hàng của tài khoản được lưu ở collection customer_carts, mỗi khách một tài liệu, dùng chung cho website và ứng dụng di động. "
  "Collection gio_hang cũ chỉ còn được đọc để nhập dữ liệu một lần. "
  "Ghi chú: trên cụm Atlas hiện tại customer_carts chưa có tài liệu nào nên bảng này lấy từ code CustomerCartStore.")
T("Bảng 4.10 Từ điển dữ liệu collection customer_carts",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["_id", "String", "Khóa chính, dạng customer-cart:<ma_kh>", "Mỗi khách có đúng một giỏ"],
   ["ma_kh", "Int32", "Tham chiếu khach_hang.ma_kh", "Chủ giỏ hàng"],
   ["items", "Array", "Mỗi phần tử gồm product_id (String) và quantity (Int32)", "Danh sách sản phẩm trong giỏ"],
   ["revision", "Int32", "Bắt đầu từ 0, tăng khi sửa", "Số phiên bản để tránh ghi đè đồng thời"],
   ["created_at, updated_at, legacy_imported_at", "Date", "", "Thời điểm tạo, cập nhật và nhập từ gio_hang cũ"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- khuyến mãi ----------------
P("Collection voucher lưu mã giảm giá của cửa hàng, với điều kiện áp dụng, hạn dùng và số lượt đã dùng.")
T("Bảng 4.11 Từ điển dữ liệu collection voucher",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_voucher", "Int32", "Duy nhất (unique index)", "Mã số voucher"],
   ["ma_code", "String", "Bắt buộc, so khớp sau khi chuẩn hóa chữ hoa", "Mã khách nhập"],
   ["ten_voucher, mo_ta", "String", "", "Tên và mô tả"],
   ["loai_giam", "String", "percent hoặc fixed", "Giảm theo phần trăm hoặc số tiền cố định"],
   ["gia_tri_giam", "Int32", "Lớn hơn 0", "Phần trăm hoặc số tiền giảm"],
   ["gia_tri_don_toi_thieu", "Int32", "Mặc định 0", "Tạm tính tối thiểu để dùng mã"],
   ["giam_toi_da", "Int32", "Có thể null", "Trần số tiền giảm với loại percent"],
   ["so_luong", "Int32", "Null nghĩa là không giới hạn", "Tổng số lượt được dùng"],
   ["so_luong_da_dung", "Int32", "Mặc định 0, không vượt so_luong", "Số lượt đã dùng"],
   ["ngay_bat_dau, ngay_ket_thuc", "Date", "Có thể null", "Khoảng thời gian hiệu lực"],
   ["trang_thai", "String", "active mới dùng được", "Trạng thái mã"],
   ["customer_id, campaign_id", "String", "Chỉ có ở voucher sinh từ chiến dịch xem video", "Khách và chiến dịch sinh mã"],
   ["created_at, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Collection customer_vouchers lưu quyền dùng voucher cá nhân mà khách nhận được sau khi xem đủ video khuyến mãi.")
T("Bảng 4.12 Từ điển dữ liệu collection customer_vouchers",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["entitlement_id", "String", "Bắt buộc", "Mã quyền lợi"],
   ["customer_id, customer_email", "String", "Bắt buộc", "Khách nhận voucher"],
   ["campaign_id, campaign_name", "String", "Bắt buộc", "Chiến dịch phát voucher"],
   ["watch_session_id", "String", "Duy nhất (unique index)", "Phiên xem video, mỗi phiên nhận một lần"],
   ["video_id, publication_id", "String", "", "Video và bản đăng đã xem"],
   ["voucher_id", "Int32", "Tham chiếu voucher.ma_voucher", "Voucher được cấp"],
   ["voucher_code", "String", "Duy nhất (unique index)", "Mã voucher cá nhân"],
   ["discount_type, discount_value, max_discount_amount, min_order_amount", "String, Double, Int32, Int32", "", "Loại giảm, mức giảm, trần giảm, đơn tối thiểu"],
   ["applicable_products", "Array", "", "Danh sách sản phẩm áp dụng"],
   ["claim_seq", "Int32", "Duy nhất theo bộ campaign_id, customer_id, claim_seq", "Số thứ tự lần nhận của khách trong chiến dịch"],
   ["status", "String", "AVAILABLE khi chưa dùng", "Trạng thái quyền lợi"],
   ["claimed_at, start_date, end_date, used_at", "Date", "used_at null khi chưa dùng", "Thời điểm nhận, hiệu lực và sử dụng"],
   ["order_id", "Int32", "Null khi chưa dùng", "Đơn hàng đã dùng voucher"],
   ["created_at, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- đánh giá, hỏi đáp ----------------
P("Collection danh_gia_san_pham lưu đánh giá sao và nhận xét của khách; chỉ khách đã nhận đơn hoàn thành mới ghi được.")
T("Bảng 4.13 Từ điển dữ liệu collection danh_gia_san_pham",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_danh_gia", "Int32", "Bắt buộc, sinh tăng dần", "Mã đánh giá"],
   ["ma_san_pham", "String", "Có index; tham chiếu san_pham", "Sản phẩm được đánh giá"],
   ["ma_khach_hang, ten_khach_hang", "Int32, String", "Tham chiếu khach_hang.ma_kh", "Người đánh giá"],
   ["ma_hoa_don, ma_chi_tiet_hoa_don", "Int32", "Mỗi dòng mua chỉ đánh giá một lần", "Đơn và dòng hàng đã mua"],
   ["so_sao", "Int32", "Từ 1 đến 5", "Số sao"],
   ["noi_dung", "String", "Bắt buộc, không rỗng", "Nội dung nhận xét"],
   ["hinh_anh", "Array", "", "Danh sách ảnh đính kèm"],
   ["da_mua_hang", "Boolean", "Luôn true khi ghi mới", "Cờ đã mua hàng"],
   ["phan_hoi_shop", "Object", "Có thể null", "Phản hồi của cửa hàng"],
   ["trang_thai", "String", "hien_thi khi được hiển thị", "Trạng thái hiển thị"],
   ["ngay_danh_gia", "Date", "", "Thời điểm đánh giá"]],
  [3.8, 2.2, 3.5, 6], size=10)

T("Bảng 4.14 Từ điển dữ liệu collection hoi_dap_san_pham",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_hoi_dap", "Int32", "Bắt buộc, sinh tăng dần", "Mã câu hỏi"],
   ["ma_san_pham", "String", "Có index; tham chiếu san_pham", "Sản phẩm được hỏi"],
   ["ma_khach_hang, ten_khach_hang", "Int32, String", "Tham chiếu khach_hang.ma_kh", "Người hỏi"],
   ["cau_hoi", "String", "Bắt buộc", "Nội dung câu hỏi"],
   ["tra_loi", "Object", "Có thể null", "Câu trả lời của cửa hàng"],
   ["so_luot_thich", "Int32", "Mặc định 0", "Số lượt thích câu hỏi"],
   ["trang_thai", "String", "hien_thi khi được hiển thị", "Trạng thái hiển thị"],
   ["ngay_hoi, updated_at", "Date", "", "Thời điểm hỏi và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- tồn kho ----------------
P("Collection inventory_batches quản lý tồn kho theo lô, gồm hạn sử dụng và số lượng ở từng kho.")
T("Bảng 4.15 Từ điển dữ liệu collection inventory_batches",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["product_id", "String", "Tham chiếu san_pham.ma_san_pham", "Sản phẩm của lô"],
   ["batch_code", "String", "Duy nhất theo bộ sản phẩm, kho, mã lô (unique index inventory_batch_identity)", "Mã lô"],
   ["warehouse_id", "String", "Bắt buộc", "Kho chứa lô"],
   ["manufactured_on, expires_on, received_on", "Date", "Bắt buộc", "Ngày sản xuất, hết hạn và nhập kho"],
   ["initial_quantity", "Int32", "Không âm", "Số lượng nhập ban đầu"],
   ["available_quantity", "Int32", "Không âm", "Số lượng còn bán được"],
   ["reserved_quantity, sold_quantity, damaged_quantity", "Int32", "Không âm", "Số lượng đang giữ, đã bán và hư hỏng"],
   ["status", "String", "available, depleted, expired hoặc quarantined", "Trạng thái lô"],
   ["verification_status, source_note, created_by", "String", "", "Trạng thái xác minh, ghi chú nguồn và người tạo"],
   ["created_at, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

T("Bảng 4.16 Từ điển dữ liệu collection inventory_movements",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["batch_id", "ObjectId", "Tham chiếu inventory_batches._id", "Lô bị ảnh hưởng"],
   ["product_id, warehouse_id", "String", "Bắt buộc", "Sản phẩm và kho"],
   ["type", "String", "receipt, sale hoặc damage", "Loại biến động: nhập, bán, hư hỏng"],
   ["quantity", "Int32", "Lớn hơn 0", "Số lượng biến động"],
   ["quantity_before, quantity_after", "Int32", "", "Số lượng lô trước và sau biến động"],
   ["note, created_by", "String", "", "Ghi chú và người thực hiện"],
   ["occurred_at", "Date", "Có index theo lịch sử", "Thời điểm xảy ra"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- chat ----------------
P("Collection lich_su_chat lưu tin nhắn hỗ trợ giữa khách và nhân viên cửa hàng, khác với hội thoại với chatbot.")
T("Bảng 4.17 Từ điển dữ liệu collection lich_su_chat",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_chat", "Int32", "Có thể null ở dữ liệu cũ", "Mã tin nhắn"],
   ["ma_kh", "Int32", "Tham chiếu khach_hang.ma_kh", "Khách trong cuộc trò chuyện"],
   ["ma_nv", "Int32", "Null khi khách là người gửi; tham chiếu nhan_vien.ma_nv", "Nhân viên trả lời"],
   ["noi_dung", "String", "Bắt buộc", "Nội dung tin nhắn"],
   ["thoi_gian", "Date", "Bắt buộc", "Thời điểm gửi"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Collection chat_conversations lưu các hội thoại của khách với chatbot Syna, mỗi tài liệu là một cuộc hội thoại gồm nhiều tin nhắn.")
T("Bảng 4.18 Từ điển dữ liệu collection chat_conversations",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["user_email", "String", "Bắt buộc", "Chủ cuộc hội thoại"],
   ["title", "String", "", "Tiêu đề, lấy từ câu hỏi đầu"],
   ["messages", "Array", "", "Danh sách tin nhắn của khách và chatbot"],
   ["message_count", "Int32", "", "Số tin nhắn"],
   ["last_message_preview", "String", "", "Trích đoạn tin nhắn cuối để hiện trong danh sách"],
   ["created_at, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Collection chat_order_drafts lưu đơn nháp do chatbot lập. Đơn nháp tự xóa khi hết hạn và chỉ trở thành đơn thật sau khi khách xác nhận bằng mã OTP.")
T("Bảng 4.19 Từ điển dữ liệu collection chat_order_drafts",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["_id", "String", "Khóa chính", "Mã đơn nháp"],
   ["sub, em", "String", "Bắt buộc", "Mã định danh và email của khách"],
   ["items", "Array", "Số lượng mỗi sản phẩm từ 1 đến 20", "Sản phẩm trong đơn nháp"],
   ["receiver", "Object", "Tên, số điện thoại 10 số, địa chỉ đủ cấp", "Thông tin người nhận"],
   ["payment_method", "String", "cod, vnpay hoặc bank_transfer_qr", "Hình thức thanh toán"],
   ["voucher_code", "String", "Có thể null", "Mã giảm giá dự kiến"],
   ["subtotal, discount, shipping, total", "Int32", "", "Tạm tính, giảm giá, phí vận chuyển và tổng"],
   ["created_at, expires_at", "Int32", "Index TTL trên expires_at; hiệu lực 600 giây", "Thời điểm tạo và hết hạn (giây Unix)"],
   ["used_at", "Int32", "Null khi chưa dùng", "Thời điểm đã chuyển thành đơn thật"],
   ["_display_items, _warnings", "Array", "", "Dữ liệu hiển thị thẻ đơn và cảnh báo xung đột hoạt chất"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- livestream ----------------
P("Collection phien_live lưu từng phiên livestream bán hàng, gồm lịch, sản phẩm ghim, ưu đãi và bản ghi hình.")
T("Bảng 4.20 Từ điển dữ liệu collection phien_live",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_phong", "Int32", "Bắt buộc", "Mã phòng live"],
   ["tieu_de, streamer", "String", "Bắt buộc", "Tiêu đề phiên và người dẫn"],
   ["khung_gio_bat_dau, khung_gio_ket_thuc", "String", "Bắt buộc", "Khung giờ phát"],
   ["trang_thai", "String", "scheduled, live, ended, replay_ready, interrupted", "Trạng thái phiên"],
   ["ma_san_pham_ghim", "String", "Tham chiếu san_pham.ma_san_pham", "Sản phẩm đang ghim"],
   ["gia_uu_dai_live, so_luong_kho_deal", "Double, Int32", "", "Giá ưu đãi và số lượng dành cho deal"],
   ["danh_sach_deal", "Array", "", "Các deal trong phiên"],
   ["active_voucher", "Object", "Có thể null", "Voucher đang phát trong phiên"],
   ["bat_ai_cohost", "Boolean", "", "Bật trợ lý AI đồng dẫn"],
   ["server_livekit_url", "String", "", "Máy chủ LiveKit của phiên"],
   ["stream_state, stream_started_at", "String, Int32", "", "Trạng thái và thời điểm bắt đầu phát"],
   ["recording_status, url_ban_ghi, recording_duration, recording_size", "String, Int32", "", "Trạng thái, đường dẫn, thời lượng và dung lượng bản ghi"],
   ["luot_xem, reaction_count", "Int32", "Mặc định 0", "Lượt xem và lượt thả tim"],
   ["cho_phep_guest_chat, cho_phep_tha_tim, cho_phep_voucher, tu_dong_recording", "Boolean", "", "Các tùy chọn của phiên"],
   ["created_at, updated_at", "String", "", "Thời điểm tạo và cập nhật (lưu dạng chuỗi)"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- Syna AutoStudio ----------------
P("Collection ai_idol_campaigns lưu từng chiến dịch Syna AutoStudio: danh sách sản phẩm, nền tảng phát, lịch và tiến độ. Tên collection giữ nguyên theo tên kỹ thuật ban đầu.")
T("Bảng 4.21 Từ điển dữ liệu collection ai_idol_campaigns",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["name", "String", "Bắt buộc", "Tên chiến dịch"],
   ["product_ids", "Array", "Mã sản phẩm dạng chuỗi", "Sản phẩm của chiến dịch"],
   ["platforms", "Array", "", "Nền tảng sẽ phát"],
   ["scheduled_at, timezone", "Date, String", "scheduled_at có thể null", "Giờ hẹn phát và múi giờ"],
   ["duration_minutes", "Int32", "", "Thời lượng dự kiến"],
   ["content_mode", "String", "Product Intro, Problem-Solution hoặc Scientific Review", "Kiểu nội dung"],
   ["purpose", "String", "", "Mục đích chiến dịch (video sản phẩm hoặc phát live)"],
   ["configuration", "Object", "", "Tỷ lệ khung hình, độ dài, kiểu nhân vật ảo"],
   ["interaction_enabled", "Boolean", "", "Bật tương tác với người xem"],
   ["idempotency_key", "String", "Duy nhất (unique index)", "Khóa chống tạo trùng chiến dịch"],
   ["status", "String", "CANCELLED, COMPLETED, NEEDS_ATTENTION, VIDEOS_READY...", "Trạng thái chiến dịch"],
   ["progress", "Object", "Gồm total, ready, failed", "Tiến độ các video"],
   ["master_video_path", "String", "Có thể null", "Đường dẫn video tổng"],
   ["error_message", "String", "Có thể null", "Lỗi gần nhất"],
   ["created_by", "String", "Có thể null", "Người tạo"],
   ["started_at, ends_at, completed_at, cancelled_at", "Date", "", "Các mốc thời gian vòng đời"],
   ["created_at, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Collection ai_idol_jobs lưu từng công việc dựng một video trong chiến dịch, đi qua các bước viết kịch bản, duyệt, tạo giọng và dựng hình.")
T("Bảng 4.22 Từ điển dữ liệu collection ai_idol_jobs",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["campaign_id", "String", "Có index; tham chiếu ai_idol_campaigns._id", "Chiến dịch chứa công việc"],
   ["segment_id", "String", "Tham chiếu ai_idol_segments", "Phân đoạn của công việc"],
   ["product_id", "String", "Có thể null", "Sản phẩm của video"],
   ["product_snapshot", "Object", "Bắt buộc", "Bản sao thông tin và giá sản phẩm tại lúc tạo"],
   ["content_mode, purpose, clip_kind", "String", "", "Kiểu nội dung, mục đích và loại clip"],
   ["configuration", "Object", "", "Cấu hình dựng và chính sách duyệt"],
   ["status", "String", "AWAITING_APPROVAL, READY, FAILED, AUTO_REPAIR_EXHAUSTED...", "Trạng thái công việc"],
   ["current_stage, failed_stage", "String", "", "Bước hiện tại và bước thất bại"],
   ["script_status", "String", "PENDING_APPROVAL, APPROVED, REJECTED_BY_VALIDATOR", "Trạng thái kịch bản"],
   ["script_version, script_approved_at", "Int32, Date", "", "Phiên bản và thời điểm duyệt kịch bản"],
   ["prewritten_script", "Boolean", "", "Dùng kịch bản viết sẵn"],
   ["artifacts", "Object", "", "Sản phẩm đầu ra: kịch bản, âm thanh, video"],
   ["final_video_path, video_id", "String", "", "Đường dẫn và mã video hoàn chỉnh"],
   ["retry_count, requeue_count", "Int32", "Mặc định 0", "Số lần thử lại và xếp hàng lại"],
   ["error_message", "String", "Có thể null", "Thông báo lỗi"],
   ["created_at, updated_at", "Date", "Chỉ mục (status, updated_at)", "Thời điểm tạo và cập nhật"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Collection ai_product_videos lưu video đã dựng xong và được gắn vào trang sản phẩm để khách xem.")
T("Bảng 4.23 Từ điển dữ liệu collection ai_product_videos",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["video_id", "String", "Có index", "Mã video"],
   ["primary_product_id", "String", "Tham chiếu san_pham.ma_san_pham", "Sản phẩm chính của video"],
   ["associated_product_ids", "Array", "Có index cùng is_published", "Các sản phẩm liên quan"],
   ["campaign_id, job_id, segment_id", "String", "", "Nguồn tạo video"],
   ["title", "String", "", "Tiêu đề video"],
   ["avatar_mode", "String", "Giá trị syna_3d", "Kiểu nhân vật ảo"],
   ["format, resolution", "String", "", "Khung hình và độ phân giải"],
   ["duration", "Double", "Đơn vị giây", "Thời lượng"],
   ["display_priority", "Int32", "Có index giảm dần", "Thứ tự ưu tiên hiển thị"],
   ["is_published", "Boolean", "", "Đã đăng lên trang sản phẩm"],
   ["publish_key", "String", "Duy nhất (unique index uniq_publish_key)", "Khóa chống đăng trùng"],
   ["source", "String", "", "Nguồn tạo video"],
   ["published_at, created_at, updated_at", "Date", "", "Các mốc thời gian"]],
  [3.8, 2.2, 3.5, 6], size=10)

# ---------------- hành vi ----------------
P("Collection tuong_tac_nguoi_dung ghi lại hành vi của người dùng với sản phẩm, làm đầu vào cho bộ gợi ý.")
T("Bảng 4.24 Từ điển dữ liệu collection tuong_tac_nguoi_dung",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ma_tuong_tac", "Int32", "Bắt buộc, sinh tăng dần", "Mã bản ghi"],
   ["ma_kh", "Int32", "Null với khách chưa đăng nhập", "Khách thực hiện"],
   ["session_id", "String", "Bắt buộc", "Mã phiên truy cập"],
   ["ma_san_pham", "Int32", "Có thể null (ví dụ khi tìm kiếm)", "Sản phẩm liên quan"],
   ["loai_tuong_tac", "String", "view, add_to_cart, cart_remove, purchase, search, search_click", "Loại hành vi"],
   ["trong_so", "Double", "", "Trọng số của hành vi khi tính gợi ý"],
   ["source", "String", "", "Nơi phát sinh hành vi"],
   ["metadata", "Object", "", "Thông tin kèm theo (từ khóa, vị trí...)"],
   ["created_at", "Date", "", "Thời điểm xảy ra"]],
  [3.8, 2.2, 3.5, 6], size=10)

P("Collection search_events ghi lượt hiển thị và nhấp của kết quả tìm kiếm thông minh, dùng đo chất lượng tìm kiếm. Dữ liệu tự xóa sau 180 ngày.")
T("Bảng 4.25 Từ điển dữ liệu collection search_events",
  ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"],
  [["ts", "Date", "Index TTL 180 ngày (ts_ttl_180d)", "Thời điểm sự kiện"],
   ["q_norm", "String", "Có index cùng ts", "Từ khóa đã chuẩn hóa"],
   ["section", "String", "best_sellers, personalized, semantic, similar, trending...", "Khối kết quả chứa sản phẩm"],
   ["action", "String", "impression, click, add_to_cart, chip_click", "Loại sự kiện"],
   ["product_id", "String", "Tham chiếu san_pham.ma_san_pham", "Sản phẩm liên quan"],
   ["product_ids", "Array", "Có thể không có", "Danh sách sản phẩm được hiển thị"],
   ["user_hash, session_hash", "String", "Chuỗi băm, không lưu email hay mã khách thật", "Định danh ẩn danh của người dùng và phiên"],
   ["chip, position, experiment, variant", "String, Int32", "Có thể không có", "Gợi ý được chọn, vị trí và nhóm thử nghiệm"]],
  [3.8, 2.2, 3.5, 6], size=10)
