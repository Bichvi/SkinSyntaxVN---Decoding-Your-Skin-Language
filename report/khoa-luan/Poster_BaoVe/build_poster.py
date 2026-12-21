# Dựng poster A0 (84,1 x 118,9 cm) cho buổi bảo vệ KLTN. Chạy: python build_poster.py
import os
from pptx.enum.dml import MSO_LINE
from pptx import Presentation
from pptx.util import Cm, Pt
from pptx.dml.color import RGBColor
from pptx.enum.shapes import MSO_SHAPE as SH, MSO_CONNECTOR
from pptx.enum.text import PP_ALIGN as AL, MSO_ANCHOR as AN
from pptx.chart.data import CategoryChartData
from pptx.enum.chart import XL_CHART_TYPE, XL_LEGEND_POSITION, XL_LABEL_POSITION
from pptx.oxml.ns import qn

HERE = os.path.dirname(os.path.abspath(__file__)); A = os.path.join(HERE, 'assets')
FONT = 'Segoe UI'
DARK, DARK2, TEAL, MINT, LINE = '0E2722', '143A31', '1D7A73', 'E9F4F0', 'BFDBD2'
GOLD, YEL, BROWN, PURPLE, BLUE, INK, MUTE, WHITE = 'D9B26A', 'FFD36B', 'A9771D', '5A3E8E', '2B6CB0', '17332C', '4A665E', 'FFFFFF'

prs = Presentation(); prs.slide_width, prs.slide_height = Cm(84.1), Cm(118.9)
s = prs.slides.add_slide(prs.slide_layouts[6])
rgb = RGBColor.from_string

def box(x, y, w, h, fill=WHITE, line=None, shape=SH.ROUNDED_RECTANGLE, r=0.5, lw=2, name=None):
    b = s.shapes.add_shape(shape, Cm(x), Cm(y), Cm(w), Cm(h)); b.shadow.inherit = False
    if shape == SH.ROUNDED_RECTANGLE: b.adjustments[0] = min(0.5, r / min(w, h))
    if isinstance(fill, tuple):
        b.fill.gradient(); b.fill.gradient_angle = 0
        for st, c in zip(b.fill.gradient_stops, fill): st.color.rgb = rgb(c)
    elif fill: b.fill.solid(); b.fill.fore_color.rgb = rgb(fill)
    else: b.fill.background()
    if line: b.line.color.rgb = rgb(line); b.line.width = Pt(lw)
    else: b.line.fill.background()
    if name: b.name = name
    return b

def text(x, y, w, h, paras, size=30, color=INK, bold=False, align=AL.LEFT, anchor=AN.TOP, sp=None, after=0):
    """paras: list; mỗi phần tử là chuỗi hoặc list các run (chữ, {size,color,bold})."""
    t = s.shapes.add_textbox(Cm(x), Cm(y), Cm(w), Cm(h)); f = t.text_frame; f.word_wrap = True
    f.margin_left = f.margin_right = f.margin_top = f.margin_bottom = 0; f.vertical_anchor = anchor
    if isinstance(paras, str): paras = [paras]
    for i, p in enumerate(paras):
        g = f.paragraphs[0] if i == 0 else f.add_paragraph(); g.alignment = align
        if sp: g.line_spacing = sp
        g.space_after = Pt(after)
        for r in ([(p, {})] if isinstance(p, str) else p):
            q = g.add_run(); q.text = r[0]; o = r[1]; q.font.name = FONT
            q.font.size = Pt(o.get('size', size)); q.font.bold = o.get('bold', bold); q.font.color.rgb = rgb(o.get('color', color))
    return t

B = lambda t, c=None: (t, {'bold': True, **({'color': c} if c else {})})
N = lambda t: (t, {})

def pic(name, x, y, w=None, h=None, alt=''):
    p = s.shapes.add_picture(os.path.join(A, name), Cm(x), Cm(y), Cm(w) if w else None, Cm(h) if h else None)
    p._element.nvPicPr.cNvPr.set('descr', alt); return p

def arrow(x1, y1, x2, y2, color=TEAL, both=False, w=5):
    c = s.shapes.add_connector(MSO_CONNECTOR.STRAIGHT, Cm(x1), Cm(y1), Cm(x2), Cm(y2))
    c.line.color.rgb = rgb(color); c.line.width = Pt(w); ln = c.line._get_or_add_ln()
    for tag in (['a:headEnd'] if both else []) + ['a:tailEnd']:
        e = ln.makeelement(qn(tag), {'type': 'triangle'}); ln.append(e)


M, W = 2.5, 79.1


def table(x, y, w, cols, rows, rh, size, hl=None):
    """Bảng kiểu slide; hl là chỉ số cột được làm nổi."""
    tb = s.shapes.add_table(len(rows), len(cols), Cm(x), Cm(y), Cm(w), Cm(rh * len(rows))).table
    tp = tb._tbl.tblPr; tp.set('firstRow', '0'); tp.set('bandRow', '0')
    for j, c in enumerate(cols): tb.columns[j].width = Cm(w * c / sum(cols))
    for i, r in enumerate(rows):
        tb.rows[i].height = Cm(rh)
        for j, v in enumerate(r):
            c = tb.cell(i, j); c.vertical_anchor = AN.MIDDLE; c.margin_top = c.margin_bottom = 0; c.margin_left = c.margin_right = Cm(0.35)
            c.fill.solid(); c.fill.fore_color.rgb = rgb('DCEBE6' if i == 0 else ('E3F3EC' if j == hl else ('FFFFFF' if i % 2 else 'F4F9F7')))
            g = c.text_frame.paragraphs[0]; g.alignment = AL.LEFT if j == 0 else AL.CENTER
            q = g.add_run(); q.text = v; q.font.name = FONT; q.font.size = Pt(size); q.font.bold = i == 0 or j == 0 or j == hl
            q.font.color.rgb = rgb(TEAL if j == hl and i else INK)

G = 1.3
# ---------- CÔNG CỤ VẼ SƠ ĐỒ ----------
def seg(x1, y1, x2, y2, color=INK, w=2.5, dash=False):
    c = s.shapes.add_connector(MSO_CONNECTOR.STRAIGHT, Cm(x1), Cm(y1), Cm(x2), Cm(y2)); c.line.color.rgb = rgb(color); c.line.width = Pt(w)
    if dash: c.line.dash_style = MSO_LINE.DASH
    st = c._element.find(qn('p:style')); c._element.remove(st)

def path(pts, color=INK, w=4, both=False):
    """Đường gấp khúc có mũi tên ở cuối."""
    fb = s.shapes.build_freeform(Cm(pts[0][0]), Cm(pts[0][1]), scale=1.0)
    fb.add_line_segments([(Cm(a), Cm(b)) for a, b in pts[1:]], close=False)
    q = fb.convert_to_shape(); q.fill.background(); q.line.color.rgb = rgb(color); q.line.width = Pt(w); q.shadow.inherit = False
    ln = q.line._get_or_add_ln()
    for tag in (['a:headEnd'] if both else []) + ['a:tailEnd']: ln.append(ln.makeelement(qn(tag), {'type': 'triangle'}))

class Flow:
    """Quy trình theo lưới cột, hàng; chữ là chữ thật nên in luôn nét."""
    def __init__(f, x, y, cw, rh, nw, nh, size): f.x, f.y, f.cw, f.rh, f.nw, f.nh, f.size, f.n = x, y, cw, rh, nw, nh, size, {}
    def at(f, c, r): return f.x + (c + .5) * f.cw, f.y + (r + .5) * f.rh
    def node(f, k, c, r, t, fill='E3F1FA', line='3B82A8', bold=False):
        x, y = f.at(c, r); f.n[k] = (x, y, f.nw / 2, f.nh / 2)
        box(x - f.nw / 2, y - f.nh / 2, f.nw, f.nh, fill, line, r=.25, lw=4 if bold else 2)
        text(x - f.nw / 2 + .08, y - f.nh / 2, f.nw - .16, f.nh, t, f.size, INK, bold, AL.CENTER, AN.MIDDLE, sp=.88)
    def gate(f, k, c, r, t='', pos='t', color='B8860B', fill='FFF1C2'):
        x, y = f.at(c, r); d = .56; f.n[k] = (x, y, d, d)
        box(x - d, y - d, 2 * d, 2 * d, fill, color, SH.DIAMOND, lw=2.5); text(x - d, y - d, 2 * d, 2 * d, '×', 24, color, True, AL.CENTER, AN.MIDDLE)
        w = f.cw - .1; px, py, al = {'t': (x - w / 2, y - d - .64, AL.CENTER), 'b': (x - w / 2, y + d + .02, AL.CENTER), 'tl': (x - w - .12, y - d - .5, AL.RIGHT), 'tr': (x + .15, y - d - .5, AL.LEFT)}[pos]
        if t: text(px, py, w, .7, t, f.size - 1, INK, True, al, AN.MIDDLE)
    def dot(f, k, c, r, t, end=False, color=INK, dy=0):
        x, y = f.at(c, r); y += dy; d = .5; f.n[k] = (x, y, d, d); box(x - d, y - d, 2 * d, 2 * d, WHITE, color, SH.OVAL, lw=6 if end else 2.5)
        text(x - 1.6, y + d + .03, 3.2, .7, t, f.size - 1, color, True, AL.CENTER)
    def e(f, a, b, how='s', lab='', color=INK, lp=None):
        """how: s thẳng, hv ngang rồi dọc, vh dọc rồi ngang."""
        x1, y1, w1, h1 = f.n[a]; x2, y2, w2, h2 = f.n[b]; sx = 1 if x2 > x1 else -1; sy = 1 if y2 > y1 else -1
        if how == 's': p = [(x1 + sx * w1, y1), (x2 - sx * w2, y1)] if abs(y1 - y2) < .4 else [(x1, y1 + sy * h1), (x2, y2 - sy * h2)]
        elif how == 'hv': p = [(x1 + sx * w1, y1), (x2, y1), (x2, y2 - sy * h2)]
        else: p = [(x1, y1 + sy * h1), (x1, y2), (x2 - sx * w2, y2)]
        path(p, color)
        if lab:
            (a1, b1), (a2, b2) = p[0], p[1]
            if abs(b1 - b2) < .1: text(min(a1, a1 + sx * 2.0), b1 - .68, 2.0, .65, lab, f.size - 2, color, align=AL.LEFT if sx > 0 else AL.RIGHT, anchor=AN.MIDDLE)
            else: text(a1 + .15, b1 + (.02 if sy > 0 else -.68), 3, .65, lab, f.size - 2, color, anchor=AN.MIDDLE)


# ===== Bố cục theo poster của thầy: một màu xanh, nền nhạt, dải tiêu đề đặc =====
import math
GR, PALE, MID, DK = '1F6B4F', 'EFF8F2', '8CCBA6', '123F2F'
def poly(pts, c):
    fb = s.shapes.build_freeform(Cm(pts[0][0]), Cm(pts[0][1]), scale=1.0); fb.add_line_segments([(Cm(a), Cm(b)) for a, b in pts[1:]], close=True)
    q = fb.convert_to_shape(); q.fill.solid(); q.fill.fore_color.rgb = rgb(c); q.line.fill.background(); q.shadow.inherit = False
def band(x, y, w, t): box(x, y, w, 2.6, GR, shape=SH.RECTANGLE); text(x, y, w, 2.6, t, 38, WHITE, True, AL.CENTER, AN.MIDDLE)
# ---------- BIỂU TƯỢNG ----------
from PIL import Image, ImageDraw, ImageFont
IC = dict(gio='E7BF', anh='E722', video='E714', chat='E8BD', nguoi='E77B', canhbao='E7BA', tim='E721', lich='E787', the='E8C7', sao='E734', kho='E7B8', tui='E719', nhan='E8EC', bieudo='E9D2', in_='E749', caidat='E713', khien='EA18', khoa='E72E', dt='E8EA', qr='ED14', cuoi='E76E', dich='F272', song='EC05', mic='E720', but='E70F', nhom='E716', robot='E99A', may='E753', mu='E7BE', cau='E774', sach='E8F1', phat='E768', ds='E9D5', tim2='E95E', baocao='E9F9', mail='E715', ok='E930', set='E945', chats='E8F2', rang='E9F5', chip='E950', hop='F158', web='E7EF', mang='F0B9', code='E943', live='E8B8', lap='E8EE', phieu='EADF', lap_lanh='E794', dongho='E916', ten='E72A')
def ico(k, x, y, d, color=None):
    """Biểu tượng vuông cạnh d (cm), góc trái trên tại x, y."""
    color = color or GR; os.makedirs(os.path.join(A, 'bt'), exist_ok=True); fn = os.path.join(A, 'bt', f'{k}_{color}.png')
    if not os.path.exists(fn):
        im = Image.new('RGBA', (560, 560), (0, 0, 0, 0)); ft = ImageFont.truetype('C:/Windows/Fonts/SegoeIcons.ttf', 520)
        ImageDraw.Draw(im).text((280, 280), chr(int(IC[k], 16)), font=ft, fill='#' + color, anchor='mm'); im.save(fn)
    return pic(f'bt/{k}_{color}.png', x, y, w=d, alt=k)
def chip(k, cx_, cy_, d, fill=None, color=WHITE):
    box(cx_ - d / 2, cy_ - d / 2, d, d, fill or GR, shape=SH.OVAL); z = d * .6; ico(k, cx_ - z / 2, cy_ - z / 2, z, color)
def ring(cx_, cy_, d, pct, k):
    """Vòng tròn tỷ lệ, biểu tượng ở giữa."""
    box(cx_ - d / 2, cy_ - d / 2, d, d, 'CFE6D8', shape=SH.OVAL); r = d / 2; n_ = 90
    poly([(cx_, cy_)] + [(cx_ + r * math.sin(2 * math.pi * pct * i / n_), cy_ - r * math.cos(2 * math.pi * pct * i / n_)) for i in range(n_ + 1)], GR)
    q = d * .74; box(cx_ - q / 2, cy_ - q / 2, q, q, WHITE, shape=SH.OVAL); z = d * .44; ico(k, cx_ - z / 2, cy_ - z / 2, z)
def logo(name, x, y, w, h, alt=''):
    p = pic(name, 0, 0, alt=alt); k = min(Cm(w) / p.width, Cm(h) / p.height); p.width, p.height = int(p.width * k), int(p.height * k)
    p.left, p.top = int(Cm(x + w / 2) - p.width / 2), int(Cm(y + h / 2) - p.height / 2)

box(0, 0, 84.1, 118.9, WHITE, shape=SH.RECTANGLE)
FX, FY, FW_ = 2.5, 19.9, 79.1
box(FX, FY, FW_, 91.7, PALE, GR, shape=SH.RECTANGLE)
cx, cy, R = FX + FW_, FY, 23.4
box(cx - R, cy - R, 2 * R, 2 * R, GR, shape=SH.OVAL)
box(0, 0, 84.1, FY, WHITE, shape=SH.RECTANGLE); box(cx, 0, 2.9, 118.9, WHITE, shape=SH.RECTANGLE)
poly([(28, 0), (84.1, 0), (84.1, 8.2), (36.5, 8.2)], GR); poly([(24.8, 0), (26.8, 0), (35.3, 8.2), (33.3, 8.2)], MID)
pic('iuh_logo.png', 2.5, 1.5, h=5.2, alt='Logo IUH')
text(38.5, 0, 43.1, 8.2, ['TRƯỜNG ĐẠI HỌC CÔNG NGHIỆP TP. HỒ CHÍ MINH', 'KHÓA LUẬN TỐT NGHIỆP - NĂM 2026'], 37, WHITE, True, AL.RIGHT, AN.MIDDLE)
text(2.5, 8.6, 79.1, 7.4, ['PHÁT TRIỂN NỀN TẢNG THƯƠNG MẠI ĐIỆN TỬ MỸ PHẨM ĐA PHƯƠNG THỨC', 'ỨNG DỤNG AI AGENT VÀ AGENTIC GRAPHRAG TRONG SÁNG TẠO NỘI DUNG', 'QUẢNG CÁO, LIVESTREAM VÀ TƯ VẤN CHU TRÌNH DƯỠNG DA'], 54, GR, True, AL.CENTER, AN.MIDDLE, sp=.9)
for x, w, k, a, b in ((2.5, 30, 'nhom', [[B('Vũ Bích Vi'), N(' (22691011)')], [B('Lâm Nguyễn Mỹ Ngọc'), N(' (22728851)')]], 0), (32.5, 25, 'mu', ['Giảng viên hướng dẫn', [B('ThS. Phạm Thị Xuân Hiền')]], 0), (58.8, 23, 'sach', ['Khoa Công nghệ Thông tin', [B('Ngành Hệ thống Thông tin')]], 0)):
    chip(k, x + 1.5, 17.9, 2.9); text(x + 3.6, 16.3, w - 3.6, 3.2, a, 28, INK, anchor=AN.MIDDLE, sp=.95)

# ===== TÓM TẮT, KHẢO SÁT, CÔNG NGHỆ =====
t = text(FX + 3.9 - 13.5, FY + 13.2 - 3.2, 27, 6.4, 'SkinSyntaxVN', 104, GR, True, AL.CENTER, AN.MIDDLE); t.rotation = 270
IX = FX + 8.2
for y, k, h, p in ((.9, 'canhbao', 0, [B('Vấn đề. ', GR), N('Người mua mỹ phẩm khó biết hoạt chất nào không nên dùng chung; chủ cửa hàng thiếu người, thiếu chi phí để làm video, livestream.')]),
                (5.2, 'dich', 0, [B('Mục tiêu. ', GR), N('Dùng AI Agent để tư vấn đúng làn da, đúng dữ liệu của cửa hàng và tự động hóa nội dung bán hàng.')]),
                (9.5, 'chats', 0, [B('Trợ lý AI Syna', GR), N(' tư vấn theo làn da, đọc nhãn thành phần từ ảnh, cảnh báo xung đột trong giỏ hàng và đặt hàng ngay trong khung chat.')]),
                (13.8, 'video', 0, [B('Syna - KOC ảo', GR), N(' tự viết kịch bản, dựng video và livestream bán hàng.')])):
    chip(k, IX + 1.6, FY + y + 1.8, 3.2); text(IX + 4.0, FY + y - .1, 38.2 if y < 13 else 40, 4.1, [p], 31, INK, anchor=AN.MIDDLE if y < 13 else AN.MIDDLE, sp=.95)
for k, (a, i, b) in enumerate(((78, 'tim', 'khách không biết hoạt chất nào không nên dùng chung'), (89, 'gio', 'khách muốn cảnh báo ngay trong giỏ hàng'), (94, 'video', 'chủ cửa hàng thiếu người làm video'))):
    x = IX + k * 16.2; ring(x + 2.9, FY + 20.9, 5.6, a / 100, i); text(x + 6.3, FY + 18.0, 9.6, 2.7, f'{a}%', 66, GR, True, anchor=AN.MIDDLE); text(x + 6.3, FY + 20.7, 9.5, 3.6, b, 25, INK, sp=.92)
text(IX, FY + 24.7, 46, 1.4, 'Khảo sát 141 khách hàng, nhân viên và chủ cửa hàng mỹ phẩm', 25, GR, True, anchor=AN.MIDDLE)
text(FX + FW_ - 24, FY + 1.0, 22.8, 7.6, ['CƠ SỞ', 'LÝ THUYẾT', 'VÀ CÔNG NGHỆ'], 54, WHITE, True, AL.RIGHT, sp=.9)
for x, y, w, t_ in ((64.4, 8.5, 4.4, 'RAG'), (64.4, 10.8, 7.0, 'GraphRAG'), (67.9, 13.1, 4.6, 'Agent'), (68.4, 15.4, 4.0, 'VLM')):
    box(x, FY + y, w, 1.9, None, WHITE, r=.95, lw=3); text(x, FY + y, w, 1.9, t_, 26, WHITE, True, AL.CENTER, AN.MIDDLE)
pic('syna_net.png', 72.9, FY + 7.9, h=12.4, alt='Trợ lý AI Syna')
for deg, f_, n in ((9, 'php', 'PHP'), (26, 'langchain', 'LangGraph'), (44, 'neo4j', 'Neo4j'), (62, 'mongodb', 'MongoDB'), (80, 'docker', 'Docker')):
    a = math.radians(deg); x, y = cx - R * math.cos(a), cy + R * math.sin(a); d = 6.4
    box(x - d / 2, y - d / 2, d, d, WHITE, GR, SH.OVAL, lw=5); logo(f'ic_{f_}.png', x - 1.75, y - 1.95, 3.5, 2.6, n); text(x - d / 2, y + .9, d, 1.2, n, 24, GR, True, AL.CENTER)

# ===== SƠ ĐỒ CHỨC NĂNG =====
y0 = 46.3; LW = 32.4; X2 = FX + LW + .8; RW = FW_ - LW - .8
band(FX, y0, LW, 'SƠ ĐỒ CHỨC NĂNG'); band(X2, y0, RW, 'PHÂN TÍCH THIẾT KẾ HỆ THỐNG')
yt = y0 + 3.2; box(FX + .5, yt, LW - 1, 2.3, GR, r=.4); text(FX + .5, yt, LW - 1, 2.3, 'Nền tảng SkinSyntaxVN', 31, WHITE, True, AL.CENTER, AN.MIDDLE)
cw = (LW - 1 - 1.0) / 3; xs = [FX + .5 + i * (cw + .5) for i in range(3)]
for x, (n, ik, L) in zip(xs, (('Khách hàng', 'nguoi', [('robot', 'Chat với trợ lý AI Syna'), ('anh', 'Quét nhãn thành phần'), ('tim2', 'Chu trình dưỡng da'), ('gio', 'Đặt hàng, thanh toán'), ('live', 'Xem livestream'), ('sao', 'Đánh giá, tích điểm')]),
        ('Nhân viên', 'nhom', [('phieu', 'Quản lý đơn hàng'), ('kho', 'Quản lý sản phẩm'), ('sao', 'Đánh giá, hỏi đáp'), ('chats', 'Chat với khách hàng'), ('nhan', 'Sản phẩm trong live'), ('in_', 'In hóa đơn, phiếu giao')]),
        ('Quản trị viên', 'caidat', [('video', 'Tạo video KOC ảo'), ('song', 'Quản lý livestream'), ('nhan', 'Voucher, Flash Sale'), ('nhom', 'Quản lý người dùng'), ('bieudo', 'Dashboard, báo cáo'), ('tim', 'Giám sát tìm kiếm')]))):
    seg(x + cw / 2, yt + 2.3, x + cw / 2, yt + 3.1, GR, 5); box(x, yt + 3.1, cw, 2.2, GR, r=.3); text(x, yt + 3.1, cw, 2.2, n, 29, WHITE, True, AL.CENTER, AN.MIDDLE)
    seg(x + .3, yt + 5.3, x + .3, yt + 7.0 + 5 * 2.9, GR, 4)
    for k, (i_, v_) in enumerate(L):
        yy = yt + 5.75 + k * 2.9; seg(x + .3, yy + 1.25, x + .8, yy + 1.25, GR, 4); box(x + .8, yy, cw - .8, 2.55, WHITE, GR, r=.25, lw=2.5)
        text(x + .95, yy, cw - 1.1, 2.55, v_, 25, INK, align=AL.CENTER, anchor=AN.MIDDLE, sp=.88)

# ===== HAI QUY TRÌNH =====
FH = 11.2; ND = (PALE, GR); HL = ('BFE3CD', GR)
def frame(yy, ik, t_, lanes):
    box(X2, yy, RW - .5, FH, WHITE, GR, SH.RECTANGLE, lw=3); text(X2 + .5, yy, RW - 3, 1.7, t_, 30, GR, True, anchor=AN.MIDDLE); lh = (FH - 1.7) / 3
    for i, n in enumerate(lanes):
        ly = yy + 1.7 + i * lh; box(X2, ly, 1.9, lh, GR, WHITE, SH.RECTANGLE, lw=2); seg(X2 + 1.5, ly, X2 + RW - .5, ly, MID, 2)
        q = text(X2 + .95 - 1.6, ly + lh / 2 - .95, 3.2, 1.9, n.split('|'), 22, WHITE, True, AL.CENTER, AN.MIDDLE, sp=.8); q.rotation = 270
    return Flow(X2 + 1.4, yy + 1.7, 4.87, lh, 4.4, 2.35, 22)
def run(f, L):
    for a in L: p = a.split('|'); f.e(p[0], p[1], p[2] if len(p) > 2 else 's', '', DK)
def tag(x, y, t_, w=8): text(x, y, w, .9, t_, 21, DK, True, anchor=AN.MIDDLE)
def note(x, y, w, h, k, t_):
    """Ô ghi chú có biểu tượng, đặt ở phần trống của làn."""
    chip(k, x + 1.05, y + h / 2, 2.1); text(x + 2.4, y, w - 2.4, h, t_, 22, GR, True, anchor=AN.MIDDLE, sp=.9)
f = frame(yt, 'chats', 'Tư vấn và đặt hàng qua chatbot', ('Khách', 'Syna', 'Hệ|thống')); f.dot('s', 0, 0, '')
for a in [('a', 1, 0, 'Hỏi tư vấn', ND), ('b', 2, 1, 'Phân loại ý định', ND), ('c', 3, 0, 'Trả lời thêm', ND), ('d', 4, 1, 'Tìm, kiểm xung đột', HL), ('e', 5, 2, 'Lập đơn nháp', HL), ('f', 5, 0, 'Nhập OTP qua email', ND), ('h', 7, 2, 'Kiểm kho, tạo đơn', ND), ('i', 7, 0, 'Trả COD hoặc QR', ND)]: f.node(*a[:4], *a[4])
f.gate('g1', 3, 1, 'Đủ ý?', 'b', GR, WHITE); f.gate('g2', 6, 2, 'OTP đúng?', 'b', GR, WHITE); f.dot('z', 8, 0, '', True)
run(f, ['s|a', 'a|b|vh', 'b|g1', 'g1|c', 'c|a', 'g1|d', 'd|e|vh', 'e|f', 'f|g2|hv', 'g2|h', 'h|i', 'i|z'])
q = f.n['g1']; tag(q[0] - 2.15, q[1] - 1.5, 'Chưa'); tag(q[0] + .6, q[1] - .95, 'Đủ')
gx, gy, gd, _ = f.n['g2']; ux, uy, _, uh = f.n['f']; path([(gx - gd, gy), (gx - gd - .45, gy), (gx - gd - .45, uy + uh + .8), (ux + 1.4, uy + uh + .8), (ux + 1.4, uy + uh)], DK); tag(ux + 1.6, uy + uh + .85, 'Sai'); tag(gx + .7, gy - .95, 'Có')
yl = f.y + 2 * f.rh; pic('syna_net.png', X2 + 2.1, f.y + f.rh + .35, h=5.6, alt='Syna'); text(X2 + 6.4, yl + .3, 13.4, 2.6, 'Chưa xác nhận OTP thì chưa có đơn hàng', 23, GR, True, anchor=AN.MIDDLE, sp=.9)
f = frame(yt + FH + .4, 'video', 'Syna - KOC ảo tạo video và livestream', ('Quản|trị', 'Agent', 'Hệ|thống')); f.dot('s', 0, 0, '')
for a in [('a', 1, 0, 'Giao việc một câu', ND), ('b', 1, 2, 'Lấy dữ liệu qua RAG', ND), ('c', 2, 1, 'Biên kịch, Biên tập', HL), ('d', 3, 2, 'Kiểm tra kịch bản', HL), ('e', 5, 0, 'Duyệt kịch bản', ND), ('v', 6, 2, 'Tạo giọng, dựng hình', ND), ('h', 7, 2, 'Đăng video, phát live', ND)]: f.node(*a[:4], *a[4])
f.gate('g1', 4, 2, 'Đạt?', 'b', GR, WHITE); f.dot('z', 8, 2, '', True)
run(f, ['s|a', 'a|b', 'b|c|hv', 'c|d|hv', 'd|g1', 'g1|e|hv', 'e|v|hv', 'v|h', 'h|z'])
gx, gy, gd, _ = f.n['g1']; ex, ey, ew_, _ = f.n['c']; path([(gx, gy - gd), (gx, ey - .75), (ex + ew_, ey - .75)], DK); tag(gx + .25, ey - .6, 'Sửa tối đa'); tag(gx + .25, ey + .25, '3 lần'); tag(gx + .7, gy - .95, 'Đạt')
p = pic('koc.png', X2 + 34.2, f.y + .3, w=10.6, alt='Video sản phẩm do Syna dẫn'); p.crop_top = .13; p.crop_bottom = .14; p.height = int(p.height * .73); p.line.color.rgb = rgb(GR); p.line.width = Pt(2.5)

# ===== KIẾN TRÚC =====
y1 = 72.9; AW = 45.4; X3 = FX + AW + .8; R3 = FW_ - AW - .8; band(FX, y1, AW, 'KIẾN TRÚC HỆ THỐNG'); band(X3, y1, R3, 'KẾT QUẢ THỰC NGHIỆM')
def nb(x, y, w, h, t_, d, ik, fill=WHITE, c=INK, dash=False, iz=1.7):
    b = box(x, y, w, h, fill, GR, r=.25, lw=2.5)
    if dash: b.line.dash_style = MSO_LINE.DASH
    cl = WHITE if fill == GR else GR
    if not ik.endswith('.png'): iz = 0
    if ik.endswith('.png'): logo(ik, x + .3, y + h / 2 - iz / 2, iz, iz, t_)
    text(x + iz + (.55 if iz else .15), y, w - iz - (.8 if iz else .3), h, [[(t_, {'bold': True, 'size': 26, 'color': cl})], [(d, {})]], 23, c, align=AL.LEFT if iz else AL.CENTER, anchor=AN.MIDDLE, sp=.9)
def row(y, h, L, dash=False, x0=FX + .5, w0=AW - 1.0, g=.4, iz=1.7):
    w = (w0 - g * (len(L) - 1)) / len(L)
    for k, (a, b, i) in enumerate(L): nb(x0 + k * (w + g), y, w, h, a, b, i, dash=dash, iz=iz)
def down(x, a, b, both=False): path([(x, a), (x, b)], GR, 6, both)
ya = y1 + 3.0; mid = FX + AW / 2
row(ya, 3.2, [('Khách hàng', 'Mua sắm, chat với Syna, quét nhãn thành phần, xem live', 'nguoi'), ('Nhân viên', 'Xử lý đơn hàng, quản lý sản phẩm, chat hỗ trợ khách hàng', 'nhom'), ('Quản trị viên', 'Giao việc cho Syna, duyệt video, quản lý livestream, báo cáo', 'caidat')], iz=2.2)
for k in (-1, 0, 1): down(mid + k * 14.9, ya + 3.2, ya + 4.1)
nb(FX + .5, ya + 4.1, AW - 1.0, 2.7, 'PHP Backend (BFF), sau Caddy và Nginx', 'Giữ session, giá, tồn kho, đơn hàng; điều phối các dịch vụ AI', 'code', GR, WHITE, iz=2.0)
down(mid, ya + 6.8, ya + 7.7)
box(FX + .5, ya + 7.7, AW - 1.0, 5.3, 'DDF0E4', GR, r=.3, lw=2.5); logo('ic_docker.png', FX + .9, ya + 7.85, 1.7, 1.2, 'Docker'); text(FX + 3.0, ya + 7.8, AW - 4, 1.3, 'Các dịch vụ AI, đóng gói bằng Docker', 25, GR, True, anchor=AN.MIDDLE)
row(ya + 9.2, 3.5, [('AI Service', 'LangGraph, RAG, gợi ý', 'robot'), ('Syna Service', 'Kịch bản, lịch phát', 'lich'), ('Script Agent', 'CrewAI, hai agent', 'but'), ('Syna Worker', 'Celery, dựng video', 'video'), ('Voice Agent', 'Giọng nói, đồng dẫn', 'mic')], x0=FX + .8, w0=AW - 1.6, g=.3, iz=1.6)
down(mid, ya + 13.0, ya + 13.9, True)
row(ya + 13.9, 2.8, [('MongoDB', 'Database chính', ''), ('Neo4j', 'Graph hoạt chất', ''), ('ChromaDB', 'Vector database', 'db'), ('Redis', 'Cache, hàng đợi', 'set')])
row(ya + 17.1, 3.1, [('LLM', 'Gemini, Groq, OpenAI', 'chip'), ('Cloudflare', 'Turnstile, R2 lưu video', 'may'), ('LiveKit', 'Livestream WebRTC', 'live'), ('Thanh toán', 'QR SePay, COD', 'qr')], dash=True)

# ===== KẾT QUẢ =====
RX = X3 + .3; RR = R3 - .8; TEAL = GR
def head(y, k, t_): text(RX, y, RR, 1.4, t_, 27, GR, True, anchor=AN.MIDDLE)
head(ya - .1, 'tim', 'Truy xuất RAG trên 30 câu hỏi')
table(RX, ya + 1.5, RR, (3.2, 2.0, 2.8, 2.3), [('Chỉ số', 'Vector', 'Hybrid RRF', '+ Rerank'), ('Hit@5', '0,667', '0,700', '0,733'), ('MRR@10', '0,541', '0,641', '0,555'), ('nDCG@10', '0,357', '0,409', '0,411'), ('Faithfulness', '0,626', '0,669', '0,698'), ('Độ trễ', '0,02 s', '0,08 s', '5,28 s')], 1.25, 25, 2)
yb = ya + 9.4; head(yb, 'but', 'Kịch bản video không có lỗi, trên 30 sản phẩm')
bw = RR - 10.4 - 4.2
for k, (n, v, c) in enumerate((('Gọi LLM một lần', 53.3, MID), ('Hai agent, kiểm duyệt', 93.3, GR))):
    yy = yb + 1.7 + k * 1.7; text(RX, yy, 10.2, 1.45, n, 24, INK, anchor=AN.MIDDLE); box(RX + 10.4, yy, bw * v / 100, 1.45, c, shape=SH.RECTANGLE); text(RX + 10.6 + bw * v / 100, yy, 4.6, 1.45, f'{v}%'.replace('.', ','), 30, GR, True, anchor=AN.MIDDLE)
kw = (RR - .8) / 3
for k, (i_, a, b, c) in enumerate((('dich', '37', '/40', 'câu hỏi được nhận diện đúng ý định'), ('ok', '488', '/490', 'testcase đạt trên Playwright'), ('cuoi', '89,1%', '', 'trong 64 người dùng thử hài lòng'))):
    x = RX + k * (kw + .4); yk = ya + 14.9; box(x, yk, kw, 5.3, WHITE, GR, r=.35, lw=2.5); text(x, yk + .2, kw, 2.7, [[(a, {}), (b, {'size': 32})]], 56, GR, True, AL.CENTER, anchor=AN.MIDDLE); text(x + .4, yk + 2.8, kw - .8, 2.3, c, 25, INK, align=AL.CENTER, sp=.9)

# ===== ỨNG DỤNG =====
y2 = 96.5; band(FX, y2, FW_, 'ỨNG DỤNG THỰC TẾ'); n = 5; g = .6; iw = (FW_ - 1.0 - g * (n - 1)) / n; ih = iw / 1.7
for k, (a, i_, c) in enumerate((('a_routine', 'tim2', 'Chu trình dưỡng da theo hồ sơ'), ('b4_donnhap', 'chats', 'Đơn nháp ngay trong chat'), ('b3_giohang', 'canhbao', 'Cảnh báo xung đột giỏ hàng'), ('a_giaoviec', 'robot', 'Giao việc cho Syna một câu'), ('a_live', 'live', 'Syna - KOC ảo livestream'))):
    x = FX + .5 + k * (iw + g); p = pic(a + '.png', x, y2 + 2.95, w=iw, alt=c); z = 1 - Cm(ih) / p.height
    if z > 0: p.crop_bottom = z; p.height = Cm(ih)
    p.line.color.rgb = rgb(GR); p.line.width = Pt(2.5); text(x, y2 + 3.05 + ih, iw, 1.7, c, 25, GR, True, AL.CENTER, anchor=AN.MIDDLE, sp=.85)

# ===== CHÂN TRANG: theo slide Kết luận trên Canva =====
yf = 110.5; box(0, yf, 84.1, 118.9 - yf, GR, shape=SH.RECTANGLE)
for x, w, ik, h_, L in ((2.5, 19.6, 'ok', 'KẾT QUẢ ĐẠT ĐƯỢC', ['Chatbot Syna: quét nhãn, tư vấn theo loại da, đặt hàng ngay trong khung chat', 'Cảnh báo xung đột trong giỏ hàng, routine', 'Gợi ý theo hồ sơ da và lịch sử mua', 'Syna - KOC ảo tự làm video, livestream']),
        (22.9, 15.4, 'canhbao', 'HẠN CHẾ', ['Dữ liệu người dùng thật còn ít', 'Bộ luật xung đột chưa được chuyên gia da liễu duyệt', 'Chưa kiểm thử tải, hệ thống chạy trên một máy chủ']),
        (39.3, 17.0, 'ten', 'HƯỚNG PHÁT TRIỂN', ['AI tự vận hành từ nhập hàng, tạo nội dung, bán hàng đến chăm sóc sau bán', 'Phát livestream lên YouTube, Facebook', 'Chuyên gia duyệt bộ luật xung đột', 'Chụp ảnh da để lập chu trình dưỡng da'])):
    text(x, yf + .4, w, 1.5, h_, 28, WHITE, True, anchor=AN.MIDDLE)
    q = text(x, yf + 2.15, w, 6, [[('•\t', {'color': MID, 'bold': True}), N(l)] for l in L], 23, WHITE, after=4, sp=.9)
    for p_ in q.text_frame.paragraphs:
        pp = p_._p.get_or_add_pPr(); pp.set('marL', str(int(Cm(.7)))); pp.set('indent', str(-int(Cm(.7))))
for x in (22.4, 38.8, 56.8): seg(x - .15, yf + .7, x - .15, 118.2, MID, 2)
text(57.3, yf + .4, 15, 1.5, 'TÀI LIỆU THAM KHẢO', 28, WHITE, True, anchor=AN.MIDDLE)
text(57.3, yf + 2.15, 16.4, 4, ['[1] Lewis et al., RAG, 2020', '[2] Cormack et al., RRF, 2009', '[3] Hogan et al., Knowledge graphs, 2021', '[4] Es et al., RAGAS, 2024'], 22, WHITE, after=2, sp=.9)
text(57.3, yf + 6.35, 13.4, 1.6, 'Quét mã xem website', 24, WHITE, True, anchor=AN.MIDDLE); ico('ten', 70.9, yf + 6.4, 1.5, WHITE)
box(74.0, yf + .5, 7.6, 7.4, WHITE, shape=SH.RECTANGLE); pic('qr.png', 74.7, yf + .55, w=6.2, alt='QR skinsyntaxvn.app'); text(74.0, yf + 6.6, 7.6, 1.2, 'skinsyntaxvn.app', 23, GR, True, AL.CENTER, AN.MIDDLE)
prs.save(os.path.join(HERE, 'Poster_A0_SkinSyntaxVN.pptx'))
