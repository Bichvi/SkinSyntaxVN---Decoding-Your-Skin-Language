# -*- coding: utf-8 -*-
"""Sinh sơ đồ activity (2 làn: tác nhân | Hệ thống) cho 46 use case cha từ JSON đặc tả.

Chạy: python gen_activity.py <specs.json> <thư_mục_ra> [UCxx ...]
Use case có đặc tả riêng: vẽ luồng chính, mỗi nhánh thay thế / ngoại lệ là một nút quyết định.
Use case "Quản lý ..." (chỉ có đặc tả use case con): tác nhân chọn thao tác, mỗi thao tác là một khối rút gọn.
"""
import json
import os
import re
import sys
import textwrap
from collections import OrderedDict

from diagram import Diagram, ACT

import diagram
diagram.FS = 11.5
W = 13.6
LEFT, RIGHT = 0.2, W - 0.2
LW = (RIGHT - LEFT) / 2
LC = [LEFT + LW / 2, LEFT + 1.5 * LW]          # tâm làn
MAIN_DX, BR_DX = -1.15, 1.2                      # cột chính và cột nhánh so với tâm làn
MAIN_W, BR_W = 3.9, 3.3
WG = 27
WM, WB = 26, 22                                  # số ký tự mỗi dòng
DW, DH = 0.8, 0.55                               # hình thoi quyết định
GAP = 0.34
HEAD = 0.55
RAIL0 = RIGHT - 0.1                              # đường gom bên phải
RAIL_STEP = 0.075
LRAIL = LEFT + 0.1                               # đường gom bên trái (làn tác nhân)


def clean(t):
    t = re.sub(r"^\d+\.\s*", "", t.strip())
    return t[:1].upper() + t[1:] if t else t


def short(t, limit=80):
    t = t.strip()
    if len(t) > 60:
        t = re.sub(r"\s*\([^()]*\)", "", t)
    if len(t) > limit and "; " in t:
        t = t.split("; ")[0].rstrip(".") + "."
    return t


def branch_text(cond, act):
    c = re.sub(r"\s*\([^()]*\)", "", cond).strip().rstrip(".")
    c = c[:1].lower() + c[1:]
    q = re.findall(r"“[^”]+”", act)
    if q:
        a = "báo " + " hoặc ".join(q[:2])
    elif act:
        a = short(act, 70).rstrip(".")
        a = re.sub(r"^Hệ thống\s+", "", a)
        a = a[:1].lower() + a[1:]
    else:
        a = ""
    return (f"[{c[:1].upper() + c[1:]}]", (a[:1].upper() + a[1:]) if a else "Dừng thao tác")


def wrap(t, n):
    return "\n".join(textwrap.wrap(t, n, break_long_words=False)) or t


def box_h(text, n):
    return 0.36 + 0.31 * max(1, len(wrap(text, n).split("\n")))


def parse_branch(x):
    m = re.match(r"^(\d+)(?:[a-z]|\.\d+)\.\s*(.*)$", x)
    step, rest = int(m.group(1)), m.group(2).strip()
    tgt = None
    mt = re.search(r"(Quay lại bước|Tiếp tục bước)\s*(\d+)\.?", rest)
    if mt:
        tgt = int(mt.group(2))
        rest = rest[:mt.start()].strip()
    me = re.search(r"Kết thúc use case\.?", rest)
    if me:
        tgt = "end"
        rest = rest[:me.start()].strip()
    parts = re.split(r"(?<=[.”])\s+(?=[A-ZĐÂÊÔƯ“])", rest, maxsplit=1)
    cond = parts[0].rstrip(".").strip()
    act = parts[1].strip() if len(parts) > 1 else ""
    return step, cond, act, tgt


class Layout:
    def __init__(self, actor):
        self.actor = actor
        self.rows = []                   # mỗi hàng: list (lane, kind, key, text, extra)
        self.edges = []                  # (a, b, kind, label)
        self.n = 0

    def key(self, p):
        self.n += 1
        return f"{p}{self.n}"


def lane_of(text_is_system):
    return 1 if text_is_system else 0


def build_simple(sp):
    """Chuỗi nút theo thứ tự số bước; nhánh chèn ngay sau bước neo."""
    steps = {}
    order = []
    for a, s in sp["main"]:
        for lane, cell in ((0, a), (1, s)):
            cell = cell.strip()
            if not cell:
                continue
            m = re.match(r"^(\d+)\.", cell)
            num = int(m.group(1)) if m else (max(steps) + 1 if steps else 1)
            steps[num] = (lane, clean(cell))
            order.append(num)
    branches = OrderedDict()
    for x in sp["alt"] + sp["exc"]:
        st, cond, act, tgt = parse_branch(x)
        branches.setdefault(st, []).append((cond, act, tgt))
    seq = []                              # (kind, lane, text, meta)
    for num in order:
        lane, text = steps[num]
        seq.append(("step", lane, text, {"num": num}))
        for cond, act, tgt in branches.get(num, []):
            seq.append(("dec", lane, cond, {"act": act, "tgt": tgt, "anchor": num}))
    return seq


def condensed_child(sp):
    """Khối rút gọn của một use case con: thao tác tác nhân, kiểm tra, xử lý."""
    acts, sys_steps = [], []
    for a, s in sp["main"]:
        if a.strip():
            acts.append((int(re.match(r"^(\d+)", a.strip()).group(1)), clean(a)))
        if s.strip():
            sys_steps.append((int(re.match(r"^(\d+)", s.strip()).group(1)), clean(s)))
    last_act = max(n for n, _ in acts) if acts else 0
    after = [(n, t) for n, t in sys_steps if n > last_act]
    check = next(((n, t) for n, t in after if t.lower().startswith(("kiểm tra", "xác thực", "đối chiếu"))), None)
    rest = [t for n, t in after if not check or n != check[0]]
    has_err = bool(check) and any(parse_branch(x)[0] == check[0] for x in sp["alt"] + sp["exc"])
    parts = [strip_page(t).rstrip(".") for _, t in acts[-2:]]
    act_text = "; ".join(p[:1].lower() + p[1:] if i else p for i, p in enumerate(parts)) + "."
    return act_text, (short(check[1], 70) if check else None), summarize(" ".join(rest)), has_err


def strip_page(t):
    t2 = re.sub(r"^(?:Ở|Trên|Tại) [^,]+,\s*", "", t)
    return t2[:1].upper() + t2[1:]


def summarize(t):
    """Câu xử lý chính + thông báo trong ngoặc kép (nếu có)."""
    if not t:
        return t
    sents = re.split(r"(?<=[.”])\s+(?=[A-ZĐÂÊÔƯ“])", t)
    main = re.sub(r"\s*\([^()]*\)", "", sents[0]).strip().rstrip(".")
    main = re.split(r",\s*(?:kèm|đồng thời|rồi)\s", main)[0]
    q = re.findall(r"“[^”]+”", " ".join(sents[1:])) if not re.search(r"“", main) else []
    return main + (f"; báo {q[0]}" if q else "") + "."


def build_composite(children):
    first = children[0]
    a0 = clean(first["main"][0][0])
    m = re.match(r"^(?:Ở|Trên|Tại)\s+(?:giao diện\s+)?(?:trang\s+)?([^,]+),", a0)
    page = re.sub(r"\s*\([^()]*\)", "", m.group(1)).strip() if m else first["name"]
    seq = [("step", 0, f"Mở trang {page}.", {"num": 1}),
           ("step", 1, f"Hiển thị trang {page} cùng các thao tác.", {"num": 2})]
    for i, ch in enumerate(children):
        act, check, rest, has_err = condensed_child(ch)
        last = i == len(children) - 1
        seq.append(("choose", 0, f"Chọn {ch['name'][0].lower() + ch['name'][1:]}?", {"i": i, "last": last}))
        seq.append(("step", 0, act, {"child": i, "role": "act"}))
        if check:
            seq.append(("step", 1, check, {"child": i, "role": "check"}))
            if has_err:
                seq.append(("dec", 1, "", {"bt": ("[Thông tin không hợp lệ]", "Báo lỗi tương ứng"), "tgt": ("act", i)}))
        if rest:
            seq.append(("step", 1, rest, {"child": i, "role": "rest"}))
        seq.append(("childend", 1, "", {"child": i}))
    return seq


def render(seq, actor, out, composite=False):
    # ---- gán hàng ----
    rows = []
    for item in seq:
        kind, lane, text, meta = item
        if kind == "childend":
            rows[-1].append(item)
            continue
        rows.append([item])
    # ---- chiều cao ----
    hs = []
    for r in rows:
        h = 0.0
        for kind, lane, text, meta in r:
            if kind == "step":
                h = max(h, box_h(short(text), WM))
            elif kind == "choose":
                h = max(h, 0.5 + 0.3 * len(wrap(text, 20).split("\n")))
            elif kind == "dec":
                meta["bt"] = meta.get("bt") or branch_text(text, meta.get("act", ""))
                meta["gh"] = 0.06 + 0.27 * len(wrap(meta["bt"][0], WG).split("\n"))
                h = max(h, max(DH, box_h(meta["bt"][1], WB)) + meta["gh"])
        hs.append(h)
    total = HEAD + 0.75 + sum(hs) + GAP * len(rows) + 1.1
    d = Diagram(W, total)
    d.lanes([actor, "Hệ thống"], bottom=0.2, head=HEAD)
    y = total - 0.2 - HEAD - 0.45
    first_lane = rows[0][0][1]
    d.start("s", LC[first_lane] + MAIN_DX, y)
    y -= 0.35
    pos = []                                   # (key, kind, lane, meta) theo thứ tự
    keyof = {}
    stepkey = {}
    for r, h in zip(rows, hs):
        cy = y - h / 2
        for kind, lane, text, meta in r:
            x = LC[lane] + MAIN_DX
            if kind == "step":
                k = f"n{len(pos)}"
                t2 = short(text)
                d.act(k, x, cy, wrap(t2, WM), w=MAIN_W, h=box_h(t2, WM))
                pos.append((k, kind, lane, meta))
                if "num" in meta:
                    stepkey[meta["num"]] = k
                if meta.get("role") == "act":
                    keyof[("act", meta["child"])] = k
            elif kind in ("dec", "choose"):
                k = f"n{len(pos)}"
                if kind == "choose":
                    lines = len(wrap(text, 20).split("\n"))
                    d.dec(k, x, cy, wrap(text, 20), w=3.8, h=0.5 + 0.3 * lines, style=ACT)
                else:
                    cy = y - meta["gh"] - (h - meta["gh"]) / 2
                    d.dec(k, x, cy, "", w=DW, h=DH, style=ACT)
                    d.ax.text(x - 0.08, cy - DH / 2 - 0.01, "[Không]", fontsize=9, ha="right", va="top")
                pos.append((k, kind, lane, meta))
                if kind == "dec":
                    bl = 1 if lane == 1 or meta.get("act", "").startswith("Hệ thống") else 0
                    bk = k + "b"
                    bx = LC[bl] + BR_DX if bl == lane else LC[bl] + MAIN_DX
                    d.act(bk, bx, cy, wrap(meta["bt"][1], WB), w=BR_W, h=box_h(meta["bt"][1], WB))
                    gy = cy + max(DH, box_h(meta["bt"][1], WB)) / 2 + 0.03
                    d.ax.text(bx, gy, wrap(meta["bt"][0], WG), fontsize=10, ha="center", va="bottom", style="italic", linespacing=1.1, zorder=5, bbox=dict(fc="white", ec="none", pad=0.4))
                    meta["bk"] = bk
                if kind == "choose":
                    keyof[("choose", meta["i"])] = k
            elif kind == "childend":
                k = f"n{len(pos)}"
                prev = pos[-1][0]
                px = d.n[prev]["x"] + d.n[prev]["w"] / 2 + 0.55
                d.end(k, px, d.n[prev]["y"])
                pos.append((k, kind, lane, meta))
        y -= h + GAP
    end_y = y - 0.05
    last_lane = pos[-1][2] if pos[-1][1] != "childend" else 1
    if not composite:
        d.end("e", LC[last_lane] + MAIN_DX, end_y)
    else:
        d.end("e", LC[0] + MAIN_DX, end_y)

    def N(k):
        return d.n[k]

    def top(k): return (N(k)["x"], N(k)["y"] + N(k)["h"] / 2)
    def bot(k): return (N(k)["x"], N(k)["y"] - N(k)["h"] / 2)
    def lft(k): return (N(k)["x"] - N(k)["w"] / 2, N(k)["y"])
    def rgt(k): return (N(k)["x"] + N(k)["w"] / 2, N(k)["y"])

    def seq_edge(a, b, label=None):
        A, B = N(a), N(b)
        if abs(A["y"] - B["y"]) < 1e-6:          # cùng hàng
            p, q = (rgt(a), lft(b)) if A["x"] < B["x"] else (lft(a), rgt(b))
            d._draw([p, q], label, None, False)
        elif abs(A["x"] - B["x"]) < 1e-6:
            d._draw([bot(a), top(b)], label, None, False)
        else:                                      # xuống tới ngang tâm ô đích rồi rẽ vào cạnh bên
            p = bot(a)
            q = lft(b) if A["x"] < B["x"] else rgt(b)
            d._draw([p, (p[0], q[1]), q], label, None, False)

    rails = []                                    # (x, ymin, ymax)
    shared = {}                                   # đích -> x của đường gom

    def rail_x(y1, y2, base=RAIL0, step=-RAIL_STEP):
        lo, hi = min(y1, y2) - 0.1, max(y1, y2) + 0.1
        i = 0
        while True:
            x = base + step * i
            if all(not (abs(rx - x) < 1e-6 and not (hi < a or lo > b)) for rx, a, b in rails):
                rails.append((x, lo, hi))
                return x
            i += 1

    def back_edge(src_pt, tgt):
        """Từ điểm bên phải của nhánh, đi theo đường gom bên phải tới đích."""
        if tgt == "end":
            ex, ey = N("e")["x"], N("e")["y"]
            rx = shared.get(tgt) or rail_x(src_pt[1], ey)
            d._draw([src_pt, (rx, src_pt[1]), (rx, ey), (ex + 0.2, ey)], None, None, False)
            return
        T = N(tgt)
        ty = T["y"] + T["h"] * 0.3                 # cao hơn tâm, tách khỏi mũi tên tuần tự
        rx = shared.get(tgt) or rail_x(src_pt[1], ty)
        d._draw([src_pt, (rx, src_pt[1]), (rx, ty), (T["x"] + T["w"] / 2, ty)], None, None, False)

    # Các nhánh quay về cùng một đích dùng chung một đường gom để hình không bị rối.
    def target_of(meta):
        t = meta["tgt"]
        t = keyof.get(t) if isinstance(t, tuple) else (t if t == "end" else stepkey.get(t))
        return t or "end"

    spans = OrderedDict()
    for k, kind, lane, meta in pos:
        if kind == "dec":
            t = target_of(meta)
            spans.setdefault(t, []).append(N(meta.get("bk") or k)["y"])
    for t, ys in spans.items():
        ty = N("e")["y"] if t == "end" else N(t)["y"] + N(t)["h"] * 0.3
        shared[t] = rail_x(min(ys + [ty]), max(ys + [ty]))

    # ---- cạnh tuần tự ----
    d._draw([bot("s"), top(pos[0][0])] if abs(N("s")["x"] - N(pos[0][0])["x"]) < 1e-6 else [bot("s"), (N("s")["x"], N(pos[0][0])["y"]), lft(pos[0][0])], None, None, False)
    for i, (k, kind, lane, meta) in enumerate(pos):
        nxt = None
        for j in range(i + 1, len(pos)):
            if pos[j][1] != "childend":
                nxt = pos[j][0]
                break
        if kind == "childend":
            continue
        if kind == "choose":
            # Có: xuống khối; Không: sang thao tác kế tiếp theo đường gom trái
            seq_edge(k, pos[i + 1][0], "Có")
            if meta["last"]:
                ex = N("e")
                p = lft(k)
                d._draw([p, (LRAIL, p[1]), (LRAIL, ex["y"]), (ex["x"] - 0.2, ex["y"])], None, None, False)
                d.ax.text(p[0] + 0.02, p[1] - 0.12, "Không", fontsize=9, ha="left", va="top", bbox=dict(fc="white", ec="none", pad=0.6))
            else:
                nk = keyof[("choose", meta["i"] + 1)]
                p, q = lft(k), lft(nk)
                d._draw([p, (LRAIL, p[1]), (LRAIL, q[1]), q], None, None, False)
                d.ax.text(p[0] + 0.02, p[1] - 0.12, "Không", fontsize=9, ha="left", va="top", bbox=dict(fc="white", ec="none", pad=0.6))
            continue
        if kind == "dec":
            yes_lbl, no_lbl = None, None
            bk = meta.get("bk")
            if bk:
                p = rgt(k); q = lft(bk) if N(bk)["x"] > N(k)["x"] else rgt(bk)
                d._draw([p, q], yes_lbl, None, False)
                src = rgt(bk)
            else:
                src = rgt(k)
            tgt = meta["tgt"]
            if isinstance(tgt, tuple):
                tgt = keyof.get(tgt)
            elif tgt != "end":
                tgt = stepkey.get(tgt)
            if tgt is None:
                tgt = "end"
            back_edge(src, tgt)
            if nxt:
                seq_edge(k, nxt, no_lbl)
            continue
        # bước thường
        if i + 1 < len(pos) and pos[i + 1][1] == "childend":
            p, q = rgt(k), (N(pos[i + 1][0])["x"] - 0.2, N(pos[i + 1][0])["y"])
            d._draw([p, q], None, None, False)
            continue
        if nxt is None:
            continue
        seq_edge(k, nxt)
    # bước cuối -> kết thúc
    lastk = pos[-1][0]
    if not composite:
        a = N(lastk)
        e = N("e")
        if abs(a["x"] - e["x"]) < 1e-6:
            d._draw([bot(lastk), (e["x"], e["y"] + 0.2)], None, None, False)
        else:
            p = bot(lastk)
            d._draw([p, (p[0], e["y"]), (e["x"] + (0.2 if e["x"] > p[0] else -0.2) * -1, e["y"])], None, None, False)
    d.fig.savefig(out.replace(".png", ".svg"), facecolor="white")
    d.save(out)
    return total


def main():
    specs = json.load(open(sys.argv[1], encoding="utf-8"))
    out = sys.argv[2]
    only = set(sys.argv[3:])
    os.makedirs(out, exist_ok=True)
    groups = OrderedDict()
    for s in specs:
        groups.setdefault(s["code"].split(".")[0], []).append(s)
    for code, items in groups.items():
        if only and code not in only:
            continue
        if len(items) == 1 and items[0]["code"] == code:
            sp = items[0]
            h = render(build_simple(sp), sp["actor"], os.path.join(out, f"{code}.png"))
        else:
            h = render(build_composite(items), items[0]["actor"], os.path.join(out, f"{code}.png"), composite=True)
        print(code, round(h, 1))


if __name__ == "__main__":
    main()
