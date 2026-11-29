# -*- coding: utf-8 -*-
"""Sinh so do Use Case tong quat SkinSyntaxVN -> .drawio + .svg (cung 1 bo toa do)."""
import math, sys, html
from pathlib import Path

OUT = Path(sys.argv[1])
OUT.mkdir(parents=True, exist_ok=True)

W, H = 2300, 2250
BX0, BY0, BX1, BY1 = 245, 190, 2045, 2020          # system boundary
LB, LE, C, RE, RB = 440, 735, 1140, 1540, 1840      # columns
UW, UH = 236, 46                                    # use case ellipse
SLOT = 52

uc = {}       # id -> [label, x, y, w, h, kind]
actors = {}   # id -> [label, x, y]  (y = hip line)
assoc = []    # (actor, uc, waypoints)
gen = []      # (child, parent)
rel = []      # (src, dst, 'include'|'extend')


def U(i, label, x, y, kind="base", w=UW):
    uc[i] = [label, x, y, w, UH, kind]


def block(bx, ex, y0, items):
    """items: (id, label, [(eid, elabel, type)])  -> xep base + ext theo slot."""
    y = y0
    for bid, blabel, exts in items:
        n = max(1, len(exts))
        ys = [y + k * SLOT for k in range(n)]
        U(bid, blabel, bx, sum(ys) / n)
        for (eid, elabel, typ), ey in zip(exts, ys):
            U(eid, elabel, ex, ey, "ext")
            rel.append((eid, bid, "extend") if typ == "extend" else (bid, eid, "include"))
        y += n * SLOT
    return y


# ---------------- Khach vang lai ----------------
gy = 278
guest = [
    ("g_dk", "Đăng ký tài khoản", []),
    ("g_ks", "Thực hiện khảo sát da", []),
    ("g_tk", "Tìm kiếm sản phẩm thông minh", []),
    ("g_dm", "Xem sản phẩm theo danh mục", []),
    ("g_ct", "Xem chi tiết sản phẩm", [("g_tt", "Xem sản phẩm tương tự", "extend")]),
    ("g_qn", "Quét nhãn thành phần mỹ phẩm", []),
    ("g_lv", "Xem livestream bán hàng", []),
]
for k, (i, lb, ex) in enumerate(guest):
    U(i, lb, LB, gy + k * 66)
    for eid, el, t in ex:
        U(eid, el, LE, gy + k * 66, "ext")
        rel.append((eid, i, "extend"))

# ---------------- Xac thuc (vung giua) ----------------
Y_LOGIN, Y_LOGOUT = 790, 885
U("a_login", "Đăng nhập", C, Y_LOGIN, "key", 200)
U("a_logout", "Đăng xuất", C, Y_LOGOUT, "key", 200)
U("a_quen", "Quên / đặt lại mật khẩu", 800, 715, "ext")
U("a_gg", "Đăng nhập bằng Google / Facebook", 1000, 625, "ext", 250)
rel += [("a_quen", "a_login", "extend"), ("a_gg", "a_login", "extend")]
rel.append(("a_logout", "a_login", "include"))

# ---------------- Khach hang ----------------
E = "extend"
cust = [
    ("c_hs", "Quản lý hồ sơ cá nhân", [("c_hsda", "Cập nhật hồ sơ da", E), ("c_mk", "Đổi mật khẩu", E)]),
    ("c_gy", "Xem gợi ý \"Dành cho bạn\"", [("c_ly", "Xem lý do gợi ý \"Tại sao nên mua?\"", E)]),
    ("c_rt", "Xây dựng chu trình dưỡng da", []),
    ("c_yt", "Quản lý sản phẩm yêu thích", [("c_ytt", "Thêm sản phẩm yêu thích", E), ("c_ytb", "Bỏ sản phẩm yêu thích", E)]),
    ("c_gh", "Quản lý giỏ hàng", [("c_ghth", "Thêm sản phẩm vào giỏ", E), ("c_ghsl", "Cập nhật số lượng", E),
                                 ("c_ghx", "Xóa sản phẩm khỏi giỏ", E), ("c_xd", "Kiểm tra xung đột thành phần", "include")]),
    ("c_od", "Quản lý đơn hàng của tôi", [("c_tdd", "Theo dõi trạng thái đơn hàng", E), ("c_huy", "Hủy đơn hàng", E),
                                         ("c_ml", "Mua lại", E)]),
    ("c_dg", "Đánh giá sản phẩm", []),
    ("c_hd", "Đặt câu hỏi về sản phẩm", []),
    ("c_live", "Tương tác & mua hàng trong livestream", [("c_lvc", "Săn voucher trong live", E)]),
    ("c_dt", "Điểm danh & tích điểm thưởng", [("c_vid", "Xem video nhận thưởng", E)]),
    ("c_fb", "Đánh giá tính năng hệ thống", []),
    ("c_nv", "Chat với nhân viên tư vấn", []),
    ("c_dh", "Đặt hàng & thanh toán", [("c_vc", "Áp dụng voucher", E), ("c_diem", "Dùng điểm thưởng", E),
                                      ("c_tt", "Thanh toán trực tuyến (VNPay / SePay)", E)]),
    ("c_ai", "Chat với trợ lý AI Syna", [("c_aidh", "Đặt hàng qua chatbot (xác thực OTP)", E)]),
]
CY0 = 965
cy_end = block(LB, LE, CY0, cust)
uc["c_aidh"][1] = 990

# ---------------- Nhan vien ----------------
staff = [
    ("s_dh", "Quản lý đơn hàng", [("s_tt", "Cập nhật trạng thái đơn hàng", E), ("s_ct", "Xem chi tiết đơn hàng", E)]),
    ("s_sp", "Quản lý sản phẩm", [("s_them", "Thêm sản phẩm", E), ("s_sua", "Sửa sản phẩm", E),
                                 ("s_xoa", "Xóa sản phẩm", E), ("s_an", "Ẩn / hiện sản phẩm", E)]),
    ("s_dg", "Quản lý đánh giá", [("s_ph", "Phản hồi đánh giá", E)]),
    ("s_hd", "Quản lý hỏi đáp sản phẩm", [("s_hdt", "Trả lời câu hỏi", E), ("s_hda", "Ẩn câu hỏi", E)]),
    ("s_chat", "Quản lý chat khách hàng", [("s_tl", "Trả lời tin nhắn khách hàng", E)]),
]
block(RB, RE, 250, staff)

# ---------------- Quan tri vien ----------------
admin = [
    ("q_bc", "Xem dashboard & báo cáo thống kê", []),
    ("q_nd", "Quản lý người dùng", [("q_ndt", "Thêm người dùng", E), ("q_nds", "Sửa người dùng", E), ("q_ndx", "Xóa người dùng", E)]),
    ("q_dm", "Quản lý danh mục", [("q_dmt", "Thêm danh mục", E), ("q_dms", "Sửa danh mục", E), ("q_dmx", "Xóa danh mục", E)]),
    ("q_vc", "Quản lý voucher", [("q_vct", "Thêm voucher", E), ("q_vcs", "Sửa voucher", E), ("q_vcx", "Xóa voucher", E)]),
    ("q_fs", "Quản lý Flash Sale", [("q_fst", "Tạo Flash Sale", E), ("q_fss", "Sửa Flash Sale", E),
                                   ("q_fsb", "Bật / tắt Flash Sale", E), ("q_fsx", "Xóa Flash Sale", E)]),
    ("q_in", "In hóa đơn / phiếu giao hàng", []),
    ("q_kd", "Kiểm duyệt đánh giá", [("q_kdd", "Duyệt đánh giá", E), ("q_kda", "Ẩn đánh giá", E), ("q_kdx", "Xóa đánh giá", E)]),
    ("q_tag", "Quản lý tag sản phẩm", [("q_gtag", "Gắn tag cho sản phẩm", E), ("q_dtag", "Duyệt tag đề xuất", E)]),
    ("q_live", "Quản lý livestream", [("q_lvt", "Tạo phiên live", E), ("q_lvs", "Sửa phiên live", E), ("q_lvx", "Xóa phiên live", E),
                                     ("q_ghim", "Ghim sản phẩm / deal", E), ("q_lvc", "Phát voucher trong live", E)]),
    ("q_thg", "Quản lý chương trình thưởng", [("q_thgt", "Thiết lập chiến dịch thưởng", E), ("q_thgb", "Bật / tắt chiến dịch thưởng", E)]),
    ("q_so", "Giám sát chất lượng tìm kiếm", []),
    ("q_fbs", "Xem phản hồi tính năng (xuất CSV)", []),
    ("q_ai", "Quản lý video & chiến dịch AI Idol Syna", [("q_ait", "Tạo chiến dịch video", E), ("q_kb", "Duyệt kịch bản video", E),
                                                       ("q_xb", "Xuất bản video sản phẩm", E), ("q_aix", "Hủy chiến dịch video", E)]),
]
ad_end = block(RB, RE, CY0, admin)
BY1 = max(cy_end, ad_end) + 40
H = BY1 + 40

# ---------------- Tac nhan ----------------
actors["kvl"] = ["Khách vãng lai", 105, 470]
actors["kh"] = ["Khách hàng", 105, (CY0 + cy_end) // 2]
actors["nv"] = ["Nhân viên", 2175, 420]
actors["qtv"] = ["Quản trị viên", 2175, (CY0 + ad_end) // 2]

gen += [("kh", "kvl"), ("qtv", "nv")]
for i, *_ in guest:
    assoc.append(("kvl", i, None))
for i, *_ in cust:
    assoc.append(("kh", i, None))
for i, *_ in staff:
    assoc.append(("nv", i, None))
for i, *_ in admin:
    assoc.append(("qtv", i, None))
XL, XR = 185, 2105
assoc += [
    ("kh", "a_login", [(XL, actors["kh"][2] - 40), (XL, Y_LOGIN)]),
    ("nv", "a_login", [(XR, 440), (XR, Y_LOGIN)]),
]

for _lst in (cust, staff, admin):
    for _i, *_ in _lst:
        rel.append((_i, "a_login", "include"))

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
TITLE = "Hệ thống SkinSyntaxVN – Website bán mỹ phẩm & tư vấn chăm sóc da bằng AI"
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
    line(pts, dashed=True, marker="open", width=1.2)
    (x1, y1), (x2, y2) = pts[0], pts[-1]
    f = 0.64 if (b == "a_login" and a != "a_logout" and a not in ("a_quen", "a_gg")) else 0.5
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

# ghi chu dang UML note (goc gap)
NOTE1 = "- Các use case của Khách hàng / Nhân viên / Quản trị viên đều <<Include>> Đăng nhập."
NOTE2 = "- Khách hàng kế thừa Khách vãng lai; Quản trị viên kế thừa Nhân viên."
lx, ly, lw, lh = 850, cy_end + 40, 530, 80
s.append(f'<path d="M{lx},{ly} H{lx+lw-16} L{lx+lw},{ly+16} V{ly+lh} H{lx} Z M{lx+lw-16},{ly} V{ly+16} H{lx+lw}" '
         f'fill="{SKY}" stroke="{INK}" stroke-width="1.3"/>')
s.append(f'<g font-size="13" fill="{INK}"><text x="{lx+12}" y="{ly+22}" font-weight="700">Ghi chú</text>'
         f'<text x="{lx+12}" y="{ly+42}">{html.escape(NOTE1)}</text>'
         f'<text x="{lx+12}" y="{ly+62}">{html.escape(NOTE2)}</text></g>')
s.append("</svg>")
(OUT / "usecase_tong_quat.svg").write_text("\n".join(s), encoding="utf-8")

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
note_val = esc("<b>Ghi chú</b><br>" + NOTE1 + "<br>" + NOTE2)
cells.append(f'<mxCell id="note" value="{note_val}" '
             f'style="shape=note;size=16;whiteSpace=wrap;html=1;align=left;spacingLeft=8;fillColor={SKY};strokeColor=#000000;fontSize=12;fontFamily=Arial;" vertex="1" parent="1">'
             f'<mxGeometry x="{lx}" y="{ly}" width="{lw}" height="{lh}" as="geometry"/></mxCell>')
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
    edge(a, b, f"endArrow=open;endSize=10;dashed=1;html=1;rounded=0;strokeColor=#000000;fontSize=10;fontFamily=Arial;labelBackgroundColor={SKY};",
         f"<<{t.capitalize()}>>", lx=0.28 if (b == "a_login" and a not in ("a_logout", "a_quen", "a_gg")) else None)
xml = ('<mxfile host="app.diagrams.net"><diagram name="Use case tổng quát" id="uc">'
       f'<mxGraphModel dx="1600" dy="1000" grid="1" gridSize="10" page="1" pageWidth="{W}" pageHeight="{H}" math="0" shadow="0"><root>'
       + "".join(cells) + "</root></mxGraphModel></diagram></mxfile>")
(OUT / "usecase_tong_quat.drawio").write_text(xml, encoding="utf-8")
print("UC:", len(uc), "actors:", len(actors))
