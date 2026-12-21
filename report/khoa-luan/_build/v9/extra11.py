# duoc exec cuoi extra8.py (van ban da o dang cuoi cung): bo cau dan hinh/bang rau ria.
# Moi muc: (cau can bo hoac thay, cau thay the hoac ""). Neu doan rong sau khi bo thi xoa doan.
_RR = [
    # chuong 1 da chot: khong sua cau dan Bang 1.2
    ("Kết quả được tổng hợp trực tiếp từ trang Câu trả lời của Google Form, toàn bộ biểu đồ gốc được trình bày ở Phụ lục A.", "Biểu đồ gốc của toàn bộ câu hỏi ở Phụ lục A."),
    ("Sơ đồ activity mô tả trình tự các bước nghiệp vụ và điểm rẽ nhánh của từng quy trình. Nhóm chọn 4 quy trình tiêu biểu, đại diện cho phân hệ thương mại điện tử, AI tư vấn và Syna - KOC ảo. Các sơ đồ dùng làn bơi (swimlane) để thấy rõ phần việc của người dùng và của hệ thống.", ""),
    ("Mục này trình bày sơ đồ activity của 45 use case chính và các use case con trong Bảng 3.7, từ Hình 3.16 đến Hình 3.97. ", ""),
    (" Luồng chính đi từ trên xuống; mỗi hình thoi quyết định ứng với một luồng thay thế hoặc ngoại lệ trong đặc tả, điều kiện của từng nhánh ghi trong ngoặc vuông. Nhánh lỗi đi tới ô thông báo của Hệ thống rồi quay về bước mà luồng tiếp tục qua một merge node. Mỗi sơ đồ có đúng một trạng thái bắt đầu và một trạng thái kết thúc. Với các use case quản lý gồm nhiều use case con, mỗi use case con có một sơ đồ activity riêng, bám theo đặc tả của use case con đó.", ""),
    ("Sơ đồ dài được tách thành nhiều phần liên tiếp trong cùng một hình, các phần nối với nhau bằng connector ghi chữ cái. Mỗi sơ đồ gồm 2 làn: làn bên trái là tác nhân thực hiện use case, làn bên phải là Hệ thống.", ""),
    ("Các sơ đồ dùng cùng mã UC với mục 3.3. Tác nhân dùng hình người; giao diện dùng ký hiệu boundary; điều khiển dùng hình tròn có mũi tên; thực thể dùng hình tròn có gạch dưới. Các ký hiệu và thanh kích hoạt có màu xanh dương nhạt. Thông điệp nét liền là yêu cầu, nét đứt là dữ liệu trả về.", ""),
    ("Hình 4.84 mô tả đường đi của một yêu cầu trong máy chủ PHP. Bảng 4.1 nêu vai trò của 4 kho dữ liệu.", ""),
    ("Bảng 4.2 mô tả trách nhiệm của từng thành phần trong kiến trúc. ", ""),
    ("Phần này mô tả từng collection nghiệp vụ chính: tên trường, kiểu dữ liệu BSON, ràng buộc và ý nghĩa. ", ""),
    ("Hình 5.3 tóm tắt toàn bộ luồng truy xuất và sinh câu trả lời của chatbot.", ""),
    ("Bảng 5.6 liệt kê đầy đủ 11 luật. ", ""),
    ("Hình 5.4 mô tả luồng xử lý của chức năng quét nhãn.", ""),
    ("Hình 5.5 mô tả luồng dữ liệu ở bước viết kịch bản. ", ""),
    ("Hình 5.6 mô tả quy trình. ", ""),
    ("Bảng 6.89 là kết quả kiểm thử các yêu cầu ở mục 1.4. ", ""),
    (" Bảng 7.2 tóm tắt kết quả nổi bật của từng thực nghiệm, chi tiết được trình bày ở các mục tiếp theo.", ""),
    ("Bảng 7.8 là kết quả chấm mù của mô hình giám khảo. ", ""),
]
_ok, _miss = 0, []
for a_, b_ in _RR:
    hit = 0
    for p in list(body.iter(qn("w:p"))):
        if st(p).upper().startswith("TOC"):
            continue
        t = txt(p)
        i_ = t.find(a_)
        if i_ < 0:
            continue
        char_edit(p, [(i_, i_ + len(a_), b_)])
        if not txt(p).strip() and not list(p.iter(qn("a:blip"))):
            p.getparent().remove(p)
        hit += 1
    if hit:
        _ok += 1
    else:
        _miss.append(a_[:60])
print("bo cau rau ria:", _ok, "/", len(_RR), "khong thay:", _miss)
# ---------- dot 2: ra soat chuong 3 den 7 (2026-12-02 13:10) ----------
_RR2 = [
    (" Bảng 3.6 mô tả vai trò của từng tác nhân.", ""),
    ("Các quy tắc dưới đây được kiểm tra trong code của hệ thống chứ không chỉ ghi trong tài liệu. Cột cuối cho biết lớp hoặc hàm chịu trách nhiệm kiểm tra, để người đọc có thể tra lại mã nguồn.", ""),
    ("Phần AI chỉ hữu ích khi trả lời đúng với dữ liệu cửa hàng và không gây rủi ro cho khách. Bảng dưới nêu các yêu cầu đặt ra cho tích hợp AI và cách hệ thống đáp ứng.", ""),
    (" (câu 1, 13)", ""), (" (câu 8, 14)", ""), ("(câu 12, Hình", "(Hình"),
    (" Các hình tiếp theo phân rã từng nhóm với thuộc tính đầy đủ.", ""),
    (" Bảng 4.3 trình bày các collection chính và trường dữ liệu tiêu biểu.", ""),
    ("Giao diện được phác thảo ở mức wireframe để thể hiện thông tin, vị trí điều khiển và thao tác chính của từng use case. Các bản phác thảo dùng đường viền đơn giản, nội dung tiếng Việt và dữ liệu minh họa. Hình chụp kết quả hiện thực tiếp tục được trình bày ở chương 6.", ""),
    (" Bảng 5.1 tóm tắt các bộ này, các mục sau trình bày công thức của từng bộ.", ""),
    (" Bảng 5.2 liệt kê 6 chế độ mà bộ gợi ý tự chọn theo dữ liệu của khách.", ""),
    (" Hình 5.2 mô tả trình tự này.", ""),
    (" Các giới hạn được ghi ở Bảng 5.5.", ""),
    (" Bảng 5.8 nêu cấu hình.", ""),
    (" Bảng 6.1 ghi cấu hình máy.", ""),
    (" Bảng 6.2 liệt kê công cụ đã dùng.", ""),
    ("Phiên bản dưới đây lấy từ các tệp cấu hình của dự án. ", ""),
    ("Bảng 6.3 liệt kê nền tảng và thư viện chính; cột phiên bản ghi thêm bản đang chạy thực tế,", "Cột phiên bản trong bảng nền tảng ghi thêm bản đang chạy thực tế,"),
    (" Phần này trình bày các màn hình tiêu biểu, nhóm theo phân hệ để đối chiếu với thiết kế ở mục 4.4.", ""),
    (" Bảng 6.4 tổng hợp kết quả các lượt chạy gần nhất.", ""),
    ("Bảng 6.4 cho thấy các thành phần quan trọng", "Các thành phần quan trọng"),
    (" Bảng 6.5 tổng hợp kết quả các lượt kiểm tra đã chạy trên phiên bản hiện tại.", ""),
    (" Cột Trạng thái ghi kết quả chạy trên phiên bản hiện tại, gồm Đạt, Không đạt hoặc Chưa chạy.", ""),
    (" Kết quả sau khi sửa ở Bảng 6.6.", ""),
    ("Bảng 7.1 đối chiếu các nhóm yêu cầu đã khảo sát ở chương 1 với chức năng đã hiện thực và nơi kiểm chứng trong báo cáo.", ""),
    ("Phần này đánh giá định lượng 8 thành phần AI của hệ thống. Các thành phần gồm bộ định tuyến ý định, công cụ đồ thị của chatbot, truy xuất RAG, mô hình gợi ý cộng tác, hiệu năng phân tích giỏ hàng, nhóm agent viết kịch bản, gợi ý theo hồ sơ da và cảnh báo xung đột. ", ""),
    (" Bảng 7.3 trình bày Precision và Recall của từng nhãn.", ""),
    (" Bảng 7.7 tổng hợp kết quả kiểm tra tự động.", ""),
    (" Bảng 7.9 tổng hợp kết quả.", ""),
    (" Bảng 7.10 so sánh kết quả trước và sau khi sửa.", ""),
]
_ok2, _miss2 = 0, []
for a_, b_ in _RR2:
    hit = 0
    for p in list(body.iter(qn("w:p"))):
        if st(p).upper().startswith("TOC"):
            continue
        t = txt(p)
        i_ = t.find(a_)
        if i_ < 0:
            continue
        char_edit(p, [(i_, i_ + len(a_), b_)])
        if not txt(p).strip() and not list(p.iter(qn("a:blip"))):
            p.getparent().remove(p)
        hit += 1
    _ok2 += bool(hit)
    if not hit:
        _miss2.append(a_[:50])
# dong "Noi dung duoc trinh bay rieng ..." va doan "Kich ban su dung" (lap lai dac ta)
_nd = _kb = 0
for p in list(body.iter(qn("w:p"))):
    if p.getparent() is None or st(p) not in ("Content", "Normal", "Bullet"):
        continue
    t = txt(p).strip()
    if t.startswith("Nội dung được trình bày riêng cho từng use case con của UC"):
        p.getparent().remove(p); _nd += 1
    elif t == "Kịch bản sử dụng":
        nx = p.getnext()
        if nx is not None and nx.tag == qn("w:p") and txt(nx).strip() and not list(nx.iter(qn("a:blip"))):
            nx.getparent().remove(nx)
        p.getparent().remove(p); _kb += 1
print("dot 2 bo rau ria:", _ok2, "/", len(_RR2), "khong thay:", _miss2, "| noi dung rieng:", _nd, "| kich ban:", _kb)

exec(open(S + "/v8/extra12.py", encoding="utf-8").read())
