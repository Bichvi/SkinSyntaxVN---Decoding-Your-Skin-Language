# -*- coding: utf-8 -*-
"""Kiểm tra tự động từ dữ liệu layout (không đọc ảnh): số nút bắt đầu/kết thúc, guard của hình thoi, merge node, nhánh đặc tả."""
import json, re, sys
from collections import OrderedDict
import gen_activity as G
import gen_quytrinh as Q

def check(C):
    G.finish_rows(C); G.compute_edges(C)
    out = {}
    for e in C.edges:
        out.setdefault(e["a"], []).append(e)
    inn = {}
    for e in C.edges:
        if e["type"] != "busline":
            inn[e["b"]] = inn.get(e["b"], 0) + 1
    decs = [k for k, n in C.nodes.items() if n["kind"] == "dec"]
    # cạnh tách đôi không qua nút quyết định: nút không phải hình thoi chỉ được có 1 cạnh ra;
    # hai cạnh cùng nguồn khác đích không được có đoạn trùng nhau
    split_nodes = sum(1 for k, n in C.nodes.items() if n["kind"] != "dec" and len([e for e in out.get(k, []) if e["type"] != "busline"]) > 1)
    split_seg = 0
    ee = [e for e in C.edges if e.get("pts")]
    for x in range(len(ee)):
        for y in range(x + 1, len(ee)):
            if ee[x]["a"] != ee[y]["a"] or ee[x]["b"] == ee[y]["b"]:
                continue
            for p, q in zip(ee[x]["pts"][:-1], ee[x]["pts"][1:]):
                for r, t in zip(ee[y]["pts"][:-1], ee[y]["pts"][1:]):
                    if abs(p[0] - q[0]) < 1e-6 and abs(r[0] - t[0]) < 1e-6 and abs(p[0] - r[0]) < 0.05:
                        if min(max(p[1], q[1]), max(r[1], t[1])) - max(min(p[1], q[1]), min(r[1], t[1])) > 0.05:
                            split_seg += 1
                    if abs(p[1] - q[1]) < 1e-6 and abs(r[1] - t[1]) < 1e-6 and abs(p[1] - r[1]) < 0.05:
                        if min(max(p[0], q[0]), max(r[0], t[0])) - max(min(p[0], q[0]), min(r[0], t[0])) > 0.05:
                            split_seg += 1
    # hình thoi quyết định: mọi cạnh ra đều có guard (trừ cạnh 'bus' tính theo nhãn)
    bad_guard = 0
    for k in decs:
        outs = [e for e in out.get(k, []) if e["type"] != "busline"]
        if len(outs) < 2:
            bad_guard += 1
        if any(not e["label"] for e in outs):
            bad_guard += 1
    inside_text = sum(1 for k in decs if C.nodes[k]["text"])
    merges_bad = sum(1 for k, n in C.nodes.items() if n["kind"] == "merge" and inn.get(k, 0) < 2)
    box_multi = sum(1 for k, v in inn.items() if v > 1 and C.nodes[k]["kind"] in ("step", "box", "end", "dec"))
    return dict(starts=sum(n["kind"] == "start" for n in C.nodes.values()), ends=sum(n["kind"] == "end" for n in C.nodes.values()),
                dec=len(decs), bad_guard=bad_guard, dec_co_chu=inside_text, merge_thieu_vao=merges_bad, o_nhieu_mui_ten_vao=box_multi, doan_trung=len(G.seg_overlaps(C)), tach_doi=split_nodes + split_seg)

specs = json.load(open("specs_act.json", encoding="utf-8"))
groups = OrderedDict()
for s in specs:
    groups.setdefault(s["code"].split(".")[0], []).append(s)
print("UC | start | end | nhánh ĐT | nhánh vẽ | đích sai | hình thoi | guard thiếu | thoi có chữ | merge<2 vào | ô nhiều mũi tên vào | đoạn trùng | cạnh tách đôi")
for code, items in groups.items():
    C = G.build_simple(items[0]) if len(items) == 1 and items[0]["code"] == code else G.build_composite(items)
    sp = sum(len(s["alt"]) + len(s["exc"]) for s in items)
    c = check(C)
    bt = sum(1 for _, exp, mg in C.branches if mg not in C.nodes or C.nodes[mg].get("step") != exp)
    print(f"{code} | {c['starts']} | {c['ends']} | {sp} | {len(C.branches)} | {bt} | {c['dec']} | {c['bad_guard']} | {c['dec_co_chu']} | {c['merge_thieu_vao']} | {c['o_nhieu_mui_ten_vao']} | {c['doan_trung']} | {c['tach_doi']}")
print("--- quy trình")
for name, fn in Q.FIGS:
    c = check(fn())
    print(name[:28], c)
