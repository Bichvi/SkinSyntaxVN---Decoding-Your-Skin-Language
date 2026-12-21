# Vẽ Hình 2.6 Mô hình Backend for Frontend (sơ đồ lý thuyết ở mục 2.6.1).
# Mỗi loại giao diện có một BFF riêng; BFF chỉ gọi những dịch vụ mà giao diện đó cần,
# nên các mũi tên không bắt chéo nhau.
import math
import sys
from PIL import Image, ImageDraw, ImageFont

W, H = 2200, 1080
img = Image.new("RGB", (W, H), "white")
d = ImageDraw.Draw(img)
F = lambda s, b=False: ImageFont.truetype("C:/Windows/Fonts/timesbd.ttf" if b else "C:/Windows/Fonts/times.ttf", s)
BLACK, BLUE, LBLUE = "#000000", "#7FCCEF", "#DDF1FB"
LW = 3


def box(cx, cy, w, h, text, fill="white", bold=False, size=40):
    x, y = cx - w / 2, cy - h / 2
    d.rectangle([x, y, x + w, y + h], fill=fill, outline=BLACK, width=LW)
    f = F(size, bold)
    l, t, r, b = d.textbbox((0, 0), text, font=f)
    d.text((cx - (r - l) / 2 - l, cy - (b - t) / 2 - t), text, font=f, fill=BLACK)
    return x, y, x + w, y + h


def arrow(x1, y1, x2, y2):
    d.line([x1, y1, x2, y2], fill=BLACK, width=LW)
    ang = math.atan2(y2 - y1, x2 - x1); L = 26
    d.polygon([(x2, y2), (x2 - L * math.cos(ang - 0.38), y2 - L * math.sin(ang - 0.38)),
               (x2 - L * math.cos(ang + 0.38), y2 - L * math.sin(ang + 0.38))], fill=BLACK)


def dline(x1, y1, x2, y2, dash=18, gap=12):
    L = math.hypot(x2 - x1, y2 - y1); t = 0
    while t < L:
        a, b = t / L, min(t + dash, L) / L
        d.line([x1 + (x2 - x1) * a, y1 + (y2 - y1) * a, x1 + (x2 - x1) * b, y1 + (y2 - y1) * b], fill=BLACK, width=LW)
        t += dash + gap


def group(x1, y1, x2, y2, title):
    for s in ((x1, y1, x2, y1), (x1, y2, x2, y2), (x1, y1, x1, y2), (x2, y1, x2, y2)):
        dline(*s)
    f = F(34, True)
    tw = d.textlength(title, font=f)
    d.text(((x1 + x2 - tw) / 2, y1 + 18), title, font=f, fill=BLACK)


# Ba cột: giao diện, lớp BFF, dịch vụ phía sau
CX = (290, 1070, 1850)
BW, BH = 400, 130
SW, SH = 380, 120
ROW = (370, 770)            # hàng của hai giao diện và hai BFF
SROW = (300, 570, 840)      # ba dịch vụ

group(40, 130, 540, 960, "Giao diện")
group(800, 130, 1340, 960, "Lớp BFF")
group(1600, 130, 2100, 960, "Dịch vụ phía sau")

web = box(CX[0], ROW[0], BW, BH, "Giao diện web")
oth = box(CX[0], ROW[1], BW, BH, "Giao diện khác")
bw = box(CX[1], ROW[0], BW, BH, "BFF cho web", fill=BLUE, bold=True)
bo = box(CX[1], ROW[1], BW, BH, "BFF cho giao diện khác", fill=BLUE, bold=True, size=36)
sa = box(CX[2], SROW[0], SW, SH, "Dịch vụ A", fill=LBLUE)
sb = box(CX[2], SROW[1], SW, SH, "Dịch vụ B", fill=LBLUE)
sc = box(CX[2], SROW[2], SW, SH, "Dịch vụ C", fill=LBLUE)

# Giao diện -> BFF tương ứng
arrow(web[2], ROW[0], bw[0], ROW[0])
arrow(oth[2], ROW[1], bo[0], ROW[1])
# BFF cho web dùng A, B; BFF cho giao diện khác dùng B, C
arrow(bw[2], ROW[0] - 30, sa[0], SROW[0])
arrow(bw[2], ROW[0] + 30, sb[0], SROW[1] - 25)
arrow(bo[2], ROW[1] - 30, sb[0], SROW[1] + 25)
arrow(bo[2], ROW[1] + 30, sc[0], SROW[2])

img = img.crop((10, 100, W - 70, 990))
img.save(sys.argv[1], dpi=(220, 220))
print("ok")
