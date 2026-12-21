# -*- coding: utf-8 -*-
"""Sinh hai sơ đồ kiến trúc theo mô hình C4 (Simon Brown) dạng draw.io, nền trắng viền đen như các hình khác.

  Mức 1, System Context: người dùng, hệ thống SkinSyntaxVN và các hệ thống bên ngoài.
  Mức 2, Container: các khối chạy độc lập bên trong (đúng docker-compose*.yml, Caddyfile, nginx.conf).

Mỗi khối ghi tên, [loại: công nghệ] và một câu trách nhiệm; mỗi mũi tên ghi giao thức.
Toạ độ đặt tay, nét gấp vuông góc, chỗ hai nét buộc phải cắt nhau có cầu vượt (jumpStyle=arc).
Không ghi đè Hình 4.83. Chạy:
    python gen_kientruc_c4.py <thư_mục_ra>
    python render_drawio.py <thư_mục_ra> 2
"""
import html
import json
import os
import sys

sys.stdout.reconfigure(encoding="utf-8")

FONT = "fontFamily=Arial;fontSize=12;"
BOX = "rounded=1;arcSize=6;whiteSpace=wrap;html=1;fillColor=#FFFFFF;strokeColor=#000000;" + FONT
SYS = BOX + "strokeWidth=2;"
EXT = BOX + "dashed=1;dashPattern=6 3;"
DB = "shape=cylinder3;whiteSpace=wrap;html=1;boundedLbl=1;size=10;fillColor=#FFFFFF;strokeColor=#000000;" + FONT
FRAME = ("rounded=0;whiteSpace=wrap;html=1;fillColor=none;strokeColor=#000000;dashed=1;dashPattern=8 4;"
         "verticalAlign=top;align=left;spacingLeft=8;spacingTop=4;" + FONT)
ACTOR = ("shape=umlActor;verticalLabelPosition=bottom;verticalAlign=top;html=1;outlineConnect=0;"
         "fillColor=#FFFFFF;strokeColor=#000000;" + FONT)
EDGE = ("endArrow=block;endFill=1;endSize=7;html=1;rounded=0;strokeColor=#000000;jumpStyle=arc;jumpSize=10;"
        "fontFamily=Arial;fontSize=11;labelBackgroundColor=#FFFFFF;")
LINE = EDGE.replace("endArrow=block;endFill=1;", "endArrow=none;")
DOT = "ellipse;fillColor=#000000;strokeColor=#000000;"
TEXT = "text;html=1;align=left;verticalAlign=middle;" + FONT.replace("12", "11")


def lab(name, kind, desc=None):
    s = f"<b>{name}</b><br><font style='font-size:10px'>[{kind}]</font>"
    return s + (f"<br>{desc}" if desc else "")


class D:
    def __init__(self, w, h):
        self.w, self.h, self.cells, self.n = w, h, [], 2

    def _id(self):
        self.n += 1
        return f"c{self.n}"

    def v(self, x, y, w, h, value, style):
        self.cells.append(f'<mxCell id="{self._id()}" value="{html.escape(value)}" style="{style}" vertex="1" parent="1">'
                          f'<mxGeometry x="{x}" y="{y}" width="{w}" height="{h}" as="geometry"/></mxCell>')

    def e(self, pts, label="", style=EDGE, lx=None, ly=None):
        (sx, sy), (tx, ty), mid = pts[0], pts[-1], pts[1:-1]
        arr = "".join(f'<mxPoint x="{x}" y="{y}"/>' for x, y in mid)
        geo = (f'<mxGeometry relative="1" as="geometry"><mxPoint x="{sx}" y="{sy}" as="sourcePoint"/>'
               f'<mxPoint x="{tx}" y="{ty}" as="targetPoint"/>' + (f'<Array as="points">{arr}</Array>' if arr else "")
               + "</mxGeometry>")
        self.cells.append(f'<mxCell id="{self._id()}" value="" style="{style}" edge="1" parent="1">{geo}</mxCell>')
        if label:
            self.t(lx, ly, label)

    def t(self, x, y, text, w=None):
        w = w or 7 * max(len(s) for s in text.split("<br>")) + 10
        h = 16 * (text.count("<br>") + 1)
        self.v(x, y - h / 2, w, h, text, TEXT)

    def dot(self, x, y):
        self.v(x - 4, y - 4, 8, 8, "", DOT)

    def xml(self):
        body = "".join(self.cells)
        return ('<mxfile host="gen_kientruc_c4"><diagram name="Trang-1"><mxGraphModel dx="0" dy="0" grid="0" gridSize="10" '
                f'guides="1" page="0" pageWidth="{self.w}" pageHeight="{self.h}" math="0" shadow="0"><root>'
                '<mxCell id="0"/><mxCell id="1" parent="0"/>' + body + "</root></mxGraphModel></diagram></mxfile>"), (self.w, self.h)


def muc1():
    d = D(1000, 740)
    for cx, name, desc in [(260, "Khách hàng", "Mua hàng, xem livestream,<br>chat với Syna"),
                           (500, "Nhân viên", "Xử lý đơn, hỗ trợ chat,<br>dẫn livestream"),
                           (800, "Quản trị viên", "Quản lý hệ thống,<br>vận hành KOC ảo")]:
        d.v(cx - 15, 10, 30, 55, f"<b>{name}</b><br>{desc}", ACTOR)
    d.v(330, 230, 340, 100, lab("SkinSyntaxVN", "Hệ thống phần mềm",
                                "Website bán mỹ phẩm kèm trợ lý AI tư vấn da,<br>livestream bán hàng và KOC ảo"), SYS)
    d.e([(260, 125), (260, 190), (400, 190), (400, 230)])
    d.e([(500, 125), (500, 230)], "Dùng qua trình duyệt [HTTPS]", lx=508, ly=175)
    d.e([(800, 125), (800, 190), (600, 190), (600, 230)])

    d.v(20, 380, 960, 270, "Hệ thống bên ngoài", FRAME)
    d.e([(500, 330), (500, 380)], "Gọi API, đọc ghi dữ liệu, gửi email<br>[HTTPS, MongoDB, SMTP]", lx=508, ly=355)
    d.e([(245, 40), (150, 40), (150, 420)], "Xem, phát live<br>[WebRTC]", lx=35, ly=260)
    ext = [("LiveKit Cloud", "Truyền hình và tiếng<br>livestream (WebRTC)"), ("MongoDB Atlas", "Lưu dữ liệu<br>nghiệp vụ"),
           ("Nhà cung cấp LLM", "Gemini, Groq, OpenAI"), ("Cloudflare R2", "Lưu video phiên live<br>và video KOC ảo"),
           ("Cổng thanh toán", "VNPay, đối soát SePay"),
           ("Gmail SMTP", "Gửi OTP và email"), ("OAuth xã hội", "Đăng nhập Google,<br>Facebook"),
           ("Mạng xã hội", "Phát live KOC ảo qua<br>RTMP lên YouTube,<br>TikTok, Facebook"),
           ("Tìm kiếm web", "Tavily, tra cứu thông tin<br>mới cho chatbot")]
    for i, (name, desc) in enumerate(ext):
        row, col = (0, i) if i < 5 else (1, i - 5)
        x, y = 35 + (95 if row else 0) + col * 190, 420 + row * 115
        d.v(x, y, 170, 95, lab(name, "Hệ thống ngoài", desc), EXT)
    return d


def muc2():
    d = D(1200, 1160)
    FR = FRAME.replace("align=left;spacingLeft=8;", "align=right;spacingRight=8;")
    d.v(525, 10, 30, 55, "<b>Người dùng</b><br>(khách, nhân viên, quản trị)", ACTOR)
    d.v(35, 20, 210, 80, lab("LiveKit Cloud", "Hệ thống ngoài", "Truyền hình và tiếng live"), EXT)
    d.e([(525, 40), (245, 40)], "Xem và phát live [WebRTC]", lx=285, ly=26)

    d.v(20, 140, 900, 975, "<b>SkinSyntaxVN</b> [Hệ thống phần mềm]", FR)
    d.e([(540, 115), (540, 170)], "HTTPS", lx=548, ly=150)
    d.v(440, 170, 200, 60, lab("Caddy", "Container: reverse proxy", "Cấp chứng chỉ, kết thúc TLS"), BOX)
    d.e([(540, 230), (540, 280)], "HTTP", lx=548, ly=255)
    d.v(440, 280, 200, 60, lab("Nginx", "Container: web server", "Phục vụ file tĩnh, chuyển tiếp PHP"), BOX)
    d.e([(540, 340), (540, 400)], "FastCGI", lx=548, ly=370)
    d.v(340, 400, 400, 80, lab("PHP web app", "Container: PHP 8, MVC, BFF",
                               "Hiển thị trang, xử lý nghiệp vụ, điều phối gọi dịch vụ AI"), SYS)

    # Voice agent và Voice service (cột trái)
    d.v(35, 170, 210, 80, lab("Voice agent", "Container: Python, LiveKit Agents", "Đồng dẫn live bằng giọng nói"), BOX)
    d.e([(150, 170), (150, 100)], "WebRTC", lx=158, ly=122)
    d.e([(140, 250), (140, 300)], "HTTP", lx=148, ly=275)
    d.v(35, 300, 210, 80, lab("Voice service", "Container: Python, TTS", "Chuyển văn bản thành giọng nói"), BOX)
    d.e([(245, 190), (275, 190), (275, 680), (340, 680)], "HTTP", lx=238, ly=450)

    # Hệ thống ngoài bên phải
    X = 990
    d.v(X, 355, 190, 90, lab("Thanh toán, email, đăng nhập", "Hệ thống ngoài",
                             "VNPay, SePay, Gmail SMTP,<br>Google, Facebook OAuth"), EXT)
    d.e([(740, 410), (X, 410)], "HTTPS, SMTP", lx=775, ly=398)
    d.v(X, 460, 190, 135, lab("MongoDB Atlas", "Hệ thống ngoài", "Lưu dữ liệu nghiệp vụ"), EXT)
    d.e([(740, 470), (X, 470)], "MongoDB driver", lx=775, ly=458)
    d.v(X, 610, 190, 70, lab("Tìm kiếm web", "Hệ thống ngoài", "Tavily"), EXT)
    d.v(X, 695, 190, 185, lab("Nhà cung cấp LLM", "Hệ thống ngoài", "Gemini, Groq, OpenAI"), EXT)
    d.v(X, 905, 190, 80, lab("Cloudflare R2", "Hệ thống ngoài", "Lưu video live và KOC ảo"), EXT)
    d.v(X, 1005, 190, 90, lab("Mạng xã hội", "Hệ thống ngoài", "Phát live qua RTMP:<br>YouTube, TikTok, Facebook"), EXT)

    # Dịch vụ lõi
    d.e([(470, 480), (470, 640)])
    d.t(478, 490, "HTTP/JSON, SSE", w=110)
    d.e([(720, 480), (720, 640)])
    d.t(728, 490, "HTTP/JSON", w=75)
    d.v(40, 630, 215, 100, lab("Search worker, Catalog worker", "Container: Python",
                               "Đồng bộ chỉ mục tìm kiếm<br>và danh mục"), BOX)
    d.v(340, 640, 240, 80, lab("AI service", "Container: Python, Flask, LangGraph",
                               "Chatbot Syna, RAG, tìm kiếm, gợi ý"), BOX)
    d.v(660, 640, 240, 80, lab("KOC ảo service", "Container: Python, Flask",
                               "Quản lý chiến dịch, kịch bản, video"), BOX)
    d.e([(700, 720), (700, 760)])
    d.t(622, 740, "Giao việc<br>qua Redis", w=75)
    d.v(640, 760, 110, 80, lab("Celery worker", "Container: Celery", "Tác vụ nền, lịch"), BOX)
    d.e([(750, 800), (790, 800)])
    d.t(752, 748, "HTTP", w=40)
    d.v(790, 760, 115, 80, lab("Agent kịch bản", "Container: CrewAI", "Viết, duyệt kịch bản"), BOX)

    # Mongo: workers, AI, KOC
    d.e([(150, 630), (150, 505), (X, 505)])
    d.e([(510, 640), (510, 530), (X, 530)])
    d.e([(840, 640), (840, 555), (X, 555)])
    # LLM, Tavily
    d.e([(540, 640), (540, 585), (950, 585), (950, 703), (X, 703)])
    d.t(790, 573, "HTTPS", w=45)
    d.e([(575, 640), (575, 625), (X, 625)])
    d.t(790, 613, "HTTPS", w=45)
    d.e([(900, 718), (X, 718)])
    d.t(925, 730, "HTTPS", w=45)
    d.e([(905, 800), (X, 800)])
    d.t(925, 812, "HTTPS", w=45)
    # R2, mạng xã hội
    d.e([(715, 840), (715, 950), (X, 950)])
    d.t(790, 938, "S3 API", w=55)
    d.e([(740, 840), (740, 1050), (X, 1050)])
    d.t(790, 1038, "RTMP", w=45)

    # Kho dữ liệu
    for x, name, kind, desc in [(50, "Redis", "Container: cache", "Cache, hàng đợi"),
                                (290, "Neo4j", "Container: đồ thị", "Thành phần, sản phẩm"),
                                (530, "ChromaDB", "Container: vector", "Vector cho RAG")]:
        d.v(x, 1010, 160, 85, lab(name, kind, desc), DB)
    # Workers
    d.e([(110, 730), (110, 1010)])
    d.e([(150, 730), (150, 860), (340, 860), (340, 1010)])
    d.e([(210, 730), (210, 830), (540, 830), (540, 1010)])
    # AI
    d.e([(360, 720), (360, 930), (170, 930), (170, 1010)])
    d.e([(400, 720), (400, 1010)])
    d.e([(575, 720), (575, 1010)])
    # Celery
    d.e([(670, 840), (670, 1010)])
    d.e([(690, 840), (690, 975), (200, 975), (200, 1010)])
    # PHP, Voice agent -> Redis
    d.e([(245, 230), (315, 230), (315, 905), (80, 905), (80, 1010)])
    d.e([(340, 455), (315, 455)], style=LINE)
    d.dot(315, 455)
    return d


ALL = [("Nhap_So_do_boi_canh_he_thong_C4_muc_1", muc1), ("Nhap_So_do_container_C4_muc_2", muc2)]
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
        sizes[fname] = (W, H)
    json.dump(sizes, open(os.path.join(out, "sizes.json"), "w"), indent=1)
    print(json.dumps(sizes))
