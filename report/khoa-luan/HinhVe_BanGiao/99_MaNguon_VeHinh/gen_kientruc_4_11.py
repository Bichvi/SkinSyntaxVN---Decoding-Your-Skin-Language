# -*- coding: utf-8 -*-
"""Vẽ lại Hình 4.11a, 4.11b, 4.11c (mục 4.3.1) theo kiến trúc phân tầng.

Bốn cột tầng từ trái sang phải: Frontend, Backend PHP, AI Service (Flask), Data layer.
Mỗi database là một hình trụ riêng. Số trong vòng tròn đen khớp với thứ tự bước trong phần chữ.
Nét đứt là nhánh cache miss, fallback hoặc nhánh điều kiện.
Chạy: python gen_kientruc_4_11.py <thư_mục_ra> [tên_hình ...]"""
import os
import sys

from matplotlib.patches import Circle, Rectangle

from diagram import Diagram, ACT, FS

NAMES = ["Frontend", "Backend PHP", "AI Service (Flask)", "Data layer"]


def lanes(d, widths, top, bottom=0.2, head=0.55, left=0.2):
    """Cột tầng có độ rộng riêng; trả về tâm từng cột."""
    xs, x0 = [], left
    for name, w in zip(NAMES, widths):
        d.ax.add_patch(Rectangle((x0, bottom), w, top - bottom, fill=False, ec="#333333", lw=0.9))
        d.ax.add_patch(Rectangle((x0, top - head), w, head, fc="#f5f5f5", ec="#333333", lw=0.9))
        d.ax.text(x0 + w / 2, top - head / 2, name, ha="center", va="center", fontsize=FS + 0.5, weight="bold")
        xs.append(x0 + w / 2)
        x0 += w
    return xs


def badge(d, x, y, n):
    d.ax.add_patch(Circle((x, y), 0.19, fc="black", ec="black", zorder=6))
    d.ax.text(x, y - 0.01, str(n), ha="center", va="center", fontsize=FS - 1, color="white", weight="bold", zorder=7)


def dot(d, x, y):
    d.ax.add_patch(Circle((x, y), 0.07, fc="black", ec="black", zorder=5))


def note(d, x, y, text, ha="left", va="bottom"):
    d.ax.text(x, y, text, fontsize=FS - 1, ha=ha, va=va, linespacing=1.15,
              bbox=dict(fc="white", ec="none", pad=0.6), zorder=5)


# ---------------------------------------------------------------- 4.11a
def fig_a():
    d = Diagram(16.0, 13.0)
    FE, PHP, AI, DB = lanes(d, [3.9, 3.9, 3.9, 3.9], top=12.8)
    d.box("q", FE, 11.3, "Customer nhập query\n(trang tìm kiếm)", w=3.2, h=0.9)
    d.box("res", FE, 2.95, "Trang kết quả\n+ khối gợi ý", w=3.2, h=0.9)
    d.box("ctl", PHP, 11.3, "SanPhamController\nchuẩn hóa query, filter\ndid you mean", w=3.3, h=1.0)
    d.box("cat", PHP, 9.8, "Catalog search\n(CacheService)", w=3.3, h=0.9)
    d.dec("dec", PHP, 8.2, "Trang 1\n< 4 kết quả?", w=2.2, h=1.1)
    d.box("bld", PHP, 2.95, "SearchFallbackBuilder\nhydrate, lọc visible, reason text\nlỗi: best seller fallback",
          w=3.3, h=1.1)
    d.box("ss", AI, 8.2, "Search Service\nPOST /api/search/recommend", w=3.3, h=0.8)
    d.box("it", AI, 6.9, "Intent parser\n(brand, category, skin type)", w=3.3, h=0.7)
    d.frame(8.2, 3.95, 11.7, 6.3, "Retrieval song song (timeout)")
    d.box("sem", AI, 5.4, "Semantic: BM25 + query embedding\nhợp nhất bằng RRF", w=3.3, h=0.75)
    d.box("tr", 8.95, 4.45, "Trending", w=1.4, h=0.6)
    d.box("gr", 10.78, 4.45, "Graph branches", w=1.75, h=0.6)
    d.box("rk", AI, 2.95, "Ranker: trọng số, CTR, co-purchase\ncross-encoder rerank, dedupe", w=3.3, h=0.85)
    d.db("mg", DB, 11.6, "MongoDB", w=2.2, h=1.1, style=ACT)
    d.db("rd", DB, 9.6, "Redis", w=2.2, h=1.4, style=ACT)
    d.db("ch", DB, 5.4, "ChromaDB", w=2.2, h=1.1, style=ACT)
    d.db("neo", DB, 4.2, "Neo4j", w=2.2, h=1.1, style=ACT)

    d.line([(3.75, 11.3), (4.4, 11.3)]); badge(d, 4.07, 11.62, 1)
    d.line([(PHP, 10.8), (PHP, 10.25)])
    d.line([(7.7, 9.6), (12.75, 9.6)]); badge(d, 8.25, 9.6, 2)
    note(d, 8.55, 9.66, "GET, SET catalog key (hit: dùng ngay)")
    d.line([(7.7, 10.05), (8.4, 10.05), (8.4, 11.6), (12.75, 11.6)], dashed=True)
    note(d, 8.55, 11.66, "cache miss: query collection san_pham")
    d.line([(PHP, 9.35), (PHP, 8.75)])
    d.line([(4.95, 8.2), (FE, 8.2), (FE, 3.4)], dashed=True)
    note(d, 2.35, 8.27, "Không: render kết quả catalog")
    d.line([(7.15, 8.2), (8.3, 8.2)]); badge(d, 7.72, 8.52, 3)
    note(d, 7.35, 8.1, "Có", va="top")
    d.line([(11.6, 8.4), (12.2, 8.4), (12.2, 9.1), (12.75, 9.1)])
    badge(d, 12.25, 8.0, 4); note(d, 12.5, 8.0, "GET cache key\n(hit: trả ngay, sang bước 9)", va="center")
    badge(d, 12.25, 7.25, 8); note(d, 12.5, 7.25, "SET cache key\nkhi không degraded", va="center")
    d.line([(AI, 7.8), (AI, 7.25)], dashed=True); badge(d, 10.3, 7.52, 5)
    note(d, 10.55, 7.52, "cache miss", va="center")
    d.line([(AI, 6.55), (AI, 6.3)]); badge(d, 10.45, 6.43, 6)
    d.line([(11.6, 5.4), (12.75, 5.4)]); note(d, 11.68, 5.45, "vector search")
    d.line([(11.655, 4.45), (12.75, 4.45)]); note(d, 11.72, 4.5, "Cypher")
    d.line([(AI, 3.95), (AI, 3.375)]); badge(d, 10.3, 3.66, 7)
    d.line([(8.3, 2.95), (7.7, 2.95)]); badge(d, 8.0, 3.27, 8)
    d.line([(PHP, 2.4), (PHP, 1.0), (15.5, 1.0), (15.5, 11.6), (14.95, 11.6)])
    badge(d, 6.4, 1.0, 9); note(d, 6.7, 1.06, "hydrate product ID từ MongoDB")
    d.line([(4.4, 2.95), (3.75, 2.95)]); badge(d, 4.07, 3.27, 9)
    return d


# ---------------------------------------------------------------- 4.11b
def fig_b():
    d = Diagram(17.0, 12.2)
    FE, PHP, AI, DB = lanes(d, [3.2, 5.6, 4.2, 3.6], top=12.0, bottom=0.9)    # 0.2|3.4|9.0|13.2|16.8
    d.ymin = 0.7
    PR = PHP + 1.8                                                 # mép phải các ô PHP (w=3.6)
    d.box("fe", FE, 10.5, "Customer mở\ntrang chủ", w=2.8, h=0.9)
    d.box("out", FE, 1.9, "Trang chủ: For you,\nTop rated, khối graph", w=2.8, h=1.0)
    d.box("ctl", PHP, 10.5, "HomeController\nskin profile, tín hiệu search,\nview, cart, purchase (session)", w=3.6, h=1.1)
    d.box("cb", PHP, 8.6, "ContentBasedRecommender\nAdaptive Hybrid: TF-IDF vector\n+ skin score, budget score",
          w=3.6, h=1.1)
    d.box("sim", PHP, 6.9, "Simple Recommender\nWeighted Rating", w=3.6, h=0.8)
    d.box("cli", PHP, 5.2, "HomeGraphRecommender\n(HomeRecommendClient)", w=3.6, h=0.8)
    d.box("fb", PHP, 3.6, "Fallback graph: nhóm rỗng\nlấy sản phẩm từ catalog", w=3.6, h=0.8)
    d.box("hy", PHP, 1.9, "Hydrate sản phẩm\ndựng why-fit, section", w=3.6, h=0.9)
    d.box("hs", AI, 5.2, "Home Service\nPOST /api/home/recommend\nscore seen, skin, concern", w=3.6, h=1.1)
    d.db("rd", DB, 6.7, "Redis\ncandidate cache", w=2.4, h=1.2, style=ACT)
    d.db("neo", DB, 4.3, "Neo4j", w=2.4, h=1.1, style=ACT)
    d.db("mg", DB, 2.6, "MongoDB", w=2.4, h=1.4, style=ACT)
    L = DB - 1.2                                                   # mép trái hình trụ

    # 1. thu thập context
    d.line([(3.2, 10.5), (PHP - 1.8, 10.5)]); badge(d, 3.6, 10.82, 1)
    d.line([(PR, 10.7), (16.45, 10.7), (16.45, 2.6), (DB + 1.2, 2.6)])
    note(d, 9.3, 10.76, "đọc skin profile, lịch sử mua")
    # 2. Adaptive Hybrid
    d.line([(PHP, 9.95), (PHP, 9.15)]); badge(d, PHP + 0.3, 9.55, 2)
    # 3. cold start
    d.line([(PHP, 8.05), (PHP, 7.3)], dashed=True); badge(d, PHP + 0.3, 7.68, 3)
    note(d, PHP + 0.6, 7.68, "không có vector hợp lệ", va="center")
    d.line([(PR, 8.6), (8.6, 8.6), (8.6, 5.4), (PR, 5.4)]); note(d, 8.05, 8.66, "có vector")
    d.line([(PHP, 6.5), (PHP, 5.6)])
    # 4. Home Service
    d.line([(PR, 5.0), (AI - 1.8, 5.0)]); badge(d, 8.75, 5.0, 4)
    d.line([(AI + 1.8, 5.45), (12.95, 5.45), (12.95, 6.7), (L, 6.7)])
    note(d, 12.85, 5.95, "GET, SET", ha="right")
    d.line([(AI + 1.8, 4.95), (12.95, 4.95), (12.95, 4.3), (L, 4.3)], dashed=True)
    note(d, 12.85, 4.6, "cache miss:\nCypher", ha="right", va="top")
    d.line([(AI, 4.65), (AI, 3.6), (PR, 3.6)]); note(d, 9.2, 3.66, "JSON: seen, skin, concern")
    # 5. fallback graph
    d.line([(PR, 3.35), (L, 3.35)], dashed=True); badge(d, 8.6, 3.35, 5)
    d.line([(PHP, 3.2), (PHP, 2.35)])
    # 6. hydrate và render
    d.line([(PR, 2.15), (L, 2.15)]); badge(d, 8.6, 2.15, 6); note(d, 9.2, 2.21, "hydrate product ID")
    d.line([(PHP - 1.8, 1.9), (3.2, 1.9)]); badge(d, 3.6, 2.22, 6)
    return d


# ---------------------------------------------------------------- 4.11c
def fig_c():
    d = Diagram(19.0, 12.6)
    FE, PHP, AI, DB = lanes(d, [3.2, 5.6, 4.2, 5.6], top=12.4, bottom=1.4)    # 0.2|3.4|9.0|13.2|18.8
    d.ymin = 1.2
    PL, PR = PHP - 2.0, PHP + 2.0                                  # ô PHP rộng 4.0
    AL, AR = AI - 1.8, AI + 1.8
    XS, XM = 15.0, 17.4                                          # cột Redis/Neo4j/ChromaDB, cột MongoDB
    # hàng Routine
    d.box("f1", FE, 10.6, "Form gợi ý\nroutine", w=2.8, h=1.0)
    d.box("p1", PHP, 10.6, "Routine engine (GoiYContentBased)\nchấm điểm theo bước skincare\nprimary + alternatives, session cache",
          w=4.0, h=1.3)
    d.box("a1", AI, 9.2, "AI service (tùy chọn)\nchỉ khi AI_GOIY_SYNC_AI=1", w=3.6, h=0.8)
    # hàng Similar
    d.box("f2", FE, 6.6, "Trang chi tiết\nsản phẩm", w=2.8, h=1.0)
    d.box("p2", PHP, 6.6, "SanPhamController\nhydrate, bỏ sản phẩm ẩn\n< 2 sản phẩm: bổ sung catalog", w=4.0, h=1.3)
    d.box("a2", AI, 6.6, "SimilarProductsService\nGET /api/products/{id}/similar\nrank, brand cap, limit", w=3.6, h=1.3)
    # hàng Flash Sale
    d.box("f3", FE, 2.6, "Khối Flash Sale\n(trang chủ)", w=2.8, h=1.0)
    d.box("p3", PHP, 2.6, "PersonalizedDealRanker\nsắp xếp lại theo context\ngiữ giá campaign, lỗi: baseline",
          w=4.0, h=1.3)
    # Data layer
    d.db("rd", XS, 8.0, "Redis", w=2.2, h=1.1, style=ACT)
    d.db("neo", XS, 6.6, "Neo4j", w=2.2, h=1.1, style=ACT)
    d.db("ch", XS, 5.15, "ChromaDB", w=2.2, h=1.1, style=ACT)
    d.db("mg", XM, 6.6, "MongoDB", w=1.9, h=9.4, style=ACT)
    ML = XM - 0.95

    # 1. xác định loại gợi ý: ba đầu vào
    for y in (10.6, 6.6, 2.6):
        d.line([(3.2, y + 0.25), (PL, y + 0.25)]); badge(d, 3.75, y + 0.57, 1)
        d.line([(PL, y - 0.25), (3.2, y - 0.25)])
    # 2. routine
    d.line([(PR, 10.85), (ML, 10.85)]); badge(d, 8.55, 10.85, 2); note(d, 9.2, 10.91, "đọc catalog, skin profile")
    d.line([(PR, 10.2), (AI, 10.2), (AI, 9.6)], dashed=True); badge(d, AI + 0.3, 9.9, 2)
    # 3. similar: gọi service, kiểm tra cache
    d.line([(PR, 6.9), (AL, 6.9)]); badge(d, 8.5, 7.22, 3)
    d.line([(AR, 7.0), (13.45, 7.0), (13.45, 8.0), (XS - 1.1, 8.0)]); badge(d, 13.45, 7.5, 3)
    note(d, 12.85, 7.33, "GET, SET", ha="right")
    # 4. similar: truy vấn khi miss
    d.line([(AR, 6.5), (XS - 1.1, 6.5)], dashed=True); badge(d, 13.65, 6.5, 4)
    note(d, 13.0, 6.56, "miss")
    d.line([(AR, 6.1), (13.45, 6.1), (13.45, 5.15), (XS - 1.1, 5.15)], dashed=True); badge(d, 13.45, 5.6, 4)
    note(d, 13.2, 5.6, "Neo4j lỗi", ha="right", va="center")
    # 5. lọc similar
    d.line([(AL, 6.3), (PR, 6.3)]); badge(d, 8.5, 5.98, 5)
    d.line([(PHP, 5.95), (PHP, 4.4), (ML, 4.4)]); badge(d, PHP + 0.35, 4.4, 5)
    note(d, 9.2, 4.46, "hydrate product ID")
    # 6. flash sale
    d.line([(PR, 2.85), (ML, 2.85)]); badge(d, 8.55, 2.85, 6); note(d, 9.2, 2.91, "campaign items, context người dùng")
    return d


FIGS = {
    "Hinh_4.11a_Kien_truc_tim_kiem_va_hybrid_retrieval": fig_a,
    "Hinh_4.11b_Kien_truc_recommendation_trang_chu": fig_b,
    "Hinh_4.11c_Kien_truc_goi_y_routine_similar_va_Flash_Sale": fig_c,
}

if __name__ == "__main__":
    out = sys.argv[1] if len(sys.argv) > 1 else "."
    os.makedirs(out, exist_ok=True)
    only = sys.argv[2:] or list(FIGS)
    for name in only:
        FIGS[name]().save(os.path.join(out, name + ".png"))
    print("xong", out)
