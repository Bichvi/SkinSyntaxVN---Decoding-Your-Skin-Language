# -*- coding: utf-8 -*-
"""Bản nháp slide 3 (bài toán) nền xanh đậm như bìa: mỗi nỗi đau nối thẳng sang giải pháp.
Chỉ để duyệt, không đụng deck chính. Chạy: python nhap_slide3_v3.py -> Nhap_slide3_v3.pptx"""
import os

from pptx import Presentation
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.text import MSO_ANCHOR, PP_ALIGN
from pptx.util import Inches

import build_slide as B

OUT = os.path.join(B.HERE, "Nhap_slide3_v3.pptx")
LINE = "2C6553"
CARD = "173F35"


def dark_chrome(sl, section, title, active, page):
    sl.background.fill.solid()
    sl.background.fill.fore_color.rgb = B.rgb(B.DK1)
    bg = B.box(sl, 0, 0, 13.333, 7.5, fill=B.DK1, line=None)
    bg.fill.gradient()
    bg.fill.gradient_angle = 35
    bg.fill.gradient_stops[0].color.rgb = B.rgb(B.DK1)
    bg.fill.gradient_stops[1].color.rgb = B.rgb(B.DK2)
    B.box(sl, 0, 0, 0.12, 7.5, fill=B.GOLD, line=None)
    B.txt(sl, 0.6, 0.34, 9.5, 0.3, section.upper(), size=11, color=B.GOLD, bold=True, spc=200)
    B.txt(sl, 0.6, 0.6, 10.0, 0.65, title, size=28, color=B.WHITE, bold=True)
    B.box(sl, 10.85, 0.32, 2.0, 0.62, fill=B.WHITE, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.2)
    B.pic(sl, B.LOGO, 10.95, 0.38, 1.8, 0.5)
    B.box(sl, 0.6, 1.3, 12.25, 0.01, fill=LINE, line=None)
    for i, n in enumerate(B.NAV):
        x = 0.6 + i * 1.04
        on = i == active
        s = B.box(sl, x, 6.98, 0.96, 0.27, fill=B.GOLD if on else B.DK1, line=None if on else LINE,
                  shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
        tf = s.text_frame
        tf.margin_left = tf.margin_right = tf.margin_top = tf.margin_bottom = 0
        tf.vertical_anchor = MSO_ANCHOR.MIDDLE
        p = tf.paragraphs[0]
        p.alignment = PP_ALIGN.CENTER
        r = p.add_run()
        r.text = n
        r.font.name, r.font.size, r.font.bold = B.FONT, B.Pt(9), on
        r.font.color.rgb = B.rgb(B.DK1 if on else B.SAGE)
    B.txt(sl, 9.1, 7.03, 3.05, 0.2, B.GVHD, size=9, color=B.SAGE, align=PP_ALIGN.RIGHT)
    B.txt(sl, 12.3, 6.98, 0.55, 0.27, "%02d" % page, size=12, color=B.GOLD, bold=True, align=PP_ALIGN.RIGHT,
          anchor=MSO_ANCHOR.MIDDLE)


def s_problem_dark(prs, page):
    sl = B.new(prs)
    dark_chrome(sl, "Problem Statement · Khảo sát 141 người", "Khách đang đoán mò, cửa hàng đang quá tải", 0, page)
    groups = [(1.45, "KHÁCH HÀNG · 106 NGƯỜI", B.MINT, [
                  ("78%", "không biết hoạt chất nào không được dùng chung",
                   "Cảnh báo xung đột ngay trong giỏ", "89% khách muốn được cảnh báo"),
                  ("78%", "phải chờ lâu hoặc không có câu trả lời chuyên môn",
                   "Chatbot SYNA tư vấn 24/7", "90% sẵn sàng hỏi trợ lý AI")]),
              (3.72, "CHỦ CỬA HÀNG · 16 NGƯỜI", B.GOLD, [
                  ("94%", "không đủ người làm video, livestream mỗi tuần",
                   "Syna - KOC ảo tự làm video", "Một câu giao việc, 9 bước tự động"),
                  ("94%", "lo KOL/KOC nói sai thông tin thành phần",
                   "Hai agent soát kịch bản", "Đối chiếu dữ liệu gốc trước khi đăng")])]
    B.txt(sl, 8.3, 1.45, 4.55, 0.3, "SKINSYNTAXVN TRẢ LỜI", size=10.5, color=B.WHITE, bold=True, spc=150)
    for gy, glab, gc, rows in groups:
        B.txt(sl, 0.75, gy, 6.8, 0.3, glab, size=10.5, color=gc, bold=True, spc=150)
        for j, (v, pain, fix, proof) in enumerate(rows):
            y = gy + 0.33 + j * 0.94
            B.box(sl, 0.75, y, 6.8, 0.84, fill=CARD, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.12)
            B.box(sl, 0.75, y, 0.06, 0.84, fill=gc, line=None)
            B.txt(sl, 1.0, y, 1.6, 0.84, v, size=36, color=gc, bold=True, anchor=MSO_ANCHOR.MIDDLE)
            B.txt(sl, 2.6, y, 4.8, 0.84, pain, size=14, color=B.WHITE, anchor=MSO_ANCHOR.MIDDLE)
            B.arrow(sl, 7.62, y + 0.42, 8.22, y + 0.42, color=gc, w=2.0)
            B.box(sl, 8.3, y, 4.55, 0.84, fill=B.DK1, line=gc, lw=1.5, shape=MSO_SHAPE.ROUNDED_RECTANGLE,
                  radius=0.12)
            B.txt(sl, 8.5, y + 0.1, 4.2, 0.7, [[(fix, {"size": 15, "bold": True, "color": B.WHITE})],
                                              [(proof, {"size": 10.5, "color": B.SAGE})]],
                  anchor=MSO_ANCHOR.MIDDLE, after=2)
    B.box(sl, 0.6, 6.08, 12.25, 0.66, fill=None, line=B.GOLD, lw=1.25, shape=MSO_SHAPE.ROUNDED_RECTANGLE,
          radius=0.3)
    B.txt(sl, 0.8, 6.08, 11.85, 0.66, [[("Nguyên tắc của nhóm:  ", {"bold": True, "color": B.GOLD}),
                                        ("AI được quyền tư vấn, nhưng không được nói sai và không được tự "
                                         "tiêu tiền của khách.", {"color": B.PALE})]],
          size=14, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
    return sl


def s_problem_dark_v4(prs, page):
    """v4: giữ nội dung 3 cột của slide cũ, nền tối, giải pháp là 4 thẻ viền màu nằm ngay dưới cột nỗi đau."""
    sl = B.new(prs)
    dark_chrome(sl, "Problem Statement", "Khách thiếu tư vấn, cửa hàng thiếu chi phí nhân sự", 0, page)
    B.txt(sl, 0.6, 1.4, 12.25, 0.28, "Khảo sát Google Forms, Likert 5 mức: 141 người gồm 106 khách hàng, 19 nhân viên "
          "và 16 chủ cửa hàng (tỷ lệ chọn mức 4-5)", size=11, color=B.SAGE)
    cols = [("Khách hàng", B.MINT, [("78%", "không biết những hoạt chất nào không nên dùng chung"),
                                    ("89%", "muốn được cảnh báo khi giỏ hàng có thành phần xung đột")]),
            ("Tư vấn", B.MINT, [("78%", "phải chờ lâu hoặc không nhận được câu trả lời chuyên môn khi hỏi trên sàn"),
                                ("90%", "sẵn sàng hỏi trợ lý AI tư vấn 24/7 thay vì chờ nhân viên")]),
            ("Chủ cửa hàng", B.GOLD, [("94%", "không đủ nhân lực và chi phí để ra video hoặc livestream đều đặn "
                                              "mỗi tuần"),
                                      ("94%", "khó kiểm soát KOL/KOC nói đúng thông tin thành phần sản phẩm")])]
    W, GAP = 3.99, 0.14
    for i, (lab, c, stats) in enumerate(cols):
        x = 0.6 + i * (W + GAP)
        B.box(sl, x, 1.8, W, 2.75, fill=CARD, line=None)
        B.box(sl, x, 1.8, W, 0.06, fill=c, line=None)
        B.txt(sl, x + 0.25, 1.98, 3.5, 0.3, lab.upper(), size=10.5, color=c, bold=True, spc=150)
        for j, (v, d) in enumerate(stats):
            yy = 2.42 + j * 1.05
            B.txt(sl, x + 0.25, yy, 1.5, 0.75, v, size=34, color=c, bold=True, anchor=MSO_ANCHOR.MIDDLE)
            B.txt(sl, x + 1.75, yy, 2.05, 0.75, d, size=11.5, color=B.PALE, anchor=MSO_ANCHOR.MIDDLE)
    # giải pháp: thẻ viền màu nằm dưới đúng cột nỗi đau
    B.txt(sl, 0.6, 4.63, 12.25, 0.3, "GIẢI PHÁP ĐỀ XUẤT · SKINSYNTAXVN", size=10.5, color=B.WHITE, bold=True,
          spc=150)
    half = (W - 0.12) / 2
    fixes = [(0.6, W, B.MINT, "Gợi ý theo hồ sơ da, cảnh báo xung đột ngay trong giỏ", "kiểm tra hoạt chất trước khi đặt hàng", 14),
             (0.6 + W + GAP, W, B.MINT, "Chatbot SYNA tư vấn 24/7", "trả lời trên dữ liệu thật của cửa hàng", 14),
             (0.6 + 2 * (W + GAP), half, B.GOLD, "Syna - KOC ảo tự làm video", "một câu giao việc", 12.5),
             (0.6 + 2 * (W + GAP) + half + 0.12, half, B.GOLD, "Hai agent soát kịch bản", "đối chiếu dữ liệu gốc", 12.5)]
    for x, w, c, t, d, sz in fixes:
        B.arrow(sl, x + w / 2, 4.9, x + w / 2, 5.1, color=c, w=1.75)
        B.box(sl, x, 5.12, w, 0.98, fill=B.DK1, line=c, lw=1.5, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.12)
        B.txt(sl, x + 0.18, 5.12, w - 0.3, 0.98, [[(t, {"size": sz, "bold": True, "color": B.WHITE})],
                                               [(d, {"size": 10, "color": B.SAGE})]],
              anchor=MSO_ANCHOR.MIDDLE, after=2)
    B.txt(sl, 0.6, 6.28, 12.25, 0.45, [[("Nguyên tắc của nhóm:  ", {"bold": True, "color": B.GOLD}),
                                        ("AI được quyền tư vấn, nhưng không được nói sai và không được tự "
                                         "tiêu tiền của khách.", {"color": B.PALE})]],
          size=13, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
    return sl


if __name__ == "__main__":
    import sys
    prs = Presentation()
    prs.slide_width, prs.slide_height = Inches(13.333), Inches(7.5)
    if "v4" in sys.argv:
        s_problem_dark_v4(prs, 3)
        OUT = OUT.replace("_v3", "_v4")
    else:
        s_problem_dark(prs, 3)
    prs.save(OUT)
    print("saved", OUT)
