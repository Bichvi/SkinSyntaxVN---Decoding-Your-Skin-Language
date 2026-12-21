# -*- coding: utf-8 -*-
"""Sơ đồ ERD (mục 3.9) dạng crow's foot, chữ to, tông xanh dương, xếp tay để ít đường cắt nhau.
Tên collection và tên trường lấy đúng MongoDB (schema_mongo.json). Ra SVG, PNG (Chrome headless) và .drawio.
Chạy: python gen_erd_3_9.py"""
import json
import os
from xml.sax.saxutils import escape

from PIL import ImageFont

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, "..", "10_SoDo_Domain_CSDL", "ERD")
os.makedirs(OUT, exist_ok=True)
SC = json.load(open(os.path.join(HERE, "schema_mongo.json"), encoding="utf-8"))

FS, HFS, RH, HH = 19, 21, 29, 42          # cỡ chữ thuộc tính, cỡ chữ tên bảng, cao dòng, cao đầu bảng
W, GX, GY, M = 320, 96, 84, 24            # rộng bảng, khe ngang, khe dọc, lề
BLUE, DARK, LINE, PKBG = "#1F5FAD", "#0E2F5C", "#163E73", "#E8F0FB"
FONT = ImageFont.truetype("arial.ttf", FS)
FONTB = ImageFont.truetype("arialbd.ttf", HFS)

# bảng: danh sách (khóa, tên trường); khóa PK/FK/""
T = {
    "chat_conversations": "PK:_id FK:user_email title messages updated_at",
    "nguoidung": "PK:id ho_ten email mat_khau vai_tro ngay_tao",
    "vai_tro": "PK:ma_vai_tro ten_vai_tro mo_ta",
    "nhan_vien": "PK:ma_nv FK:ma_vai_tro ho_ten email so_dien_thoai trang_thai",
    "phien_live": "PK:ma_phong FK:publisher_staff_id FK:ma_san_pham_ghim tieu_de danh_sach_deal trang_thai",
    "danh_muc": "PK:ma_danh_muc FK:parent_id ten_danh_muc level trang_thai",
    "skin_profiles": "PK:profile_id FK:owner_ma_kh display_name profile_type base_profile current_state",
    "khach_hang": "PK:ma_kh FK:email ho_ten so_dien_thoai gioi_tinh nam_sinh dia_chi diemtl loaikh van_de_da muc_do_nhay_cam "
                  "muc_tieu_cham_soc thanh_phan_tranh ngan_sach so_buoc_skincare tinh_trang_dac_biet privacy_consent "
                  "recommendation_consent terms_agree created_at updated_at",
    "hoi_dap_san_pham": "PK:ma_hoi_dap FK:ma_khach_hang FK:ma_san_pham cau_hoi tra_loi trang_thai",
    "danh_gia_san_pham": "PK:ma_danh_gia FK:ma_khach_hang FK:ma_san_pham FK:ma_chi_tiet_hoa_don so_sao noi_dung trang_thai",
    "san_pham": "PK:ma_san_pham FK:ma_danh_muc FK:ma_thuong_hieu FK:ma_loai_da FK:ma_xuat_xu FK:ma_noi_san_xuat ten_san_pham "
                "gia_ban gia_thi_truong phan_tram_giam dung_tich thanh_phan mo_ta hdsd link_hinh_anh so_luong_ton_kho "
                "so_luong_da_ban diem_danh_gia so_luong_danh_gia luot_xem trang_thai ngay_tao",
    "thuong_hieu": "PK:ma_thuong_hieu ten_thuong_hieu",
    "loai_da": "PK:ma_loai_da ten_loai_da",
    "xuat_xu": "PK:ma_xuat_xu ten_xuat_xu",
    "noi_san_xuat": "PK:ma_nsx ten_nsx",
    "customer_carts": "PK:_id FK:ma_kh items revision updated_at",
    "hoa_don": "PK:ma_hoa_don FK:ma_kh FK:ma_voucher ten_nguoi_nhan sdt_nguoi_nhan dia_chi_giao_hang tong_tien hinh_thuc_thanh_toan trang_thai ngay_dat",
    "chi_tiet_hoa_don": "PK:id FK:ma_hoa_don FK:ma_san_pham so_luong don_gia",
    "reward_xu_ledger": "PK:source_key FK:ma_kh source amount_xu date_vn",
    "customer_vouchers": "PK:entitlement_id FK:customer_id FK:voucher_id FK:watch_session_id status claimed_at",
    "voucher": "PK:ma_voucher ma_code loai_giam gia_tri_giam gia_tri_don_toi_thieu ngay_ket_thuc trang_thai",
    "ai_video_watch_sessions": "PK:watch_session_id FK:video_id FK:campaign_id watched_seconds is_eligible is_rewarded",
    "ai_product_videos": "PK:publish_key FK:campaign_id FK:primary_product_id title is_published published_at",
    "inventory_batches": "PK:_id FK:product_id batch_code expires_on available_quantity status",
    "ai_video_reward_campaigns": "PK:campaign_id FK:video_id discount_type discount_value total_quota is_active",
    "ai_idol_campaigns": "PK:_id name product_ids platforms status scheduled_at",
}
ROWS = {}
for name, spec in T.items():
    assert name in SC, name
    rows = []
    for tok in spec.split():
        k, f = tok.split(":") if ":" in tok else ("", tok)
        assert f in SC[name]["fields"], (name, f)
        rows.append((k, f))
    ROWS[name] = rows

# lưới 6 cột x 5 hàng; ô = (cột, hàng); bảng "ngăn xếp" chia đôi một ô; khach_hang và san_pham trải 2 hàng
GRID = {
    "chat_conversations": (0, 0), "nguoidung": (1, 0), "vai_tro": (2, 0), "nhan_vien": (3, 0), "phien_live": (4, 0), "danh_muc": (5, 0),
    "skin_profiles": (0, 1), "khach_hang": (1, 1), "hoi_dap_san_pham": (2, 1), "danh_gia_san_pham": (3, 1), "san_pham": (4, 1),
    "thuong_hieu": (5, 1), "loai_da": (5, 1),
    "customer_carts": (0, 2), "hoa_don": (2, 2), "chi_tiet_hoa_don": (3, 2), "xuat_xu": (5, 2), "noi_san_xuat": (5, 2),
    "reward_xu_ledger": (0, 3), "customer_vouchers": (1, 3), "voucher": (2, 3), "ai_video_watch_sessions": (3, 3),
    "ai_product_videos": (4, 3), "inventory_batches": (5, 3),
    "ai_video_reward_campaigns": (3, 4), "ai_idol_campaigns": (5, 4),
}
SPAN = {"khach_hang", "san_pham"}
STACK = {"thuong_hieu": 0, "loai_da": 1, "xuat_xu": 0, "noi_san_xuat": 1}
SGAP = 34


def bh(n):
    return HH + RH * len(ROWS[n]) + 10


rowh = [0] * 5
for n, (c, r) in GRID.items():
    if n in SPAN:
        continue
    h = bh(n) if n not in STACK else 2 * max(bh(x) for x in STACK if GRID[x] == (c, r)) + SGAP
    rowh[r] = max(rowh[r], h)
span_need = max(bh(n) for n in SPAN)
if rowh[1] + GY + rowh[2] < span_need:
    rowh[2] = span_need - rowh[1] - GY
X = [M + i * (W + GX) for i in range(6)]
Y = [M]
for r in range(4):
    Y.append(Y[-1] + rowh[r] + GY)
B = {}
for n, (c, r) in GRID.items():
    if n in SPAN:
        h = rowh[1] + GY + rowh[2]
        B[n] = (X[c], Y[r], W, h)
    elif n in STACK:
        sh = max(bh(x) for x in STACK if GRID[x] == (c, r))
        top = Y[r] + (rowh[r] - (2 * sh + SGAP)) / 2
        B[n] = (X[c], top + STACK[n] * (sh + SGAP), W, bh(n))
    else:
        B[n] = (X[c], Y[r], W, bh(n))
WIDTH = X[5] + W + M + 30
HEIGHT = max(y + h for x, y, w, h in B.values()) + M

for n, rows in ROWS.items():
    for k, f in rows:
        assert FONT.getlength(f) + 58 < W, (n, f)
    assert FONTB.getlength(n) + 16 < W, n


def L(n): return B[n][0]
def R(n): return B[n][0] + B[n][2]
def T_(n): return B[n][1]
def Bo(n): return B[n][1] + B[n][3]
def CX(n): return B[n][0] + B[n][2] / 2
def CY(n): return B[n][1] + B[n][3] / 2


def gap(r):            # tung độ giữa khe dưới hàng r
    return Y[r] + rowh[r] + GY / 2


def hline(a, b, y=None):
    """đường ngang thẳng nối a (con) với b (cha) tại tung độ y"""
    y = y if y is not None else (max(T_(a), T_(b)) + min(Bo(a), Bo(b))) / 2
    if L(a) > R(b):
        return [(L(a), y), (R(b), y)]
    return [(R(a), y), (L(b), y)]


def vline(a, b, x=None):
    x = x if x is not None else CX(a)
    if T_(a) > Bo(b):
        return [(x, T_(a)), (x, Bo(b))]
    return [(x, Bo(a)), (x, T_(b))]


# (con, cha, bội số phía con, bội số phía cha, các điểm từ con tới cha)
E = [
    ("chat_conversations", "nguoidung", "0..*", "1", hline("chat_conversations", "nguoidung")),
    ("khach_hang", "nguoidung", "0..1", "1", vline("khach_hang", "nguoidung")),
    ("nhan_vien", "vai_tro", "0..*", "1", hline("nhan_vien", "vai_tro")),
    ("phien_live", "nhan_vien", "0..*", "1", hline("phien_live", "nhan_vien")),
    ("phien_live", "san_pham", "0..*", "0..1", vline("phien_live", "san_pham")),
    ("san_pham", "danh_muc", "0..*", "1", [(R("san_pham") - 46, T_("san_pham")), (R("san_pham") - 46, gap(0)),
                                           (L("danh_muc") + 60, gap(0)), (L("danh_muc") + 60, Bo("danh_muc"))]),
    ("danh_muc", "danh_muc", "0..*", "0..1", [(R("danh_muc"), T_("danh_muc") + 62), (R("danh_muc") + 34, T_("danh_muc") + 62),
                                              (R("danh_muc") + 34, Bo("danh_muc") - 40), (R("danh_muc"), Bo("danh_muc") - 40)]),
    ("san_pham", "thuong_hieu", "0..*", "1", hline("san_pham", "thuong_hieu", CY("thuong_hieu"))),
    ("san_pham", "loai_da", "0..*", "1", hline("san_pham", "loai_da", CY("loai_da"))),
    ("san_pham", "xuat_xu", "0..*", "1", hline("san_pham", "xuat_xu", CY("xuat_xu"))),
    ("san_pham", "noi_san_xuat", "0..*", "1", hline("san_pham", "noi_san_xuat", CY("noi_san_xuat"))),
    ("skin_profiles", "khach_hang", "0..*", "1", hline("skin_profiles", "khach_hang", CY("skin_profiles"))),
    ("customer_carts", "khach_hang", "0..1", "1", hline("customer_carts", "khach_hang", CY("customer_carts"))),
    ("hoi_dap_san_pham", "khach_hang", "0..*", "1", hline("hoi_dap_san_pham", "khach_hang", CY("hoi_dap_san_pham"))),
    ("hoi_dap_san_pham", "san_pham", "0..*", "1", [(CX("hoi_dap_san_pham"), T_("hoi_dap_san_pham")), (CX("hoi_dap_san_pham"), gap(0)),
                                                   (L("san_pham") + 46, gap(0)), (L("san_pham") + 46, T_("san_pham"))]),
    ("danh_gia_san_pham", "san_pham", "0..*", "1", hline("danh_gia_san_pham", "san_pham", CY("danh_gia_san_pham"))),
    ("danh_gia_san_pham", "khach_hang", "0..*", "1", [(L("danh_gia_san_pham") + 60, Bo("danh_gia_san_pham")),
                                                      (L("danh_gia_san_pham") + 60, gap(1)), (R("khach_hang"), gap(1))]),
    ("danh_gia_san_pham", "chi_tiet_hoa_don", "0..1", "1", vline("danh_gia_san_pham", "chi_tiet_hoa_don", CX("danh_gia_san_pham") + 50)),
    ("hoa_don", "khach_hang", "0..*", "1", hline("hoa_don", "khach_hang", T_("hoa_don") + 70)),
    ("chi_tiet_hoa_don", "hoa_don", "1..*", "1", hline("chi_tiet_hoa_don", "hoa_don", CY("chi_tiet_hoa_don"))),
    ("chi_tiet_hoa_don", "san_pham", "0..*", "1", hline("chi_tiet_hoa_don", "san_pham", CY("chi_tiet_hoa_don"))),
    ("hoa_don", "voucher", "0..*", "0..1", vline("hoa_don", "voucher")),
    ("customer_vouchers", "voucher", "0..*", "1", hline("customer_vouchers", "voucher")),
    ("customer_vouchers", "khach_hang", "0..*", "1", vline("customer_vouchers", "khach_hang")),
    ("customer_vouchers", "ai_video_watch_sessions", "0..1", "1", [(CX("customer_vouchers"), Bo("customer_vouchers")),
                                                                   (CX("customer_vouchers"), gap(3)), (L("ai_video_watch_sessions") + 60, gap(3)),
                                                                   (L("ai_video_watch_sessions") + 60, Bo("ai_video_watch_sessions"))]),
    ("reward_xu_ledger", "khach_hang", "0..*", "1", [(R("reward_xu_ledger"), T_("reward_xu_ledger") + 60),
                                                     (R("reward_xu_ledger") + GX / 2, T_("reward_xu_ledger") + 60),
                                                     (R("reward_xu_ledger") + GX / 2, Bo("khach_hang") - 44), (L("khach_hang"), Bo("khach_hang") - 44)]),
    ("ai_video_watch_sessions", "ai_product_videos", "0..*", "1", hline("ai_video_watch_sessions", "ai_product_videos")),
    ("ai_video_watch_sessions", "ai_video_reward_campaigns", "0..*", "0..1",
     vline("ai_video_watch_sessions", "ai_video_reward_campaigns", CX("ai_video_watch_sessions") + 50)),
    ("ai_video_reward_campaigns", "ai_product_videos", "0..*", "1", [(R("ai_video_reward_campaigns"), CY("ai_video_reward_campaigns")),
                                                                     (L("ai_product_videos") + 60, CY("ai_video_reward_campaigns")),
                                                                     (L("ai_product_videos") + 60, Bo("ai_product_videos"))]),
    ("ai_product_videos", "ai_idol_campaigns", "0..*", "1", [(R("ai_product_videos") - 60, Bo("ai_product_videos")),
                                                             (R("ai_product_videos") - 60, CY("ai_idol_campaigns")),
                                                             (L("ai_idol_campaigns"), CY("ai_idol_campaigns"))]),
    ("ai_product_videos", "san_pham", "0..*", "1", vline("ai_product_videos", "san_pham")),
    ("inventory_batches", "san_pham", "0..*", "1", [(L("inventory_batches") + 60, T_("inventory_batches")), (L("inventory_batches") + 60, gap(2)),
                                                    (R("san_pham") - 60, gap(2)), (R("san_pham") - 60, Bo("san_pham"))]),
]


def marker(p, q, card):
    """ký hiệu crow's foot tại đầu p, đoạn đầu tiên đi từ p tới q"""
    (x, y), (qx, qy) = p, q
    d = ((qx - x) ** 2 + (qy - y) ** 2) ** 0.5
    ux, uy = (qx - x) / d, (qy - y) / d
    nx, ny = -uy, ux
    s = []
    sw = 'stroke="%s" stroke-width="2.2" fill="none"' % LINE

    def bar(t):
        cx, cy = x + ux * t, y + uy * t
        s.append('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" %s/>' % (cx + nx * 10, cy + ny * 10, cx - nx * 10, cy - ny * 10, sw))

    def circ(t):
        s.append('<circle cx="%.1f" cy="%.1f" r="6.5" stroke="%s" stroke-width="2.2" fill="#fff"/>' % (x + ux * t, y + uy * t, LINE))

    def crow():
        bx, by = x + ux * 18, y + uy * 18
        for k in (-1, 0, 1):
            s.append('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" %s/>' % (bx, by, x + nx * 11 * k, y + ny * 11 * k, sw))

    if card == "1":
        bar(10); bar(18)
    elif card == "0..1":
        bar(10); circ(26)
    elif card == "0..*":
        crow(); circ(27)
    elif card == "1..*":
        crow(); bar(24)
    return s


def svg():
    o = ['<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" font-family="Arial, Helvetica, sans-serif">'
         % (WIDTH, HEIGHT, WIDTH, HEIGHT), '<rect width="100%" height="100%" fill="#fff"/>']
    for a, b, ca, cb, pts in E:
        o.append('<polyline points="%s" stroke="%s" stroke-width="2.2" fill="none" stroke-linejoin="round"/>'
                 % (" ".join("%.1f,%.1f" % p for p in pts), LINE))
        o += marker(pts[0], pts[1], ca) + marker(pts[-1], pts[-2], cb)
    for n, (x, y, w, h) in B.items():
        o.append('<rect x="%.1f" y="%.1f" width="%d" height="%.1f" rx="5" fill="#fff" stroke="%s" stroke-width="2.4"/>' % (x, y, w, h, BLUE))
        o.append('<path d="M%.1f %.1f h%d v%d h-%d z" fill="%s"/>' % (x + 1.2, y + 1.2, w - 2.4, HH - 1.2, w - 2.4, BLUE))
        o.append('<rect x="%.1f" y="%.1f" width="%d" height="8" fill="%s"/>' % (x + 1.2, y + 1.2, w - 2.4, BLUE))
        o.append('<text x="%.1f" y="%.1f" font-size="%d" font-weight="bold" fill="#fff" text-anchor="middle">%s</text>'
                 % (x + w / 2, y + HH / 2 + HFS * 0.36, HFS, escape(n)))
        for i, (k, f) in enumerate(ROWS[n]):
            ry = y + HH + 5 + i * RH
            if k == "PK":
                o.append('<rect x="%.1f" y="%.1f" width="%d" height="%d" fill="%s"/>' % (x + 1.2, ry, w - 2.4, RH, PKBG))
            ty = ry + RH / 2 + FS * 0.36
            if k:
                o.append('<text x="%.1f" y="%.1f" font-size="%d" font-weight="bold" fill="%s">%s</text>' % (x + 10, ty, FS - 3, BLUE, k))
            deco = ' text-decoration="underline" font-weight="bold"' if k == "PK" else (' font-style="italic"' if k == "FK" else "")
            o.append('<text x="%.1f" y="%.1f" font-size="%d" fill="%s"%s>%s</text>' % (x + 50, ty, FS, DARK, deco, escape(f)))
        o.append('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="1"/>' % (x + 44, y + HH, x + 44, y + h - 4, "#B9CDEB"))
    o.append("</svg>")
    return "\n".join(o)


def drawio():
    cells, nid = [], [2]

    def new():
        nid[0] += 1
        return "e%d" % nid[0]
    ids = {}
    for n, (x, y, w, h) in B.items():
        rows = "".join(
            '<tr><td style="color:%s;font-weight:bold;font-size:%dpx;width:34px">%s</td><td style="%s">%s</td></tr>'
            % (BLUE, FS - 3, k, "text-decoration:underline;font-weight:bold" if k == "PK" else ("font-style:italic" if k == "FK" else ""), f)
            for k, f in ROWS[n])
        html = ('<div style="background:%s;color:#fff;font-weight:bold;font-size:%dpx;padding:9px 0;text-align:center">%s</div>'
                '<table style="font-size:%dpx;color:%s;margin:4px 8px;border-collapse:collapse;line-height:%dpx">%s</table>'
                % (BLUE, HFS, n, FS, DARK, RH, rows))
        ids[n] = new()
        cells.append('<mxCell id="%s" value="%s" style="rounded=1;arcSize=2;whiteSpace=wrap;html=1;verticalAlign=top;align=left;overflow=fill;'
                     'fillColor=#ffffff;strokeColor=%s;strokeWidth=2;fontFamily=Arial;" vertex="1" parent="1">'
                     '<mxGeometry x="%.0f" y="%.0f" width="%d" height="%.0f" as="geometry"/></mxCell>'
                     % (ids[n], escape(html, {'"': "&quot;"}), BLUE, x, y, w, h))
    arrow = {"1": "ERmandOne", "0..1": "ERzeroToOne", "0..*": "ERzeroToMany", "1..*": "ERoneToMany"}
    for a, b, ca, cb, pts in E:
        (sx, sy), (tx, ty) = pts[0], pts[-1]
        wp = "".join('<mxPoint x="%.0f" y="%.0f"/>' % p for p in pts[1:-1])
        cells.append('<mxCell id="%s" style="endArrow=%s;startArrow=%s;endFill=0;startFill=0;html=1;rounded=0;strokeColor=%s;strokeWidth=2;'
                     'endSize=14;startSize=14;" edge="1" parent="1"><mxGeometry relative="1" as="geometry">'
                     '<mxPoint x="%.0f" y="%.0f" as="sourcePoint"/><mxPoint x="%.0f" y="%.0f" as="targetPoint"/>'
                     '<Array as="points">%s</Array></mxGeometry></mxCell>' % (new(), arrow[cb], arrow[ca], LINE, sx, sy, tx, ty, wp))
    return ('<mxfile><diagram name="ERD"><mxGraphModel dx="0" dy="0" grid="0" page="0"><root><mxCell id="0"/><mxCell id="1" parent="0"/>'
            + "".join(cells) + "</root></mxGraphModel></diagram></mxfile>")


if __name__ == "__main__":
    base = os.path.join(OUT, "SoDo_ERD_TongThe")
    open(base + ".svg", "w", encoding="utf-8").write(svg())
    open(base + ".drawio", "w", encoding="utf-8").write(drawio())
    import svg2png
    svg2png.convert(base + ".svg", base + ".png", 3)
    print(base, WIDTH, HEIGHT, len(B), "bảng", len(E), "quan hệ")
