# -*- coding: utf-8 -*-
"""Sinh sơ đồ domain và sơ đồ CSDL (tổng thể + phân rã) ra .drawio và .svg theo mẫu giảng viên: nền trắng, không tiêu đề, không chú thích.
Chạy: python gen_domain_csdl.py <thư_mục_ra>"""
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
    def __init__(self, c, mode, full, ext=False, fs=13):
        self.c, self.ext, self.mode, self.fs = c, ext, mode, fs
        if mode == "domain":
            self.title = D.CLS[c][0]
            A = attrs(c)
            rows = A if full else A[:2]
            if ext:
                rows = A[:1]
            self.rows = [("-" + n + ": " + t, "", "", False) for n, t in rows]
            self.more = 0 if full and not ext else len(A) - len(rows)
        else:
            self.title = c
            F = fields(c)
            rows = F if full else F[:2]
            if ext:
                rows = F[:1]
            self.rows = [(n, t, k, nl) for n, t, k, nl in rows]
            self.more = 0 if full and not ext else len(F) - len(rows)
        self.rh, self.th = round(fs * 1.5), round(fs * 2.1)
        self.h = self.th + self.rh * (len(self.rows) + (1 if self.more and not ext else 0)) + 6


class Diagram:
    def __init__(self, mode, full, title, sub):
        self.mode, self.full, self.title, self.sub = mode, full, title, sub
        self.pos = OrderedDict()           # c -> (row, col)
        self.box = {}
        self.groups = []                   # (tên, r1, r2, c1, c2)
        self.fs = 13 if not full else (15.5 if mode == "domain" else 14.5)
        self.W = 232 if not full else (250 if mode == "domain" else 290)
        self.CG0, self.RG0 = (34, 38) if not full else (46, 50)
        self.M = 16

    def add(self, c, r, k, ext=False):
        self.pos[c] = (r, k)
        self.box[c] = Box(c, self.mode, self.full, ext, self.fs)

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
        LP = 10 if not self.full else 12
        self.gutter = {}
        x = self.M + (vn[0] * LP + 12 if vn[0] else 0)
        self.gutter[0] = (self.M, x)
        self.cx = {}
        gpad = 10 if self.groups else 0
        for k in range(nc):
            self.cx[k] = x
            x += self.W
            w = max(self.CG0, vn[k + 1] * LP + 26)
            self.gutter[k + 1] = (x, x + w)
            x += w
        self.width = self.gutter[nc][0] + (vn[nc] * LP + 26 if vn[nc] else 26)
        rowh = {r: max([self.box[c].h for c, (rr, _) in self.pos.items() if rr == r] or [0]) for r in range(nr)}
        y = self.M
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
        self.height = y + self.M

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

    def svg(self, path):
        S = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{self.width:.0f}" height="{self.height:.0f}" font-family="Arial">',
             '<rect width="100%" height="100%" fill="white"/>']
        for n, x, y, w, h in self.group_rects():
            S.append(f'<rect x="{x:.1f}" y="{y:.1f}" width="{w:.1f}" height="{h:.1f}" fill="none" stroke="#888" stroke-width="1"/>')
        for (a, f, b, ca, cb, kind), pts in self.paths:
            dash = ' stroke-dasharray="5 3"' if kind == "weak" else ""
            S.append(f'<polyline points="{" ".join(f"{x:.1f},{y:.1f}" for x, y in pts)}" fill="none" stroke="#222" stroke-width="1.2"{dash}/>')
            for (p, q, card, end) in ((pts[0], pts[1], ca, "a"), (pts[-1], pts[-2], cb, "b")):
                S.append(self.end_svg(p, q, card, kind, end))
        fs = self.fs
        for c, (r, k) in self.pos.items():
            bx = self.box[c]
            x, y = self.cx[k], self.ry[r]
            fill = "#F2F2F2" if bx.ext else "#FFFFFF"
            S.append(f'<rect x="{x}" y="{y:.1f}" width="{self.W}" height="{bx.h}" fill="{fill}" stroke="#222" stroke-width="1.3"/>')
            S.append(f'<line x1="{x}" y1="{y + bx.th:.1f}" x2="{x + self.W}" y2="{y + bx.th:.1f}" stroke="#222" stroke-width="1.3"/>')
            ul = ' text-decoration="underline"' if self.mode == "csdl" else ""
            S.append(f'<text x="{x + self.W / 2}" y="{y + bx.th / 2 + fs * .36:.1f}" font-size="{fs + .5}" font-weight="bold" text-anchor="middle"{ul}>{escape(bx.title)}</text>')
            yy = y + bx.th + bx.rh / 2 + fs * .34 + 2
            for n, t, key, nl in bx.rows:
                if self.mode == "csdl":
                    lab = n + (f" ({key})" if key else "")
                    S.append(f'<text x="{x + 7}" y="{yy:.1f}" font-size="{fs}">{escape(lab)}</text><text x="{x + self.W - 7}" y="{yy:.1f}" font-size="{fs - 1.5}" fill="#555" text-anchor="end">{t}</text>')
                else:
                    S.append(f'<text x="{x + 8}" y="{yy:.1f}" font-size="{fs}">{escape(n)}</text>')
                yy += bx.rh
            if bx.more and not bx.ext:
                S.append(f'<text x="{x + 8}" y="{yy:.1f}" font-size="{fs - 1.5}" font-style="italic" fill="#555">... (+{bx.more} thuộc tính)</text>')
        for n, x, y, w, h in self.group_rects():
            S.append(f'<text x="{x + 8:.1f}" y="{y + 20:.1f}" font-size="17" font-weight="bold" stroke="white" stroke-width="4" paint-order="stroke">{escape(n)}</text>')
        S.append("</svg>")
        open(path, "w", encoding="utf-8").write("\n".join(S))

    def end_svg(self, p, q, card, kind, end):
        x, y = p
        dx, dy = q[0] - x, q[1] - y
        L = max(1e-6, (dx * dx + dy * dy) ** .5)
        ux, uy = dx / L, dy / L
        nx, ny = -uy, ux
        P = lambda d, s: f"{x + ux * d + nx * s:.1f},{y + uy * d + ny * s:.1f}"
        o = ""
        if self.mode == "domain" and kind == "comp" and end == "b":
            o += f'<polygon points="{P(0, 0)} {P(7, 4.2)} {P(14, 0)} {P(7, -4.2)}" fill="#222"/>'
        if self.mode == "csdl":
            card = "1" if card in ("1", "0..1") else "n"
        off = 16 if self.mode == "domain" and kind == "comp" and end == "b" else 10
        fz = self.fs - 2.5 if self.full else self.fs - 1.5
        tx, ty = x + ux * off + (4 if abs(uy) > .5 else 0), y + uy * off + (4 if abs(uy) > .5 else (-4 if end == "a" else fz + 3))
        anc = "start" if abs(uy) > .5 or ux > 0 else "end"
        return o + f'<text x="{tx:.1f}" y="{ty:.1f}" font-size="{fz:.1f}" text-anchor="{anc}" stroke="white" stroke-width="2.4" paint-order="stroke">{card}</text>'

    def drawio(self, name):
        C, n = [], [1]

        def cid():
            n[0] += 1
            return f"c{n[0]}"
        def vert(v, style, x, y, w, h, parent="1"):
            i = cid()
            C.append(f'<mxCell id="{i}" value="{escape(v, {chr(34): "&quot;"})}" style="{style}" vertex="1" parent="{parent}"><mxGeometry x="{x:.1f}" y="{y:.1f}" width="{w:.1f}" height="{h:.1f}" as="geometry"/></mxCell>')
            return i
        for g, x, y, w, h in self.group_rects():
            vert(g, "rounded=0;whiteSpace=wrap;html=1;fillColor=none;strokeColor=#888888;verticalAlign=top;align=left;spacingLeft=6;fontStyle=1;fontSize=13;", x, y, w, h)
        ids = {}
        fs = round(self.fs)
        for c, (r, k) in self.pos.items():
            bx = self.box[c]
            b_ = "#F2F2F2" if bx.ext else "#FFFFFF"
            fst = 5 if self.mode == "csdl" else 1
            i = vert(bx.title, f"swimlane;html=1;fontStyle={fst};align=center;startSize={bx.th};horizontal=1;collapsible=0;marginBottom=0;fillColor={b_};swimlaneFillColor={b_};strokeColor=#222222;fontColor=#000000;fontSize={fs + 1};", self.cx[k], self.ry[r], self.W, bx.h)
            ids[c] = i
            yy = bx.th
            rows = list(bx.rows) + ([(f"... (+{bx.more} thuộc tính)", "", "", False)] if bx.more and not bx.ext else [])
            for nme, t, key, nl in rows:
                if self.mode == "csdl":
                    v = nme + (f" ({key})" if key else "") + (f"  <font color='#555555'>{t}</font>" if t else "")
                else:
                    v = nme
                vert(v, f"text;html=1;strokeColor=none;fillColor=none;align=left;verticalAlign=middle;spacingLeft=6;fontSize={fs};fontColor=#000000;overflow=hidden;rotatable=0;", 0, yy, self.W, bx.rh, i)
                yy += bx.rh
        ER = {"0..*": "ERzeroToMany", "1..*": "ERoneToMany", "0..1": "ERzeroToOne", "1": "ERmandOne"}
        for (a, f, b, ca, cb, kind), pts in self.paths:
            def rel(c, p):
                r, k = self.pos[c]
                return (p[0] - self.cx[k]) / self.W, (p[1] - self.ry[r]) / self.box[c].h
            ax, ay = rel(a, pts[0]); bx_, by_ = rel(b, pts[-1])
            style = f"edgeStyle=orthogonalEdgeStyle;rounded=0;html=1;exitX={ax:.4f};exitY={ay:.4f};exitDx=0;exitDy=0;entryX={bx_:.4f};entryY={by_:.4f};entryDx=0;entryDy=0;strokeColor=#222222;" + ("dashed=1;" if kind == "weak" else "")
            if self.mode == "csdl":
                style += "startArrow=none;endArrow=none;"
                ca, cb = ("1" if v in ("1", "0..1") else "n" for v in (ca, cb))
            else:
                style += "startArrow=none;" + ("endArrow=diamondThin;endFill=1;endSize=11;" if kind == "comp" else "endArrow=none;")
            i = cid()
            P = "".join(f'<mxPoint x="{x:.1f}" y="{y:.1f}"/>' for x, y in pts[1:-1])
            C.append(f'<mxCell id="{i}" value="" style="{style}" edge="1" parent="1" source="{ids[a]}" target="{ids[b]}"><mxGeometry relative="1" as="geometry"><Array as="points">{P}</Array></mxGeometry></mxCell>')
            if True:
                for v, pos in ((ca, -.92), (cb, .92)):
                    C.append(f'<mxCell id="{cid()}" value="{v}" style="edgeLabel;html=1;fontSize={fs - 2};labelBackgroundColor=none;align=center;verticalAlign=middle;resizable=0;points=[];" vertex="1" connectable="0" parent="{i}"><mxGeometry x="{pos}" relative="1" as="geometry"><mxPoint x="8" as="offset"/></mxGeometry></mxCell>')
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
    d = Diagram(mode, False, "", "")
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
    d = Diagram(mode, True, "", "")
    for r, L in enumerate(ORDER[g]):
        for k, c in enumerate(L):
            if c:
                d.add(c.lstrip("*"), r, k, c.startswith("*"))
    inside = set(next(M for x, _, M in D.GROUPS if x == g))
    assert inside <= set(d.pos), (g, inside - set(d.pos))
    rels = [x for x in D.REL if x[0] in d.pos and x[2] in d.pos and (x[0] in inside or x[2] in inside)]
    d.layout(rels)
    return d


if __name__ == "__main__":
    for mode, pre in (("domain", "SoDo_Domain"), ("csdl", "SoDo_CSDL")):
        pages = [save(overview(mode), f"{pre}_00_TongThe", "00 Tổng thể")]
        for i, (g, n, _) in enumerate(D.GROUPS, 1):
            pages.append(save(decomp(mode, i, g), f"{pre}_{i:02d}_{g}", f"{i:02d} {n}"))
        open(os.path.join(OUT, f"{pre}_DayDu.drawio"), "w", encoding="utf-8").write('<mxfile host="app.diagrams.net">' + "".join(pages) + "</mxfile>")
    print("xong", len(os.listdir(OUT)))
