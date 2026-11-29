# Hình: bốn mô hình phối hợp đa agent, cùng kiểu với các sơ đồ khác của nhóm.
import math
import sys
from PIL import Image, ImageDraw, ImageFont

W, H = 2400, 1640
img = Image.new("RGB", (W, H), "white")
d = ImageDraw.Draw(img)
F = lambda s, b=False: ImageFont.truetype("C:/Windows/Fonts/arialbd.ttf" if b else "C:/Windows/Fonts/arial.ttf", s)
BLUE, LBLUE, BLACK = "#7ACFF4", "#7ACFF4", "#000000"
R = 62


def center_text(x, y, lines, size=24, bold=False):
    h = (size + 6) * len(lines)
    for i, ln in enumerate(lines):
        w = d.textlength(ln, font=F(size, bold))
        d.text((x - w / 2, y - h / 2 + i * (size + 6)), ln, font=F(size, bold), fill=BLACK)


def node(x, y, name, caption=None, fill=BLUE, r=R):
    d.ellipse([x - r, y - r, x + r, y + r], fill=fill, outline=BLACK, width=3)
    center_text(x, y, [name], 34, True)
    if caption:
        center_text(x, y + r + 34, caption, 23)


def head(xa, ya, xb, yb):
    ang = math.atan2(yb - ya, xb - xa); L = 22
    d.polygon([(xb, yb), (xb - L * math.cos(ang - 0.4), yb - L * math.sin(ang - 0.4)),
               (xb - L * math.cos(ang + 0.4), yb - L * math.sin(ang + 0.4))], fill=BLACK)


def arrow(p, q, r1=R, r2=R, dashed=False, off=0):
    ang = math.atan2(q[1] - p[1], q[0] - p[0])
    nx, ny = -math.sin(ang) * off, math.cos(ang) * off
    a = (p[0] + r1 * math.cos(ang) + nx, p[1] + r1 * math.sin(ang) + ny)
    b = (q[0] - r2 * math.cos(ang) + nx, q[1] - r2 * math.sin(ang) + ny)
    if dashed:
        L = math.hypot(b[0] - a[0], b[1] - a[1]); t = 0
        while t < L:
            s, e = t / L, min(t + 16, L) / L
            d.line([a[0] + (b[0] - a[0]) * s, a[1] + (b[1] - a[1]) * s, a[0] + (b[0] - a[0]) * e, a[1] + (b[1] - a[1]) * e], fill=BLACK, width=3)
            t += 28
    else:
        d.line([a, b], fill=BLACK, width=3)
    head(*a, *b)


def label(x, y, text, size=23):
    w = d.textlength(text, font=F(size))
    d.text((x - w / 2, y), text, font=F(size), fill=BLACK)


def panel(x, y, w, h, title, used=None):
    d.rectangle([x, y, x + w, y + h], outline=BLACK, width=6 if used else 3, fill="white")
    d.text((x + 24, y + 18), title, font=F(30, True), fill=BLACK)
    if used:
        tw = d.textlength(used, font=F(24, True))
        d.rectangle([x + w - tw - 44, y + 16, x + w - 20, y + 58], fill=LBLUE, outline=BLACK, width=2)
        d.text((x + w - tw - 32, y + 22), used, font=F(24, True), fill=BLACK)


PW, PH = 1150, 760
# (a) Tranh luận
x0, y0 = 30, 30
panel(x0, y0, PW, PH, "(a) Tranh luận (Debate)")
A, B, K = (x0 + 330, y0 + 300), (x0 + 820, y0 + 300), (x0 + 575, y0 + 560)
node(*A, "A", ["Đề xuất"]); node(*B, "B", ["Phản biện"])
arrow(A, B, off=-22); arrow(B, A, off=-22)
label(x0 + 575, y0 + 210, "trao đổi nhiều vòng")
d.rectangle([K[0] - 130, K[1] - 45, K[0] + 130, K[1] + 45], fill=LBLUE, outline=BLACK, width=3)
center_text(*K, ["Kết quả thống nhất"], 23, True)
arrow(A, (K[0] - 90, K[1] - 45), r2=0); arrow(B, (K[0] + 90, K[1] - 45), r2=0)
center_text(x0 + PW / 2, y0 + 700, ["Các agent phản biện qua lại đến khi đồng thuận."], 23)

# (b) Điều phối – thợ
x0, y0 = 1220, 30
panel(x0, y0, PW, PH, "(b) Điều phối – thợ (Orchestrator–workers)")
A = (x0 + 575, y0 + 160)
node(*A, "A"); d.text((A[0] + 80, A[1] - 40), "Phân tích ý định,", font=F(23), fill=BLACK); d.text((A[0] + 80, A[1] - 8), "chia việc", font=F(23), fill=BLACK)
ws = [(x0 + 275, y0 + 390), (x0 + 575, y0 + 390), (x0 + 875, y0 + 390)]
for p, n in zip(ws, "BCD"):
    node(*p, n); arrow(A, p)
E = (x0 + 575, y0 + 600)
node(*E, "E"); d.text((E[0] + 80, E[1] - 16), "Tổng hợp", font=F(23), fill=BLACK)
for p in ws:
    arrow(p, E)
center_text(x0 + PW / 2, y0 + 710, ["Một agent chia việc, nhiều agent làm song song."], 23)

# (c) Tuần tự có kiểm duyệt
x0, y0 = 30, 830
panel(x0, y0, PW, PH, "(c) Tuần tự có kiểm duyệt")
A, B, C = (x0 + 150, y0 + 330), (x0 + 450, y0 + 330), (x0 + 750, y0 + 330)
node(*A, "A", ["Agent viết"]); node(*B, "B", ["Agent biên tập"]); node(*C, "C", ["Kiểm duyệt"])
arrow(A, B); arrow(B, C)
d.line([(C[0], C[1] - R), (C[0], y0 + 160), (B[0], y0 + 160), (B[0], B[1] - R - 26)], fill=BLACK, width=3)
head(B[0], y0 + 160, B[0], B[1] - R)
label((B[0] + C[0]) / 2, y0 + 118, "không đạt: trả về sửa")
K = (x0 + 1000, y0 + 330)
d.rectangle([K[0] - 115, K[1] - 45, K[0] + 115, K[1] + 45], fill=LBLUE, outline=BLACK, width=3)
center_text(*K, ["Kết quả đạt"], 23, True)
arrow(C, (K[0] - 115, K[1]), r2=0)
label((C[0] + K[0] - 115) / 2 + 10, K[1] - 44, "đạt")
center_text(x0 + PW / 2, y0 + 700, ["Chạy theo dây chuyền; bước kiểm duyệt trả về để sửa khi chưa đạt."], 23)

# (d) Bỏ phiếu / chọn lọc
x0, y0 = 1220, 830
panel(x0, y0, PW, PH, "(d) Bỏ phiếu / chọn lọc (Voting)")
A, B = (x0 + 330, y0 + 260), (x0 + 820, y0 + 260)
node(*A, "A", ["Bản 1"]); node(*B, "B", ["Bản 2"])
label(x0 + 575, y0 + 240, "độc lập")
S = (x0 + 575, y0 + 520)
d.rectangle([S[0] - 150, S[1] - 55, S[0] + 150, S[1] + 55], fill=LBLUE, outline=BLACK, width=3)
center_text(*S, ["Giám khảo", "chọn bản tốt nhất"], 23, True)
arrow(A, (S[0] - 100, S[1] - 55), r2=0); arrow(B, (S[0] + 100, S[1] - 55), r2=0)
center_text(x0 + PW / 2, y0 + 700, ["Sinh nhiều bản độc lập rồi chấm điểm để chọn một bản."], 23)

img.save(sys.argv[1], dpi=(220, 220))
print("ok")
