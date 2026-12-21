# -*- coding: utf-8 -*-
"""Vẽ lại bốn hình mục 3.11 (Kiến trúc hệ thống) dạng draw.io, chuẩn C4 và UML deployment.

  Hình 3.109  C4 mức 1, System Context
  Hình 3.110  Kiến trúc tổng thể theo năm vùng: Client, Edge layer, Application layer, Data layer, External services
  Hình 3.111  C4 mức 2, Container
  Hình 3.112  Sơ đồ triển khai (UML deployment) trên VPS, Docker Compose

Đối chiếu với docker-compose.yml, docker-compose.prod.yml, docker-compose.images.prod.yml, Caddyfile và code:
  - PHP publish event catalog:changes:v1 (backend/app/services/CatalogEvents.php), catalog worker consume.
  - PHP gọi LiveKit server API (egress ghi hình lên R2), SePay gọi webhook về PHP.
  - Voice agent gọi AI service, voice-service, Redis; Syna dùng ChromaDB (knowledge_retriever), Groq.
  - Production chỉ caddy mở port 80, 443, 443/udp; image pull từ GHCR.
Không ghi đè hình cũ. Chạy:
    python gen_kientruc_3_11.py <thư_mục_ra>
    python render_drawio.py <thư_mục_ra> 2
"""
import html
import json
import os
import sys

from gen_kientruc_c4 import ACTOR, BOX, D, DB, DOT, EDGE, EXT, FRAME, LINE, SYS, TEXT, lab

sys.stdout.reconfigure(encoding="utf-8")

DASH = EDGE + "dashed=1;dashPattern=6 3;"
BOTH = DASH + "startArrow=block;startFill=1;startSize=7;"
BIG = EDGE + "strokeWidth=2;endSize=9;"
EXTDB = DB + "dashed=1;dashPattern=6 3;"
NOTE = ("shape=note;size=12;whiteSpace=wrap;html=1;fillColor=#FFFFFF;strokeColor=#000000;align=left;spacingLeft=6;"
        "fontFamily=Arial;fontSize=11;")
LEGEND = ("rounded=0;whiteSpace=wrap;html=1;fillColor=#FFFFFF;strokeColor=#000000;align=left;verticalAlign=top;"
          "spacingLeft=8;spacingTop=4;fontFamily=Arial;fontSize=11;")
NODE = ("shape=cube;whiteSpace=wrap;html=1;boundedLbl=1;size=12;fillColor=#FFFFFF;strokeColor=#000000;"
        "verticalAlign=top;align=left;spacingLeft=8;spacingTop=2;fontFamily=Arial;fontSize=12;")
ENV = ("rounded=0;whiteSpace=wrap;html=1;fillColor=#FFFFFF;strokeColor=#000000;verticalAlign=top;align=left;"
       "spacingLeft=8;spacingTop=4;fontFamily=Arial;fontSize=12;")
CTN = BOX.replace("fontSize=12;", "fontSize=11;")


def plain(name, desc):
    return f"<b>{name}</b><br><font style='font-size:10px'>{desc}</font>"


# ---------------------------------------------------------------- Hình 3.109
def muc1():
    d = D(1040, 810)
    for cx, name, desc in [(120, "Khách hàng", "Mua hàng, xem livestream,<br>chat với Syna"),
                           (540, "Nhân viên", "Xử lý đơn, hỗ trợ chat,<br>dẫn livestream"),
                           (860, "Quản trị viên", "Quản trị hệ thống,<br>vận hành KOC ảo")]:
        d.v(cx - 15, 10, 30, 55, f"<b>{name}</b><br><font style='font-size:10px'>[Person]</font><br>{desc}", ACTOR)

    d.v(380, 280, 340, 100, lab("SkinSyntaxVN", "Software System",
                                "Website bán mỹ phẩm kèm trợ lý AI tư vấn da,<br>livestream bán hàng và KOC ảo"), SYS)
    d.v(20, 280, 210, 100, lab("LiveKit Cloud", "External System", "WebRTC media server<br>cho livestream"), EXT)

    # người dùng
    d.e([(60, 140), (60, 280)], "Xem livestream<br>[WebRTC]", lx=66, ly=250)
    d.e([(140, 140), (140, 215), (440, 215), (440, 280)], "Dùng website<br>[HTTPS]", lx=250, ly=246)
    d.e([(510, 140), (510, 180), (190, 180), (190, 280)], "Phát livestream [WebRTC]", lx=250, ly=167)
    d.e([(560, 140), (560, 280)], "Dùng website<br>[HTTPS]", lx=566, ly=230)
    d.e([(860, 140), (860, 215), (660, 215), (660, 280)], "Dùng website, quản trị<br>[HTTPS]", lx=690, ly=246)
    d.e([(380, 330), (230, 330)], "Tạo room, ghi hình<br>[HTTPS API]", lx=240, ly=356)

    # hệ thống bên ngoài
    d.v(20, 440, 1000, 280, "Hệ thống bên ngoài", FRAME)
    d.e([(550, 380), (550, 440)], "Gọi API, truy vấn database, gửi email, đẩy luồng live<br>"
                                  "[HTTPS, MongoDB driver, SMTP, RTMP]", lx=170, ly=410)
    ext = [("MongoDB Atlas", "Primary database<br>(managed cloud)"),
           ("Nhà cung cấp LLM", "Gemini, Groq, OpenAI"),
           ("Cloudflare R2", "Object storage: video live<br>và video KOC ảo"),
           ("Payment gateway", "SePay"),
           ("Gmail SMTP", "Gửi OTP và email"),
           ("OAuth provider", "Đăng nhập Google, Facebook"),
           ("Tavily", "Web search API cho chatbot"),
           ("Mạng xã hội", "YouTube, TikTok, Facebook<br>nhận luồng live KOC ảo")]
    for i, (name, desc) in enumerate(ext):
        x, y = 35 + (i % 4) * 245, 475 + (i // 4) * 120
        d.v(x, y, 225, 95, lab(name, "External System", desc), EXT)
    d.e([(880, 475), (880, 350), (720, 350)], "Payment callback<br>[HTTPS webhook]", lx=745, ly=318)

    d.v(20, 735, 1000, 40, "<b>Chú giải:</b> khung viền đậm là hệ thống đang mô tả; khung nét đứt là hệ thống bên ngoài; "
        "nhãn mũi tên ghi mục đích và [giao thức].", LEGEND)
    return d


# ---------------------------------------------------------------- Hình 3.110
def tongthe():
    d = D(1160, 740)
    d.v(10, 10, 170, 510, "<b>Client</b>", FRAME)
    d.v(195, 10, 145, 510, "<b>Edge layer</b>", FRAME)
    d.v(355, 10, 475, 510, "<b>Application layer</b>", FRAME)
    d.v(900, 10, 250, 510, "<b>Data layer</b>", FRAME)
    d.v(10, 560, 1140, 140, "<b>External services</b>", FRAME.replace("align=left;spacingLeft=8;", "align=right;spacingRight=8;"))

    d.v(22, 195, 108, 90, plain("Browser", "Khách hàng, nhân viên,<br>quản trị viên"), BOX)
    d.v(215, 200, 115, 75, plain("Caddy", "Reverse proxy,<br>TLS termination"), BOX)
    d.v(215, 70, 115, 70, plain("Nginx", "Web server,<br>static file"), BOX)
    d.e([(130, 237), (215, 237)], "HTTPS", lx=133, ly=223)
    d.e([(272, 200), (272, 140)], "HTTP", lx=278, ly=170)
    d.e([(330, 105), (420, 105)], "FastCGI", lx=358, ly=92)

    L, R, WL, WR = 420, 650, 175, 160
    d.v(L, 70, 390, 70, plain("PHP Backend", "PHP 8.2-FPM, MVC, BFF: view, session, auth, nghiệp vụ bán hàng"), SYS)
    d.v(L, 190, WL, 75, plain("AI Service", "Flask, LangGraph: chatbot,<br>search, recommendation"), BOX)
    d.v(R, 190, WR, 75, plain("Syna Service, Syna Worker", "Flask, Celery: video,<br>livestream KOC ảo"), BOX)
    d.v(L, 305, WL, 75, plain("Search worker,<br>Catalog worker", "Redis Streams consumer"), BOX)
    d.v(R, 305, WR, 75, plain("Script Agent", "CrewAI: viết và<br>duyệt kịch bản"), BOX)
    d.v(L, 420, WL, 75, plain("Voice Agent", "LiveKit Agents:<br>đồng dẫn livestream"), BOX)
    d.v(R, 420, WR, 75, plain("Voice Service", "TTS"), BOX)

    d.e([(505, 140), (505, 190)], "HTTP + token", lx=511, ly=165)
    d.e([(730, 140), (730, 190)], "HTTP + token", lx=736, ly=165)
    d.e([(730, 265), (730, 305)], "HTTP", lx=736, ly=285)
    d.e([(595, 457), (650, 457)], "HTTP", lx=603, ly=444)
    d.e([(L, 470), (380, 470), (380, 228), (L, 228)])
    d.t(385, 350, "HTTP", w=34)

    # Data layer
    d.v(930, 50, 190, 95, plain("MongoDB Atlas", "Primary database, source of truth<br>[MongoDB driver, TLS]<br>"
                                "<i>managed cloud, ngoài VPS</i>"), EXTDB)
    d.v(915, 170, 220, 215, "<font style='font-size:11px'><i>Derived data, rebuild từ MongoDB</i></font>",
        FRAME.replace("dashPattern=8 4", "dashPattern=3 3"))
    d.v(930, 200, 190, 75, plain("Neo4j", "Graph database [Bolt]"), DB)
    d.v(930, 295, 190, 75, plain("ChromaDB", "Vector database [HTTP]"), DB)
    d.v(930, 410, 190, 85, plain("Redis", "Cache, Celery broker,<br>Redis Streams [RESP]"), DB)
    d.e([(830, 290), (900, 290)], "Đọc/ghi", style=BIG, lx=838, ly=276)

    # External services
    ext = [("LiveKit Cloud", "Livestream"), ("LLM provider", "Gemini, Groq, OpenAI"), ("Gmail SMTP", "OTP, email"),
           ("Payment gateway", "SePay"), ("OAuth provider", "Google, Facebook"),
           ("Cloudflare R2", "Object storage"), ("Tavily", "Web search API"), ("Mạng xã hội", "Nhận live RTMP")]
    for i, (name, desc) in enumerate(ext):
        d.v(25 + i * 140, 600, 130, 75, plain(name, desc), EXT)
    d.e([(60, 285), (60, 600)], "WebRTC<br>(xem, phát live)", lx=66, ly=420)
    d.e([(600, 520), (600, 560)], "Gọi API [HTTPS, SMTP, RTMP]", style=DASH, lx=608, ly=540)
    return d


# ---------------------------------------------------------------- Hình 3.111
def muc2():
    d = D(1215, 1230)
    FR = FRAME.replace("align=left;spacingLeft=8;", "align=right;spacingRight=8;")
    d.v(525, 10, 30, 55, "<b>Người dùng</b><br><font style='font-size:10px'>[Person]</font><br>"
        "Khách hàng, nhân viên, quản trị viên", ACTOR)
    d.v(35, 20, 210, 80, lab("LiveKit Cloud", "External System", "WebRTC media server"), EXT)
    d.e([(525, 40), (245, 40)], "Xem, phát livestream [WebRTC]", lx=290, ly=26)

    d.v(20, 140, 920, 1000, "<b>SkinSyntaxVN</b> [Software System]", FR)
    d.e([(540, 125), (540, 170)], "Truy cập website [HTTPS]", lx=548, ly=152)
    d.v(440, 170, 200, 62, lab("Caddy", "Container: Caddy 2.8", "Reverse proxy, TLS termination"), BOX)
    d.e([(540, 232), (540, 280)], "Forward [HTTP]", lx=548, ly=256)
    d.v(440, 280, 200, 62, lab("Nginx", "Container: Nginx 1.27", "Static file, forward tới PHP-FPM"), BOX)
    d.e([(540, 342), (540, 400)], "Request động [FastCGI]", lx=548, ly=371)
    d.v(340, 400, 400, 80, lab("PHP Backend", "Container: PHP 8.2-FPM, MVC",
                               "BFF: render view, session, auth, nghiệp vụ bán hàng; gọi AI service"), SYS)

    # Voice Agent, Voice Service
    d.v(35, 170, 210, 80, lab("Voice Agent", "Container: Python, LiveKit Agents", "Đồng dẫn livestream bằng giọng nói"),
        BOX)
    d.e([(150, 170), (150, 100)], "Join room [WebRTC]", lx=158, ly=128)
    d.e([(140, 250), (140, 300)], "Gọi TTS [HTTP]", lx=148, ly=275)
    d.v(35, 300, 210, 80, lab("Voice Service", "Container: Python", "TTS: chuyển văn bản thành giọng nói"), BOX)
    d.e([(245, 190), (275, 190), (275, 680), (340, 680)], "Hỏi đáp<br>[HTTP]", lx=247, ly=580)

    # Hệ thống ngoài bên phải
    X = 1010
    d.v(X, 355, 190, 90, lab("Thanh toán, email, đăng nhập", "External System",
                             "SePay, Gmail SMTP,<br>Google, Facebook OAuth"), EXT)
    d.e([(740, 410), (X, 410)], "Thanh toán, OTP, OAuth<br>[HTTPS, SMTP]", lx=760, ly=392)
    d.e([(X, 437), (740, 437)], "Webhook [HTTPS]", lx=760, ly=424)
    d.v(X, 460, 190, 135, lab("MongoDB Atlas", "External System", "Primary database<br>(managed cloud)"), EXT)
    d.e([(740, 470), (X, 470)], "Đọc/ghi [MongoDB driver]", lx=760, ly=457)
    d.v(X, 610, 190, 70, lab("Tavily", "External System", "Web search API"), EXT)
    d.v(X, 695, 190, 185, lab("Nhà cung cấp LLM", "External System", "Gemini, Groq, OpenAI"), EXT)
    d.v(X, 905, 190, 80, lab("Cloudflare R2", "External System", "Object storage: video"), EXT)
    d.v(X, 1005, 190, 90, lab("Mạng xã hội", "External System", "YouTube, TikTok, Facebook"), EXT)

    # Dịch vụ lõi
    d.e([(470, 480), (470, 640)])
    d.t(478, 490, "Gọi AI [HTTP/JSON, SSE]", w=160)
    d.e([(720, 480), (720, 640)])
    d.t(728, 490, "Quản lý KOC ảo [HTTP/JSON]", w=175)
    d.v(40, 630, 215, 100, lab("Search worker, Catalog worker", "Container: Python",
                               "Consume Redis Streams: ghi search log, đồng bộ Neo4j, ChromaDB"), BOX)
    d.v(340, 640, 240, 80, lab("AI Service", "Container: Python, Flask, LangGraph",
                               "Chatbot Syna (RAG), search, recommendation"), BOX)
    d.v(660, 640, 240, 80, lab("Syna Service", "Container: Python, Flask",
                               "REST API: chiến dịch, kịch bản, video, lịch live"), BOX)
    d.e([(700, 720), (700, 760)])
    d.t(708, 740, "Enqueue job [Redis]", w=135)
    d.v(625, 760, 160, 105, lab("Syna Worker", "Container: Python, Celery",
                                "Worker, control, broadcast, beat: TTS, render, publish video, phát live"), BOX)
    d.e([(785, 812), (825, 812)])
    d.t(787, 800, "HTTP", w=36)
    d.v(825, 760, 105, 105, lab("Script Agent", "Container: Python, CrewAI", "Writer, Editor viết kịch bản"), BOX)

    # MongoDB Atlas
    d.e([(150, 630), (150, 505), (X, 505)])
    d.e([(510, 640), (510, 530), (X, 530)])
    d.e([(840, 640), (840, 555), (X, 555)])
    # LLM, Tavily
    d.e([(540, 640), (540, 585), (995, 585), (995, 703), (X, 703)])
    d.t(600, 566, "Sinh câu trả lời<br>[HTTPS]", w=100)
    d.e([(575, 640), (575, 625), (X, 625)])
    d.t(600, 605, "Web search [HTTPS]", w=112)
    d.e([(900, 730), (X, 730)])
    d.t(968, 742, "HTTPS", w=42)
    d.e([(930, 812), (X, 812)])
    d.t(937, 798, "Sinh kịch bản<br>[HTTPS]", w=72)
    # R2, mạng xã hội
    d.e([(715, 865), (715, 950), (X, 950)])
    d.t(790, 938, "Upload video [S3 API]", w=150)
    d.e([(745, 865), (745, 1050), (X, 1050)])
    d.t(790, 1038, "Phát live KOC ảo [RTMP]", w=165)

    # Data store
    Y = 1035
    for x, name, kind, desc in [(50, "Redis", "Container: Redis 7", "Cache, Celery broker,<br>Redis Streams · RESP"),
                                (290, "Neo4j", "Container: Neo4j 5.26", "Graph database · Bolt"),
                                (530, "ChromaDB", "Container: ChromaDB 0.5.20", "Vector database · HTTP")]:
        d.v(x, Y, 170, 90, lab(name, kind, desc), DB)
    # Workers
    d.e([(110, 730), (110, Y)])
    d.e([(150, 730), (150, 860), (340, 860), (340, Y)])
    d.e([(210, 730), (210, 830), (560, 830), (560, Y)])
    # AI
    d.e([(360, 720), (360, 930), (170, 930), (170, Y)])
    d.e([(400, 720), (400, Y)])
    d.e([(575, 720), (575, 800), (600, 800), (600, Y)])
    # Syna Worker
    d.e([(665, 865), (665, Y)])
    d.e([(690, 865), (690, 985), (200, 985), (200, Y)])
    # PHP, Voice Agent -> Redis
    d.e([(245, 230), (315, 230), (315, 905), (80, 905), (80, Y)])
    d.e([(340, 455), (315, 455)], style=LINE)
    d.dot(315, 455)

    d.v(20, 1150, 1180, 50, "<b>Chú giải:</b> [Container: công nghệ]; khung viền đậm là container trung tâm (BFF); khung nét đứt "
        "là External System; hình trụ là data store, ghi kèm giao thức truy cập; nhãn mũi tên ghi mục đích và [giao thức]. "
        "Syna Worker gồm bốn container ai-idol-worker, ai-idol-control-worker, ai-idol-broadcast-worker, ai-idol-beat.",
        LEGEND)
    return d


# ---------------------------------------------------------------- Hình 3.112
def trienkhai():
    d = D(1400, 810)
    # Client
    d.v(20, 120, 200, 115, "«device»<br><b>Máy người dùng</b>", NODE)
    d.v(40, 170, 160, 50, "«executionEnvironment»<br><b>Browser</b>", ENV.replace("align=left;", "align=center;"))
    d.v(20, 600, 200, 70, "«cloud service»<br><b>LiveKit Cloud</b>", EXT)
    d.e([(120, 235), (120, 600)], "WebRTC", style=DASH, lx=126, ly=420)

    VX = 300
    d.v(VX, 30, 760, 690, "«device»<br><b>VPS</b>", NODE)
    d.v(VX + 20, 80, 720, 625, "«executionEnvironment» <b>Docker Engine</b> (Docker Compose)", ENV)
    d.v(VX + 35, 115, 690, 470, "<i>skinsyntax-net (Docker network)</i>",
        FRAME.replace("fontSize=12;", "fontSize=11;"))

    cols = [VX + 115, VX + 265, VX + 415, VX + 565]
    W, H = 145, 46

    def ctn(c, y, name, extra=""):
        sub = f"<br><font style='font-size:10px'>{extra}</font>" if extra else ""
        d.v(cols[c], y, W, H + (10 if extra else 0), f"«container»<br><b>{name}</b>{sub}", CTN)

    rows = [("Edge", 145), ("Application", 225), ("Worker", 355), ("Data", 485)]
    for name, y in rows:
        d.v(VX + 45, y + 10, 65, 30, f"<i>{name}</i>", TEXT)

    ctn(0, 140, "caddy", "port 80, 443, 443/udp")
    ctn(1, 145, "nginx")
    d.v(cols[2], 140, 290, 56, "Chỉ caddy mở port ra Internet; các container còn lại chỉ giao tiếp trong skinsyntax-net.",
        NOTE)
    for i, n in enumerate(["php-backend", "ai-service", "ai-idol-service", "ai-idol-agent-service"]):
        ctn(i, 225, n)
    for i, n in enumerate(["voice-service", "livekit-voice-agent"]):
        ctn(i, 280, n)
    for i, n in enumerate(["search-worker", "catalog-worker", "ai-idol-worker", "ai-idol-beat"]):
        ctn(i, 355, n)
    for i, n in enumerate(["ai-idol-control-worker", "ai-idol-broadcast-worker"]):
        ctn(i, 410, n)
    for i, n in enumerate(["neo4j", "chromadb", "redis"]):
        ctn(i, 485, n)

    d.v(VX + 40, 600, 300, 20, "<i>Docker volume</i>", TEXT)
    for i, n in enumerate(["caddy_data", "neo4j_data", "chroma_data", "redis_data", "uploads_data", "ai_idol_storage"]):
        d.v(VX + 40 + i * 115, 625, 105, 60, n, DB.replace("fontSize=12;", "fontSize=11;"))

    # Client -> caddy
    d.e([(220, 186), (cols[0], 186)], "HTTPS (443)", lx=226, ly=173)
    # VPS -> LiveKit
    d.e([(VX, 640), (220, 640)], "HTTPS API,<br>WebRTC", style=DASH, lx=228, ly=612)

    # Hệ thống bên ngoài
    EX = 1185
    ext = [("GitHub Container Registry", "docker pull [HTTPS]", DASH),
           ("MongoDB Atlas", "MongoDB driver (TLS)", DASH),
           ("Nhà cung cấp LLM", "HTTPS", DASH),
           ("Cloudflare R2", "S3 API (HTTPS)", DASH),
           ("Payment gateway", "HTTPS, webhook", BOTH),
           ("Gmail SMTP", "SMTP (TLS)", DASH),
           ("OAuth provider", "HTTPS", DASH),
           ("Tavily", "HTTPS", DASH),
           ("Mạng xã hội", "RTMP", DASH)]
    for i, (name, proto, st) in enumerate(ext):
        y = 45 + i * 78
        d.v(EX, y, 200, 55, f"«cloud service»<br><b>{name}</b>", EXT)
        d.e([(VX + 760, y + 28), (EX, y + 28)], proto, style=st, lx=VX + 768, ly=y + 16)
    return d


ALL = [("Hinh_3.109_So_do_boi_canh_he_thong_theo_mo_hinh_C4_muc_1", muc1),
       ("Hinh_3.110_So_do_kien_truc_tong_the", tongthe),
       ("Hinh_3.111_So_do_container_theo_mo_hinh_C4_muc_2", muc2),
       ("Hinh_3.112_So_do_trien_khai", trienkhai)]
VIEWER = "https://viewer.diagrams.net/js/viewer-static.min.js"

if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    sizes = {}
    for fname, fn in ALL:
        xml, (W, H) = fn().xml()
        open(os.path.join(out, fname + ".drawio"), "w", encoding="utf-8").write(xml)
        cfg = {"xml": xml, "toolbar": "", "nav": False, "resize": False, "border": 0, "zoom": 1, "highlight": "none"}
        page = ('<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;background:#fff}</style></head><body>'
                f'<div class="mxgraph" style="width:{W}px;height:{H}px" data-mxgraph="{html.escape(json.dumps(cfg))}"></div>'
                f'<script src="{VIEWER}"></script></body></html>')
        open(os.path.join(out, fname + ".html"), "w", encoding="utf-8").write(page)
        sizes[fname] = (W, H + 120)
    json.dump(sizes, open(os.path.join(out, "sizes.json"), "w"), indent=1)
    print(json.dumps(sizes))
