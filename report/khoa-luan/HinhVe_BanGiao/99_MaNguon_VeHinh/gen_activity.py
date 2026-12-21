# -*- coding: utf-8 -*-
"""Sinh sơ đồ activity UML (2 làn: tác nhân | Hệ thống) cho 45 use case từ specs_act.json.

Nguyên tắc UML:
  - đúng 1 trạng thái bắt đầu và 1 trạng thái kết thúc trên mỗi sơ đồ (sơ đồ tách phan1/phan2 nối bằng connector);
  - hoạt động: hình chữ nhật bo góc, có chủ ngữ (tác nhân / "Hệ thống");
  - quyết định: hình thoi rỗng, mỗi nhánh ra có guard [ ] đặt sát mũi tên;
  - merge node: hình thoi rỗng, nhiều luồng vào, một luồng ra, đặt ngay trước ô đích của luồng quay lại;
  - use case "Quản lý ...": một hình thoi quyết định có guard là tên các use case con, mọi nhánh gom về một merge node.

Chạy: python gen_activity.py <specs.json> <thư_mục_ra> [UCxx ...]
Tên file ra lấy theo thư mục ảnh hiện có (../03_SoDo_Activity_UseCase).
"""
import json
import os
import re
import sys
import textwrap
from collections import OrderedDict

from matplotlib.patches import Circle

import diagram
from diagram import Diagram
import diagram as _dg
# so do activity giu mau xanh nhu ban cu (nguoi dung yeu cau 2026-12-02); cac hinh khac dung diagram.ACT nen trang
ACT = ("#7ACFF4", "#2C5F7C")
_act0 = _dg.Diagram.act
_dg.Diagram.act = lambda self, key, x, y, text, w=2.9, h=0.75, style=ACT, rounded=True: _act0(self, key, x, y, text, w=w, h=h, style=style, rounded=rounded)

diagram.FS = 11
W = 14.4
SCALE = 0.585                                   # ~1686 px ngang ở 200 dpi như ảnh cũ
LEFT, RIGHT = 0.2, W - 0.2
LW = (RIGHT - LEFT) / 2
LC = [LEFT + LW / 2, LEFT + 1.5 * LW]
MAIN_DX, BR_DX = -1.8, 1.4
MAIN_W, BR_W = 3.2, 2.6
WM, WB = 22, 18
DW, DH = 0.7, 0.5                               # hình thoi quyết định
MW, MH = 0.5, 0.4                               # merge node
GAP, GAP_DEC = 0.26, 0.36
HEAD = 0.55
RAIL0, RAIL_STEP = RIGHT - 0.15, 0.2
GFS = 9.5                                       # cỡ chữ guard
GW_SAME, GW_FAR, GW_DROP = 13, 38, 31                        # số ký tự mỗi dòng của guard
COMP_X = LEFT + 4.2                             # cột tác nhân của sơ đồ Quản lý
BUS_X = LEFT + 0.35
HERE = os.path.dirname(os.path.abspath(__file__))
ACTOR_WORDS = ("Khách", "Nhân viên", "Quản trị")


# ------------------------------------------------------------------ xử lý chữ
def clean(t):
    t = re.sub(r"^\d+\.\s*", "", t.strip())
    return t[:1].upper() + t[1:] if t else t


def strip_page(t):
    t2 = re.sub(r"^(?:Ở|Trên|Tại) [^,]+,\s*", "", t)
    return t2[:1].upper() + t2[1:]


def lower1(t):
    w = t.split(" ")[0] if t else ""
    if len(w) > 1 and (w.isupper() or any(c.isdigit() for c in w)):
        return t
    return t[:1].lower() + t[1:]


def out_of_quote(t, pos):
    return t[:pos].count("“") == t[:pos].count("”")


def smart_short(t, limit=170):
    t = t.strip().rstrip(".")
    if len(t) > 60:
        t = re.sub(r"\s*\([^()]*\)", "", t)
    if len(t) <= limit:
        return t
    # cắt ở cuối câu đầu tiên trước, để ô không dừng giữa một câu mới ("... địa chỉ. Để đổi số điện thoại")
    for m in re.finditer(r"\.\s+(?=[A-ZÀ-Ỹ“])", t):
        if 30 <= m.start() and out_of_quote(t, m.start()):
            t = t[:m.start()]
            if len(t) <= limit:
                return t
            break
    for d in (", sau đó ", ", đồng thời ", ", kèm ", ", rồi ", "; "):
        i = t.find(d)
        while i >= 0:
            if i >= 30 and out_of_quote(t, i):
                return t[:i].rstrip(",; .")
            i = t.find(d, i + 1)
    best = -1
    for m in re.finditer(r", | và ", t):
        if m.start() <= limit - 5 and out_of_quote(t, m.start()) and m.start() >= 30:
            best = m.start()
    if best > 0:
        return t[:best].rstrip(",; .")
    return t


def with_subject(text, actor, lane):
    t = strip_page(clean(text)).rstrip(".").strip()
    if lane == 1:
        return t if t.startswith("Hệ thống") else "Hệ thống " + lower1(t)
    if t.lower().startswith(actor.lower()) or t.startswith(ACTOR_WORDS):
        return t
    return actor + " " + lower1(t)


def step_text(text, actor, lane):
    return smart_short(with_subject(text, actor, lane))


def wrap(t, n):
    return "\n".join(textwrap.wrap(t, n, break_long_words=False)) or t


def box_h(text, n):
    return 0.32 + 0.28 * max(1, len(wrap(text, n).split("\n")))


def guard_text(cond, cap=52):
    c = re.sub(r"\s*\([^()]*\)", "", cond).strip().rstrip(".")
    c = c[:1].upper() + c[1:]
    if len(c) > cap:
        cut = c.rfind(" ", 0, cap)
        c = c[:cut if cut > 30 else cap].rstrip(",; ") + "..."
    return c


def negate(cond):
    c = re.sub(r"\s*\([^()]*\)", "", cond).strip().rstrip(".")
    if " hoặc " in c or " và " in c or "," in c or " do " in c or len(c) > 40:
        return None
    if re.search(r"chưa", c):
        return c.replace("chưa", "đã")
    if "không hợp lệ" in c:
        return c.replace("không hợp lệ", "hợp lệ")
    return None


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


# ------------------------------------------------------------------ đồ thị
class Chart:
    def __init__(self, actor, comp=False, lanes=None):
        self.actor = actor
        self.comp = comp
        self.lanes = lanes or [
            dict(name=actor, l=LEFT, r=LEFT + LW, mx=COMP_X if comp else LC[0] + MAIN_DX, bx=LC[0] + BR_DX),
            dict(name="Hệ thống", l=LEFT + LW, r=RIGHT, mx=LC[1] + MAIN_DX, bx=LC[1] + BR_DX)]
        self.nodes = OrderedDict()
        self.rows = []
        self.edges = []
        self.branches = []              # (mô tả, đích mong đợi, đích vẽ)
        self.unresolved = 0
        self.needs_end = False

    def mainx(self, lane):
        return self.lanes[lane]["mx"]

    def node(self, nid, kind, lane, x=None, text="", w=None, h=None, **kw):
        if kind == "step":
            w = w or MAIN_W
            h = h or box_h(text, kw.get("wrapn", WM))
        elif kind == "box":
            w = w or BR_W
            h = h or box_h(text, kw.get("wrapn", WB))
        elif kind == "dec":
            w, h = DW, DH
        elif kind == "merge":
            w, h = MW, MH
        elif kind in ("start", "end"):
            w = h = 0.38
        self.nodes[nid] = dict(id=nid, kind=kind, lane=lane, x=self.mainx(lane) if x is None else x,
                               text=text, w=w, h=h, y=0, **kw)
        return nid

    def row(self, ids, h=None, gap=GAP):
        self.rows.append(dict(ids=ids, h=h, gap=gap))

    def edge(self, typ, a, b, label=None, mode="above", wrapn=GW_SAME, arrow=True, **kw):
        if mode == "below" and wrapn == GW_SAME:
            wrapn = 26
        self.edges.append(dict(type=typ, a=a, b=b, label=label, mode=mode, wrapn=wrapn, arrow=arrow, **kw))


def label_h(label, wrapn):
    if not label:
        return 0
    return len(wrap_label(label, wrapn).split("\n")) * 0.2 + 0.1


def wrap_label(label, wrapn):
    return wrap("[" + label + "]", wrapn)


def finish_rows(C):
    """Tính chiều cao hàng, gán toạ độ y, trả về tổng chiều cao hình.
    Hàng gồm hình thoi + ô nhánh cùng làn ("drop"): guard đặt phía trên mũi tên, ô lệch xuống dưới mũi tên."""
    for r in C.rows:
        r["drop"] = None
        ids = r["ids"]
        decs = [i for i in ids if C.nodes[i]["kind"] == "dec"]
        if len(ids) == 2 and decs:
            o = [i for i in ids if i != decs[0]][0]
            if C.nodes[o]["kind"] == "box" and any(e["type"] == "side" and e["a"] == decs[0] and e["b"] == o for e in C.edges):
                r["drop"] = (decs[0], o)
                for e in C.edges:
                    if e["type"] == "side" and e["a"] == decs[0] and e["b"] == o:
                        e["wrapn"] = GW_DROP
    dropped = {(r["drop"][0], r["drop"][1]) for r in C.rows if r["drop"]}
    for e in C.edges:
        if e["type"] == "side" and e["label"] and (e["a"], e["b"]) not in dropped:
            a, b = C.nodes[e["a"]], C.nodes[e["b"]]
            gap = (b["x"] - b["w"] / 2) - (a["x"] + a["w"] / 2) - 0.25
            e["wrapn"] = max(10, int(gap / 0.113))
    side_lab = {}
    for e in C.edges:
        if e["label"] and e["mode"] == "above":
            side_lab[e["a"]] = max(side_lab.get(e["a"], 0), label_h(e["label"], e["wrapn"]))
    for e in C.edges:
        if e["label"] and e["mode"] == "below":
            lh = label_h(e["label"], e["wrapn"])
            a, b = C.nodes[e["a"]], C.nodes.get(e["b"])
            z = b is not None and abs(a["x"] - b["x"]) > 1e-6
            need = (2 * lh + 0.1) if z else (lh + 0.08)
            for r in C.rows:
                if e["a"] in r["ids"]:
                    r["gap"] = max(r["gap"], need)
    for r in C.rows:
        if r["drop"]:
            d_id, o = r["drop"]
            up = max(0.3, side_lab.get(d_id, 0) + 0.08)
            r["up"] = up
            r["h"] = up + max(0.25, 0.3 + C.nodes[o]["h"])
            continue
        h = 0.0
        for nid in r["ids"]:
            n = C.nodes[nid]
            h = max(h, n["h"], 2 * side_lab.get(nid, 0) + 0.06)
        r["h"] = h
    top = 0.2 + HEAD + 0.45
    total = top + sum(r["h"] + r["gap"] for r in C.rows) + 0.35
    y = total - top
    for r in C.rows:
        cy = y - r["h"] / 2
        for nid in r["ids"]:
            C.nodes[nid]["y"] = cy
            C.nodes[nid]["rowbot"] = y - r["h"]
            C.nodes[nid]["rowtop"] = y
        if r["drop"]:
            d_id, o = r["drop"]
            yd = y - r["up"]
            C.nodes[d_id]["y"] = yd
            C.nodes[o]["y"] = yd - 0.3 - C.nodes[o]["h"] / 2
        y -= r["h"] + r["gap"]
    return total


# ------------------------------------------------------------------ dựng sơ đồ thường
def main_steps(sp):
    steps = OrderedDict()
    for a, s in sp["main"]:
        for lane, cell in ((0, a), (1, s)):
            cell = cell.strip()
            if not cell:
                continue
            m = re.match(r"^(\d+)\.", cell)
            num = int(m.group(1)) if m else (max(steps) + 1 if steps else 1)
            steps[num] = (lane, cell)
    return steps


def chain_branches(C, anchor_id, anchor_lane, anchor_x, items, actor, flow, normal_lbl, resolve, mg_of, tag):
    """Chuỗi hình thoi cho các nhánh của một bước neo. items: [(cond, act, tgt)]."""
    n = len(items)
    for j, (cond, act, tgt) in enumerate(items):
        did = f"{tag}d{j}"
        C.node(did, "dec", anchor_lane, x=anchor_x)
        ids = [did]
        rt = resolve(tgt)
        mg = mg_of(rt)
        bid = None
        if act:
            bt = smart_short(act, 80)
            if not (bt.startswith("Hệ thống") or bt.lower().startswith(C.actor.lower()) or bt.startswith(ACTOR_WORDS)):
                bt = "Hệ thống " + lower1(bt)
            by_actor = not bt.startswith("Hệ thống")
            bid = did + "b"
            if anchor_lane == 0 and not by_actor:
                C.node(bid, "step", 1, text=bt, w=MAIN_W, h=box_h(bt, WM))
                far = True
            else:
                bl = anchor_lane if (by_actor and anchor_lane == 0) else 1
                C.node(bid, "box", bl, x=C.lanes[bl]["bx"], text=bt)
                far = False
            ids.append(bid)
        else:
            far = True
        g = guard_text(cond, 400)
        C.row(ids, gap=GAP_DEC)
        wn = GW_FAR if far else GW_DROP
        if bid:
            C.edge("side", did, bid, g, "above", wn)
            C.edge("rail", bid, mg)
        else:
            C.edge("rail", did, mg, g, "above", GW_FAR)
        nl = negate(cond) if n == 1 else None
        normal_lbl[did] = nl or "Ngược lại"
        flow.append(did)
        C.branches.append((f"{tag}:{cond[:30]}", rt, mg))
        if rt == "end":
            C.needs_end = True


def build_simple(sp):
    actor = sp["actor"]
    steps = main_steps(sp)
    nums = list(steps)
    branches = OrderedDict()
    for x in sp["alt"] + sp["exc"]:
        st, cond, act, tgt = parse_branch(x)
        if st not in steps:
            st = max([n for n in nums if n <= st] or [nums[0]])
        branches.setdefault(st, []).append((cond, act, tgt))

    def resolve(t):
        if t is None:
            C.unresolved += 1
            return "end"
        if t == "end":
            return "end"
        if t in steps:
            return t
        later = [n for n in nums if n >= t]
        return later[0] if later else "end"

    C = Chart(actor)
    needed = set()
    for lst in branches.values():
        for _, _, t in lst:
            needed.add(resolve(t))
    first_lane = steps[nums[0]][0]
    C.node("s", "start", first_lane)
    C.row(["s"], gap=GAP)
    flow = ["s"]
    normal_lbl = {}

    def mg_of(rt):
        return "mE" if rt == "end" else f"m{rt}"

    last_lane = first_lane
    for num in nums:
        lane, cell = steps[num]
        if num in needed:
            C.node(f"m{num}", "merge", lane, step=num)
            C.row([f"m{num}"], gap=GAP)
            flow.append(f"m{num}")
        C.node(f"n{num}", "step", lane, text=step_text(cell, actor, lane))
        C.row([f"n{num}"], gap=GAP)
        flow.append(f"n{num}")
        last_lane = lane
        if num in branches:
            chain_branches(C, f"n{num}", lane, C.mainx(lane), branches[num], actor, flow, normal_lbl, resolve, mg_of, f"b{num}")
    if "end" in needed:
        C.node("mE", "merge", last_lane, step="end")
        C.row(["mE"], gap=GAP)
        flow.append("mE")
    C.node("e", "end", last_lane)
    C.row(["e"], gap=0)
    flow.append("e")
    for a, b in zip(flow, flow[1:]):
        C.edge("seq", a, b, normal_lbl.get(a), "below")
    return C


# ------------------------------------------------------------------ dựng sơ đồ "Quản lý"
def condensed_child(sp, actor):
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
    parts = [strip_page(t).rstrip(".") for _, t in acts[-2:]]
    first = with_subject(parts[0], actor, 0)
    act_text = first + "".join("; " + lower1(p) for p in parts[1:])
    act_text = smart_short(act_text, 115)
    chk = smart_short(with_subject(check[1], actor, 1), 90) if check else None
    rst = None
    if rest:
        rst = smart_short(with_subject(summarize(" ".join(rest)), actor, 1), 105)
    return act_text, chk, (check[0] if check else None), rst, last_act


def summarize(t):
    sents = re.split(r"(?<=[.”])\s+(?=[A-ZĐÂÊÔƯ“])", t)
    main = re.sub(r"\s*\([^()]*\)", "", sents[0]).strip().rstrip(".")
    main = re.split(r",\s*(?:kèm|đồng thời|rồi)\s", main)[0]
    q = re.findall(r"“[^”]+”", " ".join(sents[1:])) if not re.search(r"“", main) else []
    return main + (f"; báo {q[0]}" if q else "")


def build_composite(children):
    actor = children[0]["actor"]
    C = Chart(actor, comp=True)
    a0 = clean(children[0]["main"][0][0])
    m = re.match(r"^(?:Ở|Trên|Tại)\s+(?:giao diện\s+)?(?:trang\s+)?([^,]+),", a0)
    page = re.sub(r"\s*\([^()]*\)", "", m.group(1)).strip() if m else children[0]["name"]
    multi = len(children) > 1
    C.node("s", "start", 0)
    C.row(["s"])
    C.node("open", "step", 0, text=smart_short(f"{actor} mở trang {page}"))
    C.row(["open"])
    C.node("show", "step", 1, text=smart_short(f"Hệ thống hiển thị trang {page} cùng các thao tác"))
    C.row(["show"])
    C.edge("seq", "s", "open")
    C.edge("seq", "open", "show")
    prev = "show"
    exit_srcs = []
    nch = len(children)
    for i, ch in enumerate(children):
        if multi and i < nch - 1:
            # chuỗi hình thoi trong làn tác nhân: hình thoi i chọn use case con i hoặc đi tiếp tới hình thoi i+1
            C.node(f"D{i}", "dec", 0)
            C.row([f"D{i}"], gap=GAP_DEC)
            if i == 0:
                C.edge("seq", "show", "D0")
            else:
                nm = children[i - 1]["name"]
                C.edge("bus2", f"D{i - 1}", f"D{i}", "Không chọn " + nm[:1].lower() + nm[1:], "above", 26)
        act_text, chk, chk_n, rst, last_act = condensed_child(ch, actor)
        brs = OrderedDict()
        raw = []
        for x in ch["alt"] + ch["exc"]:
            st, cond, act, tgt = parse_branch(x)
            raw.append((st, cond, act, tgt))
        # bước neo -> nút rút gọn
        def node_for_step(n):
            if chk_n is not None and n == chk_n:
                return "chk"
            if n <= last_act and (chk_n is None or n < chk_n):
                return "act"
            if rst:
                return "rst"
            return "chk" if chk else "act"
        for st, cond, act, tgt in raw:
            brs.setdefault(node_for_step(st), []).append((cond, act, tgt))
        has_rst = bool(rst)

        def resolve(t, _chk_n=chk_n, _last=last_act, _rst=has_rst, _chk=chk):
            if t is None:
                C.unresolved += 1
                return "end"
            if t == "end":
                return "end"
            if t <= _last:
                return "act"
            if _chk_n is not None and t <= _chk_n:
                return "chk"
            return "rst" if _rst else "end"

        tg = f"c{i}"
        def mg_of(rt, _tg=tg):
            return "mE" if rt == "end" else f"{_tg}m{rt}"
        needed = set()
        for lst in brs.values():
            for _, _, t in lst:
                needed.add(resolve(t))
        # --- hàng ---
        first_id = None
        flow = []
        normal_lbl = {}
        if "act" in needed:
            C.node(f"{tg}mact", "merge", 0, step="act")
            C.row([f"{tg}mact"], gap=GAP)
            flow.append(f"{tg}mact")
        C.node(f"{tg}act", "step", 0, text=act_text)
        C.row([f"{tg}act"], gap=GAP)
        flow.append(f"{tg}act")
        first_id = flow[0]
        if "act" in brs:
            chain_branches(C, f"{tg}act", 0, C.mainx(0), brs["act"], actor, flow, normal_lbl, resolve, mg_of, f"{tg}a")
        if chk:
            if "chk" in needed:
                C.node(f"{tg}mchk", "merge", 1, step="chk")
                C.row([f"{tg}mchk"], gap=GAP)
                flow.append(f"{tg}mchk")
            C.node(f"{tg}chk", "step", 1, text=chk)
            C.row([f"{tg}chk"], gap=GAP)
            flow.append(f"{tg}chk")
            if "chk" in brs:
                chain_branches(C, f"{tg}chk", 1, C.mainx(1), brs["chk"], actor, flow, normal_lbl, resolve, mg_of, f"{tg}c")
        if has_rst:
            if "rst" in needed:
                C.node(f"{tg}mrst", "merge", 1, step="rst")
                C.row([f"{tg}mrst"], gap=GAP)
                flow.append(f"{tg}mrst")
            C.node(f"{tg}rst", "step", 1, text=rst)
            C.row([f"{tg}rst"], gap=GAP)
            flow.append(f"{tg}rst")
            if "rst" in brs:
                chain_branches(C, f"{tg}rst", 1, C.mainx(1), brs["rst"], actor, flow, normal_lbl, resolve, mg_of, f"{tg}r")
        for a, b in zip(flow, flow[1:]):
            C.edge("seq", a, b, normal_lbl.get(a), "below")
        # nối từ D
        name = ch["name"]
        if multi and i < nch - 1:
            C.edge("seq", f"D{i}", first_id, name, "below", 26)
        elif multi:
            C.edge("bus2", f"D{i - 1}", first_id, name, "above", 26)
        else:
            C.edge("seq", prev, first_id)
        exit_srcs.append((flow[-1], normal_lbl.get(flow[-1])))
    # --- gom nhánh ---
    if multi or C.needs_end:
        C.node("mE", "merge", 1, step="end")
        C.row(["mE"], gap=GAP)
    C.node("e", "end", 1)
    C.row(["e"], gap=0)
    if multi:
        C.edge("seq", "mE", "e")
        for k, (src, lbl) in enumerate(exit_srcs):
            if k == len(exit_srcs) - 1:
                C.edge("seq", src, "mE", lbl, "below")
            else:
                C.edge("exit", src, "mE", lbl)
    else:
        src, lbl = exit_srcs[0]
        # nếu có nhánh kết thúc thì đã có mE
        if "mE" in C.nodes:
            C.edge("seq", src, "mE", lbl, "below")
            C.edge("seq", "mE", "e")
        else:
            C.edge("seq", src, "e", lbl, "below")
    return C


# ------------------------------------------------------------------ hình học cạnh
def N(C, k):
    return C.nodes[k]


def top(n): return (n["x"], n["y"] + n["h"] / 2)
def bot(n): return (n["x"], n["y"] - n["h"] / 2)
def lft(n): return (n["x"] - n["w"] / 2, n["y"])
def rgt(n): return (n["x"] + n["w"] / 2, n["y"])


def compute_edges(C):
    """Tính đường đi từng cạnh (toạ độ đầy đủ) và phân bổ rãnh bên phải: mỗi đích một rãnh riêng."""
    groups = OrderedDict()
    for e in C.edges:
        if e["type"] in ("rail", "exit"):
            a = N(C, e["a"])
            sy = a["rowbot"] - 0.2 if (e["type"] == "exit" and a["kind"] == "dec") else a["y"]
            e["sy"] = sy
            groups.setdefault(e["b"], []).append(sy)
    spans = []
    for b, ys in groups.items():
        ty = N(C, b)["y"]
        spans.append((b, min(ys + [ty]) - 0.15, max(ys + [ty]) + 0.15))
    spans.sort(key=lambda s: -(s[2] - s[1]))
    rails = []
    rx = {}
    for b, lo, hi in spans:
        i = 0
        while True:
            x = RAIL0 - RAIL_STEP * i
            clash = any(abs(x - r) < RAIL_STEP * 0.9 and not (hi < l2 or lo > h2) for r, l2, h2 in rails)
            if not clash and i < 7:
                for n in C.nodes.values():
                    if n["kind"] in ("step", "box") and not (hi < n["y"] - n["h"] / 2 or lo > n["y"] + n["h"] / 2):
                        if x - 0.1 < n["x"] + n["w"] / 2 and x + 0.1 > n["x"] - n["w"] / 2:
                            clash = True
                            break
            if not clash or i >= 7:
                rails.append((x, lo, hi))
                rx[b] = x
                break
            i += 1
    C.rail_x = rx
    for e in C.edges:
        a, b = N(C, e["a"]), N(C, e["b"])
        t = e["type"]
        if t == "seq":
            p, q = bot(a), top(b)
            if abs(p[0] - q[0]) < 1e-6:
                e["pts"] = [p, q]
            else:
                mid = (a["rowbot"] + b["rowtop"]) / 2
                e["pts"] = [p, (p[0], mid), (q[0], mid), q]
            e["lab"] = (p[0] + 0.1, a["rowbot"] - 0.03, "top", "left")
        elif t == "side":
            p = rgt(a)
            if abs(b["y"] - a["y"]) > 0.05 and b["kind"] == "box":
                e["pts"] = [p, (b["x"], a["y"]), (b["x"], b["y"] + b["h"] / 2)]
            else:
                e["pts"] = [p, (b["x"] - b["w"] / 2, a["y"])]
            e["lab"] = (p[0] + 0.08, p[1] + 0.05, "bottom", "left")
        elif t in ("rail", "exit"):
            if t == "exit" and a["kind"] == "dec":
                p = bot(a)
                tg = rgt(b)
                e["pts"] = [p, (p[0], e["sy"]), (rx[e["b"]], e["sy"]), (rx[e["b"]], tg[1]), tg]
                e["lab"] = (p[0] + 0.1, e["sy"] + 0.04, "bottom", "left")
            else:
                p = rgt(a)
                tg = rgt(b)
                e["pts"] = [p, (rx[e["b"]], p[1]), (rx[e["b"]], tg[1]), tg]
                e["lab"] = (p[0] + 0.08, p[1] + 0.05, "bottom", "left")
        elif t == "bus2":
            p = lft(a)
            if b["kind"] == "dec":
                ym = b["rowtop"] + 0.13
                e["pts"] = [p, (BUS_X, p[1]), (BUS_X, ym), (b["x"], ym), top(b)]
            else:
                q = (b["x"] - b["w"] / 2, b["y"])
                e["pts"] = [p, (BUS_X, p[1]), (BUS_X, q[1]), q]
            e["lab"] = (BUS_X + 0.1, p[1] + 0.05, "bottom", "left")


def seg_overlaps(C):
    """Hai đoạn cùng phương, trùng nhau một phần, thuộc hai cạnh khác đích -> báo."""
    segs = []
    for i, e in enumerate(C.edges):
        pts = e.get("pts") or []
        for p, q in zip(pts[:-1], pts[1:]):
            segs.append((i, e["b"], p, q))
    bad = []
    for x in range(len(segs)):
        i, bi, p, q = segs[x]
        for y in range(x + 1, len(segs)):
            j, bj, r, s = segs[y]
            if i == j or bi == bj:
                continue
            if abs(p[0] - q[0]) < 1e-6 and abs(r[0] - s[0]) < 1e-6 and abs(p[0] - r[0]) < 0.05:
                lo = max(min(p[1], q[1]), min(r[1], s[1]))
                hi = min(max(p[1], q[1]), max(r[1], s[1]))
                if hi - lo > 0.05:
                    bad.append(("doc", C.edges[i]["a"], C.edges[i]["b"], C.edges[j]["a"], C.edges[j]["b"]))
            elif abs(p[1] - q[1]) < 1e-6 and abs(r[1] - s[1]) < 1e-6 and abs(p[1] - r[1]) < 0.05:
                lo = max(min(p[0], q[0]), min(r[0], s[0]))
                hi = min(max(p[0], q[0]), max(r[0], s[0]))
                if hi - lo > 0.05:
                    bad.append(("ngang", C.edges[i]["a"], C.edges[i]["b"], C.edges[j]["a"], C.edges[j]["b"]))
    return bad


# ------------------------------------------------------------------ vẽ
LETTERS = "ABCDEFGHJKLMNPQRSTUVWXYZ"


def clip_runs(pts, lo_b, hi_b):
    """Cắt đường gấp khúc (trực giao) theo cửa sổ y trong [lo_b, hi_b]; trả về danh sách đoạn kèm cờ đầu/cuối."""
    runs, cur = [], None
    for p, q in zip(pts[:-1], pts[1:]):
        if abs(p[0] - q[0]) < 1e-9:
            y1, y2 = p[1], q[1]
            if max(y1, y2) < lo_b or min(y1, y2) > hi_b:
                if cur:
                    runs.append(cur); cur = None
                continue
            cl = lambda v: min(max(v, lo_b), hi_b)
            s, t = (p[0], cl(y1)), (q[0], cl(y2))
            sf = "top" if y1 > hi_b else ("bottom" if y1 < lo_b else None)
            ef = "top" if y2 > hi_b else ("bottom" if y2 < lo_b else None)
            if cur is None:
                cur = dict(pts=[s], start=sf, end=None)
            elif cur["pts"][-1] != s:
                cur["pts"].append(s)
            cur["pts"].append(t)
            if ef:
                cur["end"] = ef
                runs.append(cur); cur = None
        else:
            if lo_b <= p[1] <= hi_b:
                if cur is None:
                    cur = dict(pts=[p], start=None, end=None)
                elif cur["pts"][-1] != p:
                    cur["pts"].append(p)
                cur["pts"].append(q)
            elif cur:
                runs.append(cur); cur = None
    if cur:
        runs.append(cur)
    return runs


def rect_hit(a, b):
    return not (a[2] < b[0] or a[0] > b[2] or a[3] < b[1] or a[1] > b[3])


def draw_part(C, out, y_top, y_bot, cut_hi, cut_lo, letters):
    """Vẽ phần nằm trong cửa sổ y (cut_lo, cut_hi); None = không giới hạn."""
    from matplotlib.patches import Rectangle
    hi_b = cut_hi if cut_hi is not None else 1e9
    lo_b = cut_lo if cut_lo is not None else -1e9
    lo = y_bot - 0.2
    H = y_top - lo + 0.2
    d = Diagram(W, H, scale=SCALE)
    sh = lambda p: (p[0], p[1] - lo)
    for ln in C.lanes:
        d.ax.add_patch(Rectangle((ln["l"], y_bot - lo), ln["r"] - ln["l"], y_top - y_bot, fill=False, ec="#333333", lw=0.9))
        d.ax.add_patch(Rectangle((ln["l"], y_top - lo - HEAD), ln["r"] - ln["l"], HEAD, fc="#f5f5f5", ec="#333333", lw=0.9))
        cap = int((ln["r"] - ln["l"]) / 0.135)
        nm = wrap(ln["name"], cap) if len(ln["name"]) > cap else ln["name"]
        d.ax.text((ln["l"] + ln["r"]) / 2, y_top - lo - HEAD / 2, nm, ha="center", va="center",
                  fontsize=(diagram.FS + 0.5) if len(nm) == len(ln["name"]) else 10, weight="bold", linespacing=1.0)
    inside = lambda n: lo_b < n["y"] < hi_b
    rects = []
    rect_names = []
    for nid, n in C.nodes.items():
        if not inside(n):
            continue
        x, y = n["x"], n["y"] - lo
        k = n["kind"]
        if k == "start":
            d.start(nid, x, y)
        elif k == "end":
            d.end(nid, x, y)
        elif k in ("step", "box"):
            d.act(nid, x, y, wrap(n["text"], n.get("wrapn", WM if k == "step" else WB)), w=n["w"], h=n["h"])
        elif k in ("dec", "merge"):
            d.dec(nid, x, y, "", w=n["w"], h=n["h"], style=ACT)
        rects.append((n["x"] - n["w"] / 2 - 0.03, n["y"] - n["h"] / 2 - 0.03, n["x"] + n["w"] / 2 + 0.03, n["y"] + n["h"] / 2 + 0.03))
        rect_names.append("ô " + nid)
    # ---- đường
    drawn_segs = []        # (chỉ số cạnh, đoạn) trong toạ độ đầy đủ, để kiểm tra va chạm nhãn
    plevel = {}

    def clevel(side, x):
        k = (side, round(x, 2))
        if k not in plevel:
            used = {lv for (sd, xx), lv in plevel.items() if sd == side and abs(xx - x) < 0.42}
            lv = 0
            while lv in used:
                lv += 1
            plevel[k] = lv
        return plevel[k]
    for ei, e in enumerate(C.edges):
        for run in clip_runs(e["pts"], lo_b, hi_b):
            ps = list(run["pts"])
            arrow = e["arrow"]
            cps = []
            if run["start"]:
                x = ps[0][0]
                cy = (hi_b + 0.4 + 0.42 * clevel("top", x)) if run["start"] == "top" else (lo_b - 0.35 - 0.42 * clevel("bottom", x))
                key = (e["b"] if e["type"] in ("rail", "exit") else e["a"], e["type"] if e["type"] != "exit" else "rail", round(x, 2),
                       round(hi_b if run["start"] == "top" else lo_b, 1))
                lt = letters.setdefault(key, (LETTERS[len(letters)] if len(letters) < len(LETTERS) else LETTERS[len(letters) // len(LETTERS) - 1] + LETTERS[len(letters) % len(LETTERS)]))
                cps.append((x, cy, lt))
                ps = [(x, cy + (-0.17 if run["start"] == "top" else 0.17))] + ps
            if run["end"]:
                x = ps[-1][0]
                cy = (hi_b + 0.4 + 0.42 * clevel("top", x)) if run["end"] == "top" else (lo_b - 0.35 - 0.42 * clevel("bottom", x))
                key = (e["b"] if e["type"] in ("rail", "exit") else e["a"], e["type"] if e["type"] != "exit" else "rail", round(x, 2),
                       round(hi_b if run["end"] == "top" else lo_b, 1))
                lt = letters.setdefault(key, (LETTERS[len(letters)] if len(letters) < len(LETTERS) else LETTERS[len(letters) // len(LETTERS) - 1] + LETTERS[len(letters) % len(LETTERS)]))
                cps.append((x, cy, lt))
                ps = ps + [(x, cy + (-0.17 if run["end"] == "top" else 0.17))]
                arrow = True
            for p, q in zip(ps[:-1], ps[1:]):
                drawn_segs.append((ei, p, q))
            sp = [sh(p) for p in ps]
            for p, q in zip(sp[:-2], sp[1:-1]):
                d.ax.plot([p[0], q[0]], [p[1], q[1]], color="black", lw=0.9, solid_capstyle="butt")
            if arrow:
                d.ax.annotate("", xy=sp[-1], xytext=sp[-2], arrowprops=dict(
                    arrowstyle="-|>,head_length=0.5,head_width=0.25", color="black", lw=0.9, shrinkA=0, shrinkB=0))
            else:
                d.ax.plot([sp[-2][0], sp[-1][0]], [sp[-2][1], sp[-1][1]], color="black", lw=0.9, solid_capstyle="butt")
            for cx, cy, lt in cps:
                c2 = sh((cx, cy))
                d.ax.add_patch(Circle(c2, 0.17, fc="white", ec="#333333", lw=1))
                d.ax.text(c2[0], c2[1], lt, ha="center", va="center", fontsize=8, weight="bold")
                rects.append((cx - 0.2, cy - 0.2, cx + 0.2, cy + 0.2))
                rect_names.append("connector")
    # ---- nhãn guard: đặt và tự dời nếu chồng ô, đường hoặc nhãn khác
    rend = d.fig.canvas.get_renderer()
    inv = d.ax.transData.inverted()
    placed = []
    seg_rects = [(ei, (min(p[0], q[0]) - 0.02, min(p[1], q[1]) - 0.02, max(p[0], q[0]) + 0.02, max(p[1], q[1]) + 0.02)) for ei, p, q in drawn_segs]
    for ei, e in enumerate(C.edges):
        if not e.get("label") or not e.get("lab"):
            continue
        lx, ly, va, ha = e["lab"]
        if not (lo_b < ly < hi_b):
            continue
        txt = wrap_label(e["label"], e["wrapn"])
        if e["mode"] == "below":
            cands = [(0, 0, va, ha), (0.0, 0.0, va, "left"), (0.3, 0, va, ha), (-0.2, 0, va, "right"), (0.3, -0.12, va, ha), (0.0, 0.28, va, ha), (-0.2, 0.28, va, "right"), (0.5, -0.1, va, ha), (-0.2, -0.2, va, "right")]
        else:
            cands = [(0, 0, va, ha), (0, 0.12, va, ha), (0, 0.25, va, ha), (0.25, 0.12, va, ha), (0, -0.1, "top", ha), (0.3, -0.1, "top", ha)]
        best = None
        for dx, dy, v2, h2 in cands:
            t = d.ax.text(lx + dx, ly + dy - lo, txt, fontsize=GFS, ha=h2, va=v2, linespacing=1.05,
                          bbox=dict(fc="white", ec="none", pad=0.4))
            bb = t.get_window_extent(rend).transformed(inv)
            r = (bb.x0, bb.y0 + lo, bb.x1, bb.y1 + lo)
            what = [rect_names[k] for k, q in enumerate(rects) if rect_hit(r, q)]
            what += ["nhãn" for q in placed if rect_hit(r, q)]
            what += ["đường %s>%s" % (C.edges[j]["a"], C.edges[j]["b"]) for j, q in seg_rects if j != ei and rect_hit(r, q)]
            hits = len(what)
            t.remove()
            if best is None or hits < best[0]:
                best = (hits, dx, dy, v2, h2, r, what)
            if hits == 0:
                break
        hits, dx, dy, v2, h2, r, what = best
        d.ax.text(lx + dx, ly + dy - lo, txt, fontsize=GFS, ha=h2, va=v2, linespacing=1.05, bbox=dict(fc="white", ec="none", pad=0.4))
        placed.append(r)
        if hits:
            C.warnings.append((e["a"], e["b"], e["label"][:30], what))
    d.fig.savefig(out.replace(".png", ".svg"), facecolor="white")
    d.save(out)


def candidate_cuts(C):
    out = []
    rows = C.rows
    for i in range(len(rows) - 1):
        r, nx = rows[i], rows[i + 1]
        ids = r["ids"]
        kinds = {C.nodes[j]["kind"] for j in ids}
        nk = {C.nodes[j]["kind"] for j in nx["ids"]}
        if "merge" in kinds or "start" in kinds or "end" in nk:
            continue
        yb = min(C.nodes[j]["rowbot"] for j in ids)
        cut = yb - r["gap"] / 2 - 0.08
        n_cross = 0
        for e in C.edges:
            pts = e["pts"]
            for a, b in zip(pts[:-1], pts[1:]):
                if (a[1] - cut) * (b[1] - cut) < 0:
                    n_cross += 1
                    break
        out.append((cut, n_cross))
    return out


def choose_cuts(C, total, n):
    cands = candidate_cuts(C)
    ytop = total - 0.2 - HEAD - 0.45
    ybot = 0.35
    cuts = []
    for k in range(1, n):
        target = ytop - k * (ytop - ybot) / n
        pool = [(4 * nc + 1.2 * abs(c - target), c, nc) for c, nc in cands if not cuts or c < cuts[-1] - 3.0]
        if not pool:
            return None
        cuts.append(min(pool)[1])
    return cuts


MAX_RATIO = 2.0


def part_windows(total, cuts):
    wins = []
    n = len(cuts) + 1
    for i in range(n):
        y_top = total - 0.2 if i == 0 else cuts[i - 1] + 1.3 + HEAD
        y_bot = 0.2 if i == n - 1 else cuts[i] - 1.2
        wins.append((y_top, y_bot))
    return wins


def greedy_cuts(C, total):
    """Số phần ít nhất sao cho mỗi phần có tỉ lệ cao/rộng <= MAX_RATIO; mỗi lần cắt ở nơi ít đường cắt ngang nhất."""
    maxh = MAX_RATIO * W - 0.4
    cands = candidate_cuts(C)
    cuts = []
    y_top = total - 0.2
    while (y_top - 0.2 + 0.4) > maxh:
        lo_lim = y_top - (maxh + 0.4 - 1.2 - 0.4) + 0.1    # cắt thấp nhất cho phép
        pool = [(4 * nc + 1.0 * (c - lo_lim), c) for c, nc in cands if c >= lo_lim and c <= lo_lim + 9 and (not cuts or c < cuts[-1])]
        if not pool:
            pool = [(4 * nc + 1.0 * (c - lo_lim), c) for c, nc in cands if c >= lo_lim and (not cuts or c < cuts[-1])]
        if not pool:
            return None
        c = min(pool)[1]
        cuts.append(c)
        y_top = c + 1.3 + HEAD
    return cuts


def ok_ratio(total, cuts):
    return max((yt - yb + 0.4) / W for yt, yb in part_windows(total, cuts)) <= MAX_RATIO


def render(C, out_base, min_parts=1):
    """Vẽ sơ đồ; tự tách thành nhiều phần nếu tỉ lệ cao/rộng vượt MAX_RATIO. Trả về thống kê."""
    total = finish_rows(C)
    compute_edges(C)
    C.warnings = []
    g = greedy_cuts(C, total) or []
    n = max(len(g) + 1, min_parts)
    cuts = None
    if n > 1:
        eq = choose_cuts(C, total, n)
        if eq and ok_ratio(total, eq):
            cuts = eq
        elif len(g) + 1 == n:
            cuts = g
        else:
            cuts = eq or g
    else:
        cuts = []
    wins = part_windows(total, cuts)
    n = len(cuts) + 1
    letters = {}
    parts = []
    for i, (yt, yb) in enumerate(wins):
        suffix = "" if n == 1 else f"_phan{i + 1}"
        hi = None if i == 0 else cuts[i - 1]
        lo = None if i == n - 1 else cuts[i]
        draw_part(C, out_base + suffix + ".png", yt, yb, hi, lo, letters)
        sel = [nd for nd in C.nodes.values() if (hi is None or nd["y"] < hi) and (lo is None or nd["y"] > lo)]
        parts.append((suffix.strip("_") or "", sum(x["kind"] == "start" for x in sel), sum(x["kind"] == "end" for x in sel),
                      round((yt - yb + 0.4) / W, 2)))
    return dict(total=total, nodes=C.nodes, parts=parts, n=n, warnings=C.warnings, overlaps=seg_overlaps(C))


# ------------------------------------------------------------------ chạy
def file_names(dirpath):
    names = OrderedDict()
    for f in sorted(os.listdir(dirpath)):
        if not f.endswith(".png"):
            continue
        m = re.match(r"^(Hinh_\d+\.\d+_So_do_activity_UC(\d+)_.*?)(?:_phan(\d))?\.png$", f)
        names.setdefault(m.group(1), False)
        if m.group(3):
            names[m.group(1)] = True
    items = sorted(names.items(), key=lambda kv: tuple(int(v) for v in re.match(r'Hinh_(\d+)\.(\d+)', kv[0]).groups()))
    return items


def verify(C, code, spec_branches):
    res = dict(code=code)
    res["starts"] = sum(n["kind"] == "start" for n in C.nodes.values())
    res["ends"] = sum(n["kind"] == "end" for n in C.nodes.values())
    res["spec_br"] = spec_branches
    res["drawn_br"] = len(C.branches)
    res["bad_target"] = sum(1 for _, exp, mg in C.branches if mg not in C.nodes or C.nodes[mg].get("step") != exp)
    indeg = {}
    for e in C.edges:
        if e["type"] in ("seq", "side", "rail", "exit", "bus2"):
            indeg[e["b"]] = indeg.get(e["b"], 0) + 1
    res["multi_in_box"] = sum(1 for k, v in indeg.items() if v > 1 and C.nodes[k]["kind"] in ("step", "box", "end", "dec"))
    res["merge_bad"] = sum(1 for k, n in C.nodes.items() if n["kind"] == "merge" and indeg.get(k, 0) < 2)
    res["unresolved"] = C.unresolved
    return res


def main():
    specs = json.load(open(sys.argv[1], encoding="utf-8"))
    out = sys.argv[2]
    only = set(sys.argv[3:])
    os.makedirs(out, exist_ok=True)
    groups = OrderedDict()
    for s in specs:
        groups.setdefault(s["code"].split(".")[0], []).append(s)
    names = file_names(os.path.join(HERE, "..", "03_SoDo_Activity_UseCase"))
    assert len(names) == len(groups), (len(names), len(groups))
    rows = []
    for (code, items), (stem, split) in zip(groups.items(), names):
        short_code = re.search(r"_(UC\d+)_", stem).group(1)
        if only and short_code not in only and code not in only:
            continue
        if len(items) == 1 and items[0]["code"] == code:
            C = build_simple(items[0])
        else:
            C = build_composite(items)
        spec_br = sum(len(s["alt"]) + len(s["exc"]) for s in items)
        st = render(C, os.path.join(out, stem), 2 if split else 1)
        v = verify(C, f"{short_code}<-{code}", spec_br)
        v["parts"] = st["parts"]
        v["n"] = st["n"]
        v["warn"] = st["warnings"]
        v["overlap"] = st["overlaps"]
        v["h"] = round(st["total"], 1)
        rows.append(v)
        print(v["code"], v["h"], v["starts"], v["ends"], v["spec_br"], v["drawn_br"], v["parts"], "canh_bao", len(v["warn"]), "trung_doan", len(v["overlap"]), flush=True)
    json.dump([{k: v for k, v in r.items()} for r in rows], open(os.path.join(out, "_kiemtra.json"), "w", encoding="utf-8"), ensure_ascii=False)


if __name__ == "__main__":
    main()
