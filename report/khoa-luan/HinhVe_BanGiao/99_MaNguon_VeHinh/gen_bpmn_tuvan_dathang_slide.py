# -*- coding: utf-8 -*-
"""BPMN cho MỘT slide 16:9: tư vấn và đặt hàng qua chatbot, chia 2 dải nối bằng sự kiện liên kết "A".

Dải 1: tư vấn, đăng nhập, lập đơn nháp. Dải 2: xem đơn nháp, OTP, tạo đơn.
Căn cứ code: ai-service-flask/agent_graph/prompts.py, tools.py (search_products, check_conflicts chạy phía AI;
get_checkout_defaults, prepare_order_draft gọi PHP); backend/app/controllers/ChatAgentController.php (sendOtp,
confirm) và backend/app/services/ChatOrderConfirmService.php (đối chiếu, lập nháp mới, tạo đơn, bước thanh toán).
    python gen_bpmn_tuvan_dathang_slide.py <thư_mục_ra>
"""
import html
import json
import os
import re
import subprocess
import sys

from PIL import Image, ImageChops, ImageFont

import gen_bpmn_ngang as G

G.TASK_FS, G.LBL_FS = 30, 26
G.TTF = ImageFont.truetype("C:/Windows/Fonts/times.ttf", G.TASK_FS)
G.TTF_I = ImageFont.truetype("C:/Windows/Fonts/timesi.ttf", G.LBL_FS)
G.S_TASK = G.S_TASK.replace("fontSize=36", f"fontSize={G.TASK_FS}")
G.S_LANE = G.S_LANE.replace("fontSize=36", "fontSize=28")
_wrap = G.wrap_lines
G.wrap_lines = lambda text, width, font=None: _wrap(text, width, G.TTF)

S_THROW = ("shape=mxgraph.bpmn.event;html=1;perimeter=ellipsePerimeter;outlineConnect=0;aspect=fixed;"
           "outline=throwing;symbol=link;fillColor=#FFFFFF;strokeColor=#000000;strokeWidth=2;")
S_CATCH = S_THROW.replace("outline=throwing", "outline=catching")
LANES = ["Khách hàng", "Chatbot Syna", "Hệ thống"]
NAME = "BPMN_Slide_Quy_trinh_tu_van_va_dat_hang_qua_chatbot"
CHROME = r"C:\Program Files\Google\Chrome\Application\chrome.exe"


def gwl(D, nid, x, y, name, pos):
    """Cổng có nhãn một dòng: b = dưới, t = trên, lt = trên bên trái."""
    at = {"b": ((x, y + 52), "c"), "t": ((x, y - 52), "c"), "lt": ((x - 38, y - 42), "r")}[pos]
    D.gw(nid, x, y, name, at[0], at[1])


def band1():
    D = G.Dia("Phần 1: Tư vấn và lập đơn nháp", list(zip(LANES, (230, 290, 190))))
    KA, KB, CA, CB, H = 40, 150, 315, 450, 620
    T, fl = D.task, D.edge
    D.start("s", 150, KB)
    T("k1", 310, KB, "Gửi tin nhắn tư vấn", w=200)
    T("h0", 310, H, "Chuyển tin kèm hồ sơ da, giỏ hàng", w=240)
    T("c1", 540, CB, "Phân loại ý định", w=190)
    gwl(D, "g1", 730, CB, "Đủ thông tin?", "b")
    T("c2", 730, CA, "Hỏi thêm một câu", w=170)
    gwl(D, "g2", 960, CB, "Cần đi khám?", "b")
    T("c3", 960, CA, "Khuyên gặp bác sĩ, gợi ý dịu nhẹ", w=240)
    T("c4", 1200, CB, "Tìm sản phẩm, kiểm tra xung đột", w=220)
    T("c5", 1450, CB, "Soạn tư vấn kèm thẻ sản phẩm", w=220)
    T("k3", 1450, KB, "Xem tư vấn, sản phẩm", w=186)
    gwl(D, "g3", 1640, KB, "Muốn mua?", "b")
    D.nodes["e1"] = dict(kind="end", cx=1640, cy=KA, w=G.EV, h=G.EV, text="")
    D.text(1675, KA, "Kết thúc", "l", italic=False)
    T("k4", 1820, KB, "Nhắn muốn đặt mua", w=190)
    gwl(D, "g4", 1820, CB, "Đã đăng nhập?", "lt")
    T("k5", 2020, KB, "Đăng nhập", w=150)
    T("h1", 1820, H, "Trả địa chỉ, thanh toán gần nhất", w=250)
    T("c7", 2240, CB, "Đề xuất địa chỉ, hỏi thanh toán", w=230)
    T("k6", 2240, KB, "Xác nhận địa chỉ, chọn thanh toán", w=230)
    T("h2", 2450, H, "Lập đơn nháp 10 phút, áp voucher", w=230)
    D.nodes["la"] = dict(kind="end", cx=2650, cy=H, w=G.EV, h=G.EV, text="")
    D.text(2650, H + 51, "A", "c", italic=False, bold=True)

    fl("s", "r", "k1", "l")
    fl("k1", "b", "h0", "t")
    fl("h0", "r", "c1", "b", via=[(540, H)])
    fl("c1", "r", "g1", "l")
    fl("g1", "t", "c2", "b", label="Chưa", at=(742, CB - 55))
    fl("c2", "t", "k1", "t", via=[(730, KA), (310, KA)])
    fl("g1", "r", "g2", "l", label="Đủ", at=(845, CB - 22), align="c")
    fl("g2", "t", "c3", "b", label="Có", at=(948, CB - 55), align="r")
    fl("c3", "r", "c4", "t", via=[(1200, CA)])
    fl("g2", "r", "c4", "l", label="Không", at=(1046, CB - 22), align="c")
    fl("c4", "r", "c5", "l")
    fl("c5", "t", "k3", "b")
    fl("k3", "r", "g3", "l")
    fl("g3", "t", "e1", "b", label="Không", at=(1630, 86), align="r")
    fl("g3", "r", "k4", "l", label="Có", at=(1700, KB - 22), align="c")
    fl("k4", "b", "g4", "t")
    fl("g4", "r", "k5", "b", via=[(2020, CB)], label="Chưa", at=(1915, CB - 22), align="c")
    fl("k5", "t", "k4", "t", via=[(2020, KA), (1820, KA)])
    fl("g4", "b", "h1", "t", label="Rồi", at=(1832, 546))
    fl("h1", "r", "c7", "b", via=[(2240, H)])
    fl("c7", "t", "k6", "b")
    fl("k6", "r", "h2", "t", via=[(2450, KB)])
    fl("h2", "r", "la", "l")
    return D


def band2():
    D = G.Dia("Phần 2: Xác nhận OTP và tạo đơn", list(zip(LANES, (230, 200, 320))))
    KA, KB, C, HA, HB = 40, 150, 330, 525, 680
    T, fl = D.task, D.edge
    D.nodes["lc"] = dict(kind="start", cx=150, cy=HA, w=G.EV, h=G.EV, text="")
    D.text(150, HA + 51, "A", "c", italic=False, bold=True)
    T("k7", 320, KB, "Xem thẻ đơn nháp", w=200)
    gwl(D, "g6", 510, KB, "Cần sửa?", "t")
    T("c8", 510, C, "Lập lại đơn nháp theo tin nhắn", w=230)
    T("k8", 740, KB, "Bấm Gửi mã", w=160)
    T("h3", 740, HA, "Gửi OTP qua email (5 phút)", w=220)
    T("k9", 970, KB, "Nhập OTP, bấm Xác nhận", w=220)
    D.gw("g7", 1180, HA, "OTP\nhợp lệ?", (1218, HA - 46), "l")
    T("h4", 1440, HA, "Đối chiếu giá, tồn kho, voucher", w=220)
    gwl(D, "g8", 1640, HA, "Dữ liệu khớp?", "t")
    T("h6", 1900, HA, "Lập đơn nháp mới theo giá hiện tại", w=250)
    T("h5", 1640, HB, "Tạo đơn, bớt món khỏi giỏ", w=220)
    T("h7", 1900, HB, "Trả mã đơn và bước thanh toán", w=220)
    T("k10", 2120, KB, "Xem mã đơn, thanh toán (COD / QR)", w=240)
    D.end("e2", 2320, KB)

    fl("lc", "r", "k7", "b", via=[(270, HA)], do=-50)
    fl("k7", "r", "g6", "l")
    fl("g6", "b", "c8", "t", label="Có", at=(522, 210))
    fl("c8", "l", "k7", "b", via=[(360, C)], do=40)
    fl("g6", "r", "k8", "l", label="Không", at=(600, KB + 22), align="c")
    fl("k8", "b", "h3", "t")
    fl("h3", "r", "k9", "b", via=[(940, HA)], do=-30)
    fl("k9", "r", "g7", "t", via=[(1180, KB)])
    fl("g7", "b", "k9", "b", via=[(1180, HB), (1020, HB)], do=50, label="Không", at=(1192, HB - 50))
    fl("g7", "r", "h4", "l", label="Có", at=(1235, HA + 22), align="c")
    fl("h4", "r", "g8", "l")
    fl("g8", "r", "h6", "l", label="Không", at=(1720, HA + 22), align="c")
    fl("h6", "t", "k9", "t", via=[(1900, KA), (970, KA)])
    fl("g8", "b", "h5", "t", label="Có", at=(1652, (HA + HB) / 2))
    fl("h5", "r", "h7", "l")
    fl("h7", "r", "k10", "b", via=[(2120, HB)])
    fl("k10", "r", "e2", "l")
    return D


def render(D, out, name):
    D.kiem_tra(name)
    right = max([n["cx"] + n["w"] / 2 for n in D.nodes.values()] + [t["x"] + t["w"] for t in D.texts])
    W = int(right + 24)
    xml = D.xml(W)
    for nid, st in (("la", S_THROW), ("lc", S_CATCH)):
        xml = re.sub(rf'(<mxCell id="{nid}" value="[^"]*" style=")[^"]*', lambda m: m.group(1) + st, xml)
    open(os.path.join(out, name + ".drawio"), "w", encoding="utf-8").write(xml)
    cfg = {"xml": xml, "toolbar": "", "nav": False, "resize": False, "border": 0, "zoom": 1,
           "highlight": "none", "lightbox": False}
    page_path = os.path.abspath(os.path.join(out, name + ".html"))
    open(page_path, "w", encoding="utf-8").write(
        '<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#fff}</style>'
        f'</head><body><div class="mxgraph" style="width:{W + 20}px;height:{D.H + 20}px" '
        f'data-mxgraph="{html.escape(json.dumps(cfg))}"></div><script src="{G.VIEWER}"></script></body></html>')
    raw = os.path.abspath(os.path.join(out, name + "_raw.png"))
    subprocess.run([CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars", "--force-device-scale-factor=1",
                    f"--window-size={W + 20},{D.H + 160}", "--virtual-time-budget=15000", f"--screenshot={raw}",
                    "file:///" + page_path.replace("\\", "/")], check=True, capture_output=True, timeout=180)
    im = Image.open(raw).convert("RGB")
    os.remove(raw)
    bb = ImageChops.difference(im, Image.new("RGB", im.size, "white")).getbbox()
    return im.crop(bb)


if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    a = render(band1(), out, NAME + "_Phan1")
    b = render(band2(), out, NAME + "_Phan2")
    gap, pad = 36, 12
    W = max(a.width, b.width) + 2 * pad
    im = Image.new("RGB", (W, a.height + b.height + gap + 2 * pad), "white")
    im.paste(a, (pad, pad))
    im.paste(b, (pad, pad + a.height + gap))
    im.save(os.path.join(out, NAME + ".png"), dpi=(200, 200))
    print(im.size, round(im.width / im.height, 2))
