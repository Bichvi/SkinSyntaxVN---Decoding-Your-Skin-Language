# -*- coding: utf-8 -*-
"""Vẽ lại Hình 4.83 (kiến trúc tổng thể) cho gọn và đúng với docker-compose, Caddyfile, nginx.conf.

Khác bản cũ trong figs2.py (fig_3_13):
  - Bỏ thanh nối dữ liệu chung; mỗi dịch vụ chỉ nối tới kho nó thật sự dùng:
      PHP: MongoDB, Redis | AI Service + worker: cả bốn kho | Syna: MongoDB, Redis, ChromaDB | CrewAI: không kho nào.
    MongoDB và Redis dùng chung một đường gom vì cả ba dịch vụ đều dùng cả hai; chấm đen là điểm rẽ nhánh.
  - Thêm LiveKit vào dịch vụ bên ngoài (PHP dùng cho livestream).
  - Bố cục ba tầng từ trên xuống, không có đường cắt nhau; khung trắng viền đen như các hình khác.
Không ghi đè hình cũ. Chạy: python gen_kientruc_gon.py <thư_mục_ra>"""
import os
import sys

from matplotlib.patches import Circle

from diagram import Diagram, ACT, NOTE

NAME = "Hinh_4.83_So_do_kien_truc_tong_the_gon"


def dot(d, x, y):
    d.ax.add_patch(Circle((x, y), 0.08, fc="black", ec="black", zorder=5))


def seg(d, pts):
    for p, q in zip(pts[:-1], pts[1:]):
        d.ax.plot([p[0], q[0]], [p[1], q[1]], color="black", lw=0.9, solid_capstyle="butt")


def build():
    d = Diagram(14.3, 13.0)
    W = ACT
    # ---------- khung các tầng ----------
    d.frame(0.2, 10.2, 3.0, 12.8, "Người dùng")
    d.frame(3.3, 10.2, 8.6, 12.8, "Cổng vào")
    d.frame(8.9, 10.2, 14.1, 12.8, "Dịch vụ bên ngoài")
    d.frame(0.2, 4.7, 14.1, 9.7, "Tầng ứng dụng")
    d.frame(0.2, 0.2, 14.1, 4.3, "Tầng dữ liệu")

    # ---------- người dùng, cổng vào ----------
    d.box("br", 1.6, 11.35, "Trình duyệt\n(khách, nhân viên,\nquản trị)", w=2.3, h=1.2, style=NOTE)
    d.box("cd", 4.9, 11.35, "Caddy\n(HTTPS)", w=1.9, h=0.8)
    d.box("ng", 7.5, 11.35, "Nginx", w=1.8, h=0.8)

    # ---------- dịch vụ bên ngoài ----------
    ext = [(9.8, 11.85, "Nhà cung cấp\nLLM"), (11.5, 11.85, "Dịch vụ\nemail"), (13.2, 11.85, "Cổng đối soát\nSePay"),
           (10.65, 10.8, "LiveKit\n(livestream)"), (12.35, 10.8, "Cloudflare\nR2")]
    for i, (x, y, t) in enumerate(ext):
        d.box("x%d" % i, x, y, t, w=1.55, h=0.8, style=W)

    # ---------- tầng ứng dụng ----------
    d.box("php", 7.5, 8.8, "PHP Backend (MVC, BFF)", w=3.6, h=0.75)
    d.box("ai", 3.4, 7.0, "AI Service: chatbot LangGraph,\nSearch Service, Home Service\n+ Search worker, Catalog worker",
          w=5.6, h=1.3)
    d.box("syna", 11.4, 7.0, "Dịch vụ Syna - KOC ảo\n+ Celery worker, beat", w=3.6, h=1.0)
    d.box("crew", 12.4, 5.5, "Agent kịch bản\n(CrewAI)", w=2.6, h=0.8)

    # ---------- tầng dữ liệu ----------
    d.db("neo", 1.7, 1.35, "Neo4j", w=2.2, h=1.15, style=W)
    d.db("mg", 6.4, 3.25, "MongoDB Atlas", w=2.6, h=1.15, style=W)
    d.db("rd", 9.0, 3.25, "Redis", w=2.2, h=1.15, style=W)
    d.db("ch", 7.7, 1.35, "ChromaDB", w=2.4, h=1.15, style=W)

    # ---------- luồng yêu cầu ----------
    d.edge("br", "cd")
    d.edge("cd", "ng")
    d.line([(7.5, 10.95), (7.5, 9.175)])                        # Nginx -> PHP
    d.line([(5.7, 8.8), (3.4, 8.8), (3.4, 7.65)],                # PHP -> AI Service
           "HTTP nội bộ + X-Internal-Token", lpos=(3.5, 8.87))
    d.line([(9.3, 8.8), (11.4, 8.8), (11.4, 7.5)], "HTTP nội bộ", lpos=(9.55, 8.87))
    d.line([(12.4, 6.5), (12.4, 5.9)])                           # Syna -> CrewAI
    d.line([(13.4, 9.7), (13.4, 10.2)], dashed=True)              # gọi API ngoài
    d.label(12.0, 9.85, "gọi API ngoài", style="italic")

    # ---------- truy cập dữ liệu ----------
    yb = 5.05                                                     # đường gom tới MongoDB, Redis
    seg(d, [(5.4, 6.35), (5.4, yb), (9.9, yb), (9.9, 6.5)])     # AI ... Syna
    seg(d, [(7.5, 8.425), (7.5, yb)])                            # PHP
    dot(d, 7.5, yb)
    for x in (6.4, 9.0):
        dot(d, x, yb)
        d.line([(x, yb), (x, 3.25 + 0.575)])
    d.line([(1.7, 6.35), (1.7, 1.35 + 0.575)])                    # AI -> Neo4j
    d.line([(3.6, 6.35), (3.6, 1.35), (7.7 - 1.2, 1.35)])        # AI -> ChromaDB
    d.line([(10.6, 6.5), (10.6, 1.35), (7.7 + 1.2, 1.35)])       # Syna -> ChromaDB
    return d


if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    d = build()
    d.fig.savefig(os.path.join(out, NAME + ".svg"), facecolor="white")
    print("xong", out)
