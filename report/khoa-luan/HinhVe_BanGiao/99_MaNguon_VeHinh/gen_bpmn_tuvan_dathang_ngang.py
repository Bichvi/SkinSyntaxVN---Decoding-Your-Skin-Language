# -*- coding: utf-8 -*-
"""BPMN nằm ngang (cho slide): tư vấn rồi đặt hàng qua chatbot, theo đúng luồng trong code.

Căn cứ: ai-service-flask/agent_graph/prompts.py (tư vấn, hỏi tối đa 1 câu, dấu hiệu cần đi khám,
khách chưa đăng nhập, get_checkout_defaults, prepare_order_draft lập đơn nháp 10 phút, chatbot không tạo đơn);
backend/app/controllers/ChatAgentController.php (sendOtp: khách bấm Gửi mã, OTP qua email;
confirm: kiểm tra OTP) và backend/app/services/ChatOrderConfirmService.php (đối chiếu giá, tồn kho, voucher;
lệch thì lập đơn nháp mới, OTP chuyển sang đơn mới; khớp thì tạo đơn, bớt món khỏi giỏ, trả bước thanh toán).
    python gen_bpmn_tuvan_dathang_ngang.py <thư_mục_ra>
    python render_drawio.py <thư_mục_ra> 1
"""
import html
import json
import os
import sys

from PIL import ImageFont

import gen_bpmn_ngang as G

# chữ nhỏ hơn bản in để sơ đồ gọn ngang
G.TASK_FS, G.LBL_FS = 30, 26
G.TTF = ImageFont.truetype("C:/Windows/Fonts/times.ttf", G.TASK_FS)
G.TTF_I = ImageFont.truetype("C:/Windows/Fonts/timesi.ttf", G.LBL_FS)
G.S_TASK = G.S_TASK.replace("fontSize=36", f"fontSize={G.TASK_FS}")
_wrap = G.wrap_lines
G.wrap_lines = lambda text, width, font=None: _wrap(text, width, G.TTF)

NAME = "BPMN_Ngang_Quy_trinh_tu_van_va_dat_hang_qua_chatbot"


def build():
    D = G.Dia("Tư vấn và đặt hàng qua chatbot",
              [("Khách hàng", 330), ("Chatbot Syna", 350), ("Hệ thống bán hàng", 360)])
    KA, KB = 85, 235           # lane Khách hàng: hàng đường vòng, hàng chính
    CA, CB = 420, 560          # lane Chatbot
    HA, HB, HC = 800, 950, 1025  # lane Hệ thống, HC là hành lang đường vòng
    T, E, fl = D.task, D.end, D.edge

    # ---------------- Tư vấn
    D.start("s", 170, KB)
    T("k1", 340, KB, "Gửi tin nhắn tư vấn", w=200)
    T("c1", 340, CB, "Phân loại ý định; đọc hồ sơ da, giỏ", w=220)
    D.gw("g1", 560, CB, "Đủ thông\ntin?", (560, CB + 74))
    T("c2", 560, CA, "Hỏi thêm một câu", w=180)
    D.gw("g2", 790, CB, "Cần đi\nkhám?", (790, CB + 74))
    T("c3", 790, CA, "Khuyên gặp bác sĩ, gợi ý dịu nhẹ", w=240)
    T("c4", 1060, CB, "Tìm sản phẩm, kiểm tra xung đột", w=230)
    T("c5", 1330, CB, "Soạn tư vấn kèm thẻ sản phẩm", w=230)
    T("k3", 1330, KB, "Xem tư vấn và sản phẩm", w=220)
    D.gw("g3", 1500, KB, "Muốn mua?", (1535, KB + 62))
    D.nodes["e1"] = dict(kind="end", cx=1500, cy=KA, w=G.EV, h=G.EV, text="")
    D.text(1535, KA, "Kết thúc", "l", italic=False)

    # ---------------- Đăng nhập và thông tin giao hàng
    T("k4", 1720, KB, "Nhắn muốn đặt mua", w=200)
    D.gw("g4", 1720, CA, "Đã đăng\nnhập?", (1665, CA + 62), "r")
    T("c6", 1950, CA, "Báo cần đăng nhập, hiện nút", w=220)
    T("k5", 1950, KB, "Đăng nhập", w=170)
    T("h1", 1720, HA, "Trả người nhận, thanh toán gần nhất", w=260)
    D.gw("g5", 2250, CB, "Còn thiếu\nthông tin?", (2290, CB + 60), "l")
    T("c7", 2250, CA, "Hỏi lần lượt món, địa chỉ, thanh toán", w=270)
    T("k6", 2250, KB, "Trả lời", w=150)
    T("h2", 2250, HB, "Lập đơn nháp 10 phút, tự áp voucher", w=260)

    # ---------------- Đơn nháp, OTP, tạo đơn
    T("k7", 2660, KB, "Xem thẻ đơn nháp", w=200)
    D.gw("g6", 2860, KB, "Cần sửa?", (2850, KB - 64))
    T("c8", 2860, CB, "Cập nhật đơn nháp theo tin nhắn", w=240)
    T("k8", 3080, KB, "Bấm Gửi mã", w=170)
    T("h3", 3080, HA, "Gửi OTP qua email (5 phút)", w=220)
    T("k9", 3310, KB, "Nhập OTP, bấm Xác nhận đặt hàng", w=240)
    D.gw("g7", 3540, HA, "OTP hợp lệ?", (3522, HA - 58), "r")
    T("h4", 3770, HA, "Đối chiếu giá, tồn kho, voucher", w=240)
    D.gw("g8", 3990, HA, "Dữ liệu\nkhớp?", (3990, HA - 80))
    T("h6", 4230, HA, "Lập đơn nháp mới theo giá hiện tại", w=220)
    T("h5", 3990, HB, "Tạo đơn, bớt món khỏi giỏ", w=220)
    T("h7", 4250, HB, "Trả mã đơn và bước thanh toán (COD/QR)", w=260)
    T("k10", 4470, KB, "Xem mã đơn, thanh toán", w=200)
    E("e2", 4660, KB)

    # ---------------- Luồng tư vấn
    fl("s", "r", "k1", "l")
    fl("k1", "b", "c1", "t")
    fl("c1", "r", "g1", "l")
    fl("g1", "t", "c2", "b", label="Chưa", at=(572, (CA + CB) / 2 + 9))
    fl("c2", "t", "k1", "t", via=[(560, KA), (340, KA)])
    fl("g1", "r", "g2", "l", label="Đủ", at=(670, CB - 22), align="c")
    fl("g2", "t", "c3", "b", label="Có", at=(802, (CA + CB) / 2 + 9))
    fl("c3", "r", "c4", "t", via=[(1060, CA)])
    fl("g2", "r", "c4", "l", label="Không", at=(842, CB + 22), align="l")
    fl("c4", "r", "c5", "l")
    fl("c5", "t", "k3", "b")
    fl("k3", "r", "g3", "l")
    fl("g3", "t", "e1", "b", label="Không", at=(1512, (KA + KB) / 2))
    fl("g3", "r", "k4", "l", label="Có", at=(1560, KB - 22), align="c")

    # ---------------- Luồng đặt hàng
    fl("k4", "b", "g4", "t")
    fl("g4", "r", "c6", "l", label="Chưa", at=(1795, CA - 22), align="c")
    fl("c6", "t", "k5", "b")
    fl("k5", "t", "k4", "t", via=[(1950, KA), (1720, KA)])
    fl("g4", "b", "h1", "t", label="Rồi", at=(1732, HA - 95))
    fl("h1", "r", "g5", "l", via=[(2160, HA), (2160, CB)])
    fl("g5", "t", "c7", "b", label="Có", at=(2262, (CA + CB) / 2 + 8))
    fl("c7", "t", "k6", "b")
    fl("k6", "r", "g5", "r", via=[(2460, KB), (2460, CB)])
    fl("g5", "b", "h2", "t", label="Không", at=(2262, (CB + HB) / 2 + 30))
    fl("h2", "r", "k7", "b", via=[(2660, HB)])
    fl("k7", "r", "g6", "l")
    fl("g6", "b", "c8", "t", label="Có", at=(2872, (KB + CB) / 2))
    fl("c8", "b", "h2", "b", via=[(2860, HC), (2290, HC)], do=40)
    fl("g6", "r", "k8", "l", label="Không", at=(2940, KB + 22), align="c")
    fl("k8", "b", "h3", "t")
    fl("h3", "r", "k9", "b", via=[(3290, HA)], do=-20)
    fl("k9", "r", "g7", "t", via=[(3540, KB)])
    fl("g7", "b", "k9", "b", via=[(3540, HB), (3360, HB)], do=50,
       label="Không, báo lỗi", at=(3552, HB - 50))
    fl("g7", "r", "h4", "l", label="Có", at=(3605, HA + 22), align="c")
    fl("h4", "r", "g8", "l")
    fl("g8", "r", "h6", "l", label="Không", at=(4070, HA + 22), align="c")
    fl("h6", "t", "k9", "t", via=[(4230, KA), (3310, KA)])
    fl("g8", "b", "h5", "t", label="Có", at=(4002, (HA + HB) / 2))
    fl("h5", "r", "h7", "l")
    fl("h7", "r", "k10", "b", via=[(4470, HB)])
    fl("k10", "r", "e2", "l")
    return D


if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    D = build()
    D.kiem_tra(NAME)
    right = max([n["cx"] + n["w"] / 2 for n in D.nodes.values()] + [t["x"] + t["w"] for t in D.texts])
    W = int(right + 24)
    xml = D.xml(W)
    open(os.path.join(out, NAME + ".drawio"), "w", encoding="utf-8").write(xml)
    cfg = {"xml": xml, "toolbar": "", "nav": False, "resize": False, "border": 0, "zoom": 1,
           "highlight": "none", "lightbox": False}
    page = ('<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#fff}</style>'
            f'</head><body><div class="mxgraph" style="width:{W + 20}px;height:{D.H + 20}px" '
            f'data-mxgraph="{html.escape(json.dumps(cfg))}"></div><script src="{G.VIEWER}"></script></body></html>')
    open(os.path.join(out, NAME + ".html"), "w", encoding="utf-8").write(page)
    json.dump({NAME: (W + 20, D.H + 160)}, open(os.path.join(out, "sizes.json"), "w"), indent=1)
    print(W, D.H)
