# -*- coding: utf-8 -*-
"""Vẽ lại Hình 4.83 (sơ đồ kiến trúc tổng thể) bản đầy đủ, khớp với code hiện tại.

So với bản cũ:
  - Cổng vào tách Caddy (HTTPS) và Nginx, đúng Caddyfile và nginx.conf.
  - Thêm Voice service (TTS) và LiveKit voice agent (docker-compose.voice.prod.yml).
  - Dịch vụ bên ngoài đủ theo code: LiveKit Cloud, LLM, Gmail SMTP, VNPay và SePay, OAuth Google/Facebook,
    Cloudflare R2, Tavily, mạng xã hội (RTMP). Trình duyệt nối thẳng LiveKit Cloud qua WebRTC.
Ra hai tệp .svg và .png cùng tên Hình 4.83 trong 06_SoDo_LyThuyet_KienTruc. Chạy:
    python gen_kientruc_tongthe.py <thư_mục_ra>
"""
import os
import sys

from diagram import Diagram, ACT, NOTE

NAME = "Hinh_4.83_So_do_kien_truc_tong_the"


def build():
    d = Diagram(17, 13.4)
    d.frame(0.2, 3.0, 2.9, 13.2, "Người dùng")
    d.frame(3.2, 3.0, 5.4, 13.2, "Cổng vào")
    d.frame(5.8, 3.0, 11.9, 13.2, "Tầng ứng dụng")
    d.frame(12.3, 3.0, 16.8, 13.2, "Tầng dữ liệu")
    d.frame(0.2, 0.2, 16.8, 2.6, "Dịch vụ bên ngoài")

    # người dùng, cổng vào
    d.box("br", 1.55, 10.6, "Trình duyệt\n(khách, nhân viên,\nquản trị)", w=2.3, h=1.2, style=NOTE)
    d.box("cd", 4.3, 10.6, "Caddy\n(HTTPS)", w=1.8, h=0.8)
    d.box("ng", 4.3, 12.35, "Nginx", w=1.8, h=0.8)

    # tầng ứng dụng
    X, W = 8.6, 4.2
    d.box("php", X, 12.2, "PHP Backend (MVC, BFF)", w=W, h=0.85)
    d.box("ai", X, 10.9, "AI Service: chatbot LangGraph,\nSearch Service, Home Service", w=W, h=0.95)
    d.box("wk", X, 9.6, "Search worker, Catalog worker", w=W, h=0.85)
    d.box("syna", X, 8.3, "Dịch vụ Syna - KOC ảo\n+ Celery worker, beat", w=W, h=0.85)
    d.box("crew", X, 7.0, "Agent kịch bản (CrewAI)", w=W, h=0.85)
    d.box("va", X, 5.6, "LiveKit voice agent\n(đồng dẫn livestream)", w=W, h=0.85)
    d.box("vs", X, 4.2, "Voice service (TTS)", w=W, h=0.85)

    # tầng dữ liệu
    SX = 14.6
    for k, y, t in [("mg", 12.0, "MongoDB Atlas"), ("neo", 10.6, "Neo4j"), ("ch", 9.2, "ChromaDB"), ("rd", 7.8, "Redis")]:
        d.db(k, SX, y, t, w=2.6, h=1.0, style=ACT)

    # dịch vụ bên ngoài
    ext = ["LiveKit Cloud\n(livestream)", "Nhà cung cấp LLM\nGemini, Groq,\nOpenAI", "Gmail SMTP\n(OTP, email)",
           "Thanh toán VNPay,\nđối soát SePay", "OAuth Google,\nFacebook", "Cloudflare R2\n(lưu video)",
           "Tavily\n(tìm web)", "Mạng xã hội\n(phát live RTMP)"]
    for i, t in enumerate(ext):
        d.box("x%d" % i, 1.3 + i * 2.03, 1.2, t, w=1.9, h=1.0, style=ACT)

    # luồng yêu cầu
    d.line([(2.7, 10.6), (3.4, 10.6)], "HTTPS", lpos=(2.78, 10.66))
    d.line([(4.3, 11.0), (4.3, 11.95)])
    d.line([(5.2, 12.35), (X - W / 2, 12.35)], "FastCGI", lpos=(5.3, 12.41))
    d.line([(X, 12.2 - 0.425), (X, 10.9 + 0.475)], "HTTP nội bộ + X-Internal-Token", lpos=(X + 0.1, 11.42))
    d.line([(X - W / 2, 11.95), (6.1, 11.95), (6.1, 8.3), (X - W / 2, 8.3)])
    d.line([(X, 8.3 - 0.425), (X, 7.0 + 0.425)])
    d.line([(X, 5.6 - 0.425), (X, 4.2 + 0.425)], "HTTP", lpos=(X + 0.1, 4.92))
    d.line([(2.1, 10.6 - 0.6), (2.1, 1.2 + 0.5)], "WebRTC\n(xem, phát live)", lpos=(0.4, 5.6))

    # truy cập dữ liệu: mỗi cạnh riêng theo từng cặp dịch vụ và kho
    ay = {"php": 12.2, "ai": 10.9, "wk": 9.6, "sy": 8.3}
    EDGES = [('php', 'mg', 12.5, 11.0, 12.4), ('php', 'rd', 11.9, 12.8, 8.2), ('ai', 'mg', 11.2, 11.15, 12.133), ('ai', 'neo', 11.0, 11.45, 11.0), ('ai', 'ch', 10.8, 12.35, 9.6), ('ai', 'rd', 10.6, 12.2, 8.0), ('wk', 'mg', 9.9, 11.3, 11.867), ('wk', 'rd', 9.3, 12.05, 7.8), ('wk', 'neo', 9.7, 11.75, 10.2), ('wk', 'ch', 9.5, 12.5, 9.2), ('sy', 'mg', 8.6, 12.65, 11.6), ('sy', 'ch', 8.3, 12.95, 8.8), ('sy', 'rd', 8.0, 11.6, 7.6)]
    for s_, t_, ys, xt, yt in EDGES:
        d.line([(X + W / 2, ys), (xt, ys), (xt, yt), (SX - 1.3, yt)])
    # voice agent -> Redis, voice agent -> AI service
    d.line([(X + W / 2, 5.6), (11.9, 5.6), (11.9, 7.4), (SX - 1.3, 7.4)])
    d.line([(X - W / 2, 5.8), (5.95, 5.8), (5.95, 10.75), (X - W / 2, 10.75)], "HTTP", lpos=(6.0, 7.0))

    # gọi dịch vụ ngoài
    d.line([(X, 3.0), (X, 2.6)], dashed=True)
    d.label(X + 0.12, 2.72, "gọi API ngoài", style="italic")
    return d


if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    d = build()
    d.fig.savefig(os.path.join(out, NAME + ".svg"), facecolor="white")
    d.save(os.path.join(out, NAME + ".png"))
    print("xong", out)
