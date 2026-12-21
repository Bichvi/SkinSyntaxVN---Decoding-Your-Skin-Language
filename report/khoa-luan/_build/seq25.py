"""Hai sequence rieng: UC25 hoi dap va dat hang qua chatbot; hinh kien truc 4.83."""
import sys
S = r"C:\Users\GIGABYTE\AppData\Local\Temp\claude\c7c23b4401594f00\890c5bf0-4f4a-4fc3-aff5-4b7579afcad5\scratchpad"
import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
from matplotlib.patches import Ellipse, Rectangle, FancyArrowPatch
import textwrap
plt.rcParams["font.family"] = "Arial"
BLUE, INK = "#87CEEB", "#222222"


def seq(out, parts, msgs, boxes, fs=9.2, dx=2.35):
    gap = 0.62
    H = 2.2 + gap * len(msgs) + 0.5
    W = dx * len(parts) + 0.3
    fig, ax = plt.subplots(figsize=(W, H))
    ax.set_xlim(0, W); ax.set_ylim(0, H); ax.axis("off")
    X = [dx / 2 + 0.15 + dx * i for i in range(len(parts))]
    top = H - 0.55
    for x, (kind, name) in zip(X, parts):
        if kind == "A":
            ax.add_patch(Ellipse((x, top + 0.25), .22, .22, fc=BLUE, ec=INK))
            for a, b in (((x, top + .14), (x, top - .12)), ((x - .18, top + .06), (x + .18, top + .06)), ((x, top - .12), (x - .16, top - .34)), ((x, top - .12), (x + .16, top - .34))):
                ax.plot(*zip(a, b), color=INK, lw=1.1)
        elif kind == "S":
            ax.add_patch(Rectangle((x - .5, top - .25), 1, .5, fc=BLUE, ec=INK))
            ax.text(x, top, "«service»", ha="center", va="center", fontsize=8, style="italic")
        else:
            ax.add_patch(Ellipse((x, top), .46, .5, fc=BLUE, ec=INK))
            if kind == "B":
                ax.plot([x - .5, x - .5], [top - .25, top + .25], color=INK); ax.plot([x - .5, x - .23], [top, top], color=INK)
            if kind == "C":
                ax.plot([x + .12, x - .02, x + .12], [top + .34, top + .25, top + .16], color=INK)
            if kind == "E":
                ax.plot([x - .35, x + .35], [top - .25, top - .25], color=INK)
        ax.text(x, top - .5, name, ha="center", va="top", fontsize=fs + .6)
        ax.plot([x, x], [top - 1.0, .1], color="#777", lw=.8, ls=(0, (5, 4)))
    y = top - 1.25
    ys = []
    for m in msgs:
        ys.append(y)
        a, b, label, dash = m
        if a == b:
            ax.plot([X[a] + .06, X[a] + .5, X[a] + .5], [y, y, y - .16], color=INK, lw=1)
            ax.add_patch(FancyArrowPatch((X[a] + .5, y - .16), (X[a] + .06, y - .16), arrowstyle="-|>", mutation_scale=9, color=INK, lw=1, shrinkA=0, shrinkB=0))
            ax.text(X[a] + .56, y - .08, "\n".join(textwrap.wrap(label, 34)), fontsize=fs, va="center", ha="left", bbox=dict(fc="white", ec="none", pad=.5), zorder=4)
        else:
            s = 1 if X[b] > X[a] else -1
            ax.add_patch(FancyArrowPatch((X[a] + .06 * s, y), (X[b] - .06 * s, y), arrowstyle="-|>", mutation_scale=9, color=INK, lw=1, ls="--" if dash else "-", shrinkA=0, shrinkB=0))
            n = max(26, int(abs(X[b] - X[a]) * 13))
            ax.text((X[a] + X[b]) / 2, y + .04, "\n".join(textwrap.wrap(label, n)), fontsize=fs, ha="center", va="bottom", bbox=dict(fc="white", ec="none", pad=.4), zorder=4, linespacing=1.0)
        y -= gap
    for i, (k, n) in enumerate(parts):
        idx = [j for j, m in enumerate(msgs) if i in m[:2]]
        if idx:
            ax.add_patch(Rectangle((X[i] - .055, ys[idx[-1]] - .2), .11, ys[idx[0]] - ys[idx[-1]] + .3, fc=BLUE, ec=INK, lw=.8, zorder=2))
    for a, b, lab in boxes:
        y1, y2 = ys[a] + .42, ys[b] - .28
        ax.add_patch(Rectangle((.08, y2), W - .16, y1 - y2, fc="none", ec="#555", lw=.9))
        ax.text(.14, y1 - .04, lab, fontsize=8.6, va="top", ha="left", weight="bold", bbox=dict(fc="#eee", ec="#555", lw=.6, pad=1.6), zorder=6)
    fig.savefig(out + ".png", dpi=170, bbox_inches="tight", facecolor="white", pad_inches=.05)
    fig.savefig(out + ".svg", bbox_inches="tight", facecolor="white", pad_inches=.05)
    plt.close(fig)


P = [("A", "Khách vãng lai"), ("B", "GD_UC25"), ("C", "ctrlHoiThoaiAI"), ("S", "Nhà cung cấp LLM"), ("E", "eTriThuc\n(ChromaDB, Neo4j)"), ("E", "eHoiThoaiAI")]
seq(S + "/seq8/UC25_sequence", P, [
    (0, 1, "1. Nhập câu hỏi hoặc yêu cầu và nhấn gửi", 0),
    (1, 2, "1.1: guiTinNhanAI(noiDung)", 0),
    (2, 2, "2. kiemTraVaPhanLoaiYDinh(noiDung)", 0),
    (2, 3, "2.1: phanLoaiYDinh(noiDung)", 0),
    (3, 2, "2.2: traVeDanhSachYDinh(yDinh)", 1),
    (2, 2, "3. xuLyYeuCauAI(yDinh, noiDung)", 0),
    (2, 4, "3.1: truyXuatDuLieu(yDinh, cauHoi)", 0),
    (4, 2, "3.2: traVeDuLieu(sanPham, kienThuc)", 1),
    (2, 3, "3.3: sinhCauTraLoi(cauHoi, duLieu)", 0),
    (3, 2, "3.4: traVeTungDoan(traLoi)", 1),
    (2, 1, "4. hienThiTraLoiTungDoan(traLoi)", 0),
    (0, 1, "5. Chọn thẻ sản phẩm hoặc gửi câu hỏi tiếp theo", 0),
    (1, 2, "5.1: xuLyTuongTacHoiThoai(thaoTac)", 0),
    (2, 2, "6. capNhatLichSuHoiThoai(duLieu)", 0),
    (2, 5, "6.1: luuHoiThoai(tinNhan, traLoi)", 0),
    (5, 2, "6.2: traVeKetQua(ketQua)", 1)], [], dx=3.0)

Q = [("A", "Khách hàng"), ("B", "Khung chat"), ("C", "Agent LangGraph"), ("C", "PHP Backend"), ("S", "Dịch vụ email"), ("E", "Đơn nháp"), ("E", "Đơn hàng,\ntồn kho")]
seq(S + "/seq8/dathang_chat", Q, [
    (0, 1, "1. Yêu cầu mua sản phẩm", 0),
    (1, 2, "1.1: gửi tin nhắn", 0),
    (2, 2, "2. Phân loại ý định BUY", 0),
    (2, 3, "2.1: lập bản nháp (sản phẩm, người nhận)", 0),
    (3, 6, "2.2: lấy giá và tồn kho hiện tại", 0),
    (3, 5, "2.3: lưu bản nháp, hạn 10 phút", 0),
    (2, 2, "3. Kiểm tra xung đột hoạt chất", 0),
    (2, 1, "3.1: hiển thị thẻ đơn nháp và cảnh báo", 0),
    (0, 1, "4. Bấm lấy mã OTP", 0),
    (1, 3, "4.1: yêu cầu OTP cho bản nháp", 0),
    (3, 4, "4.2: gửi mã 6 số, hạn 5 phút", 0),
    (0, 1, "5. Nhập OTP và bấm xác nhận", 0),
    (1, 3, "5.1: xác nhận bản nháp kèm OTP", 0),
    (3, 3, "6. Kiểm tra OTP, chủ bản nháp, hạn dùng", 0),
    (3, 6, "6.1: đối chiếu lại giá và tồn kho", 0),
    (3, 5, "7. đánh dấu bản nháp đã dùng", 0),
    (3, 6, "7.1: tạo đơn, trừ tồn kho", 0),
    (3, 1, "7.2: hiển thị mã đơn", 0),
    (3, 5, "8. thay bằng bản nháp mới", 0),
    (3, 1, "8.1: yêu cầu khách xem lại và xác nhận", 0)],
    [(15, 17, "alt  [giá, tồn kho và voucher không đổi]"), (18, 19, "[ngược lại]")], dx=2.2)

# ---- 4.83 ----
sys.path.insert(0, r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan\_build")
fig, ax = plt.subplots(figsize=(14, 9.6)); ax.set_xlim(0, 14); ax.set_ylim(0, 9.6); ax.axis("off")


def box(x, y, w, h, t, fc="#7BCFF5", ec="#2b5f80", fs=12):
    ax.add_patch(Rectangle((x, y), w, h, fc=fc, ec=ec, lw=1.4)); ax.text(x + w / 2, y + h / 2, t, ha="center", va="center", fontsize=fs)


def zone(x, y, w, h, t):
    ax.add_patch(Rectangle((x, y), w, h, fc="none", ec="#555", lw=1.1, ls="--")); ax.text(x + .12, y + h - .1, t, fontsize=12, weight="bold", va="top")


def arr(pts, style="-|>", ls="-"):
    ax.plot(*zip(*pts[:-1], pts[-1]), color="k", lw=1.3, ls=ls) if len(pts) > 2 else None
    ax.add_patch(FancyArrowPatch(pts[-2], pts[-1], arrowstyle=style, mutation_scale=13, color="k", lw=1.3, ls=ls, shrinkA=0, shrinkB=0))


zone(.1, 2.3, 2.1, 7.2, "Người dùng"); zone(2.4, 2.3, 1.9, 7.2, "Cổng vào"); zone(4.6, 2.3, 5.3, 7.2, "Tầng ứng dụng"); zone(10.3, 2.3, 3.6, 7.2, "Tầng dữ liệu")
box(.25, 5.6, 1.8, 1, "Trình duyệt\n(khách, nhân viên,\nquản trị)", fs=11)
box(2.55, 6.7, 1.6, .8, "Caddy\n(HTTPS)"); box(2.55, 4.9, 1.6, .8, "Nginx")
box(5.6, 8.1, 3.3, .8, "PHP Backend (MVC, BFF)")
box(5.6, 6.65, 3.3, .9, "AI Service: chatbot LangGraph,\nSearch Service, Home Service", fs=11)
box(5.6, 5.5, 3.3, .7, "Search worker, Catalog worker", fs=11)
box(5.6, 4.1, 3.3, .9, "Dịch vụ Syna - KOC ảo\n+ Celery worker, beat", fs=11)
box(5.6, 2.75, 3.3, .8, "Agent kịch bản (CrewAI)", fs=11)
for y, t in ((7.9, "MongoDB Atlas"), (6.5, "Neo4j"), (5.1, "ChromaDB"), (3.7, "Redis")):
    ax.add_patch(Ellipse((12.1, y), 2.3, .34, fc="#D5E8D4", ec="#82b366")); ax.add_patch(Rectangle((10.95, y), 2.3, .62, fc="#D5E8D4", ec="none"))
    ax.plot([10.95, 10.95], [y, y + .62], color="#82b366"); ax.plot([13.25, 13.25], [y, y + .62], color="#82b366")
    ax.add_patch(Ellipse((12.1, y + .62), 2.3, .34, fc="#D5E8D4", ec="#82b366")); ax.text(12.1, y + .22, t, ha="center", va="center", fontsize=12)
    arr([(9.5, y + .3), (10.95, y + .3)], "<|-|>")
arr([(2.05, 6.1), (2.3, 6.1), (2.3, 7.1), (2.55, 7.1)]); arr([(3.35, 6.7), (3.35, 5.7)])
arr([(4.15, 5.3), (4.45, 5.3), (4.45, 8.65), (5.6, 8.65)])
ax.text(2.28, 7.55, "HTTPS", fontsize=10, ha="center")
arr([(7.25, 8.1), (7.25, 7.55)]); ax.text(7.35, 7.83, "HTTP nội bộ +\nX-Internal-Token", fontsize=9, va="center")
arr([(5.6, 8.3), (5.0, 8.3), (5.0, 4.55), (5.6, 4.55)]); arr([(7.25, 4.1), (7.25, 3.55)])
for y in (8.5, 7.1, 5.85, 4.55, 3.15):
    ax.plot([8.9, 9.5], [y, y], color="k", lw=1.3)
ax.plot([9.5, 9.5], [3.15, 8.5], color="k", lw=1.3)
zone(4.6, .1, 9.3, 1.9, "Dịch vụ bên ngoài")
for i, t in enumerate(("Nhà cung cấp LLM", "Dịch vụ email", "Cổng đối soát SePay", "Cloudflare R2")):
    box(4.8 + 2.3 * i, .4, 2.1, .8, t, "#F8CECC", "#b85450", 11)
arr([(7.25, 2.3), (7.25, 2.0)], "-|>", "--"); ax.text(7.35, 2.15, "gọi API ngoài", fontsize=10, style="italic", va="center")
fig.savefig(S + "/v8/4.83.png", dpi=170, bbox_inches="tight", facecolor="white", pad_inches=.05); fig.savefig(S + "/v8/4.83.svg", bbox_inches="tight")
