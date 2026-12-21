# -*- coding: utf-8 -*-
"""Cap nhat HinhVe_BanGiao theo so hinh cuoi cung trong V9:
- 03_SoDo_Activity_UseCase: dat ten lai theo so hinh moi (moi use case con mot hinh); tep cu chuyen sang 98_KhongDungTrongV9/act_cu2.
- 04_SoDo_TuanTu -> 04_SoDo_Sequence, ten tep So_do_tuan_tu -> So_do_sequence.
- DanhMucHinh.csv, README_BanGiao.md: cap nhat tuong ung."""
import csv, glob, json, os, re, shutil, sys, unicodedata
import docx
from docx.oxml.ns import qn
sys.stdout.reconfigure(encoding="utf-8")
S = r"C:\Users\GIGABYTE\AppData\Local\Temp\claude\c7c23b4401594f00\890c5bf0-4f4a-4fc3-aff5-4b7579afcad5\scratchpad"
K = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan"
H = K + r"\HinhVe_BanGiao"
nat = lambda p: [int(x) if x.isdigit() else x for x in re.split(r"(\d+)", p)]


def slug(t):
    t = t.replace("đ", "d").replace("Đ", "D")
    t = unicodedata.normalize("NFD", t)
    t = "".join(c for c in t if unicodedata.category(c) != "Mn")
    t = re.sub(r"[^A-Za-z0-9]+", "_", t).strip("_")
    return t


# ---- so hinh cuoi cung cua cac so do activity (thu tu trong chuong 3, bat dau 3.16) ----
d = docx.Document(K + r"\KLTN_BaoCao_8Chuong_V9.docx")
T = lambda e: "".join(x.text or "" for x in e.iter(qn("w:t")))
acts = []
for p in d.paragraphs:
    if p.style.name.startswith("Caption"):
        m = re.search(r"Sơ đồ activity (UC\d+(?:\.\d+)?) (.+)$", p.text)
        if m:
            acts.append((m[1], m[2].strip()))
assert len(acts) == 82, len(acts)
CON = {r["code"] for r in json.load(open(S + r"\act_con\_con.json", encoding="utf-8")) if r.get("con")}
OLD = H + r"\98_KhongDungTrongV9\act_cu2"
os.makedirs(OLD, exist_ok=True)
A03 = H + r"\03_SoDo_Activity_UseCase"
for f in os.listdir(A03):
    shutil.move(os.path.join(A03, f), os.path.join(OLD, f))
rows_act = []
for i, (code, name) in enumerate(acts):
    no = f"3.{16 + i}"
    stem = f"Hinh_{no}_So_do_activity_{code.replace('.', '_')}_{slug(name)}"
    one = S + rf"\act_con\{code}.png"
    src = [one] if os.path.exists(one) else sorted(glob.glob(S + rf"\act_con\{code}_phan*.png"), key=nat)
    assert src, code
    outs = []
    for j, f in enumerate(src, 1):
        b = stem + (f"_phan{j}" if len(src) > 1 else "")
        for ext in (".png", ".svg"):
            shutil.copy2(f[:-4] + ext, os.path.join(A03, b + ext))
        outs.append(b)
    rows_act.append([no, f"Sơ đồ activity {code} {name}", "03_SoDo_Activity_UseCase", "; ".join(o + ".png" for o in outs),
                     "; ".join(o + ".svg" for o in outs), "Mở file SVG bằng Inkscape, Illustrator hoặc draw.io; mã nguồn vẽ: 99_MaNguon_VeHinh/" + ("gen_activity_con.py" if code in CON else "gen_activity.py")])
print("activity:", len(rows_act), "hinh,", len(os.listdir(A03)), "tep")

# ---- sequence: doi ten thu muc va tep ----
SQ_OLD, SQ = H + r"\04_SoDo_TuanTu", H + r"\04_SoDo_Sequence"
if os.path.isdir(SQ_OLD):
    os.rename(SQ_OLD, SQ)
for f in os.listdir(SQ):
    if "So_do_tuan_tu" in f:
        os.rename(os.path.join(SQ, f), os.path.join(SQ, f.replace("So_do_tuan_tu", "So_do_sequence")))

# ---- DanhMucHinh.csv ----
rows = list(csv.reader(open(H + r"\DanhMucHinh.csv", encoding="utf-8-sig")))
head, body = rows[0], rows[1:]
key = lambda r: tuple(int(x) if x.isdigit() else 0 for x in re.split(r"\.", r[0])) if re.match(r"^\d+\.\d+$", r[0]) else (99, 0)
body = [r for r in body if not (re.match(r"^3\.\d+$", r[0]) and int(r[0].split(".")[1]) >= 16 and "activity" in r[1])]
for r in body:
    for i in range(len(r)):
        r[i] = r[i].replace("04_SoDo_TuanTu", "04_SoDo_Sequence").replace("So_do_tuan_tu", "So_do_sequence").replace("Sơ đồ tuần tự", "Sơ đồ sequence").replace("sơ đồ tuần tự", "sơ đồ sequence")
body += rows_act
body.sort(key=lambda r: (key(r)[0] if re.match(r"^\d+\.\d+$", r[0]) else 99, key(r)[1] if re.match(r"^\d+\.\d+$", r[0]) else 0, r[0]))
with open(H + r"\DanhMucHinh.csv", "w", encoding="utf-8-sig", newline="") as fo:
    csv.writer(fo).writerows([head] + body)
print("danh muc:", len(body), "dong")

# ---- README ----
rd = open(H + r"\README_BanGiao.md", encoding="utf-8").read()
rd = rd.replace("04_SoDo_TuanTu", "04_SoDo_Sequence").replace("Sơ đồ tuần tự", "Sơ đồ sequence").replace("sơ đồ tuần tự", "sơ đồ sequence")
rd = rd.replace("| `03_SoDo_Activity_UseCase` | 45 sơ đồ activity của từng use case (chương 3) |",
                "| `03_SoDo_Activity_UseCase` | 82 sơ đồ activity (chương 3): 27 use case thường và 55 use case con của các use case \"Quản lý\", mỗi use case con một sơ đồ riêng |")
if "gen_activity_con.py" not in rd:
    rd = rd.replace("- `gen_quytrinh.py`:", "- `gen_activity_con.py`: sinh sơ đồ activity riêng cho từng use case con (UC12.1, UC12.2...).\n- `gen_quytrinh.py`:")
open(H + r"\README_BanGiao.md", "w", encoding="utf-8").write(rd)
print("README xong")
