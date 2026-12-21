# -*- coding: utf-8 -*-
"""Sinh 2 phuong an so do muc kien truc cho tinh nang quet nhan thanh phan (chup bang thanh phan trong chat Syna):
  A. So do kien truc phan tang (4 tang + dich vu ngoai)
  B. So do tuan tu muc kien truc (lifeline la thanh phan that, chi luong chinh va luong thay the, khong ngoai le)
Dau ra: HinhVe_BanGiao/06_SoDo_LyThuyet_KienTruc/QuetNhan_LuaChon/*.svg + *.png (PNG ve bang Edge headless).
Chay: python gen_quet_nhan_kien_truc.py
"""
import html
import os
import subprocess
import sys

sys.stdout.reconfigure(encoding="utf-8")
S = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(os.path.dirname(S), "06_SoDo_LyThuyet_KienTruc", "QuetNhan_LuaChon")
os.makedirs(OUT, exist_ok=True)
FONT = "Arial, Helvetica, sans-serif"
BLUE = "#87CEEB"
EDGE = [r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe",
        r"C:\Program Files\Google\Chrome\Application\chrome.exe"]


def esc(s):
    return html.escape(str(s), quote=True)


def text(x, y, s, size=14, anchor="middle", weight="normal", italic=False, bg=False, fill="#000"):
    """Nhieu dong ngan cach bang \\n; y la dong dau."""
    lines = str(s).split("\n")
    out = []
    lh = size * 1.25
    if bg:
        w = max(len(l) for l in lines) * size * 0.52 + 8
        h = lh * len(lines) + 2
        x0 = x - w / 2 if anchor == "middle" else (x - 4 if anchor == "start" else x - w + 4)
        out.append(f'<rect x="{x0:.1f}" y="{y - size - 1:.1f}" width="{w:.1f}" height="{h:.1f}" fill="#fff"/>')
    style = ' font-style="italic"' if italic else ""
    for i, line in enumerate(lines):
        out.append(f'<text x="{x:.1f}" y="{y + i * lh:.1f}" font-family="{FONT}" font-size="{size}" '
                   f'text-anchor="{anchor}" font-weight="{weight}" fill="{fill}"{style}>{esc(line)}</text>')
    return "".join(out)


def svg_doc(w, h, body):
    defs = ('<defs>'
            '<marker id="fill" viewBox="0 0 10 10" refX="10" refY="5" markerWidth="9" markerHeight="9" orient="auto-start-reverse">'
            '<path d="M0,0 L10,5 L0,10 z" fill="#000"/></marker>'
            '<marker id="open" viewBox="0 0 10 10" refX="10" refY="5" markerWidth="9" markerHeight="9" orient="auto-start-reverse">'
            '<path d="M0,0 L10,5 L0,10" fill="none" stroke="#000" stroke-width="1.2"/></marker>'
            '</defs>')
    return (f'<svg xmlns="http://www.w3.org/2000/svg" width="{w}" height="{h}" viewBox="0 0 {w} {h}">'
            f'<rect width="100%" height="100%" fill="#fff"/>{defs}{body}</svg>')


def render_png(svg_path, w, h):
    exe = next((p for p in EDGE if os.path.exists(p)), None)
    if not exe:
        print("Khong tim thay Edge/Chrome, bo qua PNG")
        return
    png = svg_path[:-4] + ".png"
    page = svg_path[:-4] + "_tmp.html"
    with open(page, "w", encoding="utf-8") as f:
        f.write(f'<html><body style="margin:0;background:#fff"><img src="{os.path.basename(svg_path)}" '
                f'width="{w}" height="{h}" style="display:block"></body></html>')
    subprocess.run([exe, "--headless=new", "--disable-gpu", "--hide-scrollbars", f"--screenshot={png}",
                    f"--window-size={w},{h}", "--force-device-scale-factor=2", "file:///" + page.replace("\\", "/")],
                   check=False, capture_output=True, timeout=60)
    os.remove(page)
    print("PNG:", png, os.path.exists(png))


# =====================================================================================================
# A. KIEN TRUC PHAN TANG
# =====================================================================================================

def group(x, y, w, h, title, tx=10):
    return (f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="none" stroke="#555" stroke-width="1.3" stroke-dasharray="7,5"/>'
            + text(x + tx, y + 20, title, 15, "start", "bold", bg=True))


def box(x, y, w, h, label, size=13.5, fill="#fff"):
    lines = label.split("\n")
    ty = y + h / 2 - (len(lines) - 1) * size * 1.25 / 2 + size * 0.36
    return (f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{fill}" stroke="#000" stroke-width="1.4"/>'
            + text(x + w / 2, ty, label, size))


def cylinder(x, y, w, h, label):
    ry = 12
    return (f'<path d="M{x},{y + ry} L{x},{y + h - ry} A{w / 2},{ry} 0 0 0 {x + w},{y + h - ry} L{x + w},{y + ry}" '
            f'fill="#fff" stroke="#000" stroke-width="1.4"/>'
            f'<ellipse cx="{x + w / 2}" cy="{y + ry}" rx="{w / 2}" ry="{ry}" fill="#fff" stroke="#000" stroke-width="1.4"/>'
            + text(x + w / 2, y + h / 2 + 10, label, 14))


def doc(x, y, w, h, label):
    return (f'<path d="M{x},{y} L{x + w - 12},{y} L{x + w},{y + 12} L{x + w},{y + h} L{x},{y + h} z" fill="#fff" stroke="#000" stroke-width="1.3"/>'
            f'<path d="M{x + w - 12},{y} L{x + w - 12},{y + 12} L{x + w},{y + 12}" fill="none" stroke="#000" stroke-width="1.1"/>'
            + text(x + w / 2, y + h / 2 + 5, label, 13))


def arrow(points, dashed=False, head="fill"):
    d = " ".join(f"{'M' if i == 0 else 'L'}{x},{y}" for i, (x, y) in enumerate(points))
    dash = ' stroke-dasharray="6,4"' if dashed else ""
    return f'<path d="{d}" fill="none" stroke="#000" stroke-width="1.4"{dash} marker-end="url(#{head})"/>'


def layered():
    W, H = 1300, 990
    b = []
    # Tang trinh bay + dich vu ngoai
    b.append(group(20, 20, 740, 135, "Tầng trình bày (trình duyệt)"))
    b.append(box(150, 55, 450, 78, "Widget chat Syna (ai-chat-label-scan.js)\nnén ảnh, hiển thị thẻ phân tích,\nsửa danh sách thành phần, thêm vào giỏ", 13))
    b.append(group(790, 20, 490, 135, "Dịch vụ AI bên ngoài"))
    b.append(box(810, 60, 215, 70, "Groq Vision\n(qwen/qwen3.8-27b)"))
    b.append(box(1050, 60, 215, 70, "Google Gemini\n(dự phòng)"))
    # Tang ung dung PHP
    b.append(group(20, 185, 740, 150, "Tầng ứng dụng (PHP Backend, BFF)"))
    b.append(box(40, 230, 215, 78, "LabelScanController\nkiểm tra CSRF, MIME,\ndung lượng, số lượt", 13))
    b.append(box(275, 230, 215, 78, "SearchRecommendClient\ngọi dịch vụ AI nội bộ", 13))
    b.append(box(510, 230, 230, 78, "LabelScanPresenter\ngắn tên, giá, ảnh\nsản phẩm vào kết quả", 13))
    # Tang dich vu AI
    b.append(group(130, 365, 1150, 300, "Tầng dịch vụ AI (Flask, label_service)"))
    b.append(box(470, 395, 470, 50, "routes.py: POST /api/label/analyze\n(xác thực token nội bộ, giới hạn tần suất)", 13))
    row1 = [("① Vision Reader\n(vision.py)", 165), ("② Ingredient Parser\n(parse_ingredients)", 445),
            ("③ Catalog Matcher\n(catalog_match.py)", 725), ("④ Conflict Checker\n(conflicts_from_ingredients)", 1005)]
    row2 = [("⑤ Skin Fit Evaluator\n(skin_fit.py)", 1005), ("⑥ Scheduler\n(schedule.py)", 725),
            ("⑦ Alternative Recommender\n(step_candidates)", 445), ("⑧ Summary Template\n(summary.py)", 165)]
    bw, bh = 240, 58
    for label, x in row1:
        b.append(box(x, 480, bw, bh, label, 13, "#f2f2f2"))
    for label, x in row2:
        b.append(box(x, 585, bw, bh, label, 13, "#f2f2f2"))
    for i in range(3):
        b.append(arrow([(row1[i][1] + bw, 509), (row1[i + 1][1], 509)]))
        b.append(arrow([(row2[i][1], 614), (row2[i + 1][1] + bw, 614)]))
    b.append(arrow([(1125, 538), (1125, 585)]))
    b.append(arrow([(470, 420), (285, 420), (285, 480)]))
    # Tang du lieu
    b.append(group(20, 700, 1260, 190, "Tầng dữ liệu và tri thức", tx=280))
    b.append(cylinder(30, 745, 230, 110, "MongoDB Atlas"))
    b.append(cylinder(520, 745, 230, 110, "Neo4j"))
    b.append(group(880, 730, 385, 150, "Bộ luật và từ điển (YAML)"))
    b.append(doc(900, 760, 345, 32, "conflict_rules.yaml"))
    b.append(doc(900, 800, 345, 32, "skin_fit_rules.yaml"))
    b.append(doc(900, 840, 345, 32, "ingredient_aliases.yaml"))
    # Ket noi giua cac tang
    b.append(arrow([(200, 133), (200, 230)]))
    b.append(text(208, 175, "HTTPS multipart (ảnh, CSRF)", 12.5, "start", bg=True))
    b.append(arrow([(560, 230), (560, 133)]))
    b.append(text(568, 175, "JSON thẻ phân tích", 12.5, "start", bg=True))
    b.append(arrow([(255, 269), (275, 269)]))
    b.append(arrow([(490, 269), (510, 269)]))
    b.append(arrow([(480, 308), (480, 395)]))
    b.append(text(488, 360, "REST JSON + X-Internal-Token", 12.5, "start", bg=True))
    b.append(arrow([(1160, 365), (1160, 130)], dashed=True))
    b.append(text(1168, 260, "HTTPS API\n(① đọc chữ trên ảnh)", 12.5, "start", italic=True, bg=True))
    b.append(arrow([(75, 308), (75, 745)]))
    b.append(text(70, 520, "hồ sơ da,\nthông tin\nsản phẩm", 12, "end", bg=False))
    b.append(arrow([(200, 665), (200, 745)]))
    b.append(text(208, 690, "thành phần chuẩn, lưu lượt chat", 12.5, "start", bg=True))
    b.append(arrow([(635, 665), (635, 745)]))
    b.append(text(643, 690, "Cypher: thành phần giỏ, ứng viên thay thế", 12.5, "start", bg=True))
    b.append(arrow([(1072, 665), (1072, 730)]))
    b.append(text(1080, 690, "đọc bộ luật", 12.5, "start", bg=True))
    b.append(text(20, 925, "Ghi chú: mô hình vision chỉ chép chữ trên nhãn; mọi kết luận về xung đột và độ hợp da lấy từ bộ luật YAML.", 13, "start", italic=True))
    b.append(text(20, 947, "Ảnh chỉ nằm trong bộ nhớ khi xử lý, không lưu trên máy chủ.", 13, "start", italic=True))
    return W, H, svg_doc(W, H, "".join(b))


# =====================================================================================================
# B. TUAN TU MUC KIEN TRUC
# =====================================================================================================

LIFE = [("K", "Khách hàng", None), ("W", "Widget chat Syna", "«trình duyệt»"),
        ("C", "LabelScanController", "«PHP BFF»"), ("F", "label_service", "«Flask»"),
        ("V", "Vision API", "«Groq / Gemini»"), ("N", "Neo4j", "«đồ thị tri thức»"),
        ("M", "MongoDB Atlas", "«cơ sở dữ liệu»")]
X0, DX = 100, 255
XS = {k: X0 + i * DX for i, (k, _, _) in enumerate(LIFE)}

# (loai, tu, den, nhan) ; loai: call | ret | self | alt | else | opt | end
SEQ = [
    ("call", "K", "W", "1. Chọn ảnh mặt sau sản phẩm"),
    ("self", "W", "W", "1.1: nenAnh(cạnh dài ≤ 1600 px, JPEG)"),
    ("call", "W", "C", "2. POST chat_label_scan(ảnh, csrf)"),
    ("self", "C", "C", "2.1: kiemTra(CSRF, MIME, dung lượng, số lượt)"),
    ("call", "C", "M", "2.2: getSelectedSkinProfileByEmail(email)"),
    ("ret", "M", "C", "2.3: hồ sơ da"),
    ("call", "C", "F", "2.4: POST /api/label/analyze\n(image_b64, product_ids, skin_profile)"),
    ("call", "F", "V", "3. read_label(ảnh)"),
    ("ret", "V", "F", "3.1: {product_name, brand,\ningredients_text}"),
    ("self", "F", "F", "4. parse_ingredients(text) → mã INCI"),
    ("self", "F", "F", "5. catalog_match.match(tên, hãng)"),
    ("alt", "F", "M", "[Có sản phẩm cùng tên, hãng trong catalog]"),
    ("call", "F", "M", "5.1: mongo_text_loader(ids)"),
    ("ret", "M", "F", "5.2: bảng thành phần chuẩn"),
    ("self", "F", "F", "5.3: Jaccard ≥ 0,8 → dùng thành phần của shop"),
    ("else", "F", "M", "[Ngược lại]"),
    ("self", "F", "F", "5.4: dùng thành phần đọc từ ảnh"),
    ("end",),
    ("call", "F", "N", "6. cart_profile(product_ids)"),
    ("ret", "N", "F", "6.1: thành phần các món trong giỏ"),
    ("self", "F", "F", "7. conflicts_from_ingredients() «conflict_rules.yaml»"),
    ("self", "F", "F", "8. skin_fit.evaluate() «skin_fit_rules.yaml»"),
    ("self", "F", "F", "9. schedule.plan()"),
    ("opt", "F", "M", "[Cần lưu ý, nên tránh hoặc có xung đột mức cao]"),
    ("call", "F", "N", "10. routine_candidates(bước, giỏ, loại da)"),
    ("ret", "N", "F", "10.1: món thay thế"),
    ("end",),
    ("self", "F", "F", "11. summary.render() «template»"),
    ("opt", "F", "M", "[Khách đã đăng nhập]"),
    ("call", "F", "M", "12. save_chat_messages()"),
    ("end",),
    ("ret", "F", "C", "13. JSON kết quả phân tích"),
    ("call", "C", "M", "14. findVisibleByIds(ids)"),
    ("ret", "M", "C", "14.1: tên, giá, ảnh sản phẩm"),
    ("self", "C", "C", "15. LabelScanPresenter.present()"),
    ("ret", "C", "W", "16. JSON thẻ phân tích"),
    ("ret", "W", "K", "17. Hiển thị thẻ phân tích (*)"),
]


def actor(x, y):
    return (f'<circle cx="{x}" cy="{y + 14}" r="13" fill="{BLUE}" stroke="#000" stroke-width="1.3"/>'
            f'<path d="M{x},{y + 27} L{x},{y + 62} M{x - 24},{y + 40} L{x + 24},{y + 40} '
            f'M{x},{y + 62} L{x - 18},{y + 88} M{x},{y + 62} L{x + 18},{y + 88}" stroke="#000" stroke-width="1.6" fill="none"/>')


def sequence():
    W = X0 + DX * (len(LIFE) - 1) + 120
    TOP = 135
    rows = []          # (y, item)
    y = TOP + 40
    frames = []        # stack of [kind, label, y0, y_else, x0, x1]
    done_frames = []
    for item in SEQ:
        kind = item[0]
        if kind in ("alt", "opt"):
            x0 = min(XS[item[1]], XS[item[2]]) - 95
            x1 = max(XS[item[1]], XS[item[2]]) + 95
            frames.append([kind, item[3], y, [], x0, x1])
            y += 46
            continue
        if kind == "else":
            frames[-1][3].append((y, item[3]))
            y += 46
            continue
        if kind == "end":
            f = frames.pop()
            done_frames.append((f, y))
            y += 34
            continue
        if kind in ("call", "ret") and "\n" in item[3]:
            y += 18
        rows.append((y, item))
        y += 58 if kind == "self" else 46
    END = y + 20
    H = END + 95

    b = []
    # dau lifeline
    for k, name, stereo in LIFE:
        x = XS[k]
        if stereo is None:
            b.append(actor(x, 12))
            b.append(text(x, 122, name, 15))
        else:
            b.append(f'<rect x="{x - 92}" y="40" width="184" height="62" fill="{BLUE}" stroke="#000" stroke-width="1.3"/>')
            b.append(text(x, 66, stereo, 12.5, italic=True))
            b.append(text(x, 86, name, 15, weight="bold"))
        b.append(f'<line x1="{x}" y1="{TOP - 5 if stereo is None else 102}" x2="{x}" y2="{END}" stroke="#666" stroke-width="1.2" stroke-dasharray="6,5"/>')
    # thanh kich hoat: tu lan dau den lan cuoi tham gia
    span = {}
    for yy, it in rows:
        for k in (it[1], it[2]):
            lo, hi = span.get(k, (yy, yy))
            span[k] = (min(lo, yy), max(hi, yy + (24 if it[0] == "self" else 0)))
    for k, (lo, hi) in span.items():
        b.append(f'<rect x="{XS[k] - 6}" y="{lo - 12}" width="12" height="{hi - lo + 24}" fill="{BLUE}" stroke="#000" stroke-width="1.1"/>')
    # khung alt / opt
    for (kind, label, y0, elses, x0, x1), y1 in done_frames:
        b.append(f'<rect x="{x0}" y="{y0}" width="{x1 - x0}" height="{y1 - y0}" fill="none" stroke="#000" stroke-width="1.3"/>')
        b.append(f'<path d="M{x0},{y0} L{x0 + 52},{y0} L{x0 + 52},{y0 + 14} L{x0 + 42},{y0 + 24} L{x0},{y0 + 24} z" fill="#fff" stroke="#000" stroke-width="1.2"/>')
        b.append(text(x0 + 8, y0 + 17, kind, 13.5, "start", "bold"))
        b.append(text(x0 + 60, y0 + 17, label, 13, "start", bg=True))
        for ye, lab in elses:
            b.append(f'<line x1="{x0}" y1="{ye}" x2="{x1}" y2="{ye}" stroke="#000" stroke-width="1.2" stroke-dasharray="8,5"/>')
            b.append(text(x0 + 8, ye + 17, lab, 13, "start", bg=True))
    # thong diep
    for yy, it in rows:
        kind, a, c, label = it
        xa, xc = XS[a], XS[c]
        if kind == "self":
            b.append(f'<path d="M{xa + 6},{yy} L{xa + 42},{yy} L{xa + 42},{yy + 24} L{xa + 6},{yy + 24}" fill="none" '
                     f'stroke="#000" stroke-width="1.3" marker-end="url(#fill)"/>')
            b.append(text(xa + 50, yy + 16, label, 13, "start", bg=True))
            continue
        sgn = 1 if xc > xa else -1
        x_from, x_to = xa + 6 * sgn, xc - 6 * sgn
        dash = ' stroke-dasharray="6,4"' if kind == "ret" else ""
        head = "open" if kind == "ret" else "fill"
        b.append(f'<line x1="{x_from}" y1="{yy}" x2="{x_to}" y2="{yy}" stroke="#000" stroke-width="1.3"{dash} marker-end="url(#{head})"/>')
        b.append(text((xa + xc) / 2, yy - 7 - 16.25 * label.count("\n"), label, 13, bg=True))
    # ghi chu
    ny = END + 15
    b.append(f'<path d="M30,{ny} L{W - 50},{ny} L{W - 30},{ny + 20} L{W - 30},{ny + 68} L30,{ny + 68} z" fill="#d6eef8" stroke="#000" stroke-width="1.1"/>')
    b.append(text(45, ny + 25, "(*) Thẻ gồm thành phần đã đọc, xung đột với giỏ, mức hợp da, lịch dùng sáng/tối, món thay thế và nút thêm vào giỏ.", 13, "start"))
    b.append(text(45, ny + 49, "Vision API chỉ chép chữ trên nhãn; mọi kết luận về xung đột và độ hợp da lấy từ bộ luật YAML; ảnh không lưu trên máy chủ.", 13, "start"))
    return W, H, svg_doc(W, H, "".join(b))


if __name__ == "__main__":
    for name, fn in (("Nhap_So_do_kien_truc_phan_tang_tinh_nang_quet_nhan", layered),
                     ("Nhap_So_do_tuan_tu_muc_kien_truc_quet_nhan", sequence)):
        w, h, svg = fn()
        path = os.path.join(OUT, name + ".svg")
        with open(path, "w", encoding="utf-8") as f:
            f.write(svg)
        print("SVG:", path, w, h)
        render_png(path, w, h)
