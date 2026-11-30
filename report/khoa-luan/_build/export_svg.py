# -*- coding: utf-8 -*-
"""Chạy lại các hàm vẽ trong figs.py / figs2.py ra thư mục tạm, so mã băm với ảnh trong báo cáo,
rồi xuất SVG cho những hình khớp.  Chạy: python export_svg.py <inventory.json> <thư_mục_svg>"""
import hashlib
import json
import os
import sys
import tempfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import figs
import figs2

inv = json.load(open(sys.argv[1], encoding="utf-8"))
out = sys.argv[2]
os.makedirs(out, exist_ok=True)
used = {}
for r in inv:
    for s in r["sources"]:
        s2 = s.replace("\\", "/")
        if s2.startswith("./_build/figs/") and "/activity/" not in s2:
            used[hashlib.md5(open(os.path.join("..", s2[2:]) if not os.path.exists(s2) else s2, "rb").read()).hexdigest()] = os.path.basename(s2)

tmp = tempfile.mkdtemp()
done = {}
for mod, reg in ((figs, figs.FIGS), (figs2, figs2.FIGS2)):
    for key, fn in reg.items():
        mod.OUT = tmp
        try:
            fn()
        except Exception as e:  # một số hàm có thể cần tài nguyên ngoài
            print("bỏ qua", key, type(e).__name__)
            continue
        png = os.path.join(tmp, key + ".png")
        if not os.path.exists(png):
            continue
        h = hashlib.md5(open(png, "rb").read()).hexdigest()
        if h in used:
            mod.OUT = out
            mod.P = lambda k, _o=out: os.path.join(_o, k + ".svg")
            fn()
            mod.P = lambda k, _m=mod: os.path.join(_m.OUT, k + ".png")
            done[used[h]] = key
print("đã xuất SVG:", done)
