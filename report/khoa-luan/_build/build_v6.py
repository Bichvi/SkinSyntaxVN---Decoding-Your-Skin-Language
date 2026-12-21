"""Chinh V5 theo mau khoa luan cua Khoa -> V6."""
import copy, os, re, sys
sys.stdout.reconfigure(encoding="utf-8")
from docx import Document
from docx.enum.style import WD_STYLE_TYPE
from docx.enum.text import WD_ALIGN_PARAGRAPH as AL, WD_TAB_ALIGNMENT as TA, WD_TAB_LEADER
from docx.oxml import OxmlElement, parse_xml
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor
from docx.text.paragraph import Paragraph
S = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, S)
from edits6 import E
K = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan"
d = Document(K + r"\KLTN_BaoCao_8Chuong_V5.docx")
body = d.element.body
log = {}
TITLE = "THƯƠNG MẠI ĐIỆN TỬ MỸ PHẨM TÍCH HỢP AI HỖ TRỢ TƯ VẤN VÀ BÁN HÀNG"
TITLE_EN = "COSMETICS E-COMMERCE WITH INTEGRATED AI FOR CONSULTATION AND SALES SUPPORT"
A_BLIP = qn("a:blip")


def cnt(k, n=1):
    log[k] = log.get(k, 0) + n


def txt(e):
    return "".join(x.text or "" for x in e.iter(qn("w:t")))


def PS():
    return [Paragraph(e, d._body) for e in body.iterchildren(qn("w:p"))]


def is_toc(p):
    return p.style.name.lower().startswith(("toc", "table of"))


# ---------- 1. cau dai ----------
def char_edit(p, edits):
    ts = list(p.iter(qn("w:t")))
    for a0, b0, new in sorted(edits, reverse=True):
        pos, first = 0, True
        for x in ts:
            tx = x.text or ""
            s0, e0 = max(a0 - pos, 0), min(b0 - pos, len(tx))
            if a0 < pos + len(tx) and b0 > pos and s0 < e0:
                x.text = tx[:s0] + (new if first else "") + tx[e0:]
                x.set(qn("xml:space"), "preserve")
                first = False
            pos += len(tx)


for p in list(body.iter(qn("w:p"))):
    t = txt(p)
    if len(t) < 60:
        continue
    for a, b in E:
        i = t.find(a)
        if i >= 0:
            # chi thay phan khac nhau de giu dinh dang
            x = 0
            while x < min(len(a), len(b)) and a[x] == b[x]:
                x += 1
            y = 0
            while y < min(len(a), len(b)) - x and a[-1 - y] == b[-1 - y]:
                y += 1
            x0 = max(x - 1, 0)
            char_edit(p, [(i + x0, i + len(a) - y, b[x0:len(b) - y])])
            t = txt(p)
            assert b in t, (a[:60], t[:200])
            cnt("tach cau")

# ---------- 2. style ----------
def fonts(st, size=None, bold=None, italic=None, caps=None):
    rpr = st.element.get_or_add_rPr()
    for f in rpr.findall(qn("w:rFonts")):
        rpr.remove(f)
    f = OxmlElement("w:rFonts")
    for a in ("ascii", "hAnsi", "eastAsia", "cs"):
        f.set(qn("w:" + a), "Times New Roman")
    rpr.insert(0, f)
    if size:
        st.font.size = Pt(size)
        cs = rpr.find(qn("w:szCs"))
        if cs is None:
            cs = OxmlElement("w:szCs")
            rpr.append(cs)
        cs.set(qn("w:val"), str(int(size * 2)))
    st.font.bold, st.font.italic = bold, italic
    if caps is not None:
        st.font.all_caps = caps
    st.font.color.rgb = RGBColor(0, 0, 0)


def para(st, bf, af, ls, al):
    f = st.paragraph_format
    f.space_before, f.space_after, f.line_spacing, f.alignment = Pt(bf), Pt(af), ls, al
    f.first_line_indent, f.left_indent = Cm(0), Cm(0)


ST = d.styles
for n, sz, b, i, c, bf, af in (("Heading 1", 14, True, False, True, 24, 24), ("Heading 2", 13, True, False, False, 6, 12),
                               ("Heading 3", 13, True, True, False, 6, 12), ("Heading 4", 13, False, True, False, 6, 12)):
    fonts(ST[n], sz, b, i, c)
    para(ST[n], bf, af, 1.15, AL.LEFT)
    ST[n].paragraph_format.keep_with_next = True
for n in ("Caption", "Caption Hinh", "Caption Bang"):
    fonts(ST[n], 13, False, False)
    para(ST[n], 6, 12, 1.15, AL.CENTER)
ST["Caption Bang"].paragraph_format.keep_with_next = True
for n in ("toc 1", "toc 2", "toc 3"):
    fonts(ST[n], 13, None, None)
    f = ST[n].paragraph_format
    f.space_before, f.space_after, f.line_spacing, f.alignment = Pt(0), Pt(0), 1.15, AL.LEFT


def mk(n, base="Normal"):
    s = ST.add_style(n, WD_STYLE_TYPE.PARAGRAPH)
    s.base_style = ST[base]
    s.quick_style = True
    return s


s = mk("Content"); fonts(s, 13); para(s, 10, 0, 1.5, AL.JUSTIFY)
s = mk("Bullet"); fonts(s, 13); para(s, 0, 0, 1.5, AL.LEFT)
s = mk("Front Heading"); fonts(s, 14, True, False, True); para(s, 24, 24, 1.15, AL.CENTER); s.paragraph_format.keep_with_next = True
s = mk("Testcase Label"); fonts(s, 13, True, True); para(s, 6, 12, 1.15, AL.LEFT); s.paragraph_format.keep_with_next = True
s = mk("Cover"); fonts(s, 14, True); para(s, 0, 6, 1.15, AL.CENTER)

# ---------- 3. tieu de ----------
def strip_direct(p, keep_break=True):
    ppr = p._p.pPr
    if ppr is not None:
        for t in ("w:spacing", "w:ind", "w:jc", "w:rPr"):
            for x in ppr.findall(qn(t)):
                ppr.remove(x)
    for r in p._p.iter(qn("w:r")):
        x = r.find(qn("w:rPr"))
        if x is not None:
            r.remove(x)


UNNUM = re.compile(r"^(3\.2|4\.1|4\.4|6\.4\.3)\.30\.1\s+|^6\.4\.3\.\d+\.\d+\s+")
for p in PS():
    n = p.style.name
    if not re.match(r"Heading [1-5]$", n):
        continue
    strip_direct(p)
    if UNNUM.match(p.text):
        t = UNNUM.sub("", p.text)
        for r in p.runs[1:]:
            r._r.getparent().remove(r._r)
        ts = list(p._p.iter(qn("w:t")))
        ts[0].text = t
        for x in ts[1:]:
            x.text = ""
        p.style = ST["Testcase Label"]
        cnt("bo so cap 5 / muc don")
    elif n == "Heading 5":
        p.style = ST["Testcase Label"]
        cnt("H5")
H1 = {p.text.strip(): p for p in PS() if p.style.name == "Heading 1"}
for old, new in (("NHẬN XÉT CỦA GIẢNG VIÊN HƯỚNG DẪN", "NHẬN XÉT CỦA GIÁO VIÊN HƯỚNG DẪN"), ("NHẬN XÉT CỦA GIẢNG VIÊN PHẢN BIỆN 1", "NHẬN XÉT CỦA GIÁO VIÊN PHẢN BIỆN 1"),
                 ("NHẬN XÉT CỦA GIẢNG VIÊN PHẢN BIỆN 2", "NHẬN XÉT CỦA GIÁO VIÊN PHẢN BIỆN 2"), ("DANH MỤC HÌNH", "DANH MỤC HÌNH ẢNH"), ("DANH MỤC BẢNG", "DANH MỤC BẢNG BIỂU")):
    p = H1.pop(old)
    list(p._p.iter(qn("w:t")))[0].text = new
    for x in list(p._p.iter(qn("w:t")))[1:]:
        x.text = ""
    H1[new] = p
for k in ("TÓM TẮT", "ABSTRACT", "LỜI CẢM ƠN", "LỜI CAM ĐOAN", "NHẬN XÉT CỦA GIÁO VIÊN HƯỚNG DẪN", "NHẬN XÉT CỦA GIÁO VIÊN PHẢN BIỆN 1", "NHẬN XÉT CỦA GIÁO VIÊN PHẢN BIỆN 2", "MỤC LỤC"):
    H1[k].style = ST["Front Heading"]
for k in ("DANH MỤC HÌNH ẢNH", "DANH MỤC BẢNG BIỂU", "DANH MỤC CÁC THUẬT NGỮ VIẾT TẮT", "TÀI LIỆU THAM KHẢO"):
    H1[k].alignment = AL.CENTER
for p in PS():
    if p.style.name in ("Heading 1", "Front Heading"):
        p.paragraph_format.page_break_before = True
# dong trong / ngat trang thu cong truoc H1
for p in PS():
    if p.style.name in ("Heading 1", "Front Heading"):
        q = p._p.getprevious()
        while q is not None and q.tag == qn("w:p") and not txt(q).strip() and not list(q.iter(A_BLIP)) and q.find(".//" + qn("w:fldChar")) is None and q.find(".//" + qn("w:sectPr")) is None:
            z = q.getprevious()
            body.remove(q)
            cnt("xoa dong trong")
            q = z

# ---------- 4. doi thu tu ABSTRACT / TOM TAT, ten de tai ----------
def block(h):
    out = [h._p]
    e = h._p.getnext()
    while e is not None and not (e.tag == qn("w:p") and Paragraph(e, d._body).style.name in ("Heading 1", "Front Heading")):
        out.append(e)
        e = e.getnext()
    return out


ab = block(H1["ABSTRACT"])
H1["TÓM TẮT"]._p.addprevious(ab[0])
an = ab[0]
for e in ab[1:]:
    an.addnext(e)
    an = e


def new_p(style, text="", bold=None, italic=None, size=None, align=None, hl=False):
    e = OxmlElement("w:p")
    p = Paragraph(e, d._body)
    body.append(e)
    p.style = ST[style]
    if text:
        r = p.add_run(text)
        r.bold, r.italic = bold, italic
        if size:
            r.font.size = Pt(size)
        if hl:
            r.font.highlight_color = 7
    if align is not None:
        p.alignment = align
    return p


for k, t in (("ABSTRACT", TITLE_EN), ("TÓM TẮT", TITLE)):
    p = new_p("Cover", t, size=14)
    p.paragraph_format.page_break_before = True
    H1[k]._p.addprevious(p._p)
    H1[k].paragraph_format.page_break_before = False
    H1[k].paragraph_format.space_before, H1[k].paragraph_format.space_after = Pt(6), Pt(6)
    for e in block(H1[k])[1:]:
        q = Paragraph(e, d._body)
        q.style = ST["Content"]
        q.paragraph_format.first_line_indent = None
        q.paragraph_format.space_before = Pt(4)
        q.paragraph_format.line_spacing = 1.15
# trang nhan xet
for k in ("HƯỚNG DẪN", "PHẢN BIỆN 1", "PHẢN BIỆN 2"):
    bl = block(H1["NHẬN XÉT CỦA GIÁO VIÊN " + k])
    for e in bl[1:]:
        t = txt(e)
        q = Paragraph(e, d._body)
        if "ngày" in t and "tháng" in t:
            for r in q.runs[1:]:
                r._r.getparent().remove(r._r)
            q.runs[0].text = "TP. Hồ Chí Minh, ngày.... tháng.... năm 2026"
            q.alignment = AL.RIGHT
        elif t.strip().startswith("Giảng viên"):
            for r in q.runs[1:]:
                r._r.getparent().remove(r._r)
            q.runs[0].text = "CHỮ KÝ CỦA GIẢNG VIÊN"
            q.runs[0].bold = True
            q.alignment = AL.RIGHT
        elif set(t.strip()) <= set(".·…") and t.strip():
            for r in q.runs[1:]:
                r._r.getparent().remove(r._r)
            q.runs[0].text = "	"
            q.alignment = AL.LEFT
            q.paragraph_format.first_line_indent = Cm(0)
            q.paragraph_format.tab_stops.add_tab_stop(Cm(15.4), TA.RIGHT, WD_TAB_LEADER.DOTS)
            q.paragraph_format.space_before = Pt(4)
        elif "Ký và ghi" in t:
            body.remove(e)
for p in PS():
    if p.text.strip() == "TP. Hồ Chí Minh, tháng 11 năm 2026":
        p.runs[0].text = "TP. Hồ Chí Minh, tháng 12 năm 2026"
        for r in p.runs[1:]:
            r.text = ""
        cnt("thang 12")
    if p.text.strip() == "Nhóm sinh viên thực hiện":
        for r in p.runs[1:]:
            r._r.getparent().remove(r._r)
        p.runs[0].text = "Người thực hiện đề tài"
        p.alignment = AL.RIGHT

# ---------- 5. noi dung bo sung ----------
def head_find(prefix):
    return next(p for p in PS() if re.match(r"Heading", p.style.name) and p.text.startswith(prefix))


def add_after_block(h, items):
    """Chen sau toan bo noi dung muc h (truoc tieu de ke tiep)."""
    e = h._p.getnext()
    while not (e.tag == qn("w:p") and re.match(r"Heading", Paragraph(e, d._body).style.name)):
        e = e.getnext()
    for st, t in items:
        p = new_p(st, t)
        e.addprevious(p._p)


add_after_block(head_find("1.1.3"), [
    ("Heading 3", "1.1.4  Thuận lợi và khó khăn khi thực hiện đề tài"),
    ("Content", "Khi thực hiện đề tài, nhóm có ba thuận lợi. Thứ nhất, dữ liệu sản phẩm và bảng thành phần của mỹ phẩm được công bố công khai, nên nhóm xây dựng được danh mục 2.853 sản phẩm. Thứ hai, các công cụ chính như PHP, Flask, LangGraph, Neo4j và ChromaDB đều có tài liệu đầy đủ và bản dùng miễn phí. Thứ ba, khảo sát 141 người giúp nhóm xác định đúng nhu cầu trước khi thiết kế."),
    ("Content", "Bên cạnh đó, nhóm gặp bốn khó khăn. Hệ thống mới vận hành nên dữ liệu hành vi thật còn ít, chưa đủ để dùng lọc cộng tác. Các nhà cung cấp mô hình ngôn ngữ giới hạn tần suất gọi ở gói miễn phí, nên nhóm phải xây dựng phương án dự phòng. Tên thành phần mỹ phẩm có nhiều cách ghi, khiến việc chuẩn hóa dữ liệu tốn nhiều thời gian. Ngoài ra, nhiều dịch vụ chạy đồng thời đòi hỏi máy chủ có bộ nhớ lớn và quy trình triển khai chặt chẽ."),
])
add_after_block(head_find("1.7.1"), [
    ("Heading 3", "1.7.2  Sơ lược kết luận và hướng phát triển"),
    ("Content", "Kết quả thực nghiệm cho thấy hướng kết hợp hồ sơ da, đồ thị tri thức và chatbot dựa trên dữ liệu cửa hàng là khả thi. Gợi ý theo hồ sơ da đạt Precision@10 0,942 và giảm tỉ lệ gợi ý vi phạm hồ sơ từ 21,2% xuống 5,8% so với cách xếp theo độ phổ biến. Nhóm agent viết kịch bản nâng tỉ lệ kịch bản không lỗi từ 53,3% lên 93,3%."),
    ("Content", "Từ kết quả đó, nhóm định hướng ba bước phát triển tiếp theo. Trước hết, hệ thống cần thu thập dữ liệu hành vi thật để đánh giá lại lọc cộng tác. Tiếp theo là mở rộng bộ dữ liệu đánh giá có người gán nhãn và tích hợp đơn vị vận chuyển. Về lâu dài, nhóm hướng tới ứng dụng di động và nền tảng dùng cho nhiều cửa hàng, được trình bày ở chương 8."),
])
p = head_find("1.7.2  Cấu trúc")
char_edit(p._p, [(0, 5, "1.7.3")])
cnt("1.7.3" if p.text.startswith("1.7.3") else "LOI 1.7.3")
add_after_block(head_find("7.4"), [
    ("Heading 2", "7.5  Tóm tắt chương"),
    ("Content", "Chương 7 đã đánh giá hệ thống theo mức đáp ứng yêu cầu, chất lượng của bảy thành phần AI và nhu cầu của người dùng. Các kết quả cho thấy những phần dựa trên luật và truy vấn có kiểm soát hoạt động ổn định, còn những phần dựa trên mô hình ngôn ngữ vẫn cần cải thiện. Trên cơ sở đó, chương 8 tổng kết những điều đã làm được, nêu các hạn chế và đề xuất hướng phát triển."),
])
add_after_block(head_find("6.5"), []) if False else None

# ---------- 6. van ban than bai ----------
on = False
h = ""
for p in PS():
    n = p.style.name
    if n == "Heading 1":
        on = p.text.startswith("CHƯƠNG")
        appendix = p.text.startswith("PHỤ LỤC")
    if n.startswith(("Heading", "Caption", "Front", "Testcase")) or is_toc(p):
        h = p.text if n.startswith(("Heading", "Testcase")) else h
        continue
    if n != "Normal" or not (on or appendix if "appendix" in globals() else on):
        continue
    t = p.text.strip()
    if list(p._p.iter(A_BLIP)):
        p.alignment = AL.CENTER
        p.paragraph_format.first_line_indent = Cm(0)
        p.paragraph_format.line_spacing = 1.0
        p.paragraph_format.keep_with_next = True
        cnt("hinh")
        continue
    if not t or list(p._p.iter(qn("m:oMath"))) or p._p.find(".//" + qn("w:sectPr")) is not None:
        continue
    ppr = p._p.pPr
    meta = re.match(r"^(Test case ID|Người |Ngày |Tên test case|Mô tả:|Tiền điều kiện:|Các bước kiểm tra|Bước \d+)", t)
    if ppr is not None:
        for x in ("w:spacing", "w:ind", "w:jc"):
            for y in ppr.findall(qn(x)):
                ppr.remove(y)
    if t.startswith("- ") or meta:
        p.style = ST["Bullet"]; cnt("Bullet")
    else:
        p.style = ST["Content"]; cnt("Content")

# ---------- 7. caption dung truong SEQ ----------
def fld(instr, result, rpr=None):
    out = []
    for kind in ("begin", "instr", "separate", "res", "end"):
        r = OxmlElement("w:r")
        if rpr is not None:
            r.append(copy.deepcopy(rpr))
        if kind == "instr":
            x = OxmlElement("w:instrText")
            x.set(qn("xml:space"), "preserve")
            x.text = f" {instr} "
        elif kind == "res":
            x = OxmlElement("w:t")
            x.text = result
        else:
            x = OxmlElement("w:fldChar")
            x.set(qn("w:fldCharType"), kind)
        r.append(x)
        out.append(r)
    return out


for p in PS():
    if p.style.name not in ("Caption Hinh", "Caption Bang"):
        continue
    m = re.match(r"^(Hình|Bảng) ([0-9A-Z])\.(\d+) ", p.text)
    if not m:
        print("caption la", p.text[:60]); continue
    strip_direct(p)
    ts = list(p._p.iter(qn("w:t")))
    full = p.text
    r0 = ts[0].getparent()
    for x in ts[1:]:
        x.getparent().remove(x)
    ts[0].text = f"{m[1]} {m[2]}."
    ts[0].set(qn("xml:space"), "preserve")
    an = r0
    for r in fld(f"SEQ {'Hinh' if m[1] == 'Hình' else 'Bang'}_{m[2]} \\* ARABIC", m[3]):
        an.addnext(r)
        an = r
    r = OxmlElement("w:r")
    x = OxmlElement("w:t")
    x.set(qn("xml:space"), "preserve")
    x.text = " " + full[m.end():]
    r.append(x)
    an.addnext(r)
    cnt("SEQ")

# ---------- 8. bang: khong ngat dong ----------
for t in d.tables:
    for i, tr in enumerate(t._tbl.tr_lst):
        pr = tr.get_or_add_trPr()
        if pr.find(qn("w:cantSplit")) is None:
            pr.insert(0, OxmlElement("w:cantSplit"))
        if i == 0 and len(t._tbl.tr_lst) > 8 and len(tr.tc_lst) > 1 and pr.find(qn("w:tblHeader")) is None:
            pr.append(OxmlElement("w:tblHeader"))
# them tu viet tat
t0 = d.tables[0]
add = [("CSV", "Comma-Separated Values", "Định dạng tệp dữ liệu phân tách bằng dấu phẩy"), ("PHP", "PHP: Hypertext Preprocessor", "Ngôn ngữ lập trình kịch bản phía máy chủ"), ("SMS", "Short Message Service", "Dịch vụ tin nhắn ngắn")]
for v in add:
    tr = copy.deepcopy(t0.rows[1]._tr)
    for tc, x in zip(tr.tc_lst, v):
        ts = list(tc.iter(qn("w:t")))
        ts[0].text = x
        for y in ts[1:]:
            y.text = ""
    t0._tbl.append(tr)
rows = sorted(t0.rows[1:], key=lambda r: r.cells[0].text.lower().replace("đ", "dz"))
for r in rows:
    t0._tbl.remove(r._tr)
for r in rows:
    t0._tbl.append(r._tr)
for c, x in zip(t0.rows[0].cells, ("Từ viết tắt", "Từ đầy đủ", "Nghĩa")):
    ts = list(c._tc.iter(qn("w:t")))
    ts[0].text = x
    for y in ts[1:]:
        y.text = ""
for r in t0.rows:
    if r.cells[0].text == "TMĐT":
        c = r.cells[1].paragraphs[0]
        if not c.text.strip():
            c.add_run("Thương mại điện tử")
            z = r.cells[2].paragraphs[0]
            for q in z.runs[1:]:
                q.text = ""
            z.runs[0].text = "Mua bán hàng hóa qua mạng Internet"

# ---------- 9. tai lieu tham khao ----------
ps = PS()
i0 = next(i for i, p in enumerate(ps) if p.style.name == "Heading 1" and p.text.startswith("TÀI LIỆU"))
i1 = next(i for i in range(i0 + 1, len(ps)) if ps[i].style.name == "Heading 1")
refs = {}
for p in ps[i0 + 1:i1]:
    m = re.match(r"\[(\d+)\]\. (.*)$", p.text)
    if m:
        refs[int(m[1])] = p
VI = {1, 47}
DUP = {51: 28}


def key(n):
    t = re.sub(r"^\[\d+\]\. ", "", refs[n].text)
    org = n in (1, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 40, 41, 42, 43, 44, 46, 47, 52, 53, 54)
    au = re.split(r",| \(| - | et al", t)[0].strip()
    if org:
        return re.sub(r"^The ", "", au).lower()
    au = re.sub(r"\s*\(Ed\.\)", "", au)
    au = re.sub(r"^(?:[A-Z](?:-[A-Z])?\.\s*)+", "", au)      # bo ten viet tat
    return au.lower().replace("ä", "a").replace("ü", "u")


order = sorted(VI, key=key) + sorted((n for n in refs if n not in VI and n not in DUP), key=key)
new = {n: i + 1 for i, n in enumerate(order)}
for a, b in DUP.items():
    new[a] = new[b]
ptr = {n: refs[n]._p for n in refs}
lab_en = next(p for p in ps[i0 + 1:i1] if p.text.strip() == "Tiếng Anh")._p
lab_vi = next(p for p in ps[i0 + 1:i1] if p.text.strip() == "Tiếng Việt")._p
for n in refs:
    body.remove(ptr[n])
an = lab_vi
for n in order:
    if n not in VI and an is not lab_en and new[n] == len(VI) + 1:
        an = lab_en
    an.addnext(ptr[n])
    an = ptr[n]
for n in order:
    t = txt(ptr[n])
    m = re.match(r"\[\d+\]", t)
    char_edit(ptr[n], [(0, m.end(), f"[{new[n]}]")])
    pf = Paragraph(ptr[n], d._body).paragraph_format
    pf.left_indent, pf.first_line_indent = Cm(1), Cm(-1)
for p in list(body.iter(qn("w:p"))):
    if p in ptr.values():
        continue
    t = txt(p)
    ed = []
    for m in re.finditer(r"\[(\d{1,2})\]", t):
        n = int(m[1])
        if n in new and new[n] != n:
            ed.append((m.start(1), m.end(1), str(new[n])))
            cnt("trich dan")
    if ed:
        char_edit(p, ed)
# cac cum [a], [b], [c]: sap tang dan
for p in list(body.iter(qn("w:p"))):
    t = txt(p)
    for m in reversed(list(re.finditer(r"\[\d{1,2}\](?:, \[\d{1,2}\])+", t))):
        ns = [int(x) for x in re.findall(r"\d+", m[0])]
        srt = ", ".join(f"[{x}]" for x in sorted(set(ns)))
        if srt != m[0]:
            char_edit(p, [(m.start(), m.end(), srt)])
print("refs", len(order), [(new[n], key(n)) for n in order])

# ---------- 10. phu luc, nhat ki ----------
pl = next(p for p in PS() if p.style.name == "Heading 1" and p.text.startswith("PHỤ LỤC"))
char_edit(pl._p, [(0, len(txt(pl._p)), "PHỤ LỤC")])
pl.alignment = AL.CENTER
x = new_p("Testcase Label", "Phụ lục A. Kết quả khảo sát trên Google Form")
pl._p.addnext(x._p)
sect = body.sectPr


def at_end(p):
    sect.addprevious(p._p if hasattr(p, "_p") else p)


p = new_p("Heading 1", "NHẬT KÍ LÀM VIỆC"); p.alignment = AL.CENTER; p.paragraph_format.page_break_before = True; at_end(p)
for a, b in (("Đề tài: ", "Thương mại điện tử mỹ phẩm tích hợp AI hỗ trợ tư vấn và bán hàng"), ("Giảng viên hướng dẫn: ", "ThS. Phạm Thị Xuân Hiền"), ("Ngày bắt đầu: ", "20/08/2026")):
    p = new_p("Bullet", a, bold=True)
    p.add_run(b)
    at_end(p)
D = [("20/08", "30/08", "Chatbot RAG bằng LangChain, hồ sơ da, lưu lịch sử hội thoại trên MongoDB, bộ phân loại ý định; chỉnh giao diện trang chủ và phòng livestream."),
     ("31/08", "06/09", ""),
     ("07/09", "13/09", "Thiết kế lại trang chủ, đưa nhân vật Syna vào giao diện, sửa lỗi chatbot và cấu hình máy chủ."),
     ("14/09", "20/09", "Dựng phân hệ video của Syna và luồng gợi ý trong chatbot, thêm lối vào từ trang quản trị."),
     ("21/09", "27/09", ""),
     ("28/09", "04/10", "Chuyển dữ liệu sang MongoDB Atlas, xây dựng bộ gợi ý (Simple, Content-based, Hybrid), thử nghiệm lọc cộng tác và BPR trên dữ liệu mô phỏng."),
     ("05/10", "11/10", "Cải thiện gợi ý ở trang chủ, thiết kế lại thanh đầu trang và thẻ sản phẩm."),
     ("12/10", "18/10", "Hoàn thiện Syna: giao việc bằng một câu lệnh, tự đăng video lên trang sản phẩm, trang quản lý video và voucher; viết kịch bản kiểm thử."),
     ("19/10", "25/10", "Tìm kiếm thông minh và đồ thị tri thức Neo4j: đồng bộ dữ liệu, sản phẩm tương tự, xung đột hoạt chất trong giỏ, gợi ý trang chủ; chatbot hỗ trợ cửa hàng."),
     ("26/10", "01/11", "Sửa các đường dẫn lỗi, bổ sung bài hướng dẫn, sắp xếp thứ tự nhà cung cấp mô hình ngôn ngữ."),
     ("02/11", "08/11", "Đặt hàng qua chatbot, quét ảnh nhãn thành phần, giới hạn số lần đăng nhập và gửi OTP; cá nhân hóa trang chủ; đo bộ định tuyến."),
     ("09/11", "15/11", "Livestream phát lại, kho clip của Syna, trang phần thưởng và điểm danh; hoàn thiện hội thoại và thẻ sản phẩm trong chatbot."),
     ("16/11", "22/11", "Xác nhận đơn bằng OTP qua email, studio livestream, đánh giá RAG bằng RAGAS, ổn định trang quản trị và thanh toán."),
     ("23/11", "29/11", "Bộ lọc theo thời gian thực, khảo sát người dùng, sửa dữ liệu vector, tối ưu tốc độ, CI/CD; viết báo cáo và bàn giao hình vẽ."),
     ("30/11", "05/12", "Hoàn thiện báo cáo theo mẫu của Khoa, rà soát đặc tả và sơ đồ, chuẩn bị triển khai bản chính thức.")]
tb = d.add_table(rows=1, cols=6)
tb.style = d.tables[1].style
at_end(tb._tbl)
H = ("Tuần", "Từ ngày", "Đến ngày", "Ngày báo cáo GVHD", "Tóm tắt công việc đã thực hiện", "Nhận xét của GVHD")
WID = (1.5, 2.3, 2.3, 2.1, 5.1, 2.2)


def cell(c, t, b=False, hl=False):
    p = c.paragraphs[0]
    p.paragraph_format.space_before = Pt(2)
    p.paragraph_format.space_after = Pt(2)
    p.paragraph_format.line_spacing = 1.0
    p.alignment = AL.LEFT
    r = p.add_run(t)
    r.font.size = Pt(11)
    r.bold = b
    if hl:
        r.font.highlight_color = 7


for c, t in zip(tb.rows[0].cells, H):
    cell(c, t, True)
for i, (a, b, w) in enumerate(D, 1):
    cs = tb.add_row().cells
    for c, t in zip(cs, (str(i), a + "/2026", b + "/2026", "", w or "(nhóm bổ sung)", "")):
        cell(c, t, hl=t.startswith("(nhóm"))
tb.autofit = False
bd = parse_xml('<w:tblBorders xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">' + "".join(f'<w:{x} w:val="single" w:sz="4" w:space="0" w:color="000000"/>' for x in ("top", "left", "bottom", "right", "insideH", "insideV")) + "</w:tblBorders>")
tb._tbl.tblPr.append(bd)
for r in tb.rows:
    r._tr.get_or_add_trPr().insert(0, OxmlElement("w:cantSplit"))
    for c, w in zip(r.cells, WID):
        c.width = Cm(w)
tb.rows[0]._tr.get_or_add_trPr().append(OxmlElement("w:tblHeader"))
at_end(new_p("Bullet", ""))

# ---------- 11. bia ----------
first = body[0]


def cover(lines, brk):
    for k, (t, sz, b, bf) in enumerate(lines):
        p = new_p("Cover", t, bold=b, size=sz)
        p.paragraph_format.space_before = Pt(bf)
        if k == 0 and brk:
            p.paragraph_format.page_break_before = True
        first.addprevious(p._p)


VN = [("BỘ CÔNG THƯƠNG", 14, False, 0), ("TRƯỜNG ĐẠI HỌC CÔNG NGHIỆP TP. HỒ CHÍ MINH", 14, True, 0), ("KHOA CÔNG NGHỆ THÔNG TIN", 14, True, 0),
      ("VŨ BÍCH VI", 14, True, 80), ("LÂM NGUYỄN MỸ NGỌC", 14, True, 0), (TITLE, 20, True, 80),
      ("KHÓA LUẬN TỐT NGHIỆP", 16, True, 30), ("Ngành: Hệ Thống Thông Tin", 14, True, 50), ("Giảng viên hướng dẫn: ThS. Phạm Thị Xuân Hiền", 14, True, 40),
      ("THÀNH PHỐ HỒ CHÍ MINH, THÁNG 12 NĂM 2026", 14, True, 110)]
EN = [("INDUSTRIAL UNIVERSITY OF HO CHI MINH CITY", 14, True, 0), ("FACULTY OF INFORMATION TECHNOLOGY", 14, True, 0), ("VU BICH VI", 14, True, 90), ("LAM NGUYEN MY NGOC", 14, True, 0),
      (TITLE_EN, 20, True, 80), ("GRADUATION THESIS", 16, True, 30), ("Major: Information Systems", 14, True, 50), ("Supervisor: M.Sc. Pham Thi Xuan Hien", 14, True, 40), ("HO CHI MINH CITY - DECEMBER 2026", 14, True, 110)]
cover(VN, False)
cover(VN, True)
cover(EN, True)

# ---------- 12. section, so trang, header, footer ----------
sec = d.sections[0]
hd, ft = sec.header, sec.footer
for part, left in ((hd, None), (ft, "SVTH: Vũ Bích Vi - Lâm Nguyễn Mỹ Ngọc")):
    for x in list(part._element):
        part._element.remove(x)
    p = part.add_paragraph()
    p.style = ST["Normal"]
    p.paragraph_format.space_before = p.paragraph_format.space_after = Pt(0)
    p.paragraph_format.line_spacing = 1.0
    if left is None:
        r = p.add_run("Khóa luận tốt nghiệp: Thương mại điện tử mỹ phẩm tích hợp AI hỗ trợ tư vấn và bán hàng")
        r.italic = True
        r.font.size = Pt(11)
        p.alignment = AL.LEFT
        side = "bottom"
    else:
        p.alignment = AL.LEFT
        p.paragraph_format.tab_stops.add_tab_stop(Cm(15.5), TA.RIGHT)
        r = p.add_run(left + "\t")
        r.font.size = Pt(11)
        for r in fld("PAGE", "1"):
            p._p.append(r)
        side = "top"
    p._p.get_or_add_pPr().append(parse_xml(f'<w:pBdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:{side} w:val="single" w:sz="4" w:space="4" w:color="000000"/></w:pBdr>'))
    ppr = p._p.pPr
    b = ppr.find(qn("w:pBdr"))
    ppr.remove(b)
    k = ppr.find(qn("w:tabs"))
    (k if k is not None else ppr.find(qn("w:spacing"))).addprevious(b)
base = copy.deepcopy(body.sectPr)


def mk_sect(fmt, start, refs_):
    s_ = copy.deepcopy(base)
    for t in ("w:pgNumType", "w:type", "w:titlePg"):
        for x in s_.findall(qn(t)):
            s_.remove(x)
    if not refs_:
        for t in ("w:headerReference", "w:footerReference"):
            for x in s_.findall(qn(t)):
                s_.remove(x)
    ty = OxmlElement("w:type")
    ty.set(qn("w:val"), "nextPage")
    s_.find(qn("w:pgSz")).addprevious(ty)
    if fmt:
        n = OxmlElement("w:pgNumType")
        n.set(qn("w:fmt"), fmt)
        n.set(qn("w:start"), str(start))
        s_.find(qn("w:pgMar")).addnext(n)
    return s_


def end_section_before(el, sp):
    """Ket thuc section ngay truoc phan tu el."""
    q = el.getprevious()
    if q.tag != qn("w:p") or q.find(qn("w:pPr") + "/" + qn("w:sectPr")) is not None:
        e = OxmlElement("w:p")
        el.addprevious(e)
        q = e
    p = Paragraph(q, d._body)
    ppr = q.get_or_add_pPr()
    ppr.append(sp)


firstfront = next(p for p in PS() if p.text == TITLE_EN and p.paragraph_format.page_break_before and p.style.name == "Cover")
ch1 = head_find("CHƯƠNG 1")
tl = head_find("TÀI LIỆU")
end_section_before(firstfront._p, mk_sect(None, 0, False))
end_section_before(ch1._p, mk_sect("lowerRoman", 1, True))
end_section_before(tl._p, mk_sect("decimal", 1, True))
last = mk_sect("lowerLetter", 1, True)
body.remove(body.sectPr)
body.append(last)
for p in (firstfront, ch1, tl):
    p.paragraph_format.page_break_before = False
d.core_properties.title = "Thương mại điện tử mỹ phẩm tích hợp AI hỗ trợ tư vấn và bán hàng"
d.core_properties.author = "Vũ Bích Vi, Lâm Nguyễn Mỹ Ngọc"
OUT = K + r"\KLTN_BaoCao_8Chuong_V6.docx"
d.save(OUT)
print(log, round(os.path.getsize(OUT) / 1e6, 1))
