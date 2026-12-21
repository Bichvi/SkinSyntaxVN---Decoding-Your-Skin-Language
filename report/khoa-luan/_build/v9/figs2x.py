"""Hinh tong quat chuong 2: phan loai RS, RAG, BFF. svg + drawio."""
import os
from xml.sax.saxutils import escape
OUT = os.path.dirname(os.path.abspath(__file__)) + "/fig2x"
H = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan\HinhVe_BanGiao\06_SoDo_LyThuyet_KienTruc"
os.makedirs(OUT, exist_ok=True)


class C:
    def __init__(s, w, h):
        s.w, s.h, s.v, s.d, s.n, s.b = w, h, [], [], 1, {}

    def box(s, k, x, y, w, h, t, fill="#FFFFFF", fs=14, bold=False, dash=False):
        s.b[k] = (x, y, w, h)
        L = t.split("\n")
        s.v.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{fill}" stroke="#333" stroke-width="1.3"{" stroke-dasharray=" + chr(34) + "6 4" + chr(34) if dash else ""}/>')
        y0 = y + h / 2 - (len(L) - 1) * fs * .62 + fs * .36
        if dash:
            y0 = y + 19
        for i, l in enumerate(L):
            s.v.append(f'<text x="{x + w / 2 if not dash else x + 10}" y="{y0 + i * fs * 1.24:.1f}" font-size="{fs}" text-anchor="{"middle" if not dash else "start"}"{" font-weight=" + chr(34) + "bold" + chr(34) if bold else ""}>{escape(l)}</text>')
        s.n += 1
        s.d.append(f'<mxCell id="{k}" value="{escape(t).replace(chr(10), "&lt;br&gt;")}" style="rounded=0;whiteSpace=wrap;html=1;fillColor={fill};strokeColor=#333333;fontSize={fs};{"fontStyle=1;" if bold else ""}{"dashed=1;verticalAlign=top;align=left;spacingLeft=8;" if dash else ""}" vertex="1" parent="1"><mxGeometry x="{x}" y="{y}" width="{w}" height="{h}" as="geometry"/></mxCell>')

    def line(s, pts, arrow=True, label="", lp=None):
        s.v.append(f'<polyline points="{" ".join(f"{x},{y}" for x, y in pts)}" fill="none" stroke="#222" stroke-width="1.3"{" marker-end=" + chr(34) + "url(#a)" + chr(34) if arrow else ""}/>')
        if label:
            s.v.append(f'<text x="{lp[0]}" y="{lp[1]}" font-size="12" text-anchor="middle">{escape(label)}</text>')
        s.n += 1
        P = "".join(f'<mxPoint x="{x}" y="{y}"/>' for x, y in pts[1:-1])
        s.d.append(f'<mxCell id="e{s.n}" value="{escape(label)}" style="endArrow={"block" if arrow else "none"};endFill=1;html=1;rounded=0;strokeColor=#222222;fontSize=12;" edge="1" parent="1"><mxGeometry relative="1" as="geometry"><mxPoint x="{pts[0][0]}" y="{pts[0][1]}" as="sourcePoint"/><mxPoint x="{pts[-1][0]}" y="{pts[-1][1]}" as="targetPoint"/><Array as="points">{P}</Array></mxGeometry></mxCell>')

    def save(s, fn, dn):
        open(f"{OUT}/{fn}.svg", "w", encoding="utf-8").write(f'<svg xmlns="http://www.w3.org/2000/svg" width="{s.w}" height="{s.h}" font-family="Arial"><defs><marker id="a" markerWidth="9" markerHeight="8" refX="8" refY="4" orient="auto"><path d="M0,0 L9,4 L0,8 z"/></marker></defs><rect width="100%" height="100%" fill="white"/>{"".join(s.v)}</svg>')
        open(f"{H}/{dn}.drawio", "w", encoding="utf-8").write(f'<mxfile host="app.diagrams.net"><diagram name="{fn}" id="{fn}"><mxGraphModel page="1" pageWidth="{s.w}" pageHeight="{s.h}"><root><mxCell id="0"/><mxCell id="1" parent="0"/>{"".join(s.d)}</root></mxGraphModel></diagram></mxfile>')


c = C(1000, 330)
c.box("r", 370, 15, 260, 42, "Recommender System", "#FFFFFF", 16, True)
G = [("Content-based", ["TF-IDF", "Embedding"]), ("Collaborative Filtering", ["k-Nearest Neighbors", "Matrix Factorization", "BPR"]), ("Knowledge-based", ["Constraint-based", "Case-based"]), ("Graph-based", ["Path-based", "Graph embedding"]), ("Hybrid", ["Weighted", "Switching", "Cascade"])]
xs = [15 + i * 196 for i in range(5)]
c.line([(500, 57), (500, 76)], False)
c.line([(xs[0] + 92, 76), (xs[4] + 92, 76)], False)
for i, (g, L) in enumerate(G):
    x = xs[i]
    c.line([(x + 92, 76), (x + 92, 94)], False)
    c.box(f"g{i}", x, 94, 184, 40, g, "#FFFFFF", 14, True)
    for j, t in enumerate(L):
        y = 156 + j * 52
        c.box(f"g{i}{j}", x + 22, y, 162, 38, t, "#FFFFFF", 13)
        c.line([(x + 9, y + 19), (x + 22, y + 19)], False)
    c.line([(x + 9, 134), (x + 9, 156 + (len(L) - 1) * 52 + 19)], False)
c.save("rs", "Hinh_2.1_Phan_loai_Recommender_System")

c = C(1000, 360)
c.box("z1", 10, 10, 980, 130, "Indexing", "#FFFFFF", 14, True, True)
c.box("z2", 10, 155, 980, 195, "Retrieval và Generation", "#FFFFFF", 14, True, True)
for i, t in enumerate(("Tài liệu nguồn", "Chia đoạn\n(chunking)", "Embedding", "Vector database")):
    c.box(f"i{i}", 40 + i * 240, 50, 180, 60, t)
    if i:
        c.line([(40 + (i - 1) * 240 + 180, 80), (40 + i * 240, 80)])
c.box("q", 40, 200, 150, 60, "Câu hỏi")
c.box("e", 235, 200, 150, 60, "Embedding\ncâu hỏi")
c.box("r", 430, 200, 150, 60, "Retriever\n(top-k đoạn)")
c.box("p", 625, 200, 150, 60, "Prompt\n= câu hỏi + đoạn")
c.box("l", 820, 200, 140, 60, "LLM")
c.box("a", 820, 290, 140, 46, "Câu trả lời", "#FFFFFF")
for a, b in (("q", "e"), ("e", "r"), ("r", "p"), ("p", "l")):
    A, B = c.b[a], c.b[b]
    c.line([(A[0] + A[2], 230), (B[0], 230)])
c.line([(890, 260), (890, 290)])
c.line([(850, 110), (850, 172), (505, 172), (505, 200)], True)
c.save("rag", "Hinh_2.2_Retrieval_Augmented_Generation")

c = C(900, 260)
c.box("w", 20, 30, 150, 60, "Web client", "#FFFFFF")
c.box("m", 20, 160, 150, 60, "Client khác", "#FFFFFF")
c.box("b1", 290, 30, 180, 60, "BFF cho web", "#FFFFFF", 14, True)
c.box("b2", 290, 160, 180, 60, "BFF cho client khác", "#FFFFFF", 14, True)
for i, t in enumerate(("Dịch vụ A", "Dịch vụ B", "Dịch vụ C")):
    c.box(f"s{i}", 640, 15 + i * 82, 200, 56, t)
c.line([(170, 60), (290, 60)]); c.line([(170, 190), (290, 190)])
for y0 in (60, 190):
    for i in range(3):
        c.line([(470, y0), (640, 43 + i * 82)])
c.save("bff", "Hinh_2.4_Backend_for_Frontend")
