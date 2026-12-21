# -*- coding: utf-8 -*-
"""Sinh 4 sơ đồ BPMN mục 3.2 (Hình 3.7 đến 3.10) dạng draw.io, pool dọc, chữ lớn để in trên A4 dọc.

Pool có dải tiêu đề phía trên, mỗi lane là một cột có dải tên riêng (shape swimlane của draw.io).
Mỗi hình ra một tệp .drawio (mở và sửa được trong draw.io) và một trang .html dùng viewer của
diagrams.net; dựng PNG bằng render_drawio.py:
    python gen_bpmn_doc.py <thư_mục_ra>
    python render_drawio.py <thư_mục_ra> 1.5
Toạ độ đặt tay, nét thẳng, gấp khúc vuông góc (edgeStyle=none với điểm gấp tường minh), không cầu vượt.
Trước khi ghi tệp, kiem_tra() báo nút sát nhau, nhãn đè nút/nhãn/nét, nét xiên, nét xuyên nút, nét cắt nhau.
"""
import html
import json
import os
import sys

from PIL import ImageFont

sys.stdout.reconfigure(encoding="utf-8")

FF = "Times New Roman"
TASK_FS, LBL_FS, HDR_FS, POOL_FS = 36, 31, 36, 38
TTF = ImageFont.truetype("C:/Windows/Fonts/times.ttf", TASK_FS)
TTF_I = ImageFont.truetype("C:/Windows/Fonts/timesbi.ttf", LBL_FS)
POOL_HDR, LANE_HDR = 60, 56
Y_CONTENT = POOL_HDR + LANE_HDR
GW, EV = 60, 46

S_POOL = (f"swimlane;html=1;horizontal=1;startSize={POOL_HDR};collapsible=0;fillColor=#FFFFFF;strokeColor=#000000;"
          f"strokeWidth=2;fontStyle=1;fontSize={POOL_FS};fontFamily={FF};fontColor=#000000;swimlaneFillColor=#FFFFFF;")
S_LANE = (f"swimlane;html=1;horizontal=1;startSize={LANE_HDR};collapsible=0;fillColor=#FFFFFF;strokeColor=#000000;"
          f"strokeWidth=2;fontStyle=1;fontSize={HDR_FS};fontFamily={FF};fontColor=#000000;swimlaneFillColor=#FFFFFF;")
S_TASK = (f"rounded=1;arcSize=12;whiteSpace=wrap;html=1;spacing=6;fillColor=#FFFFFF;strokeColor=#000000;strokeWidth=2;"
          f"fontSize={TASK_FS};fontFamily={FF};fontColor=#000000;")
S_GW = ("shape=mxgraph.bpmn.gateway2;html=1;perimeter=rhombusPerimeter;outlineConnect=0;outline=none;symbol=none;"
        "gwType=exclusive;fillColor=#FFFFFF;strokeColor=#000000;strokeWidth=2;")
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
    def __init__(self, title, lanes, row_h, top=70):
        self.title, self.row_h, self.top = title, row_h, top
        self.lanes, x = [], 0
        for name, w in lanes:
            self.lanes.append((name, x, w))
            x += w
        self.W = x
        self.nodes, self.edges, self.texts, self.marks = {}, [], [], []

    # ------------------------------------------------------------ toạ độ
    def X(self, lane, dx=0):
        _, left, w = self.lanes[lane]
        return left + w / 2 + dx

    def Y(self, row):
        return Y_CONTENT + self.top + row * self.row_h

    def lane_of(self, x):
        for i, (_, left, w) in enumerate(self.lanes):
            if left <= x < left + w:
                return i
        raise ValueError(x)

    # ------------------------------------------------------------ nút
    def task(self, nid, x, y, text, w=300, sub=False):
        lines = wrap_lines(text, w - 46)
        h = round(len(lines) * TASK_FS * 1.18 + 28 + (26 if sub else 0))
        self.nodes[nid] = dict(kind="task", cx=x, cy=y, w=w, h=h, text=text, sub=sub)
        if sub:
            self.marks.append((x - 13, y + h / 2 - 32, 26, 26))

    def gw(self, nid, x, y, name=None, pos="r"):
        self.nodes[nid] = dict(kind="gw", cx=x, cy=y, w=GW, h=GW, text="")
        if name:
            r = GW / 2
            nl = name.count("\n") + 1
            hh = nl * LBL_FS * 0.6 + 10
            at = {"r": (x + r + 12, y, "l"), "l": (x - r - 12, y, "r"),
                  "tr": (x + r * 0.55, y - r - hh, "l"), "tl": (x - r * 0.55, y - r - hh, "r"),
                  "br": (x + r * 0.55, y + r + hh, "l"), "bl": (x - r * 0.55, y + r + hh, "r")}[pos]
            self.text(at[0], at[1], name, at[2], italic=False, bold=True)

    def start(self, nid, x, y, label="Bắt đầu", pos="r"):
        self._event(nid, x, y, label, pos, "start")

    def end(self, nid, x, y, label="Kết thúc", pos="r"):
        self._event(nid, x, y, label, pos, "end")

    def _event(self, nid, x, y, label, pos, kind):
        self.nodes[nid] = dict(kind=kind, cx=x, cy=y, w=EV, h=EV, text="")
        if pos == "r":
            self.text(x + EV / 2 + 12, y, label, "l", italic=False)
        elif pos == "l":
            self.text(x - EV / 2 - 12, y, label, "r", italic=False)
        else:
            self.text(x, y + EV / 2 + 26, label, "c", italic=False)

    def text(self, x, y, s, align="l", italic=True, bold=False):
        """Nhãn tự do; (x, y) là điểm neo: align l = mép trái, r = mép phải, c = giữa; y là giữa khối chữ."""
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

    def midy(self, a, b):
        na, nb = self.nodes[a], self.nodes[b]
        return (na["cy"] + na["h"] / 2 + nb["cy"] - nb["h"] / 2) / 2

    def edge(self, src, ss, dst, ds=None, via=(), so=0, do=0, label=None, at=None, align="l"):
        """dst là mã nút, hoặc toạ độ (x, y) khi nét nhập vào một nét khác (không vẽ mũi tên)."""
        a = self.P(src, ss, so)
        b = self.P(dst, ds, do) if isinstance(dst, str) else dst
        self.edges.append(dict(src=src, dst=dst, pts=[a, *via, b]))
        if label:
            self.text(at[0], at[1], label, align)

    def down(self, a, b, label, left=False):
        """Nhãn cho nét đi thẳng xuống từ a tới b, đặt bên phải (hoặc trái) nét."""
        n = self.nodes[a]
        return dict(label=label, at=(n["cx"] + (-14 if left else 14), self.midy(a, b)), align="r" if left else "l")

    def side(self, g, sd, label, below=False):
        """Nhãn cho nét ra từ cạnh trái/phải của cổng, đặt phía trên (hoặc dưới) nét."""
        n = self.nodes[g]
        nl = label.count("\n") + 1
        dy = 8 + nl * LBL_FS * 0.62
        return dict(label=label, at=(n["cx"] + (GW / 2 + 12) * (1 if sd == "r" else -1),
                                     n["cy"] + (dy if below else -dy)), align="l" if sd == "r" else "r")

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
            return ov((min(p[0], q[0]), min(p[1], q[1]), max(p[0], q[0]), max(p[1], q[1])), r, m)

        ks = list(R)
        for i, a in enumerate(ks):
            for b in ks[i + 1:]:
                if ov(R[a], R[b], 24):
                    bad.append(f"nut sat/de nut: {a} {b}")
        for s, tr in T:
            for k, r in R.items():
                if ov(tr, r, 3):
                    bad.append(f"nhan de nut: {s!r} {k}")
            for i, (_, left, w) in enumerate(self.lanes):
                if tr[0] < left < tr[2] and left > 0:
                    bad.append(f"nhan cat vach lane: {s!r}")
        for i, (s1, a) in enumerate(T):
            for s2, b in T[i + 1:]:
                if ov(a, b, 2):
                    bad.append(f"nhan de nhan: {s1!r} {s2!r}")
        segs = []
        for ei, e in enumerate(self.edges):
            pts = e["pts"]
            for p, q in zip(pts, pts[1:]):
                if abs(p[0] - q[0]) > 0.01 and abs(p[1] - q[1]) > 0.01:
                    bad.append(f"net xien: {e['src']}->{e['dst']} {p}{q}")
                segs.append((ei, p, q))
                for k, r in R.items():
                    if k in (e["src"], e["dst"]):
                        continue
                    if seg_rect(p, q, r, 6):
                        bad.append(f"net sat/xuyen nut: {e['src']}->{e['dst']} qua {k}")
                for s, tr in T:
                    if seg_rect(p, q, tr, -2):
                        bad.append(f"net cat nhan: {e['src']}->{e['dst']} qua {s!r}")
        for i, (e1, p1, q1) in enumerate(segs):
            for e2, p2, q2 in segs[i + 1:]:
                if e1 == e2:
                    continue
                h1, h2 = abs(p1[1] - q1[1]) < 0.01, abs(p2[1] - q2[1]) < 0.01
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
    def xml(self, H):
        e = html.escape
        cells = ['<mxCell id="0"/>', '<mxCell id="1" parent="0"/>',
                 f'<mxCell id="pool" value="{e(self.title)}" style="{S_POOL}" vertex="1" parent="1">'
                 f'<mxGeometry x="0" y="0" width="{self.W}" height="{H}" as="geometry"/></mxCell>']
        for i, (nm, left, w) in enumerate(self.lanes):
            cells.append(f'<mxCell id="lane{i}" value="{e(nm)}" style="{S_LANE}" vertex="1" parent="pool">'
                         f'<mxGeometry x="{left}" y="{POOL_HDR}" width="{w}" height="{H - POOL_HDR}" as="geometry"/></mxCell>')
        style = {"sub": S_TASK + "spacingBottom=30;", "task": S_TASK, "gw": S_GW, "start": S_START, "end": S_END}
        for nid, n in self.nodes.items():
            li = self.lane_of(n["cx"])
            left = self.lanes[li][1]
            x, y = n["cx"] - n["w"] / 2 - left, n["cy"] - n["h"] / 2 - POOL_HDR
            cells.append(f'<mxCell id="{nid}" value="{e(n["text"])}" style="{style["sub" if n.get("sub") else n["kind"]]}" vertex="1" '
                         f'parent="lane{li}"><mxGeometry x="{x:.1f}" y="{y:.1f}" width="{n["w"]}" height="{n["h"]}" '
                         f'as="geometry"/></mxCell>')
        for i, ed in enumerate(self.edges):
            pts = ed["pts"]
            n = self.nodes[ed["src"]]
            ex, ey = (pts[0][0] - (n["cx"] - n["w"] / 2)) / n["w"], (pts[0][1] - (n["cy"] - n["h"] / 2)) / n["h"]
            st = S_EDGE + f"exitX={ex:.4f};exitY={ey:.4f};exitDx=0;exitDy=0;"
            if isinstance(ed["dst"], str):
                m = self.nodes[ed["dst"]]
                nx = (pts[-1][0] - (m["cx"] - m["w"] / 2)) / m["w"]
                ny = (pts[-1][1] - (m["cy"] - m["h"] / 2)) / m["h"]
                st += f"entryX={nx:.4f};entryY={ny:.4f};entryDx=0;entryDy=0;"
                tgt, term = f' target="{ed["dst"]}"', ""
            else:
                st += "endArrow=none;endFill=0;"
                tgt, term = "", f'<mxPoint x="{pts[-1][0]:.1f}" y="{pts[-1][1]:.1f}" as="targetPoint"/>'
            geo = '<mxGeometry relative="1" as="geometry">' + term
            if len(pts) > 2:
                geo += '<Array as="points">' + "".join(
                    f'<mxPoint x="{x:.1f}" y="{y:.1f}"/>' for x, y in pts[1:-1]) + "</Array>"
            geo += "</mxGeometry>"
            cells.append(f'<mxCell id="flow{i}" value="" style="{st}" edge="1" parent="1" source="{ed["src"]}"{tgt}>'
                         f'{geo}</mxCell>')
        for i, (x, y, w, h) in enumerate(self.marks):
            cells.append(f'<mxCell id="mark{i}" value="+" style="{S_MARK}" vertex="1" parent="1">'
                         f'<mxGeometry x="{x:.1f}" y="{y:.1f}" width="{w}" height="{h}" as="geometry"/></mxCell>')
        for i, t in enumerate(self.texts):
            fs = 1 * t["bold"] + 2 * t["italic"]
            al = dict(l="left", r="right", c="center")[t["align"]]
            st = S_TEXT + f"fontSize={LBL_FS};fontStyle={fs};align={al};verticalAlign=middle;"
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
    D = Dia("Hỗ trợ khách hàng qua chatbot", [("Khách hàng", 440), ("Chatbot (Syna)", 820), ("Hệ thống", 560)], 175)
    X, Y, P, fl = D.X, D.Y, D.P, D.edge
    M, S = 150, -215                     # cột chính và cột phụ trong lane Chatbot
    D.start("s", X(0), Y(0))
    D.task("k1", X(0), Y(1), "Gửi yêu cầu", w=330)
    D.task("c1", X(1, M), Y(2), "Xác định ý định", w=340)
    D.gw("g1", X(1, M), Y(3), "Đủ thông tin?", "r")
    D.task("c2", X(1, S), Y(3), "Hỏi làm rõ", w=270)
    D.task("k2", X(0), Y(3), "Bổ sung thông tin", w=330)
    D.task("c3", X(1, M), Y(4), "Lấy ý định tiếp theo", w=340)
    D.gw("g2", X(1, M), Y(5), "Loại yêu cầu?", "tl")
    D.task("c4", X(1, S), Y(6), "Tra cứu tri thức (RAG)", w=270)
    D.task("h1", X(2), Y(6), "Tra cứu / xử lý sản phẩm, giỏ, đơn", w=420)
    D.task("h2", X(2), Y(7), "Lập nháp, xác nhận OTP và tạo đơn", w=420)
    D.gw("m1", X(1, M), Y(8))
    D.task("c5", X(1, M), Y(9), "Trả kết quả xử lý", w=340)
    D.gw("g3", X(1, M), Y(10), "Còn ý định?", "r")
    D.end("e", X(1, M), Y(11))

    fl("s", "b", "k1", "t")
    fl("k1", "r", "c1", "t", via=[(X(1, M), Y(1))])
    fl("k2", "t", "c1", "l", via=[(X(0), Y(2))])
    fl("c1", "b", "g1", "t")
    fl("g1", "l", "c2", "r", **D.side("g1", "l", "Chưa"))
    fl("c2", "l", "k2", "r")
    fl("g1", "b", "c3", "t", **D.down("g1", "c3", "Đủ"))
    fl("c3", "b", "g2", "t")
    fl("g2", "l", "c4", "t", via=[(X(1, S), Y(5))], **D.side("g2", "l", "Kiến thức", below=True))
    fl("g2", "r", "h1", "t", via=[(X(2), Y(5))], label="Sản phẩm / giỏ / đơn", at=(X(2, -265), Y(5) - 30))
    fl("g2", "b", "h2", "l", via=[(X(1, M), Y(7))], label="Mua hàng", at=(X(1, M) + 14, Y(6)))
    fl("c4", "b", "m1", "l", via=[(X(1, S), Y(8))])
    fl("h1", "r", "m1", "r", via=[(X(2, 245), Y(6)), (X(2, 245), Y(8))])
    fl("h2", "b", (X(2), Y(8)))
    fl("m1", "b", "c5", "t")
    fl("c5", "b", "g3", "t")
    fl("g3", "l", "c3", "l", via=[(X(1, -360), Y(10)), (X(1, -360), Y(4))], **D.side("g3", "l", "Có"))
    fl("g3", "b", "e", "t", **D.down("g3", "e", "Không"))
    return D


# ====================================================================== Hình 3.8
def h38():
    D = Dia("Đặt hàng và thanh toán", [("Khách hàng", 580), ("Hệ thống", 840)], 175)
    X, Y, P, fl = D.X, D.Y, D.P, D.edge
    M, S = -180, 215
    D.start("s", X(0), Y(0))
    D.task("k1", X(0), Y(1), "Chọn thanh toán", w=440)
    D.task("k2", X(0), Y(2), "Nhập giao hàng và ưu đãi", w=440)
    D.task("h1", X(1, M), Y(2), "Kiểm tra voucher và điểm thưởng", w=400)
    D.gw("g1", X(1, M), Y(3), "Ưu đãi\nhợp lệ?", "l")
    D.task("h2", X(1, S), Y(3), "Báo lý do; bỏ ưu đãi sai", w=330)
    D.task("h3", X(1, M), Y(4), "Tính tổng tiền", w=400)
    D.task("k3", X(0), Y(4), "Chọn phương thức và xác nhận", w=440)
    D.task("h4", X(1, M), Y(5), "Kiểm tra lại giá và tồn kho", w=400)
    D.gw("g2", X(1, M), Y(6), "Đủ điều\nkiện?", "r")
    D.task("k4", X(0), Y(6), "Điều chỉnh giỏ / xác nhận lại giá", w=440)
    D.task("h5", X(1, M), Y(7), "Tạo đơn; trừ kho; báo đơn mới", w=400)
    D.gw("g3", X(1, M), Y(8), "Phương\nthức?", "l")
    D.task("h6", X(1, M), Y(9), "QR: Chờ đối soát; ghi thanh toán", w=400, sub=True)
    D.task("h7", X(1, S), Y(9), "COD: Chờ xử lý; Chưa thanh toán", w=330)
    D.gw("m1", X(1, M), Y(10))
    D.end("e", X(1, M), Y(11))

    fl("s", "b", "k1", "t")
    fl("k1", "b", "k2", "t")
    fl("k2", "r", "h1", "l")
    fl("h1", "b", "g1", "t")
    fl("g1", "r", "h2", "l", **D.side("g1", "r", "Không"))
    fl("g1", "b", "h3", "t", **D.down("g1", "h3", "Có"))
    fl("h2", "b", "h3", "r", via=[(X(1, S), Y(4))])
    fl("h3", "l", "k3", "r")
    fl("k3", "b", "h4", "l", via=[(X(0), Y(5))])
    fl("h4", "b", "g2", "t")
    fl("g2", "l", "k4", "r", **D.side("g2", "l", "Không"))
    fl("k4", "l", "k3", "l", via=[(X(0, -245), Y(6)), (X(0, -245), Y(4))])
    fl("g2", "b", "h5", "t", **D.down("g2", "h5", "Có"))
    fl("h5", "b", "g3", "t")
    fl("g3", "b", "h6", "t", **D.down("g3", "h6", "QR"))
    fl("g3", "r", "h7", "t", via=[(X(1, S), Y(8))], **D.side("g3", "r", "COD"))
    fl("h6", "b", "m1", "t", **D.down("h6", "m1", "Đã xác nhận / Đã hủy"))
    fl("h7", "b", "m1", "r", via=[(X(1, S), Y(10))])
    fl("m1", "b", "e", "t")
    return D


# ====================================================================== Hình 3.9
def h39():
    D = Dia("Xử lý và cập nhật trạng thái đơn hàng", [("Nhân viên", 580), ("Hệ thống", 840)], 175)
    X, Y, P, fl = D.X, D.Y, D.P, D.edge
    M, S = -180, 215
    D.start("s", X(0), Y(0))
    D.task("v1", X(0), Y(1), "Chọn đơn hàng", w=440)
    D.task("v2", X(0), Y(2), "Chọn trạng thái; nhập lý do hủy", w=440)
    D.task("h1", X(1, M), Y(2), "Kiểm tra quyền, trạng thái, thanh toán", w=400)
    D.gw("g1", X(1, M), Y(3), "Hợp lệ?", "l")
    D.task("h2", X(1, S), Y(3), "Báo lỗi", w=330)
    D.task("h3", X(1, M), Y(4), "Lưu trạng thái", w=400)
    D.gw("g2", X(1, M), Y(5), "Trường hợp?", "tl")
    D.task("h4", X(1, 235), Y(5), "Ghi Đã thanh toán", w=250)
    D.task("h5", X(1, M), Y(6), "Hoàn kho và điểm đã dùng", w=360)
    D.gw("m1", X(1, M), Y(7))
    D.task("h6", X(1, M), Y(8), "Thông báo; cập nhật danh sách", w=400)
    D.end("e", X(1, M), Y(9))

    fl("s", "b", "v1", "t")
    fl("v1", "b", "v2", "t")
    fl("v2", "r", "h1", "l")
    fl("h1", "b", "g1", "t")
    fl("g1", "r", "h2", "l", **D.side("g1", "r", "Không"))
    fl("h2", "t", "v2", "t", via=[(X(1, S), Y(1.5)), (X(0, 120), Y(1.5))], do=120)
    fl("g1", "b", "h3", "t", **D.down("g1", "h3", "Có"))
    fl("h3", "b", "g2", "t")
    fl("g2", "r", "h4", "l", **D.side("g2", "r", "COD hoàn thành"))
    fl("g2", "b", "h5", "t", **D.down("g2", "h5", "Hủy đơn"))
    fl("g2", "l", "m1", "l", via=[(X(1, -395), Y(5)), (X(1, -395), Y(7))], **D.side("g2", "l", "Khác", below=True))
    fl("h5", "b", "m1", "t")
    fl("h4", "b", "m1", "r", via=[(X(1, 235), Y(7))])
    fl("m1", "b", "h6", "t")
    fl("h6", "b", "e", "t")
    return D


# ====================================================================== Hình 3.10
def h310():
    D = Dia("Tạo video sản phẩm", [("Quản trị viên", 520), ("Hệ thống", 960), ("Agent kịch bản", 340)], 150, top=100)
    X, Y, P, fl = D.X, D.Y, D.P, D.edge
    QA, QB = 105, -155                   # hai cột trong lane Quản trị viên
    L, M, R = -295, 0, 295               # ba cột trong lane Hệ thống
    RR = 458                             # đường dọc sát mép phải lane Hệ thống
    W2 = 270
    D.start("s", X(0, QB), Y(0), pos="b")
    D.task("q1", X(0, QA), Y(0), "Chọn sản phẩm; chế độ duyệt", w=260)
    D.task("h1", X(1, L), Y(0), "Tạo việc; xếp hàng đợi", w=W2)
    D.task("h2", X(1, M), Y(0), "Lấy dữ liệu và tri thức RAG", w=W2)
    D.task("a1", X(2), Y(0), "Hai agent viết và biên tập", w=290)
    D.task("h3", X(1, M), Y(1.2), "Kiểm tra; tự sửa tối đa 3 lần", w=W2)
    D.gw("g1", X(1, M), Y(2.3), "Kịch bản đạt?", "l")
    D.gw("g2", X(1, M), Y(3.3), "Chế độ duyệt?", "br")
    D.task("q2", X(0, QA), Y(3.3), "Đọc, sửa kịch bản", w=260)
    D.gw("g3", X(0, QA), Y(4.5), "Thao tác?", "bl")
    D.task("q3", X(0, QB), Y(5.6), "Hủy công việc", w=200)
    D.task("h4", X(1, L), Y(4.5), "Kiểm duyệt lại; tự sửa tối đa 3 lần", w=W2)
    D.gw("g4", X(1, L), Y(5.7), "Kết quả?", "l")
    D.task("h5", X(1, R), Y(5.7), "Ghi lỗi; chờ xử lý", w=W2)
    D.gw("m1", X(1, M), Y(6.8))
    D.task("h6", X(1, M), Y(7.8), "Tạo giọng; dựng Syna; trộn nhạc", w=W2)
    D.task("h7", X(1, M), Y(8.9), "Kiểm tra video", w=W2)
    D.gw("g5", X(1, M), Y(9.9), "Video đạt?", "l")
    D.task("h9", X(1, 320), Y(9.9), "Ghi lỗi; chưa xuất bản", w=230)
    D.task("h8", X(1, M), Y(10.9), "Lưu video hoàn chỉnh", w=W2)
    D.gw("g6", X(1, M), Y(11.9), "Chế độ xuất bản?", "r")
    D.task("q4", X(0, QA), Y(11.9), "Chọn liên kết; xuất bản", w=260)
    D.task("h10", X(1, L), Y(13), "Kiểm tra và gắn video", w=W2)
    D.task("h11", X(1, M), Y(13), "Tự động gắn vào sản phẩm", w=W2)
    D.gw("m2", X(1, M), Y(14.1))
    D.end("e", X(1, M), Y(15))

    fl("s", "r", "q1", "l")
    fl("q1", "r", "h1", "l")
    fl("h1", "r", "h2", "l")
    fl("h2", "r", "a1", "l")
    fl("a1", "b", "h3", "r", via=[(X(2), Y(1.2))])
    fl("h3", "b", "g1", "t")
    fl("g1", "r", "h5", "t", via=[(X(1, R), Y(2.3))], **D.side("g1", "r", "Không đạt"))
    fl("g1", "b", "g2", "t", **D.down("g1", "g2", "Đạt"))
    fl("g2", "l", "q2", "r", **D.side("g2", "l", "Thủ công"))
    fl("g2", "b", "m1", "t", label="Tự động", at=(X(1, M) + 14, Y(4.6)))
    fl("q2", "b", "g3", "t")
    fl("g3", "l", "q3", "t", via=[(X(0, QB), Y(4.5))], **D.side("g3", "l", "Hủy"))
    fl("g3", "r", "h4", "l", **D.side("g3", "r", "Có sửa"))
    fl("g3", "b", "m1", "l", via=[(X(0, QA), Y(6.8))], label="Chấp nhận", at=(X(0, QA) - 14, Y(6.2)), align="r")
    fl("h4", "b", "g4", "t")
    fl("g4", "b", (X(1, L), Y(6.8)), **D.down("g4", "m1", "Đạt"))
    fl("g4", "r", "h5", "l", **D.side("g4", "r", "Không đạt"))
    fl("m1", "b", "h6", "t")
    fl("h6", "b", "h7", "t")
    fl("h7", "b", "g5", "t")
    fl("g5", "r", "h9", "l", **D.side("g5", "r", "Không đạt"))
    fl("g5", "b", "h8", "t", **D.down("g5", "h8", "Đạt"))
    fl("h8", "b", "g6", "t")
    fl("g6", "l", "q4", "r", **D.side("g6", "l", "Thủ công"))
    fl("g6", "b", "h11", "t", **D.down("g6", "h11", "Tự động"))
    fl("q4", "b", "h10", "l", via=[(X(0, QA), Y(13))])
    fl("h10", "b", "m2", "l", via=[(X(1, L), Y(14.1))])
    fl("h11", "b", "m2", "t")
    fl("q3", "b", (X(1, L), Y(14.1)), via=[(X(0, QB), Y(14.1))], label="Đã hủy", at=(X(0, QB) + 14, Y(9.5)))
    fl("h5", "r", "m2", "r", via=[(X(1, RR), Y(5.7)), (X(1, RR), Y(14.1))])
    fl("h9", "b", (X(1, 320), Y(14.1)))
    fl("m2", "b", "e", "t")
    return D


# ====================================================================== Hình 3.11
def h311():
    D = Dia("Tư vấn sản phẩm qua chatbot", [("Khách hàng", 460), ("Chatbot (Syna)", 820), ("Hệ thống", 600)], 175)
    X, Y, P, fl = D.X, D.Y, D.P, D.edge
    M, S = 150, -215
    D.start("s", X(0), Y(0))
    D.task("k1", X(0), Y(1), "Gửi nhu cầu tư vấn", w=340)
    D.task("c1", X(1, M), Y(2), "Phân loại ý định", w=340)
    D.task("h1", X(2), Y(2), "Lấy hồ sơ da và giỏ hàng", w=440)
    D.gw("g1", X(1, M), Y(3), "Đủ thông tin\nvề da?", "tr")
    D.task("c2", X(1, S), Y(3), "Hỏi thêm một câu về da", w=290)
    D.task("k2", X(0), Y(3), "Trả lời câu hỏi", w=340)
    D.gw("g2", X(1, M), Y(4), "Dấu hiệu cần\nđi khám?", "r")
    D.task("c3", X(1, S), Y(4.6), "Khuyên gặp bác sĩ; chỉ gợi ý dịu nhẹ", w=290)
    D.task("h2", X(2), Y(5.6), "Tìm và xếp hạng sản phẩm phù hợp", w=440)
    D.task("h3", X(2), Y(6.6), "Kiểm tra xung đột với giỏ hàng", w=440)
    D.task("c4", X(1, M), Y(7.6), "Viết lời tư vấn, tối đa 3 sản phẩm kèm lý do", w=340)
    D.task("c5", X(1, M), Y(8.7), "Kiểm tra giá và nội dung trả lời", w=340)
    D.task("k3", X(0), Y(9.7), "Xem gợi ý", w=340)
    D.gw("g3", X(0), Y(10.7), "Thêm vào\ngiỏ?", "l")
    D.task("h4", X(2), Y(10.7), "Thêm vào giỏ hàng", w=440)
    D.gw("m1", X(0), Y(11.8))
    D.end("e", X(0), Y(12.7))

    fl("s", "b", "k1", "t")
    fl("k1", "r", "c1", "t", via=[(X(1, M), Y(1))])
    fl("c1", "r", "h1", "l")
    fl("h1", "b", "g1", "r", via=[(X(2), Y(3))])
    fl("g1", "l", "c2", "r", **D.side("g1", "l", "Chưa"))
    fl("c2", "l", "k2", "r")
    fl("k2", "t", "c1", "l", via=[(X(0), Y(2))])
    fl("g1", "b", "g2", "t", **D.down("g1", "g2", "Đủ"))
    fl("g2", "l", "c3", "t", via=[(X(1, S), Y(4))], **D.side("g2", "l", "Có"))
    fl("g2", "b", "h2", "l", via=[(X(1, M), Y(5.6))], label="Không", at=(X(1, M) + 14, Y(4.8)))
    fl("c3", "b", (X(1, M), Y(5.6)), via=[(X(1, S), Y(5.6))])
    fl("h2", "b", "h3", "t")
    fl("h3", "b", "c4", "r", via=[(X(2), Y(7.6))])
    fl("c4", "b", "c5", "t")
    fl("c5", "b", "k3", "r", via=[(X(1, M), Y(9.7))])
    fl("k3", "b", "g3", "t")
    fl("g3", "r", "h4", "l", **D.side("g3", "r", "Có"))
    fl("g3", "b", "m1", "t", **D.down("g3", "m1", "Không"))
    fl("h4", "b", "m1", "r", via=[(X(2), Y(11.8))])
    fl("m1", "b", "e", "t")
    return D


# ====================================================================== Hình 3.12
def h312():
    D = Dia("Quét nhãn thành phần qua chatbot", [("Khách hàng", 460), ("Hệ thống", 640), ("Chatbot (Syna)", 820)], 170)
    X, Y, P, fl = D.X, D.Y, D.P, D.edge
    A, AS = -150, 250
    D.start("s", X(0), Y(0))
    D.task("k1", X(0), Y(1), "Chụp hoặc chọn ảnh nhãn", w=340)
    D.task("h1", X(1), Y(2), "Kiểm tra định dạng, dung lượng và số lần gửi", w=420)
    D.gw("g1", X(1), Y(3), "Ảnh hợp lệ?", "r")
    D.task("k2", X(0), Y(3), "Xem thông báo lỗi", w=340)
    D.task("h2", X(1), Y(4.4), "Lấy giỏ hàng và hồ sơ da", w=420)
    D.task("a1", X(2, A), Y(4.4), "Đọc chữ trên nhãn bằng VLM", w=400)
    D.gw("g2", X(2, A), Y(5.4), "Đọc được\nnhãn?", "l")
    D.task("a6", X(2, AS), Y(6.4), "Báo chưa đọc được ảnh; đề nghị dán danh sách", w=240)
    D.task("a2", X(2, A), Y(6.4), "Chuẩn hóa và đối chiếu dữ liệu thành phần", w=400)
    D.task("a3", X(2, A), Y(7.4), "Đối chiếu xung đột với giỏ hàng", w=400)
    D.task("a4", X(2, A), Y(8.4), "Đánh giá mức phù hợp với hồ sơ da", w=400)
    D.task("a5", X(2, A), Y(9.4), "Lập lưu ý sử dụng và gợi ý thay thế", w=400)
    D.task("h3", X(1), Y(10.5), "Hiển thị thẻ kết quả", w=420)
    D.task("k3", X(0), Y(11.5), "Xem thẻ kết quả", w=340)
    D.gw("g3", X(0), Y(12.5), "Thành phần\nđúng?", "tr")
    D.end("e2", X(1), Y(12.5))
    D.task("k4", X(0), Y(13.5), "Sửa danh sách; chọn Phân tích lại", w=340)

    fl("s", "b", "k1", "t")
    fl("k1", "r", "h1", "t", via=[(X(1), Y(1))])
    fl("h1", "b", "g1", "t")
    fl("g1", "l", "k2", "r", **D.side("g1", "l", "Không"))
    fl("k2", "t", "k1", "b")
    fl("g1", "b", "h2", "t", **D.down("g1", "h2", "Có"))
    fl("h2", "r", "a1", "l")
    fl("a1", "b", "g2", "t")
    fl("g2", "r", "a6", "t", via=[(X(2, AS), Y(5.4))], **D.side("g2", "r", "Không"))
    fl("g2", "b", "a2", "t", **D.down("g2", "a2", "Có"))
    fl("a2", "b", "a3", "t")
    fl("a3", "b", "a4", "t")
    fl("a4", "b", "a5", "t")
    fl("a5", "b", "h3", "r", via=[(X(2, A), Y(10.5))])
    fl("a6", "b", (X(2, A), Y(10.5)), via=[(X(2, AS), Y(10.5))])
    fl("h3", "b", "k3", "r", via=[(X(1), Y(11.5))])
    fl("k3", "b", "g3", "t")
    fl("g3", "r", "e2", "l", **D.side("g3", "r", "Đúng", below=True))
    fl("g3", "b", "k4", "t", **D.down("g3", "k4", "Sai"))
    fl("k4", "l", "a2", "l", via=[(X(0, -205), Y(13.5)), (X(0, -205), Y(6.4))])
    return D


ALL = [("Hinh_3.7_So_do_BPMN_quy_trinh_ho_tro_khach_hang_qua_chatbot", h37),
       ("Hinh_3.8_So_do_BPMN_quy_trinh_dat_hang_va_thanh_toan", h38),
       ("Hinh_3.9_So_do_BPMN_quy_trinh_xu_ly_va_cap_nhat_trang_thai_don_hang", h39),
       ("Hinh_3.10_So_do_BPMN_quy_trinh_tao_video_san_pham", h310),
       ("Hinh_3.11_So_do_BPMN_quy_trinh_tu_van_qua_chatbot", h311),
       ("Hinh_3.12_So_do_BPMN_quy_trinh_quet_nhan_thanh_phan_qua_chatbot", h312)]

VIEWER = "https://viewer.diagrams.net/js/viewer-static.min.js"

if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    only = sys.argv[2:]
    sizes = {}
    for fname, fn in ALL:
        if only and not any(o in fname for o in only):
            continue
        D = fn()
        D.kiem_tra(fname)
        bottom = max([n["cy"] + n["h"] / 2 for n in D.nodes.values()] + [t["y"] + t["h"] for t in D.texts])
        H = int(bottom + 30)
        xml = D.xml(H)
        open(os.path.join(out, fname + ".drawio"), "w", encoding="utf-8").write(xml)
        cfg = {"xml": xml, "toolbar": "", "nav": False, "resize": False, "border": 0, "zoom": 1,
               "highlight": "none", "lightbox": False}
        page = ('<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#fff}</style>'
                f'</head><body><div class="mxgraph" style="width:{D.W + 20}px;height:{H + 20}px" '
                f'data-mxgraph="{html.escape(json.dumps(cfg))}"></div><script src="{VIEWER}"></script></body></html>')
        open(os.path.join(out, fname + ".html"), "w", encoding="utf-8").write(page)
        sizes[fname] = (D.W + 20, H + 160)
    json.dump(sizes, open(os.path.join(out, "sizes.json"), "w"), indent=1)
    print(json.dumps(sizes))
