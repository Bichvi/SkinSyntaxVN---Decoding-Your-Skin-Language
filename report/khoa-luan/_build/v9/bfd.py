"""So do chuc nang theo doi tuong su dung: svg + drawio."""
import os
from xml.sax.saxutils import escape
OUT = os.path.dirname(os.path.abspath(__file__))
H = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan\HinhVe_BanGiao\06_SoDo_LyThuyet_KienTruc"
DATA = [("Khách vãng lai", ["Đăng ký, đăng nhập", "Khảo sát da", "Tìm kiếm, xem sản phẩm", "Xem Flash Sale", "Quản lý giỏ hàng", "Quét nhãn thành phần", "Chat với Syna", "Xem livestream", "Xem hệ thống cửa hàng"]),
        ("Khách hàng", ["Quản lý hồ sơ cá nhân", "Gợi ý routine cá nhân hóa", "Xây dựng chu trình dưỡng da", "Sản phẩm yêu thích", "Đặt hàng, thanh toán", "Quản lý đơn hàng", "Đánh giá, hỏi đáp", "Mua hàng trong livestream", "Điểm danh, tích điểm", "Chat với nhân viên"]),
        ("Nhân viên", ["Dashboard, thông báo", "Quản lý đơn hàng", "In hóa đơn, phiếu giao", "Quản lý sản phẩm", "Phản hồi đánh giá", "Trả lời hỏi đáp", "Chat khách hàng", "Sản phẩm trong livestream"]),
        ("Quản trị viên", ["Dashboard, báo cáo", "Quản lý người dùng", "Quản lý danh mục", "Quản lý voucher", "Quản lý Flash Sale", "Kiểm duyệt đánh giá", "Quản lý livestream", "Chương trình thưởng", "Tạo video sản phẩm", "Giám sát tìm kiếm", "Báo cáo phản hồi"])]
W, BW, BH, GX, X0, Y0 = 1000, 200, 34, 40, 30, 150
svg, dr, n = [], [], [1]


def rect(x, y, w, h, t, fill, fs, bold=False):
    svg.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{fill}" stroke="#333" stroke-width="1.3"/><text x="{x + w / 2}" y="{y + h / 2 + fs * .36}" font-size="{fs}" text-anchor="middle"{" font-weight=" + chr(34) + "bold" + chr(34) if bold else ""}>{escape(t)}</text>')
    n[0] += 1
    dr.append(f'<mxCell id="c{n[0]}" value="{escape(t)}" style="rounded=0;whiteSpace=wrap;html=1;fillColor={fill};strokeColor=#333333;fontSize={fs};{"fontStyle=1;" if bold else ""}" vertex="1" parent="1"><mxGeometry x="{x}" y="{y}" width="{w}" height="{h}" as="geometry"/></mxCell>')


def line(pts):
    svg.append(f'<polyline points="{" ".join(f"{x},{y}" for x, y in pts)}" fill="none" stroke="#333" stroke-width="1.3"/>')
    n[0] += 1
    a, b, mid = pts[0], pts[-1], pts[1:-1]
    P = "".join(f'<mxPoint x="{x}" y="{y}"/>' for x, y in mid)
    dr.append(f'<mxCell id="c{n[0]}" style="endArrow=none;html=1;rounded=0;strokeColor=#333333;" edge="1" parent="1"><mxGeometry relative="1" as="geometry"><mxPoint x="{a[0]}" y="{a[1]}" as="sourcePoint"/><mxPoint x="{b[0]}" y="{b[1]}" as="targetPoint"/><Array as="points">{P}</Array></mxGeometry></mxCell>')


rect(W / 2 - 140, 15, 280, 42, "Website SkinSyntaxVN", "#FFFFFF", 17, True)
mx = 0
line([(W / 2, 57), (W / 2, 76)])
xs = [X0 + i * (BW + GX) + BW / 2 for i in range(4)]
line([(xs[0], 76), (xs[-1], 76)])
for i, (a, L) in enumerate(DATA):
    x = X0 + i * (BW + GX)
    line([(x + BW / 2, 76), (x + BW / 2, 92)])
    rect(x, 92, BW, 38, a, "#FFFFFF", 15, True)
    y = Y0
    for t in L:
        rect(x + 22, y, BW - 22, BH, t, "#FFFFFF", 13)
        line([(x + 9, y + BH / 2), (x + 22, y + BH / 2)])
        last = y + BH / 2
        y += BH + 9
    line([(x + 9, 130), (x + 9, last)])
    mx = max(mx, y)
hgt = mx + 34
note = "Khách hàng kế thừa chức năng của khách vãng lai. Quản trị viên kế thừa chức năng của nhân viên."
svg.append(f'<text x="{X0}" y="{mx + 18}" font-size="13" font-style="italic">{note}</text>')
dr.append(f'<mxCell id="cn" value="{note}" style="text;html=1;fontStyle=2;fontSize=13;" vertex="1" parent="1"><mxGeometry x="{X0}" y="{mx + 4}" width="800" height="22" as="geometry"/></mxCell>')
open(OUT + "/bfd/bfd.svg", "w", encoding="utf-8").write(f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{hgt}" font-family="Arial"><rect width="100%" height="100%" fill="white"/>{"".join(svg)}</svg>')
open(H + "/Hinh_1.1_So_do_chuc_nang_theo_doi_tuong.drawio", "w", encoding="utf-8").write(f'<mxfile host="app.diagrams.net"><diagram name="Chuc nang" id="bfd"><mxGraphModel page="1" pageWidth="{W}" pageHeight="{hgt}"><root><mxCell id="0"/><mxCell id="1" parent="0"/>{"".join(dr)}</root></mxGraphModel></diagram></mxfile>')
