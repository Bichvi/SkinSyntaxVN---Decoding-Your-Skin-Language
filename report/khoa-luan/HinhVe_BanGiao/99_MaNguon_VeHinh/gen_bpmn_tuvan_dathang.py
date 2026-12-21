# -*- coding: utf-8 -*-
"""Sơ đồ BPMN gộp: tư vấn sản phẩm rồi đặt hàng qua chatbot (cùng kiểu với gen_bpmn_doc.py).
    python gen_bpmn_tuvan_dathang.py <thư_mục_ra>
    python render_drawio.py <thư_mục_ra> 1.5
"""
import html
import json
import os
import sys

from gen_bpmn_doc import Dia, VIEWER

NAME = "BPMN_Quy_trinh_tu_van_va_dat_hang_qua_chatbot"


def build():
    D = Dia("Tư vấn và đặt hàng qua chatbot",
            [("Khách hàng", 540), ("Chatbot Syna", 820), ("Hệ thống bán hàng", 640)], 165)
    X, Y, fl = D.X, D.Y, D.edge
    M, S = 150, -215                     # cột chính và cột phụ trong lane Chatbot
    LOOP = -250                          # đường quay lại sát mép trái lane Khách hàng

    # ---------------- Giai đoạn tư vấn
    D.start("s", X(0), Y(0))
    D.task("k1", X(0), Y(1), "Gửi nhu cầu tư vấn", w=360)
    D.task("h1", X(2), Y(1), "Lấy ngữ cảnh, hồ sơ da nếu có", w=440)
    D.task("c1", X(1, M), Y(2), "Xác định nhu cầu và điều kiện", w=340)
    D.gw("g1", X(1, M), Y(3), "Đủ thông tin?", "tr")
    D.task("k2", X(0), Y(3), "Bổ sung thông tin được hỏi", w=360)
    D.task("h2", X(2), Y(4), "Truy xuất kiến thức hoặc sản phẩm", w=440)
    D.gw("g2", X(2), Y(5), "Có dữ liệu\nphù hợp?", "r")
    D.task("c2", X(1, S), Y(5), "Nêu thông tin còn thiếu, hỏi làm rõ", w=300)
    D.task("h3", X(2), Y(6), "Lọc theo yêu cầu; đối chiếu thành phần", w=440)
    D.task("c3", X(1, M), Y(7), "Soạn tư vấn, nêu lý do và giới hạn", w=340)
    D.task("k3", X(0), Y(8), "Xem tư vấn và sản phẩm gợi ý", w=360)
    D.gw("g3", X(0), Y(9), "Muốn mua?", "br")
    D.end("e1", X(0, -175), Y(9), pos="b")

    # ---------------- Giai đoạn đặt hàng
    D.gw("g4", X(2), Y(10), "Đã đăng\nnhập?", "r")
    D.task("c4", X(1, M), Y(10), "Yêu cầu đăng nhập", w=340)
    D.task("k4", X(0), Y(10), "Đăng nhập tài khoản", w=360)
    D.gw("m2", X(1, M), Y(11))
    D.task("c5", X(1, M), Y(12), "Hỏi thông tin còn thiếu", w=340)
    D.task("k5", X(0), Y(12), "Cung cấp số lượng, giao hàng", w=360)
    D.task("h4", X(2), Y(13), "Kiểm tra dữ liệu và lập đơn nháp", w=440)
    D.task("k6", X(0), Y(14), "Xem đơn nháp", w=360)
    D.gw("g5", X(0), Y(15), "Đồng ý\nđặt hàng?", "tr")
    D.nodes["e2"] = dict(kind="end", cx=X(0, -175), cy=Y(15), w=46, h=46, text="")
    D.text(X(0, -175), Y(15) - 70, "Dừng\nđặt hàng", "c", italic=False)
    D.task("h5", X(2), Y(15), "Gửi mã OTP qua email", w=440)
    D.task("k7", X(0), Y(16), "Nhập mã OTP, gửi xác nhận", w=360)
    D.task("h6", X(2), Y(17), "Kiểm tra phiên, đơn nháp và OTP", w=440)
    D.gw("g6", X(2), Y(18), "OTP hợp lệ?", "r")
    D.task("c6", X(1, M), Y(18), "Báo lỗi, yêu cầu nhập hoặc gửi lại mã", w=340)
    D.task("h7", X(2), Y(19), "Đối chiếu lại giá, tồn kho và ưu đãi", w=440)
    D.gw("g7", X(2), Y(20), "Dữ liệu khớp?", "r")
    D.task("c7", X(1, M), Y(20), "Cập nhật nháp; yêu cầu xác nhận lại", w=340)
    D.task("h8", X(2), Y(21), "Tạo đơn và cập nhật giỏ hàng", w=440)
    D.task("c8", X(1, M), Y(22), "Trả mã đơn và hướng dẫn thanh toán", w=340)
    D.end("e3", X(0), Y(22), pos="b")

    # ---------------- Luồng tư vấn
    fl("s", "b", "k1", "t")
    fl("k1", "r", "h1", "l")
    fl("h1", "b", "c1", "r", via=[(X(2), Y(2))])
    fl("c1", "b", "g1", "t")
    fl("g1", "l", "k2", "r", **D.side("g1", "l", "Chưa"))
    fl("k2", "t", "c1", "l", via=[(X(0), Y(2))])
    fl("g1", "b", "h2", "l", via=[(X(1, M), Y(4))], label="Đủ", at=(X(1, M) + 14, Y(3.55)))
    fl("h2", "b", "g2", "t")
    fl("g2", "l", "c2", "r", **D.side("g2", "l", "Không"))
    fl("c2", "l", "k2", "b", via=[(X(0), Y(5))])
    fl("g2", "b", "h3", "t", **D.down("g2", "h3", "Có"))
    fl("h3", "b", "c3", "r", via=[(X(2), Y(7))])
    fl("c3", "b", "k3", "r", via=[(X(1, M), Y(8))])
    fl("k3", "b", "g3", "t")
    fl("g3", "l", "e1", "r", **D.side("g3", "l", "Không"))
    fl("g3", "r", "g4", "t", via=[(X(2), Y(9))], **D.side("g3", "r", "Có"))

    # ---------------- Luồng đặt hàng
    fl("g4", "l", "c4", "r", **D.side("g4", "l", "Chưa"))
    fl("c4", "l", "k4", "r")
    fl("k4", "b", "m2", "l", via=[(X(0), Y(11))])
    fl("g4", "b", "m2", "r", via=[(X(2), Y(11))], label="Rồi", at=(X(2) + 14, Y(10.55)))
    fl("m2", "b", "c5", "t")
    fl("c5", "l", "k5", "r")
    fl("k5", "b", "h4", "l", via=[(X(0), Y(13))])
    fl("h4", "b", "k6", "r", via=[(X(2), Y(14))])
    fl("k6", "b", "g5", "t")
    fl("g5", "l", "e2", "r", **D.side("g5", "l", "Không", below=True))
    fl("g5", "r", "h5", "l", **D.side("g5", "r", "Có", below=True))
    fl("h5", "b", "k7", "r", via=[(X(2), Y(16))])
    fl("k7", "b", "h6", "l", via=[(X(0), Y(17))])
    fl("h6", "b", "g6", "t")
    fl("g6", "l", "c6", "r", **D.side("g6", "l", "Không"))
    fl("c6", "l", "k7", "b", via=[(X(0, -100), Y(18))], do=-100)
    fl("g6", "b", "h7", "t", **D.down("g6", "h7", "Có"))
    fl("h7", "b", "g7", "t")
    fl("g7", "l", "c7", "r", **D.side("g7", "l", "Không"))
    fl("c7", "l", "k6", "l", via=[(X(0, LOOP), Y(20)), (X(0, LOOP), Y(14))])
    fl("g7", "b", "h8", "t", **D.down("g7", "h8", "Có"))
    fl("h8", "b", "c8", "r", via=[(X(2), Y(22))])
    fl("c8", "l", "e3", "r")
    return D


if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    D = build()
    D.kiem_tra(NAME)
    bottom = max([n["cy"] + n["h"] / 2 for n in D.nodes.values()] + [t["y"] + t["h"] for t in D.texts])
    H = int(bottom + 30)
    xml = D.xml(H)
    open(os.path.join(out, NAME + ".drawio"), "w", encoding="utf-8").write(xml)
    cfg = {"xml": xml, "toolbar": "", "nav": False, "resize": False, "border": 0, "zoom": 1,
           "highlight": "none", "lightbox": False}
    page = ('<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#fff}</style>'
            f'</head><body><div class="mxgraph" style="width:{D.W + 20}px;height:{H + 20}px" '
            f'data-mxgraph="{html.escape(json.dumps(cfg))}"></div><script src="{VIEWER}"></script></body></html>')
    open(os.path.join(out, NAME + ".html"), "w", encoding="utf-8").write(page)
    json.dump({NAME: (D.W + 20, H + 160)}, open(os.path.join(out, "sizes.json"), "w"), indent=1)
