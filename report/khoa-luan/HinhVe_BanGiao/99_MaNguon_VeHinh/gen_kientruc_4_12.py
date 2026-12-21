# -*- coding: utf-8 -*-
"""Vẽ lại Hình 4.12a, 4.12b, 4.12c (mục 4.3.2, chatbot Syna) theo kiến trúc phân tầng, cùng khung với 4.11.
Số trong vòng tròn đen khớp với thứ tự bước trong phần chữ. Nét đứt là nhánh điều kiện, cache hoặc fallback.
Chạy: python gen_kientruc_4_12.py <thư_mục_ra> [tên_hình ...]"""
import os
import sys

from matplotlib.patches import Rectangle

from diagram import Diagram, ACT, FS
from gen_kientruc_4_11 import badge, dot, note


def lanes(d, names, widths, top, bottom=0.2, head=0.55, left=0.2):
    xs, x0 = [], left
    for name, w in zip(names, widths):
        d.ax.add_patch(Rectangle((x0, bottom), w, top - bottom, fill=False, ec="#333333", lw=0.9))
        d.ax.add_patch(Rectangle((x0, top - head), w, head, fc="#f5f5f5", ec="#333333", lw=0.9))
        d.ax.text(x0 + w / 2, top - head / 2, name, ha="center", va="center", fontsize=FS + 0.5, weight="bold")
        xs.append(x0 + w / 2)
        x0 += w
    return xs


STD = ["Frontend", "Backend PHP (BFF)", "AI Service (Flask)", "Data layer"]


# ---------------------------------------------------------------- 4.12a
def fig_a():
    d = Diagram(16.2, 12.6)
    FE, PHP, AI, DB = lanes(d, STD, [3.9, 3.9, 3.9, 4.1], top=12.4, bottom=0.6)
    d.ymin = 0.4
    d.box("fe", FE, 10.9, "Customer gửi message\n(chat widget)", w=3.2, h=0.9)
    d.box("out", FE, 1.6, "Chat widget hiển thị\ntoken, product cards", w=3.2, h=0.9)
    d.box("ctl", PHP, 10.9, "ChatAgentController\nOrigin, session, rate limit\nký agent token theo scope", w=3.3, h=1.2)
    d.box("api", PHP, 5.0, "Internal API\ncart, draft, order", w=3.3, h=0.8)
    d.box("rel", PHP, 1.6, "ChatSseRelay\nrelay SSE, áp cart effect", w=3.3, h=0.8)
    d.box("ent", AI, 10.9, "Agent graph (LangGraph)\nnhận request nội bộ", w=3.0, h=0.8)
    d.box("ld", AI, 9.5, "Nạp context:\nhistory, conversation state", w=3.0, h=0.8)
    d.box("rt", AI, 8.0, "route: checkout fast path", w=3.0, h=0.6)
    d.box("rr", AI, 6.6, "Router LLM\nphân loại intent queue", w=3.0, h=0.8)
    d.box("ag", 8.95, 5.0, "Agent node\nLLM + tools", w=1.75, h=0.8)
    d.box("lg", 10.9, 5.0, "Legacy handler\nRAG pipeline", w=1.75, h=0.8)
    d.box("gd", AI, 3.4, "Grounding: sửa giá,\nchặn cam kết sai", w=3.0, h=0.8)
    d.box("fn", AI, 1.6, "finish: lưu state, message\nstream SSE", w=3.0, h=0.8)
    d.db("rd", DB, 10.2, "Redis\nconversation state", w=2.6, h=1.2, style=ACT)
    d.db("mg", DB, 8.4, "MongoDB\nchat history", w=2.6, h=1.2, style=ACT)
    R = DB - 1.3

    d.line([(3.75, 10.9), (4.4, 10.9)]); badge(d, 4.07, 11.22, 1)
    d.line([(7.7, 10.9), (8.45, 10.9)]); badge(d, 8.07, 11.22, 2)
    note(d, 7.75, 10.55, "internal secret", va="top")
    d.line([(AI, 10.5), (AI, 9.9)])
    d.line([(11.45, 9.75), (R, 9.75)]); badge(d, 11.95, 9.75, 3); note(d, 12.2, 9.81, "GET state")
    d.line([(11.45, 9.25), (12.25, 9.25), (12.25, 8.4), (R, 8.4)]); note(d, 12.35, 8.75, "đọc history")
    d.line([(AI, 9.1), (AI, 8.3)]); badge(d, AI + 0.3, 8.7, 4)
    d.line([(11.45, 8.0), (11.8, 8.0), (11.8, 1.75), (11.45, 1.75)], dashed=True)
    note(d, 11.72, 7.6, "checkout\nxử lý xong", ha="right", va="top")
    d.line([(AI, 7.7), (AI, 7.0)]); badge(d, AI + 0.3, 7.35, 5)
    d.line([(AI, 6.2), (AI, 5.85), (8.95, 5.85), (8.95, 5.4)])
    d.line([(AI, 5.85), (10.9, 5.85), (10.9, 5.4)])
    note(d, 10.05, 5.92, "theo intent")
    d.line([(8.075, 5.0), (7.7, 5.0)]); badge(d, 7.9, 5.32, 6); note(d, 6.05, 4.5, "tool call qua agent token", ha="center", va="top")
    d.line([(8.95, 4.6), (8.95, 3.8)]); d.line([(10.9, 4.6), (10.9, 3.8)]); badge(d, 9.3, 4.2, 6)
    d.line([(AI, 3.0), (AI, 2.0)])
    d.line([(11.45, 1.45), (15.95, 1.45), (15.95, 10.2), (DB + 1.3, 10.2)]); dot(d, 15.95, 8.4)
    d.line([(15.95, 8.4), (DB + 1.3, 8.4)]); badge(d, 13.2, 1.45, 7); note(d, 13.5, 1.51, "lưu state, message")
    d.line([(8.45, 1.6), (7.7, 1.6)]); badge(d, 8.07, 1.92, 7); note(d, 7.75, 1.25, "SSE", va="top")
    d.line([(4.4, 1.6), (3.75, 1.6)]); badge(d, 4.07, 1.92, 7)
    return d


# ---------------------------------------------------------------- 4.12b
def fig_b():
    d = Diagram(16.2, 12.6)
    names = ["Frontend", "Agent graph (Flask)", "Search Service (Flask)", "Data layer"]
    FE, AG, SS, DB = lanes(d, names, [3.9, 3.9, 3.9, 4.1], top=12.4, bottom=0.6)
    d.ymin = 0.4
    A = 6.25                                                       # ô cột agent rộng 2.9: 4.8..7.7
    d.box("fe", FE, 10.8, "Customer hỏi\nvề sản phẩm", w=3.2, h=0.9)
    d.box("out", FE, 2.6, "Chat widget:\nanswer, product cards", w=3.2, h=0.9)
    d.box("rr", A, 10.8, "Router intent\n(Hình 4.12a)", w=2.9, h=0.8)
    d.box("tl", A, 8.6, "Tool search_products\nquery, skin type,\nconcerns, brand", w=2.9, h=1.1)
    d.box("hy", A, 5.3, "Hydrate product facts\ngiá, tồn kho, cards", w=2.9, h=0.9)
    d.box("an", A, 2.6, "LLM: ghép context, history,\nprofile; grounding giá", w=2.9, h=0.9)
    d.box("sv", SS, 8.6, "Search Service\ntạo cache key", w=3.3, h=0.8)
    d.box("sm", SS, 6.9, "BM25 + query embedding\nhợp nhất bằng RRF", w=3.3, h=0.8)
    d.box("rk", SS, 5.3, "Ranking, dedupe\nSET cache khi không degraded", w=3.3, h=0.8)
    d.db("rd", DB, 10.3, "Redis", w=2.6, h=1.4, style=ACT)
    d.db("ch", DB, 6.9, "ChromaDB", w=2.6, h=1.0, style=ACT)
    d.db("mg", DB, 3.9, "MongoDB\nproduct facts", w=2.6, h=1.2, style=ACT)
    d.db("neo", DB, 1.5, "Neo4j", w=2.6, h=1.0, style=ACT)
    L = DB - 1.3

    d.line([(3.75, 10.8), (4.8, 10.8)]); badge(d, 4.27, 11.12, 1)
    d.line([(7.7, 10.95), (L, 10.95)], dashed=True); badge(d, 8.3, 10.95, 1)
    note(d, 8.6, 11.01, "câu hỏi chung: response cache (hit trả ngay)")
    d.line([(A, 10.4), (A, 9.15)]); badge(d, A + 0.3, 9.78, 2); note(d, A + 0.6, 9.78, "cần tìm sản phẩm", va="center")
    d.line([(4.8, 8.3), (0.35, 8.3), (0.35, 1.5), (L, 1.5)]); badge(d, 2.4, 8.3, 3)
    note(d, 8.6, 1.56, "filter khớp vocabulary: Cypher")
    d.line([(7.7, 8.6), (8.3, 8.6)]); badge(d, 8.0, 8.92, 4); note(d, 7.75, 8.25, "timeout", va="top")
    d.line([(11.6, 8.75), (12.3, 8.75), (12.3, 9.9), (L, 9.9)]); badge(d, 12.3, 9.3, 4)
    note(d, 12.55, 9.3, "GET cache key\nhit: trả sections", va="center")
    d.line([(SS, 8.2), (SS, 7.3)], dashed=True); badge(d, SS + 0.3, 7.75, 5); note(d, SS + 0.6, 7.75, "cache miss", va="center")
    d.line([(11.6, 6.9), (L, 6.9)]); note(d, 11.68, 6.95, "vector search")
    d.line([(SS, 6.5), (SS, 5.7)]); badge(d, SS + 0.3, 6.1, 5)
    d.line([(11.6, 5.45), (12.3, 5.45), (12.3, 10.1), (L, 10.1)], dashed=True)
    d.line([(8.3, 5.3), (7.7, 5.3)]); badge(d, 8.0, 5.62, 6)
    d.line([(7.7, 4.95), (8.6, 4.95), (8.6, 3.9), (L, 3.9)]); badge(d, 9.0, 3.9, 6); note(d, 9.3, 3.96, "đọc giá, tồn kho")
    d.line([(A, 4.85), (A, 3.05)])
    d.line([(4.8, 2.6), (3.75, 2.6)]); badge(d, 4.27, 2.92, 7); note(d, 4.0, 2.25, "SSE", va="top")
    return d


# ---------------------------------------------------------------- 4.12c
def fig_c():
    d = Diagram(17.8, 12.6)
    FE, PHP, AI, DB = lanes(d, STD, [3.6, 4.6, 3.6, 5.4], top=12.4, bottom=0.8)    # 0.2|3.8|8.4|12.0|17.4
    d.ymin = 0.6
    PL, PR = PHP - 1.9, PHP + 1.9
    XE, XM = 13.5, 16.1
    d.box("ag", AI, 10.8, "Agent node\ntool prepare_order_draft", w=3.0, h=0.8)
    d.box("api", PHP, 10.8, "Internal API\nagent token, scope draft:create,\nowner", w=3.8, h=1.1)
    d.box("dr", PHP, 9.1, "ChatDraftService\npreview: giá, tồn kho,\nvoucher, phí ship", w=3.8, h=1.1)
    d.box("card", FE, 7.5, "Draft card\ntrong khung chat", w=3.0, h=0.9)
    d.box("f1", FE, 5.9, "Bấm xác nhận\nyêu cầu OTP", w=3.0, h=0.9)
    d.box("otp", PHP, 5.9, "sendOtp: tạo OTP\nlưu OTP hash trong session", w=3.8, h=0.9)
    d.box("f2", FE, 4.2, "Nhập OTP: draft ID,\nOTP, CSRF token", w=3.0, h=0.9)
    d.box("cf", PHP, 4.2, "confirm: CSRF, rate limit\nverify OTP", w=3.8, h=0.9)
    d.box("cs", PHP, 2.4, "ChatOrderConfirmService\nkiểm tra lại draft, giá, tồn kho,\nvoucher, phí ship", w=3.8, h=1.2)
    d.box("res", FE, 2.4, "Kết quả: order\nhoặc draft mới", w=3.0, h=0.9)
    d.box("em", XE, 5.9, "Email service\n(SMTP)", w=2.2, h=0.9)
    d.db("mg", XM, 6.0, "MongoDB\n\nchat_order_drafts\n\norders", w=2.0, h=9.0, style=ACT)
    ML = XM - 1.0

    d.line([(AI - 1.5, 10.8), (PR, 10.8)]); badge(d, 8.75, 11.12, 1)
    d.line([(PHP, 10.25), (PHP, 9.65)]); badge(d, PHP + 0.3, 9.95, 2)
    d.line([(PR, 9.1), (ML, 9.1)]); badge(d, 8.8, 9.1, 2); note(d, 9.1, 9.16, "insert draft")
    d.line([(PR, 8.75), (AI, 8.75), (AI, 10.4)]); note(d, AI + 0.1, 9.3, "draft ID,\npreview", va="center")
    d.line([(AI + 0.6, 10.4), (AI + 0.6, 7.5), (1.7 + 1.5 + 0.2, 7.5)]); badge(d, 9.5, 7.5, 3)
    note(d, 4.2, 7.56, "draft card qua SSE (ChatSseRelay)")
    d.line([(FE, 7.05), (FE, 6.35)])
    d.line([(FE + 1.5, 5.9), (PL, 5.9)]); badge(d, 4.2, 6.22, 4)
    d.line([(PR, 5.9), (XE - 1.1, 5.9)]); badge(d, 8.8, 5.9, 4); note(d, 9.1, 5.96, "gửi OTP qua email")
    d.line([(FE, 5.45), (FE, 4.65)])
    d.line([(FE + 1.5, 4.2), (PL, 4.2)]); badge(d, 4.2, 4.52, 5)
    d.line([(PHP, 3.75), (PHP, 3.0)]); badge(d, PHP + 0.3, 3.38, 6)
    d.line([(PR, 2.55), (ML, 2.55)]); badge(d, 8.8, 2.55, 7); note(d, 9.1, 2.61, "hợp lệ: tạo order")
    d.line([(PR, 2.1), (9.4, 2.1), (9.4, 1.2), (ML, 1.2)], dashed=True)
    note(d, 9.6, 1.26, "dữ liệu đổi: draft mới")
    d.line([(PL, 2.4), (FE + 1.5, 2.4)]); badge(d, 4.2, 2.72, 7)
    return d


FIGS = {
    "Hinh_4.12a_Kien_truc_tong_the_chatbot_Syna": fig_a,
    "Hinh_4.12b_Kien_truc_cache_va_hybrid_retrieval_cua_chatbot": fig_b,
    "Hinh_4.12c_Kien_truc_tich_hop_dat_hang_qua_chatbot_Syna": fig_c,
}

if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    for name in sys.argv[2:] or list(FIGS):
        FIGS[name]().save(os.path.join(out, name + ".png"))
    print("xong", out)
