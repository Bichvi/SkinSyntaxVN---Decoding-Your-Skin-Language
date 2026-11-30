# -*- coding: utf-8 -*-
"""So do Use Case phan ra theo tac nhan (SkinSyntaxVN) -> .drawio + .svg.
Chay: python gen_uc_role.py <thu_muc_out> <nhanvien|quantri>"""
import math, sys, html
from pathlib import Path

OUT = Path(sys.argv[1])
OUT.mkdir(parents=True, exist_ok=True)
ROLE = sys.argv[2]
E = "extend"

ROLES = {
    "khachvanglai": dict(
        actor="Khách vãng lai",
        file="usecase_phan_ra_khach_vang_lai",
        no_login=True,
        note1="- Khách vãng lai sử dụng các chức năng này mà không cần đăng nhập.",
        note2="- Khách hàng kế thừa toàn bộ use case của Khách vãng lai.",
        items=[
            ("c_dk", "Đăng ký tài khoản", [("c_otp", "Xác thực email", "include"),
                                          ("c_dkgg", "Đăng ký bằng Google / Facebook", E)]),
            ("c_ks", "Thực hiện khảo sát da", [("c_kskq", "Xem sản phẩm gợi ý theo kết quả khảo sát", E)]),
            ("c_tk", "Tìm kiếm sản phẩm thông minh", [("c_tkls", "Gợi ý tìm kiếm tức thì", E),
                                                     ("c_tkxt", "Xem thêm kết quả tìm kiếm", E)]),
            ("c_dm", "Xem sản phẩm theo danh mục", [("c_bst", "Xem bộ sưu tập sản phẩm", E)]),
            ("c_fs", "Xem chương trình Flash Sale", []),
            ("c_ct", "Xem chi tiết sản phẩm", [("c_tt", "Xem sản phẩm tương tự", E),
                                              ("c_vid", "Xem video sản phẩm", E),
                                              ("c_rt", "Xem gợi ý chu trình dưỡng da", E)]),
            ("c_qn", "Quét nhãn thành phần mỹ phẩm", []),
            ("c_lv", "Xem livestream bán hàng", []),
            ("c_ch", "Xem hệ thống cửa hàng", []),
            ("c_ai", "Chat với trợ lý AI Syna", []),
            ("c_gh", "Quản lý giỏ hàng", [("c_ghth", "Thêm sản phẩm vào giỏ", E),
                                         ("c_ghsl", "Cập nhật số lượng", E),
                                         ("c_ghx", "Xóa sản phẩm khỏi giỏ", E),
                                         ("c_xd", "Kiểm tra xung đột thành phần", "include")]),
        ]),
    "nhanvien": dict(
        actor="Nhân viên",
        file="usecase_phan_ra_nhan_vien",
        note2="- Quản trị viên kế thừa toàn bộ use case của Nhân viên.",
        items=[
            ("c_db", "Xem dashboard nhân viên", []),
            ("c_tb", "Xem thông báo", []),
            ("c_dh", "Quản lý đơn hàng", [("c_dhct", "Xem chi tiết đơn hàng", E),
                                         ("c_dhtt", "Cập nhật trạng thái đơn hàng", E)]),
            ("c_in", "In hóa đơn / phiếu giao hàng", []),
            ("c_sp", "Quản lý sản phẩm", [("c_spt", "Thêm sản phẩm", E), ("c_sps", "Sửa sản phẩm", E),
                                         ("c_spx", "Xóa sản phẩm", E), ("c_span", "Ẩn / hiện sản phẩm", E)]),
            ("__gap__", "", []),
            ("c_dg", "Quản lý đánh giá", [("c_dgph", "Phản hồi đánh giá", E)]),
            ("c_hd", "Quản lý hỏi đáp sản phẩm", [("c_hdtl", "Trả lời câu hỏi", E), ("c_hdan", "Ẩn câu hỏi", E)]),
            ("c_chat", "Quản lý chat khách hàng", [("c_chtl", "Trả lời tin nhắn khách hàng", E),
                                                 ("c_chls", "Xem lịch sử hội thoại", E)]),
            ("c_live", "Quản lý sản phẩm trong livestream", [("c_lvg", "Ghim sản phẩm trong live", E),
                                                            ("c_lvt", "Thêm deal trong live", E),
                                                            ("c_lvx", "Xóa deal trong live", E)]),
        ]),
    "quantri": dict(
        actor="Quản trị viên",
        file="usecase_phan_ra_quan_tri_vien",
        note2="- Quản trị viên kế thừa toàn bộ use case của Nhân viên (xem sơ đồ phân rã Nhân viên).",
        items=[
            ("c_bc", "Xem dashboard và báo cáo thống kê", [("c_bcdt", "Xem báo cáo doanh thu", E)]),
            ("c_nd", "Quản lý người dùng", [("c_ndt", "Thêm người dùng", E), ("c_nds", "Sửa người dùng", E),
                                           ("c_ndx", "Xóa người dùng", E)]),
            ("c_dm", "Quản lý danh mục", [("c_dmt", "Thêm danh mục", E), ("c_dms", "Sửa danh mục", E),
                                         ("c_dmx", "Xóa danh mục", E)]),
            ("c_vc", "Quản lý voucher", [("c_vct", "Thêm voucher", E), ("c_vcs", "Sửa voucher", E),
                                        ("c_vcx", "Xóa voucher", E)]),
            ("c_fs", "Quản lý Flash Sale", [("c_fst", "Tạo Flash Sale", E), ("c_fss", "Sửa Flash Sale", E),
                                           ("c_fsb", "Bật / tắt Flash Sale", E), ("c_fsx", "Xóa Flash Sale", E)]),
            ("__gap__", "", []),
            ("c_kd", "Kiểm duyệt đánh giá", [("c_kdd", "Duyệt đánh giá", E), ("c_kda", "Ẩn đánh giá", E),
                                            ("c_kdx", "Xóa đánh giá", E)]),
            ("c_tag", "Quản lý tag sản phẩm", [("c_tagg", "Gắn tag cho sản phẩm", E),
                                              ("c_tagd", "Duyệt tag đề xuất", E)]),
            ("c_live", "Quản lý livestream", [("c_lvt", "Tạo phiên live", E), ("c_lvs", "Sửa phiên live", E),
                                             ("c_lvx", "Xóa phiên live", E), ("c_lvtt", "Cập nhật trạng thái live", E),
                                             ("c_lvc", "Phát voucher trong live", E)]),
            ("c_thg", "Quản lý chương trình thưởng", [("c_thgt", "Thiết lập chiến dịch thưởng", E),
                                                     ("c_thgb", "Bật / tắt chiến dịch thưởng", E)]),
            ("c_ai", "Quản lý tạo video sản phẩm", [("c_ait", "Tạo chiến dịch video", E),
                                                               ("c_aikb", "Duyệt kịch bản video", E),
                                                               ("c_aixb", "Xuất bản video sản phẩm", E),
                                                               ("c_aih", "Hủy chiến dịch video", E)]),
            ("c_so", "Giám sát chất lượng tìm kiếm", []),
            ("c_fb", "Xem và xuất báo cáo phản hồi", [("c_fbx", "Xuất báo cáo phản hồi", E)]),
        ]),
}
CFG = ROLES[ROLE]

W = 1540
BX0, BY0, BX1 = 230, 60, 1480
LB, LE, C = 480, 1290, 880
UW, UH = 250, 50
SLOT = 56
FILE_BASE = CFG["file"]
TITLE = f"Phân rã use case {CFG['actor']} – Hệ thống SkinSyntaxVN"
NOTE1 = CFG.get("note1", f"- Các use case của {CFG['actor']} đều <<Include>> Đăng nhập.")
NOTE2 = CFG["note2"]

uc, actors, assoc, gen, rel = {}, {}, [], [], []
GAP_Y = [None]


def U(i, label, x, y, kind="base", w=UW):
    uc[i] = [label, x, y, w, UH, kind]


def block(bx, ex, y0, items):
    y = y0
    for bid, blabel, exts in items:
        if bid == "__gap__":
            GAP_Y[0] = y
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


cust = CFG["items"]
cy_end = block(LB, LE, 160, cust)
BY1 = cy_end + 110
H = BY1 + 60

NO_LOGIN = CFG.get("no_login", False)
if NO_LOGIN:
    actors["kh"] = [CFG["actor"], 110, (160 + cy_end) // 2]
else:
    GAP = GAP_Y[0]
    U("a_login", "Đăng nhập", C, GAP + 6, "key", 210)
    U("a_logout", "Đăng xuất", C, GAP + 106, "key", 210)
    rel.append(("a_logout", "a_login", "extend"))
    actors["kh"] = [CFG["actor"], 110, GAP + 31]
for i, *_ in cust:
    if i == "__gap__":
        continue
    assoc.append(("kh", i, None))
    if not NO_LOGIN:
        rel.append((i, "a_login", "include"))
if not NO_LOGIN:
    assoc.append(("kh", "a_login", None))
NOTE_BOX = (650, cy_end + 5, 560, 80)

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
