# -*- coding: utf-8 -*-
"""Sinh 4 sơ đồ BPMN mục 3.2 (Hình 3.7 đến 3.10) dạng draw.io, pool nằm ngang, chữ lớn để in.

Mỗi hình ra một tệp .drawio (mở và sửa được trong draw.io) và một trang .html dùng viewer của
diagrams.net; dựng PNG bằng render_drawio.py:
    python gen_bpmn_ngang.py <thư_mục_ra>
    python render_drawio.py <thư_mục_ra> 2
Toạ độ đặt tay, nét đi thẳng, gấp khúc vuông góc (edgeStyle=none với điểm gấp tường minh).
Trước khi ghi tệp, hàm kiem_tra() báo nhãn đè nút, nhãn đè nét, nét cắt nhau, nét xuyên nút.
"""
import html
import io
import json
import os
import sys

from PIL import ImageFont

sys.stdout.reconfigure(encoding="utf-8")

FF = "Times New Roman"
TASK_FS, LBL_FS, HDR_FS, POOL_FS = 36, 31, 36, 38
TTF = ImageFont.truetype("C:/Windows/Fonts/times.ttf", TASK_FS)
TTF_I = ImageFont.truetype("C:/Windows/Fonts/timesi.ttf", LBL_FS)
POOL_HDR, LANE_HDR = 54, 54
X_CONTENT = POOL_HDR + LANE_HDR
GW, EV = 60, 46

S_POOL = (f"swimlane;html=1;horizontal=0;startSize={POOL_HDR};collapsible=0;fillColor=#E6E6E6;strokeColor=#000000;"
          f"strokeWidth=2;fontStyle=1;fontSize={POOL_FS};fontFamily={FF};fontColor=#000000;swimlaneFillColor=#FFFFFF;")
S_LANE = (f"swimlane;html=1;horizontal=0;startSize={LANE_HDR};collapsible=0;fillColor=#F5F5F5;strokeColor=#000000;"
          f"strokeWidth=2;fontStyle=1;fontSize={HDR_FS};fontFamily={FF};fontColor=#000000;swimlaneFillColor=#FFFFFF;")
S_TASK = (f"rounded=1;arcSize=12;whiteSpace=wrap;html=1;spacing=6;fillColor=#DCEFFB;strokeColor=#2C5F7C;strokeWidth=2;"
          f"fontSize={TASK_FS};fontFamily={FF};fontColor=#000000;")
S_GW = ("shape=mxgraph.bpmn.gateway2;html=1;perimeter=rhombusPerimeter;outlineConnect=0;outline=none;symbol=none;"
        "gwType=exclusive;fillColor=#FFF6D5;strokeColor=#9C7A00;strokeWidth=2;")
S_START = ("shape=mxgraph.bpmn.event;html=1;perimeter=ellipsePerimeter;outlineConnect=0;aspect=fixed;outline=standard;"
           "symbol=general;fillColor=#FFFFFF;strokeColor=#000000;strokeWidth=2;")
S_END = ("shape=mxgraph.bpmn.event;html=1;perimeter=ellipsePerimeter;outlineConnect=0;aspect=fixed;outline=end;"
         "symbol=general;fillColor=#FFFFFF;strokeColor=#000000;strokeWidth=2;")
S_EDGE = ("edgeStyle=none;rounded=0;html=1;endArrow=block;endFill=1;endSize=10;strokeColor=#000000;strokeWidth=2;"
          "exitPerimeter=0;entryPerimeter=0;")
S_TEXT = (f"text;html=1;strokeColor=none;fillColor=none;labelBackgroundColor=#FFFFFF;whiteSpace=nowrap;"
          f"fontFamily={FF};fontColor=#000000;spacing=0;")
S_MARK = (f"rounded=0;html=1;fillColor=#FFFFFF;strokeColor=#000000;strokeWidth=1.5;fontSize=22;fontStyle=1;"
          f"fontFamily={FF};spacing=0;spacingBottom=3;")


def wrap_lines(text, width, font=TTF):
    lines, cur = [], ""
    for w in text.split():
        t = (cur + " " + w).strip()
        if font.getlength(t) <= width or not cur:
            cur = t
        else:
            lines.append(cur)
            cur = w
    lines.append(cur)
    return lines


class Dia:
    def __init__(self, title, lanes):
        self.title = title
        self.lanes, y = [], 0
        for name, h in lanes:
            self.lanes.append((name, y, h))
            y += h
        self.H = y
        self.nodes, self.edges, self.texts, self.marks = {}, [], [], []

    # ------------------------------------------------------------ nút
    def lane_of(self, y):
        for i, (_, top, h) in enumerate(self.lanes):
            if top <= y < top + h:
                return i
        raise ValueError(y)

    def task(self, nid, x, y, text, w=150, sub=False):
        lines = wrap_lines(text, w - 26)
        h = round(len(lines) * TASK_FS * 1.18 + 26 + (26 if sub else 0))
        self.nodes[nid] = dict(kind="task", cx=x, cy=y, w=w, h=h, text=text, sub=sub)
        if sub:
            self.marks.append((x - 13, y + h / 2 - 32, 26, 26))

    def gw(self, nid, x, y, name=None, at=None, align="c"):
        self.nodes[nid] = dict(kind="gw", cx=x, cy=y, w=GW, h=GW, text="")
        if name:
            self.text(at[0], at[1], name, align, italic=False, bold=True)

    def start(self, nid, x, y, label="Bắt đầu"):
        self.nodes[nid] = dict(kind="start", cx=x, cy=y, w=EV, h=EV, text="")
        self.text(x, y + EV / 2 + 28, label, "c", italic=False)

    def end(self, nid, x, y, label="Kết thúc"):
        self.nodes[nid] = dict(kind="end", cx=x, cy=y, w=EV, h=EV, text="")
        self.text(x, y + EV / 2 + 28, label, "c", italic=False)

    def text(self, x, y, s, align="l", italic=True, bold=False):
        """Nhãn tự do; (x, y) là điểm neo: align l = mép trái, r = mép phải, c = giữa; y là giữa dòng."""
        lines = s.split("\n")
        w = max(TTF_I.getlength(t) for t in lines) + 10
        h = len(lines) * LBL_FS * 1.2 + 4
        x0 = {"l": x, "r": x - w, "c": x - w / 2}[align]
        self.texts.append(dict(x=x0, y=y - h / 2, w=w, h=h, s=s, italic=italic, bold=bold, align=align))

    # ------------------------------------------------------------ nét
    def P(self, nid, side, off=0):
        n = self.nodes[nid]
        cx, cy, w, h = n["cx"], n["cy"], n["w"], n["h"]
        return {"t": (cx + off, cy - h / 2), "b": (cx + off, cy + h / 2),
                "l": (cx - w / 2, cy + off), "r": (cx + w / 2, cy + off)}[side]

    def edge(self, src, ss, dst, ds=None, via=(), so=0, do=0, label=None, at=None, align="l"):
        """dst là mã nút, hoặc là toạ độ (x, y) khi nét nhập vào một nét khác (không vẽ mũi tên)."""
        a = self.P(src, ss, so)
        b = self.P(dst, ds, do) if isinstance(dst, str) else dst
        self.edges.append(dict(src=src, ss=ss, so=so, dst=dst, ds=ds, do=do, pts=[a, *via, b]))
        if label:
            self.text(at[0], at[1], label, align)

    # ------------------------------------------------------------ kiểm tra hình học
    def rect(self, n):
        return (n["cx"] - n["w"] / 2, n["cy"] - n["h"] / 2, n["cx"] + n["w"] / 2, n["cy"] + n["h"] / 2)

    def kiem_tra(self, name):
        bad = []
        R = {k: self.rect(n) for k, n in self.nodes.items()}
        T = [(t["s"], (t["x"], t["y"], t["x"] + t["w"], t["y"] + t["h"])) for t in self.texts]

        def ov(a, b, m=0):
            return a[0] < b[2] + m and b[0] < a[2] + m and a[1] < b[3] + m and b[1] < a[3] + m

        def seg_rect(p, q, r, m=0):
            x0, y0, x1, y1 = min(p[0], q[0]), min(p[1], q[1]), max(p[0], q[0]), max(p[1], q[1])
            return ov((x0, y0, x1, y1), r, m)

        ks = list(R)
        for i, a in enumerate(ks):
            for b in ks[i + 1:]:
                if ov(R[a], R[b], 14):
                    bad.append(f"nut sat/de nut: {a} {b}")
        for s, tr in T:
            for k, r in R.items():
                if ov(tr, r, 4):
                    bad.append(f"nhan de nut: {s!r} {k}")
        for i, (s1, a) in enumerate(T):
            for s2, b in T[i + 1:]:
                if ov(a, b, 2):
                    bad.append(f"nhan de nhan: {s1!r} {s2!r}")
        segs = []
        for ei, e in enumerate(self.edges):
            pts = e["pts"]
            for p, q in zip(pts, pts[1:]):
                if p[0] != q[0] and p[1] != q[1]:
                    bad.append(f"net xien: {e['src']}->{e['dst']} {p}{q}")
                segs.append((ei, p, q))
                for k, r in R.items():
                    if k in (e["src"], e["dst"]):
                        continue
                    if seg_rect(p, q, r, -1):
                        bad.append(f"net xuyen nut: {e['src']}->{e['dst']} qua {k}")
                for s, tr in T:
                    if seg_rect(p, q, tr, -2):
                        bad.append(f"net cat nhan: {e['src']}->{e['dst']} qua {s!r}")
        for i, (e1, p1, q1) in enumerate(segs):
            for e2, p2, q2 in segs[i + 1:]:
                if e1 == e2:
                    continue
                h1, h2 = p1[1] == q1[1], p2[1] == q2[1]
                if h1 == h2:
                    continue
                (hp, hq), (vp, vq) = ((p1, q1), (p2, q2)) if h1 else ((p2, q2), (p1, q1))
                y, x = hp[1], vp[0]
                if min(hp[0], hq[0]) < x < max(hp[0], hq[0]) and min(vp[1], vq[1]) < y < max(vp[1], vq[1]):
                    bad.append(f"net cat nhau tai ({x:.0f},{y:.0f})")
        print(name, "OK" if not bad else "")
        for b in bad:
            print("   ", b)

    # ------------------------------------------------------------ xuất draw.io
    def xml(self, W):
        e = html.escape
        cells = ['<mxCell id="0"/>', '<mxCell id="1" parent="0"/>',
                 f'<mxCell id="pool" value="{e(self.title)}" style="{S_POOL}" vertex="1" parent="1">'
                 f'<mxGeometry x="0" y="0" width="{W}" height="{self.H}" as="geometry"/></mxCell>']
        for i, (nm, top, h) in enumerate(self.lanes):
            cells.append(f'<mxCell id="lane{i}" value="{e(nm)}" style="{S_LANE}" vertex="1" parent="pool">'
                         f'<mxGeometry x="{POOL_HDR}" y="{top}" width="{W - POOL_HDR}" height="{h}" as="geometry"/></mxCell>')
        style = {"task": S_TASK, "gw": S_GW, "start": S_START, "end": S_END}
        for nid, n in self.nodes.items():
            li = self.lane_of(n["cy"])
            top = self.lanes[li][1]
            x, y = n["cx"] - n["w"] / 2 - POOL_HDR, n["cy"] - n["h"] / 2 - top
            cells.append(f'<mxCell id="{nid}" value="{e(n["text"])}" style="{style[n["kind"]]}" vertex="1" '
                         f'parent="lane{li}"><mxGeometry x="{x:.1f}" y="{y:.1f}" width="{n["w"]}" height="{n["h"]}" '
                         f'as="geometry"/></mxCell>')
        for i, (x, y, w, h) in enumerate(self.marks):
            cells.append(f'<mxCell id="mark{i}" value="+" style="{S_MARK}" vertex="1" parent="1">'
                         f'<mxGeometry x="{x:.1f}" y="{y:.1f}" width="{w}" height="{h}" as="geometry"/></mxCell>')
        for i, ed in enumerate(self.edges):
            pts = ed["pts"]
            n = self.nodes[ed["src"]]
            ex, ey = (pts[0][0] - (n["cx"] - n["w"] / 2)) / n["w"], (pts[0][1] - (n["cy"] - n["h"] / 2)) / n["h"]
            st = S_EDGE + f"exitX={ex:.4f};exitY={ey:.4f};exitDx=0;exitDy=0;"
            tgt = ""
            if isinstance(ed["dst"], str):
                m = self.nodes[ed["dst"]]
                nx = (pts[-1][0] - (m["cx"] - m["w"] / 2)) / m["w"]
                ny = (pts[-1][1] - (m["cy"] - m["h"] / 2)) / m["h"]
                st += f"entryX={nx:.4f};entryY={ny:.4f};entryDx=0;entryDy=0;"
                tgt = f' target="{ed["dst"]}"'
                term = ""
            else:
                st += "endArrow=none;endFill=0;"
                term = f'<mxPoint x="{pts[-1][0]:.1f}" y="{pts[-1][1]:.1f}" as="targetPoint"/>'
            geo = '<mxGeometry relative="1" as="geometry">' + term
            if len(pts) > 2:
                geo += '<Array as="points">' + "".join(
                    f'<mxPoint x="{x:.1f}" y="{y:.1f}"/>' for x, y in pts[1:-1]) + "</Array>"
            geo += "</mxGeometry>"
            cells.append(f'<mxCell id="flow{i}" value="" style="{st}" edge="1" parent="1" source="{ed["src"]}"{tgt}>'
                         f'{geo}</mxCell>')
        for i, t in enumerate(self.texts):
            fs = 1 * t["bold"] + 2 * t["italic"]
            st = S_TEXT + f"fontSize={LBL_FS};fontStyle={fs};align={dict(l='left', r='right', c='center')[t['align']]};verticalAlign=middle;"
            val = e(t["s"]).replace("\n", "&lt;br&gt;")
            cells.append(f'<mxCell id="lbl{i}" value="{val}" style="{st}" vertex="1" parent="1">'
                         f'<mxGeometry x="{t["x"]:.1f}" y="{t["y"]:.1f}" width="{t["w"]:.0f}" height="{t["h"]:.0f}" '
                         f'as="geometry"/></mxCell>')
        return (f'<mxfile host="app.diagrams.net"><diagram name="{e(self.title)}" id="{e(self.title)}">'
                f'<mxGraphModel dx="1200" dy="800" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" '
                f'arrows="1" fold="0" page="0" pageScale="1" math="0" shadow="0"><root>'
                + "".join(cells) + "</root></mxGraphModel></diagram></mxfile>")


# ====================================================================== Hình 3.7
def h37():
    D = Dia("Hỗ trợ khách hàng qua chatbot", [("Khách hàng", 250), ("Chatbot (Syna)", 420), ("Hệ thống", 540)])
    K, U, M = 130, 340, 540          # hàng KH, hàng trên và hàng chính của lane Chatbot
    SP, MU, LOOP = 810, 1040, 1178   # hàng trong lane Hệ thống
    D.start("s", 160, K)
    D.task("k1", 300, K, "Gửi yêu cầu")
    D.task("c1", 460, M, "Xác định ý định")
    D.gw("g1", 630, M, "Đủ thông tin?", (650, M + 66))
    D.task("c2", 790, U, "Hỏi làm rõ")
    D.task("k2", 790, K, "Bổ sung thông tin")
    D.task("c3", 820, M, "Lấy ý định tiếp theo")
    D.gw("g2", 990, M, "Loại yêu cầu?", (1028, M - 50), "l")
    D.task("c4", 1160, U, "Tra cứu tri thức (RAG)", w=170)
    D.task("h1", 1160, SP, "Tra cứu / xử lý sản phẩm, giỏ, đơn", w=170)
    D.task("h2", 1160, MU, "Lập nháp, xác nhận OTP và tạo đơn", w=170)
    D.gw("m1", 1350, M)
    D.task("c5", 1520, M, "Trả kết quả xử lý")
    D.gw("g3", 1690, M, "Còn ý định?", (1690, M - 84))
    D.end("e", 1870, M)

    D.edge("s", "r", "k1", "l")
    D.edge("k1", "r", "c1", "t", via=[(430, K)], do=-30)
    D.edge("k2", "l", "c1", "t", via=[(490, K)], do=30)
    D.edge("c1", "r", "g1", "l")
    D.edge("g1", "t", "c2", "l", via=[(630, U)], label="Chưa", at=(642, (U + M) / 2 - 10))
    D.edge("c2", "t", "k2", "b")
    D.edge("g1", "r", "c3", "l", label="Đủ", at=(700, M - 26), align="c")
    D.edge("c3", "r", "g2", "l")
    D.edge("g2", "t", "c4", "l", via=[(990, U)], label="Kiến thức", at=(978, 430), align="r")
    D.edge("g2", "r", "h1", "t", via=[(1160, M)], label="Sản phẩm /\ngiỏ / đơn", at=(1172, 618))
    D.edge("g2", "b", "h2", "l", via=[(990, MU)], label="Mua hàng", at=(978, 900), align="r")
    D.edge("c4", "r", "m1", "t", via=[(1350, U)])
    D.edge("h1", "r", "m1", "b", via=[(1350, SP)])
    D.edge("h2", "r", (1350, SP), via=[(1350, MU)])
    D.edge("m1", "r", "c5", "l")
    D.edge("c5", "r", "g3", "l")
    D.edge("g3", "r", "e", "l", label="Không", at=(1785, M - 26), align="c")
    D.edge("g3", "b", "c3", "b", via=[(1690, LOOP), (820, LOOP)], label="Có", at=(1702, 640))
    return D


# ====================================================================== Hình 3.8
def h38():
    D = Dia("Đặt hàng và thanh toán", [("Khách hàng", 310), ("Hệ thống", 520)])
    TR, K = 38, 170                  # đường vòng trên và hàng chính lane Khách hàng
    M, LO = 470, 700                 # hàng chính và hàng dưới lane Hệ thống
    D.start("s", 150, K)
    D.task("k1", 290, K, "Chọn thanh toán")
    D.task("k2", 470, K, "Nhập giao hàng và ưu đãi")
    D.task("h1", 470, M, "Kiểm tra voucher và điểm thưởng")
    D.gw("g1", 640, M, "Ưu đãi\nhợp lệ?", (640, M - 78))
    D.task("h3", 810, M, "Tính tổng tiền")
    D.task("h2", 810, LO, "Báo lý do; bỏ ưu đãi sai")
    D.task("k3", 810, K, "Chọn phương thức và xác nhận")
    D.task("h4", 980, M, "Kiểm tra lại giá và tồn kho")
    D.gw("g2", 1150, M, "Đủ điều\nkiện?", (1150, M + 78))
    D.task("k4", 1150, K, "Điều chỉnh giỏ / xác nhận lại giá")
    D.task("h5", 1320, M, "Tạo đơn; trừ kho; báo đơn mới")
    D.gw("g3", 1490, M, "Phương\nthức?", (1490, M - 78))
    D.task("h6", 1660, M, "QR: Chờ đối soát; ghi thanh toán", sub=True)
    D.task("h7", 1660, LO, "COD: Chờ xử lý; Chưa thanh toán")
    D.gw("m1", 1840, LO)
    D.end("e", 1960, LO)

    D.edge("s", "r", "k1", "l")
    D.edge("k1", "r", "k2", "l")
    D.edge("k2", "b", "h1", "t")
    D.edge("h1", "r", "g1", "l")
    D.edge("g1", "r", "h3", "l", label="Có", at=(702, M - 24), align="c")
    D.edge("g1", "b", "h2", "l", via=[(640, LO)], label="Không", at=(652, (M + LO) / 2 + 10))
    D.edge("h2", "t", "h3", "b")
    D.edge("h3", "t", "k3", "b")
    D.edge("k3", "r", "h4", "t", via=[(980, K)])
    D.edge("h4", "r", "g2", "l")
    D.edge("g2", "t", "k4", "b", label="Không", at=(1162, 352))
    D.edge("k4", "t", "k3", "t", via=[(1150, TR), (810, TR)])
    D.edge("g2", "r", "h5", "l", label="Có", at=(1212, M - 24), align="c")
    D.edge("h5", "r", "g3", "l")
    D.edge("g3", "r", "h6", "l", label="QR", at=(1552, M - 24), align="c")
    D.edge("g3", "b", "h7", "l", via=[(1490, LO)], label="COD", at=(1502, (M + LO) / 2 + 10))
    D.edge("h6", "r", "m1", "t", via=[(1840, M)], label="Đã xác nhận /\nĐã hủy", at=(1852, (M + LO) / 2 - 6))
    D.edge("h7", "r", "m1", "l")
    D.edge("m1", "r", "e", "l")
    return D


# ====================================================================== Hình 3.9
def h39():
    D = Dia("Xử lý và cập nhật trạng thái đơn hàng", [("Nhân viên", 290), ("Hệ thống", 620)])
    K = 150
    U, M, LO = 400, 610, 800
    D.start("s", 150, K)
    D.task("v1", 290, K, "Chọn đơn hàng")
    D.task("v2", 470, K, "Chọn trạng thái; nhập lý do hủy")
    D.task("h1", 640, M, "Kiểm tra quyền, trạng thái, thanh toán")
    D.gw("g1", 810, M, "Hợp lệ?", (810, M - 62))
    D.task("h2", 640, LO, "Báo lỗi")
    D.task("h3", 980, M, "Lưu trạng thái")
    D.gw("g2", 1150, M, "Trường hợp?", (1250, M + 62))
    D.task("h4", 1320, U, "Ghi Đã thanh toán")
    D.task("h5", 1320, LO, "Hoàn kho và điểm đã dùng")
    D.gw("m1", 1490, M)
    D.task("h6", 1660, M, "Thông báo; cập nhật danh sách")
    D.end("e", 1830, M)

    D.edge("s", "r", "v1", "l")
    D.edge("v1", "r", "v2", "l")
    D.edge("v2", "r", "h1", "t", via=[(640, K)])
    D.edge("h1", "r", "g1", "l")
    D.edge("g1", "r", "h3", "l", label="Có", at=(872, M - 24), align="c")
    D.edge("g1", "b", "h2", "r", via=[(810, LO)], label="Không", at=(822, (M + LO) / 2 + 10))
    D.edge("h2", "l", "v2", "b", via=[(470, LO)])
    D.edge("h3", "r", "g2", "l")
    D.edge("g2", "t", "h4", "l", via=[(1150, U)], label="COD hoàn\nthành", at=(1138, (U + M) / 2 + 4), align="r")
    D.edge("g2", "r", "m1", "l", label="Khác", at=(1260, M - 24), align="c")
    D.edge("g2", "b", "h5", "l", via=[(1150, LO)], label="Hủy đơn", at=(1138, (M + LO) / 2 + 24), align="r")
    D.edge("h4", "r", "m1", "t", via=[(1490, U)])
    D.edge("h5", "r", "m1", "b", via=[(1490, LO)])
    D.edge("m1", "r", "h6", "l")
    D.edge("h6", "r", "e", "l")
    return D


# ====================================================================== Hình 3.10
def h310():
    D = Dia("Tạo video sản phẩm", [("Quản trị viên", 320), ("Hệ thống", 760), ("Agent kịch bản", 230)])
    TR, Q = 40, 175                          # lane Quản trị viên
    U, M, LO, LO2 = 440, 650, 860, 1035      # lane Hệ thống
    A = 1195                                 # lane Agent kịch bản
    XE = 2600                                # cột của cổng gộp cuối
    D.start("s", 150, Q)
    D.task("q1", 300, Q, "Chọn sản phẩm; chế độ duyệt")
    D.task("h1", 300, M, "Tạo việc; xếp hàng đợi")
    D.task("h2", 480, M, "Lấy dữ liệu và tri thức RAG")
    D.task("a1", 480, A, "Hai agent viết và biên tập")
    D.task("h3", 660, M, "Kiểm tra; tự sửa tối đa 3 lần")
    D.gw("g1", 830, M, "Kịch bản\nđạt?", (830, M - 78))
    D.gw("g2", 970, M, "Chế độ\nduyệt?", (1020, M + 78), "l")
    D.task("q2", 970, Q, "Đọc, sửa kịch bản")
    D.gw("g3", 1140, Q, "Thao tác?", (1180, Q + 62), "l")
    D.task("q3", 1420, Q, "Hủy công việc")
    D.task("h4", 1140, U, "Kiểm duyệt lại; tự sửa tối đa 3 lần")
    D.gw("g4", 1320, U, "Kết quả?", (1320, U - 62))
    D.task("h5", 1320, LO, "Ghi lỗi; chờ xử lý")
    D.gw("m1", 1490, M)
    D.task("h6", 1650, M, "Tạo giọng; dựng Syna; trộn nhạc")
    D.task("h7", 1820, M, "Kiểm tra video")
    D.gw("g5", 1990, M, "Video đạt?", (1990, M - 62))
    D.task("h8", 2150, M, "Lưu video hoàn chỉnh")
    D.task("h9", 2150, LO, "Ghi lỗi; chưa xuất bản")
    D.gw("g6", 2320, M, "Chế độ\nxuất bản?", (2370, M + 78), "l")
    D.task("q4", 2320, Q, "Chọn liên kết; xuất bản")
    D.task("h10", 2470, U, "Kiểm tra và gắn video")
    D.task("h11", 2470, M, "Tự động gắn vào sản phẩm")
    D.gw("m2", XE, M)
    D.end("e", XE + 120, M)

    D.edge("s", "r", "q1", "l")
    D.edge("q1", "b", "h1", "t")
    D.edge("h1", "r", "h2", "l")
    D.edge("h2", "b", "a1", "t")
    D.edge("a1", "r", "h3", "b", via=[(660, A)])
    D.edge("h3", "r", "g1", "l")
    D.edge("g1", "r", "g2", "l", label="Đạt", at=(900, M - 24), align="c")
    D.edge("g1", "b", "h5", "l", via=[(830, LO)], label="Không đạt", at=(842, (M + LO) / 2 + 10))
    D.edge("g2", "t", "q2", "b", label="Thủ công", at=(982, 380))
    D.edge("g2", "r", "m1", "l", label="Tự động", at=(1060, M - 24))
    D.edge("q2", "r", "g3", "l")
    D.edge("g3", "t", "q3", "t", via=[(1140, TR), (1420, TR)], label="Hủy", at=(1280, TR + 22), align="c")
    D.edge("g3", "b", "h4", "t", label="Có sửa", at=(1128, 300), align="r")
    D.edge("g3", "r", (1230, M), via=[(1230, Q)], label="Chấp nhận", at=(1242, 300))
    D.edge("h4", "r", "g4", "l")
    D.edge("g4", "r", (1400, M), via=[(1400, U)], label="Đạt", at=(1412, (U + M) / 2))
    D.edge("g4", "b", "h5", "t", label="Không đạt", at=(1308, (U + M) / 2 + 40), align="r")
    D.edge("m1", "r", "h6", "l")
    D.edge("h6", "r", "h7", "l")
    D.edge("h7", "r", "g5", "l")
    D.edge("g5", "r", "h8", "l", label="Đạt", at=(2050, M - 24), align="c")
    D.edge("g5", "b", "h9", "l", via=[(1990, LO)], label="Không đạt", at=(2002, (M + LO) / 2 + 10))
    D.edge("h8", "r", "g6", "l")
    D.edge("g6", "t", "q4", "b", label="Thủ công", at=(2332, 380))
    D.edge("g6", "r", "h11", "l", label="Tự động", at=(2381, M - 24), align="c")
    D.edge("q4", "r", "h10", "t", via=[(2470, Q)])
    D.edge("h10", "r", "m2", "t", via=[(XE, U)])
    D.edge("h11", "r", "m2", "l")
    D.edge("q3", "r", (XE, U), via=[(1560, Q), (1560, TR), (XE, TR)], label="Đã hủy", at=(1700, TR + 22), align="c")
    D.edge("h9", "r", "m2", "b", via=[(XE, LO)])
    D.edge("h5", "b", (XE, LO), via=[(1320, LO2), (XE, LO2)])
    D.edge("m2", "r", "e", "l")
    return D


ALL = [("Hinh_3.7_So_do_BPMN_quy_trinh_ho_tro_khach_hang_qua_chatbot", h37),
       ("Hinh_3.8_So_do_BPMN_quy_trinh_dat_hang_va_thanh_toan", h38),
       ("Hinh_3.9_So_do_BPMN_quy_trinh_xu_ly_va_cap_nhat_trang_thai_don_hang", h39),
       ("Hinh_3.10_So_do_BPMN_quy_trinh_tao_video_san_pham", h310)]


VIEWER = "https://viewer.diagrams.net/js/viewer-static.min.js"

if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    sizes = {}
    for fname, fn in ALL:
        D = fn()
        D.kiem_tra(fname)
        right = max(n["cx"] + n["w"] / 2 for n in D.nodes.values())
        right = max([right] + [t["x"] + t["w"] for t in D.texts])
        W = int(right + 24)
        xml = D.xml(W)
        open(os.path.join(out, fname + ".drawio"), "w", encoding="utf-8").write(xml)
        cfg = {"xml": xml, "toolbar": "", "nav": False, "resize": False, "border": 0, "zoom": 1,
               "highlight": "none", "lightbox": False}
        page = ('<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#fff}</style>'
                f'</head><body><div class="mxgraph" style="width:{W + 20}px;height:{D.H + 20}px" '
                f'data-mxgraph="{html.escape(json.dumps(cfg))}"></div><script src="{VIEWER}"></script></body></html>')
        open(os.path.join(out, fname + ".html"), "w", encoding="utf-8").write(page)
        sizes[fname] = (W + 20, D.H + 20)
    json.dump(sizes, open(os.path.join(out, "sizes.json"), "w"), indent=1)
    print(json.dumps(sizes))
