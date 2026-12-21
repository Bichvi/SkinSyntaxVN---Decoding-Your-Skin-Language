"""Atomic management use cases, aligned to the report's decomposition.

Parent identifiers stay stable. Each child has one goal, its own conditions,
flows, backend operations and concrete test data. The CSKH examples control
writing style; business rules come from SkinSyntaxVN's controllers/models.
"""
from collections import defaultdict
from copy import deepcopy
from content import SPECS

BASE={s['n']:s for s in SPECS}
GROUPS=defaultdict(list)


def rule(condition, message, data):
    return condition, message, data


def register(parent, sub, name, description, post, flow, alternatives, failure,
             fields, buttons, query, save, operations, data, kind='form', extra='', mutation=None):
    s=deepcopy(BASE[parent])
    s.update(sub=sub,code=f'UC{parent:02d}.{sub}',name=name,description=description,
             post=post,flow=[(x[0],x[2:]) for x in flow],alternate=alternatives,
             failure=failure,ui=(kind,fields,buttons),query=query,save=save,
             backend_operations=operations,data=data,mutation_step=mutation,
             pre=f'{s["actor"]} đã đăng nhập và có quyền {name.lower()}. {extra}Danh sách hoặc thông tin liên quan đã được hiển thị ở {s["page"]}.')
    GROUPS[parent].append(s)
    return s


def form(parent, sub, name, fields, op, post, success, data, rules, *, edit=False,
         entity=None, extra='', input_action=None, entry=None, failure=None, ui_fields=None):
    obj=entity or BASE[parent]['entity']
    verb='Cập nhật' if edit else 'Lưu'
    entry=entry or (f'Chọn “Cập nhật” tại mục cần chỉnh sửa.' if edit else f'Chọn “{name}”.')
    display=('Hiển thị form với thông tin hiện có' if edit else 'Hiển thị form nhập thông tin')
    flow=[
        'A '+entry,
        'S '+display+' ('+', '.join(fields)+').',
        'A '+(input_action or ('Chỉnh sửa thông tin cần thay đổi.' if edit else 'Nhập thông tin '+name.split(' ',1)[1].lower()+'.')),
        'A Nhấn “'+verb+'”.',
        'S Kiểm tra thông tin bắt buộc và tính hợp lệ của dữ liệu.',
        'S Lưu '+('thông tin đã cập nhật' if edit else 'thông tin mới')+' vào cơ sở dữ liệu.',
        'S Hiển thị thông báo “'+success+'” và cập nhật thông tin trên giao diện.'
    ]
    alts=[(5,c,f'Hệ thống hiển thị “{msg}”. Sửa lại thông tin.',3,bad) for c,msg,bad in rules]
    alts.append((3,'Chọn “Hủy” hoặc “Quay lại”','Hệ thống dừng thao tác; thông tin đang nhập không được lưu.',None,'Nhấn Hủy trước khi lưu'))
    fail=failure or 'Không thể lưu thông tin. Vui lòng thử lại sau.'
    params='ma,duLieu' if edit else 'duLieu'
    form_params='ma' if edit else ''
    query=f'layChiTiet{obj}(ma)' if edit else f'layDuLieuForm{obj}()'
    result=register(parent,sub,name,f'Cho phép {BASE[parent]["actor"].lower()} {name[0].lower()+name[1:]} trong hệ thống.',
                    post,flow,alts,(6,'Lưu dữ liệu thất bại do lỗi hệ thống, cơ sở dữ liệu hoặc mất kết nối',
                    f'Hệ thống hiển thị “{fail}”. Có thể nhấn “{verb}” để thử lại hoặc chọn “Hủy”.',4),
                    ui_fields or fields,[verb,'Hủy'],query,op+'('+params+')',
                    (f'moForm{op[0].upper()+op[1:]}({form_params})|{op}({params})',
                     f'V hienThiForm{obj}(duLieu)|C kiemTraDuLieu{obj}({params})|C xuLy{op[0].upper()+op[1:]}({params})|V hienThiKetQua(ketQua)'),
                    data,extra=extra,mutation=6)
    result['edit']=edit
    return result


def action(parent,sub,name,op,post,success,data,*,instruction=None,details=None,write=None,
           rules=(),extra='',reverse=None,kind='confirm',confirm=True):
    obj=BASE[parent]['entity']
    info=details or ['Mã mục được chọn','Thông tin hiện tại','Trạng thái']
    instruction=instruction or f'Chọn “{name}” tại mục cần xử lý.'
    if not confirm:
        alts=[(2,c,f'Hệ thống hiển thị “{msg}”. Không thay đổi danh sách.',None,bad) for c,msg,bad in rules]
        alts.append((1,'Chỉ xem sản phẩm, không nhấn biểu tượng yêu thích','Hệ thống giữ nguyên danh sách yêu thích.',None,'Không nhấn Yêu thích'))
        return register(parent,sub,name,f'Cho phép {BASE[parent]["actor"].lower()} {name[0].lower()+name[1:]}.',
            post,['A '+instruction,'S Kiểm tra sản phẩm và tài khoản hiện tại.','S '+(write or post),'S Hiển thị thông báo “'+success+'”.'],
            alts,(3,'Không lưu được thay đổi','Hệ thống thông báo lỗi và giữ trạng thái trước thao tác. Có thể thử lại.',1),
            info,[name,'Quay lại'],f'layChiTiet{obj}(ma)',op+'(ma)',
            (op+'(ma)',f'C kiemTra{obj}(ma)|C xuLy{op[0].upper()+op[1:]}(ma)|V hienThiKetQua(ketQua)'),
            data,kind='table',extra=extra,mutation=3)
    flow=['A '+instruction,
          'S Hiển thị '+', '.join(info)+' và '+('hộp thoại xác nhận thao tác.' if confirm else 'các lựa chọn xử lý.'),
          'A '+('Nhấn “Xác nhận”.' if confirm else 'Chọn giá trị cần thay đổi và nhấn “Lưu”.'),
          'S Kiểm tra mục được chọn và điều kiện thực hiện thao tác.',
          'S '+(write or post),
          'S Hiển thị thông báo “'+success+'” và cập nhật giao diện.']
    alts=[(4,c,f'Hệ thống hiển thị “{msg}”. Không thực hiện thay đổi.',None,bad) for c,msg,bad in rules]
    alts.append((3,'Chọn “Hủy”','Hệ thống đóng hộp thoại hoặc biểu mẫu, giữ nguyên dữ liệu và quay lại danh sách.',None,'Nhấn Hủy'))
    if reverse:
        alts.append((3,reverse[0],reverse[1],4,reverse[2]))
    return register(parent,sub,name,f'Cho phép {BASE[parent]["actor"].lower()} {name[0].lower()+name[1:]}.',
        post,flow,alts,(5,'Thao tác thất bại do lỗi hệ thống, cơ sở dữ liệu hoặc mất kết nối',
        'Hệ thống hiển thị “Không thể '+name[0].lower()+name[1:]+'. Vui lòng thử lại sau”. Kiểm tra lại trạng thái trước khi thử lại hoặc chọn “Hủy”.',1),
        info,['Xác nhận','Hủy'],f'layChiTiet{obj}(ma)',op+'(ma,luaChon)',
        (f'chon{op[0].upper()+op[1:]}(ma)|{op}(ma,luaChon)',
         f'V hienThiXacNhan(thongTin)|C kiemTraDieuKien(ma,luaChon)|C xuLy{op[0].upper()+op[1:]}(ma)|V hienThiKetQua(ketQua)'),
        data,kind=kind,extra=extra,mutation=5)


def view(parent,sub,name,op,fields,data,*,extra='',entry=None,empty='Chưa có dữ liệu phù hợp.'):
    obj=BASE[parent]['entity']
    return register(parent,sub,name,f'Cho phép {BASE[parent]["actor"].lower()} {name[0].lower()+name[1:]}.',
        'Thông tin theo yêu cầu được hiển thị; thao tác xem không làm thay đổi dữ liệu nghiệp vụ.',
        ['A '+(entry or f'Chọn “{name}” tại mục cần xem.'),
         'S Truy vấn dữ liệu theo mục đã chọn.',
         'S Hiển thị '+', '.join(fields)+'.'],
        [(2,'Không có dữ liệu phù hợp',f'Hệ thống hiển thị “{empty}”. Có thể chọn mục khác.',1,'Chọn mục chưa có dữ liệu'),
         (1,'Chọn “Quay lại”','Hệ thống trở về danh sách trước đó.',None,'Nhấn Quay lại')],
        (2,'Không tải được dữ liệu do lỗi hệ thống hoặc mất kết nối','Hệ thống hiển thị “Không thể tải dữ liệu. Vui lòng thử lại sau”. Có thể tải lại hoặc quay về danh sách.',1),
        fields,['Tải lại','Quay lại'],op+'(ma)',None,
        (op+'(ma)',f'C xuLyDuLieu{obj}(duLieu)|V hienThi{obj}(duLieu)'),data,kind='table',extra=extra,mutation=None)


# UC12 - Each profile operation has a separate form and validation rules.
form(12,1,'Cập nhật thông tin cá nhân',['Họ tên','Số điện thoại','Năm sinh'],'capNhatThongTinCaNhan',
     'Thông tin cá nhân được cập nhật cho đúng tài khoản và hiển thị trên trang Tài khoản.',
     'Đã cập nhật thông tin tài khoản.','Họ tên: Nguyễn An; năm sinh: 2000',
     [rule('Họ tên bỏ trống','Họ tên không được để trống.','Họ tên: rỗng'),
      rule('Năm sinh ngoài khoảng cho phép','Năm sinh không hợp lệ.','Năm sinh: 2100')],edit=True)
form(12,2,'Tải ảnh đại diện',['Ảnh JPG, PNG hoặc WebP'],'taiAnhDaiDien',
     'Ảnh đại diện hợp lệ được lưu và hiển thị ở tài khoản hiện tại.','Đã cập nhật ảnh đại diện.',
     'Ảnh avatar-test.jpg; 400 KB; 800 x 800 điểm ảnh',
     [rule('Ảnh vượt 512 KB','Chọn ảnh JPG, PNG hoặc WebP tối đa 512 KB.','Ảnh JPG: 1 MB'),
      rule('Tệp không phải định dạng ảnh được hỗ trợ','Chọn ảnh JPG, PNG hoặc WebP tối đa 512 KB.','Tệp avatar-test.pdf'),
      rule('Kích thước ảnh vượt giới hạn','Ảnh phải là JPG, PNG hoặc WebP và không quá 2048 x 2048.','Ảnh PNG: 3000 x 3000 điểm ảnh')],
     entry='Chọn “Tải ảnh đại diện”.',input_action='Chọn ảnh đại diện từ thiết bị.',failure='Chưa lưu được ảnh đại diện.')
form(12,3,'Cập nhật hồ sơ da',['Hồ sơ đang dùng','Loại da','Vấn đề da','Độ nhạy cảm','Ngân sách'],'capNhatHoSoDa',
     'Hồ sơ da đang dùng được cập nhật và sử dụng cho các lần gợi ý tiếp theo.',
     'Đã cập nhật hồ sơ làn da thành công.','Loại da: dầu; vấn đề: thiếu ẩm; ngân sách: 500000',
     [rule('Chưa chọn loại da','Vui lòng chọn loại da.','Loại da: chưa chọn')],edit=True,extra='Có hồ sơ da thuộc tài khoản cần cập nhật. ')
form(12,4,'Đổi mật khẩu',['Mật khẩu mới','Xác nhận mật khẩu'],'doiMatKhau',
     'Mật khẩu mới được băm và lưu cho tài khoản hiện tại.','Đã đổi mật khẩu thành công.',
     'Mật khẩu mới và xác nhận: Abcd@1234',
     [rule('Chưa nhập đủ thông tin','Vui lòng nhập mật khẩu mới và xác nhận mật khẩu.','Mật khẩu xác nhận: rỗng'),
      rule('Mật khẩu mới dưới 6 ký tự','Mật khẩu mới phải có ít nhất 6 ký tự.','Mật khẩu mới: Ab1@x'),
      rule('Hai mật khẩu không khớp','Xác nhận mật khẩu không khớp.','Mật khẩu: Abcd@1234; xác nhận: Abcd@1235')],entry='Chọn “Đổi mật khẩu”.')

# UC15 - favorite membership changes, not product CRUD.
action(15,1,'Thêm sản phẩm yêu thích','themYeuThich','Sản phẩm được thêm vào danh sách yêu thích của tài khoản.',
       'Đã lưu vào yêu thích.','Mã sản phẩm: SP_TEST_01; chưa được yêu thích',
       instruction='Nhấn biểu tượng “Yêu thích” ở sản phẩm chưa được lưu.',details=['Mã sản phẩm','Tên sản phẩm','Trạng thái yêu thích'],
       rules=[rule('Sản phẩm không còn khả dụng','Sản phẩm không còn khả dụng.','Sản phẩm vừa bị ẩn')],confirm=False,kind='table')
action(15,2,'Bỏ sản phẩm yêu thích','boYeuThich','Sản phẩm không còn nằm trong danh sách yêu thích của tài khoản.',
       'Đã bỏ khỏi yêu thích.','Mã sản phẩm: SP_TEST_01; đang được yêu thích',
       instruction='Nhấn “Bỏ yêu thích” ở sản phẩm cần bỏ lưu.',details=['Mã sản phẩm','Tên sản phẩm','Trạng thái yêu thích'],confirm=False,kind='table')

# UC16 - cart mutations and its included ingredient-analysis operation.
form(16,1,'Thêm sản phẩm vào giỏ',['Mã sản phẩm','Số lượng'],'themVaoGio',
     'Sản phẩm được thêm vào giỏ và tổng tiền được cập nhật.','Đã thêm sản phẩm vào giỏ hàng.',
     'Mã sản phẩm: SP_TEST_01; số lượng: 2; tồn kho: 5',
     [rule('Sản phẩm đã hết hàng','Sản phẩm hiện đã tạm hết hàng.','Tồn kho: 0'),
      rule('Số lượng vượt tồn kho','Số lượng vượt quá tồn kho hiện có.','Số lượng: 6; tồn kho: 5')],
     entry='Chọn sản phẩm và nhấn “Thêm vào giỏ”.',input_action='Chọn số lượng cần mua.')
form(16,2,'Cập nhật số lượng trong giỏ',['Sản phẩm trong giỏ','Số lượng mới'],'capNhatSoLuongGio',
     'Số lượng và tổng tiền của giỏ hàng được cập nhật.','Đã cập nhật giỏ hàng.',
     'Số lượng mới: 3; tồn kho: 5',
     [rule('Số lượng vượt tồn kho','Số lượng vượt quá tồn kho hiện có.','Số lượng: 6; tồn kho: 5'),
      rule('Sản phẩm không còn bán','Sản phẩm không còn khả dụng.','Mã sản phẩm vừa ngừng bán')],edit=True,entry='Chọn ô số lượng của sản phẩm cần thay đổi.',extra='Giỏ có sản phẩm cần cập nhật. ')
action(16,3,'Xóa sản phẩm khỏi giỏ','xoaKhoiGio','Sản phẩm được bỏ khỏi giỏ; tổng tiền được tính lại.',
       'Đã xóa sản phẩm khỏi giỏ hàng.','Xóa SP_TEST_01 đang có số lượng 2',details=['Mã sản phẩm','Tên sản phẩm','Số lượng','Thành tiền'],extra='Giỏ có sản phẩm cần xóa. ')
view(16,4,'Kiểm tra xung đột thành phần','phanTichXungDotGio',['Danh sách sản phẩm','Cặp thành phần cần lưu ý','Mức cảnh báo','Hướng dẫn sử dụng'],
     'Hai mã sản phẩm thử nghiệm thuộc cặp xung đột đã cấu hình',entry='Chọn xem mục “Lưu ý thành phần” trong giỏ hàng.',
     empty='Không có cảnh báo cần hiển thị cho giỏ hàng này.')

# UC18 - four distinct customer-order goals.
view(18,1,'Theo dõi trạng thái đơn hàng','theoDoiDonHang',['Mã đơn','Sản phẩm','Tổng tiền','Trạng thái đơn','Trạng thái thanh toán'],
     'Mã đơn thử nghiệm thuộc tài khoản hiện tại',extra='Có ít nhất một đơn hàng thuộc tài khoản. ')
action(18,2,'Hủy đơn hàng của tôi','huyDonCuaKhach','Đơn hợp lệ được hủy; tồn kho được hoàn theo quy trình.',
       'Đã hủy đơn hàng.','Đơn Chờ xử lý; lý do: thay đổi nhu cầu',
       instruction='Chọn “Hủy đơn” ở đơn cần hủy, nhập lý do hủy.',details=['Mã đơn','Trạng thái đơn','Lý do hủy'],
       rules=[rule('Đơn không còn ở trạng thái cho phép hủy','Đơn hàng đã ở trạng thái không thể hủy.','Đơn Đang giao'),
              rule('Chưa chọn lý do hủy','Vui lòng chọn lý do hủy đơn hàng.','Lý do hủy: rỗng')],extra='Đơn hàng thuộc tài khoản hiện tại. ')
action(18,3,'Mua lại đơn hàng','muaLaiDonHang','Các sản phẩm còn khả dụng của đơn cũ được đưa vào giỏ theo giá hiện tại.',
       'Đã thêm sản phẩm mua lại vào giỏ hàng.','Đơn cũ có SP_TEST_01 còn hàng',details=['Mã đơn cũ','Sản phẩm còn bán','Giá hiện tại','Số lượng'],
       rules=[rule('Sản phẩm không còn bán hoặc hết hàng','Sản phẩm không còn khả dụng để mua lại.','Tất cả sản phẩm trong đơn cũ đã ngừng bán')],extra='Đơn cũ thuộc tài khoản hiện tại. ')
action(18,4,'Thanh toán lại đơn hàng','thanhToanLaiDonHang','Khách được chuyển đến bước thanh toán lại của đơn đủ điều kiện.',
       'Đã tạo yêu cầu thanh toán lại.','Đơn trực tuyến thuộc tài khoản; chưa thanh toán và chưa hết thời hạn',details=['Mã đơn','Tổng tiền','Phương thức','Trạng thái thanh toán'],
       rules=[rule('Đơn đã thanh toán hoặc không còn được thanh toán lại','Đơn hàng không đủ điều kiện thanh toán lại.','Đơn đã thanh toán')],extra='Đơn trực tuyến thuộc tài khoản hiện tại. ')

# UC28 - viewing and changing a status are independent use cases.
view(28,1,'Xem chi tiết đơn hàng','layChiTietDonHang',['Mã đơn','Khách hàng','Thông tin nhận hàng','Sản phẩm','Tổng tiền','Trạng thái'],
     'Mã đơn thử nghiệm hiện có',extra='Hệ thống có đơn hàng cần xem. ')
form(28,2,'Cập nhật trạng thái đơn hàng',['Mã đơn','Trạng thái hiện tại','Trạng thái mới','Lý do hủy nếu có'],'capNhatTrangThaiDon',
     'Trạng thái đơn và dữ liệu liên quan được cập nhật theo chuyển trạng thái hợp lệ.',
     'Đã cập nhật trạng thái đơn hàng.','Đơn COD: Chờ xử lý sang Đã xác nhận',
     [rule('Đơn trực tuyến chưa đối soát','Đơn thanh toán online chưa được đối soát.','Đơn QR: chưa thanh toán'),
      rule('Hủy đơn nhưng chưa nhập lý do','Vui lòng chọn lý do hủy đơn hàng.','Trạng thái mới: Đã hủy; lý do: rỗng')],edit=True,extra='Có đơn hàng cần cập nhật. ')

# UC29 - the four child nodes shown in the user's product-management diagram.
PRODUCT_FIELDS=['Mã sản phẩm','Tên sản phẩm','Thương hiệu','Danh mục','Giá bán','Giá thị trường','Dung tích','Loại da','Thành phần','Mô tả','Ảnh']
PRODUCT_RULES=[rule('Bỏ trống tên sản phẩm','Tên sản phẩm là bắt buộc.','Tên sản phẩm: rỗng'),
               rule('Giá bán không hợp lệ','Giá bán phải lớn hơn 0.','Giá bán: 0'),
               rule('Giá thị trường không hợp lệ','Giá thị trường phải lớn hơn 0 nếu được nhập.','Giá thị trường: -1000'),
               rule('Tên sản phẩm đã tồn tại','Tên sản phẩm đã tồn tại. Vui lòng nhập tên khác.','Tên trùng với sản phẩm đang có')]
form(29,1,'Thêm sản phẩm',PRODUCT_FIELDS,'themSanPham',
     'Sản phẩm mới được lưu thành công và xuất hiện trong danh sách sản phẩm.',
     'Đã thêm sản phẩm thành công.','Tên: Sữa rửa mặt thử nghiệm A; giá bán: 150000; mã mới',PRODUCT_RULES,
     failure='Không thể thêm sản phẩm. Vui lòng thử lại.',ui_fields=['Mã sản phẩm','Tên sản phẩm','Thương hiệu / Danh mục','Giá bán / Giá thị trường','Thành phần / Mô tả','Ảnh'])
form(29,2,'Sửa sản phẩm',PRODUCT_FIELDS,'suaSanPham',
     'Thông tin sản phẩm được cập nhật và hiển thị đúng trong danh sách.',
     'Đã cập nhật sản phẩm thành công.','SP_TEST_01; tên mới: Sữa rửa mặt thử nghiệm B; giá: 160000',PRODUCT_RULES,
     edit=True,entry='Chọn “Sửa” ở sản phẩm cần chỉnh sửa.',failure='Không thể cập nhật sản phẩm. Vui lòng thử lại.',
     extra='Có sản phẩm cần chỉnh sửa trong danh sách. ',ui_fields=['Mã sản phẩm (chỉ đọc)','Tên sản phẩm','Thương hiệu / Danh mục','Giá bán / Giá thị trường','Thành phần / Mô tả','Ảnh hiện tại / Ảnh mới'])
action(29,3,'Xóa sản phẩm','xoaMemSanPham',
       'Sản phẩm được xóa mềm bằng cách chuyển sang trạng thái không hoạt động; dữ liệu lịch sử được giữ lại.',
       'Đã xóa sản phẩm.','SP_TEST_01 đang hiển thị',details=['Mã sản phẩm','Tên sản phẩm','Trạng thái hiện tại'],
       write='Thực hiện xóa mềm: chuyển sản phẩm sang trạng thái không hoạt động.',extra='Có sản phẩm cần xóa trong danh sách. ')
action(29,4,'Ẩn hoặc hiện sản phẩm','doiHienThiSanPham',
       'Trạng thái hiển thị sản phẩm được cập nhật theo lựa chọn; dữ liệu sản phẩm được giữ lại.',
       'Đã cập nhật trạng thái hiển thị sản phẩm.','SP_TEST_01: đang hiển thị; chọn Ẩn',
       instruction='Chọn “Ẩn” ở sản phẩm đang hiển thị.',details=['Mã sản phẩm','Tên sản phẩm','Trạng thái hiển thị'],
       reverse=('Chọn “Hiện” ở sản phẩm đang bị ẩn','Hệ thống đặt trạng thái đích là hiển thị.','SP_TEST_01: đang ẩn; chọn Hiện'),extra='Có sản phẩm cần thay đổi hiển thị. ')

# UC30, UC31, UC32 - replies, moderation and read-only history stay separate.
form(30,1,'Phản hồi đánh giá',['Mã đánh giá','Nội dung đánh giá','Nội dung phản hồi'],'phanHoiDanhGia',
     'Phản hồi của cửa hàng được lưu và hiển thị dưới đúng đánh giá.',
     'Đã phản hồi đánh giá.','Đánh giá DG_TEST_01; phản hồi: Cảm ơn bạn đã chia sẻ.',
     [rule('Phản hồi quá 1000 từ','Nội dung phản hồi không được vượt quá 1000 từ.','Nội dung gồm 1001 từ')],
     entry='Chọn đánh giá cần phản hồi.',input_action='Nhập nội dung trả lời đánh giá.',extra='Có đánh giá cần phản hồi. ')
form(31,1,'Trả lời câu hỏi sản phẩm',['Sản phẩm','Nội dung câu hỏi','Nội dung trả lời'],'traLoiCauHoi',
     'Câu trả lời được lưu và hiển thị cho đúng câu hỏi sản phẩm.',
     'Đã trả lời câu hỏi.','Câu hỏi CH_TEST_01; trả lời: Bạn vui lòng xem hướng dẫn sử dụng.',
     [rule('Nội dung trả lời bỏ trống','Vui lòng nhập nội dung trả lời.','Nội dung trả lời: rỗng')],
     entry='Chọn câu hỏi cần trả lời.',input_action='Nhập nội dung trả lời câu hỏi.',extra='Có câu hỏi sản phẩm cần trả lời. ')
action(31,2,'Ẩn câu hỏi','anCauHoi','Câu hỏi được đặt ở trạng thái ẩn và không hiển thị công khai.',
       'Đã ẩn câu hỏi.','Câu hỏi CH_TEST_01 đang hiển thị',details=['Mã câu hỏi','Sản phẩm','Nội dung câu hỏi'],extra='Có câu hỏi cần ẩn. ')
form(32,1,'Trả lời tin nhắn khách hàng',['Khách hàng','Tin nhắn gần nhất','Nội dung trả lời'],'traLoiTinNhan',
     'Tin nhắn phản hồi được lưu vào đúng hội thoại và hiển thị cho khách hàng.',
     'Đã gửi phản hồi cho khách hàng.','KH_TEST_01; nội dung: Cửa hàng đã nhận yêu cầu hỗ trợ của bạn.',
     [rule('Tin nhắn trả lời bỏ trống','Vui lòng nhập nội dung tin nhắn.','Nội dung: chỉ có khoảng trắng')],
     entry='Chọn hội thoại cần trả lời.',input_action='Nhập nội dung trả lời khách hàng.',extra='Có hội thoại khách hàng cần xử lý. ')
view(32,2,'Xem lịch sử hội thoại','layLichSuHoiThoai',['Khách hàng','Tin nhắn khách','Tin nhắn nhân viên','Thời gian gửi'],
     'Hội thoại của KH_TEST_01 có ít nhất 2 tin nhắn',entry='Chọn hội thoại cần xem lịch sử.')

# UC33 - products pinned in live, deal creation and deal removal.
action(33,1,'Ghim sản phẩm trong live','ghimSanPhamLive','Sản phẩm được ghim và hiển thị cho người xem trong đúng phiên.',
       'Đã ghim sản phẩm.','Phiên LIVE_TEST_01; sản phẩm SP_TEST_01 thuộc phiên',
       details=['Mã phiên','Mã sản phẩm','Tên sản phẩm'],rules=[rule('Sản phẩm không thuộc phiên','Sản phẩm không thuộc phiên livestream.','Chọn sản phẩm ngoài phiên')],
       extra='Nhân viên được phân công điều hành phiên. ')
form(33,2,'Thêm deal trong live',['Sản phẩm','Giá ưu đãi','Số lượng','Thời gian bắt đầu','Thời gian kết thúc'],'themDealLive',
     'Deal được lưu và hiển thị trong phiên theo thời gian có hiệu lực.',
     'Đã thêm ưu đãi trong phiên live.','SP_TEST_01; giá ưu đãi: 120000; số lượng: 10',
     [rule('Giá hoặc số lượng không hợp lệ','Giá và số lượng ưu đãi phải hợp lệ.','Giá: 0; số lượng: 0'),
      rule('Thời gian kết thúc trước bắt đầu','Thời gian ưu đãi không hợp lệ.','Bắt đầu: 14:00; kết thúc: 13:00')],extra='Nhân viên được phân công điều hành phiên. ')
action(33,3,'Xóa deal trong live','xoaDealLive','Deal được xóa khỏi danh sách ưu đãi của phiên.',
       'Đã xóa ưu đãi trong phiên live.','Deal DEAL_TEST_01 thuộc LIVE_TEST_01',details=['Mã phiên','Mã deal','Sản phẩm','Giá ưu đãi'],extra='Có deal cần xóa trong phiên được phân công. ')

# UC35 - one CRUD goal per child; the form states account-type-specific fields.
USER_FIELDS=['Loại tài khoản','Họ tên','Email','Mật khẩu','Vai trò nếu là nhân viên']
USER_RULES=[rule('Thiếu họ tên','Vui lòng nhập họ tên khách hàng.','Họ tên: rỗng'),
            rule('Email sai định dạng','Email khách hàng không hợp lệ.','Email: abc@'),
            rule('Email đã có tài khoản','Email này đã có tài khoản đăng nhập.','Email đã được sử dụng')]
form(35,1,'Thêm người dùng',USER_FIELDS,'themNguoiDung','Tài khoản mới được lưu và xuất hiện đúng danh sách khách hàng hoặc nhân viên.',
     'Đã lưu thông tin người dùng.','Loại: khách hàng; họ tên: Nguyễn An; email: khachhang.test@example.com; mật khẩu: Abcd@1234',
     USER_RULES+[rule('Nhân viên chưa được chọn vai trò','Vui lòng nhập đầy đủ họ tên, email và vai trò.','Loại: nhân viên; vai trò: chưa chọn')],
     entry='Chọn tab “Khách hàng” hoặc “Nhân viên”, rồi nhấn “Thêm”.')
form(35,2,'Sửa người dùng',['Mã tài khoản','Họ tên','Email','Mật khẩu mới nếu muốn đổi','Vai trò nếu là nhân viên'],'suaNguoiDung','Thông tin tài khoản được cập nhật; mật khẩu chỉ đổi khi có nhập mật khẩu mới.',
     'Đã lưu thông tin người dùng.','KH_TEST_01; họ tên mới: Nguyễn An B; để trống mật khẩu nếu không đổi',USER_RULES,
     edit=True,entry='Chọn “Sửa” ở người dùng cần chỉnh sửa.',extra='Có tài khoản cần chỉnh sửa. ')
action(35,3,'Xóa người dùng','xoaNguoiDung','Tài khoản được chọn được xóa theo loại tài khoản; không xóa tài khoản quản trị đang sử dụng.',
       'Đã xóa người dùng.','Chọn tài khoản thử nghiệm khác tài khoản quản trị hiện tại',details=['Mã tài khoản','Họ tên','Email','Loại tài khoản'],
       rules=[rule('Chọn xóa chính tài khoản quản trị đang dùng','Không thể tự xóa chính tài khoản admin đang đăng nhập.','Mã nhân viên trùng tài khoản hiện tại')],extra='Có tài khoản cần xóa. ')

# UC36 - category hierarchy rules are explicit, not generic CRUD branches.
CAT_RULES=[rule('Tên danh mục bỏ trống','Vui lòng nhập tên danh mục.','Tên danh mục: rỗng'),
           rule('Tên danh mục đã tồn tại','Tên danh mục đã tồn tại. Vui lòng nhập tên khác.','Tên trùng danh mục hiện có')]
form(36,1,'Thêm danh mục',['Tên danh mục','Danh mục cha'],'themDanhMuc','Danh mục mới được lưu và xuất hiện trong cây danh mục.',
     'Đã lưu danh mục.','Tên: Chăm sóc da thử nghiệm; danh mục cha hợp lệ',CAT_RULES)
form(36,2,'Sửa danh mục',['Mã danh mục','Tên danh mục','Danh mục cha'],'suaDanhMuc','Thông tin danh mục được cập nhật; cây phân cấp không phát sinh vòng lặp.',
     'Đã lưu danh mục.','DM_TEST_01; đổi tên; giữ danh mục cha hợp lệ',
     CAT_RULES+[rule('Chọn chính nó hoặc danh mục con làm cha','Không thể chọn danh mục con làm danh mục cha (lỗi vòng lặp phân cấp).','Danh mục cha là danh mục con của mục đang sửa')],edit=True,extra='Có danh mục cần chỉnh sửa. ')
action(36,3,'Xóa danh mục','xoaDanhMuc','Danh mục không còn ràng buộc được xóa khỏi cây danh mục.',
       'Đã xóa danh mục.','Danh mục lá DM_TEST_01 không còn sản phẩm',details=['Mã danh mục','Tên danh mục','Danh mục cha'],
       rules=[rule('Danh mục còn danh mục con','Không thể xóa danh mục cha khi vẫn còn danh mục con trực thuộc.','Danh mục cha có 2 danh mục con'),
              rule('Danh mục còn sản phẩm','Không thể xóa danh mục lá đang có sản phẩm.','Danh mục có 3 sản phẩm')],extra='Có danh mục cần xóa. ')

# UC37 - voucher create/update/delete with separate validation scenarios.
VOUCHER_FIELDS=['Mã voucher','Tên voucher','Loại giảm','Giá trị giảm','Đơn tối thiểu','Số lượng','Ngày bắt đầu','Ngày kết thúc','Trạng thái']
VOUCHER_RULES=[rule('Thiếu mã hoặc tên voucher','Mã voucher và tên voucher là bắt buộc.','Tên voucher: rỗng'),
              rule('Mã có ký tự không hợp lệ','Mã voucher chỉ được chứa chữ in hoa, số, dấu gạch ngang hoặc gạch dưới.','Mã: VI 10'),
              rule('Giá trị giảm không dương','Giá trị giảm phải lớn hơn 0.','Giá trị giảm: 0'),
              rule('Phần trăm giảm vượt giới hạn','Voucher theo phần trăm chỉ được từ 1 đến 100.','Loại: phần trăm; giá trị: 101'),
              rule('Ngày bắt đầu sau ngày kết thúc','Thời gian bắt đầu phải sớm hơn hoặc bằng thời gian kết thúc.','Bắt đầu: 30/11/2026; kết thúc: 01/11/2026'),
              rule('Mã voucher trùng','Mã voucher đã tồn tại.','Mã voucher đang có trong hệ thống')]
form(37,1,'Thêm voucher',VOUCHER_FIELDS,'themVoucher','Voucher mới được lưu và hiển thị trong danh sách khuyến mãi.',
     'Đã lưu voucher.','Mã: TEST10; tên: Ưu đãi thử nghiệm; giảm 10%; số lượng: 100; thời gian hợp lệ',VOUCHER_RULES,
     ui_fields=['Mã / Tên voucher','Loại giảm / Giá trị giảm','Đơn tối thiểu','Số lượng','Ngày bắt đầu / Ngày kết thúc','Trạng thái'])
form(37,2,'Sửa voucher',VOUCHER_FIELDS,'suaVoucher','Thông tin voucher được cập nhật và lưu thành công.',
     'Đã lưu voucher.','Voucher TEST10; đổi giảm từ 10% thành 15%; số lượng: 100',
     VOUCHER_RULES+[rule('Số lượng nhỏ hơn số lượt đã dùng','Số lượng không được nhỏ hơn số lượt đã dùng.','Số lượng: 5; đã dùng: 10')],edit=True,extra='Có voucher cần chỉnh sửa. ',
     ui_fields=['Mã / Tên voucher','Loại giảm / Giá trị giảm','Đơn tối thiểu','Số lượng / Đã dùng','Ngày bắt đầu / Ngày kết thúc','Trạng thái'])
action(37,3,'Xóa voucher','xoaVoucher','Voucher được chọn được xóa khỏi danh sách quản lý.',
       'Đã xóa voucher.','Voucher thử nghiệm TEST10',details=['Mã voucher','Tên voucher','Giá trị giảm','Thời gian áp dụng'],extra='Có voucher cần xóa. ')

# UC38 - campaign validation follows FlashSaleCampaign::validateCampaign.
FLASH_FIELDS=['Tên chương trình','Thời gian bắt đầu','Thời gian kết thúc','Sản phẩm tham gia','Giá Flash Sale','Trạng thái']
FLASH_RULES=[rule('Tên chương trình bỏ trống','Tên chiến dịch Flash Sale không được để trống.','Tên chương trình: rỗng'),
             rule('Thời gian không hợp lệ','Thời gian kết thúc phải lớn hơn thời gian bắt đầu.','Bắt đầu: 30/11/2026; kết thúc: 29/11/2026'),
             rule('Chưa chọn sản phẩm','Chiến dịch Flash Sale phải có ít nhất một sản phẩm tham gia.','Danh sách sản phẩm: trống'),
             rule('Giá Flash Sale không thấp hơn giá bán','Giá Flash Sale phải nhỏ hơn giá niêm yết của sản phẩm.','Giá Flash Sale: 160000; giá bán: 150000')]
form(38,1,'Tạo Flash Sale',FLASH_FIELDS,'taoFlashSale','Chương trình Flash Sale mới cùng các sản phẩm tham gia được lưu.',
     'Tạo mới chiến dịch Flash Sale thành công.','Tên: Flash Sale thử nghiệm; SP_TEST_01; giá: 120000; giá bán: 150000; thời gian hợp lệ',FLASH_RULES)
form(38,2,'Sửa Flash Sale',FLASH_FIELDS,'suaFlashSale','Thông tin và giá ưu đãi của chương trình được cập nhật.',
     'Cập nhật chiến dịch Flash Sale thành công.','Đổi giá SP_TEST_01 từ 120000 sang 110000',FLASH_RULES,edit=True,extra='Có chương trình cần chỉnh sửa. ')
action(38,3,'Bật hoặc tắt Flash Sale','doiTrangThaiFlashSale','Trạng thái kích hoạt của chương trình được cập nhật.',
       'Đã cập nhật trạng thái chiến dịch Flash Sale.','Chương trình đang tắt; chọn Bật',details=['Mã chương trình','Tên chương trình','Thời gian','Đang kích hoạt'],
       reverse=('Chọn “Tắt” ở chương trình đang bật','Hệ thống đặt trạng thái đích là không kích hoạt.','Chương trình đang bật; chọn Tắt'),extra='Có chương trình cần thay đổi trạng thái. ')
action(38,4,'Xóa Flash Sale','xoaFlashSale','Chương trình đủ điều kiện được xóa khỏi danh sách Flash Sale.',
       'Đã xóa chiến dịch Flash Sale thành công.','Chương trình thử nghiệm thỏa điều kiện xóa',details=['Mã chương trình','Tên chương trình','Thời gian','Trạng thái'],
       rules=[rule('Chương trình không đủ điều kiện xóa','Chương trình không thể xóa ở trạng thái hiện tại.','Chọn chương trình bị chặn bởi điều kiện xóa')],extra='Có chương trình cần xóa. ')

# UC40 - three moderation commands, not branches of one compound scenario.
action(40,1,'Duyệt đánh giá','duyetDanhGia','Đánh giá được duyệt và hiển thị công khai.',
       'Đã duyệt đánh giá.','Đánh giá DG_TEST_01 đang bị ẩn',details=['Mã đánh giá','Khách hàng','Nội dung','Số sao'],extra='Có đánh giá cần duyệt. ')
action(40,2,'Ẩn đánh giá','anDanhGia','Đánh giá được ẩn khỏi trang sản phẩm.',
       'Đã ẩn đánh giá.','Đánh giá DG_TEST_01 đang hiển thị',details=['Mã đánh giá','Khách hàng','Nội dung','Số sao'],extra='Có đánh giá cần ẩn. ')
action(40,3,'Xóa đánh giá','xoaDanhGia','Đánh giá được xóa khỏi hệ thống.',
       'Đã xóa đánh giá.','Đánh giá thử nghiệm DG_TEST_01',details=['Mã đánh giá','Khách hàng','Nội dung','Số sao'],extra='Có đánh giá cần xóa. ')

# UC41 - manual product tags and approval of AI suggestions have different inputs.
form(41,1,'Gắn tag cho sản phẩm',['Mã sản phẩm','Nhóm nhãn','Các nhãn được chọn'],'ganTagSanPham',
     'Nhãn thủ công được lưu cho sản phẩm và được ưu tiên khi sử dụng.',
     'Đã lưu nhãn sản phẩm.','SP_TEST_01; chọn nhãn có trong danh sách chuẩn',
     [rule('Chọn nhãn ngoài danh sách chuẩn','Có nhãn không thuộc danh sách chuẩn, không lưu gì cả. Vui lòng chọn lại từ danh sách.','Tag không tồn tại trong danh sách')],
     entry='Chọn mục “Nhãn sản phẩm” ở sản phẩm cần gắn tag.',extra='Có sản phẩm cần gắn tag. ')
action(41,2,'Duyệt tag đề xuất','duyetTagDeXuat','Kết quả duyệt được lưu; nhãn được áp dụng theo quy tắc ưu tiên nhãn thủ công.',
       'Đã xử lý gợi ý nhãn.','Đề xuất TAG_TEST_01 ở trạng thái chờ duyệt',details=['Sản phẩm','Nhãn hiện tại','Nhãn đề xuất','Căn cứ đề xuất'],
       rules=[rule('Đề xuất không còn chờ duyệt','Gợi ý không còn ở trạng thái chờ duyệt.','Đề xuất đã được xử lý')],
       reverse=('Chọn “Từ chối” đề xuất','Hệ thống lưu trạng thái từ chối, không áp dụng nhãn AI.','Đề xuất đang chờ; chọn Từ chối'),extra='Có đề xuất tag cần xử lý. ')

# UC42 - creating, editing, deleting, state transitions and voucher distribution.
LIVE_FIELDS=['Tiêu đề phiên','Thời gian phát','Ảnh bìa','Thông tin phiên']
LIVE_RULES=[rule('Tiêu đề phiên bỏ trống','Vui lòng nhập tiêu đề cho phiên live.','Tiêu đề: rỗng')]
form(42,1,'Tạo phiên livestream',LIVE_FIELDS,'taoPhienLive','Phiên mới được lưu và xuất hiện trong danh sách livestream.',
     'Đã tạo phiên LiveStream mới thành công!','Tiêu đề: Tư vấn chăm sóc da thử nghiệm; lịch phát hợp lệ',LIVE_RULES)
form(42,2,'Sửa phiên livestream',LIVE_FIELDS,'suaPhienLive','Thông tin phiên livestream được cập nhật.',
     'Đã cập nhật phiên livestream.','LIVE_TEST_01; đổi tiêu đề và lịch phát',LIVE_RULES,edit=True,extra='Có phiên cần chỉnh sửa. ')
action(42,3,'Xóa phiên livestream','xoaPhienLive','Phiên được chọn được xóa khỏi danh sách quản lý.',
       'Đã xóa phiên LiveStream!','Phiên thử nghiệm LIVE_TEST_01',details=['Mã phiên','Tiêu đề','Lịch phát','Trạng thái'],extra='Có phiên cần xóa. ')
form(42,4,'Cập nhật trạng thái livestream',['Mã phiên','Trạng thái hiện tại','Trạng thái mới'],'capNhatTrangThaiLive',
     'Trạng thái phiên được lưu và phản ánh cho người xem.',
     'Đã cập nhật trạng thái phiên livestream.','LIVE_TEST_01: Sẵn sàng sang Đang phát',
     [rule('Chuyển trạng thái không được phép','Chuyển trạng thái phiên không hợp lệ.','Chọn trạng thái không được phép từ trạng thái hiện tại')],edit=True,extra='Có phiên cần điều hành. ')
form(42,5,'Phát voucher trong livestream',['Mã phiên','Voucher','Số lượng phát','Thời gian nhận'],'phatVoucherLive',
     'Đợt voucher được phát trong phiên; người xem đủ điều kiện có thể nhận.',
     'Đã phát voucher trong phiên livestream.','LIVE_TEST_01 đang phát; voucher TEST10 còn hiệu lực',
     [rule('Voucher không tồn tại','Voucher không tồn tại trên hệ thống.','Mã voucher không có trong hệ thống'),
      rule('Voucher không hợp lệ hoặc hết hiệu lực','Voucher không hợp lệ.','Voucher đã hết hạn')],extra='Phiên đang ở trạng thái cho phép phát voucher. ')

# UC43 - configuration and activation are separate goals.
form(43,1,'Thiết lập chiến dịch thưởng',['Video','Thời gian bắt đầu','Thời gian kết thúc','Số xu thưởng','Voucher nếu có'],'thietLapChienDichThuong',
     'Cấu hình chiến dịch thưởng được lưu và gắn với video đã chọn.',
     'Đã lưu chiến dịch thưởng.','Video VIDEO_TEST_01 đã xuất bản; thưởng 10 xu; thời gian hợp lệ',
     [rule('Dữ liệu chiến dịch không hợp lệ','Dữ liệu chiến dịch không hợp lệ.','Chưa chọn video'),
      rule('Thời gian không hợp lệ','Thời gian chiến dịch không hợp lệ.','Ngày kết thúc trước ngày bắt đầu')])
action(43,2,'Bật hoặc tắt chiến dịch thưởng','doiTrangThaiThuong','Trạng thái hoạt động của chiến dịch thưởng được cập nhật.',
       'Đã cập nhật trạng thái chiến dịch thưởng.','Chiến dịch REWARD_TEST_01; chọn Bật',details=['Video','Mã chiến dịch','Phần thưởng','Trạng thái'],
       reverse=('Chọn “Tắt” chiến dịch đang hoạt động','Hệ thống đặt trạng thái đích là không hoạt động.','Chiến dịch đang bật; chọn Tắt'),extra='Có chiến dịch thưởng cần thay đổi trạng thái. ')

# UC44 - do not combine job creation, script approval, publication and cancellation.
form(44,1,'Tạo chiến dịch video',['Tên chiến dịch','Sản phẩm','Nền tảng','Lịch chạy','Chế độ duyệt'],'taoChienDichVideo',
     'Chiến dịch và công việc tạo video được ghi nhận; tiến độ xử lý được hiển thị.',
     'Đã tạo chiến dịch video.','Sản phẩm SP_TEST_01 đủ thông tin; chế độ MANUAL; lịch chạy hợp lệ',
     [rule('Thiếu thông tin hoặc cấu hình không hợp lệ','Dữ liệu campaign không hợp lệ.','Danh sách sản phẩm: trống'),
      rule('Chế độ duyệt không được hỗ trợ','Chế độ duyệt không hợp lệ.','Chế độ: UNKNOWN')],extra='Sản phẩm có đủ thông tin để viết kịch bản. ')
form(44,2,'Duyệt kịch bản video',['Mã công việc','Nội dung kịch bản','Sản phẩm liên quan'],'duyetKichBanVideo',
     'Kịch bản được duyệt; công việc được chuyển tiếp sang các bước dựng video.',
     'Đã duyệt kịch bản video.','Công việc JOB_TEST_01 chờ duyệt; kịch bản đã kiểm tra',
     [rule('Thiếu mã công việc hoặc nội dung','Thiếu job hoặc nội dung kịch bản.','Nội dung kịch bản: rỗng')],
     entry='Chọn “Duyệt kịch bản” ở công việc cần duyệt.',input_action='Đọc và chỉnh sửa kịch bản nếu cần.',extra='Công việc đang chờ duyệt thủ công. ')
action(44,3,'Xuất bản video sản phẩm','xuatBanVideoSanPham','Thông tin xuất bản video được lưu và gắn với sản phẩm được chọn.',
       'Đã xuất bản video sản phẩm.','VIDEO_TEST_01 đã dựng xong; gắn SP_TEST_01',details=['Mã video','Sản phẩm','Video xem trước','Trạng thái xuất bản'],
       rules=[rule('Video chưa sẵn sàng','Video chưa đủ điều kiện xuất bản.','Video đang được dựng')],extra='Có video đã tạo cần xuất bản. ')
action(44,4,'Hủy chiến dịch video','huyChienDichVideo','Chiến dịch được chuyển sang trạng thái hủy khi còn được phép hủy.',
       'Đã hủy chiến dịch video.','Chiến dịch CAM_TEST_01 đang chờ xử lý',details=['Mã chiến dịch','Tên chiến dịch','Trạng thái','Công việc liên quan'],
       rules=[rule('Chiến dịch không còn ở trạng thái được hủy','Chiến dịch không thể hủy ở trạng thái hiện tại.','Chiến dịch đã kết thúc')],extra='Có chiến dịch cần hủy. ')

EXPECTED={12:4,15:2,16:4,18:4,28:2,29:4,30:1,31:2,32:2,33:3,35:3,36:3,37:3,38:4,40:3,41:2,42:5,43:2,44:4}
assert {p:len(v) for p,v in GROUPS.items()}==EXPECTED
CHILDREN=[s for p in sorted(GROUPS) for s in GROUPS[p]]
ATOMIC=[c for s in SPECS for c in (GROUPS[s['n']] if s['n'] in GROUPS else [s])]
assert len(CHILDREN)==57 and len(ATOMIC)==84
assert len({s['code'] for s in ATOMIC})==len(ATOMIC)
