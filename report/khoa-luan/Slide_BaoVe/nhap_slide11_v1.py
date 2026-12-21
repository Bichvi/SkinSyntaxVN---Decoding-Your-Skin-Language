# -*- coding: utf-8 -*-
"""Bản nháp slide 11 (Deployment) nền tối, 2 cột:
trái số liệu testcase (tổng, đạt, không đạt, chưa kiểm thử), phải đã triển khai trên AWS + link + ảnh minh chứng.
Ảnh: assets/skinsyntaxvn_app_live.png chụp trang https://skinsyntaxvn.app ngày 08/12/2026.
Chạy: python nhap_slide11_v1.py -> Nhap_slide11_v1.pptx"""
import os

from pptx import Presentation
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.text import MSO_ANCHOR, PP_ALIGN
from pptx.util import Inches

import build_slide as B
from nhap_slide3_v3 import dark_chrome

OUT = os.path.join(B.HERE, "Nhap_slide11_v1.pptx")
SHOT = os.path.join(B.HERE, "assets", "skinsyntaxvn_app_live.png")
URL = "https://skinsyntaxvn.app"

Y0, H = 1.5, 5.3
X1, W1 = 0.6, 4.9
X2, W2 = 5.7, 7.15
PAD = 0.25
RED = "C0573A"


def panel(sl, x, w, label, title):
    B.box(sl, x, Y0, w, H, fill=B.WHITE, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.03)
    B.box(sl, x, Y0, w, 0.06, fill=B.TEAL, line=None)
    B.txt(sl, x + PAD, Y0 + 0.2, w - 2 * PAD, 0.25, label, size=10, color=B.TEAL, bold=True, spc=150)
    B.txt(sl, x + PAD, Y0 + 0.45, w - 2 * PAD, 0.42, title, size=17, color=B.NAVY, bold=True)


def s_test_deploy_v1(prs, page):
    sl = B.new(prs)
    dark_chrome(sl, "Deployment", "Kiểm thử và triển khai", 5, page)
    C, L = PP_ALIGN.CENTER, PP_ALIGN.LEFT

    # ---- cột trái: testcase
    panel(sl, X1, W1, "KIỂM THỬ", "Testcase theo use case")
    IW = W1 - 2 * PAD
    total, ok, fail, todo = 490, 488, 2, 0
    B.box(sl, X1 + PAD, Y0 + 1.05, IW, 1.15, fill=B.SOFT, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.08)
    B.txt(sl, X1 + PAD + 0.2, Y0 + 1.05, 1.9, 1.15, str(total), size=44, color=B.NAVY, bold=True,
          anchor=MSO_ANCHOR.MIDDLE)
    B.txt(sl, X1 + PAD + 2.05, Y0 + 1.05, IW - 2.2, 1.15, "tổng số testcase", size=14, color=B.MUTED,
          anchor=MSO_ANCHOR.MIDDLE)
    rows = [(ok, "Đạt", "%s%%" % ("%.1f" % (ok * 100 / total)).replace(".", ","), B.TEAL, B.TEALL),
            (fail, "Không đạt", "%s%%" % ("%.1f" % (fail * 100 / total)).replace(".", ","), RED, "F8E9E4"),
            (todo, "Chưa kiểm thử", "0%", B.MUTED, B.SOFT)]
    for i, (n, lab, pct, c, bg) in enumerate(rows):
        y = Y0 + 2.4 + i * 0.92
        B.box(sl, X1 + PAD, y, IW, 0.78, fill=bg, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.1)
        B.box(sl, X1 + PAD, y, 0.08, 0.78, fill=c, line=None)
        B.txt(sl, X1 + PAD + 0.25, y, 2.2, 0.78, lab, size=15, color=B.NAVY, bold=True, anchor=MSO_ANCHOR.MIDDLE)
        B.txt(sl, X1 + PAD + 2.3, y, 1.1, 0.78, str(n), size=26, color=c, bold=True, anchor=MSO_ANCHOR.MIDDLE,
              align=PP_ALIGN.RIGHT)
        B.txt(sl, X1 + PAD + 3.45, y, IW - 3.55, 0.78, pct, size=11, color=B.MUTED, anchor=MSO_ANCHOR.MIDDLE,
              align=L)

    # ---- cột phải: triển khai
    panel(sl, X2, W2, "TRIỂN KHAI", "Đã triển khai trên AWS")
    IW2 = W2 - 2 * PAD
    link = B.txt(sl, X2 + PAD, Y0 + 0.9, IW2, 0.34, URL, size=14, color=B.TEAL, bold=True)
    link.text_frame.paragraphs[0].runs[0].hyperlink.address = URL
    # khung trình duyệt chứa ảnh minh chứng
    fy, fh = Y0 + 1.38, 3.72
    B.box(sl, X2 + PAD, fy, IW2, fh, fill=B.SOFT, line=B.BORD, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.03)
    for k, c in enumerate(("E06C5A", "E8B64C", "5DBB6A")):
        B.box(sl, X2 + PAD + 0.15 + k * 0.17, fy + 0.11, 0.1, 0.1, fill=c, line=None, shape=MSO_SHAPE.OVAL)
    bar = B.box(sl, X2 + PAD + 0.75, fy + 0.06, IW2 - 0.9, 0.21, fill=B.WHITE, line=None,
                shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
    B.txt(sl, X2 + PAD + 0.9, fy + 0.06, IW2 - 1.1, 0.21, "🔒 " + URL, size=8.5, color=B.MUTED,
          anchor=MSO_ANCHOR.MIDDLE)
    B.pic(sl, SHOT, X2 + PAD + 0.05, fy + 0.33, IW2 - 0.1, fh - 0.38)
    return sl


if __name__ == "__main__":
    prs = Presentation()
    prs.slide_width, prs.slide_height = Inches(13.333), Inches(7.5)
    s_test_deploy_v1(prs, 11)
    prs.save(OUT)
    print("saved", OUT)
