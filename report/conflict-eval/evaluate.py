# -*- coding: utf-8 -*-
"""Đo nhận diện hoạt chất và cảnh báo xung đột so với bộ đối chiếu độc lập (oracle.py), có phân xử chỗ bất đồng.

Sinh: results.json, pairs_sample.json (cặp để chạy qua dịch vụ thật), PhieuGanNhan_XungDot.xlsx (phiếu chấm mù).
"""
import collections
import itertools
import json
import math
import random
import re
import sys

import oracle as O

sys.stdout.reconfigure(encoding="utf-8")
NEW = "--sau-sua" in sys.argv          # bổ sung retinoid đứng sau vị trí 30 theo bộ đọc mới (catalog_new.json)
rows, cnt = O.load()
if NEW:
    nw = {x["id"]: {k: r for k, r in x["ings_new"]} for x in json.load(open("catalog_new.json", encoding="utf-8"))}
    for r in rows:
        for k in ("retinol", "retinal", "tretinoin", "adapalene", "benzoyl_peroxide"):
            if k in nw[r["id"]]:
                r["s"].add(k)
rows = [r for r in rows if not re.search(r"combo|\+|bộ \d|set ", r["name"], re.I) and not re.search(r"\s2\.\s[A-ZĐ]", r["text"])]
cnt["mot_bang_khong_combo"] = len(rows)
# Phân xử các chỗ hệ thống và bộ đối chiếu khác nhau: (mã, chất) -> có thật trong bảng và trong ngưỡng hạng hay không
ADJ = {("244", "retinal"): 1, ("382", "retinol"): 1, ("382", "retinal"): 1, ("1494", "retinol"): 1, ("1494", "retinal"): 1,
       ("1731", "retinol"): 1, ("5027", "retinol"): 1,                    # có trong bảng nhưng đứng sau vị trí 30
       ("450", "glycolic_acid"): 0,                                       # tên gộp bằng dấu / nên hạng thật là 17
       ("1211", "glycolic_acid"): 1,                                      # "1, 2-Hexanediol" bị bộ đối chiếu tách đôi
       ("1624", "glycolic_acid"): 1, ("5655", "ascorbic_acid"): 1, ("2625", "salicylic_acid"): 1,
       ("6364", "ascorbic_acid"): 0, ("1196", "ascorbic_acid"): 0,        # dẫn xuất, không phải L-ascorbic acid
       ("2098", "salicylic_acid"): 0}                                     # bộ đối chiếu đọc nhầm đoạn mô tả
for i in ("3723", "4042", "4206", "3935", "4749", "5037"):
    ADJ[(i, "ascorbic_acid")] = 0                                         # đọc từ đoạn quảng cáo của biến thể khác
C = collections.defaultdict(lambda: [0, 0, 0])
und = []
for r in rows:
    r["t"] = set(r["o"])
    for k in O.PAT:
        if (k in r["s"]) != (k in r["o"]):
            v = ADJ.get((r["id"], k))
            if v is None:
                und.append((r["id"], k, r["name"], k in r["s"]))
                continue
            (r["t"].add if v else r["t"].discard)(k)
    for k in O.PAT:
        a, b = k in r["s"], k in r["t"]
        if a or b:
            C[k][0 if a and b else (1 if a else 2)] += 1
print(cnt)
print("chua phan xu:", und)


def wilson(k, n, z=1.96):
    if not n:
        return (0, 0)
    p = k / n
    d = 1 + z * z / n
    c = p + z * z / (2 * n)
    h = z * math.sqrt(p * (1 - p) / n + z * z / (4 * n * n))
    return round((c - h) / d, 3), round((c + h) / d, 3)


def prf(tp, fp, fn):
    p, r = tp / (tp + fp) if tp + fp else 0, tp / (tp + fn) if tp + fn else 0
    return dict(tp=tp, fp=fp, fn=fn, P=round(p, 3), R=round(r, 3), F1=round(2 * p * r / (p + r), 3) if p + r else 0, P_ci=wilson(tp, tp + fp), R_ci=wilson(tp, tp + fn))


T = [sum(v[i] for v in C.values()) for i in range(3)]
res = {"dem": cnt, "nhan_dien": {k: prf(*v) for k, v in sorted(C.items())}, "nhan_dien_tong": prf(*T)}
A = [r for r in rows if r["s"] or r["t"]]
tp = fp = fn = tn = sev_ok = 0
by = collections.defaultdict(lambda: [0, 0, 0])
pairs = {"tp": [], "fp": [], "fn": [], "tn": []}
for a, b in itertools.combinations(A, 2):
    s = O.conflict(dict(act=a["s"], chain=a["chain"]), dict(act=b["s"], chain=b["chain"]))
    t = O.conflict(dict(act=a["t"], chain=a["chain"]), dict(act=b["t"], chain=b["chain"]))
    key = "tp" if s and t else "fp" if s else "fn" if t else "tn"
    pairs[key].append((a["id"], b["id"], s, t))
    if s and t:
        sev_ok += s[0] == t[0]
    if s or t:
        by[(t or s)[1]][0 if s and t else (1 if s else 2)] += 1
n = {k: len(v) for k, v in pairs.items()}
res["cap"] = dict(prf(n["tp"], n["fp"], n["fn"]), tn=n["tn"], dung_muc=sev_ok, san_pham_co_hoat_chat=len(A))
res["cap_theo_luat"] = {k: prf(*v) for k, v in sorted(by.items())}
res["anh_huong"] = {"fn_do_cat_30": sum(1 for x in pairs["fn"])}
print(json.dumps(res, ensure_ascii=False, indent=1))
json.dump(res, open("results_sau_sua.json" if NEW else "results.json", "w", encoding="utf-8"), ensure_ascii=False, indent=1)
random.seed(20261201)
samp = []
for k, m in (("tp", 250), ("fp", 60), ("fn", 60), ("tn", 250)):
    L = pairs[k][:]
    random.shuffle(L)
    samp += [(a, b, s[0] if s else None) for a, b, s, t in L[:m]]
json.dump(samp, open("pairs_sample.json", "w"))
json.dump({k: v for k, v in pairs.items() if k != "tn"}, open("pairs.json", "w"))
