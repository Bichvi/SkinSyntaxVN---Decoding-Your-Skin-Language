# -*- coding: utf-8 -*-
"""Sinh sơ đồ domain và sơ đồ CSDL (tổng thể + phân rã) ra .drawio và .svg. Chạy: python gen_domain_csdl.py <thư_mục_ra>"""
import json
import os
import sys
from collections import OrderedDict, defaultdict
from xml.sax.saxutils import escape

import dm_data as D

HERE = os.path.dirname(os.path.abspath(__file__))
SC = json.load(open(os.path.join(HERE, "schema_mongo.json"), encoding="utf-8"))
OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)
GNAME = {g: n for g, n, _ in D.GROUPS}
GOF = {c: g for g, _, L in D.GROUPS for c in L}
FK = defaultdict(set)
for a, f, b, *_ in D.REL:
    FK[a].add(f.split(".")[0])


def fields(c):
    out = []
    pk = D.PK.get(c, "_id")
    for k, t in SC[c]["fields"].items():
        if k in D.DROP or (k == "_id" and pk != "_id"):
            continue
        ts = [D.TYPE[x] for x in t if x != "NoneType"] or [D.NULLTYPE.get((c, k), "String")]
        ts = ["Int32"] if ts[0] == "Null" else ts
        out.append((k, ts[0], "PK" if k == pk else ("FK" if k in FK[c] else ""), "NoneType" in t))
    out.sort(key=lambda r: {"PK": 0, "FK": 1, "": 2}[r[2]])
    return out


def attrs(c):
    return [a.split(":") for a in D.CLS[c][1].split()]


class Box:
    def __init__(self, c, mode, full, ext=False):
        self.c, self.ext, self.mode = c, ext, mode
        if mode == "domain":
            self.title = D.CLS[c][0]
            A = attrs(c)
            rows = A if full else A[:2]
            if ext:
                rows = A[:1]
            self.rows = [("- " + n + ": " + t, "", "", False) for n, t in rows]
            self.more = 0 if full and not ext else len(A) - len(rows)
        else:
            self.title = c
            F = fields(c)
            rows = F if full else F[:2]
            if ext:
                rows = F[:1]
            self.rows = [(n, t, k, nl) for n, t, k, nl in rows]
            self.more = 0 if full and not ext else len(F) - len(rows)
        self.rh, self.th = (17, 24)
        self.h = self.th + self.rh * (len(self.rows) + (1 if self.more and not ext else 0)) + 6


class Diagram:
    def __init__(self, mode, full, title, sub):
        self.mode, self.full, self.title, self.sub = mode, full, title, sub
        self.pos = OrderedDict()           # c -> (row, col)
        self.box = {}
        self.groups = []                   # (tên, r1, r2, c1, c2)
        self.W = 206 if not full else 232
        self.CG0, self.RG0 = (30, 34) if not full else (40, 44)

    def add(self, c, r, k, ext=False):
        self.pos[c] = (r, k)
        self.box[c] = Box(c, self.mode, self.full, ext)

    def layout(self, rels):
        self.rels = rels
        nr = max(r for r, _ in self.pos.values()) + 1
        nc = max(k for _, k in self.pos.values()) + 1
        self.nr, self.nc = nr, nc
        plans = []
        for a, f, b, ca, cb, kind in rels:
            ra, ka = self.pos[a]
            rb, kb = self.pos[b]
            if a == b:
                plans.append(dict(t="self", a=a, b=b))
            elif ra == rb and abs(ka - kb) == 1:
                plans.append(dict(t="side", a=a, b=b))
            else:
                if ra < rb:
                    sa, sb, ha, hb = "b", "t", ra + 1, rb
                elif ra > rb:
                    sa, sb, ha, hb = "t", "b", ra, rb + 1
                else:
                    sa = sb = "b" if ra < nr - 1 or nr == 1 else "t"
                    ha = hb = ra + 1 if sa == "b" else ra
                p = dict(t="ch", a=a, b=b, sa=sa, sb=sb, ha=ha, hb=hb)
                if ha != hb:
                    lo, hi = sorted((ka, kb))
                    cand = range(0, nc + 1)
                    load = defaultdict(int)
                    for q in plans:
                        if q.get("g") is not None:
                            load[q["g"]] += 1
                    # máng dọc: gần đường thẳng nối hai cột nhất, ưu tiên ít tải
                    p["g"] = min(cand, key=lambda g: (max(0, lo - g + 0, g - hi - 1) * 3 + abs(g - (kb + .5)) * .4 + load[g] * .12))
                plans.append(p)
        for p, r in zip(plans, rels):
            p["rel"] = r
        # cổng ra vào
        ports = defaultdict(list)
        for i, p in enumerate(plans):
            if p["t"] == "ch":
                ports[(p["a"], p["sa"])].append((i, "a"))
                ports[(p["b"], p["sb"])].append((i, "b"))
        ORD = {}
        for (c, s), L in ports.items():
            def key(x):
                p = plans[x[0]]
                o = p["b"] if x[1] == "a" else p["a"]
                return self.pos[o][1] + (0.5 * (p["g"] - self.pos[o][1]) if p.get("g") is not None else 0)
            L.sort(key=key)
            for j, x in enumerate(L):
                ORD[x] = (j + 1) / (len(L) + 1)
        sidep = defaultdict(list)
        for i, p in enumerate(plans):
            if p["t"] == "side":
                sidep[(p["a"], p["b"])].append(i)
        # tọa độ x sơ bộ để gán làn
        GX = lambda g: g * 1000 - 100
        PX = lambda x, p: self.pos[p["a" if x[1] == "a" else "b"]][1] * 1000 + ORD[x] * 800
        hl, vl = defaultdict(list), defaultdict(list)
        for i, p in enumerate(plans):
            if p["t"] != "ch":
                continue
            xa, xb = PX((i, "a"), p), PX((i, "b"), p)
            if p.get("g") is None:
                hl[p["ha"]].append((min(xa, xb), max(xa, xb), i, "h1"))
            else:
                gx = GX(p["g"])
                hl[p["ha"]].append((min(xa, gx), max(xa, gx), i, "h1"))
                hl[p["hb"]].append((min(xb, gx), max(xb, gx), i, "h2"))
                vl[p["g"]].append((min(p["ha"], p["hb"]), max(p["ha"], p["hb"]), i, "v"))

        def lanes(L, pad):
            L.sort(key=lambda t: (t[0], t[1]))
            ends, res = [], {}
            for s, e, i, k in L:
                for j, x in enumerate(ends):
                    if x + pad < s:
                        ends[j] = e
                        res[(i, k)] = j
                        break
                else:
                    ends.append(e)
                    res[(i, k)] = len(ends) - 1
            return res, len(ends)
        lane, hn, vn = {}, defaultdict(int), defaultdict(int)
        for h, L in hl.items():
            r, n = lanes(L, 60)
            lane.update(r); hn[h] = n
        for g, L in vl.items():
            r, n = lanes(L, 0.4)
            lane.update(r); vn[g] = n
        LP = 9 if not self.full else 11
        self.gutter = {}
        x = 24 + (vn[0] * LP + 12 if vn[0] else 0)
        self.gutter[0] = (24, x)
        self.cx = {}
        gpad = 10 if self.groups else 0
        for k in range(nc):
            self.cx[k] = x
            x += self.W
            w = max(self.CG0, vn[k + 1] * LP + 26)
            self.gutter[k + 1] = (x, x + w)
            x += w
        self.width = x + 4
        rowh = {r: max([self.box[c].h for c, (rr, _) in self.pos.items() if rr == r] or [0]) for r in range(nr)}
        y = 66
        self.chan = {}
        self.ry = {}
        top_extra = {g[1] for g in self.groups}
        for r in range(nr + 1):
            h = max(self.RG0 if 0 < r < nr else (30 if hn[r] else 14), hn[r] * LP + 34)
            if self.groups and r in top_extra:
                h += 34
            self.chan[r] = (y, y + h)
            y += h
            if r < nr:
                self.ry[r] = y
                y += rowh[r]
        self.rowh = rowh
        self.height = y + 64

        def hy(p, i, k):
            h = p["ha"] if k == "h1" else p["hb"]
            a, b = self.chan[h]
            n = hn[h]
            extra = 26 if self.groups and h in top_extra else 0
            b2 = b - extra
            return a + (b2 - a) * 0.5 + (lane[(i, k)] - (n - 1) / 2) * LP

        def gxp(p, i):
            a, b = self.gutter[p["g"]]
            return (a + b) / 2 + (lane[(i, "v")] - (vn[p["g"]] - 1) / 2) * LP

        def port(c, s, i, w):
            r, k = self.pos[c]
            px = self.cx[k] + 10 + (self.W - 20) * ORD[(i, w)]
            return px, (self.ry[r] if s == "t" else self.ry[r] + self.box[c].h)
        self.paths = []
        for i, p in enumerate(plans):
            a, b = p["a"], p["b"]
            if p["t"] == "self":
                r, k = self.pos[a]
                X, Y = self.cx[k] + self.W, self.ry[r]
                pts = [(X, Y + 12), (X + 16, Y + 12), (X + 16, Y + self.box[a].h - 8), (X, Y + self.box[a].h - 8)]
            elif p["t"] == "side":
                ra, ka = self.pos[a]
                kb = self.pos[b][1]
                L = sidep[(a, b)]
                Y = self.ry[ra] + min(self.box[a].h, self.box[b].h) * (L.index(i) + 1) / (len(L) + 1)
                pts = [(self.cx[ka] + self.W, Y), (self.cx[kb], Y)] if ka < kb else [(self.cx[ka], Y), (self.cx[kb] + self.W, Y)]
            else:
                A, Bp = port(a, p["sa"], i, "a"), port(b, p["sb"], i, "b")
                y1 = hy(p, i, "h1")
                if p.get("g") is None:
                    pts = [A, (A[0], y1), (Bp[0], y1), Bp]
                else:
                    gx, y2 = gxp(p, i), hy(p, i, "h2")
                    pts = [A, (A[0], y1), (gx, y1), (gx, y2), (Bp[0], y2), Bp]
            self.paths.append((p["rel"], pts))

    # ---------- xuất ----------
    def group_rects(self):
        out = []
        for name, r1, r2, c1, c2 in self.groups:
            x1, x2 = self.cx[c1] - 12, self.cx[c2] + self.W + 12
            y1, y2 = self.ry[r1] - 32, self.ry[r2] + self.rowh[r2] + 10
            out.append((name, x1, y1, x2 - x1, y2 - y1))
        return out

    COL = {"domain": ("#4EC5E8", "#EAF8FD", "#1B6F8A"), "csdl": ("#F4B26B", "#FFF6EA", "#A8651B")}

    def svg(self, path):
        hd, bg, st = self.COL[self.mode]
        S = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{self.width:.0f}" height="{self.height:.0f}" font-family="Arial">',
             f'<rect width="100%" height="100%" fill="white"/><text x="24" y="28" font-size="18" font-weight="bold">{escape(self.title)}</text><text x="24" y="48" font-size="12" fill="#444">{escape(self.sub)}</text>']
        for n, x, y, w, h in self.group_rects():
            S.append(f'<rect x="{x:.1f}" y="{y:.1f}" width="{w:.1f}" height="{h:.1f}" fill="none" stroke="#888" stroke-width="1"/>')
        for (a, f, b, ca, cb, kind), pts in self.paths:
            dash = ' stroke-dasharray="5 3"' if kind == "weak" else ""
            S.append(f'<polyline points="{" ".join(f"{x:.1f},{y:.1f}" for x, y in pts)}" fill="none" stroke="#222" stroke-width="1.1"{dash}/>')
            for (p, q, card, end) in ((pts[0], pts[1], ca, "a"), (pts[-1], pts[-2], cb, "b")):
                S.append(self.end_svg(p, q, card, kind, end))
        for c, (r, k) in self.pos.items():
            bx = self.box[c]
            x, y = self.cx[k], self.ry[r]
            h_, b_, s_ = ("#D9D9D9", "#F5F5F5", "#777") if bx.ext else (hd, bg, st)
            fs = 12.5
            S.append(f'<rect x="{x}" y="{y:.1f}" width="{self.W}" height="{bx.h}" fill="{b_}" stroke="{s_}" stroke-width="1.2"/><rect x="{x}" y="{y:.1f}" width="{self.W}" height="{bx.th}" fill="{h_}" stroke="{s_}" stroke-width="1.2"/>')
            S.append(f'<text x="{x + self.W / 2}" y="{y + bx.th / 2 + 4:.1f}" font-size="{fs + .5}" font-weight="bold" text-anchor="middle">{escape(bx.title)}</text>')
            yy = y + bx.th + bx.rh - 3
            for n, t, key, nl in bx.rows:
                wt = ' font-weight="bold"' if key == "PK" else ""
                if self.mode == "csdl":
                    S.append(f'<text x="{x + 5}" y="{yy:.1f}" font-size="{fs - 2.5}" fill="#8a4b00" font-weight="bold">{key}</text><text x="{x + 26}" y="{yy:.1f}" font-size="{fs - 1}"{wt}>{escape(n)}</text><text x="{x + self.W - 6}" y="{yy:.1f}" font-size="{fs - 2}" fill="#555" text-anchor="end">{t}{" N" if nl else ""}</text>')
                else:
                    S.append(f'<text x="{x + 7}" y="{yy:.1f}" font-size="{fs - 1}">{escape(n)}</text>')
                yy += bx.rh
            if bx.more and not bx.ext:
                S.append(f'<text x="{x + 26}" y="{yy:.1f}" font-size="{fs - 2}" font-style="italic" fill="#666">... (+{bx.more} thuộc tính)</text>')
        for n, x, y, w, h in self.group_rects():
            S.append(f'<text x="{x + 8:.1f}" y="{y + 18:.1f}" font-size="15" font-weight="bold" stroke="white" stroke-width="4" paint-order="stroke">{escape(n)}</text>')
        import textwrap as tw
        for j, ln in enumerate(tw.wrap(self.legend(), int(self.width / 6.1))):
            S.append(f'<text x="24" y="{self.height - 34 + 15 * j:.0f}" font-size="11.5" fill="#333">{escape(ln)}</text>')
        S.append("</svg>")
        S.append(f'<!-- <text x="24" y="{self.height - 12:.0f}" font-size="11.5" fill="#333"></text> -->')
        open(path, "w", encoding="utf-8").write("\n".join(S))

    def legend(self):
        t = ("Nét liền: liên kết. Nét đứt: liên kết yếu (tham chiếu theo email, mã phiên hoặc có thể rỗng). Hình thoi đặc: thành phần của lớp cha." if self.mode == "domain"
             else "PK: khóa chính nghiệp vụ. FK: trường tham chiếu. N: có thể rỗng. Nét đứt: tham chiếu logic, không kiểm tra khi ghi. MongoDB không có ràng buộc khóa ngoại, quan hệ do mã nguồn bảo đảm.")
        return t + (" Ô xám: thuộc sơ đồ phân rã khác." if any(b.ext for b in self.box.values()) else "")

    def end_svg(self, p, q, card, kind, end):
        x, y = p
        dx, dy = q[0] - x, q[1] - y
        L = max(1e-6, (dx * dx + dy * dy) ** .5)
        ux, uy = dx / L, dy / L
        nx, ny = -uy, ux
        P = lambda d, s: f"{x + ux * d + nx * s:.1f},{y + uy * d + ny * s:.1f}"
        o = ""
        sw = 'stroke="#222" stroke-width="1.1"'
        if self.mode == "domain":
            if kind == "comp" and end == "b":
                o += f'<polygon points="{P(0, 0)} {P(6, 3.6)} {P(12, 0)} {P(6, -3.6)}" fill="#222"/>'
            off = 14 if kind == "comp" and end == "b" else 9
            tx, ty = x + ux * off + (4 if abs(uy) > .5 else 0), y + uy * off + (4 if abs(uy) > .5 else (-4 if end == "a" else 13))
            anc = "start" if abs(uy) > .5 or ux > 0 else "end"
            return o + f'<text x="{tx:.1f}" y="{ty:.1f}" font-size="{9.5 if not self.full else 11}" text-anchor="{anc}" stroke="white" stroke-width="2.4" paint-order="stroke">{card}</text>'
        if card.endswith("*"):
            o += f'<path d="M{P(0, 4.2)} L{P(9, 0)} L{P(0, -4.2)} M{P(0, 0)} L{P(9, 0)}" fill="none" {sw}/>'
            o += f'<path d="M{P(11, 4)} L{P(11, -4)}" {sw}/>' if card[0] == "1" else f'<circle cx="{x + ux * 12.2:.1f}" cy="{y + uy * 12.2:.1f}" r="3.1" fill="white" {sw}/>'
        else:
            o += f'<path d="M{P(5, 4)} L{P(5, -4)}" {sw}/>'
            o += f'<path d="M{P(9, 4)} L{P(9, -4)}" {sw}/>' if card == "1" else f'<circle cx="{x + ux * 10.5:.1f}" cy="{y + uy * 10.5:.1f}" r="3.1" fill="white" {sw}/>'
        return o

    def drawio(self, name):
        hd, bg, st = self.COL[self.mode]
        C, n = [], [1]

        def cid():
            n[0] += 1
            return f"c{n[0]}"
        def vert(v, style, x, y, w, h, parent="1"):
            i = cid()
            C.append(f'<mxCell id="{i}" value="{escape(v, {chr(34): "&quot;"})}" style="{style}" vertex="1" parent="{parent}"><mxGeometry x="{x:.1f}" y="{y:.1f}" width="{w:.1f}" height="{h:.1f}" as="geometry"/></mxCell>')
            return i
        vert(self.title, "text;html=1;fontSize=18;fontStyle=1;align=left;verticalAlign=middle;strokeColor=none;fillColor=none;", 24, 10, 900, 26)
        vert(self.sub, "text;html=1;fontSize=12;align=left;verticalAlign=middle;strokeColor=none;fillColor=none;fontColor=#444444;", 24, 36, 1000, 20)
        for g, x, y, w, h in self.group_rects():
            vert(g, "rounded=0;whiteSpace=wrap;html=1;fillColor=none;strokeColor=#888888;verticalAlign=top;align=left;spacingLeft=6;fontStyle=1;fontSize=13;", x, y, w, h)
        ids = {}
        fs = 12
        for c, (r, k) in self.pos.items():
            bx = self.box[c]
            h_, b_, s_ = ("#D9D9D9", "#F5F5F5", "#777777") if bx.ext else (hd, bg, st)
            i = vert(bx.title, f"swimlane;html=1;fontStyle=1;align=center;startSize={bx.th};horizontal=1;collapsible=0;marginBottom=0;fillColor={h_};swimlaneFillColor={b_};strokeColor={s_};fontSize={fs + 1};", self.cx[k], self.ry[r], self.W, bx.h)
            ids[c] = i
            yy = bx.th
            rows = list(bx.rows) + ([(f"... (+{bx.more} thuộc tính)", "", "", False)] if bx.more and not bx.ext else [])
            for nme, t, key, nl in rows:
                if self.mode == "csdl":
                    v = (f"<b>{key}</b> " if key else "") + (f"<b>{nme}</b>" if key == "PK" else nme) + (f"  <font color='#555555'>{t}{' N' if nl else ''}</font>" if t else "")
                else:
                    v = nme
                vert(v, f"text;html=1;strokeColor=none;fillColor=none;align=left;verticalAlign=middle;spacingLeft=6;fontSize={fs - 1};overflow=hidden;rotatable=0;", 0, yy, self.W, bx.rh, i)
                yy += bx.rh
        ER = {"0..*": "ERzeroToMany", "1..*": "ERoneToMany", "0..1": "ERzeroToOne", "1": "ERmandOne"}
        for (a, f, b, ca, cb, kind), pts in self.paths:
            def rel(c, p):
                r, k = self.pos[c]
                return (p[0] - self.cx[k]) / self.W, (p[1] - self.ry[r]) / self.box[c].h
            ax, ay = rel(a, pts[0]); bx_, by_ = rel(b, pts[-1])
            style = f"edgeStyle=orthogonalEdgeStyle;rounded=0;html=1;exitX={ax:.4f};exitY={ay:.4f};exitDx=0;exitDy=0;entryX={bx_:.4f};entryY={by_:.4f};entryDx=0;entryDy=0;strokeColor=#222222;" + ("dashed=1;" if kind == "weak" else "")
            if self.mode == "csdl":
                style += f"startArrow={ER[ca]};startFill=0;endArrow={ER[cb]};endFill=0;startSize=8;endSize=8;"
            else:
                style += "startArrow=none;" + ("endArrow=diamondThin;endFill=1;endSize=11;" if kind == "comp" else "endArrow=none;")
            i = cid()
            P = "".join(f'<mxPoint x="{x:.1f}" y="{y:.1f}"/>' for x, y in pts[1:-1])
            C.append(f'<mxCell id="{i}" value="" style="{style}" edge="1" parent="1" source="{ids[a]}" target="{ids[b]}"><mxGeometry relative="1" as="geometry"><Array as="points">{P}</Array></mxGeometry></mxCell>')
            if self.mode == "domain":
                for v, pos in ((ca, -.92), (cb, .92)):
                    C.append(f'<mxCell id="{cid()}" value="{v}" style="edgeLabel;html=1;fontSize={fs - 1};labelBackgroundColor=none;align=center;verticalAlign=middle;resizable=0;points=[];" vertex="1" connectable="0" parent="{i}"><mxGeometry x="{pos}" relative="1" as="geometry"><mxPoint x="8" as="offset"/></mxGeometry></mxCell>')
        vert(self.legend(), "text;html=1;whiteSpace=wrap;fontSize=11;align=left;verticalAlign=top;strokeColor=none;fillColor=none;", 24, self.height - 46, self.width - 48, 40)
        return f'<diagram name="{escape(name)}" id="{abs(hash(name)) % 10**9}"><mxGraphModel dx="1200" dy="800" grid="1" gridSize="10" guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="{self.width:.0f}" pageHeight="{self.height:.0f}" math="0" shadow="0"><root><mxCell id="0"/><mxCell id="1" parent="0"/>{"".join(C)}</root></mxGraphModel></diagram>'


def save(d, fn, name):
    d.svg(os.path.join(OUT, fn + ".svg"))
    x = d.drawio(name)
    open(os.path.join(OUT, fn + ".drawio"), "w", encoding="utf-8").write(f'<mxfile host="app.diagrams.net">{x}</mxfile>')
    return x


PLACE = [  # (nhóm, hàng đầu, cột đầu, số cột)
    ("tk", 0, 0, 4), ("syna", 0, 4, 4), ("live", 0, 8, 4), ("da", 1, 8, 3),
    ("dh", 2, 0, 4), ("sp", 2, 4, 4), ("thuong", 2, 8, 4),
    ("cskh", 4, 0, 4), ("bot", 4, 8, 3), ("kho", 4, 4, 2), ("hv", 5, 4, 6)]


def overview(mode):
    A = [c for _, _, L in D.GROUPS for c in L]
    title = "SƠ ĐỒ DOMAIN TỔNG THỂ HỆ THỐNG SKINSYNTAXVN" if mode == "domain" else "SƠ ĐỒ CSDL TỔNG THỂ HỆ THỐNG SKINSYNTAXVN"
    sub = f"{len(A)} {'lớp' if mode == 'domain' else 'collection'}, {len(D.REL)} quan hệ. Thuộc tính đầy đủ ở các sơ đồ phân rã."
    d = Diagram(mode, False, title, sub)
    L = {g: M for g, _, M in D.GROUPS}
    for g, r, c, w in PLACE:
        for i, e in enumerate(L[g]):
            d.add(e, r + i // w, c + i % w)
        n = (len(L[g]) - 1) // w
        d.groups.append((f"{GNAME[g]} ({len(L[g])})", r, r + n, c, c + min(w, len(L[g])) - 1))
    d.layout(D.REL)
    return d


ORDER = {  # vị trí trong sơ đồ phân rã: hàng -> danh sách (None = bỏ trống, *x = thực thể ngoài nhóm)
    "tk": [["password_reset_tokens", "nguoidung", "account_avatars"], ["customer_social_identities", "khach_hang", None], ["nhan_vien", "vai_tro", None]],
    "sp": [["thuong_hieu", "danh_muc", "loai_da"], ["xuat_xu", "san_pham", "noi_san_xuat"], ["*nguoidung", "product_favorites", "tag_suggestions"]],
    "dh": [["*khach_hang", "customer_carts", "voucher"], ["hoa_don", "customer_vouchers", "*ai_video_watch_sessions"], ["chi_tiet_hoa_don", "*san_pham", "flash_sale_campaigns"]],
    "da": [["*khach_hang", "skin_profiles", None], ["*san_pham", "skin_profile_history", None], ["label_scan_events", None, None]],
    "kho": [["*san_pham", "inventory_batches", "inventory_movements"]],
    "cskh": [["*khach_hang", "*san_pham", "*nhan_vien"], ["danh_gia_san_pham", "hoi_dap_san_pham", "lich_su_chat"], ["*chi_tiet_hoa_don", "*hoa_don", "*nguoidung"], [None, "thong_bao", "feature_feedback"]],
    "bot": [["*nguoidung", "*san_pham", None], ["chat_conversations", "chat_order_drafts", "chat_agent_audit"]],
    "live": [["*nhan_vien", "phien_live", "*san_pham"], ["phien_live_chats", "phien_live_reactions", "phien_live_viewers"]],
    "thuong": [["*ai_product_videos", "ai_video_reward_campaigns", None], ["ai_video_watch_sessions", "*customer_vouchers", None], ["*khach_hang", None, None], ["video_watch_daily", "reward_checkins", "reward_xu_ledger"]],
    "syna": [["ai_idol_agent_runs", "ai_idol_campaigns", "ai_idol_broadcasts"], ["*san_pham", "ai_idol_segments", "ai_idol_jobs"], ["ai_product_videos", "ai_idol_videos", "ai_idol_scripts"]],
    "hv": [["*khach_hang", "*san_pham", None], ["lich_su_tim_kiem", "tuong_tac_nguoi_dung", "search_events"], ["product_events", "product_metrics_snapshots", "product_metrics_runs"]],
}


def decomp(mode, i, g):
    d = Diagram(mode, True, f"{'Sơ đồ domain' if mode == 'domain' else 'Sơ đồ CSDL'} phân rã: {GNAME[g]}", "")
    for r, L in enumerate(ORDER[g]):
        for k, c in enumerate(L):
            if c:
                d.add(c.lstrip("*"), r, k, c.startswith("*"))
    inside = set(next(M for x, _, M in D.GROUPS if x == g))
    assert inside <= set(d.pos), (g, inside - set(d.pos))
    rels = [x for x in D.REL if x[0] in d.pos and x[2] in d.pos and (x[0] in inside or x[2] in inside)]
    d.sub = f"{len(inside)} {'lớp' if mode == 'domain' else 'collection'} trong nhóm, {len(rels)} quan hệ."
    d.layout(rels)
    return d


if __name__ == "__main__":
    for mode, pre in (("domain", "SoDo_Domain"), ("csdl", "SoDo_CSDL")):
        pages = [save(overview(mode), f"{pre}_00_TongThe", "00 Tổng thể")]
        for i, (g, n, _) in enumerate(D.GROUPS, 1):
            pages.append(save(decomp(mode, i, g), f"{pre}_{i:02d}_{g}", f"{i:02d} {n}"))
        open(os.path.join(OUT, f"{pre}_DayDu.drawio"), "w", encoding="utf-8").write('<mxfile host="app.diagrams.net">' + "".join(pages) + "</mxfile>")
    print("xong", len(os.listdir(OUT)))
