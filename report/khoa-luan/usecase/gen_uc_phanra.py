# -*- coding: utf-8 -*-
"""So do use case phan ra theo tac nhan -> .drawio + .svg (bo cuc khong cat mui ten).
Chay: python gen_uc_phanra.py <thu_muc_out> <khachvanglai|khachhang|nhanvien|quantri>"""
import html
import math
import sys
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
        items=[
            ("c_db", "Xem dashboard nhân viên", []),
            ("c_tb", "Xem thông báo", []),
            ("c_dh", "Quản lý đơn hàng", [("c_dhct", "Xem chi tiết đơn hàng", E),
                                         ("c_dhtt", "Cập nhật trạng thái đơn hàng", E)]),
            ("c_in", "In hóa đơn / phiếu giao hàng", []),
            ("c_sp", "Quản lý sản phẩm", [("c_spt", "Thêm sản phẩm", E), ("c_sps", "Sửa sản phẩm", E),
                                         ("c_spx", "Xóa sản phẩm", E), ("c_span", "Ẩn / hiện sản phẩm", E)]),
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
            ("c_kd", "Kiểm duyệt đánh giá", [("c_kdd", "Duyệt đánh giá", E), ("c_kda", "Ẩn đánh giá", E),
                                            ("c_kdx", "Xóa đánh giá", E)]),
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
    "khachhang": dict(
        actor="Khách hàng",
        file="usecase_phan_ra_khach_hang",
        items=[
            ("c_hs", "Quản lý hồ sơ cá nhân", [("c_tt", "Cập nhật thông tin cá nhân", E),
                                      ("c_av", "Tải ảnh đại diện", E),
                                      ("c_hsda", "Cập nhật hồ sơ da / loại da", E),
                                      ("c_mk", "Đổi mật khẩu", E)]),
            ("c_gy", "Xem gợi ý routine cá nhân hóa", [("c_ly", "Xem “Vì sao Syna chọn cho bạn”", E)]),
            ("c_rt", "Xây dựng chu trình dưỡng da", []),
            ("c_yt", "Quản lý sản phẩm yêu thích", [("c_ytt", "Thêm sản phẩm yêu thích", E),
                                           ("c_ytb", "Bỏ sản phẩm yêu thích", E)]),
            ("c_dh", "Đặt hàng và thanh toán", [("c_vc", "Áp dụng voucher", E),
                                      ("c_diem", "Dùng điểm thưởng", E),
                                      ("c_ttol", "Thanh toán trực tuyến", E)]),
            ("c_od", "Quản lý đơn hàng của tôi", [("c_tdd", "Theo dõi trạng thái đơn hàng", E),
                                          ("c_huy", "Hủy đơn hàng", E),
                                          ("c_ml", "Mua lại", E),
                                          ("c_ttl", "Thanh toán lại đơn hàng", E)]),
            ("c_dg", "Đánh giá sản phẩm", []),
            ("c_hd", "Đặt câu hỏi về sản phẩm", []),
            ("c_live", "Tương tác và mua hàng trong livestream", [("c_bl", "Bình luận trong live", E),
                                                         ("c_tim", "Thả cảm xúc", E),
                                                         ("c_lvc", "Săn voucher trong live", E),
                                                         ("c_lgh", "Thêm sản phẩm từ live vào giỏ", E)]),
            ("c_dt", "Điểm danh và tích điểm thưởng", [("c_moc", "Nhận thưởng theo mốc", E),
                                             ("c_ls", "Xem lịch sử điểm thưởng", E),
                                             ("c_vid", "Xem video nhận thưởng", E)]),
            ("c_fb", "Đánh giá tính năng hệ thống", []),
            ("c_nv", "Chat với nhân viên tư vấn", []),
            ("c_ai", "Chat với trợ lý AI Syna", [("c_aidh", "Đặt hàng qua trợ lý AI", E),
                                         ("c_newc", "Tạo cuộc hội thoại mới", E),
                                         ("c_delc", "Xóa cuộc hội thoại", E)]),
        ]),
}


CFG = ROLES[ROLE]
NO_LOGIN = CFG.get("no_login", False)

# ======================= bo cuc =======================
# Moi nhom: use case cha nam giua, use case con chia deu tren / duoi, o giua chua mot lan ngang
# cho <<Include>>. Cac lan <<Include>> gap nhau o truc doc BUS roi vao Dang nhap nen khong cat nhau.
BX0, BY0 = 230, 60
LB, LE = 480, 985
BUS = 1285
W = 1300 if NO_LOGIN else 1775
BX1 = W - 60
UW, UH, KW = 250, 50, 210
SLOT, LANE, PAD = 58, 40, 18
FONT, INK, SKY, HEAD = "Arial, Helvetica, sans-serif", "#000000", "#7FCCEF", "#6CC6EE"
TITLE = f"Phân rã use case {CFG['actor']} – Hệ thống SkinSyntaxVN"

items = CFG["items"]


def height(n):
    return max(SLOT, n * SLOT + (0 if NO_LOGIN or not n else LANE))


# cho ngat gan giua nhat de chen hang Dang nhap
total = sum(height(len(e)) + PAD for _, _, e in items)
acc, cut, best = 0, 0, None
for k, (_, _, e) in enumerate(items):
    acc += height(len(e)) + PAD
    if best is None or abs(acc - total / 2) < best:
        best, cut = abs(acc - total / 2), k + 1

uc, rel_ext, rel_inc, lanes = {}, [], [], []
y, login_y = BY0 + 70, None
for k, (bid, label, exts) in enumerate(items):
    n, h = len(exts), height(len(exts))
    if NO_LOGIN:
        ys, by = [y + SLOT / 2 + i * SLOT for i in range(n)], y + h / 2
    else:
        up = (n + 1) // 2
        by = y + h / 2 if n == 0 else y + up * SLOT + LANE / 2
        ys = [y + SLOT / 2 + i * SLOT + (LANE if i >= up else 0) for i in range(n)]
        lanes.append((bid, by))
    uc[bid] = (label, LB, by, UW)
    for (eid, elabel, typ), ey in zip(exts, ys):
        uc[eid] = (elabel, LE, ey, UW)
        (rel_ext if typ == "extend" else rel_inc).append((eid, bid))
    y += h + PAD
    if not NO_LOGIN and k + 1 == cut:
        login_y = y + 45
        y += 90 + PAD
BY1 = y + 25
actor_y = login_y if login_y else (BY0 + BY1) / 2
if login_y:
    uc["a_login"] = ("Đăng nhập", BUS, login_y, KW)
    uc["a_logout"] = ("Đăng xuất", BUS + 300, login_y, KW)
AX = 110
HAND = (AX + 22, actor_y)


# ======================= hinh hoc =======================
def wrap(t, n):
    out, ln = [], ""
    for wd in t.split():
        if ln and len(ln) + len(wd) + 1 > n:
            out.append(ln)
            ln = wd
        else:
            ln = (ln + " " + wd).strip()
    return out + [ln]


def ext_pts(child, base):
    """Mep trai use case con va diem tren vien use case cha (trai deu, khong dung lan giua)."""
    _, cx, cy, cw = uc[child]
    _, bx, by, _ = uc[base]
    kids = sorted((c for c, b in rel_ext + rel_inc if b == base), key=lambda c: uc[c][2])
    same = [c for c in kids if (uc[c][2] < by) == (cy < by)]
    if NO_LOGIN:
        ang = 22 * (kids.index(child) - (len(kids) - 1) / 2)
    else:
        rank = same.index(child) if cy > by else len(same) - 1 - same.index(child)
        ang = (28 + 20 * rank) * (1 if cy > by else -1)
    a = math.radians(ang)
    return (cx - cw / 2, cy), (bx + UW / 2 * math.cos(a), by + UH / 2 * math.sin(a))


# ======================= SVG =======================
VY, VH = BY0 - 30, BY1 - BY0 + 60
s = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{VH:.0f}" viewBox="0 {VY} {W} {VH:.0f}" font-family="{FONT}">',
     '<defs><marker id="open" viewBox="0 0 12 12" refX="11" refY="6" markerWidth="12" markerHeight="12" orient="auto">'
     f'<path d="M1,1 L11,6 L1,11" fill="none" stroke="{INK}" stroke-width="1.2"/></marker></defs>',
     f'<rect y="{VY}" width="{W}" height="{VH:.0f}" fill="#ffffff"/>',
     f'<rect x="{BX0}" y="{BY0}" width="{BX1-BX0}" height="{BY1-BY0:.0f}" fill="{SKY}" stroke="{INK}" stroke-width="1.5"/>',
     f'<text x="{(BX0+BX1)/2}" y="{BY0+32}" text-anchor="middle" font-size="22" fill="{INK}">{html.escape(TITLE)}</text>']


def line(p, q, dashed=True, arrow=True):
    s.append(f'<line x1="{p[0]:.1f}" y1="{p[1]:.1f}" x2="{q[0]:.1f}" y2="{q[1]:.1f}" stroke="{INK}" stroke-width="1.4"'
             + (' stroke-dasharray="7 5"' if dashed else "") + (' marker-end="url(#open)"' if arrow else "") + "/>")


labels = []
for bid, *_ in items:
    line(HAND, (uc[bid][1] - UW / 2, uc[bid][2]), False, False)
if login_y:
    line(HAND, (BUS - KW / 2, login_y), False, False)
    for bid, by in lanes:
        line((LB + UW / 2, by), (BUS, by), True, False)
        labels.append((LE + UW / 2 + 85, by, "<<Include>>"))
    line((BUS, min(b for _, b in lanes)), (BUS, login_y - UH / 2))
    line((BUS, max(b for _, b in lanes)), (BUS, login_y + UH / 2))
    line((BUS + 300 - KW / 2, login_y), (BUS + KW / 2, login_y))
    labels.append((BUS + 150, login_y - 16, "<<Extend>>"))
for lst, name in ((rel_ext, "<<Extend>>"), (rel_inc, "<<Include>>")):
    for child, base in lst:
        p, q = ext_pts(child, base)
        line(*((p, q) if name == "<<Extend>>" else (q, p)))
        f = 0.38
        labels.append((p[0] + (q[0] - p[0]) * f, p[1] + (q[1] - p[1]) * f, name))
for i, (lb, x, yy, w) in uc.items():
    s.append(f'<ellipse cx="{x}" cy="{yy:.1f}" rx="{w/2}" ry="{UH/2}" fill="{SKY}" stroke="{INK}" stroke-width="1.4"/>')
    ls, fs = wrap(lb, 26), 16
    y0 = yy - (len(ls) - 1) * (fs + 1) / 2 + fs * 0.35
    for k, ln in enumerate(ls):
        s.append(f'<text x="{x}" y="{y0 + k*(fs+1):.1f}" text-anchor="middle" font-size="{fs}" fill="{INK}">{html.escape(ln)}</text>')
for x, yy, t in labels:
    s.append(f'<text x="{x:.1f}" y="{yy+4:.1f}" text-anchor="middle" font-size="13" fill="{INK}" '
             f'stroke="{SKY}" stroke-width="5" paint-order="stroke">{html.escape(t)}</text>')
ay = actor_y + 25
s.append(f'<g stroke="{INK}" stroke-width="1.6" fill="none"><circle cx="{AX}" cy="{ay-66:.1f}" r="13" fill="{HEAD}"/>'
         f'<line x1="{AX}" y1="{ay-53:.1f}" x2="{AX}" y2="{ay:.1f}"/><line x1="{AX-22}" y1="{ay-25:.1f}" x2="{AX+22}" y2="{ay-25:.1f}"/>'
         f'<line x1="{AX}" y1="{ay:.1f}" x2="{AX-18}" y2="{ay+30:.1f}"/><line x1="{AX}" y1="{ay:.1f}" x2="{AX+18}" y2="{ay+30:.1f}"/></g>')
s.append(f'<text x="{AX+24}" y="{ay+52:.1f}" text-anchor="end" font-size="18" fill="{INK}">{html.escape(CFG["actor"])}</text></svg>')
(OUT / f'{CFG["file"]}.svg').write_text("\n".join(s), encoding="utf-8")

# ======================= draw.io =======================


def esc(t):
    return html.escape(t, quote=True)


cells = ['<mxCell id="0"/>', '<mxCell id="1" parent="0"/>',
         f'<mxCell id="sys" value="{esc(TITLE)}" style="rounded=0;whiteSpace=wrap;html=1;verticalAlign=top;fontSize=18;fontFamily=Arial;fillColor={SKY};strokeColor=#000000;" vertex="1" parent="1">'
         f'<mxGeometry x="{BX0}" y="{BY0}" width="{BX1-BX0}" height="{BY1-BY0:.0f}" as="geometry"/></mxCell>']
for i, (lb, x, yy, w) in uc.items():
    cells.append(f'<mxCell id="{i}" value="{esc(lb)}" style="ellipse;whiteSpace=wrap;html=1;fillColor={SKY};strokeColor=#000000;fontSize=14;fontFamily=Arial;" vertex="1" parent="1">'
                 f'<mxGeometry x="{x-w/2:.0f}" y="{yy-UH/2:.0f}" width="{w}" height="{UH}" as="geometry"/></mxCell>')
cells.append(f'<mxCell id="kh" value="{esc(CFG["actor"])}" style="shape=umlActor;align=center;spacingRight=50;verticalLabelPosition=bottom;verticalAlign=top;html=1;outlineConnect=0;fillColor={HEAD};strokeColor=#000000;fontSize=15;fontFamily=Arial;" vertex="1" parent="1">'
             f'<mxGeometry x="{AX-22}" y="{actor_y-40:.0f}" width="44" height="100" as="geometry"/></mxCell>')
for bid, by in lanes:                          # nut giao tren truc BUS
    cells.append(f'<mxCell id="j_{bid}" value="" style="ellipse;fillColor=none;strokeColor=none;" vertex="1" parent="1">'
                 f'<mxGeometry x="{BUS}" y="{by:.0f}" width="1" height="1" as="geometry"/></mxCell>')
n_edge = 0


def edge(a, b, style, value=""):
    global n_edge
    n_edge += 1
    cells.append(f'<mxCell id="e{n_edge}" value="{esc(value)}" style="html=1;rounded=0;strokeColor=#000000;fontSize=12;fontFamily=Arial;labelBackgroundColor={SKY};{style}" '
                 f'edge="1" parent="1" source="{a}" target="{b}"><mxGeometry relative="1" as="geometry"/></mxCell>')


def rel_xy(i, p):
    _, x, yy, w = uc[i]
    return (p[0] - x + w / 2) / w, (p[1] - yy + UH / 2) / UH


DASH = "endArrow=open;endSize=10;dashed=1;"
ASSOC = "endArrow=none;exitX=1;exitY=0.4;exitPerimeter=0;entryX=0;entryY=0.5;"
for bid, *_ in items:
    edge("kh", bid, ASSOC)
if login_y:
    edge("kh", "a_login", ASSOC)
    for bid, _ in lanes:
        edge(bid, f"j_{bid}", "endArrow=none;dashed=1;exitX=1;exitY=0.5;", "<<Include>>")
    top, bot = min(lanes, key=lambda t: t[1])[0], max(lanes, key=lambda t: t[1])[0]
    edge(f"j_{top}", "a_login", DASH + "entryX=0.5;entryY=0;")
    edge(f"j_{bot}", "a_login", DASH + "entryX=0.5;entryY=1;")
    edge("a_logout", "a_login", DASH, "<<Extend>>")
for lst, name in ((rel_ext, "<<Extend>>"), (rel_inc, "<<Include>>")):
    for child, base in lst:
        rx, ry = rel_xy(base, ext_pts(child, base)[1])
        if name == "<<Extend>>":
            edge(child, base, DASH + f"exitX=0;exitY=0.5;entryX={rx:.3f};entryY={ry:.3f};entryPerimeter=0;", name)
        else:
            edge(base, child, DASH + f"entryX=0;entryY=0.5;exitX={rx:.3f};exitY={ry:.3f};exitPerimeter=0;", name)
(OUT / f'{CFG["file"]}.drawio').write_text(
    f'<mxfile host="app.diagrams.net"><diagram name="Phân rã {CFG["actor"]}" id="uc"><mxGraphModel dx="1600" dy="1000" grid="1" gridSize="10" page="1" pageWidth="{W}" pageHeight="{BY1+60:.0f}" math="0" shadow="0"><root>'
    + "".join(cells) + "</root></mxGraphModel></diagram></mxfile>", encoding="utf-8")
print(CFG["file"], "UC:", len(uc), f"{W}x{VH:.0f}")
