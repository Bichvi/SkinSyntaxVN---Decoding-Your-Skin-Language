# -*- coding: utf-8 -*-
"""Vẽ ba hình kiến trúc cho live-syna-service (luồng hỏi @Syna trong livestream).

A: kiến trúc phân tầng (cùng khung với Hình 4.12a), B: kiến trúc bên trong live-syna-service,
C: sơ đồ triển khai (cùng kiểu Hình 4.85).
Chạy: python gen_kientruc_live_syna.py <thư_mục_ra> [A B C]"""
import os
import sys

from matplotlib.patches import Circle, FancyBboxPatch, Polygon, Rectangle

from diagram import Diagram, FS

# Nền trắng, viền xám đậm; truyền tường minh để không phụ thuộc ACT/DEC/NOTE trong diagram.py.
WHITE = ("#FFFFFF", "#333333")


def badge(d, x, y, n):
    d.ax.add_patch(Circle((x, y), 0.19, fc="black", ec="black", zorder=6))
    d.ax.text(x, y - 0.01, str(n), ha="center", va="center", fontsize=FS - 1, color="white", weight="bold", zorder=7)


def dot(d, x, y):
    d.ax.add_patch(Circle((x, y), 0.07, fc="black", ec="black", zorder=5))


def note(d, x, y, text, ha="left", va="bottom"):
    d.ax.text(x, y, text, fontsize=FS - 1, ha=ha, va=va, linespacing=1.15,
              bbox=dict(fc="white", ec="none", pad=0.6), zorder=5)


def lanes(d, names, widths, top, bottom=0.2, head=0.55, left=0.2):
    xs, x0 = [], left
    for name, w in zip(names, widths):
        d.ax.add_patch(Rectangle((x0, bottom), w, top - bottom, fill=False, ec="#333333", lw=0.9))
        d.ax.add_patch(Rectangle((x0, top - head), w, head, fc="#f5f5f5", ec="#333333", lw=0.9))
        d.ax.text(x0 + w / 2, top - head / 2, name, ha="center", va="center", fontsize=FS + 0.5, weight="bold")
        xs.append(x0 + w / 2)
        x0 += w
    return xs

NAMES = {
    "A": "LiveSyna_A_Kien_truc_phan_tang_hoi_Syna_trong_livestream.png",
    "B": "LiveSyna_B_Kien_truc_ben_trong_live_syna_service.png",
    "C": "LiveSyna_C_So_do_trien_khai_live_syna_service.png",
}


LS = 0.235


def tbox(d, key, x, y, text, w, h, dashed=False):
    """Ô chữ nhật; mỗi dòng đặt riêng với bước dòng đều nhau, căn giữa theo chiều dọc."""
    d.box(key, x, y, "", w=w, h=h, style=WHITE)
    lines = text.split("\n")
    n = len(lines)
    for i, ln in enumerate(lines):
        d.ax.text(x, y + ((n - 1) / 2 - i) * LS - 0.08, ln, ha="center", va="baseline", fontsize=FS, zorder=4)


def umlnote(d, x, y, text, w, h, fc="white"):
    """Ghi chú UML: hình chữ nhật gập góc trên phải."""
    f = 0.28
    x0, x1, y0, y1 = x - w / 2, x + w / 2, y - h / 2, y + h / 2
    d.ax.add_patch(Polygon([(x0, y0), (x1, y0), (x1, y1 - f), (x1 - f, y1), (x0, y1)], closed=True,
                           fc=fc, ec="#333333", lw=1, zorder=3))
    d.ax.add_patch(Polygon([(x1 - f, y1), (x1 - f, y1 - f), (x1, y1 - f)], closed=True, fc="#e6e6e6",
                           ec="#333333", lw=1, zorder=4))
    lines = text.split("\n")
    n = len(lines)
    for i, ln in enumerate(lines):
        d.ax.text(x, y + ((n - 1) / 2 - i) * LS - 0.08, ln, ha="center", va="baseline", fontsize=FS, zorder=5)


# ---------------------------------------------------------------- A
def fig_a():
    d = Diagram(18.9, 16.8)
    names = ["Frontend (trang live)", "Backend PHP (BFF)", "Live Syna Service (Flask)", "LLM provider", "Data layer"]
    FE, PHP, SYL, LLL, DBL = lanes(d, names, [2.9, 4.2, 4.0, 3.3, 3.9], top=16.6, bottom=0.2)
    SY, LL, DB = 9.4, 13.3, 16.65
    FEx = 1.4
    tbox(d, "f1", FEx, 15.0, "Customer gửi\nbình luận có @Syna", 1.95, 1.0)
    tbox(d, "f2", 1.5, 0.75, "Khung chat live hiển thị\ncâu trả lời SYNA", 2.4, 0.9)
    tbox(d, "p1", PHP, 15.0, "LiveController.apiLiveChat\nsession, rate limit 5 tin / 20 s\nlưu chat, ai_state = pending", 3.1, 1.3)
    tbox(d, "p2", PHP, 12.9, "LiveController.apiLiveSyna\nclaim câu hỏi, LiveSyna.run:\nhàng đợi Syna theo phòng", 3.1, 1.3)
    tbox(d, "p3", PHP, 10.6, "LiveBuyIntent, LiveSynaResponder\nphân loại câu hỏi", 3.1, 1.0)
    tbox(d, "p4", PHP, 8.4, "LiveSynaAiClient\nPOST JSON, X-Internal-Token\ntối đa 15 sản phẩm", 3.1, 1.3)
    tbox(d, "p5", PHP, 3.1, "LiveSynaGuard\nkiểm giá, thương hiệu,\nnội dung y khoa", 3.1, 1.3)
    tbox(d, "p6", PHP, 1.2, "Lưu tin SYNA, markAnswered\ntrả syna_chat", 3.1, 1.0)
    tbox(d, "s1", SY, 8.4, "routes: xác thực token,\nvalidate question, products", 3.0, 1.0)
    tbox(d, "s2", SY, 6.7, "LiveSynaService\nbuild_prompt, deadline 12 s", 3.0, 1.0)
    tbox(d, "s3", SY, 4.85, "LLM gateway (llm.py)\nLlmPool bỏ client đang cooldown\ncomplete()", 3.0, 1.3)
    tbox(d, "s4", SY, 3.1, "parse_output\nJSON answer, product_ids", 3.0, 0.8)
    tbox(d, "l1", LL, 5.6, "Groq\ngpt-oss-120b, gpt-oss-20b", 2.5, 1.0)
    tbox(d, "l2", LL, 4.0, "Google Gemini\ngemini-2.5-flash,\ngemini-flash-lite-latest", 2.5, 1.2)
    d.db("d1", DB, 13.6, "MongoDB\nlive chat, sản phẩm", w=2.4, h=2.0, style=WHITE)
    d.db("d2", DB, 10.4, "Redis\nhàng đợi Syna,\ncache câu trả lời 600 s", w=2.4, h=2.4, style=WHITE)
    PR, PL = PHP + 1.55, PHP - 1.55
    DL = DB - 1.2
    SL, SR = SY - 1.5, SY + 1.5
    LLe = LL - 1.25

    # 1
    d.line([(FEx + 0.975, 15.0), (PL, 15.0)])
    badge(d, 3.1, 15.42, 1)
    note(d, 2.78, 14.93, "trả về\nai_status\n= pending", va="top")
    d.line([(PR, 15.0), (DB, 15.0), (DB, 14.6)])
    note(d, 7.4, 15.07, "insert chat pending")
    # 2
    d.line([(FEx, 14.5), (FEx, 12.9), (PL, 12.9)])
    badge(d, FEx + 0.38, 13.7, 2)
    note(d, FEx + 0.2, 13.0, "api_live_syna\n(message_id)")
    d.line([(PR, 13.3), (DL, 13.3)])
    note(d, 7.4, 13.37, "claim, đọc sản phẩm trong phiên")
    d.line([(PR, 12.5), (DL - 0.25, 12.5), (DL - 0.25, 11.25), (DL, 11.25)])
    note(d, 7.4, 12.43, "xếp hàng", va="top")
    # 3
    d.line([(PHP, 12.25), (PHP, 11.1)])
    badge(d, PHP - 0.38, 11.68, 3)
    d.line([(PL, 10.3), (2.85, 10.3), (2.85, 1.55), (PL, 1.55)], dashed=True)
    note(d, 2.7, 6.0, "câu dữ kiện, câu mua,\nsản phẩm ngoài phiên:\ntrả lời theo luật", ha="right", va="center")
    # 4
    d.line([(PR, 10.3), (DL, 10.3)], dashed=True)
    note(d, 7.4, 10.22, "GET cache (hit: trả ngay)", va="top")
    d.line([(PHP, 10.1), (PHP, 9.05)])
    badge(d, PHP - 0.38, 9.6, 4)
    note(d, PHP + 0.18, 9.6, "câu tư vấn", va="center")
    d.line([(PR, 8.4), (SL, 8.4)])
    note(d, (PR + SL) / 2, 8.47, "HTTP :5004", ha="center")
    # 5
    d.line([(SY, 7.9), (SY, 7.2)])
    badge(d, SY + 0.38, 7.55, 5)
    d.line([(SY, 6.2), (SY, 5.5)])
    d.line([(SR, 5.3), (LLe, 5.3)])
    d.line([(SR, 4.4), (LLe, 4.4)], dashed=True)
    note(d, SR + 0.08, 4.3, "fallback\nkhi lỗi, 429", va="top")
    # 6
    d.line([(SY, 4.2), (SY, 3.5)])
    badge(d, SY + 0.38, 3.85, 6)
    d.line([(SL, 3.1), (PR, 3.1)])
    note(d, (PR + SL) / 2, 3.18, "{answer,\nproduct_ids}", ha="center")
    d.line([(PR - 0.55, 2.45), (PR - 0.55, 2.1), (DL - 0.55, 2.1), (DL - 0.55, 9.9), (DL, 9.9)])
    note(d, 7.4, 2.17, "SET cache")
    # 7
    d.line([(PHP, 2.45), (PHP, 1.7)])
    badge(d, PHP - 0.38, 2.07, 7)
    d.line([(PR, 1.2), (DB + 1.5, 1.2), (DB + 1.5, 13.6), (DB + 1.2, 13.6)])
    note(d, 7.4, 1.27, "lưu tin SYNA")
    d.line([(PL, 0.85), (2.7, 0.85)])
    badge(d, 3.22, 1.22, 7)
    note(d, 3.18, 0.78, "syna_chat", ha="center", va="top")
    note(d, 1.5, 1.4, "publishData qua LiveKit:\nngười xem khác tải lại chat", ha="center")
    return d


# ---------------------------------------------------------------- B
def fig_b():
    d = Diagram(19.4, 16.9)
    G = "#333333"

    def band(name, y0, y1):
        d.ax.add_patch(Rectangle((0.2, y0), 12.3, y1 - y0, fill=False, ec=G, lw=0.9))
        d.ax.add_patch(Rectangle((0.2, y0), 2.3, y1 - y0, fc="#f5f5f5", ec=G, lw=0.9))
        d.ax.text(1.35, (y0 + y1) / 2, name, ha="center", va="center", fontsize=FS + 0.5, weight="bold")

    band("Presentation layer", 11.5, 14.5)
    band("Application layer", 8.5, 11.5)
    band("Domain layer", 6.0, 8.5)
    band("Infrastructure layer", 3.2, 6.0)
    CX0, CX1, CTOP, CBOT = 13.3, 19.0, 14.5, 7.7
    d.ax.add_patch(Rectangle((CX0, CBOT), CX1 - CX0, CTOP - CBOT, fill=False, ec=G, lw=0.9))
    d.ax.add_patch(Rectangle((CX0, CTOP - 0.55), CX1 - CX0, 0.55, fc="#f5f5f5", ec=G, lw=0.9))
    CC = (CX0 + CX1) / 2
    d.ax.text(CC, CTOP - 0.275, "Composition root", ha="center", va="center", fontsize=FS + 0.5, weight="bold")

    tbox(d, "caller", 5.5, 16.0, "Backend PHP: LiveSynaAiClient", 3.8, 0.8)
    tbox(d, "routes", 5.5, 13.0, "routes.py (Flask Blueprint)\nPOST /api/live/syna/answer, GET /health\n"
         "_is_authorized(): hmac.compare_digest\nvalidate_request(): câu hỏi ≤ 500 ký tự, 1 đến 15 sản phẩm", 5.6, 1.7)
    tbox(d, "errors", 10.6, 13.45, "errors.py\nValidationError(field)", 2.6, 0.8)
    tbox(d, "service", 6.4, 10.0, "service.py: LiveSynaService\nanswer(question, products)\n"
         "deadline theo budget 12 s, thử lần lượt từng client\nparse_output(): JSON answer, product_ids", 5.0, 1.7)
    tbox(d, "prompt", 5.2, 7.25, "prompt.py\nbuild_prompt(question, products)\n8 luật trả lời, chỉ dùng dữ liệu sản phẩm trong phiên", 5.2, 1.3)
    tbox(d, "llm", 6.8, 4.6, "llm.py: LLM gateway\nbuild_clients(): Groq trước, Gemini sau\n"
         "LlmPool: cooldown 300 s khi 429, quota\ncomplete(), is_rate_limited()", 4.6, 1.7)
    tbox(d, "cfg", CC, 12.3, "config.py: Settings.from_env()\n4 biến LIVE_SYNA_*: SERVICE_TOKEN, GROQ_API_KEY,\n"
         "GOOGLE_API_KEYS, LLM_BUDGET_S", 5.4, 1.4)
    tbox(d, "app", CC, 9.0, "app.py: create_app()\nghép Settings, LlmPool,\nLiveSynaService, Blueprint", 5.4, 1.4)
    tbox(d, "groq", 5.0, 1.5, "Groq API\n(OpenAI-compatible)", 3.0, 0.9)
    tbox(d, "gem", 8.2, 1.5, "Google Gemini API", 2.8, 0.9)

    d.line([(4.2, 15.6), (4.2, 13.85)])
    note(d, 4.05, 15.05, "POST /api/live/syna/answer\nX-Internal-Token, JSON", ha="right", va="center")
    d.line([(6.9, 13.85), (6.9, 15.6)], dashed=True)
    note(d, 7.05, 15.05, "{ok, answer, product_ids, took_ms}", va="center")
    d.line([(8.3, 13.45), (9.3, 13.45)])
    note(d, 8.8, 13.52, "raise", ha="center")
    d.line([(5.5, 12.15), (5.5, 10.85)])
    note(d, 5.65, 11.17, "app.extensions", va="center")
    d.line([(5.0, 9.15), (5.0, 7.9)])
    d.line([(8.4, 9.15), (8.4, 5.45)])
    d.line([(5.0, 3.75), (5.0, 1.95)])
    note(d, 5.15, 2.85, "HTTPS", va="center")
    d.line([(8.2, 3.75), (8.2, 1.95)])
    note(d, 8.35, 2.85, "HTTPS", va="center")
    TX = 12.9
    d.line([(CC, 11.6), (CC, 9.7)])
    d.line([(CX0 + 0.15, 9.0), (TX, 9.0), (TX, 10.0), (8.9, 10.0)], dashed=True)
    d.line([(TX, 10.0), (TX, 12.5), (8.3, 12.5)], dashed=True)
    d.line([(TX, 9.0), (TX, 4.6), (9.1, 4.6)], dashed=True)
    dot(d, TX, 9.0)
    dot(d, TX, 10.0)
    note(d, 10.9, 10.1, "«create»", ha="center")
    d.ax.text(0.4, 0.45, "Mũi tên liền: phụ thuộc lúc chạy. Mũi tên đứt: khởi tạo, trả kết quả.",
              fontsize=FS - 0.5, ha="left", va="center")
    return d


# ---------------------------------------------------------------- C
def cnote(d, x, y, text, ha="left", va="bottom"):
    d.ax.text(x, y, text, fontsize=FS - 1, ha=ha, va=va, linespacing=1.15,
              bbox=dict(fc="#fafafa", ec="none", pad=0.6), zorder=5)


def fig_c():
    d = Diagram(18.2, 11.4)
    note = cnote
    x0, y0, x1, y1, dx = 2.3, 0.8, 13.4, 10.4, 0.5
    d.ax.add_patch(Polygon([(x0, y1), (x0 + dx, y1 + dx), (x1 + dx, y1 + dx), (x1, y1)], closed=True,
                           fc="#ececec", ec="#333333", lw=1))
    d.ax.add_patch(Polygon([(x1, y0), (x1 + dx, y0 + dx), (x1 + dx, y1 + dx), (x1, y1)], closed=True,
                           fc="#e0e0e0", ec="#333333", lw=1))
    d.ax.add_patch(Rectangle((x0, y0), x1 - x0, y1 - y0, fc="#fafafa", ec="#333333", lw=1))
    d.ax.text(x0 + 0.2, y1 - 0.35, "«device» Máy chủ Docker Compose (docker-compose.yml)", fontsize=FS + 0.5,
              weight="bold", ha="left", va="center")
    d.ax.add_patch(FancyBboxPatch((2.65, 1.15), 10.4, 8.35, boxstyle="round,pad=0,rounding_size=0.3", fc="none",
                                  ec="#333333", lw=1, ls=(0, (5, 3))))
    d.ax.text(2.85, 9.2, "mạng skinsyntax-net", fontsize=FS, ha="left", va="center", style="italic")

    PX, PY = 4.8, 3.9
    tbox(d, "ai", PX, 6.4, "«container»\nai-service\n(chatbot Syna)", 3.2, 1.2)
    tbox(d, "live", 10.5, 6.5, "«container»\nlive-syna-service\n(skinsyntax-live-syna)\ngunicorn: 2 workers x 8 threads, cổng 5004", 4.2, 1.9)
    tbox(d, "php", PX, PY, "«container»\nphp-backend\n(skinsyntax-php)", 3.2, 1.2)
    tbox(d, "rd", PX, 1.95, "«container»\nredis", 3.2, 0.8)
    umlnote(d, 10.5, 8.55, "chỉ nhận 4 biến LIVE_SYNA_*\npublish 127.0.0.1:5004, user livesyna", 4.0, 0.95)
    tbox(d, "ng", 16.3, 3.7, "MongoDB Atlas", 3.0, 0.75)
    tbox(d, "gq", 16.3, 7.1, "Groq API", 3.0, 0.75)
    tbox(d, "gm", 16.3, 5.9, "Google Gemini API", 3.0, 0.75)

    d.actor("u", 0.85, 3.8, "Người dùng")
    d.line([(1.25, PY), (PX - 1.6, PY)])
    note(d, 1.33, PY + 0.08, "HTTPS\n(Caddy,\nNginx)")

    d.line([(PX, PY + 0.6), (PX, 5.8)])
    note(d, PX + 0.15, 5.0, "chatbot", va="center")
    d.line([(PX, PY - 0.6), (PX, 2.35)])
    note(d, PX + 0.15, 2.95, "hàng đợi, cache", va="center")
    d.line([(PX + 1.6, 4.1), (9.2, 4.1), (9.2, 5.55)])
    note(d, 7.6, 4.2, "HTTP :5004\nX-Internal-Token", ha="center")
    d.ax.text(7.45, 6.4, "không có\nkết nối với\nlive-syna-service", fontsize=FS - 1, ha="center", va="center",
              linespacing=1.2, style="italic", zorder=5)
    d.ax.plot([10.5, 10.5], [8.075, 7.45], color="black", lw=0.9, ls=(0, (4, 3)))
    d.line([(PX + 1.6, 3.7), (14.8, 3.7)], dashed=True)
    d.line([(12.6, 7.1), (14.8, 7.1)], dashed=True)
    d.line([(12.6, 5.9), (14.8, 5.9)], dashed=True)
    note(d, 14.35, 7.17, "HTTPS", ha="center")
    note(d, 14.35, 5.97, "HTTPS", ha="center")
    return d


FIGS = {"A": fig_a, "B": fig_b, "C": fig_c}


def main():
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    which = sys.argv[2:] or list(FIGS)
    for k in which:
        FIGS[k]().save(os.path.join(out, NAMES[k]))
        print("ok", NAMES[k])


if __name__ == "__main__":
    main()
