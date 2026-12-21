# duoc exec trong build_v9.py
i73 = next(e for e in body.iterchildren(qn("w:p")) if st(e) == "Heading2" and txt(e).startswith("7.3 "))
P7 = Put(i73.getprevious(), 7)
P7.run([
    ("H3", "7.2.8  Nhận diện hoạt chất và cảnh báo xung đột"),
    ("P", "Mục này đo hệ thống có đọc đúng hoạt chất và cảnh báo đúng theo bộ luật ở mục@ 5.4 hay không. Phép đo không đánh giá bộ luật đúng về mặt y khoa. Từ 2.853 sản phẩm, nhóm bỏ 487 sản phẩm thuộc danh mục không xét và 136 sản phẩm không có thành phần. Trang gộp nhiều phiên bản hoặc combo cũng bị bỏ vì không xác định được bảng thành phần của từng món. Còn lại 973 sản phẩm có đúng một bảng thành phần."),
    ("P", "Kết quả của hệ thống được so với một bộ đối chiếu viết riêng, đọc thẳng văn bản gốc bằng biểu thức chính quy và không dùng bộ đọc thành phần, từ điển hay đồ thị của hệ thống. Những chỗ hai bên khác nhau được phân xử bằng cách đọc lại trang sản phẩm. Cách này chưa phát hiện được lỗi mà cả hai bên cùng mắc."),
    ("T", "xd1", "Kết quả nhận diện hoạt chất và cảnh báo xung đột", ["Chỉ số", "Trước khi sửa", "Sau khi sửa"], [
        ["Hoạt chất nhận diện đúng / thừa / sót", "206 / 6 / 7", "213 / 6 / 0"],
        ["Precision nhận diện hoạt chất", "0,972", "0,973"],
        ["Recall nhận diện hoạt chất", "0,967", "1,000"],
        ["Cặp sản phẩm cảnh báo đúng / thừa / sót", "8.791 / 546 / 622", "9.413 / 570 / 0"],
        ["Precision cảnh báo", "0,942", "0,943"],
        ["Recall cảnh báo", "0,934", "1,000"],
        ["Cặp cảnh báo đúng có mức độ đúng", "100%", "100%"]], [4400, 2194, 2194]),
    ("P", "Trước khi sửa, hệ thống sót bảy hoạt chất, đều là retinol và retinal. Nguyên nhân là bộ đọc chỉ giữ 30 thành phần đầu, trong khi retinol nồng độ thấp thường đứng cuối bảng. Nhóm sửa để retinoid và benzoyl peroxide luôn được giữ. Kết quả sau khi sửa tính bằng bộ đọc mới, đồ thị trên máy chủ cần đồng bộ lại để áp dụng. Sáu trường hợp thừa là vitamin C lấy từ đoạn quảng cáo của phiên bản khác cùng trang."),
    ("P", "Nhóm cũng gửi 620 cặp qua dịch vụ phân tích giỏ hàng đang chạy với Neo4j. Cả 620 cặp cho mức cảnh báo giống kết quả tính theo luật, thời gian xử lý ở phân vị 95 là 7,6 ms. Phép đo còn ba giới hạn. Một là 819 trang gộp nhiều bảng thành phần chưa được đo và nhiều khả năng bị cảnh báo thừa. Hai là danh mục không có sản phẩm chứa benzoyl peroxide, adapalene hay tretinoin nên ba luật chưa được kiểm chứng. Ba là các cặp dùng chung sản phẩm nên không độc lập với nhau."),
])
for tb in body.iter(qn("w:tbl")):
    for r in tb.findall(qn("w:tr")):
        if txt(r).startswith("Gợi ý theo hồ sơ da (7.2.7)"):
            nr = copy.deepcopy(r)
            for tc, v in zip(nr.findall(qn("w:tc")), ("Cảnh báo xung đột (7.2.8)", "973 sản phẩm, 620 cặp qua dịch vụ thật", "Precision 0,942 và Recall 0,934 trước khi sửa; Recall 1,000 sau khi sửa")):
                set_text(tc.find(qn("w:p")), v)
            r.addnext(nr)
rep("Phần này đánh giá định lượng bảy thành phần AI của hệ thống.", "Phần này đánh giá định lượng tám thành phần AI của hệ thống.", None)
rep("nhóm agent viết kịch bản và gợi ý theo hồ sơ da. Mỗi đánh giá", "nhóm agent viết kịch bản, gợi ý theo hồ sơ da và cảnh báo xung đột. Mỗi đánh giá", None)
rep("The hybrid recommender, conflict warnings and label scanner have not been evaluated for accuracy.", "Conflict warnings reach a precision of 0.943 and a recall of 1.000 against the rule set after a parser fix. The hybrid recommender and the label scanner have not been evaluated.", None)
rep("Hybrid Recommender, cảnh báo xung đột và quét nhãn chưa được đo độ chính xác.", "Cảnh báo xung đột đạt Precision 0,943 và Recall 1,000 theo bộ luật sau khi sửa bộ đọc. Hybrid Recommender và quét nhãn chưa được đo.", None)
rep("Nhóm chưa đo độ chính xác của cảnh báo xung đột và của bước đọc ảnh nhãn.", "Cảnh báo xung đột mới được đo theo bộ luật, chưa được đo về mặt lâm sàng; bước đọc ảnh nhãn chưa được đo.", None)
rep("11 luật, 55 cặp, có cảnh báo ở giỏ hàng, đơn nháp và quét nhãn; chưa đo độ chính xác và chưa có chuyên gia duyệt", "11 luật, 55 cặp, có cảnh báo ở giỏ hàng, đơn nháp và quét nhãn; Precision 0,943, Recall 1,000 theo bộ luật; chưa có chuyên gia duyệt", None)
rep("Hoàn thành chức năng", "Hoàn thành", None)
rep("Kiểm tra xung đột luôn cho cùng một kết quả với cùng một giỏ hàng, dù tính đúng của bộ luật vẫn cần chuyên gia duyệt.", "Kiểm tra xung đột luôn cho cùng một kết quả với cùng một giỏ hàng và khớp bộ luật ở mục@ 7.2.8, dù tính đúng của bộ luật vẫn cần chuyên gia duyệt.", None)
if os.path.exists(S + "/v8/extra6.py"):
    exec(open(S + "/v8/extra6.py", encoding="utf-8").read())
# ---------- hinh tong the dat trang ngang ----------
SPS = [e.pPr.find(qn("w:sectPr")) for e in body.iterchildren(qn("w:p")) if e.pPr is not None and e.pPr.find(qn("w:sectPr")) is not None]
main_sp = SPS[-1]
print("sect", len(SPS))
assert main_sp is not None
start = main_sp.find(qn("w:pgNumType"))
first = True


def sect_par(land, keep_start):
    sp = copy.deepcopy(main_sp)
    pg = sp.find(qn("w:pgNumType"))
    if not keep_start and pg is not None and pg.get(qn("w:start")):
        del pg.attrib[qn("w:start")]
    if land:
        z = sp.find(qn("w:pgSz")); w_, h_ = z.get(qn("w:w")), z.get(qn("w:h"))
        z.set(qn("w:w"), h_); z.set(qn("w:h"), w_); z.set(qn("w:orient"), "landscape")
        m = sp.find(qn("w:pgMar"))
        m.set(qn("w:left"), "1134"); m.set(qn("w:right"), "1134"); m.set(qn("w:top"), "1418"); m.set(qn("w:bottom"), "1134")
    ty = sp.find(qn("w:type"))
    if ty is None:
        ty = OxmlElement("w:type")
        idx_ = 0
        for i_, c_ in enumerate(sp):
            if c_.tag in (qn("w:headerReference"), qn("w:footerReference")):
                idx_ = i_ + 1
        sp.insert(idx_, ty)
    ty.set(qn("w:val"), "nextPage")
    return sp


for k in ("H:D0", "H:C0"):
    cap = KEY[k]
    img = cap.getprevious()
    before = img.getprevious()
    # doan truoc hinh mang sectPr doc
    before.get_or_add_pPr().append(sect_par(False, first))
    first = False
    cap.get_or_add_pPr().append(sect_par(True, False))
    for x in img.iter(qn("wp:extent")):
        r_ = int(x.get("cy")) / int(x.get("cx"))
        w_ = int(25.2 * 360000)
        x.set("cx", str(w_)); x.set("cy", str(int(w_ * r_)))
    for x in img.iter(qn("a:xfrm")):
        x.find(qn("a:ext")).set("cx", str(w_)); x.find(qn("a:ext")).set("cy", str(int(w_ * r_)))
if start is not None and start.get(qn("w:start")):
    del start.attrib[qn("w:start")]
# ---------- mo ta cach ve activity (theo ky hieu UML) ----------
rep("Use case có nhiều use case con được tách thành hai phần liên tiếp trong cùng một hình.", "Sơ đồ dài được tách thành nhiều phần liên tiếp trong cùng một hình, các phần nối với nhau bằng connector ghi chữ cái.", 1)
rep("mỗi hình thoi là một điểm rẽ nhánh ứng với một luồng thay thế hoặc ngoại lệ trong đặc tả. Ô bên cạnh ghi điều kiện và phản hồi của hệ thống, còn mũi tên quay về chỉ bước mà luồng tiếp tục.", "mỗi hình thoi quyết định ứng với một luồng thay thế hoặc ngoại lệ trong đặc tả, điều kiện của từng nhánh ghi trong ngoặc vuông. Nhánh lỗi đi tới ô thông báo của Hệ thống rồi quay về bước mà luồng tiếp tục qua một merge node. Mỗi sơ đồ có đúng một trạng thái bắt đầu và một trạng thái kết thúc.", 1)
# ---------- rut gon doan dan Hinh use case tong quat ----------
_n37 = 0
for p in body.iter(qn("w:p")):
    t = txt(p)
    if "là sơ đồ use case tổng quát của hệ thống SkinSyntaxVN với" not in t or "không bị rối" not in t:
        continue
    ed = []
    for a_, b_ in ((" Khách hàng kế thừa toàn bộ", " Sơ đồ thể hiện"), (" Mọi use case của Khách hàng", " Các use case con")):
        i_, j_ = t.find(a_), t.find(b_)
        assert 0 <= i_ < j_, a_
        ed.append((i_, j_, ""))
    for a_ in (" còn lại của từng use case", " để sơ đồ tổng quát không bị rối"):
        i_ = t.find(a_); assert i_ >= 0, a_
        ed.append((i_, i_ + len(a_), ""))
    i_ = t.find(" Các dịch vụ bên ngoài"); assert i_ >= 0
    ed.append((i_, len(t), ""))
    char_edit(p, ed)
    _n37 += 1
print("rut gon doan Hinh use case tong quat:", _n37)

# ---------- 3.1.1: bo phan mo ta cach chuyen cau hoi va thoi diem khao sat ----------
_n311 = 0
for p in body.iter(qn("w:p")):
    t = txt(p)
    i_, j_ = t.find("Câu hỏi đầu tiên của phiếu yêu cầu người trả lời chọn"), t.find("Kết quả được tổng hợp trực tiếp")
    if i_ >= 0 and j_ > i_:
        char_edit(p, [(i_, j_, "Tổng cộng có 141 người tham gia khảo sát. ")])
        _n311 += 1
print("rut gon doan 3.1.1:", _n311)
# ---------- 3.1: bo cau giai thich thu tu nhom cau hoi ----------
_c = "Nhóm trải nghiệm thực tế được đặt ngay trước nhóm mong muốn để người trả lời nhớ lại vấn đề đã gặp trước khi đánh giá giải pháp."
_k = 0
for p in body.iter(qn("w:p")):
    t = txt(p)
    i_ = t.find(_c)
    if i_ >= 0:
        a_, b_ = (i_ - 1, i_ + len(_c)) if i_ > 0 and t[i_ - 1] == " " else (i_, i_ + len(_c) + (1 if t[i_ + len(_c):i_ + len(_c) + 1] == " " else 0))
        char_edit(p, [(a_, b_, "")]); _k += 1
print("bo cau thu tu nhom cau hoi:", _k)
# ---------- 3.1.1: viet lai doan ket qua khao sat khach hang cho de doc ----------
_k = 0
for p in body.iter(qn("w:p")):
    t = txt(p)
    if t.startswith("Kết quả khảo sát 106 khách hàng cho thấy") and "trợ lý AI 24/7" in t:
        h_ = re.findall(r"Hình \d\.\d+", t)
        assert len(h_) == 3, h_
        new_ = (f"Kết quả khảo sát 106 khách hàng cho thấy người mua gặp khó khi tự kiểm tra thành phần. 78% không biết những hoạt chất nào không nên dùng chung, "
                f"và 83% không kiểm tra điều này khi mua nhiều sản phẩm cùng lúc ({h_[0]}). Việc tìm hiểu cũng tốn công và có rủi ro: 30% mất hơn 60 phút để tìm hiểu "
                f"trước khi mua một sản phẩm mới, còn 40% từng bị kích ứng sau khi dùng mỹ phẩm mua trực tuyến ({h_[1]}).")
        new2 = (f"Về mong muốn, khách hàng đánh giá cao nhất 3 tính năng: gợi ý sản phẩm theo loại da, cảnh báo xung đột trong giỏ hàng và trợ lý AI trả lời 24/7. "
                f"Điểm trung bình của 3 tính năng này lần lượt là 4,43; 4,40 và 4,38 trên thang 5, với khoảng 90% người trả lời đồng ý ({h_[2]}).")
        char_edit(p, [(0, len(t), new_)])
        p2 = copy.deepcopy(p)
        set_text(p2, new2)
        p.addnext(p2)
        _k += 1
print("viet lai doan ket qua khao sat khach hang:", _k)
# ---------- 3.1.1: viet lai doan ket qua khao sat nhan vien ----------
_k = 0
for p in body.iter(qn("w:p")):
    t = txt(p)
    if "nhân viên đồng ý rằng việc kiểm tra xung đột thành phần thủ công dễ nhầm lẫn" in t and "4,58" in t:
        h_ = re.findall(r"Hình \d\.\d+", t)
        assert len(h_) == 1, h_
        char_edit(p, [(0, len(t),
            "Khảo sát 19 nhân viên cho thấy tư vấn thủ công gây nhiều thiệt hại. Toàn bộ nhân viên đồng ý rằng kiểm tra xung đột thành phần bằng tay dễ nhầm lẫn "
            "và tin nhắn ngoài giờ thường không được trả lời kịp; 95% cho biết cửa hàng từng mất khách vì trả lời chậm. Theo 37% nhân viên, khách phải chờ trên 30 phút "
            "mới được trả lời, và cũng 37% ước tính hơn một phần tư số khách bỏ đi vì phải chờ hoặc chưa được tư vấn rõ. Giải pháp được nhân viên đánh giá cao nhất "
            f"là tự động cảnh báo xung đột trong giỏ hàng, với điểm trung bình 4,58 và 100% đồng ý ({h_[0]}).")])
        _k += 1
print("viet lai doan ket qua khao sat nhan vien:", _k)
# ---------- bo cac doan dan rau ria (theo y kien nguoi dung) ----------
_BO = [(lambda t: "là sơ đồ use case tổng quát của hệ thống SkinSyntaxVN với" in t, 1),
       (lambda t: "liệt kê đầy đủ 45 use case của hệ thống, kèm mã để tham chiếu" in t, 1),
       (lambda t: t.startswith("Sơ đồ tổng quát có nhiều use case nên nhóm phân rã"), 1),
       (lambda t: re.match(r"Hình \d\.\d+ là sơ đồ phân rã của ", t) is not None, 4),
       (lambda t: "use case cấp trên" in t and "được phân rã thành" in t, 1),
       (lambda t: t.startswith("Các use case con: UC"), 18)]
_nbo = []
for f_, n_ in _BO:
    ps_ = [p for p in body.iter(qn("w:p")) if st(p) not in ("CaptionHinh", "CaptionBang") and not st(p).upper().startswith("TOC") and f_(txt(p))]
    _nbo.append(len(ps_))
    if len(ps_) != n_:
        warn.append(("bo doan rau ria lech so", n_, len(ps_)))
    for p in ps_:
        p.getparent().remove(p)
print("bo doan rau ria:", _nbo)
exec(open(S + "/v8/extra10.py", encoding="utf-8").read())
