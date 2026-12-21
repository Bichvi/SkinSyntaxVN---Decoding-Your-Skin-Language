# -*- coding: utf-8 -*-
"""Sơ đồ BPMN quy trình tạo video sản phẩm và livestream bằng AI (Syna), pool dọc, in A4 dọc.

Dựa trên Hình 3.10 (gen_bpmn_doc.h310). Phần chung (tạo việc, viết và duyệt kịch bản) giữ màu đen,
nhánh tạo video tô xanh dương, nhánh livestream tô cam để người đọc phân biệt hai nhánh.
    python gen_bpmn_video_live.py <thư_mục_ra>
    python render_drawio.py <thư_mục_ra> 1.5
"""
import html
import json
import os
import sys

import gen_bpmn_doc as G
from gen_bpmn_doc import Dia, EV, GW, LBL_FS, POOL_HDR, FF

# (viền, nền) theo nhánh; None là phần chung, giữ đen trắng như các hình khác
COLORS = {None: ("#000000", "#FFFFFF"), "video": ("#1F5FA8", "#E4EEFB"), "live": ("#C55A11", "#FCE6D6")}
S_TIMER = ("shape=mxgraph.bpmn.event;html=1;perimeter=ellipsePerimeter;outlineConnect=0;aspect=fixed;"
           "outline=catching;symbol=timer;strokeWidth=2;")


class DiaC(Dia):
    """Dia có màu theo nhánh: đặt self.col trước khi thêm nút, nét, nhãn."""

    def __init__(self, *a, **k):
        super().__init__(*a, **k)
        self.col = None

    def task(self, nid, *a, **k):
        super().task(nid, *a, **k)
        self.nodes[nid]["col"] = self.col

    def gw(self, nid, *a, **k):
        super().gw(nid, *a, **k)
        self.nodes[nid]["col"] = self.col

    def _event(self, nid, *a, **k):
        super()._event(nid, *a, **k)
        self.nodes[nid]["col"] = self.col

    def timer(self, nid, x, y, label, pos="r"):
        self._event(nid, x, y, label, pos, "timer")

    def text(self, *a, **k):
        super().text(*a, **k)
        self.texts[-1]["col"] = self.col

    def edge(self, *a, **k):
        n = len(self.texts)
        super().edge(*a, **k)
        self.edges[-1]["col"] = self.col
        for t in self.texts[n:]:
            t["col"] = self.col

    def xml(self, H):
        e = html.escape

        def paint(style, col, fill=True):
            sc, fc = COLORS[col]
            style = style.replace("strokeColor=#000000;", f"strokeColor={sc};")
            if fill:
                style = style.replace("fillColor=#FFFFFF;", f"fillColor={fc};")
            return style

        cells = ['<mxCell id="0"/>', '<mxCell id="1" parent="0"/>',
                 f'<mxCell id="pool" value="{e(self.title)}" style="{G.S_POOL}" vertex="1" parent="1">'
                 f'<mxGeometry x="0" y="0" width="{self.W}" height="{H}" as="geometry"/></mxCell>']
        for i, (nm, left, w) in enumerate(self.lanes):
            cells.append(f'<mxCell id="lane{i}" value="{e(nm)}" style="{G.S_LANE}" vertex="1" parent="pool">'
                         f'<mxGeometry x="{left}" y="{POOL_HDR}" width="{w}" height="{H - POOL_HDR}" as="geometry"/></mxCell>')
        base = {"task": G.S_TASK, "gw": G.S_GW, "start": G.S_START, "end": G.S_END,
                "timer": S_TIMER + "fillColor=#FFFFFF;strokeColor=#000000;"}
        for nid, n in self.nodes.items():
            li = self.lane_of(n["cx"])
            left = self.lanes[li][1]
            x, y = n["cx"] - n["w"] / 2 - left, n["cy"] - n["h"] / 2 - POOL_HDR
            st = paint(base[n["kind"]], n.get("col"), fill=n["kind"] in ("task", "gw"))
            cells.append(f'<mxCell id="{nid}" value="{e(n["text"])}" style="{st}" vertex="1" '
                         f'parent="lane{li}"><mxGeometry x="{x:.1f}" y="{y:.1f}" width="{n["w"]}" height="{n["h"]}" '
                         f'as="geometry"/></mxCell>')
        for i, ed in enumerate(self.edges):
            pts = ed["pts"]
            n = self.nodes[ed["src"]]
            ex, ey = (pts[0][0] - (n["cx"] - n["w"] / 2)) / n["w"], (pts[0][1] - (n["cy"] - n["h"] / 2)) / n["h"]
            st = paint(G.S_EDGE, ed.get("col")) + f"exitX={ex:.4f};exitY={ey:.4f};exitDx=0;exitDy=0;"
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
        for i, t in enumerate(self.texts):
            fs = 1 * t["bold"] + 2 * t["italic"]
            al = dict(l="left", r="right", c="center")[t["align"]]
            fc = COLORS[t.get("col")][0]
            st = (G.S_TEXT.replace("fontColor=#000000;", f"fontColor={fc};")
                  + f"fontSize={LBL_FS};fontStyle={fs};align={al};verticalAlign=middle;")
            val = e(t["s"]).replace("\n", "&lt;br&gt;")
            cells.append(f'<mxCell id="lbl{i}" value="{val}" style="{st}" vertex="1" parent="1">'
                         f'<mxGeometry x="{t["x"]:.1f}" y="{t["y"]:.1f}" width="{t["w"]:.0f}" height="{t["h"]:.0f}" '
                         f'as="geometry"/></mxCell>')
        cells += self.legend_cells()
        return (f'<mxfile host="app.diagrams.net"><diagram name="{e(self.title)}" id="{e(self.title)}">'
                f'<mxGraphModel dx="1200" dy="800" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" '
                f'arrows="1" fold="0" page="0" pageScale="1" math="0" shadow="0"><root>'
                + "".join(cells) + "</root></mxGraphModel></diagram></mxfile>")

    def legend_cells(self):
        """Khung chú thích màu đặt trong vùng trống của lane cuối."""
        x0, y0 = self.legend_at
        rows = [(None, "Phần chung"), ("video", "Nhánh tạo video"), ("live", "Nhánh livestream")]
        fs = LBL_FS
        w, h = 316, 70 + len(rows) * 62
        out = [f'<mxCell id="lg" value="Chú thích" style="rounded=0;html=1;whiteSpace=wrap;fillColor=#FFFFFF;'
               f'strokeColor=#000000;strokeWidth=1.5;verticalAlign=top;fontStyle=1;fontSize={fs};fontFamily={FF};'
               f'spacingTop=6;" vertex="1" parent="1"><mxGeometry x="{x0}" y="{y0}" width="{w}" height="{h}" '
               f'as="geometry"/></mxCell>']
        for i, (col, name) in enumerate(rows):
            sc, fc = COLORS[col]
            y = y0 + 62 + i * 62
            out.append(f'<mxCell id="lgb{i}" value="" style="rounded=1;arcSize=12;html=1;fillColor={fc};strokeColor={sc};'
                       f'strokeWidth=2;" vertex="1" parent="1"><mxGeometry x="{x0 + 18}" y="{y}" width="56" height="40" '
                       f'as="geometry"/></mxCell>')
            out.append(f'<mxCell id="lgt{i}" value="{html.escape(name)}" style="text;html=1;strokeColor=none;'
                       f'fillColor=none;align=left;verticalAlign=middle;fontSize={fs};fontFamily={FF};fontColor={sc};" '
                       f'vertex="1" parent="1"><mxGeometry x="{x0 + 86}" y="{y}" width="{w - 96}" height="40" '
                       f'as="geometry"/></mxCell>')
        return out


def h310_live():
    D = DiaC("Tạo video sản phẩm và livestream", [("Quản trị viên", 520), ("Hệ thống", 1300), ("Agent kịch bản", 340)],
             150, top=100)
    X, Y, fl = D.X, D.Y, D.edge
    QA, QB = 105, -155                   # hai cột trong lane Quản trị viên
    LV, L, M, R, RR = -490, -195, 100, 395, 600
    RH = 425                             # cột phải của nhánh video, chừa chỗ cho nhãn   # các cột trong lane Hệ thống
    W2 = 270

    # ---------------- phần chung: tạo việc, viết và duyệt kịch bản
    D.col = None
    D.start("s", X(0, QB), Y(0), pos="b")
    D.task("q1", X(0, QA), Y(0), "Chọn sản phẩm, mục đích, chế độ duyệt", w=260)
    D.task("h1", X(1, L), Y(0), "Tạo việc; xếp hàng đợi", w=W2)
    D.task("h2", X(1, M), Y(0), "Lấy dữ liệu và tri thức RAG", w=W2)
    D.task("a1", X(2), Y(0), "Hai agent viết và biên tập", w=290)
    D.task("h3", X(1, M), Y(1.2), "Kiểm tra; tự sửa tối đa 3 lần", w=W2)
    D.gw("g1", X(1, M), Y(2.3), "Kịch bản đạt?", "l")
    D.gw("g2", X(1, M), Y(3.3), "Chế độ duyệt?", "br")
    D.task("q2", X(0, QA), Y(3.3), "Đọc, sửa kịch bản", w=260)
    D.gw("g3", X(0, QA), Y(4.5), "Thao tác?", "bl")
    D.task("q3", X(0, QB), Y(5.6), "Hủy công việc", w=200)
    D.end("ec", X(0, QB), Y(6.8), "Đã hủy", pos="r")
    D.task("h4", X(1, L), Y(4.5), "Kiểm duyệt lại; tự sửa tối đa 3 lần", w=W2)
    D.gw("g4", X(1, L), Y(5.7), "Kết quả?", "l")
    D.task("h5", X(1, R), Y(5.7), "Ghi lỗi; chờ xử lý", w=W2)
    D.gw("m1", X(1, M), Y(6.8))
    D.gw("gp", X(1, M), Y(7.8), "Mục đích?", "r")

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
    fl("q3", "b", "ec", "t")
    fl("g3", "r", "h4", "l", **D.side("g3", "r", "Có sửa"))
    fl("g3", "b", "m1", "l", via=[(X(0, QA), Y(6.8))], label="Chấp nhận", at=(X(0, QA) - 14, Y(6.2)), align="r")
    fl("h4", "b", "g4", "t")
    fl("g4", "b", (X(1, L), Y(6.8)), **D.down("g4", "m1", "Đạt"))
    fl("g4", "r", "h5", "l", **D.side("g4", "r", "Không đạt"))
    fl("m1", "b", "gp", "t")

    # ---------------- nhánh livestream (cam)
    D.col = "live"
    D.task("l1", X(1, LV), Y(7.8), "Dựng clip từng sản phẩm; ghép chương trình live", w=W2)
    D.task("q5", X(0, QA), Y(7.8), "Đặt deal: giá live, số suất", w=260)
    D.timer("t1", X(1, LV), Y(9.0), "Đến giờ phát")
    D.task("l2", X(1, LV), Y(10.0), "Kiểm tra video gốc và kênh phát", w=W2)
    D.gw("gl", X(1, LV), Y(11.2), "Sẵn sàng?", "tr")
    D.task("l9", X(1, L), Y(12.4), "Ghi lỗi; cần xử lý", w=W2)
    D.task("l3", X(1, LV), Y(12.4), "Phát live trên kênh nội bộ", w=W2)
    D.task("l4", X(1, LV), Y(13.6), "Ghim sản phẩm Syna đang giới thiệu; mở deal", w=W2)
    D.task("l5", X(1, LV), Y(15.1), "Hết giờ: đóng phiên; lưu bản ghi xem lại", w=W2)
    D.gw("ml", X(1, LV), Y(16.2))
    D.end("el", X(1, LV), Y(17.1))

    fl("gp", "l", "l1", "r", **D.side("gp", "l", "Livestream"))
    fl("l1", "l", "q5", "r")
    fl("q5", "b", "t1", "l", via=[(X(0, QA), Y(9.0))])
    fl("t1", "b", "l2", "t")
    fl("l2", "b", "gl", "t")
    fl("gl", "r", "l9", "t", via=[(X(1, L), Y(11.2))], **D.side("gl", "r", "Chưa", below=True))
    fl("gl", "b", "l3", "t", label="Đạt", at=(X(1, LV) + 14, D.midy("gl", "l3") + 8))
    fl("l3", "b", "l4", "t")
    fl("l4", "b", "l5", "t")
    fl("l5", "b", "ml", "t")
    fl("l9", "b", "ml", "r", via=[(X(1, L), Y(16.2))])
    fl("ml", "b", "el", "t")

    # ---------------- nhánh tạo video (xanh)
    D.col = "video"
    D.task("h6", X(1, M), Y(9.0), "Tạo giọng; dựng Syna; trộn nhạc", w=W2)
    D.task("h7", X(1, M), Y(10.1), "Kiểm tra video", w=W2)
    D.gw("g5", X(1, M), Y(11.1), "Video đạt?", "tl")
    D.task("h9", X(1, RH), Y(11.1), "Ghi lỗi; chưa xuất bản", w=260)
    D.task("h8", X(1, M), Y(12.1), "Lưu video hoàn chỉnh", w=W2)
    D.gw("g6", X(1, M), Y(13.1), "Chế độ\nxuất bản?", "bl")
    D.task("h11", X(1, RH), Y(13.1), "Tự động gắn vào sản phẩm", w=260)
    D.task("q4", X(0, QA), Y(17.8), "Chọn liên kết; xuất bản", w=260)
    D.task("h10", X(1, L), Y(18.9), "Kiểm tra và gắn video", w=W2)
    D.gw("m2", X(1, M), Y(18.9))
    D.end("e", X(1, M), Y(19.8))

    fl("gp", "b", "h6", "t", **D.down("gp", "h6", "Video"))
    fl("h6", "b", "h7", "t")
    fl("h7", "b", "g5", "t")
    fl("g5", "r", "h9", "l", **D.side("g5", "r", "Không đạt"))
    fl("g5", "b", "h8", "t", **D.down("g5", "h8", "Đạt"))
    fl("h8", "b", "g6", "t")
    fl("g6", "r", "h11", "l", **D.side("g6", "r", "Tự động"))
    fl("g6", "b", "q4", "r", via=[(X(1, M), Y(17.8))], label="Thủ công", at=(X(1, M) + 14, Y(15.6)))
    fl("q4", "b", "h10", "l", via=[(X(0, QA), Y(18.9))])
    fl("h10", "r", "m2", "l")
    fl("h11", "b", "m2", "r", via=[(X(1, RH), Y(18.9))])
    D.col = None
    fl("h5", "r", (X(1, RH), Y(16.4)), via=[(X(1, RR), Y(5.7)), (X(1, RR), Y(16.4))])
    D.col = "video"
    fl("h9", "r", (X(1, RR), Y(11.1)))
    fl("m2", "b", "e", "t")

    D.legend_at = (X(2) - 158, Y(3))
    return D


NAME = "Hinh_3.10_So_do_BPMN_quy_trinh_tao_video_san_pham_va_livestream"

if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    D = h310_live()
    D.kiem_tra(NAME)
    bottom = max([n["cy"] + n["h"] / 2 for n in D.nodes.values()] + [t["y"] + t["h"] for t in D.texts])
    H = int(bottom + 30)
    xml = D.xml(H)
    open(os.path.join(out, NAME + ".drawio"), "w", encoding="utf-8").write(xml)
    cfg = {"xml": xml, "toolbar": "", "nav": False, "resize": False, "border": 0, "zoom": 1,
           "highlight": "none", "lightbox": False}
    page = ('<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#fff}</style>'
            f'</head><body><div class="mxgraph" style="width:{D.W + 20}px;height:{H + 20}px" '
            f'data-mxgraph="{html.escape(json.dumps(cfg))}"></div><script src="{G.VIEWER}"></script></body></html>')
    open(os.path.join(out, NAME + ".html"), "w", encoding="utf-8").write(page)
    sizes = {NAME: (D.W + 20, H + 160)}
    json.dump(sizes, open(os.path.join(out, "sizes.json"), "w"), indent=1)
    print(json.dumps(sizes))
