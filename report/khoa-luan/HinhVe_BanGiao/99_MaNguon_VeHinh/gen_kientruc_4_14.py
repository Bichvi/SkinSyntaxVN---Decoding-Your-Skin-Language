# -*- coding: utf-8 -*-
"""Vẽ Hình 4.14a, 4.14b, 4.14c (mục 4.3.4, tạo video sản phẩm) theo kiến trúc phân tầng, cùng khung với 4.12.
Số trong vòng tròn đen khớp với thứ tự bước trong phần chữ. Nét đứt là nhánh lỗi, retry hoặc fallback.
Chạy: python gen_kientruc_4_14.py <thư_mục_ra>"""
import os
import sys

from diagram import Diagram, ACT
from gen_kientruc_4_11 import badge, note
from gen_kientruc_4_12 import lanes


# ---------------------------------------------------------------- 4.14a
def fig_a():
    d = Diagram(16.9, 12.6)
    FE, PHP, AI, DB = lanes(d, ["Admin Studio", "Backend PHP (BFF)", "AI Service (Flask, Celery)", "Data layer"],
                            [3.6, 3.9, 4.6, 4.3], top=12.4, bottom=0.6)
    d.ymin = 0.4
    d.box("fe", FE, 10.8, "Chọn sản phẩm,\nconfig video", w=3.0, h=0.9)
    d.box("poll", FE, 3.0, "Theo dõi tiến độ\ncampaign, job", w=3.0, h=0.9)
    d.box("ctl", PHP, 10.8, "AdminAiIdolController\nadmin session, CSRF", w=3.3, h=0.9)
    d.box("prx", PHP, 3.0, "Proxy GET\ncampaign, job status", w=3.3, h=0.9)
    d.box("api", AI, 10.8, "POST /campaigns\ntạo campaign (idempotency key)", w=3.9, h=0.9)
    d.box("cw", AI, 8.2, "Control worker\nprepare_campaign: 1 job / sản phẩm", w=3.9, h=0.9)
    d.box("mw", AI, 5.6, "Media worker: generate_job\nlease job, chạy pipeline", w=3.9, h=0.9)
    d.box("get", AI, 3.0, "GET /campaigns, /jobs", w=3.9, h=0.7)
    d.box("beat", AI, 1.4, "Celery beat: resume job chờ,\nretry từ checkpoint", w=3.9, h=0.8)
    d.db("rd", DB, 9.4, "Redis broker\nqueue control, media", w=3.2, h=1.3, style=ACT)
    d.db("mg", DB, 4.6, "MongoDB\ncampaigns, jobs,\nstage, checkpoint", w=3.2, h=1.6, style=ACT)
    R = DB - 1.6

    d.line([(FE + 1.5, 10.8), (PHP - 1.65, 10.8)]); badge(d, (FE + 1.5 + PHP - 1.65) / 2, 11.12, 1)
    d.line([(PHP + 1.65, 10.8), (AI - 1.95, 10.8)]); badge(d, (PHP + AI) / 2 - 0.15, 11.12, 2)
    note(d, PHP + 1.75, 10.3, "trả campaign ID", va="top")
    d.line([(AI + 1.95, 11.0), (DB, 11.0), (DB, 10.05)]); badge(d, AI + 2.6, 11.0, 3)
    note(d, AI + 2.95, 11.06, "enqueue prepare_campaign")
    d.line([(R, 9.1), (AI + 1.95, 9.1), (AI + 1.95, 8.2)])
    note(d, AI + 1.85, 8.85, "queue control", ha="right", va="bottom")
    d.line([(AI + 1.95, 7.95), (DB - 0.6, 7.95), (DB - 0.6, 8.75)]); badge(d, AI + 2.6, 7.95, 4)
    note(d, AI + 2.95, 7.6, "enqueue generate_job\nqueue media", va="top")
    d.line([(AI, 7.75), (AI, 6.05)]); note(d, AI + 0.15, 6.9, "media queue", va="center")
    d.line([(AI + 1.95, 5.3), (R, 5.3)]); badge(d, AI + 2.6, 5.3, 5)
    note(d, AI + 2.95, 5.36, "ghi stage, snapshot,\ncheckpoint", va="bottom")
    d.line([(FE + 1.5, 3.0), (PHP - 1.65, 3.0)]); badge(d, (FE + 1.5 + PHP - 1.65) / 2, 3.32, 6)
    d.line([(PHP + 1.65, 3.0), (AI - 1.95, 3.0)])
    d.line([(AI + 1.95, 3.0), (R, 3.0), (R, 4.0)]); note(d, AI + 2.1, 2.65, "đọc tiến độ", va="top")
    d.line([(AI - 1.95, 1.4), (AI - 2.3, 1.4), (AI - 2.3, 5.6), (AI - 1.95, 5.6)], dashed=True)
    badge(d, AI - 2.3, 3.9, 7); note(d, AI - 2.2, 1.0, "WAITING_LLM, WAITING_RENDERER, lỗi", va="top")
    return d


# ---------------------------------------------------------------- 4.14b
def fig_b():
    d = Diagram(16.9, 12.6)
    ST, PL, LL, DB = lanes(d, ["Admin Studio", "AI Service: pipeline", "LLM services", "Data layer"],
                           [3.6, 4.6, 4.1, 4.1], top=12.4, bottom=0.6)
    d.ymin = 0.4
    d.box("col", PL, 10.8, "Collecting product\nproduct snapshot", w=3.9, h=0.8)
    d.box("rag", PL, 9.2, "Retrieving knowledge\nquery embedding", w=3.9, h=0.8)
    d.box("gen", PL, 7.4, "Generating content", w=3.9, h=0.7)
    d.box("val", PL, 5.6, "Validator: rules, giá,\nclaims, LLM audit", w=3.9, h=0.9)
    d.box("rep", PL, 3.7, "Repair script\ntối đa 3 lượt", w=3.9, h=0.8)
    d.box("apr", PL, 1.7, "Approval: AUTO đi tiếp,\nMANUAL chờ duyệt", w=3.9, h=0.9)
    d.box("sc", LL, 8.0, "Script Council\n(CrewAI service)", w=3.4, h=0.9)
    d.box("llm", LL, 6.4, "Groq LLM\nsingle-agent fallback", w=3.4, h=0.9)
    d.box("adm", ST, 1.7, "Admin duyệt,\nretry repair, rewrite", w=3.0, h=0.9)
    d.box("ex", ST, 3.7, "AUTO_REPAIR_EXHAUSTED\ngiữ draft, feedback", w=3.0, h=0.9)
    d.db("mg", DB, 10.4, "MongoDB\nproduct, job, script", w=3.0, h=1.5, style=ACT)
    d.db("ch", DB, 8.6, "ChromaDB\nproducts", w=3.0, h=1.2, style=ACT)
    R = DB - 1.5

    d.line([(PL + 1.95, 10.8), (R, 10.8)]); badge(d, PL + 2.6, 10.8, 1); note(d, PL + 2.95, 10.86, "đọc snapshot")
    d.line([(PL, 10.4), (PL, 9.6)])
    d.line([(PL + 1.95, 9.0), (LL + 1.9, 9.0), (LL + 1.9, 8.6), (R, 8.6)]); badge(d, PL + 2.6, 9.0, 2)
    note(d, PL + 2.95, 9.06, "top 3 documents (lỗi: bỏ qua)")
    d.line([(PL, 8.8), (PL, 7.75)])
    d.line([(PL + 1.95, 7.6), (LL - 1.7, 7.6), (LL - 1.7, 8.0)]); badge(d, PL + 2.6, 7.6, 3)
    d.line([(LL, 7.55), (LL, 6.85)], dashed=True); note(d, LL + 0.15, 7.2, "lỗi: fallback", va="center")
    d.line([(LL - 1.7, 6.4), (PL + 1.95, 6.4), (PL + 1.95, 7.2)]); note(d, PL + 2.1, 6.05, "script", va="top")
    d.line([(PL, 7.05), (PL, 6.05)]); badge(d, PL + 0.3, 6.55, 4)
    d.line([(PL - 0.9, 5.15), (PL - 0.9, 4.1)], dashed=True); note(d, PL - 0.75, 4.65, "lỗi", va="center")
    d.line([(PL + 0.9, 4.1), (PL + 0.9, 5.15)]); badge(d, PL + 1.2, 4.65, 5); note(d, PL + 1.5, 4.65, "revalidate", va="center")
    d.line([(PL - 1.95, 3.7), (ST + 1.5, 3.7)], dashed=True); note(d, PL - 2.0, 3.35, "hết lượt", ha="right", va="top")
    d.line([(PL + 1.95, 5.6), (PL + 2.3, 5.6), (PL + 2.3, 1.7), (PL + 1.95, 1.7)]); note(d, PL + 2.4, 2.6, "đạt", va="center")
    badge(d, PL + 2.3, 3.0, 6)
    d.line([(PL - 1.95, 1.7), (ST + 1.5, 1.7)], dashed=True); note(d, PL - 2.0, 1.2, "MANUAL", ha="right", va="top")
    d.line([(PL + 1.95, 1.4), (DB, 1.4), (DB, 9.65)]); badge(d, LL, 1.4, 7)
    note(d, LL + 0.35, 1.46, "lưu script, checkpoint")
    return d


# ---------------------------------------------------------------- 4.14c
def fig_c():
    d = Diagram(16.9, 12.6)
    FE, PHP, AI, DB = lanes(d, ["Frontend", "Backend PHP (BFF)", "AI Service: media worker", "Data và storage"],
                            [3.4, 3.6, 5.2, 4.4], top=12.4, bottom=0.6)
    d.ymin = 0.4
    d.box("tts", AI, 10.8, "TTS Provider theo section\nPiper → Edge → gTTS", w=4.4, h=0.9)
    d.box("rd", AI, 9.0, "Render theo avatar_mode", w=4.4, h=0.7)
    d.box("syn", AI - 1.15, 7.6, "Syna 3D renderer", w=2.1, h=0.7)
    d.box("av", AI + 1.15, 7.6, "Avatar provider\n+ compose", w=2.1, h=0.8)
    d.box("mix", AI, 6.0, "Mix audio\ntạo product-page clip", w=4.4, h=0.9)
    d.box("chk", AI, 4.4, "Final check: file, duration,\nproduct ID → READY", w=4.4, h=0.9)
    d.box("pub", AI, 2.6, "Publish: upsert publication\nupload MP4, poster", w=4.4, h=0.9)
    d.box("str", PHP, 1.4, "product_video_stream\nproxy video", w=3.1, h=0.9)
    d.box("pg", FE, 1.4, "Trang sản phẩm\nphát video", w=2.8, h=0.9)
    d.db("mg", DB, 9.8, "MongoDB\njob, checkpoint,\nai_product_videos", w=3.4, h=1.7, style=ACT)
    d.db("r2", DB, 4.6, "Cloudflare R2\nMP4, poster", w=3.4, h=1.3, style=ACT)
    d.db("rc", DB, 2.0, "Redis cache\nproduct videos", w=3.4, h=1.2, style=ACT)
    R = DB - 1.7
    L = AI - 2.2

    badge(d, AI - 2.55, 10.8, 1)
    d.line([(AI, 10.35), (AI, 9.35)])
    d.line([(AI, 8.65), (AI, 8.3), (AI - 1.15, 8.3), (AI - 1.15, 7.95)])
    d.line([(AI, 8.3), (AI + 1.15, 8.3), (AI + 1.15, 8.0)]); badge(d, AI + 0.35, 8.65, 2)
    d.line([(AI - 1.15, 7.25), (AI - 1.15, 6.45)]); d.line([(AI + 1.15, 7.2), (AI + 1.15, 6.45)])
    badge(d, AI - 2.55, 6.0, 3)
    d.line([(AI, 5.55), (AI, 4.85)]); badge(d, AI - 2.55, 4.4, 4)
    d.line([(AI + 2.2, 4.4), (AI + 2.45, 4.4), (AI + 2.45, 9.8), (R, 9.8)]); note(d, AI + 2.55, 7.0, "status\nREADY", va="center")
    d.line([(AI, 3.95), (AI, 3.05)])
    d.line([(AI + 2.2, 2.8), (R, 2.8), (R, 4.0)]); badge(d, AI + 2.8, 2.8, 5); note(d, AI + 3.1, 2.86, "upload")
    d.line([(AI + 2.2, 2.35), (R + 0.3, 2.35)]); note(d, AI + 2.3, 2.0, "xóa cache", va="top")
    d.line([(L, 2.6), (L - 0.35, 2.6), (L - 0.35, 1.4), (PHP + 1.55, 1.4)]); note(d, L - 0.45, 2.1, "video", ha="right", va="center")
    d.line([(PHP - 1.55, 1.4), (FE + 1.4, 1.4)]); badge(d, (PHP - 1.55 + FE + 1.4) / 2, 1.72, 6)
    d.line([(DB, 3.95), (DB, 3.6), (FE, 3.6), (FE, 1.85)], dashed=True); note(d, FE + 0.15, 3.25, "R2 URL", va="top")
    d.line([(L, 8.85), (L - 0.6, 8.85), (L - 0.6, 10.6), (L, 10.6)], dashed=True); badge(d, L - 0.6, 9.7, 7)
    note(d, L - 0.7, 11.3, "renderer gián đoạn:\nWAITING_RENDERER,\nbeat resume\ntừ checkpoint", ha="right", va="center")
    return d


FIGS = {
    "Hinh_4.14a_Kien_truc_dieu_phoi_tao_video": fig_a,
    "Hinh_4.14b_Kien_truc_RAG_va_tao_kich_ban": fig_b,
    "Hinh_4.14c_Kien_truc_render_va_publish_video": fig_c,
}

if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    for name, fn in FIGS.items():
        fn().save(os.path.join(out, name + ".png"))
    print("xong", out)
