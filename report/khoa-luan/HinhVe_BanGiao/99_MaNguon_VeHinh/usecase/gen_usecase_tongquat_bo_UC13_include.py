# -*- coding: utf-8 -*-
"""So do Use Case tong quat (chi use case cha) SkinSyntaxVN -> .drawio + .svg.
Chay: python gen_usecase_tongquat.py <thu_muc_out>"""
import math, sys, html
from pathlib import Path

OUT = Path(sys.argv[1])
OUT.mkdir(parents=True, exist_ok=True)
FILE_BASE = "Hinh_3.7_So_do_use_case_tong_quat_cua_he_thong_SkinSyntaxVN_bo_UC13_sua_include"
TITLE = "Hệ thống SkinSyntaxVN"
FONT, INK, SKY, HEAD = "Arial, Helvetica, sans-serif", "#000000", "#7FCCEF", "#6CC6EE"

UW, UH = 330, 54
CL, C, CR = 400, 760, 1120           # tam cot trai, giua, phai
XL, XR = 210, 1310
BX0, BX1, BY0 = 165, 1355, 60
AXL, AXR = 95, 1425                  # x tac nhan
W = 1520
Y0 = BY0 + 80

guest = ["Đăng ký tài khoản", "Tìm kiếm sản phẩm thông minh", "Xem sản phẩm theo danh mục",
         "Xem chương trình Flash Sale", "Xem chi tiết sản phẩm", "Quét nhãn thành phần mỹ phẩm",
         "Xem livestream bán hàng", "Xem hệ thống cửa hàng", "Chat với trợ lý AI Syna", "Quản lý giỏ hàng"]
cust = ["Quản lý hồ sơ cá nhân", "Thực hiện khảo sát da", "Xây dựng chu trình dưỡng da", "Quản lý sản phẩm yêu thích",
        "Đặt hàng và thanh toán", "Quản lý đơn hàng của tôi", "Đánh giá sản phẩm",
        "Đặt câu hỏi về sản phẩm", "Tương tác và mua hàng trong livestream", "Điểm danh và tích điểm thưởng",
        "Đánh giá tính năng hệ thống", "Chat với nhân viên tư vấn"]
staff = ["Xem dashboard nhân viên", "Xem thông báo", "Quản lý đơn hàng", "In hóa đơn / phiếu giao hàng",
         "Quản lý sản phẩm", "Quản lý đánh giá", "Quản lý hỏi đáp sản phẩm", "Quản lý chat khách hàng",
         "Quản lý sản phẩm trong livestream"]
admin = ["Xem dashboard và báo cáo thống kê", "Quản lý người dùng", "Quản lý danh mục", "Quản lý voucher",
         "Quản lý Flash Sale", "Kiểm duyệt đánh giá", "Quản lý livestream",
         "Quản lý chương trình thưởng", "Quản lý tạo video sản phẩm", "Giám sát chất lượng tìm kiếm",
         "Xem và xuất báo cáo phản hồi"]
assert len(guest) + len(cust) + len(staff) + len(admin) == 42
PITCH = 72
GY = Y0 + (max(len(guest), len(staff)) - 1) * PITCH + 185   # Dang nhap
GY2 = GY - 95                                               # Dang xuat (phia tren, lech trai)
YC0 = GY + 120
BAND = GY + 25                                  # y tac nhan KH, NV

uc = {}      # id -> (label, x, y, w, h)
group = {}   # actor -> [uc ids]


def put(prefix, actor, items, x, ystart, pitch):
    ids = []
    for k, lb in enumerate(items):
        i = f"{prefix}{k}"
        uc[i] = (lb, x, ystart + k * pitch, UW, UH)
        ids.append(i)
    group[actor] = ids


put("g", "kvl", guest, CL, Y0, PITCH)
put("c", "kh", cust, CL, YC0, PITCH)
put("s", "nv", staff, CR, Y0, PITCH)
put("q", "qtv", admin, CR, YC0, PITCH)
uc["a_login"] = ("Đăng nhập", C, GY, 220, UH)
uc["a_logout"] = ("Đăng xuất", C - 175, GY2, 190, UH)
rel = [("a_logout", "a_login", "extend")]
for k in ("kh", "nv", "qtv"):
    for i in group[k]:
        rel.append((i, "a_login", "include"))

last_c = YC0 + (len(cust) - 1) * PITCH
last_q = YC0 + (len(admin) - 1) * PITCH
BY1 = max(last_c, last_q) + 60
H = BY1 + 60


def mid(ids):
    ys = [uc[i][2] for i in ids]
    return (min(ys) + max(ys)) / 2


actors = {
    "kvl": ("Khách vãng lai", AXL, mid(group["kvl"]) + 25),
    "kh": ("Khách hàng", AXL, BAND),
    "nv": ("Nhân viên", AXR, BAND),
    "qtv": ("Quản trị viên", AXR, mid(group["qtv"]) + 25),
}
gen = [("kh", "kvl"), ("qtv", "nv")]

assoc = []   # (actor, uc, lane_x or None, side)
for a, ids in group.items():
    for i in ids:
        assoc.append((a, i, None, "l" if actors[a][1] < C else "r"))
for a in ("kh", "nv"):          # Quan tri vien ke thua Dang nhap / Dang xuat tu Nhan vien
    assoc.append((a, "a_login", None, "l" if a == "kh" else "r"))


def hand(a, toward_x):
    _, x, y = actors[a]
    return (x + (22 if toward_x > x else -22), y - 25)


def edge_pt(i, side):
    _, x, y, w, h = uc[i]
    return (x - w / 2, y) if side == "l" else (x + w / 2, y)


def ell_pt(i, tx, ty):
    _, x, y, w, h = uc[i]
    dx, dy = tx - x, ty - y
    t = 1 / math.sqrt((dx / (w / 2)) ** 2 + (dy / (h / 2)) ** 2)
    return x + dx * t, y + dy * t


def assoc_pts(a, i, lane, side):
    tgt = edge_pt(i, side)
    h = hand(a, tgt[0])
    if lane is None:
        return [h, tgt]
    h = (h[0] + (-4 if h[0] > actors[a][1] else 4), actors[a][2] + 30)   # xuat phat tu chan tac nhan
    return [h, (lane, h[1]), (lane, tgt[1]), tgt]


def wrap(s, n=34):
    out, line = [], ""
    for wd in s.split():
        if len(line) + len(wd) + 1 > n and line:
            out.append(line)
            line = wd
        else:
            line = (line + " " + wd).strip()
    out.append(line)
    return out


VY, VH = BY0 - 40, BY1 - BY0 + 80
s = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{VH}" viewBox="0 {VY} {W} {VH}" font-family="{FONT}">',
     '<defs><marker id="open" viewBox="0 0 12 12" refX="11" refY="6" markerWidth="12" markerHeight="12" orient="auto">'
     f'<path d="M1,1 L11,6 L1,11" fill="none" stroke="{INK}" stroke-width="1.2"/></marker>'
     '<marker id="tri" viewBox="0 0 16 16" refX="15" refY="8" markerWidth="18" markerHeight="18" orient="auto">'
     f'<path d="M1,1 L15,8 L1,15 Z" fill="#ffffff" stroke="{INK}" stroke-width="1.2"/></marker></defs>',
     f'<rect y="{VY}" width="{W}" height="{VH}" fill="#ffffff"/>',
     f'<rect x="{BX0}" y="{BY0}" width="{BX1-BX0}" height="{BY1-BY0}" fill="{SKY}" stroke="{INK}" stroke-width="1.5"/>',
     f'<text x="{(BX0+BX1)/2}" y="{BY0+30}" text-anchor="middle" font-size="20" fill="{INK}">{html.escape(TITLE)}</text>']


def line(pts, dashed=False, marker=None, width=1.3):
    d = " ".join(f"{x:.1f},{y:.1f}" for x, y in pts)
    extra = ' stroke-dasharray="6 4"' if dashed else ""
    mk = f' marker-end="url(#{marker})"' if marker else ""
    s.append(f'<polyline points="{d}" fill="none" stroke="{INK}" stroke-width="{width}"{extra}{mk}/>')


for a, i, ln, sd in assoc:
    line(assoc_pts(a, i, ln, sd), width=1.4)
for c, p in gen:
    cx, cy = actors[c][1], actors[c][2]
    line([(cx, cy - 80), (cx, actors[p][2] + 67)], marker="tri", width=1.4)
labels = []
for a, b, t in rel:
    ca, cb = uc[a], uc[b]
    if t == "include":
        pa = (ca[1] + ca[3] / 2, ca[2]) if ca[1] < C else (ca[1] - ca[3] / 2, ca[2])
        pb = ell_pt(b, *pa)
        f = 0.5 if abs(pb[1] - pa[1]) < 150 else (34 / math.hypot(pb[0] - pa[0], pb[1] - pa[1]))
        f = min(f, 0.5)
    else:
        pa = ell_pt(a, cb[1], cb[2]); pb = ell_pt(b, ca[1], ca[2]); f = 0.5
    line([pa, pb], dashed=True, marker="open", width=1.1)
    labels.append((pa[0] + (pb[0] - pa[0]) * f, pa[1] + (pb[1] - pa[1]) * f, f"<<{t.capitalize()}>>"))
for i, (lb, x, y, w, h) in uc.items():
    s.append(f'<ellipse cx="{x}" cy="{y}" rx="{w/2}" ry="{h/2}" fill="{SKY}" stroke="{INK}" stroke-width="1.4"/>')
    ls = wrap(lb)
    fs = 15.5
    y0 = y - (len(ls) - 1) * (fs + 1) / 2 + fs * 0.35
    for k, ln in enumerate(ls):
        s.append(f'<text x="{x}" y="{y0 + k*(fs+1):.1f}" text-anchor="middle" font-size="{fs}" fill="{INK}">{html.escape(ln)}</text>')
for x, y, t in labels:
    s.append(f'<text x="{x:.1f}" y="{y+4:.1f}" text-anchor="middle" font-size="11" fill="{INK}" '
             f'stroke="{SKY}" stroke-width="4" paint-order="stroke">{html.escape(t)}</text>')
for i, (lb, x, y) in actors.items():
    s.append(f'<g stroke="{INK}" stroke-width="1.6" fill="none">'
             f'<circle cx="{x}" cy="{y-66}" r="13" fill="{HEAD}"/>'
             f'<line x1="{x}" y1="{y-53}" x2="{x}" y2="{y}"/>'
             f'<line x1="{x-22}" y1="{y-38}" x2="{x+22}" y2="{y-38}"/>'
             f'<line x1="{x}" y1="{y}" x2="{x-18}" y2="{y+30}"/>'
             f'<line x1="{x}" y1="{y}" x2="{x+18}" y2="{y+30}"/></g>'
             + (f'<text x="{x+18}" y="{y+52}" text-anchor="end" font-size="16" fill="{INK}">{html.escape(lb)}</text>' if i in ("kh", "kvl") else
              f'<text x="{x-18}" y="{y+52}" text-anchor="start" font-size="16" fill="{INK}">{html.escape(lb)}</text>' if i == "qtv" else
              f'<text x="{x}" y="{y+50}" text-anchor="middle" font-size="16" fill="{INK}">{html.escape(lb)}</text>'))
s.append("</svg>")
(OUT / f"{FILE_BASE}.svg").write_text("\n".join(s), encoding="utf-8")

# ======================= draw.io =======================
cells = ['<mxCell id="0"/>', '<mxCell id="1" parent="0"/>']


def esc(t):
    return html.escape(t, quote=True)


cells.append(f'<mxCell id="sys" value="{esc(TITLE)}" style="rounded=0;whiteSpace=wrap;html=1;verticalAlign=top;fontSize=16;fontFamily=Arial;fillColor={SKY};strokeColor=#000000;" vertex="1" parent="1">'
             f'<mxGeometry x="{BX0}" y="{BY0}" width="{BX1-BX0}" height="{BY1-BY0}" as="geometry"/></mxCell>')
VERT_AT = len(cells)
for i, (lb, x, y, w, h) in uc.items():
    cells.append(f'<mxCell id="{i}" value="{esc(lb)}" style="ellipse;whiteSpace=wrap;html=1;fillColor={SKY};strokeColor=#000000;fontSize=13;fontFamily=Arial;" vertex="1" parent="1">'
                 f'<mxGeometry x="{x-w/2:.0f}" y="{y-h/2:.0f}" width="{w}" height="{h}" as="geometry"/></mxCell>')
for i, (lb, x, y) in actors.items():
    cells.append(f'<mxCell id="{i}" value="{esc(lb)}" style="shape=umlActor;verticalLabelPosition=bottom;verticalAlign=top;html=1;outlineConnect=0;fillColor={HEAD};strokeColor=#000000;fontSize=13;fontFamily=Arial;" vertex="1" parent="1">'
                 f'<mxGeometry x="{x-15}" y="{y-80}" width="30" height="110" as="geometry"/></mxCell>')
eid = 0


def edge(a, b, style, value="", wps=None):
    global eid
    eid += 1
    pts = "".join(f'<mxPoint x="{px:.0f}" y="{py:.0f}"/>' for px, py in (wps or []))
    arr = f'<Array as="points">{pts}</Array>' if wps else ""
    cells.append(f'<mxCell id="e{eid}" value="{esc(value)}" style="{style}" edge="1" parent="1" source="{a}" target="{b}">'
                 f'<mxGeometry relative="1" as="geometry">{arr}</mxGeometry></mxCell>')


for a, i, ln, sd in assoc:
    pts = assoc_pts(a, i, ln, sd)
    edge(a, i, "endArrow=none;html=1;rounded=0;strokeColor=#000000;" + ("entryX=0;entryY=0.5;" if sd == "l" else "entryX=1;entryY=0.5;"),
         wps=pts[1:-1] if ln is not None else None)
for c, p in gen:
    edge(c, p, "endArrow=block;endFill=0;endSize=14;html=1;rounded=0;strokeColor=#000000;")
for a, b, t in rel:
    ex = ""
    lx = 0
    if t == "include":
        ex = "exitX=1;exitY=0.5;exitDx=0;exitDy=0;" if uc[a][1] < C else "exitX=0;exitY=0.5;exitDx=0;exitDy=0;"
        lx = -0.55
    edge(a, b, f"endArrow=open;endSize=10;dashed=1;html=1;rounded=0;strokeColor=#000000;fontSize=10;fontFamily=Arial;labelBackgroundColor={SKY};" + ex, f"<<{t.capitalize()}>>")
    if lx:
        cells[-1] = cells[-1].replace('<mxGeometry relative="1" as="geometry">', f'<mxGeometry x="{lx}" relative="1" as="geometry">')
# dua toan bo canh xuong duoi cac hinh (ve truoc) de duong net khong de len chu
_edges = [c for c in cells[VERT_AT:] if ' edge="1"' in c]
_verts = [c for c in cells[VERT_AT:] if ' edge="1"' not in c]
cells = cells[:VERT_AT] + _edges + _verts
xml = ('<mxfile host="app.diagrams.net"><diagram name="Use case tổng quát" id="uc">'
       f'<mxGraphModel dx="1600" dy="1000" grid="1" gridSize="10" page="1" pageWidth="{W}" pageHeight="{H}" math="0" shadow="0"><root>'
       + "".join(cells) + "</root></mxGraphModel></diagram></mxfile>")
(OUT / f"{FILE_BASE}.drawio").write_text(xml, encoding="utf-8")
print("UC (ellipses):", len(uc), "actors:", len(actors), "size", W, VH, "ratio", round(VH / W, 2))
