# Vẽ Hình 2.7 Mô hình Backend for Frontend theo kiểu sơ đồ draw.io của nhóm.
import math
import sys
from PIL import Image, ImageDraw, ImageFont

W, H = 2460, 1460
img = Image.new("RGB", (W, H), "white")
d = ImageDraw.Draw(img)
F = lambda s, b=False: ImageFont.truetype("C:/Windows/Fonts/arialbd.ttf" if b else "C:/Windows/Fonts/arial.ttf", s)
BLUE, LBLUE, BLACK = "#7FCCEF", "#DDF1FB", "#000000"


def box(x, y, w, h, title, lines=(), fill=BLUE, ts=34, ls=28):
    d.rectangle([x, y, x + w, y + h], fill=fill, outline=BLACK, width=3)
    total = ts + 12 + (ls + 10) * len(lines)
    ty = y + (h - total) / 2
    tw = d.textlength(title, font=F(ts, True))
    d.text((x + (w - tw) / 2, ty), title, font=F(ts, True), fill=BLACK)
    for i, ln in enumerate(lines):
        lw = d.textlength(ln, font=F(ls))
        d.text((x + (w - lw) / 2, ty + ts + 16 + (ls + 10) * i), ln, font=F(ls), fill=BLACK)


def dline(x1, y1, x2, y2, dash=18, gap=12):
    L = math.hypot(x2 - x1, y2 - y1); t = 0
    while t < L:
        a, b = t / L, min(t + dash, L) / L
        d.line([x1 + (x2 - x1) * a, y1 + (y2 - y1) * a, x1 + (x2 - x1) * b, y1 + (y2 - y1) * b], fill=BLACK, width=3)
        t += dash + gap


def drect(x1, y1, x2, y2, label=None):
    for s in ((x1, y1, x2, y1), (x1, y2, x2, y2), (x1, y1, x1, y2), (x2, y1, x2, y2)):
        dline(*s)
    if label:
        d.text((x1 + 18, y1 + 14), label, font=F(26, True), fill=BLACK)


def head(xa, ya, xb, yb):
    ang = math.atan2(yb - ya, xb - xa); L = 24
    d.polygon([(xb, yb), (xb - L * math.cos(ang - 0.38), yb - L * math.sin(ang - 0.38)),
               (xb - L * math.cos(ang + 0.38), yb - L * math.sin(ang + 0.38))], fill=BLACK)


def path(pts, both=False):
    d.line(pts, fill=BLACK, width=3, joint="curve")
    head(*pts[-2], *pts[-1])
    if both:
        head(*pts[1], *pts[0])


def label(x, y, text):
    d.text((x, y), text, font=F(25), fill=BLACK)


# Trình duyệt (ngoài máy chủ)
box(40, 540, 320, 240, "Trình duyệt", ["Khách hàng", "Nhân viên", "Quản trị viên"], fill="white")

# Máy chủ triển khai
drect(450, 340, 2350, 1160, "Máy chủ triển khai (các container trong một mạng Docker)")
box(500, 560, 290, 200, "Caddy, Nginx", ["HTTPS,", "proxy ngược"], ts=32)
box(870, 460, 470, 400, "Máy chủ PHP (BFF)", ["Phiên đăng nhập", "Phân quyền theo vai trò", "Nghiệp vụ bán hàng",
                                               "Gom dữ liệu cho giao diện", "Ký HMAC khi gọi dịch vụ AI"])

drect(1590, 400, 2310, 880, "Dịch vụ phía sau (không mở ra Internet)")
box(1640, 470, 620, 170, "Dịch vụ AI (Python, Flask)", ["Chatbot, tìm kiếm, gợi ý, đọc nhãn"], ts=32)
box(1640, 680, 620, 170, "Syna – KOC ảo", ["Kịch bản, giọng đọc, dựng video"], ts=32)

drect(1110, 930, 2310, 1130); d.text((1130, 1093), "Bộ đệm và dữ liệu dẫn xuất", font=F(24, True), fill=BLACK)
for x, (t, s) in zip((1150, 1560, 1950), [("Redis", "Bộ đệm, hàng đợi"), ("Neo4j", "Đồ thị tri thức"), ("ChromaDB", "Kho vector")]):
    box(x, 975, 330, 110, t, [s], fill=LBLUE, ts=28, ls=24)

# MongoDB Atlas (đám mây, ngoài máy chủ)
box(1350, 1250, 640, 160, "MongoDB Atlas (đám mây)", ["Nguồn dữ liệu gốc"], fill=LBLUE, ts=30)

# Mũi tên
path([(360, 660), (500, 660)]); label(372, 672, "HTTPS")
path([(790, 660), (870, 660)])
path([(1340, 555), (1640, 555)]); label(1385, 510, "HTTP + HMAC")
path([(1340, 765), (1640, 765)]); label(1385, 720, "HTTP + HMAC")
path([(1250, 860), (1250, 975)])
path([(1950, 880), (1950, 960), (1715, 960), (1715, 975)])
path([(2260, 880), (2260, 975)]) if False else path([(2115, 880), (2115, 975)])
path([(900, 860), (900, 1330), (1350, 1330)])
path([(2310, 640), (2400, 640), (2400, 1330), (1990, 1330)])
label(910, 1290, "Đọc, ghi")
label(2010, 1290, "Đọc, ghi")

# Ghi chú
nx, ny = 40, 1170
d.rectangle([nx, ny, nx + 780, ny + 270], fill="white", outline=BLACK, width=3)
d.text((nx + 20, ny + 16), "Ghi chú", font=F(27, True), fill=BLACK)
for i, ln in enumerate(["- Trình duyệt chỉ gửi yêu cầu tới BFF, không",
                        "  gọi trực tiếp các dịch vụ phía sau.",
                        "- BFF kiểm tra phiên và quyền trước khi gọi",
                        "  dịch vụ AI bằng mã ký HMAC.",
                        "- Dịch vụ AI lỗi thì chức năng AI hạ cấp,",
                        "  giỏ hàng và đặt hàng vẫn hoạt động."]):
    d.text((nx + 20, ny + 56 + 34 * i), ln, font=F(25), fill=BLACK)

img = img.crop((0, 300, W, H)); img.save(sys.argv[1], dpi=(220, 220))
print("ok")
