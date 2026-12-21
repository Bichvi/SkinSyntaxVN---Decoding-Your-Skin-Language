# -*- coding: utf-8 -*-
"""Ve bieu do khao sat trai nghiem, muc do hai long va loi ich su dung SkinSyntaxVN.

Doc truc tiep file CSV xuat tu Google Forms (Cau tra loi > Tai xuong .csv)
hoac file da doi ten cot theo ma (nhom, tuoi, loai_da, tan_suat, B1..B15, C1..C3, D1..D3).

Dung:
    python ve_bieu_do_khao_sat.py --make-sample                 # tao mau_du_lieu_mo_phong.csv
    python ve_bieu_do_khao_sat.py --csv <file> --out <dir> [--sample]
"""
import argparse
import csv
import os
import re
import sys

import numpy as np
import pandas as pd
import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt
import seaborn as sns
from matplotlib import font_manager

HERE = os.path.dirname(os.path.abspath(__file__))
SAMPLE_CSV = os.path.join(HERE, "mau_du_lieu_mo_phong.csv")
WATERMARK = "DỮ LIỆU MÔ PHỎNG - CHƯA DÙNG CHO BÁO CÁO"
NA_TEXT = "Chưa trải nghiệm"

PROFILE = {"A1": "nhom", "A2": "tuoi", "A3": "loai_da", "A4": "tan_suat"}
AGREE = [f"B{i}" for i in range(1, 16)]      # thang dong y
BENEFIT = AGREE[:13]                           # loi ich tung chuc nang
VALUE = ["B14", "B15"]                         # gia tri tong the
SAT = ["C1", "C2", "C3"]                       # thang hai long
OPEN = ["D1", "D2", "D3"]
SCORED = AGREE + SAT
LABELS = {
    "B1": "Search", "B2": "Bộ lọc", "B3": "Form khảo sát da",
    "B4": "Gợi ý theo hồ sơ da", "B5": "Lý do gợi ý", "B6": "Chatbot: câu trả lời hữu ích",
    "B7": "Chatbot: tự tra cứu", "B8": "Cảnh báo xung đột thành phần",
    "B9": "Đọc thành phần từ ảnh", "B10": "Video nhân vật ảo Syna", "B11": "Livestream",
    "B12": "Đăng ký và OTP", "B13": "Đặt hàng",
    "B14": "Giúp chọn mỹ phẩm dễ hơn", "B15": "Sẵn sàng tiếp tục sử dụng",
    "C1": "Giao diện tổng thể", "C2": "Tốc độ phản hồi chatbot", "C3": "Hài lòng tổng thể",
}
GROUP_ORDER = ["Sinh viên", "Nhân viên văn phòng", "Khác"]
AGREE_NAMES = {1: "1 - Rất không đồng ý", 2: "2 - Không đồng ý", 3: "3 - Trung lập",
               4: "4 - Đồng ý", 5: "5 - Rất đồng ý"}
SAT_NAMES = {1: "1 - Rất không hài lòng", 2: "2 - Không hài lòng", 3: "3 - Bình thường",
             4: "4 - Hài lòng", 5: "5 - Rất hài lòng"}
LIKERT_COLORS = ["#c0504d", "#e5a07a", "#e3dfd0", "#9cbf9a", "#4f8a5b"]
MUTED = sns.color_palette("muted")


# ---------------------------------------------------------------- doc du lieu
def code_of(col):
    """Ten cot Google Forms -> ma. Vd 'B. Muc do ... [B3. Form ...]' -> 'B3'."""
    c = col.strip()
    m = re.search(r"\[\s*([BC]\d{1,2})\.", c)          # hang trong luoi
    if m:
        return m.group(1)
    m = re.match(r"([AD]\d)\.", c)                       # cau hoi rieng
    if m:
        return PROFILE.get(m.group(1), m.group(1))
    return c


def to_score(v):
    if pd.isna(v):
        return np.nan
    m = re.match(r"\s*([1-5])\b", str(v))
    return float(m.group(1)) if m else np.nan          # "Chua trai nghiem" -> NaN


def load(path):
    df = pd.read_csv(path, encoding="utf-8-sig")
    df.columns = [code_of(c) for c in df.columns]
    need = list(PROFILE.values()) + SCORED
    missing = [c for c in need if c not in df.columns]
    if missing:
        sys.exit(f"Thieu cot: {missing}. Kiem tra file xuat tu Google Forms co du cau A1-A4, B1-B15, C1-C3.")
    for c in SCORED:
        df[c] = df[c].map(to_score)
    df["nhom"] = df["nhom"].astype("string").str.strip()
    return df


# ---------------------------------------------------------------- mau mo phong
def make_sample(path=SAMPLE_CSV, n=30, seed=2026):
    rng = np.random.default_rng(seed)
    nhom = rng.choice(GROUP_ORDER, n, p=[0.6, 0.3, 0.1])
    tuoi = rng.choice(["18-22", "23-30", "Trên 30"], n, p=[0.55, 0.35, 0.10])
    da = rng.choice(["Da dầu", "Da khô", "Da hỗn hợp", "Da nhạy cảm", "Da thường", "Chưa xác định"], n,
                    p=[0.22, 0.13, 0.28, 0.14, 0.13, 0.10])
    tf = rng.choice(["Hằng tháng", "Vài tháng một lần", "Hiếm khi"], n, p=[0.3, 0.5, 0.2])
    mu = {k: 4.0 for k in SCORED}
    mu.update({"B4": 4.1, "B5": 4.2, "B6": 3.9, "B7": 3.8, "B8": 4.3, "B9": 3.7,
               "B10": 3.8, "B11": 3.6, "B12": 3.9, "C2": 3.5, "C1": 4.3})
    na_p = {"B8": 0.25, "B9": 0.35, "B10": 0.20, "B11": 0.45}   # chuc nang co the chua dung
    d1 = ["Cảnh báo xung đột thành phần khi cho retinol và AHA vào giỏ", "Gợi ý theo hồ sơ da", "",
          "Chatbot giải thích thành phần nhanh", "Lý do gợi ý giúp yên tâm hơn"]
    d2 = ["Chatbot đôi khi trả lời chậm", "", "Chưa tìm thấy livestream đang phát", "Đọc ảnh nhãn mờ chưa chính xác"]
    d3 = ["Thêm so sánh sản phẩm", "", "Tăng tốc chatbot", "Thêm nhiều sản phẩm hơn"]
    header = ["A1. Nhóm đối tượng của bạn?", "A2. Độ tuổi của bạn?", "A3. Loại da của bạn?",
              "A4. Tần suất bạn mua mỹ phẩm online?"]
    header += [f"B. Mức độ đồng ý [{k}. {LABELS[k]}]" for k in AGREE]
    header += [f"C. Mức độ hài lòng [{k}. {LABELS[k]}]" for k in SAT]
    header += ["D1. Chức năng hỗ trợ nhiều nhất", "D2. Khó khăn", "D3. Mong muốn cải thiện"]
    rows = []
    for i in range(n):
        base = rng.normal(0, 0.5)
        row = [nhom[i], tuoi[i], da[i], tf[i]]
        for k in SCORED:
            if rng.random() < na_p.get(k, 0.0):
                row.append(NA_TEXT)
                continue
            s = int(np.clip(round(rng.normal(mu[k] + base, 0.7)), 1, 5))
            row.append((SAT_NAMES if k in SAT else AGREE_NAMES)[s])
        row += [rng.choice(d1), rng.choice(d2), rng.choice(d3)]
        rows.append(row)
    with open(path, "w", encoding="utf-8-sig", newline="") as f:
        w = csv.writer(f)
        w.writerow(header)
        w.writerows(rows)
    print(f"Da tao {path} ({n} dong, du lieu MO PHONG, dinh dang giong file Google Forms)")


# ---------------------------------------------------------------- style
def setup_style():
    avail = {f.name for f in font_manager.fontManager.ttflist}
    fam = "Times New Roman" if "Times New Roman" in avail else "DejaVu Serif"
    sns.set_theme(style="whitegrid", palette="muted")
    plt.rcParams.update({
        "font.family": fam, "font.size": 12, "axes.titlesize": 16, "axes.labelsize": 14,
        "xtick.labelsize": 12, "ytick.labelsize": 12, "legend.fontsize": 12,
        "figure.facecolor": "white", "axes.facecolor": "white", "savefig.facecolor": "white",
        "axes.unicode_minus": False,
    })
    return fam


def finish(fig, path, sample):
    if sample:
        fig.canvas.draw()
        bb = fig.get_tightbbox(fig.canvas.get_renderer()).transformed(
            fig.dpi_scale_trans + fig.transFigure.inverted())
        fig.text(bb.x1, bb.y0 - 0.012, WATERMARK, ha="right", va="top", fontsize=9,
                 color="#8c8c8c", alpha=0.9)
    fig.savefig(path, dpi=300, bbox_inches="tight", pad_inches=0.2)
    plt.close(fig)
    print("  da ve", path)


def label_n(c, stats):
    return f"{LABELS[c]} (n={int(stats.loc[c, 'n'])})"


# ---------------------------------------------------------------- figures
def fig_doi_tuong(df, out, sample):
    vc = df["nhom"].dropna().value_counts()
    vc = vc.reindex([g for g in GROUP_ORDER if g in vc.index] +
                    [g for g in vc.index if g not in GROUP_ORDER])
    total = vc.sum()
    fig, ax = plt.subplots(figsize=(7, 6))
    ax.pie(vc.values, colors=MUTED[:len(vc)], startangle=90, counterclock=False,
           autopct=lambda p: f"{p:.1f}%\n({int(round(p * total / 100))})",
           pctdistance=0.68, textprops={"fontsize": 13, "color": "black"},
           wedgeprops={"edgecolor": "white", "linewidth": 2})
    ax.legend(vc.index, loc="upper center", bbox_to_anchor=(0.5, -0.02), ncol=len(vc),
              frameon=False, fontsize=12)
    ax.set_aspect("equal")
    finish(fig, os.path.join(out, "fig1_co_cau_doi_tuong.png"), sample)


def fig_diem_tb(stats, out, sample):
    """Diem dong y trung binh cua 15 nhan dinh (B1-B15), chi tinh nguoi da trai nghiem."""
    st = stats.loc[AGREE].sort_values("mean")
    fig, ax = plt.subplots(figsize=(10, 7.5))
    colors = [MUTED[1] if c in VALUE else MUTED[0] for c in st.index]
    ax.barh([label_n(c, stats) for c in st.index], st["mean"], xerr=st["ci95"], color=colors,
            error_kw={"ecolor": "#333333", "capsize": 4, "elinewidth": 1.3}, height=0.65)
    for i, (m, ci) in enumerate(zip(st["mean"], st["ci95"])):
        ax.text(min(m + (0 if np.isnan(ci) else ci) + 0.04, 4.97), i, f"{m:.2f}",
                va="center", ha="left", fontsize=12)
    ax.set_xlim(1, 5)
    ax.set_xlabel("Điểm đồng ý trung bình (thang 1 đến 5)")
    ax.grid(axis="y", visible=False)
    finish(fig, os.path.join(out, "fig2_diem_dong_y_trung_binh.png"), sample)


def fig_phan_bo(df, stats, out, sample):
    """Phan bo muc dong y cho cac chuc nang B1-B13 (khong tinh 'Chua trai nghiem')."""
    dist = pd.DataFrame({c: df[c].dropna().value_counts(normalize=True).reindex(range(1, 6), fill_value=0) * 100
                         for c in BENEFIT}).T
    dist = dist.loc[dist[[4, 5]].sum(axis=1).sort_values().index]
    fig, ax = plt.subplots(figsize=(11, 7.5))
    left = np.zeros(len(dist))
    ylabels = [label_n(c, stats) for c in dist.index]
    for k, col in zip(range(1, 6), LIKERT_COLORS):
        v = dist[k].values
        ax.barh(ylabels, v, left=left, color=col, edgecolor="white", label=AGREE_NAMES[k], height=0.7)
        for i, (x0, w) in enumerate(zip(left, v)):
            if w >= 6:
                ax.text(x0 + w / 2, i, f"{w:.0f}%", ha="center", va="center", fontsize=11,
                        color="white" if k in (1, 5) else "black")
        left += v
    ax.set_xlim(0, 100)
    ax.set_xlabel("Tỷ lệ trên số người đã trải nghiệm chức năng (%)")
    ax.grid(axis="y", visible=False)
    ax.legend(loc="upper center", bbox_to_anchor=(0.5, -0.12), ncol=3, frameon=False)
    finish(fig, os.path.join(out, "fig3_phan_bo_muc_dong_y.png"), sample)


def fig_tong_the(df, out, sample):
    vc = df["C3"].dropna().astype(int).value_counts().reindex(range(1, 6), fill_value=0)
    vc = vc[vc > 0]
    total = vc.sum()
    fig, ax = plt.subplots(figsize=(7.5, 6.2))
    ax.pie(vc.values, colors=[LIKERT_COLORS[k - 1] for k in vc.index], startangle=90, counterclock=False,
           autopct=lambda p: f"{p:.1f}%\n({int(round(p * total / 100))})", pctdistance=0.78,
           textprops={"fontsize": 12}, wedgeprops={"width": 0.5, "edgecolor": "white", "linewidth": 2})
    ax.legend([SAT_NAMES[k] for k in vc.index], loc="upper center",
              bbox_to_anchor=(0.5, -0.02), ncol=2, frameon=False, fontsize=12)
    ax.set_aspect("equal")
    finish(fig, os.path.join(out, "fig4_hai_long_tong_the.png"), sample)


def fig_nhom(df, out, sample):
    cols = SAT + VALUE
    d = df.melt(id_vars="nhom", value_vars=cols, var_name="tc", value_name="diem").dropna()
    d["Tiêu chí"] = d["tc"].map(LABELS)
    hue_order = [g for g in GROUP_ORDER if g in d["nhom"].unique()] + \
                [g for g in d["nhom"].unique() if g not in GROUP_ORDER]
    fig, ax = plt.subplots(figsize=(11, 6.5))
    sns.barplot(data=d, x="Tiêu chí", y="diem", hue="nhom", order=[LABELS[c] for c in cols],
                hue_order=hue_order, errorbar=None, palette=MUTED[:len(hue_order)], ax=ax)
    ax.set_ylim(1, 5)
    ax.set_ylabel("Điểm trung bình (thang 1 đến 5)")
    ax.set_xlabel("")
    plt.setp(ax.get_xticklabels(), rotation=20, ha="right", rotation_mode="anchor")
    ax.grid(axis="x", visible=False)
    ax.legend(title="Nhóm đối tượng", loc="upper center", bbox_to_anchor=(0.5, 1.12),
              ncol=len(hue_order), frameon=False, title_fontsize=12)
    finish(fig, os.path.join(out, "fig5_so_sanh_nhom.png"), sample)


# ---------------------------------------------------------------- stats
def compute_stats(df):
    rows = []
    for c in SCORED:
        s = df[c].dropna()
        n = len(s)
        std = s.std(ddof=1) if n > 1 else np.nan
        rows.append({"ma": c, "tieu_chi": LABELS[c], "thang": "hài lòng" if c in SAT else "đồng ý",
                     "n": n, "chua_trai_nghiem": len(df) - n,
                     "mean": s.mean() if n else np.nan, "std": std,
                     "ci95": 1.96 * std / np.sqrt(n) if n > 1 else np.nan,
                     "ty_le_muc_4_5_pct": (s >= 4).mean() * 100 if n else np.nan})
    return pd.DataFrame(rows).set_index("ma")


def write_stats(df, stats, out):
    path = os.path.join(out, "thong_ke.csv")
    num = ("mean", "std", "ci95", "ty_le_muc_4_5_pct")
    with open(path, "w", encoding="utf-8-sig", newline="") as f:
        w = csv.writer(f)
        w.writerow(["ma", "tieu_chi", "thang", "n", "chua_trai_nghiem", *num])
        for ma, r in stats.iterrows():
            w.writerow([ma, r["tieu_chi"], r["thang"], int(r["n"]), int(r["chua_trai_nghiem"])] +
                       [("" if pd.isna(r[k]) else f"{r[k]:.2f}") for k in num])
        w.writerow([])
        w.writerow(["tong_so_phan_hoi", len(df)])
        for g, cnt in df["nhom"].value_counts().items():
            w.writerow([f"nhom: {g}", int(cnt), f"{cnt / len(df) * 100:.1f}%"])
    print(open(path, encoding="utf-8-sig").read())
    print("  da ghi", path)
    for c in OPEN:
        if c in df.columns:
            ans = df[c].dropna().astype(str).str.strip()
            ans = ans[ans != ""]
            if len(ans):
                p = os.path.join(out, f"tra_loi_mo_{c}.txt")
                with open(p, "w", encoding="utf-8") as f:
                    f.write("\n".join(f"- {a}" for a in ans))
                print("  da ghi", p)


# ---------------------------------------------------------------- main
def main():
    try:
        sys.stdout.reconfigure(encoding="utf-8")
    except Exception:
        pass
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawTextHelpFormatter)
    ap.add_argument("--csv")
    ap.add_argument("--out")
    ap.add_argument("--sample", action="store_true", help="danh dau du lieu mo phong (watermark)")
    ap.add_argument("--make-sample", action="store_true", help="tao mau_du_lieu_mo_phong.csv")
    a = ap.parse_args()

    if a.make_sample:
        make_sample()
        if not a.csv:
            return
    if not a.csv or not a.out:
        ap.error("can --csv va --out")

    df = load(a.csv)
    if len(df) == 0:
        sys.exit("File khong co dong du lieu.")
    sample = a.sample or os.path.basename(a.csv) == os.path.basename(SAMPLE_CSV)
    os.makedirs(a.out, exist_ok=True)
    fam = setup_style()
    print(f"Font: {fam} | N = {len(df)} | che do mo phong: {sample}")
    stats = compute_stats(df)
    write_stats(df, stats, a.out)
    fig_doi_tuong(df, a.out, sample)
    fig_diem_tb(stats, a.out, sample)
    fig_phan_bo(df, stats, a.out, sample)
    fig_tong_the(df, a.out, sample)
    fig_nhom(df, a.out, sample)


if __name__ == "__main__":
    main()
