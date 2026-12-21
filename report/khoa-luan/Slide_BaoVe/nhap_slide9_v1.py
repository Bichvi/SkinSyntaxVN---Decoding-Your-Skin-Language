# -*- coding: utf-8 -*-
"""Bản nháp slide 9 (Evaluation chatbot SYNA) nền tối, 2 cột:
trái 4.6.1 Đánh giá hệ thống RAG, phải Đánh giá mức độ hài lòng của người dùng.
Giữ thuật ngữ chuyên ngành tiếng Anh (Metric, Retrieval latency, Mean...).
Chạy: python nhap_slide9_v1.py -> Nhap_slide9_v1.pptx"""
import os

from pptx import Presentation
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.text import MSO_ANCHOR, PP_ALIGN
from pptx.util import Inches

import build_slide as B
from nhap_slide3_v3 import dark_chrome

OUT = os.path.join(B.HERE, "Nhap_slide9_v1.pptx")

Y0, H = 1.5, 5.3           # khung 2 cột
X1, X2, W = 0.6, 6.77, 6.08
PAD = 0.2


def col_head(sl, x, num, title, sub):
    B.box(sl, x, Y0, W, H, fill=B.WHITE, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.03)
    B.box(sl, x, Y0, W, 0.06, fill=B.TEAL, line=None)
    runs = ([(num + "  ", {"color": B.GOLD})] if num else []) + [(title, {"color": B.NAVY})]
    B.txt(sl, x + PAD, Y0 + 0.18, W - 2 * PAD, 0.36, [runs], size=15, bold=True)
    B.txt(sl, x + PAD, Y0 + 0.55, W - 2 * PAD, 0.26, sub, size=10.5, color=B.MUTED)


def table(sl, x, y, colw, rows, rowh, aligns, hl_col=None, size=11, bold_col=0):
    tw = sum(colw)
    for r, row in enumerate(rows):
        yy = y + r * rowh
        if r == 0:
            B.box(sl, x, yy, tw, rowh, fill=B.SOFT, line=None)
        cx = x
        for c, val in enumerate(row):
            hl = hl_col is not None and c == hl_col and r > 0
            color = B.NAVY if r == 0 else (B.TEAL if hl else B.INK)
            B.txt(sl, cx + 0.08, yy, colw[c] - 0.14, rowh, val, size=size - 1 if r == 0 else size, color=color,
                  bold=(r == 0 or hl or c == bold_col), anchor=MSO_ANCHOR.MIDDLE, align=aligns[c])
            cx += colw[c]
        B.box(sl, x, yy + rowh - 0.01, tw, 0.012, fill=B.BORD, line=None)
    if hl_col is not None:
        hx = x + sum(colw[:hl_col])
        B.box(sl, hx, y, colw[hl_col], rowh * len(rows), fill=None, line=B.TEAL, lw=1.5)


def s_eval_chat_v1(prs, page):
    sl = B.new(prs)
    dark_chrome(sl, "Evaluation", "Đánh giá - Thực nghiệm chatbot SYNA", 4, page)
    L, C = PP_ALIGN.LEFT, PP_ALIGN.CENTER

    # ---- cột trái: RAG
    col_head(sl, X1, "4.6.1", "Đánh giá câu trả lời của chatbot từ RAG",
             "Test set 30 câu hỏi · so sánh 3 cấu hình retrieval")
    rows = [["Metric", "Vector-only", "Hybrid (RRF)", "RRF + Rerank"],
            ["Hit@5", "0,667", "0,700", "0,733"],
            ["MRR@10", "0,541", "0,641", "0,555"],
            ["nDCG@10", "0,357", "0,409", "0,411"],
            ["Precision@5", "0,353", "0,400", "0,447"],
            ["Faithfulness", "0,648", "0,681", "0,704"],
            ["Retrieval latency", "0,02 s", "0,08 s", "5,28 s"]]
    table(sl, X1 + PAD, Y0 + 0.98, [1.78, 1.3, 1.32, 1.28], rows, 0.44, [L, C, C, C], hl_col=2, size=12)
    B.box(sl, X1 + PAD, Y0 + 4.27, W - 2 * PAD, 0.85, fill=B.TEALL, line=None,
          shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.08)
    B.txt(sl, X1 + PAD + 0.15, Y0 + 4.27, W - 2 * PAD - 0.3, 0.85,
          [[("Chọn Hybrid (RRF) làm mặc định: ", {"bold": True, "color": B.TEAL}),
            ("không metric nào giảm so với Vector-only, latency chỉ tăng 0,06 s. "
             "Reranker cho kết quả cao nhất nhưng latency 5,28 s trên CPU.", {"color": B.INK})]],
          size=10.5, anchor=MSO_ANCHOR.MIDDLE)

    # ---- cột phải: mức độ hài lòng
    # số liệu: HinhVe_BanGiao/99_MaNguon_VeHinh/survey/out_du_lieu_64_20261207/thong_ke.csv (mục 4.6.2)
    col_head(sl, X2, "4.6.2", "Đánh giá mức độ hài lòng của người dùng",
             "Google Forms · n = 64 (39 khách hàng, 16 nhân viên, 9 chủ cửa hàng) · Likert 5 mức")
    IW = W - 2 * PAD
    # KPI hài lòng tổng thể (C3)
    B.txt(sl, X2 + PAD, Y0 + 0.88, 1.9, 0.72, "89,1%", size=36, color=B.TEAL, bold=True, anchor=MSO_ANCHOR.MIDDLE)
    B.txt(sl, X2 + PAD + 1.95, Y0 + 0.88, IW - 1.95, 0.72,
          [[("57/64 người hài lòng hoặc rất hài lòng", {"bold": True, "color": B.NAVY, "size": 12})],
           [("Hài lòng tổng thể: Mean 4,27/5 · không ai chọn Rất không hài lòng", {"color": B.MUTED, "size": 10})]],
          anchor=MSO_ANCHOR.MIDDLE, after=2)
    # thanh phân bố C3
    dist = [(25, "Rất hài lòng", B.TEAL, B.WHITE), (32, "Hài lòng", B.MINT, B.NAVY),
            (6, "Bình thường", "C9D3CF", B.NAVY), (1, "Không hài lòng", "D98A6A", B.WHITE)]
    bx, by, bh = X2 + PAD, Y0 + 1.7, 0.34
    for n, lab, c, fc in dist:
        w = IW * n / 64
        s = B.box(sl, bx, by, w, bh, fill=c, line=None)
        if n >= 6:
            B.txt(sl, bx, by, w, bh, "%d (%s%%)" % (n, ("%.1f" % (n * 100 / 64)).replace(".", ",")) if n > 6 else str(n),
                  size=10, color=fc, bold=True, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
        bx += w
    lx = X2 + PAD
    for n, lab, c, fc in dist:
        B.box(sl, lx, by + bh + 0.1, 0.13, 0.13, fill=c, line=None)
        B.txt(sl, lx + 0.17, by + bh + 0.03, 1.3, 0.26, "%s %d" % (lab, n), size=9, color=B.MUTED,
              anchor=MSO_ANCHOR.MIDDLE)
        lx += 1.42
    # tiêu chí liên quan chatbot và tư vấn
    srows = [["Tiêu chí", "n", "Mean", "Mức 4–5"],
             ["Cảnh báo kết hợp thành phần (B8)", "64", "4,39", "90,6%"],
             ["Lý do gợi ý sản phẩm (B5)", "64", "4,31", "89,1%"],
             ["Câu trả lời chatbot hữu ích (B6)", "64", "4,22", "85,9%"],
             ["Tự tra cứu qua chatbot (B7)", "54", "3,96", "74,1%"],
             ["Tốc độ phản hồi chatbot (C2)", "64", "3,97", "75,0%"],
             ["Sẵn sàng tiếp tục sử dụng (B15)", "64", "4,31", "85,9%"]]
    table(sl, X2 + PAD, Y0 + 2.62, [3.28, 0.6, 0.8, 1.0], srows, 0.36, [L, C, C, C], size=10.5, bold_col=None)
    return sl


if __name__ == "__main__":
    prs = Presentation()
    prs.slide_width, prs.slide_height = Inches(13.333), Inches(7.5)
    s_eval_chat_v1(prs, 9)
    prs.save(OUT)
    print("saved", OUT)
