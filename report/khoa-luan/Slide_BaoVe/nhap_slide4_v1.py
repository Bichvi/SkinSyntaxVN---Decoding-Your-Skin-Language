# -*- coding: utf-8 -*-
"""Bản nháp slide 04 (Công nghệ) nền tối, giữ bố cục cũ và bổ sung phần còn thiếu:
VLM quét nhãn, RAG, Hybrid search (RRF), rerank, streaming, Tavily, Redis Streams,
Turnstile, SMTP OTP, gợi ý TF-IDF/Hybrid, RTMP, Cloudflare R2, và dải Hạ tầng · CI/CD (GitHub Actions, GHCR, AWS EC2 qua SSM).
Nguồn đối chiếu: ai-service-flask/label_service/config.py (VLM), chatbot_service/hybrid_search.py, retrieval.py,
.github/workflows/ci.yml, production-release.yml.
Chạy: python nhap_slide4_v1.py -> Nhap_slide4_v1.pptx"""
import os

from pptx import Presentation
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.text import MSO_ANCHOR, PP_ALIGN
from pptx.util import Inches

import build_slide as B

OUT = os.path.join(B.HERE, "Nhap_slide4_v1.pptx")
MASCOT = os.path.join(B.MASCOT, "syna_greeting.png")

BLUE, ORANGE, AI, KOC, DATA, CHIP = "2B6CB0", "B5502B", "1F7A6E", "A9761F", "4E3A8C", "7A62B8"
YEL, AI_BD, KOC_BD = "F2D28A", "F2D28A", "F2C46A"
ARR_G, ARR_O, ARR_P, ARR_B = "7FD9A8", "F2C46A", "B9A2F0", "7DB6F0"
C, L = PP_ALIGN.CENTER, PP_ALIGN.LEFT
MID = MSO_ANCHOR.MIDDLE


def chrome(sl, page):
    sl.background.fill.solid()
    sl.background.fill.fore_color.rgb = B.rgb(B.DK1)
    bg = B.box(sl, 0, 0, 13.333, 7.5, fill=B.DK1, line=None)
    bg.fill.gradient()
    bg.fill.gradient_angle = 35
    bg.fill.gradient_stops[0].color.rgb = B.rgb(B.DK1)
    bg.fill.gradient_stops[1].color.rgb = B.rgb(B.DK2)
    B.box(sl, 0, 0, 0.12, 7.5, fill=B.GOLD, line=None)
    B.txt(sl, 0.6, 0.42, 10.0, 0.65, "Công nghệ", size=28, color=B.WHITE, bold=True)
    B.txt(sl, 12.2, 6.95, 0.55, 0.3, "%02d" % page, size=12, color=B.GOLD, bold=True, align=PP_ALIGN.RIGHT,
          anchor=MID)


def icon(sl, x, y, glyph, color, d=0.46):
    B.box(sl, x, y, d, d, fill=B.WHITE, line=None, shape=MSO_SHAPE.OVAL)
    B.txt(sl, x, y, d, d, glyph, size=15, color=color, bold=True, align=C, anchor=MID)


def bullets(sl, x, y, w, items, size=11, gap=0.27, color=B.WHITE):
    """items: str hoặc (thuật ngữ in đậm, phần còn lại)."""
    for i, it in enumerate(items):
        runs = [("•  ", {})]
        if isinstance(it, tuple):
            runs += [(it[0], {"bold": True, "color": YEL}), (it[1], {})]
        else:
            runs.append((it, {}))
        B.txt(sl, x, y + i * gap, w, gap, [runs], size=size, color=color, anchor=MID)


def web_box(sl, x, y, w, h, fill, glyph, title, items):
    B.box(sl, x, y, w, h, fill=fill, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.06)
    icon(sl, x + 0.18, y + 0.18, glyph, fill)
    B.txt(sl, x + 0.18, y + 0.78, w - 0.3, 0.3, title, size=12.5, color=B.WHITE, bold=True)
    bullets(sl, x + 0.18, y + 1.16, w - 0.3, items, size=10.5, gap=0.29)


def ai_box(sl, x, y, w, h, fill, line, title, cols, colw, badge=True, gap=0.27, top=0.62):
    B.box(sl, x, y, w, h, fill=fill, line=line, lw=1.5, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.06)
    B.txt(sl, x + 0.85, y + 0.1, w - 2.6, 0.42, title, size=16, color=YEL, bold=True, anchor=MID)
    if badge:
        bd = B.box(sl, x + w - 1.42, y + 0.13, 1.27, 0.3, fill=YEL, line=None,
                   shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
        B.txt(sl, x + w - 1.42, y + 0.13, 1.27, 0.3, "★ TRỌNG ĐIỂM", size=9, color=B.DK1, bold=True, align=C,
              anchor=MID)
    cx = x + 0.2
    for items, cw in zip(cols, colw):
        bullets(sl, cx, y + top, cw, items, size=11, gap=gap)
        cx += cw


def chip(sl, x, y, w, h, t, fill, color=B.WHITE, size=10.5, bold=True, line=None):
    B.box(sl, x, y, w, h, fill=fill, line=line, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
    B.txt(sl, x, y, w, h, t, size=size, color=color, bold=bold, align=C, anchor=MID)


def s_tech(prs, page):
    sl = B.new(prs)
    chrome(sl, page)

    # ---- dải Hạ tầng · CI/CD
    sy, sh = 1.2, 0.52
    B.box(sl, 0.6, sy, 12.15, sh, fill=B.CARD, line=B.LINE, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.3)
    B.txt(sl, 0.8, sy, 1.75, sh, "HẠ TẦNG · CI/CD", size=10.5, color=B.GOLD, bold=True, spc=80, anchor=MID)
    cy, ch = sy + 0.09, sh - 0.18
    steps = [(2.55, 3.05, "GitHub Actions: CI kiểm tra mỗi lần push"),
             (5.95, 2.0, "Build image → GHCR"),
             (8.3, 2.05, "Deploy AWS EC2 qua SSM")]
    for i, (x, w, t) in enumerate(steps):
        chip(sl, x, cy, w, ch, t, fill=B.DK3, size=10, line=B.LINE)
        if i < len(steps) - 1:
            B.arrow(sl, x + w + 0.03, cy + ch / 2, steps[i + 1][0] - 0.03, cy + ch / 2, color=B.MINT, w=1.5)
    B.box(sl, 10.5, sy + 0.1, 0.01, sh - 0.2, fill=B.LINE, line=None)
    B.txt(sl, 10.6, sy, 2.1, sh, "Docker Compose · Nginx · Caddy", size=9.5, color=B.PALE, align=C,
          anchor=MID)

    # ---- website (trái)
    wy, wh = 1.95, 3.9
    web_box(sl, 0.6, wy, 2.3, wh, BLUE, "▭", "FRONTEND WEBSITE",
            ["PHP Views (server-render)", "HTML · CSS · Bootstrap", "JavaScript thuần", "Chart.js · LiveKit client",
             "Three.js (mascot 3D)"])
    web_box(sl, 3.2, wy, 2.4, wh, ORANGE, "≡", "BACKEND WEBSITE",
            ["PHP 8.2 MVC · PHP-FPM", "Nginx reverse proxy", "Session · OAuth (Google, FB)", "VNPay · SePay",
             "SMTP gửi OTP qua email",
             "Redis cache · rate limit", ("Turnstile", ": chống bot"), ("Gợi ý", ": TF-IDF · Hybrid")])
    B.arrow(sl, 2.92, wy + 1.5, 3.18, wy + 1.5, color=ARR_B, w=2)

    # ---- AI (phải)
    ax, aw = 5.95, 6.8
    ay, ah = 1.95, 2.28
    ai_box(sl, ax, ay, aw, ah, AI, AI_BD, "BACKEND AI · TRỢ LÝ SYNA", [
        ["Flask + Gunicorn, trả lời streaming",
         ("LangGraph", " điều phối agent"),
         "LLM: OpenAI · Gemini · Groq",
         ("VLM", " quét nhãn: Gemini 2.5 Flash · Qwen"),
         ("Embedding", " đa ngôn ngữ (MiniLM)")],
        [("RAG", " trên ChromaDB"),
         ("Hybrid search", ": BM25 + vector + RRF"),
         ("Rerank", " bằng cross-encoder"),
         ("Neo4j", ": xung đột hoạt chất, gợi ý"),
         ("Tavily", ": web search khi thiếu dữ liệu"),
         ("Redis Streams", ": worker đồng bộ dữ liệu")]],
        [3.45, 3.15], gap=0.26)
    icon(sl, ax + 0.22, ay + 0.08, "✦", AI, d=0.5)

    ky, kh = 4.33, 1.68
    ai_box(sl, ax, ky, aw, kh, KOC, KOC_BD, "SYNA · KOC ẢO", [
        ["Flask + Celery worker", ("CrewAI", ": agent viết + agent soát"), "LLM Groq",
         ("RTMP", ": phát live YouTube, TikTok, FB")],
        ["Giọng đọc Edge-TTS · Piper", "FFmpeg dựng video", ("LiveKit", " livestream + voice agent")]],
        [3.45, 3.15], top=0.56)
    B.pic(sl, MASCOT, ax - 0.05, ky - 0.32, 0.85, 0.85)

    # mũi tên backend -> AI
    B.arrow(sl, 5.62, ay + 0.9, 5.93, ay + 0.9, color=ARR_G, w=2)
    B.arrow(sl, 5.62, ky + 0.75, 5.93, ky + 0.75, color=ARR_O, w=2)

    # ---- dữ liệu
    dy, dh = 6.12, 0.68
    B.box(sl, 0.6, dy, 12.15, dh, fill=DATA, line=None, shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.15)
    icon(sl, 0.78, dy + 0.13, "◉", DATA)
    B.txt(sl, 1.32, dy, 1.2, dh, "DỮ LIỆU", size=14, color=B.WHITE, bold=True, anchor=MID)
    names = ["MongoDB Atlas", "ChromaDB (vector)", "Neo4j (đồ thị)", "Redis (cache, Streams)",
             "Cloudflare R2 (video)"]
    cw, x0 = 1.9, 2.55
    for i, n in enumerate(names):
        chip(sl, x0 + i * (cw + 0.12), dy + 0.15, cw, dh - 0.3, n, fill=CHIP, size=10.5)
    B.arrow(sl, 4.4, wy + wh + 0.02, 4.4, dy - 0.02, color=ARR_P, w=2)
    B.arrow(sl, 9.35, ky + kh + 0.02, 9.35, dy - 0.02, color=ARR_P, w=2)
    # AI -> dữ liệu: đi vòng mép phải
    B.arrow(sl, ax + aw + 0.02, ay + 1.1, 13.0, ay + 1.1, color=ARR_P, w=2, head=False)
    B.arrow(sl, 13.0, ay + 1.1, 13.0, dy + dh / 2, color=ARR_P, w=2, head=False)
    B.arrow(sl, 13.0, dy + dh / 2, 12.77, dy + dh / 2, color=ARR_P, w=2)
    return sl


if __name__ == "__main__":
    prs = Presentation()
    prs.slide_width, prs.slide_height = Inches(13.333), Inches(7.5)
    s_tech(prs, 4)
    prs.save(OUT)
    print("saved", OUT)
