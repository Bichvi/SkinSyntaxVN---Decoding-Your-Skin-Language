# -*- coding: utf-8 -*-
"""Sinh 4 sơ đồ BPMN (draw.io) cho mục 3.2 Quy trình nghiệp vụ.
Pool đứng, các lane xếp theo cột, luồng đi từ trên xuống để vừa khổ A4 dọc.
Chạy: python gen_bpmn.py <thư_mục_ra>  -> <ten>.drawio, <ten>.html (dựng PNG bằng render_drawio.py)."""
import html
import json
import os
import sys

FONT = "fontFamily=Arial;fontColor=#000000;"
TASK = ("rounded=1;arcSize=14;whiteSpace=wrap;html=1;spacing=6;fillColor=#DCEFFB;strokeColor=#2C5F7C;"
        "strokeWidth=1.3;fontSize=12;" + FONT)
EVT = ("shape=mxgraph.bpmn.event;html=1;perimeter=ellipsePerimeter;outlineConnect=0;aspect=fixed;"
       "verticalLabelPosition=bottom;verticalAlign=top;align=center;labelBackgroundColor=none;"
       "fillColor=#FFFFFF;strokeColor=#000000;fontSize=11;" + FONT)
GW = ("shape=mxgraph.bpmn.gateway2;html=1;perimeter=rhombusPerimeter;outlineConnect=0;outline=none;symbol=none;"
      "fillColor=#FFF6D5;strokeColor=#9C7A00;strokeWidth=1.3;fontSize=11;" + FONT)
EDGE = ("edgeStyle=orthogonalEdgeStyle;rounded=0;html=1;endArrow=block;endFill=1;endSize=7;strokeColor=#000000;"
        "strokeWidth=1.2;labelBackgroundColor=#FFFFFF;fontSize=11;" + FONT)
POOL = ("swimlane;html=1;horizontal=1;startSize=34;fillColor=#E6E6E6;strokeColor=#000000;fontStyle=1;"
        "swimlaneFillColor=#FFFFFF;fontSize=14;" + FONT)
LANE = ("swimlane;html=1;horizontal=1;startSize=30;fillColor=#F5F5F5;strokeColor=#000000;fontStyle=1;"
        "swimlaneFillColor=#FFFFFF;fontSize=13;" + FONT)
GWLBL = {
    "r": "labelPosition=right;verticalLabelPosition=middle;align=left;verticalAlign=middle;spacingLeft=2;",
    "l": "labelPosition=left;verticalLabelPosition=middle;align=right;verticalAlign=middle;spacingRight=2;",
    "tr": "labelPosition=right;verticalLabelPosition=top;align=left;verticalAlign=bottom;spacingLeft=-14;spacingBottom=-14;",
    "tl": "labelPosition=left;verticalLabelPosition=top;align=right;verticalAlign=bottom;spacingRight=-14;spacingBottom=-14;",
}
X0, Y0 = 10, 10
POOL_H, LANE_H, TOP, ROWH = 34, 30, 34, 86
SIDE = {"b": (0.5, 1), "t": (0.5, 0), "l": (0, 0.5), "r": (1, 0.5)}


class Diagram:
    def __init__(self, name, title, lanes, widths):
        self.name, self.title, self.lanes, self.widths = name, title, lanes, widths
        self.lx, x = [], X0
        for w in widths:
            self.lx.append(x)
            x += w
        self.W = x - X0
        self.nodes, self.edges = {}, []

    def X(self, lane, dx=0):
        return self.lx[lane] + self.widths[lane] / 2 + dx

    def Y(self, row):
        return Y0 + POOL_H + LANE_H + TOP + row * ROWH

    def _add(self, nid, lane, row, dx, w, h, text, style):
        cx, cy = self.X(lane, dx), self.Y(row)
        self.nodes[nid] = dict(lane=lane, x=cx - w / 2, y=cy - h / 2, w=w, h=h, text=text, style=style)

    def task(self, nid, lane, row, text, dx=0, w=176, h=58):
        self._add(nid, lane, row, dx, w, h, text, TASK)

    def start(self, nid, lane, row, text="", dx=0, symbol="general"):
        self._add(nid, lane, row, dx, 36, 36, text, EVT + f"outline=standard;symbol={symbol};"
                  + "labelPosition=right;verticalLabelPosition=middle;align=left;verticalAlign=middle;spacingLeft=4;")

    def end(self, nid, lane, row, text="", dx=0):
        self._add(nid, lane, row, dx, 36, 36, text, EVT + "outline=end;symbol=general;strokeWidth=1;")

    def throw(self, nid, lane, row, text="", dx=0):
        self._add(nid, lane, row, dx, 36, 36, text, EVT + "outline=throwing;symbol=message;")

    def xor(self, nid, lane, row, text="", dx=0, lbl="tr"):
        self._add(nid, lane, row, dx, 48, 48, text, GW + "gwType=exclusive;" + GWLBL[lbl])

    def andg(self, nid, lane, row, text="", dx=0, lbl="tr"):
        self._add(nid, lane, row, dx, 48, 48, text, GW + "gwType=parallel;" + GWLBL[lbl])

    def edge(self, a, b, label="", out="b", inn="t", pts=(), lpos=None):
        self.edges.append(dict(a=a, b=b, label=label, out=out, inn=inn, pts=list(pts), lpos=lpos))

    def xml(self):
        bottom = max(n["y"] + n["h"] for n in self.nodes.values())
        H = bottom - Y0 + 70
        e = html.escape
        cells = ['<mxCell id="0"/>', '<mxCell id="1" parent="0"/>',
                 f'<mxCell id="pool" value="{e(self.title)}" style="{POOL}" vertex="1" parent="1">'
                 f'<mxGeometry x="{X0}" y="{Y0}" width="{self.W}" height="{H}" as="geometry"/></mxCell>']
        for i, (nm, w) in enumerate(zip(self.lanes, self.widths)):
            cells.append(f'<mxCell id="lane{i}" value="{e(nm)}" style="{LANE}" vertex="1" parent="pool">'
                         f'<mxGeometry x="{self.lx[i] - X0}" y="{POOL_H}" width="{w}" height="{H - POOL_H}" as="geometry"/></mxCell>')
        for nid, n in self.nodes.items():
            px, py = self.lx[n["lane"]], Y0 + POOL_H
            cells.append(f'<mxCell id="{nid}" value="{e(n["text"])}" style="{n["style"]}" vertex="1" parent="lane{n["lane"]}">'
                         f'<mxGeometry x="{n["x"] - px:.1f}" y="{n["y"] - py:.1f}" width="{n["w"]}" height="{n["h"]}" as="geometry"/></mxCell>')
        for i, ed in enumerate(self.edges):
            st = EDGE + (f"exitX={SIDE[ed['out']][0]};exitY={SIDE[ed['out']][1]};exitDx=0;exitDy=0;"
                         f"entryX={SIDE[ed['inn']][0]};entryY={SIDE[ed['inn']][1]};entryDx=0;entryDy=0;")
            geo = f'<mxGeometry x="{ed["lpos"]}" relative="1" as="geometry">' if ed["lpos"] is not None \
                else '<mxGeometry relative="1" as="geometry">'
            if ed["pts"]:
                geo += '<Array as="points">' + "".join(f'<mxPoint x="{x:.1f}" y="{y:.1f}"/>' for x, y in ed["pts"]) + "</Array>"
            geo += "</mxGeometry>"
            cells.append(f'<mxCell id="flow{i}" value="{e(ed["label"])}" style="{st}" edge="1" parent="1" '
                         f'source="{ed["a"]}" target="{ed["b"]}">{geo}</mxCell>')
        W, HH = self.W + 2 * X0, H + 2 * Y0
        return (f'<mxfile host="app.diagrams.net"><diagram name="{e(self.title)}" id="{self.name}">'
                f'<mxGraphModel dx="1200" dy="800" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" arrows="1" '
                f'fold="1" page="1" pageScale="1" pageWidth="{int(W)}" pageHeight="{int(HH)}" math="0" shadow="0"><root>'
                + "".join(cells) + "</root></mxGraphModel></diagram></mxfile>"), (int(W), int(HH))


# ------------------------------------------------------------------ 3.2.1
def qt_chatbot():
    D = Diagram("bpmn_chatbot", "Quy trình hỗ trợ khách hàng qua chatbot",
                ["Khách hàng", "Chatbot Syna", "Hệ thống"], [210, 370, 250])
    X, Y = D.X, D.Y
    M, S = 80, -100
    D.start("s", 0, 0, "Có nhu cầu tư vấn")
    D.task("k1", 0, 1, "Gửi tin nhắn cho chatbot", w=170)
    D.task("c1", 1, 1, "Xác định ý định của khách hàng", dx=M)
    D.xor("g1", 1, 2, "Câu hỏi đã rõ?", dx=M)
    D.task("c2", 1, 2, "Hỏi lại để làm rõ", dx=S, w=140)
    D.xor("mL", 1, 3, "", dx=M)
    D.xor("g2", 1, 4, "Loại yêu cầu?", dx=M)
    D.task("h1", 2, 4, "Gọi công cụ đọc, cập nhật giỏ hàng và đơn hàng", w=180)
    D.task("c3", 1, 5, "Tìm thông tin trong kho tri thức (RAG) để trả lời", dx=M)
    D.task("h2", 1, 5, "Lập đơn nháp và gửi mã OTP", dx=S, w=140)
    D.task("k2", 0, 6, "Nhập mã OTP xác nhận", w=170)
    D.xor("g3", 2, 6, "Mã OTP hợp lệ?")
    D.task("h3", 2, 7, "Tạo đơn hàng", w=150)
    D.xor("m0", 2, 8, "")
    D.xor("m1", 1, 8, "", dx=M)
    D.xor("g4", 1, 9, "Còn ý định khác?", dx=M)
    D.task("c4", 1, 10, "Tổng hợp và trả kết quả cho khách hàng", dx=M)
    D.task("k3", 0, 10, "Nhận câu trả lời", w=170)
    D.end("e", 0, 11, "Kết thúc")

    D.edge("s", "k1")
    D.edge("k1", "c1", out="r", inn="l")
    D.edge("c1", "g1")
    D.edge("g1", "c2", "Không", out="l", inn="r")
    D.edge("c2", "k1", out="l", inn="b", pts=[(X(0), Y(2))])
    D.edge("g1", "mL", "Có")
    D.edge("mL", "g2")
    D.edge("g2", "h1", "Giỏ hàng, đơn hàng", out="r", inn="l")
    D.edge("g2", "c3", "Tư vấn")
    D.edge("g2", "h2", "Mua hàng", out="l", inn="t", pts=[(X(1, S), Y(4))])
    D.edge("h2", "k2", out="l", inn="t", pts=[(X(0), Y(5))])
    D.edge("k2", "g3", out="r", inn="l")
    D.edge("g3", "h3", "Có", out="r", inn="r", pts=[(X(2, 105), Y(6)), (X(2, 105), Y(7))])
    D.edge("g3", "k2", "Không", out="b", inn="b", pts=[(X(2), Y(6) + 50), (X(0), Y(6) + 50)], lpos=-0.75)
    D.edge("h1", "m0", out="r", inn="r", pts=[(X(2, 118), Y(4)), (X(2, 118), Y(8))])
    D.edge("h3", "m0")
    D.edge("m0", "m1", out="l", inn="r")
    D.edge("c3", "m1")
    D.edge("m1", "g4")
    D.edge("g4", "mL", "Có", out="l", inn="l", pts=[(X(1, -178), Y(9)), (X(1, -178), Y(3))], lpos=-0.9)
    D.edge("g4", "c4", "Không")
    D.edge("c4", "k3", out="l", inn="r")
    D.edge("k3", "e")
    return D


# ------------------------------------------------------------------ 3.2.2
def qt_dathang():
    D = Diagram("bpmn_dathang", "Quy trình đặt hàng",
                ["Khách hàng", "Hệ thống", "Nhân viên"], [220, 370, 220])
    X, Y = D.X, D.Y
    L, R = -92, 92
    D.start("s", 0, 0, "Bắt đầu")
    D.task("k1", 0, 1, "Chọn thanh toán từ giỏ hàng", w=170)
    D.task("k2", 0, 2, "Nhập thông tin giao hàng, áp dụng voucher và điểm thưởng", w=170, h=66)
    D.task("h1", 1, 2, "Kiểm tra voucher và điểm thưởng")
    D.xor("g1", 1, 3, "Hợp lệ?")
    D.task("h2a", 1, 4, "Áp dụng mức giảm", dx=L, w=150)
    D.task("h2b", 1, 4, "Báo lý do và giữ nguyên giá", dx=R, w=150)
    D.xor("m1", 1, 5, "")
    D.task("h3", 1, 6, "Tính tổng tiền đơn hàng")
    D.task("k3", 0, 6, "Chọn phương thức thanh toán", w=170)
    D.task("h4", 1, 7, "Kiểm tra tồn kho")
    D.xor("g2", 1, 8, "Còn hàng?")
    D.task("k4", 0, 8, "Quay lại giỏ hàng", w=170)
    D.end("e1", 0, 9, "Đơn chưa được tạo")
    D.xor("g3", 1, 9, "Phương thức thanh toán?")
    D.task("h5", 1, 10, "Tạo đơn “Chờ thanh toán” và hiển thị mã QR", dx=L, w=150)
    D.task("h6", 1, 10, "Tạo đơn “Chờ xử lý” và trừ tồn kho", dx=R, w=150)
    D.task("k5", 0, 11, "Quét mã QR và thanh toán", w=170)
    D.task("h7", 1, 12, "Đối soát, chuyển đơn sang “Đã thanh toán”", dx=L, w=150)
    D.xor("m2", 1, 13, "")
    D.andg("p1", 1, 14, "")
    D.throw("n1", 1, 14, "Gửi thông báo đơn mới", dx=118)
    D.task("v1", 2, 14, "Nhận thông báo đơn mới", w=170)
    D.task("h8", 1, 15, "Hiển thị trang cảm ơn")
    D.end("e2", 1, 16, "Hoàn tất")
    D.end("e3", 2, 15, "")

    D.edge("s", "k1")
    D.edge("k1", "k2")
    D.edge("k2", "h1", out="r", inn="l")
    D.edge("h1", "g1")
    D.edge("g1", "h2a", "Có", out="l", inn="t", pts=[(X(1, L), Y(3))])
    D.edge("g1", "h2b", "Không", out="r", inn="t", pts=[(X(1, R), Y(3))])
    D.edge("h2a", "m1", out="b", inn="l", pts=[(X(1, L), Y(5))])
    D.edge("h2b", "m1", out="b", inn="r", pts=[(X(1, R), Y(5))])
    D.edge("m1", "h3")
    D.edge("h3", "k3", out="l", inn="r")
    D.edge("k3", "h4", out="b", inn="l", pts=[(X(0), Y(7))])
    D.edge("h4", "g2")
    D.edge("g2", "k4", "Hết hàng", out="l", inn="r")
    D.edge("k4", "e1")
    D.edge("g2", "g3", "Còn hàng")
    D.edge("g3", "h5", "Mã QR", out="l", inn="t", pts=[(X(1, L), Y(9))])
    D.edge("g3", "h6", "Khi nhận hàng", out="r", inn="t", pts=[(X(1, R), Y(9))])
    D.edge("h5", "k5", out="b", inn="r", pts=[(X(1, L), Y(11))])
    D.edge("k5", "h7", out="b", inn="l", pts=[(X(0), Y(12))])
    D.edge("h7", "m2", out="b", inn="l", pts=[(X(1, L), Y(13))])
    D.edge("h6", "m2", out="b", inn="r", pts=[(X(1, R), Y(13))])
    D.edge("m2", "p1")
    D.edge("p1", "n1", out="r", inn="l")
    D.edge("n1", "v1", out="r", inn="l")
    D.edge("p1", "h8")
    D.edge("h8", "e2")
    D.edge("v1", "e3")
    return D


# ------------------------------------------------------------------ 3.2.3
def qt_xacnhan():
    D = Diagram("bpmn_xacnhan", "Quy trình xác nhận đơn hàng",
                ["Nhân viên", "Hệ thống", "Khách hàng"], [220, 370, 220])
    X, Y = D.X, D.Y
    L, R = -92, 92
    D.start("s", 1, 0, "Có đơn hàng mới", symbol="message")
    D.xor("g1", 1, 1, "Đã thanh toán trực tuyến?")
    D.task("h1", 1, 2, "Tự chuyển đơn sang “Đã xác nhận”", dx=R, w=150)
    D.xor("m1", 1, 3, "")
    D.task("v1", 0, 4, "Mở trang Xử lý đơn hàng", w=170)
    D.task("v2", 0, 5, "Chọn trạng thái mới, nhập lý do nếu hủy đơn", w=170, h=66)
    D.task("h2", 1, 5, "Kiểm tra trạng thái mới và lý do hủy")
    D.xor("g2", 1, 6, "Hợp lệ?")
    D.task("h3", 1, 7, "Báo lỗi để nhân viên chọn lại", dx=L, w=150)
    D.task("h4", 1, 8, "Lưu trạng thái mới")
    D.xor("g3", 1, 9, "Trạng thái mới?")
    D.task("h5", 1, 10, "Ghi nhận đã thanh toán cho đơn trả khi nhận hàng", dx=L, w=150, h=66)
    D.task("h6", 1, 10, "Hoàn lại tồn kho", dx=R, w=150)
    D.xor("m2", 1, 11, "")
    D.andg("p1", 1, 12, "")
    D.throw("n1", 1, 12, "Gửi thông báo", dx=118)
    D.task("k1", 2, 12, "Nhận thông báo về đơn hàng", w=170)
    D.task("h7", 1, 13, "Cập nhật danh sách đơn hàng")
    D.end("e1", 1, 14, "Kết thúc")
    D.end("e2", 2, 13, "")

    D.edge("s", "g1")
    D.edge("g1", "h1", "Có", out="r", inn="t", pts=[(X(1, R), Y(1))])
    D.edge("g1", "m1", "Không", out="l", inn="l", pts=[(X(1, L), Y(1)), (X(1, L), Y(3))])
    D.edge("h1", "m1", out="b", inn="r", pts=[(X(1, R), Y(3))])
    D.edge("m1", "v1", out="b", inn="r", pts=[(X(1), Y(4))])
    D.edge("v1", "v2")
    D.edge("v2", "h2", out="r", inn="l")
    D.edge("h2", "g2")
    D.edge("g2", "h3", "Không", out="l", inn="t", pts=[(X(1, L), Y(6))])
    D.edge("h3", "v2", out="l", inn="b", pts=[(X(0), Y(7))])
    D.edge("g2", "h4", "Có")
    D.edge("h4", "g3")
    D.edge("g3", "h5", "Hoàn thành", out="l", inn="t", pts=[(X(1, L), Y(9))])
    D.edge("g3", "h6", "Đã hủy", out="r", inn="t", pts=[(X(1, R), Y(9))])
    D.edge("g3", "m2", "Khác")
    D.edge("h5", "m2", out="b", inn="l", pts=[(X(1, L), Y(11))])
    D.edge("h6", "m2", out="b", inn="r", pts=[(X(1, R), Y(11))])
    D.edge("m2", "p1")
    D.edge("p1", "n1", out="r", inn="l")
    D.edge("n1", "k1", out="r", inn="l")
    D.edge("p1", "h7")
    D.edge("h7", "e1")
    D.edge("k1", "e2")
    return D


# ------------------------------------------------------------------ 3.2.4
def qt_video():
    D = Diagram("bpmn_video", "Quy trình tạo video sản phẩm",
                ["Quản trị viên", "Hệ thống", "Agent AI"], [230, 360, 220])
    X, Y = D.X, D.Y
    L = -90
    D.start("s", 0, 0, "Cần video sản phẩm")
    D.task("q1", 0, 1, "Chọn sản phẩm và chế độ duyệt kịch bản", w=180)
    D.task("h1", 1, 1, "Tạo công việc và đưa vào hàng đợi xử lý")
    D.task("h2", 1, 2, "Lấy dữ liệu sản phẩm, giá và kiến thức bổ trợ (RAG)")
    D.task("a1", 2, 2, "Agent viết kịch bản", w=160)
    D.task("a2", 2, 3, "Agent biên tập kịch bản", w=160)
    D.task("h3", 1, 4, "Đối chiếu với dữ liệu gốc và tự sửa lỗi")
    D.xor("g1", 1, 5, "Chế độ duyệt?")
    D.task("h4", 1, 6, "Chuyển kịch bản sang “Chờ duyệt”", dx=L, w=150)
    D.task("q2", 0, 7, "Xem kịch bản", w=170)
    D.xor("g2", 0, 8, "Quyết định?", lbl="tl")
    D.end("e1", 0, 9, "Kết thúc", dx=-70)
    D.xor("m1", 1, 9, "")
    D.task("h5", 1, 10, "Tạo giọng đọc và dựng video nhân vật Syna")
    D.task("h6", 1, 11, "Trộn nhạc nền và kiểm tra lần cuối")
    D.task("h7", 1, 12, "Lưu video và gắn vào trang sản phẩm")
    D.end("e2", 1, 13, "Hoàn tất")

    D.edge("s", "q1")
    D.edge("q1", "h1", out="r", inn="l")
    D.edge("h1", "h2")
    D.edge("h2", "a1", out="r", inn="l")
    D.edge("a1", "a2")
    D.edge("a2", "h3", out="b", inn="r", pts=[(X(2), Y(4))])
    D.edge("h3", "g1")
    D.edge("g1", "h4", "Thủ công", out="l", inn="t", pts=[(X(1, L), Y(5))])
    D.edge("g1", "m1", "Tự động", out="r", inn="r", pts=[(X(1, 120), Y(5)), (X(1, 120), Y(9))])
    D.edge("h4", "q2", out="b", inn="r", pts=[(X(1, L), Y(7))])
    D.edge("q2", "g2")
    D.edge("g2", "e1", "Hủy", out="l", inn="t", pts=[(X(0, -70), Y(8))])
    D.edge("g2", "m1", "Duyệt", out="b", inn="l", pts=[(X(0), Y(9))])
    D.edge("g2", "a1", "Viết lại", out="r", inn="r",
           pts=[(X(2, 98), Y(8)), (X(2, 98), Y(2))], lpos=-0.85)
    D.edge("m1", "h5")
    D.edge("h5", "h6")
    D.edge("h6", "h7")
    D.edge("h7", "e2")
    return D


ALL = [("BPMN_3.2.1_Quy_trinh_ho_tro_khach_hang_qua_chatbot", qt_chatbot),
       ("BPMN_3.2.2_Quy_trinh_dat_hang", qt_dathang),
       ("BPMN_3.2.3_Quy_trinh_xac_nhan_don_hang", qt_xacnhan),
       ("BPMN_3.2.4_Quy_trinh_tao_video_san_pham", qt_video)]

VIEWER = "https://viewer.diagrams.net/js/viewer-static.min.js"

if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    sizes = {}
    for fname, fn in ALL:
        xml, (W, H) = fn().xml()
        open(os.path.join(out, fname + ".drawio"), "w", encoding="utf-8").write(xml)
        cfg = {"xml": xml, "toolbar": "", "nav": False, "resize": False, "border": 0, "zoom": 1, "highlight": "none"}
        page = ('<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#fff}</style></head><body>'
                f'<div class="mxgraph" style="width:{W}px;height:{H}px" data-mxgraph="{html.escape(json.dumps(cfg))}"></div>'
                f'<script src="{VIEWER}"></script></body></html>')
        open(os.path.join(out, fname + ".html"), "w", encoding="utf-8").write(page)
        sizes[fname] = (W, H)
    json.dump(sizes, open(os.path.join(out, "sizes.json"), "w"), indent=1)
    print(json.dumps(sizes))
