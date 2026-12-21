# -*- coding: utf-8 -*-
"""Đổi số hình trong HinhVe_BanGiao từ V8 sang V9 theo map9.json, cập nhật DanhMucHinh.csv. Chỉ chạy MỘT lần."""
import csv, json, os, re, sys
sys.stdout.reconfigure(encoding="utf-8")
H = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan\HinhVe_BanGiao"
M = json.load(open(os.path.join(os.path.dirname(__file__), "map9.json"), encoding="utf-8"))
FM = {k[5:]: v and v[5:] for k, v in M["hinh_bang"].items() if k.startswith("Hình")}
NEWK = M["moi"]
os.chdir(H)
assert not os.path.exists("99_MaNguon_VeHinh/.v9"), "da chay"
SKIP = {"Hinh_1.1_So_do_chuc_nang_theo_doi_tuong.drawio", "Hinh_2.1_Phan_loai_Recommender_System.drawio", "Hinh_2.2_Retrieval_Augmented_Generation.drawio", "Hinh_2.4_Backend_for_Frontend.drawio", "bfd.png", "bfd.svg"}
moves = []
def newname(f):
    m = re.match(r"Hinh_([1-7]\.\d+)(?:_|$)", f)
    if not m or f in SKIP:
        return f
    k = m[1]
    if k not in FM:
        return f
    if FM[k] is None:
        return None
    return "Hinh_" + FM[k] + f[len("Hinh_" + k):]
os.makedirs("98_KhongDungTrongV9", exist_ok=True)
for dp in sorted(os.listdir(".")):
    if not os.path.isdir(dp) or dp[:2] in ("98", "99", "10"):
        continue
    for f in sorted(os.listdir(dp)):
        n = newname(f)
        if n is None:
            moves.append((dp, f, "98_KhongDungTrongV9", f))
        elif n != f:
            moves.append((dp, f, dp, n))
for a, f, b, n in moves:
    os.rename(os.path.join(a, f), os.path.join(a, f + ".tmp9"))
for a, f, b, n in moves:
    os.rename(os.path.join(a, f + ".tmp9"), os.path.join(b, n))
A = "06_SoDo_LyThuyet_KienTruc"
for e in ("png", "svg"):
    os.rename(f"{A}/bfd.{e}", f"{A}/Hinh_1.1_So_do_chuc_nang_theo_doi_tuong.{e}")
R = list(csv.reader(open("DanhMucHinh.csv", encoding="utf-8-sig")))
cap = {}  # so hinh V9 -> chu thich
from docx import Document
for p in Document(os.path.join(H, "..", "KLTN_BaoCao_8Chuong_V9.docx")).paragraphs:
    if p.style.name.lower().startswith("caption"):
        m = re.match(r"Hình ([1-7]\.\d+)\s+(.*)", p.text)
        if m:
            cap[m[1]] = m[2].strip()
out = []
for r in R[1:]:
    k = r[0]
    if k in FM:
        if FM[k] is None:
            continue
        nk = FM[k]
        cells = [r[3], r[4], r[5]]
        cells = [re.sub(r"Hinh_" + re.escape(k) + r"(?=_)", "Hinh_" + nk, c) for c in cells]
        r = [nk, cap.get(nk, r[1]), r[2]] + cells
    out.append(r)
DR = "Mở file .drawio bằng https://app.diagrams.net"
out.append(["1.1", cap["1.1"], A, "Hinh_1.1_So_do_chuc_nang_theo_doi_tuong.png", "Hinh_1.1_So_do_chuc_nang_theo_doi_tuong.drawio", DR])
for pre, sub in (("D", "Domain"), ("C", "CSDL")):
    fs = sorted(x for x in os.listdir(f"10_SoDo_Domain_CSDL/{sub}") if x.endswith(".png"))
    for i in range(12):
        n = NEWK[f"H:{pre}{i}"][5:]
        out.append([n, cap[n], f"10_SoDo_Domain_CSDL/{sub}", fs[i], fs[i][:-3] + "drawio", DR])
for r in out:
    if r[0] in ("2.1", "2.2", "2.4"):
        dw = {"2.1": "Hinh_2.1_Phan_loai_Recommender_System.drawio", "2.2": "Hinh_2.2_Retrieval_Augmented_Generation.drawio", "2.4": "Hinh_2.4_Backend_for_Frontend.drawio"}[r[0]]
        r[4], r[5] = dw, DR
def key(r):
    a, b = r[0].split(".")
    return (9 if a == "A" else int(a), int(b))
out.sort(key=key)
seen = {r[0] for r in out}
print("thieu trong danh muc:", [k for k in cap if k not in seen])
print("thua:", [k for k in seen if not k.startswith("A") and k not in cap])
for r in out:
    for f in r[3].split("; "):
        if not any(os.path.exists(os.path.join(r[2], f[:-4] + s + ".png")) for s in ("",)):
            print("khong thay", r[0], f)
with open("DanhMucHinh.csv", "w", encoding="utf-8-sig", newline="") as fh:
    w = csv.writer(fh); w.writerow(R[0]); w.writerows(out)
open("99_MaNguon_VeHinh/.v9", "w").write("V9")
print(len(moves), "doi ten;", len(out), "hinh")
