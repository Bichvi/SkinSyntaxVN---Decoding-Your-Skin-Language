# -*- coding: utf-8 -*-
"""So do Use Case phan ra - Khach hang (SkinSyntaxVN) -> .drawio + .svg."""
import math, sys, html
from pathlib import Path

OUT = Path(sys.argv[1])
OUT.mkdir(parents=True, exist_ok=True)

W, H = 1540, 2200
BX0, BY0, BX1, BY1 = 230, 60, 1480, 2100
LB, LE, C = 480, 1290, 880
UW, UH = 250, 50
SLOT = 56
FILE_BASE = "usecase_phan_ra_khach_hang"
TITLE = "Phân rã use case Khách hàng – Hệ thống SkinSyntaxVN"
NOTE1 = "- Các use case của Khách hàng đều <<Include>> Đăng nhập."
NOTE2 = "- Khách hàng kế thừa toàn bộ use case của Khách vãng lai."
NOTE_BOX = (930, 2000, 530, 80)

uc, actors, assoc, gen, rel = {}, {}, [], [], []


def U(i, label, x, y, kind="base", w=UW):
    uc[i] = [label, x, y, w, UH, kind]


def block(bx, ex, y0, items):
    y = y0
    for bid, blabel, exts in items:
        if bid == "__gap__":
            y += 3 * SLOT
            continue
        n = max(1, len(exts))
        ys = [y + k * SLOT for k in range(n)]
        U(bid, blabel, bx, sum(ys) / n)
        for (eid, elabel, typ), ey in zip(exts, ys):
            U(eid, elabel, ex, ey, "ext")
            rel.append((eid, bid, "extend") if typ == "extend" else (bid, eid, "include"))
        y += n * SLOT
    return y


cust = [
    ("c_hs", "Quản lý hồ sơ cá nhân", [("c_tt", "Cập nhật thông tin cá nhân", "extend"),
                                      ("c_av", "Tải ảnh đại diện", "extend"),
                                      ("c_hsda", "Cập nhật hồ sơ da / loại da", "extend"),
                                      ("c_mk", "Đổi mật khẩu", "extend")]),
    ("c_gy", "Xem gợi ý \"Dành cho bạn\"", [("c_ly", "Xem lý do gợi ý \"Tại sao nên mua?\"", "extend"),
                                            ("c_bs", "Khám phá sản phẩm bằng Beauty Swipe", "extend")]),
    ("c_rt", "Xây dựng chu trình dưỡng da", []),
    ("c_yt", "Quản lý sản phẩm yêu thích", [("c_ytt", "Thêm sản phẩm yêu thích", "extend"),
                                           ("c_ytb", "Bỏ sản phẩm yêu thích", "extend")]),
    ("c_gh", "Quản lý giỏ hàng", [("c_ghth", "Thêm sản phẩm vào giỏ", "extend"),
                                 ("c_ghsl", "Cập nhật số lượng", "extend"),
                                 ("c_ghx", "Xóa sản phẩm khỏi giỏ", "extend"),
                                 ("c_xd", "Kiểm tra xung đột thành phần", "include")]),
    ("c_dh", "Đặt hàng và thanh toán", [("c_vc", "Áp dụng voucher", "extend"),
                                      ("c_diem", "Dùng điểm thưởng", "extend"),
                                      ("c_ttol", "Thanh toán trực tuyến", "extend")]),
    ("__gap__", "", []),
    ("c_od", "Quản lý đơn hàng của tôi", [("c_tdd", "Theo dõi trạng thái đơn hàng", "extend"),
                                          ("c_huy", "Hủy đơn hàng", "extend"),
                                          ("c_ml", "Mua lại", "extend"),
                                          ("c_ttl", "Thanh toán lại đơn hàng", "extend")]),
    ("c_dg", "Đánh giá sản phẩm", []),
    ("c_hd", "Đặt câu hỏi về sản phẩm", []),
    ("c_live", "Tương tác và mua hàng trong livestream", [("c_bl", "Bình luận trong live", "extend"),
                                                         ("c_tim", "Thả cảm xúc", "extend"),
                                                         ("c_lvc", "Săn voucher trong live", "extend"),
                                                         ("c_lgh", "Thêm sản phẩm từ live vào giỏ", "extend")]),
    ("c_dt", "Điểm danh và tích điểm thưởng", [("c_moc", "Nhận thưởng theo mốc", "extend"),
                                             ("c_ls", "Xem lịch sử điểm thưởng", "extend"),
                                             ("c_vid", "Xem video nhận thưởng", "extend")]),
    ("c_fb", "Đánh giá tính năng hệ thống", []),
    ("c_nv", "Chat với nhân viên tư vấn", []),
    ("c_ai", "Chat với trợ lý AI Syna", [("c_aidh", "Đặt hàng qua trợ lý AI", "extend"),
                                         ("c_newc", "Tạo cuộc hội thoại mới", "extend"),
                                         ("c_delc", "Xóa cuộc hội thoại", "extend")]),
]
cy_end = block(LB, LE, 160, cust)
BY1 = cy_end + 110
H = BY1 + 60

GAP = 160 + 16 * SLOT
U("a_login", "Đăng nhập", C, GAP + 6, "key", 210)
U("a_logout", "Đăng xuất", C, GAP + 106, "key", 210)
rel.append(("a_logout", "a_login", "extend"))

actors["kh"] = ["Khách hàng", 110, GAP + 31]
for i, *_ in cust:
    if i == "__gap__":
        continue
    assoc.append(("kh", i, None))
    rel.append((i, "a_login", "include"))
assoc.append(("kh", "a_login", None))
NOTE_BOX = (650, cy_end + 5, 530, 80)

# ======================= hinh hoc =======================

def ell_pt(i, tx, ty):
    _, x, y, w, h, _ = uc[i]
    dx, dy = tx - x, ty - y
    if dx == 0 and dy == 0:
        return x, y
    t = 1 / math.sqrt((dx / (w / 2)) ** 2 + (dy / (h / 2)) ** 2)
    return x + dx * t, y + dy * t


def act_pt(i, tx, ty, as_target=False):
    _, x, y = actors[i]
    cy = y - 25
    if abs(tx - x) < 40:                       # nam doc
        return (x, y + 32) if ty > y else (x, y - 78)
    return (x + (22 if tx > x else -22), cy)


def center(n):
    if n in uc:
        return uc[n][1], uc[n][2]
    return actors[n][1], actors[n][2] - 25


def endpoints(a, b, wps):
    wps = wps or []
    first = wps[0] if wps else center(b)
    last = wps[-1] if wps else center(a)
    pa = act_pt(a, *first) if a in actors else ell_pt(a, *first)
    if b in uc and a in actors and not wps and a in ("kvl", "kh", "nv", "qtv"):
        _, ux, uy, uw, _, _ = uc[b]
        pb = (ux - uw / 2, uy) if actors[a][1] < ux else (ux + uw / 2, uy)
        pa = act_pt(a, *pb)
    else:
        pb = act_pt(b, *last) if b in actors else ell_pt(b, *last)
    return [pa] + list(wps) + [pb]


def wrap(s, n=24):
    out = []
    for part in s.split("\n"):
        line = ""
        for wd in part.split():
            if len(line) + len(wd) + 1 > n and line:
                out.append(line)
                line = wd
            else:
                line = (line + " " + wd).strip()
        out.append(line)
    return out


# ======================= SVG (style theo mau draw.io cua nguoi dung) =======================
FONT = "Arial, Helvetica, sans-serif"
INK = "#000000"
SKY = "#7FCCEF"        # nen khung he thong + use case
HEAD = "#6CC6EE"       # dau actor
VY, VH = BY0 - 40, BY1 - BY0 + 80
s = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{VH}" viewBox="0 {VY} {W} {VH}" font-family="{FONT}">',
     '<defs><marker id="open" viewBox="0 0 12 12" refX="11" refY="6" markerWidth="12" markerHeight="12" orient="auto">'
     f'<path d="M1,1 L11,6 L1,11" fill="none" stroke="{INK}" stroke-width="1.2"/></marker>'
     '<marker id="tri" viewBox="0 0 16 16" refX="15" refY="8" markerWidth="18" markerHeight="18" orient="auto">'
     f'<path d="M1,1 L15,8 L1,15 Z" fill="#ffffff" stroke="{INK}" stroke-width="1.2"/></marker></defs>',
     f'<rect y="{VY}" width="{W}" height="{VH}" fill="#ffffff"/>',
     f'<rect x="{BX0}" y="{BY0}" width="{BX1-BX0}" height="{BY1-BY0}" fill="{SKY}" stroke="{INK}" stroke-width="1.5"/>',
     f'<text x="{(BX0+BX1)/2}" y="{BY0+26}" text-anchor="middle" font-size="19" fill="{INK}">{html.escape(TITLE)}</text>']


def line(pts, dashed=False, marker=None, width=1.3):
    d = " ".join(f"{x:.1f},{y:.1f}" for x, y in pts)
    extra = ' stroke-dasharray="6 4"' if dashed else ""
    mk = f' marker-end="url(#{marker})"' if marker else ""
    s.append(f'<polyline points="{d}" fill="none" stroke="{INK}" stroke-width="{width}"{extra}{mk}/>')


for a, b, wps in assoc:
    line(endpoints(a, b, wps), width=1.4)
for c, p in gen:
    cx, cy = actors[c][1], actors[c][2]
    lab = actors[p][0].count(chr(10)) + 1
    line([(cx, cy - 80), (cx, actors[p][2] + 50 + 17 * lab)], marker="tri", width=1.4)
labels = []
for a, b, t in rel:
    pts = endpoints(a, b, None)
    if b == "a_login" and a.startswith("c_"):
        _, ux, uy, uw, _, _ = uc[a]
        st = (ux + uw / 2, uy)
        pts = [st, ell_pt("a_login", *st)]
    line(pts, dashed=True, marker="open", width=1.2)
    (x1, y1), (x2, y2) = pts[0], pts[-1]
    f = 0.42 if (b == "a_login" and a != "a_logout" and a not in ("a_quen", "a_gg")) else 0.5
    labels.append((x1 + (x2 - x1) * f, y1 + (y2 - y1) * f, f"<<{t.capitalize()}>>"))

for i, (lb, x, y, w, h, kind) in uc.items():
    s.append(f'<ellipse cx="{x}" cy="{y}" rx="{w/2}" ry="{h/2}" fill="{SKY}" stroke="{INK}" stroke-width="1.4"/>')
    lines = wrap(lb, 26 if w >= 236 else 22)
    fs = 14.5
    y0 = y - (len(lines) - 1) * (fs + 1) / 2 + fs * 0.35
    for k, ln in enumerate(lines):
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
             f'<line x1="{x}" y1="{y}" x2="{x+18}" y2="{y+30}"/></g>')
    for k, ln in enumerate(lb.split("\n")):
        s.append(f'<text x="{x}" y="{y+50+k*17}" text-anchor="middle" font-size="15" fill="{INK}">{html.escape(ln)}</text>')

s.append("</svg>")
(OUT / f"{FILE_BASE}.svg").write_text("\n".join(s), encoding="utf-8")

# ======================= draw.io =======================
cells = ['<mxCell id="0"/>', '<mxCell id="1" parent="0"/>']


def esc(t):
    return html.escape(t, quote=True).replace("\n", "&lt;br&gt;")


cells.append(f'<mxCell id="sys" value="{esc(TITLE)}" '
             f'style="rounded=0;whiteSpace=wrap;html=1;verticalAlign=top;fontSize=16;fontFamily=Arial;fillColor={SKY};strokeColor=#000000;" vertex="1" parent="1">'
             f'<mxGeometry x="{BX0}" y="{BY0}" width="{BX1-BX0}" height="{BY1-BY0}" as="geometry"/></mxCell>')
for i, (lb, x, y, w, h, kind) in uc.items():
    cells.append(f'<mxCell id="{i}" value="{esc(lb)}" style="ellipse;whiteSpace=wrap;html=1;fillColor={SKY};strokeColor=#000000;fontSize=13;fontFamily=Arial;" vertex="1" parent="1">'
                 f'<mxGeometry x="{x-w/2:.0f}" y="{y-h/2:.0f}" width="{w}" height="{h}" as="geometry"/></mxCell>')
for i, (lb, x, y) in actors.items():
    cells.append(f'<mxCell id="{i}" value="{esc(lb)}" style="shape=umlActor;verticalLabelPosition=bottom;verticalAlign=top;html=1;outlineConnect=0;fillColor={HEAD};strokeColor=#000000;fontSize=13;fontFamily=Arial;" vertex="1" parent="1">'
                 f'<mxGeometry x="{x-15}" y="{y-80}" width="30" height="110" as="geometry"/></mxCell>')
eid = 0


def edge(a, b, style, value="", wps=None, lx=None):
    global eid
    eid += 1
    pts = "".join(f'<mxPoint x="{px}" y="{py}"/>' for px, py in (wps or []))
    arr = f'<Array as="points">{pts}</Array>' if wps else ""
    cells.append(f'<mxCell id="e{eid}" value="{esc(value)}" style="{style}" edge="1" parent="1" source="{a}" target="{b}">'
                 f'<mxGeometry relative="1" {"" if lx is None else f'x="{lx}" '}as="geometry">{arr}</mxGeometry></mxCell>')


for a, b, wps in assoc:
    side = ""
    if a in ("kvl", "kh", "nv", "qtv") and not wps:
        side = "entryX=0;entryY=0.5;" if actors[a][1] < uc[b][1] else "entryX=1;entryY=0.5;"
    edge(a, b, "endArrow=none;html=1;rounded=0;strokeColor=#000000;" + side, wps=wps)
for c, p in gen:
    edge(c, p, "endArrow=block;endFill=0;endSize=14;html=1;rounded=0;strokeColor=#000000;")
for a, b, t in rel:
    edge(a, b, ("exitX=1;exitY=0.5;" if (b == "a_login" and a.startswith("c_")) else "") + f"endArrow=open;endSize=10;dashed=1;html=1;rounded=0;strokeColor=#000000;fontSize=10;fontFamily=Arial;labelBackgroundColor={SKY};",
         f"<<{t.capitalize()}>>", lx=0.28 if (b == "a_login" and a not in ("a_logout", "a_quen", "a_gg")) else None)
xml = ('<mxfile host="app.diagrams.net"><diagram name="Phân rã Khách hàng" id="uc">'
       f'<mxGraphModel dx="1600" dy="1000" grid="1" gridSize="10" page="1" pageWidth="{W}" pageHeight="{H}" math="0" shadow="0"><root>'
       + "".join(cells) + "</root></mxGraphModel></diagram></mxfile>")
(OUT / f"{FILE_BASE}.drawio").write_text(xml, encoding="utf-8")
print("UC:", len(uc), "actors:", len(actors))
