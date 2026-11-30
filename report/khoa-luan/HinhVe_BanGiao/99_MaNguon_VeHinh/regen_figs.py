# -*- coding: utf-8 -*-
"""Vẽ lại các sơ đồ dùng diagram.py theo bảng đối chiếu cố định (hàm vẽ -> file trong báo cáo),
xuất PNG vào figs/ và SVG vào thư mục svg.  Chạy: python regen_figs.py <thư_mục_svg>"""
import os
import shutil
import sys
import tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import figs
import figs2

SVG = sys.argv[1]
os.makedirs(SVG, exist_ok=True)
FIGDIR = os.path.join(HERE, "figs")
# (module, khóa hàm vẽ, tên file đang dùng trong báo cáo)
MAP = [(figs, "1.1", "1.1"), (figs, "3.5", "3.5"), (figs, "3.6", "3.6"), (figs, "3.7", "3.7"),
       (figs, "3.8", "3.8"), (figs, "2.2", "2.2"), (figs, "2.6", "2.6"),
       (figs2, "2.1", "2.1"), (figs2, "2.3", "2.3"), (figs2, "3.13", "3.13"), (figs2, "3.14", "3.14"),
       (figs2, "3.15", "3.15"), (figs2, "3.16", "3.17")]
for mod, key, name in MAP:
    reg = figs.FIGS if mod is figs else figs2.FIGS2
    tmp = tempfile.mkdtemp()
    mod.OUT = tmp
    mod.P = lambda k, _t=tmp: os.path.join(_t, k + ".png")
    reg[key]()
    shutil.copyfile(os.path.join(tmp, key + ".png"), os.path.join(FIGDIR, name + ".png"))
    mod.P = lambda k, _t=tmp: os.path.join(_t, k + ".svg")
    reg[key]()
    shutil.copyfile(os.path.join(tmp, key + ".svg"), os.path.join(SVG, name + ".svg"))
    print("vẽ lại", key, "->", name)
