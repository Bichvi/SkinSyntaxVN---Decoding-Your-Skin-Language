# -*- coding: utf-8 -*-
"""Vẽ hai sơ đồ sequence cho live-syna-service (kiểu Hình 4.31, không có luồng ngoại lệ).

D: hỏi @Syna trong livestream; E: xử lý câu hỏi bên trong live-syna-service.
Bộ vẽ matplotlib riêng: lifeline có icon UML (actor, boundary, control, entity), activation bar,
khung alt/loop lồng nhau, ghi chú cuối hình.
Chạy: python gen_seq_live_syna.py <thư_mục_ra> [D E]   (xuất cả PNG và SVG)"""
import os
import re
import sys

import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
from matplotlib.patches import Circle, Polygon, Rectangle

plt.rcParams["font.family"] = "Arial"
plt.rcParams["svg.fonttype"] = "none"

BLUE = "#87CEEB"
INK = "#333333"
NOTE_BG = "#d4ecf7"
NOTE_EC = "#5a8ea8"
FS = 14.0
FSG = 12.5
FSN = 14.5
LH = 22.0
GLH = 19.0
BW = 8.0           # nửa bề rộng activation bar
DPI = 100


class Seq:
    def __init__(self, lifelines, spacing, left=110, right=130):
        self.ll = lifelines            # [(tên, loại, dòng phụ hoặc None)]
        self.sp = spacing
        self.xs = [left + spacing * i for i in range(len(lifelines))]
        self.W = self.xs[-1] + right
        self.fig = plt.figure(figsize=(self.W / DPI, 60), dpi=DPI)
        self.ax = self.fig.add_axes([0, 0, 1, 1])
        self.ax.set_xlim(0, self.W)
        self.ax.axis("off")
        self.rend = self.fig.canvas.get_renderer()
        self.cur = 222.0
        self.groups = {}
        self.inv = {i: [] for i in range(len(lifelines))}
        self.frames = []               # ngăn xếp khung đang mở
        self.full = set()
        self.last_y = 0

    # ---------------------------------------------------------------- tiện ích
    def idx(self, name):
        for i, l in enumerate(self.ll):
            if l[0] == name:
                return i
        raise KeyError(name)

    def tw(self, s, fs):
        t = self.ax.text(0, 0, s, fontsize=fs)
        w = t.get_window_extent(self.rend).width
        t.remove()
        return w

    def wrap(self, s, maxpx, fs):
        words, lines, cur = s.split(" "), [], ""
        for w in words:
            trial = (cur + " " + w).strip()
            if self.tw(trial, fs) <= maxpx or not cur:
                cur = trial
            else:
                lines.append(cur)
                cur = w
        lines.append(cur)
        return lines

    def autowrap(self, text, limit):
        out = []
        for line in text.split("\n"):
            if self.tw(line, FS) <= limit:
                out.append(line)
                continue
            if "(" in line:
                i0 = line.index("(")
                a, b = line[:i0].rstrip(), line[i0:]
                if self.tw(a, FS) <= limit and self.tw(b, FS) <= limit:
                    out += [a, b]
                    continue
                rows, cur = [], ""
                for t in re.split(r"(?<=, )", line):
                    if cur and self.tw((cur + t).rstrip(), FS) > limit:
                        rows.append(cur.rstrip())
                        cur = t
                    else:
                        cur += t
                rows.append(cur.rstrip())
                if all(self.tw(r, FS) <= limit for r in rows):
                    out += rows
                    continue
            line = re.sub(r"^(\S+) ", "\\1\u00a0", line)
            toks = []
            for t in re.split(r"(?<=[ ])", line):
                if self.tw(t.rstrip(), FS) > limit:
                    toks += [u for u in re.split(r"(?=\()", t) if u]
                else:
                    toks.append(t)
            cur = ""
            for t in toks:
                if not cur or self.tw((cur + t).rstrip(), FS) <= limit:
                    cur += t
                else:
                    out.append(cur.rstrip())
                    cur = t
            out.append(cur.rstrip())
        return "\n".join(out)

    def _text(self, x, y, s, ha="center", va="top", fs=FS, bbox=True, weight="normal", z=6):
        kw = dict(bbox=dict(fc="white", ec="none", pad=1.2)) if bbox else {}
        return self.ax.text(x, y, s, ha=ha, va=va, fontsize=fs, linespacing=1.22, zorder=z, weight=weight, **kw)

    def _head(self, x, y, s):
        self.ax.fill([x, x - 11, x - 11], [y, y - 4.5, y + 4.5], color="black", zorder=7, lw=0)

    # ---------------------------------------------------------------- thông điệp
    def _arrow(self, x0, x1, y, dashed):
        d = 1 if x1 > x0 else -1
        ls = (0, (6, 4)) if dashed else "-"
        self.ax.plot([x0, x1 - d * 10], [y, y], color="black", lw=1.1, ls=ls, zorder=4, solid_capstyle="butt")
        self.ax.fill([x1, x1 - d * 12, x1 - d * 12], [y, y - 4.6, y + 4.6], color="black", zorder=7, lw=0)

    def msg(self, a, b, text, ret=False):
        ia, ib = self.idx(a), self.idx(b)
        d = 1 if ib > ia else -1
        span = abs(self.xs[ib] - self.xs[ia]) - 2 * BW
        text = self.autowrap(text, span - 16)
        lines = text.split("\n")
        th = len(lines) * LH
        y0 = self.cur + 6
        ya = y0 + th + 10
        xa, xb = self.xs[ia] + d * BW, self.xs[ib] - d * BW
        tx = (xa + xb) / 2
        if abs(ib - ia) > 1:       # nếu nhãn lọt khoảng đầu tiên thì đặt ở đó, không thì giữa đoạn
            first = abs(self.xs[ia + d] - self.xs[ia]) - 2 * BW - 12
            if max(self.tw(l, FS) for l in text.split("\n")) <= first:
                tx = (self.xs[ia] + self.xs[ia + d]) / 2
        self._text(tx, y0, text, ha="center")
        self._arrow(xa, xb, ya, ret)
        self.inv[ia].append(ya)
        self.inv[ib].append(ya)
        self.cur = ya + 26
        self.last_y = ya

    def self_msg(self, a, text):
        i = self.idx(a)
        right = self.frames[-1]["xr"] if self.frames else self.W - 30
        text = self.autowrap(text, right - self.xs[i] - BW - 20)
        lines = text.split("\n")
        th = len(lines) * LH
        y0 = self.cur + 6
        x = self.xs[i]
        self._text(x + BW + 8, y0, text, ha="left", bbox=True)
        ya = y0 + th + 8
        xr = x + BW + 62
        self.ax.plot([x + BW, xr, xr, x + BW + 10], [ya, ya, ya + 26, ya + 26], color="black", lw=1.1,
                     zorder=4, solid_capstyle="butt")
        self.ax.fill([x + BW, x + BW + 12, x + BW + 12], [ya + 26, ya + 26 - 4.6, ya + 26 + 4.6],
                     color="black", zorder=7, lw=0)
        self.inv[i] += [ya, ya + 26]
        self.cur = ya + 26 + 30
        self.last_y = ya + 26

    # ---------------------------------------------------------------- khung
    def _guard(self, f, guard, first=False):
        # vùng chữ guard: từ xl + 10 đến f["gx"] (do người gọi truyền vào qua guard_w)
        lines = self.wrap(guard, f["gw"], FSG) if "gw" in f else [guard]
        y = f["op_start"] + (34 if first else 8)
        self.ax.text(f["xl"] + 10, y, "\n".join(lines), ha="left", va="top", fontsize=FSG,
                     linespacing=1.25, zorder=6)
        f["gh"] = (34 if first else 8) + len(lines) * GLH + 10

    def operand(self, guard):
        f = self.frames[-1]
        self.cur = max(self.cur, f["op_start"] + f["gh"]) + 4
        f["ops"].append(self.cur)
        f["op_start"] = self.cur
        self._guard(f, guard)
        self.cur += 10

    def end(self):
        f = self.frames.pop()
        self.cur = max(self.cur, f["op_start"] + f["gh"]) + 8
        bot = self.cur
        xl, xr, top = f["xl"], f["xr"], f["top"]
        self.ax.add_patch(Rectangle((xl, top), xr - xl, bot - top, fill=False, ec=INK, lw=1.3, zorder=3))
        for y in f["ops"]:
            self.ax.plot([xl, xr], [y, y], color=INK, lw=1.0, ls=(0, (6, 4)), zorder=3)
        self.ax.add_patch(Polygon([(xl, top), (xl + 64, top), (xl + 64, top + 15), (xl + 53, top + 26), (xl, top + 26)],
                                  closed=True, fc="white", ec=INK, lw=1.3, zorder=5))
        self.ax.text(xl + 9, top + 13, f["kind"], ha="left", va="center", fontsize=FSG + 1, weight="bold", zorder=6)
        self.cur = bot + 18

    def begin_frame(self, kind, xl, xr, guard, gw):
        top = self.cur + 6
        f = dict(kind=kind, xl=xl, xr=xr, top=top, ops=[], op_start=top, gh=0, gw=gw)
        self.frames.append(f)
        self._guard(f, guard, first=True)
        self.cur = top + 12

    # ---------------------------------------------------------------- icon, lifeline, ghi chú
    def _icon(self, x, kind, name, sub):
        fc = dict(fc=BLUE, ec=INK, lw=1.6, zorder=5)
        k = dict(color=INK, lw=1.6, zorder=5, solid_capstyle="round")
        T = 14.0
        if kind == "actor":
            self.ax.add_patch(Circle((x, T + 15), 15, **fc))
            self.ax.plot([x, x], [T + 30, T + 66], **k)
            self.ax.plot([x - 27, x + 27], [T + 42, T + 42], **k)
            self.ax.plot([x - 21, x, x + 21], [T + 94, T + 66, T + 94], **k)
        elif kind == "boundary":
            cy = T + 47
            self.ax.add_patch(Circle((x + 14, cy), 38, **fc))
            self.ax.plot([x - 44, x - 44], [cy - 28, cy + 28], **k)
            self.ax.plot([x - 44, x - 24], [cy, cy], **k)
        elif kind == "control":
            cy = T + 51
            self.ax.add_patch(Circle((x, cy), 38, **fc))
            self.ax.plot([x + 8, x - 7, x + 8], [cy - 50, cy - 38, cy - 26], color=INK, lw=2.4, zorder=6,
                         solid_capstyle="round", solid_joinstyle="round")
        else:  # entity
            cy = T + 44
            self.ax.add_patch(Circle((x, cy), 38, **fc))
            self.ax.plot([x - 48, x + 48], [cy + 38, cy + 38], color=INK, lw=1.6, zorder=5)
        t = name if not sub else name + "\n" + sub
        self.ax.text(x, T + 112, t, ha="center", va="top", fontsize=FSN, linespacing=1.2, zorder=6)

    def finish(self, note_text, paths):
        # ghi chú
        mx = 40
        nw = self.W - 2 * mx
        lines = []
        for para in note_text.split("\n"):
            lines += self.wrap(para, nw - 40, FS)
        nh = len(lines) * 21 + 26
        ny0 = self.cur + 30
        H = ny0 + nh + 30
        x0, x1, y0, y1 = mx, self.W - mx, ny0, ny0 + nh
        self.ax.add_patch(Polygon([(x0, y0), (x1 - 24, y0), (x1, y0 + 24), (x1, y1), (x0, y1)], closed=True,
                                  fc=NOTE_BG, ec=NOTE_EC, lw=1.2, zorder=3))
        self.ax.add_patch(Polygon([(x1 - 24, y0), (x1 - 24, y0 + 24), (x1, y0 + 24)], closed=True,
                                  fc="white", ec=NOTE_EC, lw=1.2, zorder=4))
        self.ax.text(x0 + 16, y0 + 13, "\n".join(lines), ha="left", va="top", fontsize=FS, linespacing=1.4, zorder=5)
        # lifeline + icon
        ll_top = 204
        ll_bot = ny0 - 14
        for i, (name, kind, sub) in enumerate(self.ll):
            x = self.xs[i]
            self.ax.plot([x, x], [ll_top, ll_bot], color=INK, lw=1.0, ls=(0, (6, 5)), zorder=1)
            self._icon(x, kind, name, sub)
            ys = sorted(self.inv[i])
            if not ys:
                continue
            spans = []
            if name in self.groups:
                pos = 0
                for n in self.groups[name]:
                    g = ys[pos:pos + n]
                    spans.append((g[0] - 4, g[-1] + 4) if n > 1 else (g[0] - 14, g[0] + 14))
                    pos += n
            elif kind == "entity":
                for k in range(0, len(ys) - 1, 2):
                    spans.append((ys[k] - 4, ys[k + 1] + 4))
            else:
                end = self.last_y if name in self.full else ys[-1]
                spans.append((ys[0] - 4, end + 4))
            for a, b in spans:
                self.ax.add_patch(Rectangle((x - BW, a), 2 * BW, b - a, fc=BLUE, ec=INK, lw=1.2, zorder=2))
        self.ax.set_ylim(H, 0)
        self.fig.set_size_inches(self.W / DPI, H / DPI)
        for p in paths:
            self.fig.savefig(p, dpi=DPI, facecolor="white")
        plt.close(self.fig)


# ---------------------------------------------------------------------------- D
def fig_d():
    L = [("Khách hàng", "actor", None), ("GD_PhongLivestream", "boundary", None),
         ("LiveController", "control", None), ("LiveSynaResponder", "control", None),
         ("LiveSynaAiClient", "control", None), ("live-syna-service", "control", None),
         ("eChatLive", "entity", None)]
    s = Seq(L, 290)
    X = {n[0]: s.xs[i] for i, n in enumerate(L)}
    s.full = {"Khách hàng", "GD_PhongLivestream"}
    s.msg("Khách hàng", "GD_PhongLivestream", "1. Nhập bình luận có @Syna\nvà nhấn Gửi (*)")
    s.msg("GD_PhongLivestream", "LiveController", "1.1: apiLiveChat(roomId, message)")
    s.msg("LiveController", "eChatLive", "1.1.1: luuBinhLuan(aiState = pending)")
    s.msg("eChatLive", "LiveController", "1.1.2: traVeKetQua(maBinhLuan)", ret=True)
    s.msg("LiveController", "GD_PhongLivestream", "1.2: traVe(aiStatus = pending)", ret=True)
    s.msg("GD_PhongLivestream", "LiveController", "2. apiLiveSyna(maBinhLuan)")
    s.msg("LiveController", "eChatLive", "2.1: claimSyna(maBinhLuan)")
    s.msg("eChatLive", "LiveController", "2.2: traVeCauHoi(cauHoi)", ret=True)
    fx0 = X["GD_PhongLivestream"] + 30
    s.begin_frame("alt", fx0, X["eChatLive"] + 80, "[Khách hàng muốn mua sản phẩm đang bán trong phiên]",
                  gw=X["LiveController"] - 16 - fx0 - 12)
    s.self_msg("LiveController", "2.3: taoDonMuaNhanh(maSP, soLuong) (**)")
    s.operand("[Ngược lại]")
    s.msg("LiveController", "LiveSynaResponder", "2.4: respond(cauHoi, sanPhamTrongPhien)")
    ix0 = X["LiveController"] + 34
    gw = X["LiveSynaResponder"] - 18 - ix0 - 12
    s.begin_frame("alt", ix0, X["live-syna-service"] + 70, "[Câu hỏi về giá, tồn kho, ưu đãi trong phiên]", gw=gw)
    s.self_msg("LiveSynaResponder", "2.4.1: traLoiTheoLuat(cauHoi)")
    s.operand("[Sản phẩm được hỏi không có trong phiên]")
    s.self_msg("LiveSynaResponder", "2.4.2: goiYHoiChatbotSyna(sanPham)")
    s.operand("[Câu hỏi tư vấn sản phẩm trong phiên]")
    s.msg("LiveSynaResponder", "LiveSynaAiClient", "2.4.3: answer(cauHoi, sanPham)")
    s.msg("LiveSynaAiClient", "live-syna-service", "2.4.3.1: POST /api/live/syna/answer")
    s.msg("live-syna-service", "LiveSynaAiClient", "2.4.3.2: traVe(answer, productIds)", ret=True)
    s.msg("LiveSynaAiClient", "LiveSynaResponder", "2.4.3.3: traVe(answer)", ret=True)
    s.self_msg("LiveSynaResponder", "2.4.4: kiemTraCauTraLoi(answer)")
    s.end()
    s.msg("LiveSynaResponder", "LiveController", "2.5: traVe(cauTraLoi)", ret=True)
    s.end()
    s.msg("LiveController", "eChatLive", "3. luuTraLoiSyna(cauTraLoi)")
    s.msg("eChatLive", "LiveController", "3.1: traVeKetQua(ketQua)", ret=True)
    s.msg("LiveController", "GD_PhongLivestream", "4. hienThiTraLoiSyna(synaChat)", ret=True)
    note = ("(*) Bình luận bắt đầu bằng @Syna, ví dụ: @Syna sản phẩm này có hợp da dầu không?\n"
            "(**) Syna tạo sẵn đơn với giá live, khách bấm Xác nhận đặt hàng và nhập OTP gửi qua email.")
    return s, note


# ---------------------------------------------------------------------------- E
def fig_e():
    L = [("LiveSynaAiClient", "control", None), ("routes", "boundary", None),
         ("LiveSynaService", "control", None), ("prompt", "control", None),
         ("llm (LLM gateway)", "control", None), ("LLM provider", "actor", "(Groq, Gemini)")]
    s = Seq(L, 345)
    X = {n[0]: s.xs[i] for i, n in enumerate(L)}
    s.msg("LiveSynaAiClient", "routes", "1. POST /api/live/syna/answer\n(question, products) (*)")
    s.self_msg("routes", "1.1: _is_authorized()")
    s.self_msg("routes", "1.2: validate_request(payload)")
    s.msg("routes", "LiveSynaService", "1.3: answer(question, products)")
    s.msg("LiveSynaService", "prompt", "1.3.1: build_prompt(question, products)")
    s.msg("prompt", "LiveSynaService", "1.3.2: traVe(prompt)", ret=True)
    s.msg("LiveSynaService", "llm (LLM gateway)", "1.3.3: available()")
    s.msg("llm (LLM gateway)", "LiveSynaService", "1.3.4: traVe(danhSachClient)", ret=True)
    lx0 = X["routes"] + 30
    s.begin_frame("loop", lx0, X["LLM provider"] + 90, "[lần lượt từng client, còn thời gian trong budget 12\u00a0s]",
                  gw=X["LiveSynaService"] - 16 - lx0 - 12)
    s.msg("LiveSynaService", "llm (LLM gateway)", "1.3.5: complete(client, prompt)")
    s.msg("llm (LLM gateway)", "LLM provider", "1.3.5.1: invoke(HumanMessage)")
    s.msg("LLM provider", "llm (LLM gateway)", "1.3.5.2: traVe(noiDung)", ret=True)
    s.msg("llm (LLM gateway)", "LiveSynaService", "1.3.6: traVe(text)", ret=True)
    ax0 = lx0 + 16
    s.begin_frame("alt", ax0, X["llm (LLM gateway)"] + 70, "[Provider báo 429 hoặc hết quota]",
                  gw=X["LiveSynaService"] - 16 - ax0 - 12)
    s.msg("LiveSynaService", "llm (LLM gateway)", "1.3.7: mark_cooldown(client)")
    s.operand("[Có văn bản trả lời]")
    s.self_msg("LiveSynaService", "1.3.8: parse_output(text)")
    s.end()
    s.end()
    s.groups["llm (LLM gateway)"] = [2, 4, 1]
    s.msg("LiveSynaService", "routes", "1.4: traVe(ok, answer, productIds, tookMs)", ret=True)
    s.msg("routes", "LiveSynaAiClient", "1.5: traVe(JSON 200)", ret=True)
    note = ("(*) products: tối đa 15 sản phẩm của phiên live, mỗi sản phẩm gồm mã, tên, thương hiệu, loại, "
            "loại da, giá, giá live, tồn kho, thành phần, mô tả, cách dùng, xuất xứ.\n"
            "Client thứ tự: Groq gpt-oss-120b, gpt-oss-20b theo từng khóa, rồi Gemini gemini-2.5-flash, "
            "gemini-flash-lite-latest.")
    return s, note


FIGS = {
    "D": (fig_d, "LiveSyna_D_So_do_sequence_hoi_Syna_trong_livestream"),
    "E": (fig_e, "LiveSyna_E_So_do_sequence_xu_ly_cau_hoi_trong_live_syna_service"),
}


def main():
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    for k in sys.argv[2:] or list(FIGS):
        fn, base = FIGS[k]
        s, note = fn()
        s.finish(note, [os.path.join(out, base + ".png"), os.path.join(out, base + ".svg")])
        print("ok", base)


if __name__ == "__main__":
    main()
