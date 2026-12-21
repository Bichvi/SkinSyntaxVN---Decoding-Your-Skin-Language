# -*- coding: utf-8 -*-
"""Bộ đọc thành phần độc lập, chỉ dùng biểu thức chính quy trên văn bản gốc của trang sản phẩm."""
import itertools
import json
import os
import re

import yaml

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.join(HERE, "..", "..", "ai-service-flask")
raw = yaml.safe_load(open(os.path.join(ROOT, "data", "graph", "conflict_rules.yaml"), encoding="utf-8"))
LIM = raw["rank_limits"]
IGN, RINSE = set(raw["ignore_categories"]), set(raw["rinse_off_categories"])
G = raw["groups"]
SEV = ["low", "medium", "high"]
PAIR = {}
for r in raw["rules"]:
    ex = lambda L: [k for n in L for k in G.get(n, [n])]
    for x, y in itertools.product(ex(r["a"]), ex(r["b"])):
        if x != y:
            k = tuple(sorted((x, y)))
            if k not in PAIR or SEV.index(r["severity"]) > SEV.index(PAIR[k][0]):
                PAIR[k] = (r["severity"], r["id"])
PAT = {
    "salicylic_acid": r"^(salicylic acid|acid salicylic|axit salicylic|bha)\b|^beta hydroxy acid",
    "lactic_acid": r"^(lactic acid|axit lactic|acid lactic)\b",
    "glycolic_acid": r"^(glycolic acid|axit glycolic|acid glycolic)\b",
    "mandelic_acid": r"^(mandelic acid|axit mandelic)\b",
    "aha": r"^(aha|alpha hydroxy acids?)\b",
    "ascorbic_acid": r"^(l-)?ascorbic acid\b|^vitamin c\b(?!.*(dẫn xuất|deriv))|^axit ascorbic",
    "retinol": r"^retinol\b|^vitamin a\b",
    "retinal": r"^(retinal|retinaldehyde)\b",
    "tretinoin": r"^(tretinoin|retinoic acid)\b",
    "adapalene": r"^adapalene",
    "benzoyl_peroxide": r"^benzoyl peroxide|^bpo\b",
    "copper_tripeptide_1": r"^copper tripeptide\s*-?\s*1\b"}
PAT = {k: re.compile(v, re.I) for k, v in PAT.items()}
DETAIL = re.compile(r"(thành phần\s+(chi tiết|đầy đủ)|bảng thành phần|full ingredients?|ingredients?)\s*(sản phẩm)?\s*[:：]?", re.I)
NUMBERED = re.compile(r"(?:^|[.;)\n]\s*)[2-9]\.\s+[^\d\s]")


def multi(text):
    """Trang gộp nhiều sản phẩm hoặc nhiều phiên bản: từ hai bảng thành phần trở lên, hoặc đánh số 2., 3."""
    return len(re.findall(r"thành phần\s+(?:chi tiết|đầy đủ)", text, re.I)) > 1 or bool(NUMBERED.search(text))


def has_list(text):
    """Có bảng INCI thật: sau nhãn chi tiết (hoặc cả văn bản) có ít nhất 5 dấu phẩy."""
    return body(text).count(",") >= 5


def body(text):
    m = None
    for m in DETAIL.finditer(text):
        pass
    return text[m.end():] if m and text[m.end():].count(",") >= 3 else text


def oracle(text):
    toks = [re.sub(r"^[\W_]+", "", x).strip() for x in re.split(r",(?!\d)|;|•|\n(?=[A-Z])", body(text))]
    best = {}
    for i, x in enumerate([t for t in toks if t], 1):
        for k, p in PAT.items():
            m = p.search(x)
            if m and len(x) < 60 and ":" not in x[m.end():m.end() + 3]:
                best[k] = min(best.get(k, 999), i)
    return best


def active(d):
    return {k for k, r in d.items() if r is None or r <= LIM.get(k, 10000)}


def conflict(a, b):
    """(mức, luật) hoặc None; a, b là dict(act=set, chain=set)."""
    if a["chain"] & IGN or b["chain"] & IGN:
        return None
    best = None
    for x in a["act"]:
        for y in b["act"]:
            p = PAIR.get(tuple(sorted((x, y))))
            if p and (best is None or SEV.index(p[0]) > SEV.index(best[0])):
                best = p
    if not best:
        return None
    i = SEV.index(best[0]) - (1 if (a["chain"] | b["chain"]) & RINSE else 0)
    return (SEV[i], best[1]) if i >= 0 else None


def load():
    rows, n_multi, n_nolist, n_ign, n_empty = [], 0, 0, 0, 0
    for x in json.load(open(os.path.join(HERE, "catalog.json"), encoding="utf-8")):
        if set(x["chain"]) & IGN:
            n_ign += 1
        elif not x["full"].strip():
            n_empty += 1
        elif multi(x["full"]):
            n_multi += 1
        elif not has_list(x["full"]):
            n_nolist += 1
        else:
            o = oracle(x["full"])
            s = {k: (r if r is None else int(r)) for k, r in x["ings"]}
            rows.append(dict(id=x["id"], name=x["name"], text=x["full"], chain=set(x["chain"]), o_all=o, s_all=s, o=active(o), s=active(s)))
    return rows, dict(bo_qua_danh_muc=n_ign, khong_thanh_phan=n_empty, nhieu_bang=n_multi, khong_bang=n_nolist, mot_bang=len(rows))
