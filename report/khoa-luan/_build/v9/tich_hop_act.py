# -*- coding: utf-8 -*-
"""Dua hinh activity moi (act_v2) vao swap9.json, HinhVe_BanGiao va DanhMucHinh.csv.
Tep cu khong con dung chuyen sang 98_KhongDungTrongV9/act_cu (khong xoa)."""
import csv, json, os, re, shutil, collections, sys
sys.stdout.reconfigure(encoding="utf-8")
SP = r"C:\Users\GIGABYTE\AppData\Local\Temp\claude\c7c23b4401594f00\890c5bf0-4f4a-4fc3-aff5-4b7579afcad5\scratchpad"
A = SP + r"\act_v2"
H = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan\HinhVe_BanGiao"
OLD = H + r"\98_KhongDungTrongV9\act_cu"
nat = lambda p: [int(x) if x.isdigit() else x for x in re.split(r"(\d+)", p)]

png = collections.OrderedDict()
for r in csv.DictReader(open(A + r"\map.csv", encoding="utf-8-sig")):
    if r["Thu muc"] in ("03_SoDo_Activity_UseCase", "02_SoDo_Activity_QuyTrinh") and r["Ten file"].endswith(".png"):
        png.setdefault(r["So hinh"], (r["Thu muc"], []))[1].append(r["Ten file"])
SW = json.load(open(SP + r"\v8\swap9.json", encoding="utf-8"))
for k, (d, fs) in png.items():
    SW[k] = [os.path.join(A, d, f) for f in sorted(fs, key=nat)]
    for f in SW[k]:
        assert os.path.exists(f), f
json.dump(SW, open(SP + r"\v8\swap9.json", "w", encoding="utf-8"), ensure_ascii=False, indent=0)
print("swap9:", len(SW), "trong do activity:", len(png))

# HinhVe_BanGiao: chep moi, chuyen tep cu khong con trong act_v2
os.makedirs(OLD, exist_ok=True)
moved = 0
for d in ("03_SoDo_Activity_UseCase", "02_SoDo_Activity_QuyTrinh"):
    new = {f for f in os.listdir(os.path.join(A, d)) if f.endswith((".png", ".svg"))}
    for f in os.listdir(os.path.join(H, d)):
        if f.endswith((".png", ".svg")) and f not in new:
            shutil.move(os.path.join(H, d, f), os.path.join(OLD, f)); moved += 1
    for f in new:
        shutil.copy2(os.path.join(A, d, f), os.path.join(H, d, f))
print("chuyen tep cu:", moved)

# DanhMucHinh.csv
rows = list(csv.reader(open(H + r"\DanhMucHinh.csv", encoding="utf-8-sig")))
for r in rows[1:]:
    if r[0] in png:
        fs = sorted(png[r[0]][1], key=nat)
        r[3] = "; ".join(fs)
        r[4] = "; ".join(f[:-4] + ".svg" for f in fs)
        r[5] = "Mở file SVG bằng Inkscape, Illustrator hoặc draw.io; mã nguồn vẽ: 99_MaNguon_VeHinh/" + ("gen_quytrinh.py" if r[2].startswith("02") else "gen_activity.py")
with open(H + r"\DanhMucHinh.csv", "w", encoding="utf-8-sig", newline="") as fo:
    csv.writer(fo).writerows(rows)
print("danh muc cap nhat:", sum(1 for r in rows[1:] if r[0] in png))
