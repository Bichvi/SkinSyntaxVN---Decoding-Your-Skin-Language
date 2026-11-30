# -*- coding: utf-8 -*-
"""Dựng thư mục bàn giao hình vẽ: chia theo loại, đặt tên theo số hình, kèm danh mục CSV và README.

Chạy (từ report/khoa-luan): python _build/build_handover.py <inventory.json> <svg_figs> <scratchpad> <thư_mục_ra>
"""
import csv
import json
import os
import re
import shutil
import sys
import unicodedata

INV, SVGDIR, SCRATCH, OUT = sys.argv[1:5]
inv = json.load(open(INV, encoding="utf-8"))

CATS = {
    "01": ("01_SoDo_UseCase", "Sơ đồ use case tổng quát và phân rã"),
    "02": ("02_SoDo_Activity_QuyTrinh", "Sơ đồ activity của các quy trình nghiệp vụ và quy trình kỹ thuật"),
    "03": ("03_SoDo_Activity_UseCase", "Sơ đồ activity của 46 use case (mục 3.4.5)"),
    "04": ("04_SoDo_TuanTu", "Sơ đồ tuần tự (chương 4)"),
    "05": ("05_ThietKe_GiaoDien", "Bản thiết kế giao diện (chương 4)"),
    "06": ("06_SoDo_LyThuyet_KienTruc", "Sơ đồ lý thuyết, kiến trúc, dữ liệu, luồng AI"),
    "07": ("07_AnhChupManHinh", "Ảnh chụp màn hình hệ thống và cơ sở dữ liệu"),
    "08": ("08_BieuDo_KhaoSat", "Biểu đồ kết quả khảo sát Google Form"),
    "09": ("09_BieuDo_ThucNghiem", "Biểu đồ kết quả thực nghiệm (chương 7)"),
}
# PNG trong _build/figs -> (nhóm, tên SVG đã xuất nếu có)
FIGS_CAT = {"1.1.png": ("02", "1.1.svg"), "3.5.png": ("02", "3.5.svg"), "3.6.png": ("02", "3.6.svg"),
            "3.7.png": ("02", "3.7.svg"), "3.8.png": ("02", "3.8.svg"), "vlm.png": ("02", "vlm.svg"),
            "cicd.png": ("02", "cicd.svg"),
            "2.1.png": ("06", "2.1.svg"), "2.2.png": ("06", "2.2.svg"), "2.3.png": ("06", "2.3.svg"),
            "2.6.png": ("06", "2.6.svg"), "3.13.png": ("06", "3.13.svg"), "3.14.png": ("06", "3.14.svg"),
            "3.15.png": ("06", "3.15.svg"), "3.17.png": ("06", "3.17.svg"),
            "2.4.png": ("07", None), "2.5.png": ("07", None), "3.16.png": ("07", None)}
PIL_SCRIPTS = {"patterns.png": "patterns.py", "crew.png": "crew.py", "mvc.png": "mvc.py",
               "ragchat.png": "ragchat.py", "ragflow.png": "ragflow.py", "bff.png": "bff.py"}


def ascii_slug(t, n=60):
    t = t.replace("đ", "d").replace("Đ", "D")
    t = unicodedata.normalize("NFD", t)
    t = "".join(c for c in t if unicodedata.category(c) != "Mn")
    t = re.sub(r"[^A-Za-z0-9]+", "_", t).strip("_")
    return t[:n].rstrip("_")


def category(src, cap):
    s = src.replace("\\", "/")
    base = os.path.basename(s)
    if "/usecase/" in s or s.startswith("./usecase"):
        return "01"
    if "/activity/" in s:
        return "03"
    if "_sequence" in base:
        return "04"
    if "_ui" in base:
        return "05"
    if "ai-idol-multiagent-eval" in s or "goiy-eval" in s:
        return "09"
    if base in FIGS_CAT:
        return FIGS_CAT[base][0]
    if re.match(r"^4\.\d\.png$", base):
        return "07"
    if re.match(r"^(A\.\d+|1\.[2-6])\.png$", base):
        return "08"
    if base in PIL_SCRIPTS:
        return "06"
    return "06"


def editable(src, cat):
    """Trả về danh sách (đường dẫn nguồn, đuôi) các file sửa được đi kèm."""
    s = src.replace("\\", "/")
    base = os.path.basename(s)
    stem = os.path.splitext(s)[0]
    out = []
    if cat in ("01", "03", "04", "05"):
        for ext in (".svg", ".drawio"):
            if os.path.exists(stem + ext):
                out.append((stem + ext, ext))
    elif base in FIGS_CAT and FIGS_CAT[base][1]:
        p = os.path.join(SVGDIR, FIGS_CAT[base][1])
        if os.path.exists(p):
            out.append((p, ".svg"))
    return out


for k, (folder, _) in CATS.items():
    os.makedirs(os.path.join(OUT, folder), exist_ok=True)
rows = []
for r in inv:
    cap = r["caption"]
    m = re.match(r"^Hình\s+([0-9A-Z]+\.\d+)\s+(.*)$", cap)
    num, title = m.group(1), m.group(2)
    src = r["sources"][0]
    cat = category(src, cap)
    folder = CATS[cat][0]
    name = f"Hinh_{num}_{ascii_slug(title)}"
    dst_png = os.path.join(OUT, folder, name + os.path.splitext(src)[1].lower())
    shutil.copyfile(src, dst_png)
    edits = []
    for p, ext in editable(src, cat):
        dst = os.path.join(OUT, folder, name + ext)
        shutil.copyfile(p, dst)
        edits.append(os.path.basename(dst))
    base = os.path.basename(src)
    if edits:
        how = "Mở file " + " hoặc ".join(edits) + (" bằng draw.io (app.diagrams.net)" if any(e.endswith(".drawio") for e in edits) else " bằng Inkscape, Illustrator hoặc draw.io")
    elif cat == "07":
        how = "Ảnh chụp màn hình: chụp lại từ hệ thống rồi thay file PNG"
    elif cat == "08":
        how = "Ảnh biểu đồ xuất từ Google Form: chụp lại từ trang Câu trả lời của biểu mẫu"
    elif cat == "09":
        how = "Biểu đồ sinh bằng script phân tích thực nghiệm (xem 99_MaNguon_VeHinh/README)"
    elif base in PIL_SCRIPTS:
        how = f"Chỉ có PNG; sửa chữ trong script 99_MaNguon_VeHinh/pil/{PIL_SCRIPTS[base]} rồi chạy lại, hoặc vẽ lại trên draw.io"
    else:
        how = "Chỉ có PNG; vẽ lại nếu cần sửa"
    rows.append([num, title, folder, os.path.basename(dst_png), "; ".join(edits) or "(không có)", how])

# mã nguồn vẽ hình
code = os.path.join(OUT, "99_MaNguon_VeHinh")
os.makedirs(os.path.join(code, "pil"), exist_ok=True)
for f in ("diagram.py", "figs.py", "figs2.py", "fig_vlm.py", "fig_cicd.py", "gen_activity.py", "export_svg.py"):
    shutil.copyfile(os.path.join("_build", f), os.path.join(code, f))
for f in set(PIL_SCRIPTS.values()):
    p = os.path.join(SCRATCH, f)
    if os.path.exists(p):
        shutil.copyfile(p, os.path.join(code, "pil", f))
os.makedirs(os.path.join(code, "usecase"), exist_ok=True)
for f in os.listdir("usecase"):
    if f.endswith(".py"):
        shutil.copyfile(os.path.join("usecase", f), os.path.join(code, "usecase", f))
for p, n in (("chuan-hoa/SkinSyntaxVN_GiaoDien_Sequence.drawio", "04_SoDo_TuanTu/TongHop_TuanTu_GiaoDien_UseCaseCha.drawio"),
             ("chuan-hoa/phan-ra/SkinSyntaxVN_UseCaseCon.drawio", "04_SoDo_TuanTu/TongHop_TuanTu_GiaoDien_UseCaseCon.drawio")):
    if os.path.exists(p):
        shutil.copyfile(p, os.path.join(OUT, n))

with open(os.path.join(OUT, "DanhMucHinh.csv"), "w", encoding="utf-8-sig", newline="") as f:
    w = csv.writer(f)
    w.writerow(["Số hình", "Tên hình trong báo cáo", "Thư mục", "File ảnh (PNG)", "File sửa được", "Cách chỉnh sửa"])
    w.writerows(rows)
counts = {}
for r in rows:
    counts[r[2]] = counts.get(r[2], 0) + 1
print("tổng:", len(rows), counts)
