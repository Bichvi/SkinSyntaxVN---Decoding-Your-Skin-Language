# -*- coding: utf-8 -*-
"""Dựng deck bảo vệ 20 slide theo phong cách WEAV (navy/teal), thanh điều hướng kiểu Nhom12, logo IUH.
Mỗi slide có hiệu ứng chuyển Push (trái). Chạy: python build_slide.py  -> SkinSyntaxVN_BaoVe_20slide.pptx"""
import os

from lxml import etree
from PIL import Image
from pptx import Presentation
from pptx.enum.shapes import MSO_CONNECTOR, MSO_SHAPE
from pptx.enum.text import MSO_ANCHOR, PP_ALIGN
from pptx.dml.color import RGBColor
from pptx.oxml.ns import qn
from pptx.util import Inches, Pt

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(os.path.join(HERE, "..", "..", ".."))
HV = os.path.join(ROOT, "report", "khoa-luan", "HinhVe_BanGiao")
MASCOT = os.path.join(ROOT, "frontend", "public", "assets", "images")
LOGO = os.path.join(HERE, "assets", "iuh_logo.png")
OUT = os.path.join(HERE, "SkinSyntaxVN_BaoVe_20slide_v2.pptx")         # v2: bìa nền xanh đậm
OUT_BIA = os.path.join(HERE, "SkinSyntaxVN_BaoVe_bia_v2.pptx")

F_ARCH = os.path.join(HV, "06_SoDo_LyThuyet_KienTruc", "Hinh_4.83_So_do_kien_truc_tong_the_gon.png")
F_GRAPH = os.path.join(HV, "06_SoDo_LyThuyet_KienTruc", "Hinh_5.1_Do_thi_trang_thai_cua_chatbot.png")
F_RAG = os.path.join(HV, "06_SoDo_LyThuyet_KienTruc", "Hinh_5.3_Luong_truy_xuat_va_sinh_cau_tra_loi_cua_chatbot.png")
F_AGENT = os.path.join(HV, "06_SoDo_LyThuyet_KienTruc", "Hinh_5.6_Quy_trinh_hai_agent_viet_kich_ban_va_vong_kiem_duyet_tu_sua.png")
F_RECO = os.path.join(HV, "07_AnhChupManHinh", "Hinh_6.2_Trang_chi_tiet_san_pham_va_o_Vi_sao_phu_hop.png")
F_CHAT = os.path.join(HV, "07_AnhChupManHinh", "Hinh_6.6_Chatbot_Syna_tu_van_san_pham_va_them_vao_gio_hang.png")
F_STUDIO = os.path.join(HV, "07_AnhChupManHinh", "Hinh_6.8_Syna_KOC_ao_giao_viec_tao_video_cho_Syna.png")
F_UC = os.path.join(HV, "01_SoDo_UseCase", "Hinh_3.7_So_do_use_case_tong_quat_cua_he_thong_SkinSyntaxVN_bo_UC13_sua_include.png")

NAVY, NAVY2, TEAL, TEALL = "17314A", "243549", "217D79", "E2F3EF"
BORD, BG, MUTED, WHITE, INK = "D9E3E8", "F7F9FB", "526574", "FFFFFF", "1F2D3D"
LIFE, SOFT, BEIGE, BEIGE_L = "9FB3C2", "EEF3F6", "B08A4E", "F7F1E6"
FONT = "Arial"
NAV = ["Problem", "Analysis", "Design", "Implement", "Evaluation", "Deployment", "Conclusion", "Demo"]
GVHD = "GVHD: ThS. Phạm Thị Xuân Hiền"


def rgb(h):
    return RGBColor.from_string(h)


def box(sl, x, y, w, h, fill=WHITE, line=BORD, lw=0.75, shape=MSO_SHAPE.RECTANGLE, radius=None):
    s = sl.shapes.add_shape(shape, Inches(x), Inches(y), Inches(w), Inches(h))
    if fill is None:
        s.fill.background()
    else:
        s.fill.solid()
        s.fill.fore_color.rgb = rgb(fill)
    if line is None:
        s.line.fill.background()
    else:
        s.line.color.rgb = rgb(line)
        s.line.width = Pt(lw)
    s.shadow.inherit = False
    if radius is not None:
        s.adjustments[0] = radius
    return s


def txt(sl, x, y, w, h, paras, size=12, color=INK, bold=False, align=PP_ALIGN.LEFT,
        anchor=MSO_ANCHOR.TOP, spc=None, italic=False, after=0, line=None):
    """paras: str (dòng tách bằng \\n) hoặc list; mỗi phần tử là str hoặc list[(text, opts)]."""
    tb = sl.shapes.add_textbox(Inches(x), Inches(y), Inches(w), Inches(h))
    tf = tb.text_frame
    tf.word_wrap = True
    tf.margin_left = tf.margin_right = tf.margin_top = tf.margin_bottom = 0
    tf.vertical_anchor = anchor
    if isinstance(paras, str):
        paras = paras.split("\n")
    for i, p in enumerate(paras):
        para = tf.paragraphs[0] if i == 0 else tf.add_paragraph()
        para.alignment = align
        if after:
            para.space_after = Pt(after)
        if line:
            para.line_spacing = line
        runs = p if isinstance(p, list) else [(p, {})]
        for t, o in runs:
            r = para.add_run()
            r.text = t
            f = r.font
            f.name = FONT
            f.size = Pt(o.get("size", size))
            f.bold = o.get("bold", bold)
            f.italic = o.get("italic", italic)
            f.color.rgb = rgb(o.get("color", color))
            s = o.get("spc", spc)
            if s:
                r._r.get_or_add_rPr().set("spc", str(s))
    return tb


def pic(sl, path, x, y, w, h, align="center"):
    iw, ih = Image.open(path).size
    r = min(w / iw, h / ih)
    pw, ph = iw * r, ih * r
    px = x + (w - pw) / 2 if align == "center" else x
    py = y + (h - ph) / 2
    return sl.shapes.add_picture(path, Inches(px), Inches(py), Inches(pw), Inches(ph))


def arrow(sl, x1, y1, x2, y2, color=NAVY2, w=1.25, dashed=False, head=True):
    c = sl.shapes.add_connector(MSO_CONNECTOR.STRAIGHT, Inches(x1), Inches(y1), Inches(x2), Inches(y2))
    c.line.color.rgb = rgb(color)
    c.line.width = Pt(w)
    ln = c.line._get_or_add_ln()
    if dashed:
        etree.SubElement(ln, qn("a:prstDash")).set("val", "dash")
    if head:
        te = etree.SubElement(ln, qn("a:tailEnd"))
        te.set("type", "triangle")
        te.set("w", "med")
        te.set("len", "med")
    return c


def num(sl, x, y, n, d=0.34, fill=TEAL, size=12):
    s = box(sl, x, y, d, d, fill=fill, line=None, shape=MSO_SHAPE.OVAL)
    tf = s.text_frame
    tf.margin_left = tf.margin_right = tf.margin_top = tf.margin_bottom = 0
    tf.vertical_anchor = MSO_ANCHOR.MIDDLE
    p = tf.paragraphs[0]
    p.alignment = PP_ALIGN.CENTER
    r = p.add_run()
    r.text = str(n)
    r.font.name, r.font.size, r.font.bold, r.font.color.rgb = FONT, Pt(size), True, rgb(WHITE)
    return s


def card(sl, x, y, w, h, label=None, body=None, fill=WHITE, line=BORD, accent=None, lcolor=TEAL,
         bsize=11, lw=0.75, bcolor=INK, after=3):
    box(sl, x, y, w, h, fill=fill, line=line, lw=lw)
    if accent:
        box(sl, x, y, w, 0.055, fill=accent, line=None)
    top = y + 0.17
    if label:
        txt(sl, x + 0.2, top, w - 0.4, 0.28, label.upper(), size=10, color=lcolor, bold=True, spc=120)
        top += 0.34
    if body:
        txt(sl, x + 0.2, top, w - 0.4, h - (top - y) - 0.1, body, size=bsize, color=bcolor, after=after)


def push_transition(sl):
    el = etree.fromstring('<p:transition xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" '
                          'spd="slow"><p:push dir="l"/></p:transition>')
    sld = sl._element
    anchor = sld.find(qn("p:clrMapOvr"))
    if anchor is None:
        anchor = sld.find(qn("p:cSld"))
    anchor.addnext(el)


def chrome(sl, section, title, active, page, nav=True):
    """Khung chung nền xanh rừng đậm như bìa: tiêu đề trắng, nhãn vàng; nội dung đặt trên khung sáng."""
    sl.background.fill.solid()
    sl.background.fill.fore_color.rgb = rgb(DK1)
    bg = box(sl, 0, 0, 13.333, 7.5, fill=DK1, line=None)
    bg.fill.gradient()
    bg.fill.gradient_angle = 35
    bg.fill.gradient_stops[0].color.rgb = rgb(DK1)
    bg.fill.gradient_stops[1].color.rgb = rgb(DK2)
    box(sl, 0, 0, 0.12, 7.5, fill=GOLD, line=None)
    txt(sl, 0.5, 0.32, 9.8, 0.3, section.upper(), size=11, color=GOLD, bold=True, spc=200)
    txt(sl, 0.5, 0.58, 10.3, 0.6, title, size=26, color=WHITE, bold=True)
    box(sl, 0.5, 1.25, 12.33, 0.01, fill=LINE, line=None)
    box(sl, 10.88, 0.3, 1.95, 0.6, fill=WHITE, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.2)
    pic(sl, LOGO, 10.98, 0.35, 1.75, 0.5)
    if nav:
        for i, n in enumerate(NAV):
            x = 0.5 + i * 1.06
            on = i == active
            s = box(sl, x, 6.98, 0.98, 0.27, fill=GOLD if on else DK1, line=None if on else LINE,
                    shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
            tf = s.text_frame
            tf.margin_left = tf.margin_right = tf.margin_top = tf.margin_bottom = 0
            tf.vertical_anchor = MSO_ANCHOR.MIDDLE
            p = tf.paragraphs[0]
            p.alignment = PP_ALIGN.CENTER
            r = p.add_run()
            r.text = n
            r.font.name, r.font.size, r.font.bold = FONT, Pt(9), on
            r.font.color.rgb = rgb(DK1 if on else SAGE)
    txt(sl, 9.1, 7.03, 3.05, 0.2, GVHD, size=9, color=SAGE, align=PP_ALIGN.RIGHT)
    txt(sl, 12.3, 6.98, 0.53, 0.27, "%02d" % page, size=12, color=GOLD, bold=True, align=PP_ALIGN.RIGHT,
        anchor=MSO_ANCHOR.MIDDLE)


def new(prs):
    sl = prs.slides.add_slide(prs.slide_layouts[6])
    push_transition(sl)
    return sl


def steps_list(sl, x, y, w, items, gap=0.78, nsize=11, tsize=12, dsize=10.5):
    for i, (t, d) in enumerate(items):
        yy = y + i * gap
        num(sl, x, yy, i + 1)
        txt(sl, x + 0.48, yy - 0.02, w - 0.48, 0.28, t, size=tsize, color=NAVY, bold=True)
        if d:
            txt(sl, x + 0.48, yy + 0.27, w - 0.48, gap - 0.3, d, size=dsize, color=MUTED)


def grid_table(sl, x, y, colw, rows, rowh=0.42, hl_col=None, size=11):
    """Bảng chữ: dòng đầu là tiêu đề; hl_col: chỉ số cột tô teal."""
    tw = sum(colw)
    for r, row in enumerate(rows):
        yy = y + r * rowh
        if r == 0:
            box(sl, x, yy, tw, rowh, fill=SOFT, line=None)
        cx = x
        for c, val in enumerate(row):
            hl = hl_col is not None and c == hl_col
            color = NAVY if r == 0 else (TEAL if hl else INK)
            txt(sl, cx + 0.12, yy, colw[c] - 0.2, rowh, val, size=size if r else size - 1,
                color=color, bold=(r == 0 or hl or c == 0), anchor=MSO_ANCHOR.MIDDLE,
                align=PP_ALIGN.LEFT if c == 0 else PP_ALIGN.CENTER)
            cx += colw[c]
        box(sl, x, yy + rowh - 0.01, tw, 0.012, fill=BORD, line=None)
    if hl_col is not None:
        hx = x + sum(colw[:hl_col])
        box(sl, hx, y, colw[hl_col], rowh * len(rows), fill=None, line=TEAL, lw=1.25)


# --------------------------------------------------------------------------- slides
DK1, DK2, DK3 = "0E2722", "143A31", "1E4E41"          # xanh rừng đậm cho trang bìa
GOLD, MINT, PALE, SAGE = "D9B26A", "7FD9A8", "E8F1EC", "9DBAAE"
LINE, CARD = "2C6553", "173F35"   # viền và thẻ trên nền tối


def s_title(prs):
    """Bìa nền xanh đậm, chữ trắng, điểm vàng và xanh bạc hà: tương phản cao."""
    sl = new(prs)
    sl.background.fill.solid()
    sl.background.fill.fore_color.rgb = rgb(DK1)
    bg = box(sl, 0, 0, 13.333, 7.5, fill=DK1, line=None)
    bg.fill.gradient()
    bg.fill.gradient_angle = 35
    bg.fill.gradient_stops[0].color.rgb = rgb(DK1)
    bg.fill.gradient_stops[1].color.rgb = rgb(DK2)
    box(sl, 0, 0, 0.12, 7.5, fill=GOLD, line=None)
    # vòng sáng sau mascot
    box(sl, 7.75, 0.85, 5.4, 5.4, fill=None, line="2C6553", lw=1.0, shape=MSO_SHAPE.OVAL)
    box(sl, 8.15, 1.25, 4.6, 4.6, fill=DK3, line=None, shape=MSO_SHAPE.OVAL)
    box(sl, 8.6, 1.7, 3.7, 3.7, fill="25604F", line=None, shape=MSO_SHAPE.OVAL)
    for cx, cy, d, c in [(8.0, 1.6, 0.16, MINT), (12.85, 2.3, 0.11, GOLD), (12.55, 5.75, 0.18, MINT),
                         (8.35, 5.55, 0.1, GOLD), (11.95, 0.95, 0.09, PALE)]:
        box(sl, cx, cy, d, d, fill=c, line=None, shape=MSO_SHAPE.OVAL)
    pic(sl, os.path.join(MASCOT, "syna_greeting.png"), 8.75, 1.35, 3.4, 4.1)
    # nhãn hai trọng tâm dưới mascot
    for i, (a, c) in enumerate([("CHATBOT SYNA", MINT), ("SYNA - KOC ẢO", GOLD)]):
        x = 8.25 + i * 2.3
        s = box(sl, x, 6.0, 2.1, 0.42, fill=DK1, line=c, lw=1.25, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
        txt(sl, x, 6.0, 2.1, 0.42, a, size=11, color=c, bold=True, align=PP_ALIGN.CENTER,
            anchor=MSO_ANCHOR.MIDDLE, spc=100)
    # logo trên nền trắng để không bị chìm
    box(sl, 0.6, 0.45, 2.75, 0.78, fill=WHITE, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.2)
    pic(sl, LOGO, 0.75, 0.53, 2.45, 0.62)
    pic(sl, os.path.join(MASCOT, "logo.png"), 3.5, 0.4, 0.88, 0.88)
    # chữ
    txt(sl, 0.6, 1.62, 7.2, 0.3, "KHÓA LUẬN TỐT NGHIỆP · KHOA CÔNG NGHỆ THÔNG TIN", size=12, color=GOLD,
        bold=True, spc=200)
    txt(sl, 0.6, 1.9, 7.2, 1.05, [[("SkinSyntax", {"color": WHITE}), ("VN", {"color": MINT})]], size=60,
        bold=True)
    box(sl, 0.62, 3.05, 1.3, 0.07, fill=GOLD, line=None)
    txt(sl, 0.6, 3.28, 7.0, 1.3, "XÂY DỰNG WEBSITE THƯƠNG MẠI ĐIỆN TỬ MỸ PHẨM TÍCH HỢP GỢI Ý CÁ NHÂN HÓA, "
        "CHATBOT LLM-RAG VÀ TẠO VIDEO NHÂN VẬT ẢO", size=19, color=PALE, bold=True, line=1.15)
    txt(sl, 0.6, 4.42, 7.0, 0.5, "Building a cosmetics e-commerce website with integrated personalized recommendation, "
        "LLM-RAG chatbot and virtual character video generation", size=10.5, color=SAGE, italic=True)
    for y, lab, val in [(5.08, "SINH VIÊN THỰC HIỆN", "Vũ Bích Vi · Lâm Nguyễn Mỹ Ngọc"),
                        (5.9, "GIẢNG VIÊN HƯỚNG DẪN", "ThS. Phạm Thị Xuân Hiền")]:
        box(sl, 0.6, y, 0.05, 0.68, fill=MINT, line=None)
        txt(sl, 0.8, y - 0.02, 6.6, 0.75, [[(lab, {"size": 10, "color": SAGE, "bold": True, "spc": 150})],
                                           [(val, {"size": 16, "color": WHITE, "bold": True})]], after=3)
    box(sl, 0.6, 6.72, 7.0, 0.01, fill="2C6553", line=None)
    txt(sl, 0.6, 6.85, 7.0, 0.3, "Trường Đại học Công nghiệp TP. Hồ Chí Minh · 12/2026", size=10, color=SAGE)
    txt(sl, 12.3, 6.95, 0.55, 0.3, "01", size=12, color=GOLD, bold=True, align=PP_ALIGN.RIGHT)


def s_agenda(prs, page):
    sl = new(prs)
    chrome(sl, "Overview", "Nội dung trình bày", -1, page)
    items = [("01", "Problem", "Bối cảnh và khảo sát 141 người"),
             ("02", "Analysis", "Mục tiêu, tác nhân và use case"),
             ("03", "Design", "Kiến trúc tổng thể, sequence chính"),
             ("04", "Implement", "Chatbot SYNA và Syna - KOC ảo"),
             ("05", "Evaluation", "Thực nghiệm AI và kiểm thử"),
             ("06", "Deployment", "AWS, Docker Compose, CI/CD"),
             ("07", "Conclusion", "Kết quả, hạn chế, hướng phát triển"),
             ("08", "Demo", "Gợi ý, chatbot SYNA và video Syna")]
    for i, (n, name, d) in enumerate(items):
        x = 0.5 + (i % 4) * 3.13
        y = 1.6 + (i // 4) * 2.6
        hl = name in ("Implement", "Demo")
        box(sl, x, y, 2.95, 2.35, fill=TEALL if hl else WHITE, line=TEAL if hl else BORD, lw=1.25 if hl else 0.75)
        if hl:
            txt(sl, x + 1.5, y + 0.22, 1.27, 0.25, "TRỌNG TÂM", size=9, color=TEAL, bold=True, spc=100,
                align=PP_ALIGN.RIGHT)
        txt(sl, x + 0.25, y + 0.25, 1.4, 0.55, n, size=30, color=TEAL, bold=True)
        txt(sl, x + 0.25, y + 1.0, 2.5, 0.35, name.upper(), size=15, color=NAVY, bold=True, spc=60)
        txt(sl, x + 0.25, y + 1.45, 2.5, 0.8, d, size=12, color=MUTED)


def s_problem(prs, page):
    """Giữ nội dung 3 cột khảo sát; giải pháp là 4 thẻ viền màu nằm ngay dưới cột nỗi đau."""
    sl = new(prs)
    chrome(sl, "Problem Statement", "Khách thiếu tư vấn, cửa hàng thiếu chi phí nhân sự", 0, page)
    txt(sl, 0.5, 1.38, 12.33, 0.28, "Khảo sát Google Forms, Likert 5 mức: 141 người gồm 106 khách hàng, 19 nhân viên "
        "và 16 chủ cửa hàng (tỷ lệ chọn mức 4-5)", size=11, color=SAGE)
    cols = [("Khách hàng", MINT, [("78%", "không biết những hoạt chất nào không nên dùng chung"),
                                  ("89%", "muốn được cảnh báo khi giỏ hàng có thành phần xung đột")]),
            ("Tư vấn", MINT, [("78%", "phải chờ lâu hoặc không nhận được câu trả lời chuyên môn khi hỏi trên sàn"),
                              ("90%", "sẵn sàng hỏi trợ lý AI tư vấn 24/7 thay vì chờ nhân viên")]),
            ("Chủ cửa hàng", GOLD, [("94%", "không đủ nhân lực và chi phí để ra video hoặc livestream đều đặn "
                                            "mỗi tuần"),
                                    ("94%", "khó kiểm soát KOL/KOC nói đúng thông tin thành phần sản phẩm")])]
    W, GAP = 3.99, 0.18
    for i, (lab, c, stats) in enumerate(cols):
        x = 0.5 + i * (W + GAP)
        box(sl, x, 1.78, W, 2.75, fill=CARD, line=None)
        box(sl, x, 1.78, W, 0.06, fill=c, line=None)
        txt(sl, x + 0.25, 1.96, 3.5, 0.3, lab.upper(), size=10.5, color=c, bold=True, spc=150)
        for j, (v, d) in enumerate(stats):
            yy = 2.4 + j * 1.05
            txt(sl, x + 0.25, yy, 1.5, 0.75, v, size=34, color=c, bold=True, anchor=MSO_ANCHOR.MIDDLE)
            txt(sl, x + 1.75, yy, 2.05, 0.75, d, size=11.5, color=PALE, anchor=MSO_ANCHOR.MIDDLE)
    txt(sl, 0.5, 4.61, 12.33, 0.3, "GIẢI PHÁP ĐỀ XUẤT · SKINSYNTAXVN", size=10.5, color=WHITE, bold=True, spc=150)
    half = (W - 0.14) / 2
    x3 = 0.5 + 2 * (W + GAP)
    fixes = [(0.5, W, MINT, "Gợi ý theo hồ sơ da, cảnh báo xung đột ngay trong giỏ",
              "kiểm tra hoạt chất trước khi đặt hàng", 14),
             (0.5 + W + GAP, W, MINT, "Chatbot SYNA tư vấn 24/7", "trả lời trên dữ liệu thật của cửa hàng", 14),
             (x3, half, GOLD, "Syna - KOC ảo tự làm video", "một câu giao việc", 12.5),
             (x3 + half + 0.14, half, GOLD, "Hai agent soát kịch bản", "đối chiếu dữ liệu gốc", 12.5)]
    for x, w, c, t, d, sz in fixes:
        arrow(sl, x + w / 2, 4.9, x + w / 2, 5.1, color=c, w=1.75)
        box(sl, x, 5.12, w, 0.98, fill=DK1, line=c, lw=1.5, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.12)
        txt(sl, x + 0.18, 5.12, w - 0.3, 0.98, [[(t, {"size": sz, "bold": True, "color": WHITE})],
                                              [(d, {"size": 10, "color": SAGE})]], anchor=MSO_ANCHOR.MIDDLE, after=2)
    txt(sl, 0.5, 6.28, 12.33, 0.45, [[("Nguyên tắc của nhóm:  ", {"bold": True, "color": GOLD}),
                                      ("AI được quyền tư vấn, nhưng không được nói sai và không được tự "
                                       "tiêu tiền của khách.", {"color": PALE})]],
        size=13, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)


def s_objectives(prs, page):
    sl = new(prs)
    chrome(sl, "Analysis", "Mục tiêu và 4 trụ cột chức năng", 1, page)
    box(sl, 0.5, 1.45, 12.33, 0.85, fill=TEALL, line=TEAL, lw=1.25)
    txt(sl, 0.72, 1.55, 11.9, 0.25, "MỤC TIÊU TỔNG QUÁT", size=10, color=TEAL, bold=True, spc=120)
    txt(sl, 0.72, 1.82, 11.9, 0.4, "Website mỹ phẩm tư vấn theo làn da với 3 phân hệ: thương mại điện tử, AI tư vấn, "
        "Syna - KOC ảo.", size=13, color=NAVY, bold=True)
    pillars = [("Gợi ý cá nhân hóa", "Hybrid Recommender theo hồ sơ da, nội dung, hành vi và Knowledge Graph; "
                "mỗi gợi ý kèm lý do phù hợp.", False),
               ("Chatbot SYNA", "RAG + Hybrid Search, LangGraph 4 nút, 10 ý định, 11 công cụ; đặt hàng ngay "
                "trong khung chat có OTP.", True),
               ("Syna - KOC ảo", "2 agent viết kịch bản, kiểm duyệt tự sửa, tạo giọng đọc và dựng video "
                "nhân vật Syna qua 9 bước.", True),
               ("An toàn thành phần", "11 luật, 55 cặp hoạt chất xung đột; cảnh báo ở giỏ hàng, đơn nháp "
                "và ảnh nhãn.", False)]
    for i, (t, d, hl) in enumerate(pillars):
        x = 0.5 + i * 3.13
        box(sl, x, 2.45, 2.95, 2.3, fill=WHITE, line=TEAL if hl else BORD, lw=1.5 if hl else 0.75)
        box(sl, x, 2.45, 2.95, 0.055, fill=TEAL if hl else NAVY, line=None)
        txt(sl, x + 0.22, 2.6, 2.5, 0.5, "%02d" % (i + 1), size=20, color=TEAL, bold=True)
        if hl:
            txt(sl, x + 1.3, 2.66, 1.45, 0.25, "NỔI BẬT", size=9, color=TEAL, bold=True, spc=100,
                align=PP_ALIGN.RIGHT)
        txt(sl, x + 0.22, 3.08, 2.55, 0.35, t, size=15, color=NAVY, bold=True)
        txt(sl, x + 0.22, 3.48, 2.55, 1.25, d, size=11, color=INK)
    txt(sl, 0.5, 4.86, 12.33, 0.45, [[("TÍNH NĂNG NỀN  ", {"bold": True, "color": GOLD, "size": 10, "spc": 120}),
                                      ("Tìm kiếm hiểu không dấu, viết tắt · Đọc nhãn thành phần từ ảnh · Livestream "
                                       "bán hàng qua LiveKit · Cảnh báo xung đột trong giỏ chỉ 46 ms", {})]],
        size=12, color=PALE, anchor=MSO_ANCHOR.MIDDLE)
    card(sl, 0.5, 5.45, 6.07, 1.3, "Tác nhân", "Khách vãng lai · Khách hàng · Nhân viên · Quản trị viên", bsize=13)
    card(sl, 6.76, 5.45, 6.07, 1.3, "Phạm vi",
         "Website responsive; 82 use case và use case con được đặc tả; ứng dụng di động ngoài phạm vi", bsize=13)


def s_usecase(prs, page):
    sl = new(prs)
    chrome(sl, "Analysis", "Tác nhân và use case tổng quát", 1, page)
    box(sl, 0.5, 1.45, 6.2, 5.35, fill=WHITE, line=BORD)
    txt(sl, 0.7, 1.55, 5.8, 0.25, "Sơ đồ use case tổng quát · 4 tác nhân", size=10.5, color=TEAL, italic=True)
    pic(sl, F_UC, 0.6, 1.85, 6.0, 4.9)
    groups = [("Khách vãng lai", "UC01-UC09", "Tìm kiếm thông minh, xem sản phẩm, quét nhãn thành phần, xem livestream"),
              ("Khách hàng", "UC10-UC25", "Hồ sơ da, giỏ hàng, kiểm tra xung đột, đặt hàng, chat với trợ lý AI Syna"),
              ("Nhân viên", "UC26-UC33", "Xử lý đơn, trả lời đánh giá, hỏi đáp, tin nhắn, ghim sản phẩm trong live"),
              ("Quản trị viên", "UC34-UC45", "Sản phẩm, voucher, Flash Sale, livestream, quản lý tạo video sản phẩm")]
    for i, (a, code, d) in enumerate(groups):
        y = 1.45 + i * 1.0
        box(sl, 6.95, y, 5.88, 0.88, fill=WHITE, line=BORD)
        box(sl, 6.95, y, 0.06, 0.88, fill=TEAL, line=None)
        txt(sl, 7.2, y + 0.1, 2.6, 0.3, a, size=13, color=NAVY, bold=True)
        txt(sl, 10.5, y + 0.12, 2.2, 0.3, code, size=10, color=TEAL, bold=True, align=PP_ALIGN.RIGHT)
        txt(sl, 7.2, y + 0.42, 5.5, 0.45, d, size=10.5, color=MUTED)
    box(sl, 6.95, 5.5, 5.88, 1.3, fill=TEALL, line=TEAL, lw=1.25)
    txt(sl, 7.2, 5.62, 5.4, 0.25, "USE CASE TRỌNG TÂM", size=10, color=TEAL, bold=True, spc=120)
    txt(sl, 7.2, 5.92, 5.5, 0.85, [[("UC25 ", {"bold": True, "color": NAVY}), ("Chat với trợ lý AI Syna", {})],
                                   [("UC43 ", {"bold": True, "color": NAVY}), ("Quản lý tạo video sản phẩm", {})],
                                   [("UC16.4 ", {"bold": True, "color": NAVY}),
                                    ("Kiểm tra xung đột thành phần trong giỏ", {})]], size=12, color=INK)


def s_arch(prs, page):
    sl = new(prs)
    chrome(sl, "Design", "Kiến trúc tổng thể hệ thống", 2, page)
    box(sl, 0.5, 1.45, 6.9, 5.35, fill=WHITE, line=TEAL, lw=1.25)
    txt(sl, 0.7, 1.55, 6.5, 0.25, "Docker Compose · 3 tầng · 4 kho dữ liệu", size=10.5, color=TEAL, italic=True)
    pic(sl, F_ARCH, 0.65, 1.85, 6.6, 4.9)
    card(sl, 7.6, 1.45, 5.23, 1.95, "Tầng ứng dụng",
         ["PHP Backend (MVC, BFF): giao diện, giỏ hàng, đơn hàng, xác thực",
          "AI Service: chatbot LangGraph, Search Service, Home Service",
          "Syna - KOC ảo: Celery worker và agent kịch bản CrewAI"], bsize=11)
    card(sl, 7.6, 3.55, 5.23, 1.5, "Tầng dữ liệu",
         ["MongoDB Atlas: dữ liệu nghiệp vụ · Redis: cache, hàng đợi",
          "ChromaDB: vector · Neo4j: Knowledge Graph sản phẩm"], bsize=11)
    card(sl, 7.6, 5.2, 5.23, 1.6, "Giao tiếp",
         ["Trình duyệt → Caddy (HTTPS) → Nginx → PHP",
          "PHP → dịch vụ AI: HTTP nội bộ + X-Internal-Token",
          "Bên ngoài: LLM, SePay, LiveKit, Cloudflare R2, email"], bsize=11, fill=TEALL, line=TEAL)


def _msg(sl, x1, y, x2, ret=False, color=NAVY2):
    c = sl.shapes.add_connector(MSO_CONNECTOR.STRAIGHT, Inches(x1), Inches(y), Inches(x2), Inches(y))
    c.line.color.rgb = rgb(color)
    c.line.width = Pt(1.0)
    ln = c.line._get_or_add_ln()
    if ret:
        etree.SubElement(ln, qn("a:prstDash")).set("val", "dash")
    te = etree.SubElement(ln, qn("a:tailEnd"))
    te.set("type", "arrow" if ret else "triangle")
    te.set("w", "med")
    te.set("len", "med")


def _actor(sl, x, y, label):
    """Hình người que theo UML cho tác nhân."""
    box(sl, x - 0.08, y, 0.16, 0.16, fill=WHITE, line=NAVY, lw=1.0, shape=MSO_SHAPE.OVAL)
    for a, b, c, d in [(x, y + 0.16, x, y + 0.3), (x - 0.12, y + 0.21, x + 0.12, y + 0.21),
                       (x, y + 0.3, x - 0.1, y + 0.42), (x, y + 0.3, x + 0.1, y + 0.42)]:
        arrow(sl, a, b, c, d, color=NAVY, w=1.0, head=False)
    txt(sl, x - 0.8, y + 0.42, 1.6, 0.18, label, size=9.5, color=NAVY, bold=True, align=PP_ALIGN.CENTER)


def s_sequence(prs, page):
    """UC25 theo đúng mã nguồn: trình duyệt chỉ nói chuyện với PHP (ChatSseRelay chuyển tiếp SSE),
    agent tạo đơn nháp bằng cách gọi ngược API nội bộ internal_agent_draft của PHP (scope draft:create),
    PHP gửi OTP qua email, xác minh OTP và ChatOrderConfirmService kiểm tra lại giá, tồn kho rồi mới ghi đơn.
    Ký hiệu UML: tác nhân hình người, thanh kích hoạt, gọi đồng bộ mũi tên đặc, trả về nét đứt mũi tên mở;
    lời trả về của lệnh gọi đồng bộ tới kho và LLM được lược theo quy ước UML."""
    sl = new(prs)
    chrome(sl, "Analysis & Design", "Key Use Case — Sequence Flow", 2, page)
    box(sl, 0.5, 1.42, 8.6, 5.4, fill=WHITE, line=TEAL, lw=1.25)
    txt(sl, 0.7, 1.5, 8.2, 0.25, "sd UC25 · Chat với SYNA và đặt hàng qua chatbot", size=10.5, color=TEAL,
        italic=True)
    # Theo quy ước hình 4.35 của báo cáo: khách chỉ thao tác trên boundary GD_ChatSyna; mọi kết quả trả về GD
    # để hiển thị, không có mũi tên nào đi thẳng từ hệ thống tới tác nhân.
    xs = [0.98, 2.33, 3.85, 5.4, 6.9, 8.36]
    _actor(sl, xs[0], 1.72, "Khách hàng")
    for i, l in enumerate([":GD_ChatSyna", ":PHP Backend (BFF)", ":AI Service", ":Kho dữ liệu",
                           ":Nhà cung cấp LLM"], 1):
        bnd = i == 1
        box(sl, xs[i] - 0.65, 1.86, 1.3, 0.36, fill=WHITE if bnd else (TEAL if i == 3 else NAVY),
            line=NAVY if bnd else None, lw=1.0)
        txt(sl, xs[i] - 0.65, 1.86, 1.3, 0.36, l, size=9, color=NAVY if bnd else WHITE, bold=True,
            align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
    for x in xs:
        arrow(sl, x, 2.24, x, 6.76, color=LIFE, w=0.9, dashed=True, head=False)
    steps = [(0, 1, "gửi câu hỏi tư vấn", 0), (1, 2, "gửi tin nhắn", 0), (2, 3, "gửi kèm token, scope", 0),
             (3, 3, "phân loại 10 ý định", 0), (3, 4, "BM25 + ChromaDB, RRF", 0),
             (3, 5, "lời nhắc + ngữ cảnh", 0), (3, 2, "SSE: trả lời, thẻ SP", 1),
             (2, 1, "hiển thị trả lời", 1),
             (0, 1, "“Đặt sản phẩm này”", 0), (1, 2, "gửi tin nhắn", 0), (2, 3, "chuyển tiếp tới agent", 0),
             (3, 2, "gọi API tạo đơn nháp", 0), (2, 4, "lưu nháp, giá, tồn kho", 0),
             (3, 2, "SSE: thẻ đơn nháp", 1), (2, 1, "hiển thị thẻ đơn nháp", 1),
             (0, 1, "bấm lấy mã OTP", 0), (1, 2, "yêu cầu OTP email", 0),
             (0, 1, "nhập mã OTP", 0), (1, 2, "xác nhận nháp + OTP", 0),
             (2, 4, "xác minh OTP, kiểm lại giá, tồn kho; ghi đơn", 0), (2, 1, "hiển thị mã đơn hàng", 1)]
    Y = [2.72 + i * 0.178 + (0.11 if i >= 4 else 0) + (0.33 if i >= 8 else 0) for i in range(len(steps))]
    # thanh kích hoạt (vẽ trước để mũi tên nằm trên)
    for lane, a, b in [(1, 0, 7), (2, 1, 7), (3, 2, 6), (4, 4, 4), (5, 5, 5), (1, 8, 14), (2, 9, 14),
                       (3, 10, 13), (4, 12, 12), (1, 15, 16), (2, 16, 16), (1, 17, 20), (2, 18, 20), (4, 19, 19)]:
        box(sl, xs[lane] - 0.06, Y[a] - 0.05, 0.12, Y[b] - Y[a] + (0.12 if lane in (4, 5) or a == b else 0.08),
            fill=TEALL if lane == 3 else WHITE, line=NAVY, lw=0.75)
    # hai giai đoạn
    for yy, lab in [(2.44, "TƯ VẤN"), (Y[8] - 0.36, "ĐẶT HÀNG QUA CHAT")]:
        if lab != "TƯ VẤN":
            arrow(sl, 0.6, yy + 0.02, 9.0, yy + 0.02, color=TEAL, w=0.75, dashed=True, head=False)
        s = box(sl, 0.6, yy - 0.06, 0.12 + len(lab) * 0.075, 0.19, fill=TEAL, line=None)
        txt(sl, 0.6, yy - 0.06, 0.12 + len(lab) * 0.075, 0.19, lab, size=7.5, color=WHITE, bold=True,
            align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE, spc=80)
    for i, ((a, b, lab, ret), y) in enumerate(zip(steps, Y), 1):
        lab = "%d: %s" % (i, lab)
        col = TEAL if ret else NAVY2
        if a == b:
            x = xs[a] + 0.06
            arrow(sl, x, y, x + 0.3, y, color=col, w=1.0, head=False)
            arrow(sl, x + 0.3, y, x + 0.3, y + 0.12, color=col, w=1.0, head=False)
            _msg(sl, x + 0.3, y + 0.12, x + 0.01, color=col)
            txt(sl, x + 0.38, y - 0.04, 1.6, 0.17, lab, size=7.5, color=NAVY, bold=True)
            continue
        d = 1 if b > a else -1
        oa, ob = (0 if a == 0 else 0.06), (0 if b == 0 else 0.06)   # tác nhân không có thanh kích hoạt
        _msg(sl, xs[a] + oa * d, y, xs[b] - ob * d, ret=bool(ret), color=col)
        w = len(lab) * 0.062 + 0.15
        lx = xs[a] + 0.1 if d > 0 else xs[a] - 0.1 - w
        if (a, b) == (2, 4) and 10 <= i - 1 <= 13:   # AI đang kích hoạt: đặt nhãn sau thanh AI
            lx = xs[3] + 0.1
        txt(sl, lx, y - 0.16, w, 0.15, lab, size=7.5, color=TEAL if ret else NAVY, bold=True,
            align=PP_ALIGN.LEFT if d > 0 else PP_ALIGN.RIGHT)
    # khung ý chính
    box(sl, 9.3, 1.42, 3.53, 5.4, fill=WHITE, line=BORD)
    txt(sl, 9.5, 1.55, 3.2, 0.25, "KEY INTERACTIONS", size=10, color=TEAL, bold=True, spc=120)
    ki = [("Định tuyến ý định", "Luật + LLM chia 10 ý định: hỏi đáp đi nhánh RAG, mua hàng đi nhánh agent.",
           "92,5%", "đúng 37/40 câu thử"),
          ("Trả lời có căn cứ", "LLM chỉ trả lời trên ngữ cảnh truy xuất; dự phòng Groq → Gemini → OpenAI.",
           "153-784 ms", "mỗi lượt Hybrid Search"),
          ("PHP giữ quyền giao dịch", "Agent chỉ được gọi API nội bộ có scope để tạo đơn nháp; đơn thật chỉ ghi "
           "sau OTP.", None, None)]
    for i, (t, dsc, v, vd) in enumerate(ki):
        yy = 1.98 + i * 1.6
        if v is None:
            box(sl, 9.42, yy - 0.12, 3.29, 1.5, fill=TEALL, line=TEAL, lw=1.0)
        num(sl, 9.55, yy, i + 1, d=0.3, size=11)
        txt(sl, 9.97, yy - 0.01, 2.7, 0.28, t, size=12, color=NAVY, bold=True)
        txt(sl, 9.97, yy + 0.3, 2.7, 0.75, dsc, size=10, color=MUTED)
        if v:
            txt(sl, 9.97, yy + 1.0, 2.7, 0.3, [[(v + "  ", {"size": 15, "bold": True, "color": TEAL}),
                                                (vd, {"size": 9.5, "color": INK})]])
        else:
            txt(sl, 9.97, yy + 1.0, 2.7, 0.3, "LLM không tự tạo đơn", size=11, color=TEAL, bold=True)


def _chip(sl, x, y, w, h, t, fill, color, size=9.5, line=None, bold=True, font=None):
    box(sl, x, y, w, h, fill=fill, line=line, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.3)
    tb = txt(sl, x, y, w, h, t, size=size, color=color, bold=bold, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
    if font:
        for r in tb.text_frame.paragraphs[0].runs:
            r.font.name = font


def s_chat_graph(prs, page):
    """Một tin nhắn đi qua SYNA: route -> nhánh agent / RAG -> trả lời; 11 công cụ thật theo scope (tools.py)."""
    sl = new(prs)
    chrome(sl, "Implementation · Chatbot SYNA", "Một tin nhắn đi qua SYNA như thế nào", 3, page)
    # khách hỏi
    txt(sl, 0.5, 1.45, 3.0, 0.25, "KHÁCH HỎI · VÍ DỤ", size=10, color=GOLD, bold=True, spc=150)
    box(sl, 0.5, 1.78, 3.0, 1.45, fill=PALE, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.15)
    txt(sl, 0.7, 1.78, 2.65, 1.45, "“Serum cho da dầu mụn dưới 400k, dùng chung với retinol được không?”",
        size=13, color=DK1, bold=True, italic=True, anchor=MSO_ANCHOR.MIDDLE)
    arrow(sl, 3.55, 2.5, 3.9, 2.5, color=GOLD, w=2.0)
    # route
    box(sl, 3.95, 1.78, 2.15, 1.45, fill=DK1, line=GOLD, lw=1.75, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.15)
    txt(sl, 4.05, 1.85, 1.95, 1.35, [[("ROUTE", {"size": 15, "bold": True, "color": GOLD, "spc": 150})],
                                     [("luật + LLM", {"size": 11, "color": PALE})], [("10 ý định", {"size": 11, "color": PALE})],
                                     [("92,5% đúng", {"size": 12, "bold": True, "color": WHITE})]],
        align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE, after=3)
    txt(sl, 3.95, 3.35, 2.15, 0.95, "Một câu nhiều ý định được xếp hàng đợi, xử lý lần lượt.", size=10,
        color=SAGE, align=PP_ALIGN.CENTER)
    # hai nhánh
    arrow(sl, 6.1, 2.2, 6.45, 1.95, color=MINT, w=2.25)
    arrow(sl, 6.1, 2.8, 6.45, 3.55, color=SAGE, w=1.0, dashed=True)
    box(sl, 6.5, 1.45, 3.45, 1.45, fill=CARD, line=MINT, lw=1.75, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.1)
    txt(sl, 6.68, 1.53, 3.1, 0.28, "NHÁNH AGENT · ĐANG CHẠY", size=10, color=MINT, bold=True, spc=120)
    txt(sl, 6.68, 1.82, 3.1, 0.3, "ADVISE · PRODUCT_INFO · BUY · CART · ORDER_STATUS", size=8.5, color=SAGE)
    _chip(sl, 6.68, 2.2, 1.45, 0.32, "search_products", MINT, DK1, size=9, font="Consolas")
    arrow(sl, 8.15, 2.36, 8.3, 2.36, color=MINT, w=1.25)
    _chip(sl, 8.32, 2.2, 1.45, 0.32, "check_conflicts", MINT, DK1, size=9, font="Consolas")
    txt(sl, 6.68, 2.56, 3.1, 0.3, "da dầu, ≤ 400k · đối chiếu retinol", size=9.5, color=PALE)
    box(sl, 6.5, 3.05, 3.45, 1.25, fill=CARD, line=LINE, lw=1.0, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.1)
    txt(sl, 6.68, 3.13, 3.1, 0.28, "NHÁNH RAG", size=10, color=GOLD, bold=True, spc=120)
    txt(sl, 6.68, 3.42, 3.1, 0.3, "KNOWLEDGE · STORE_SUPPORT · SKIN_SURVEY · SMALLTALK · OUT_OF_SCOPE",
        size=8.5, color=SAGE)
    txt(sl, 6.68, 3.85, 3.1, 0.3, "Hybrid Search: BM25 + ChromaDB, RRF → LLM", size=10, color=PALE)
    arrow(sl, 9.95, 2.17, 10.3, 2.5, color=MINT, w=2.25)
    arrow(sl, 9.95, 3.67, 10.3, 3.0, color=SAGE, w=1.0, dashed=True)
    # trả lời
    box(sl, 10.35, 1.45, 2.48, 2.85, fill=WHITE, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.08)
    txt(sl, 10.5, 1.55, 2.2, 0.25, "SYNA TRẢ LỜI · SSE", size=9.5, color=TEAL, bold=True, spc=100)
    for k, n in enumerate(["Thẻ sản phẩm đang bán", "Giá thật của cửa hàng", "Lý do hợp da dầu, mụn"]):
        y = 1.88 + k * 0.42
        box(sl, 10.5, y, 2.18, 0.35, fill=SOFT, line=None)
        txt(sl, 10.62, y, 2.0, 0.35, "✓  " + n, size=9.5, color=NAVY, bold=True, anchor=MSO_ANCHOR.MIDDLE)
    box(sl, 10.5, 3.2, 2.18, 0.95, fill=BEIGE_L, line=BEIGE)
    txt(sl, 10.6, 3.24, 2.0, 0.88, [[("Cảnh báo xung đột", {"bold": True, "color": BEIGE})],
                                    [("theo bộ luật 55 cặp hoạt chất, không để LLM tự đoán", {})]], size=9.5,
        color=INK, after=2)
    txt(sl, 0.5, 4.42, 12.33, 0.3, [[("Chịu lỗi từng phần:  ", {"bold": True, "color": GOLD}),
                                     ("Neo4j quá 600 ms thì chuyển RAG; LLM hết hạn mức thì Groq → Gemini → OpenAI. "
                                      "Khách thấy chậm hơn, không thấy lỗi.", {"color": PALE})]], size=11)
    # 11 công cụ theo scope
    txt(sl, 0.5, 4.88, 12.33, 0.25, "11 CÔNG CỤ CỦA AGENT, MỖI NHÓM MỘT QUYỀN RIÊNG", size=10.5, color=WHITE,
        bold=True, spc=150)
    groups = [("Tư vấn", "không cần đăng nhập", MINT,
               ["search_products", "get_product", "compare_products", "check_conflicts"], "chỉ đọc dữ liệu"),
              ("Giỏ hàng", "cart:write", MINT, ["view_cart", "add_to_cart", "remove_from_cart"],
               "phải đăng nhập; PHP kiểm tồn kho"),
              ("Đơn nháp", "draft:create", GOLD, ["get_checkout_defaults", "prepare_order_draft",
                                                  "reorder_from_order"], "chỉ đơn nháp, đơn thật cần OTP"),
              ("Tra đơn", "order:read", GOLD, ["get_order_status"], "chỉ đơn của chính khách")]
    for i, (t, sc, c, tools, note) in enumerate(groups):
        x = 0.5 + i * 3.11
        box(sl, x, 5.2, 2.97, 1.58, fill=CARD, line=None)
        box(sl, x, 5.2, 2.97, 0.05, fill=c, line=None)
        txt(sl, x + 0.18, 5.32, 2.7, 0.28, [[(t.upper() + "  ", {"color": c, "bold": True, "spc": 120}),
                                            (sc, {"color": SAGE})]], size=9.5)
        tb = txt(sl, x + 0.18, 5.65, 2.7, 1.1, tools, size=10, color=PALE)
        for para in tb.text_frame.paragraphs:
            for r in para.runs:
                r.font.name = "Consolas"
        txt(sl, x + 0.18, 6.45, 2.7, 0.28, note, size=9.5, color=c, italic=True)


def s_chat_rag(prs, page):
    """Đường ống RAG theo mã: contextualize_query -> BM25 || ChromaDB -> RRF (k=60, alpha=0,5) -> lời nhắc -> LLM/SSE."""
    sl = new(prs)
    chrome(sl, "Implementation · Chatbot SYNA", "RAG của SYNA: Hybrid Search và trả lời có căn cứ", 3, page)
    txt(sl, 0.5, 1.38, 12.33, 0.28, [[("Nguồn tri thức:  ", {"bold": True, "color": GOLD}),
                                      ("MongoDB Atlas → đồng bộ catalog → ChromaDB (collection products) và chỉ mục "
                                       "BM25", {"color": PALE})]], size=11)
    W, G = 2.3, 0.21
    xs = [0.5 + i * (W + G) for i in range(5)]
    top, h = 1.82, 2.45
    steps = [("01", "Viết lại câu hỏi", "LLM ghép lịch sử chat: “nó” thành tên sản phẩm vừa nhắc",
              "contextualize_query", GOLD),
             None,
             ("03", "Hợp nhất RRF", "chỉ dùng thứ hạng nên không phải cân hai thang điểm khác nhau",
              "0,5/(60+r_vec)\n+ 0,5/(60+r_bm25)", MINT),
             ("04", "Dựng lời nhắc", "chỉ đưa các đoạn tốt nhất; luật: chỉ trả lời theo ngữ cảnh, không bịa",
              "top-k đoạn → lời nhắc", GOLD),
             ("05", "LLM sinh, SSE", "trả từng phần kèm thẻ sản phẩm; dự phòng Groq → Gemini → OpenAI",
              "text/event-stream", GOLD)]
    for i, st in enumerate(steps):
        x = xs[i]
        if i < 4:
            arrow(sl, x + W + 0.02, top + h / 2, x + W + G - 0.02, top + h / 2, color=MINT if i in (1, 2) else GOLD,
                  w=2.0)
        if st is None:      # bước 2: hai nhánh song song
            txt(sl, x, top - 0.02, W, 0.28, "02 · HYBRID SEARCH", size=9.5, color=MINT, bold=True, spc=80)
            for k, (t, d) in enumerate([("BM25", "khớp từ khóa: tên, thương hiệu, hoạt chất"),
                                        ("Vector · ChromaDB", "static-similarity-mrl-multilingual-v1")]):
                y = top + 0.32 + k * 1.08
                box(sl, x, y, W, 0.98, fill=CARD, line=MINT, lw=1.25)
                txt(sl, x + 0.14, y + 0.08, W - 0.25, 0.85, [[(t, {"size": 12.5, "bold": True, "color": WHITE})],
                                                            [(d, {"size": 9.5, "color": PALE})]], after=3)
            continue
        n, t, d, code, c = st
        box(sl, x, top, W, h, fill=CARD, line=c, lw=1.25)
        txt(sl, x + 0.15, top + 0.12, W - 0.3, 0.3, n, size=11, color=c, bold=True, spc=100)
        txt(sl, x + 0.15, top + 0.42, W - 0.3, 0.35, t, size=13.5, color=WHITE, bold=True)
        txt(sl, x + 0.15, top + 0.82, W - 0.3, 0.9, d, size=10, color=PALE)
        tb = txt(sl, x + 0.15, top + 1.75, W - 0.3, 0.6, code, size=9.5, color=c, bold=True)
        for para in tb.text_frame.paragraphs:
            for r in para.runs:
                r.font.name = "Consolas"
    # ba thẻ dưới
    cards = [("Vì sao dùng Hybrid Search", MINT,
              [("BM25 bắt đúng tên riêng, hoạt chất như “niacinamide”.", PALE),
               ("Vector hiểu câu tự nhiên như “da bóng dầu cả ngày”.", PALE),
               ("Mỗi bên bù chỗ yếu của bên kia.", WHITE)]),
             ("Hybrid Search vs chỉ vector", GOLD, None),
             ("Hai nhánh bổ sung", MINT,
              [("Câu nhiều điều kiện (loại da, giá, hoạt chất cần tránh) đi Knowledge Graph Neo4j; quá 600 ms "
                "thì về RAG.", PALE),
               ("Rerank cross-encoder mmarco-mMiniLMv2: Precision@5 lên 0,447 nhưng 5,28 s nên không bật mặc định.",
                PALE)])]
    for i, (t, c, lines) in enumerate(cards):
        x = 0.5 + i * 4.17
        box(sl, x, 4.48, 3.99, 2.3, fill=CARD, line=None)
        box(sl, x, 4.48, 3.99, 0.05, fill=c, line=None)
        txt(sl, x + 0.22, 4.62, 3.6, 0.28, t.upper(), size=10, color=c, bold=True, spc=120)
        if lines:
            txt(sl, x + 0.22, 4.98, 3.6, 1.75, [[(l, {"color": col})] for l, col in lines], size=11, after=6)
        else:
            for k, (m, a, b) in enumerate([("Hit@5", "0,667", "0,700"), ("MRR@10", "0,541", "0,641"),
                                           ("Faithfulness", "0,648", "0,681"), ("Độ trễ", "0,02 s", "0,08 s")]):
                y = 4.98 + k * 0.43
                txt(sl, x + 0.22, y, 1.45, 0.38, m, size=11, color=PALE, anchor=MSO_ANCHOR.MIDDLE)
                txt(sl, x + 1.6, y, 0.85, 0.38, a, size=11, color=SAGE, anchor=MSO_ANCHOR.MIDDLE,
                    align=PP_ALIGN.RIGHT)
                txt(sl, x + 2.5, y, 0.3, 0.38, "→", size=11, color=SAGE, anchor=MSO_ANCHOR.MIDDLE,
                    align=PP_ALIGN.CENTER)
                txt(sl, x + 2.85, y, 0.95, 0.38, b, size=14, color=GOLD, bold=True, anchor=MSO_ANCHOR.MIDDLE)


def s_chat_order(prs, page):
    sl = new(prs)
    chrome(sl, "Implementation · Chatbot SYNA", "Mua hàng ngay trong khung chat, PHP giữ quyền tạo đơn", 3, page)
    box(sl, 0.5, 1.45, 7.45, 4.5, fill=WHITE, line=BORD)
    pic(sl, F_CHAT, 0.6, 1.55, 7.25, 4.3)
    items = [("Khách: “mua sản phẩm thứ 2 cho mình”", None),
             ("PHP BFF xác thực phiên, cấp scope cho agent", None),
             ("Agent thêm giỏ hoặc chuẩn bị đơn nháp", None),
             ("PHP kiểm tra quyền, giá, tồn kho, xung đột", None),
             ("Khách xem lại đơn và nhập OTP", None),
             ("PHP ghi đơn hàng vào MongoDB", None)]
    box(sl, 8.15, 1.45, 4.68, 4.5, fill=WHITE, line=BORD)
    txt(sl, 8.38, 1.58, 4.2, 0.25, "6 BƯỚC ĐẶT HÀNG QUA CHAT", size=10, color=TEAL, bold=True, spc=120)
    for i, (t, _) in enumerate(items):
        yy = 2.0 + i * 0.64
        num(sl, 8.38, yy, i + 1, d=0.32, fill=TEAL if i in (0, 4) else NAVY, size=11)
        txt(sl, 8.85, yy - 0.02, 3.85, 0.4, t, size=11.5, color=INK, anchor=MSO_ANCHOR.MIDDLE)
    box(sl, 0.5, 6.12, 12.33, 0.65, fill=TEALL, line=TEAL, lw=1.25)
    txt(sl, 0.75, 6.12, 11.9, 0.65, [[("NGUYÊN TẮC  ", {"bold": True, "color": TEAL, "size": 10, "spc": 120}),
                                      ("LLM không tự tạo đơn; mọi giao dịch đi qua kiểm tra phía máy chủ PHP và "
                                       "xác nhận OTP của khách.", {"bold": True, "color": NAVY})]],
        size=13, anchor=MSO_ANCHOR.MIDDLE)


def s_syna_flow(prs, page):
    sl = new(prs)
    chrome(sl, "Implementation · Syna - KOC ảo", "Syna - KOC ảo: 9 bước tự động sản xuất video", 3, page)
    steps = [("Thu thập dữ liệu", "Sản phẩm và giá"), ("Truy xuất kiến thức", "ChromaDB: đoạn về hoạt chất"),
             ("Viết kịch bản", "2 agent Biên kịch, Biên tập"), ("Kiểm tra, tự sửa", "Đối chiếu dữ liệu gốc, lọc từ cấm"),
             ("Duyệt", "Tự động hoặc thủ công"), ("Giọng đọc", "TTS: âm thanh + mốc thời gian"),
             ("Dựng hình Syna", "Video nhân vật"), ("Hậu kỳ FFmpeg", "Nhạc nền, chuẩn hóa âm lượng"),
             ("Xuất bản", "Lưu R2, gắn vào trang sản phẩm")]
    for i, (t, d) in enumerate(steps):
        r, c = divmod(i, 3)
        x = 0.5 + c * 3.0
        y = 1.45 + r * 1.38
        hl = i in (2, 3)
        box(sl, x, y, 2.82, 1.22, fill=TEALL if hl else WHITE, line=TEAL if hl else BORD, lw=1.25 if hl else 0.75)
        box(sl, x + 0.2, y + 0.17, 0.5, 0.045, fill=BEIGE if not hl else TEAL, line=None)
        txt(sl, x + 0.2, y + 0.27, 0.6, 0.3, "%02d" % (i + 1), size=12, color=TEAL, bold=True)
        txt(sl, x + 0.75, y + 0.25, 2.0, 0.35, t, size=13, color=NAVY, bold=True)
        txt(sl, x + 0.2, y + 0.68, 2.5, 0.5, d, size=10.5, color=MUTED)
        if c < 2:
            arrow(sl, x + 2.84, y + 0.61, x + 2.98, y + 0.61, color=LIFE, w=1.0)
    box(sl, 9.55, 1.45, 3.28, 4.02, fill=TEALL, line=None)
    pic(sl, os.path.join(MASCOT, "syna_recommend.png"), 9.55, 1.55, 3.28, 2.1)
    txt(sl, 9.75, 3.7, 2.9, 0.25, "HAI CHẾ ĐỘ DUYỆT", size=10, color=TEAL, bold=True, spc=120)
    txt(sl, 9.75, 4.0, 2.9, 1.45, [[("Thủ công: ", {"bold": True, "color": NAVY}),
                                    ("dừng chờ quản trị viên duyệt lời thoại.", {})],
                                   [("Tự động: ", {"bold": True, "color": NAVY}),
                                    ("đạt kiểm tra thì đăng lên trang sản phẩm.", {})]], size=11, after=4)
    card(sl, 0.5, 5.65, 4.0, 1.1, "Khung kịch bản", "Video 7 phần: mở đầu, vấn đề, giới thiệu, thông số, "
         "thành phần, cách dùng, kết.", bsize=10.5)
    card(sl, 4.67, 5.65, 4.0, 1.1, "Bền vững", "Celery lưu bước hiện tại và số lần thử lại; khởi động lại "
         "vẫn chạy tiếp.", bsize=10.5)
    card(sl, 8.84, 5.65, 3.99, 1.1, "An toàn", "Đăng lên nền tảng bên ngoài bị khóa mặc định ở cả 2 chế độ.",
         bsize=10.5, fill=TEALL, line=TEAL)


def s_syna_agents(prs, page):
    sl = new(prs)
    chrome(sl, "Implementation · Syna - KOC ảo", "Nhóm 2 agent viết kịch bản và vòng kiểm duyệt tự sửa", 3, page)
    box(sl, 0.5, 1.45, 12.33, 3.4, fill=WHITE, line=TEAL, lw=1.25)
    txt(sl, 0.7, 1.55, 8.0, 0.25, "CrewAI · Process.sequential · openai/gpt-oss-20b qua Groq", size=10.5,
        color=TEAL, italic=True)
    pic(sl, F_AGENT, 0.6, 1.85, 8.6, 2.95)
    box(sl, 9.4, 1.85, 3.25, 2.8, fill=SOFT, line=None)
    txt(sl, 9.58, 1.98, 2.95, 0.25, "RAG CHO KỊCH BẢN", size=10, color=TEAL, bold=True, spc=120)
    txt(sl, 9.58, 2.3, 2.95, 2.3, "Câu truy vấn từ tên, thương hiệu, thành phần, loại da được đổi thành vector "
        "để lấy 3 mô tả gần nhất trong ChromaDB, làm kiến thức cho phần Ingredients.", size=11, color=INK)
    card(sl, 0.5, 5.05, 3.99, 1.7, "Agent Biên kịch", "Nhiệt độ 0,65 · viết đủ các phần theo khung, giọng nói "
         "tự nhiên, dùng cụm giá cho sẵn.", accent=NAVY, bsize=11)
    card(sl, 4.67, 5.05, 3.99, 1.7, "Agent Biên tập", "Nhiệt độ 0,25 · soát 5 tiêu chí rồi sửa trực tiếp, giữ "
         "nguyên dòng tiêu đề phần.", accent=NAVY, bsize=11)
    card(sl, 8.84, 5.05, 3.99, 1.7, "Mô hình phối hợp", "Sequential có Evaluator-Optimizer: kiểm tra luật + LLM, "
         "tự sửa tối đa 3 lần, vẫn lỗi thì chuyển người duyệt.", fill=TEALL, line=TEAL, bsize=11)


def s_features(prs, page):
    sl = new(prs)
    chrome(sl, "Implementation", "Các tính năng nền giúp khách chọn đúng sản phẩm", 3, page)
    fs = [("Gợi ý theo hồ sơ da", "Hybrid Recommender, xếp hạng Bayes; mỗi sản phẩm có ô Vì sao phù hợp."),
          ("Tìm kiếm thông minh", "Hiểu không dấu, viết tắt; tìm kiếm 5 nhánh, lọc theo loại da và vấn đề da."),
          ("Knowledge Graph Neo4j", "Sản phẩm, thành phần, loại da, vấn đề da và 55 cặp hoạt chất xung đột."),
          ("Cảnh báo xung đột trong giỏ", "11 luật, 55 cặp; phân vị 95 là 46 ms; không phụ thuộc mô hình ngôn ngữ."),
          ("Đọc nhãn thành phần từ ảnh", "Khách chụp bảng thành phần, hệ thống đọc và kiểm tra xung đột."),
          ("Livestream bán hàng", "Phòng live trên website qua LiveKit: ghim sản phẩm, mua ngay, phát voucher.")]
    for i, (t, d) in enumerate(fs):
        r, c = divmod(i, 3)
        x = 0.5 + c * 4.17
        y = 1.5 + r * 2.68
        box(sl, x, y, 3.99, 2.45, fill=WHITE, line=BORD)
        box(sl, x, y, 3.99, 0.055, fill=TEAL if i in (0, 3) else NAVY, line=None)
        txt(sl, x + 0.25, y + 0.3, 1.0, 0.45, "%02d" % (i + 1), size=22, color=TEAL, bold=True)
        txt(sl, x + 0.25, y + 0.85, 3.5, 0.4, t, size=15, color=NAVY, bold=True)
        txt(sl, x + 0.25, y + 1.3, 3.5, 1.1, d, size=12, color=INK)


def s_eval_chat(prs, page):
    sl = new(prs)
    chrome(sl, "Evaluation", "Thực nghiệm chatbot SYNA", 4, page)
    box(sl, 0.5, 1.42, 12.33, 0.5, fill=TEALL, line=TEAL, lw=1.25)
    txt(sl, 0.72, 1.42, 11.9, 0.5, [[("TÓM TẮT   ", {"color": TEAL, "size": 10, "spc": 120}),
                                     ("Định tuyến 92,5% · Công cụ đồ thị 31/32 câu đạt toàn bộ ràng buộc · "
                                      "RRF Hit@5 0,700", {"color": NAVY})]], size=13, bold=True,
        anchor=MSO_ANCHOR.MIDDLE)
    box(sl, 0.5, 2.1, 7.6, 4.65, fill=WHITE, line=BORD)
    txt(sl, 0.72, 2.22, 7.2, 0.25, "TRUY XUẤT RAG · 30 CÂU · 3 CẤU HÌNH", size=10, color=TEAL, bold=True, spc=120)
    rows = [["Chỉ số", "Chỉ vector", "RRF", "RRF + rerank"],
            ["Hit@5", "0,667", "0,700", "0,733"], ["MRR@10", "0,541", "0,641", "0,555"],
            ["nDCG@10", "0,357", "0,409", "0,411"], ["Precision@5", "0,353", "0,400", "0,447"],
            ["Faithfulness", "0,648", "0,681", "0,704"], ["Độ trễ truy xuất", "0,02 s", "0,08 s", "5,28 s"]]
    grid_table(sl, 0.72, 2.6, [2.3, 1.6, 1.4, 1.85], rows, rowh=0.44, hl_col=2)
    txt(sl, 0.72, 5.82, 7.2, 0.85, "Chọn RRF làm mặc định: không chỉ số truy xuất nào giảm, độ trễ chỉ tăng "
        "0,06 s. Chênh lệch Hit@5 tương ứng 1 trên 30 câu nên còn trong mức nhiễu.", size=10.5, color=MUTED)
    for i, (lab, v, d) in enumerate([
            ("Bộ định tuyến ý định", "92,5%", "37/40 câu, 10 ý định; khoảng tin cậy 95% là 80-97%. Điểm yếu: "
             "BUY có Recall 0,813 với câu ngắn, gián tiếp."),
            ("Công cụ đồ thị", "31/32", "câu đạt toàn bộ ràng buộc. 32/32 câu định tuyến đúng; câu còn lại "
             "quá hạn 600 ms nên chuyển sang RAG. Không sản phẩm nào sai điều kiện.")]):
        y = 2.1 + i * 2.38
        box(sl, 8.3, y, 4.53, 2.27, fill=TEALL if i == 0 else WHITE, line=TEAL if i == 0 else BORD)
        txt(sl, 8.52, y + 0.15, 4.1, 0.25, lab.upper(), size=10, color=TEAL, bold=True, spc=120)
        txt(sl, 8.52, y + 0.45, 4.1, 0.7, v, size=32, color=NAVY, bold=True)
        txt(sl, 8.52, y + 1.2, 4.1, 1.0, d, size=11, color=INK)


def s_eval_syna(prs, page):
    sl = new(prs)
    chrome(sl, "Evaluation", "Thực nghiệm nhóm agent viết kịch bản (30 sản phẩm)", 4, page)
    box(sl, 0.5, 1.45, 6.4, 3.45, fill=WHITE, line=BORD)
    txt(sl, 0.72, 1.58, 6.0, 0.25, "KỊCH BẢN KHÔNG CÓ LỖI TỰ ĐỘNG", size=10, color=TEAL, bold=True, spc=120)
    bars = [("A · Một lần gọi", 53.3, "B7C7D3"), ("B1 · Bản nháp", 36.7, "B7C7D3"), ("B2 · Multi-agent", 93.3, TEAL)]
    for i, (lab, v, col) in enumerate(bars):
        y = 2.1 + i * 0.9
        txt(sl, 0.72, y, 1.75, 0.5, lab, size=11, color=NAVY, bold=True, anchor=MSO_ANCHOR.MIDDLE)
        box(sl, 2.5, y + 0.08, 3.3, 0.34, fill=SOFT, line=None)
        box(sl, 2.5, y + 0.08, 3.3 * v / 100, 0.34, fill=col, line=None)
        txt(sl, 5.88, y, 0.95, 0.5, ("%.1f%%" % v).replace(".", ","), size=13, color=TEAL if i == 2 else NAVY,
            bold=True, anchor=MSO_ANCHOR.MIDDLE)
    card(sl, 0.5, 5.05, 6.4, 1.7, "Kiểm định", "B2 so với A: 53,3% lên 93,3% (McNemar, p < 0,001). Lỗi tạo khan "
         "hiếm chưa xác thực giảm từ 10 xuống 0. Agent Biên tập chỉ sửa 1,35% số ký tự.", fill=TEALL, line=TEAL,
         bsize=11.5)
    box(sl, 7.1, 1.45, 5.73, 3.45, fill=WHITE, line=BORD)
    txt(sl, 7.3, 1.58, 5.3, 0.25, "CHỈ SỐ THEO 3 NHÁNH", size=10, color=TEAL, bold=True, spc=120)
    rows = [["Chỉ số", "A", "B1", "B2"], ["Lỗi tự động TB / kịch bản", "0,60", "0,70", "0,07"],
            ["Đạt kiểm duyệt nghiêm ngặt", "27,3%", "30,8%", "63,6%"], ["Đúng độ dài 90-150 s", "60,0%", "56,7%", "63,3%"],
            ["Thời gian sinh (trung vị)", "3,7 s", "11,7 s", "11,7 s"]]
    grid_table(sl, 7.3, 1.95, [2.55, 0.95, 0.95, 0.95], rows, rowh=0.55, hl_col=3, size=10.5)
    box(sl, 7.1, 5.05, 5.73, 1.7, fill=BEIGE_L, line=BEIGE)
    txt(sl, 7.3, 5.2, 5.3, 0.25, "ĐÁNH ĐỔI", size=10, color=BEIGE, bold=True, spc=120)
    txt(sl, 7.3, 5.5, 5.35, 1.2, "Giám khảo chấm bản một lần gọi tự nhiên hơn (4,31 so với 3,62) và hấp dẫn hơn "
        "(3,93 so với 3,07); thời gian sinh tăng khoảng 8 giây mỗi kịch bản.", size=11.5, color=INK)


def s_test_deploy(prs, page):
    sl = new(prs)
    chrome(sl, "Deployment", "Kiểm thử và triển khai trên AWS", 5, page)
    stats = [("488/490", "testcase theo use case đạt (Playwright); 2 không đạt, 0 chưa chạy", True),
             ("868/869", "lượt kiểm thử hệ thống đạt", False),
             ("633 · 890", "kiểm thử tự động (pytest) đạt: 633 của AI Service, 890 của Syna - KOC ảo", False),
             ("8/8", "bước E2E giỏ hàng trong khung chat", False)]
    for i, (v, d, hl) in enumerate(stats):
        r, c = divmod(i, 2)
        x = 0.5 + c * 3.17
        y = 1.45 + r * 2.0
        box(sl, x, y, 3.0, 1.85, fill=TEALL if hl else WHITE, line=TEAL if hl else BORD, lw=1.25 if hl else 0.75)
        txt(sl, x + 0.22, y + 0.2, 2.6, 0.6, v, size=24, color=TEAL if hl else NAVY, bold=True)
        txt(sl, x + 0.22, y + 0.9, 2.6, 0.9, d, size=11, color=INK)
    card(sl, 0.5, 5.5, 6.17, 1.25, "2 ca không đạt, đã rõ nguyên nhân", "UC40.3 xóa đánh giá mới xóa mềm (cần sửa mã); "
         "UC09 đặc tả có luồng lỗi mà hệ thống chưa có (cần sửa tài liệu).", bsize=11)
    box(sl, 6.87, 1.45, 5.96, 5.3, fill=WHITE, line=TEAL, lw=1.25)
    txt(sl, 7.1, 1.58, 5.5, 0.25, "QUY TRÌNH PHÁT HÀNH", size=10, color=TEAL, bold=True, spc=120)
    flow = [("GitHub", "mã nguồn, pull request"), ("GitHub Actions", "CI/CD: test, build"),
            ("AWS · Docker Compose", "các dịch vụ chạy trong container"), ("skinsyntaxvn.app", "Caddy cấp HTTPS")]
    for i, (t, d) in enumerate(flow):
        y = 2.0 + i * 1.0
        hl = i == 3
        box(sl, 7.25, y, 5.2, 0.72, fill=TEALL if hl else SOFT, line=TEAL if hl else None)
        txt(sl, 7.45, y, 2.6, 0.72, t, size=13, color=TEAL if hl else NAVY, bold=True, anchor=MSO_ANCHOR.MIDDLE)
        txt(sl, 9.95, y, 2.4, 0.72, d, size=10.5, color=MUTED, anchor=MSO_ANCHOR.MIDDLE)
        if i < 3:
            arrow(sl, 9.85, y + 0.73, 9.85, y + 0.99, color=TEAL, w=1.25)
    txt(sl, 7.1, 6.05, 5.5, 0.6, "Dữ liệu nghiệp vụ trên MongoDB Atlas; Redis, ChromaDB, Neo4j chạy cùng "
        "Docker Compose.", size=10.5, color=MUTED)


def s_conclusion(prs, page):
    sl = new(prs)
    chrome(sl, "Conclusion", "Kết luận, hạn chế và hướng phát triển", 6, page)
    cols = [("Kết quả đạt được", TEALL, TEAL,
             ["- 3 phân hệ cho 4 nhóm tác nhân, chạy tại skinsyntaxvn.app",
              "- Chatbot SYNA: 10 ý định, 11 công cụ, đặt hàng có OTP",
              "- Syna - KOC ảo: 9 bước, kịch bản không lỗi tự động 93,3%",
              "- Hơn 1.500 kiểm thử tự động đạt"]),
            ("Hạn chế", WHITE, BORD,
             ["- RAG còn yếu: Precision@5 0,400, Faithfulness 0,681",
              "- Bộ đánh giá nhỏ (40 và 30 câu), nhãn sinh tự động",
              "- Phụ thuộc hạn mức miễn phí của nhà cung cấp LLM",
              "- Trang chủ trên AWS mất 5,6-6,4 s cho byte đầu tiên"]),
            ("Hướng phát triển", WHITE, BORD,
             ["- Embedding đa ngôn ngữ (bge-m3, multilingual-e5)",
              "- Chuyên gia da liễu duyệt bộ luật xung đột",
              "- Đánh giá Collaborative Filtering trên dữ liệu thật",
              "- Phát livestream Syna lên YouTube, Facebook"])]
    for i, (t, f, l, lines) in enumerate(cols):
        x = 0.5 + i * 4.17
        box(sl, x, 1.45, 3.99, 5.3, fill=f, line=l, lw=1.25 if f == TEALL else 0.75)
        box(sl, x, 1.45, 3.99, 0.055, fill=TEAL if i == 0 else (NAVY if i == 2 else BEIGE), line=None)
        txt(sl, x + 0.25, 1.68, 3.5, 0.3, t.upper(), size=11, color=TEAL if i != 1 else BEIGE, bold=True, spc=120)
        txt(sl, x + 0.25, 2.15, 3.5, 4.5, lines, size=12.5, color=INK, after=14)


VID_DIR = os.path.join(HERE, "video_demo")


def s_demo(prs, page, idx, section, title, img, items, mascot, video=None):
    sl = new(prs)
    chrome(sl, section, title, 7, page)
    s = box(sl, 0.75 + len(section) * 0.13, 0.31, 1.15, 0.26, fill=TEAL, line=None,
            shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
    txt(sl, s.left / 914400, 0.31, 1.15, 0.26, "LIVE DEMO", size=9, color=WHITE, bold=True, align=PP_ALIGN.CENTER,
        anchor=MSO_ANCHOR.MIDDLE, spc=100)
    vpath = os.path.join(VID_DIR, video) if video else None
    has_vid = bool(vpath and os.path.isfile(vpath))
    box(sl, 0.5, 1.45, 7.9, 5.3, fill="0F2234" if has_vid else WHITE, line=None if has_vid else BORD)
    if has_vid:
        # video demo quay từ hệ thống thật, khung 16:9 nằm giữa ô ảnh; poster là khung tiêu đề của video
        poster = os.path.splitext(vpath)[0] + "_poster.jpg"
        vw, vh = 7.7, 7.7 * 9 / 16
        sl.shapes.add_movie(vpath, Inches(0.6), Inches(1.55 + (5.1 - vh) / 2), Inches(vw), Inches(vh),
                            poster_frame_image=poster if os.path.isfile(poster) else None, mime_type="video/mp4")
    else:
        pic(sl, img, 0.6, 1.55, 7.7, 5.1)
    box(sl, 8.6, 1.45, 4.23, 5.3, fill=WHITE, line=TEAL, lw=1.25)
    txt(sl, 8.82, 1.6, 3.0, 0.25, "KỊCH BẢN DEMO", size=10, color=TEAL, bold=True, spc=120)
    pic(sl, os.path.join(MASCOT, mascot), 11.75, 1.5, 0.95, 1.05)
    for i, (t, d) in enumerate(items):
        yy = 2.6 + i * 0.83
        num(sl, 8.82, yy, i + 1, d=0.32, size=11)
        txt(sl, 9.28, yy - 0.03, 3.4, 0.3, t, size=11.5, color=NAVY, bold=True)
        txt(sl, 9.28, yy + 0.27, 3.4, 0.5, d, size=10, color=MUTED)


def s_demo_reco(prs, page, items, mascot):
    """Demo 1: gợi ý theo hồ sơ da nối tiếp chatbot SYNA, hai ảnh chụp màn hình."""
    sl = new(prs)
    chrome(sl, "Demo 1/2 · Gợi ý và chatbot SYNA", "Demo gợi ý cá nhân hóa và chatbot SYNA", 7, page)
    box(sl, 6.0, 0.31, 1.15, 0.26, fill=TEAL, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
    txt(sl, 6.0, 0.31, 1.15, 0.26, "LIVE DEMO", size=9, color=WHITE, bold=True, align=PP_ALIGN.CENTER,
        anchor=MSO_ANCHOR.MIDDLE, spc=100)
    box(sl, 0.5, 1.45, 7.9, 5.3, fill=WHITE, line=BORD)
    for y, h, img, tag in [(1.6, 2.55, F_RECO, "GỢI Ý THEO HỒ SƠ DA"), (4.3, 2.35, F_CHAT, "CHATBOT SYNA")]:
        pic(sl, img, 0.6, y + 0.05, 7.7, h - 0.05)
        t = box(sl, 0.62, y - 0.02, 2.0, 0.26, fill=NAVY, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
        txt(sl, 0.62, y - 0.02, 2.0, 0.26, tag, size=8.5, color=WHITE, bold=True, align=PP_ALIGN.CENTER,
            anchor=MSO_ANCHOR.MIDDLE, spc=80)
    box(sl, 8.6, 1.45, 4.23, 5.3, fill=WHITE, line=TEAL, lw=1.25)
    txt(sl, 8.82, 1.6, 3.0, 0.25, "KỊCH BẢN DEMO", size=10, color=TEAL, bold=True, spc=120)
    pic(sl, os.path.join(MASCOT, mascot), 11.75, 1.5, 0.95, 1.05)
    for i, (a, d) in enumerate(items):
        yy = 2.6 + i * 0.83
        num(sl, 8.82, yy, i + 1, d=0.32, size=11)
        txt(sl, 9.28, yy - 0.03, 3.4, 0.3, a, size=11.5, color=NAVY, bold=True)
        txt(sl, 9.28, yy + 0.27, 3.4, 0.5, d, size=10, color=MUTED)


def s_qa(prs):
    sl = new(prs)
    sl.background.fill.solid()
    sl.background.fill.fore_color.rgb = rgb(DK1)
    bg = box(sl, 0, 0, 13.333, 7.5, fill=DK1, line=None)
    bg.fill.gradient()
    bg.fill.gradient_angle = 35
    bg.fill.gradient_stops[0].color.rgb = rgb(DK1)
    bg.fill.gradient_stops[1].color.rgb = rgb(DK2)
    box(sl, 0, 0, 0.12, 7.5, fill=GOLD, line=None)
    box(sl, 7.75, 0.85, 5.4, 5.4, fill=None, line=LINE, lw=1.0, shape=MSO_SHAPE.OVAL)
    box(sl, 8.15, 1.25, 4.6, 4.6, fill=DK3, line=None, shape=MSO_SHAPE.OVAL)
    box(sl, 8.6, 1.7, 3.7, 3.7, fill="25604F", line=None, shape=MSO_SHAPE.OVAL)
    pic(sl, os.path.join(MASCOT, "syna_happy.png"), 8.75, 1.45, 3.4, 4.0)
    box(sl, 0.6, 0.45, 2.75, 0.78, fill=WHITE, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.2)
    pic(sl, LOGO, 0.75, 0.53, 2.45, 0.62)
    txt(sl, 0.6, 1.9, 7.0, 1.2, [[("Q", {"color": WHITE}), ("&", {"color": GOLD}), ("A", {"color": WHITE})]],
        size=66, bold=True)
    txt(sl, 0.6, 3.15, 7.0, 0.6, "Cảm ơn quý thầy cô đã lắng nghe", size=26, color=MINT, bold=True)
    txt(sl, 0.6, 3.8, 7.0, 0.4, "Rất mong nhận được câu hỏi và góp ý của hội đồng", size=14, color=PALE)
    box(sl, 0.62, 4.5, 1.3, 0.07, fill=GOLD, line=None)
    txt(sl, 0.6, 4.75, 7.0, 1.0, [[("Vũ Bích Vi · Lâm Nguyễn Mỹ Ngọc", {"bold": True, "color": WHITE, "size": 16})],
                                  [("GVHD: ThS. Phạm Thị Xuân Hiền · Khoa Công nghệ Thông tin, "
                                    "Trường Đại học Công nghiệp TP. Hồ Chí Minh", {"size": 11, "color": SAGE})]],
        after=4)
    txt(sl, 0.6, 6.55, 7.0, 0.3, "Trải nghiệm: https://skinsyntaxvn.app", size=13, color=GOLD, bold=True)
    txt(sl, 12.3, 6.95, 0.55, 0.3, "20", size=12, color=GOLD, bold=True, align=PP_ALIGN.RIGHT)


def add_notes(prs):
    """Chép lời thuyết trình từng slide (mục "## Slide N." trong LoiThuyetTrinh_15phut_v2.md) vào ghi chú."""
    import re
    md = os.path.join(HERE, "LoiThuyetTrinh_15phut_v2.md")
    if not os.path.exists(md):
        return
    text = open(md, encoding="utf-8").read()
    for m in re.finditer(r"^## Slide (\d+)\.[^\n]*\n(.*?)(?=^## |\Z)", text, re.S | re.M):
        i = int(m.group(1))
        if 1 <= i <= len(prs.slides):
            prs.slides[i - 1].notes_slide.notes_text_frame.text = m.group(2).strip()


def build():
    prs = Presentation()
    prs.slide_width, prs.slide_height = Inches(13.333), Inches(7.5)
    s_title(prs)
    s_agenda(prs, 2)
    s_problem(prs, 3)
    s_objectives(prs, 4)
    s_usecase(prs, 5)
    s_arch(prs, 6)
    s_sequence(prs, 7)
    s_chat_graph(prs, 8)
    s_chat_rag(prs, 9)
    s_chat_order(prs, 10)
    s_syna_flow(prs, 11)
    s_syna_agents(prs, 12)
    s_eval_chat(prs, 13)
    s_eval_syna(prs, 14)
    s_test_deploy(prs, 15)
    s_conclusion(prs, 16)
    s_demo(prs, 17, 1, "Demo 1/3 · Gợi ý cá nhân hóa", "Demo gợi ý theo hồ sơ da", F_RECO,
           [("Làm khảo sát da", "4 bước; hồ sơ da lưu vào tài khoản"),
            ("Trang gợi ý đổi theo làn da", "Routine ưu tiên mụn viêm, kèm lý do phù hợp"),
            ("Thêm sản phẩm vào giỏ", "Sữa rửa mặt chứa BHA và serum retinol"),
            ("Giỏ hàng cảnh báo xung đột", "Retinol đi cùng BHA: gợi ý dùng xen kẽ")], "syna_recommend.png",
           video="Demo1_GoiY_CaNhanHoa.mp4")
    s_demo(prs, 18, 2, "Demo 2/3 · Chatbot SYNA", "Demo chatbot SYNA: từ câu hỏi tới đơn hàng", F_CHAT,
           [("Hỏi serum cho da dầu mụn dưới 400k", "Thẻ sản phẩm có giá thật và lý do"),
            ("Hỏi dùng chung với retinol", "Biết giỏ đang có retinol, khuyên tách buổi"),
            ("“Thêm serum Klairs vào giỏ”", "Agent gọi công cụ add_to_cart"),
            ("“Đặt toàn bộ giỏ hàng”", "Agent chỉ tạo đơn nháp để khách xem lại"),
            ("Nhập OTP từ email", "PHP kiểm tra lại giá, tồn kho rồi tạo đơn")], "syna_talking_1.png",
           video="Demo2_Chatbot_SYNA.mp4")
    s_demo(prs, 19, 3, "Demo 3/3 · Syna - KOC ảo", "Demo Syna - KOC ảo: từ câu giao việc tới video", F_STUDIO,
           [("Giao việc trong Syna Studio", "“Làm video cho 3 kem chống nắng bán chạy”"),
            ("Syna chọn sản phẩm", "2 agent viết kịch bản theo khung 7 phần"),
            ("Duyệt kịch bản", "Chế độ thủ công: quản trị viên duyệt lời thoại"),
            ("Tạo giọng, dựng hình", "TTS, nhân vật Syna, hậu kỳ FFmpeg"),
            ("Xuất bản", "Video gắn vào trang sản phẩm")], "syna_greeting.png",
           video="Demo3_Syna_KOC_ao.mp4")
    s_qa(prs)
    add_notes(prs)
    prs.save(OUT)
    print("saved", OUT, len(prs.slides), "slides")


def build_cover():
    prs = Presentation()
    prs.slide_width, prs.slide_height = Inches(13.333), Inches(7.5)
    s_title(prs)
    prs.save(OUT_BIA)
    print("saved", OUT_BIA)


if __name__ == "__main__":
    import sys
    build_cover() if "bia" in sys.argv[1:] else build()
