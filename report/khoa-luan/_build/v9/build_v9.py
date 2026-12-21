"""V8 -> V9: viet lai chuong 1, 2; khao sat sang chuong 3; so do domain, CSDL; thuat ngu tieng Anh; ket qua do."""
import copy, io, json, os, re, sys
sys.stdout.reconfigure(encoding="utf-8")
from docx import Document
from docx.oxml import OxmlElement, parse_xml
from docx.oxml.ns import qn, nsdecls
from docx.text.paragraph import Paragraph
from PIL import Image
S = r"C:\Users\GIGABYTE\AppData\Local\Temp\claude\c7c23b4401594f00\890c5bf0-4f4a-4fc3-aff5-4b7579afcad5\scratchpad"
K = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan"
sys.path.insert(0, S + "/v8")
from ch12 import CH1, CH2
src8 = open(S + "/v8/build_v8.py", encoding="utf-8").read()
# dung lai cac ham dung chung cua build_v8 (khong chay phan than)
d = Document(K + r"\KLTN_BaoCao_8Chuong_V8.docx")
body = d.element.body
B = list(body.iterchildren())
MNS = "http://schemas.openxmlformats.org/officeDocument/2006/math"
txt = lambda e: "".join(x.text or "" for x in e.iter(qn("w:t")))
warn = []
ns = {}
for a, b in (("def char_edit", "# ================= tai lieu"), ("def swap(", "def img_before"), ("def mr(", "def eq_into"), ("def eq_into", "HEADS =")):
    exec(src8[src8.index(a):src8.index(b, src8.index(a))], globals())
EQ["P"] = Q("Precision@K = ") + F(Q("|Rel ∩ ") + SUB(Pn("Rec"), R("K")) + Q("|"), R("K"))
EQ["Rc"] = Q("Recall@K = ") + F(Q("|Rel ∩ ") + SUB(Pn("Rec"), R("K")) + Q("|"), Q("|Rel|"))

st = lambda e: (e.pPr.pStyle.val if e.tag == qn("w:p") and e.pPr is not None and e.pPr.pStyle is not None else "")
LAB = re.compile(r"^(Hình|Bảng) ([1-8])\.(\d+) ")
CAP0 = {}
for e in B:
    if st(e) in ("CaptionHinh", "CaptionBang"):
        m = LAB.match(txt(e))
        if m:
            CAP0[f"{m[1]} {m[2]}.{m[3]}"] = e
KEY = {}

# ---------- tai lieu tham khao ----------
refs = {}
for e in B:
    if e.tag == qn("w:p"):
        m = re.match(r"\[(\d+)\]\. ", txt(e))
        if m:
            refs[int(m[1])] = e
assert len(refs) == 66
ALIAS = {"HASAKI": "Hasaki (", "WebShop": "WebShop"}


def cite(t):
    def f(m):
        k = ALIAS.get(m[1], m[1])
        return f"[{next(n for n, p in refs.items() if k in txt(p))}]"
    t = re.sub(r"(?<![A-Za-z}])@([^@]+)@", f, t)
    return re.sub(r"\[\d+\](?:, \[\d+\])+", lambda m: ", ".join(f"[{x}]" for x in sorted({int(x) for x in re.findall(r"\d+", m[0])})), t)


# ---------- mau ----------
idx = {}
for i, e in enumerate(B):
    if st(e) in ("Heading1", "Heading2", "Heading3"):
        idx.setdefault(txt(e), i)
iH = lambda pre: next(i for t, i in idx.items() if t.startswith(pre))
H2T, H3T = B[iH("6.1  ")], B[iH("6.1.1 ")]
CONT = B[next(i for i in range(iH("6.1  "), len(B)) if st(B[i]) == "Content")]
BUL = B[next(i for i in range(iH("8.3.1 "), len(B)) if st(B[i]) == "Bullet")]
i57 = next(i for i, e in enumerate(B) if st(e).startswith("Caption") and txt(e).startswith("Bảng 5.8"))
CAPT, TBL = B[i57], B[i57 + 1]
SPC = next(B[i + 1] for i in range(h1_ if False else 975, len(B) - 1) if B[i].tag == qn("w:tbl") and B[i + 1].tag == qn("w:p") and not txt(B[i + 1]) and not list(B[i + 1].iter(qn("a:blip"))))
i51 = next(i for i, e in enumerate(B) if st(e).startswith("Caption") and txt(e).startswith("Hình 5.1 "))
FIGP, CAPF = B[i51 - 1], B[i51]
EQP = next(B[i] for i in range(iH("5.1.2"), len(B)) if B[i].tag == qn("w:p") and txt(B[i]).endswith("(5.1)"))
EQP = copy.deepcopy(EQP)
for x_ in ("H2T", "H3T", "CONT", "BUL", "CAPT", "TBL", "SPC", "FIGP", "CAPF"):
    globals()[x_] = copy.deepcopy(globals()[x_])
assert not txt(SPC)


def clean_bm(e):
    for x in list(e):
        if x.tag in (qn("w:bookmarkStart"), qn("w:bookmarkEnd")):
            e.remove(x)
    return e


def rich(p, t):
    """dat van ban co chi so duoi a_{b}."""
    set_text(p, "")
    r0 = p.find(qn("w:r"))
    parts = re.split(r"_\{([^}]+)\}", t)
    r0.find(qn("w:t")).text = parts[0]
    prev = r0
    for j, s in enumerate(parts[1:], 1):
        if not s:
            continue
        r = copy.deepcopy(r0)
        r.find(qn("w:t")).text = s
        r.find(qn("w:t")).set(qn("xml:space"), "preserve")
        if j % 2:
            pr = r.find(qn("w:rPr"))
            if pr is None:
                pr = OxmlElement("w:rPr"); r.insert(0, pr)
            v = OxmlElement("w:vertAlign"); v.set(qn("w:val"), "subscript"); pr.append(v)
        prev.addnext(r); prev = r


def mk_head(tpl, t):
    e = clean_bm(copy.deepcopy(tpl))
    for x in e.pPr.findall(qn("w:pageBreakBefore")):
        e.pPr.remove(x)
    set_text(e, t)
    return e


def mk_p(t, tpl=None):
    e = copy.deepcopy(tpl if tpl is not None else CONT)
    rich(e, cite(t))
    return e


def mk_cap(tpl, t, ch):
    e = clean_bm(copy.deepcopy(tpl))
    rs = [r for r in e.findall(qn("w:r"))]
    rs[-1].find(qn("w:t")).text = " " + t
    rs[-1].find(qn("w:t")).set(qn("xml:space"), "preserve")
    retag(e, ch)
    return e


def retag(e, ch):
    f = e.find(qn("w:fldSimple"))
    kind = "Hình" if st(e) == "CaptionHinh" else "Bảng"
    if f is not None:
        f.set(qn("w:instr"), f" SEQ {'Hinh' if kind == 'Hình' else 'Bang'}_{ch} \\* ARABIC ")
    else:
        for it in e.iter(qn("w:instrText")):
            it.text = re.sub(r"(SEQ (?:Hinh|Bang)_)\w+", rf"\g<1>{ch}", it.text or "")
    r = e.find(qn("w:r"))
    m = re.match(r"(Hình|Bảng) \w+\.", txt(e))
    char_edit(e, [(0, m.end(), f"{kind} {ch}.")])


def mk_tbl(head, rows, ws):
    e = copy.deepcopy(TBL)
    trs = e.findall(qn("w:tr"))
    hr, br = copy.deepcopy(trs[0]), copy.deepcopy(trs[1])
    for r in trs:
        e.remove(r)
    g = e.find(qn("w:tblGrid"))
    for c_ in list(g):
        g.remove(c_)
    for w in ws:
        c_ = OxmlElement("w:gridCol"); c_.set(qn("w:w"), str(w)); g.append(c_)

    def row(tpl, vals):
        r = copy.deepcopy(tpl)
        tcs = r.findall(qn("w:tc"))
        for x in tcs[1:]:
            r.remove(x)
        cells = [tcs[0]] + [copy.deepcopy(tcs[0]) for _ in vals[1:]]
        for a_, b_ in zip(cells, cells[1:]):
            a_.addnext(b_)
        for tc, v, w in zip(cells, vals, ws):
            tc.find(qn("w:tcPr")).find(qn("w:tcW")).set(qn("w:w"), str(w))
            rich(tc.find(qn("w:p")), cite(v))
        return r
    e.append(row(hr, head))
    for v in rows:
        e.append(row(br, v))
    return e


pid = [97000]


def mk_fig(path, w=None, h=None):
    e = copy.deepcopy(FIGP)
    pid[0] += 1
    for dp in e.iter(qn("wp:docPr")):
        dp.set("id", str(pid[0]))
    swap(e, path, w or int(15.5 * 360000), h or int(20 * 360000))
    return e


class Put:
    def __init__(self, at, ch):
        self.at, self.ch = at, ch

    def add(self, e):
        self.at.addnext(e)
        self.at = e

    def run(self, items):
        for x in items:
            k = x[0]
            if k == "H2":
                self.add(mk_head(H2T, x[1]))
            elif k == "H3":
                self.add(mk_head(H3T, x[1]))
            elif k == "P":
                self.add(mk_p(x[1]))
            elif k == "B":
                self.add(mk_p("- " + x[1], BUL))
            elif k == "K":
                e = B[x[1]]
                if e.getparent() is not None:
                    e.getparent().remove(e)
                self.add(e)
                if st(e) in ("CaptionHinh", "CaptionBang"):
                    retag(e, self.ch)
            elif k == "CAPK":
                e = B[x[1]]
                if e.getparent() is not None:
                    e.getparent().remove(e)
                self.add(e)
                m = LAB.match(txt(e))
                char_edit(e, [(m.end(), len(txt(e)), x[2])])
                retag(e, self.ch)
            elif k == "EQK":
                e = B[x[1]]
                if e.getparent() is not None:
                    e.getparent().remove(e)
                self.add(e)
            elif k == "EQ":
                e = copy.deepcopy(EQP); eq_into(e, x[1], x[2]); self.add(e)
            elif k == "T":
                c = mk_cap(CAPT, x[2], self.ch); KEY["B:" + x[1]] = c
                self.add(c); self.add(mk_tbl(x[3], x[4], x[5])); self.add(copy.deepcopy(SPC))
            elif k == "F":
                path = FIG[x[2]]
                self.add(mk_fig(path, *FIGSIZE.get(x[2], ())))
                c = mk_cap(CAPF, x[3], self.ch); KEY["H:" + x[1]] = c
                self.add(c)
            elif k == "SP":
                self.add(copy.deepcopy(SPC))


FIG = {"BFD": S + "/v8/bfd.png"}
FIGSIZE = {"BFD": (int(15.5 * 360000), int(20 * 360000))}
for i_, n_ in ((1109, "rs"), (1159, "rag"), (1269, "bff")):
    swap(B[i_], f"{S}/v8/fig2x/{n_}.png", int(15.5 * 360000), int(20 * 360000))
h1 = {n: next(i for i, e in enumerate(B) if st(e) == "Heading1" and txt(e).startswith(f"CHƯƠNG {n}")) for n in range(1, 9)}
h1[9] = next(i for i, e in enumerate(B) if st(e) == "Heading1" and txt(e).startswith("TÀI LIỆU THAM KHẢO"))
# ---------- bo doan dan dau chuong va muc Tom tat chuong ----------
rm = []
for n in range(3, 9):
    i = h1[n] + 1
    if st(B[i]) == "Content":
        rm.append(i)
for i, e in enumerate(B):
    if st(e) == "Heading2" and "Tóm tắt chương" in txt(e) and i > h1[3]:
        j = i
        while True:
            rm.append(j)
            j += 1
            if st(B[j]) in ("Heading1", "Heading2"):
                break
assert not any(B[i].find(".//" + qn("w:sectPr")) is not None for i in rm)
for i in rm:
    body.remove(B[i])

# ---------- chuong 1, 2 ----------
old12 = [B[i] for i in range(h1[1] + 1, h1[2])] + [B[i] for i in range(h1[2] + 1, h1[3])]
assert not any(e.find(".//" + qn("w:sectPr")) is not None for e in old12)
for e in old12:
    body.remove(e)
Put(B[h1[1]], 1).run(CH1)
Put(B[h1[2]], 2).run(CH2)

# ---------- khao sat -> dau chuong 3 ----------
i121, i122, i123 = iH("1.2.1 "), iH("1.2.2 "), iH("1.2.3 ")
P3 = Put(B[h1[3]], 3)
P3.run([("H2", "3.1  Khảo sát hiện trạng"), ("H3", "3.1.1  Khảo sát người dùng")])
LIM = iH("1.3  ")
for i in range(i121 + 1, i122):
    e = B[i]
    if i in (1025, 1026, 1027, 1028):
        continue
    P3.run([("K", i)])
P3.run([("H3", "3.1.2  Khảo sát đối thủ cạnh tranh")])
for i in range(i122 + 1, i123):
    P3.run([("K", i)])
# danh so lai chuong 3
a3 = body.index(P3.at)
for e in list(body)[a3 + 1:body.index(B[h1[4]])]:
    if st(e) in ("Heading2", "Heading3", "Heading4"):
        t = txt(e)
        m = re.match(r"3\.(\d+)", t)
        if m:
            char_edit(e, [(m.start(1), m.end(1), str(int(m[1]) + 1))])

# ---------- chuyen hinh, bang du an tu chuong 2 sang chuong 4, 5 ----------
find_p = lambda s: next(e for e in body.iterchildren(qn("w:p")) if txt(e).startswith(s))
after = lambda s, ch: Put(find_p(s), ch)
p = after("Ảnh nhãn được mô hình thị giác", 5); p.run([("P", "Hình 2.3 mô tả luồng xử lý của chức năng quét nhãn."), ("K", 1181), ("K", 1182)])
p = after("Câu trả lời cho câu hỏi lặp lại được lưu đệm", 5)
p.run([("P", "Chatbot gọi openai/gpt-oss-120b qua Groq, sau đó đến Gemini 2.5 Flash và cuối cùng là OpenAI nếu có cấu hình khóa. Bước phân loại ý định dùng openai/gpt-oss-20b để phản hồi nhanh. Nhà cung cấp lỗi hoặc hết hạn mức được tạm ngưng 5 phút.")])
p = after("Hai agent dùng cùng một mô hình", 5)
cap8 = next(e for e in body.iterchildren(qn("w:p")) if st(e).startswith("Caption") and txt(e).startswith("Bảng 5.8"))
t8 = cap8.getnext(); s8 = t8.getnext()
p = Put(s8, 5)
p.run([("P", "Hình 2.9 mô tả quy trình. Đối chiếu với bốn mô hình ở Hình 2.8, nhóm agent này thuộc mô hình Sequential có Evaluator-Optimizer như Bảng 2.3."), ("K", 1212), ("K", 1213), ("K", 1215), ("K", 1216), ("SP",)])
cap487 = next(e for e in body.iterchildren(qn("w:p")) if st(e).startswith("Caption") and txt(e).startswith("Hình 4.87"))
p = Put(cap487, 4)
p.run([("K", 1192), ("K", 1193), ("K", 1194), ("K", 1195), ("K", 1196)])
i424 = iH("4.2.3 ")
# kien truc: ly do chon + BFF + MVC + kho du lieu
fig83 = find_p("Hình 4.83 cho thấy MongoDB Atlas")
p = Put(fig83, 4)
p.run([("P", "Hệ thống dùng kiến trúc service-based kết hợp Backend for Frontend. Nhóm không chọn microservices vì quy mô hai người khó vận hành nhiều dịch vụ nhỏ, và không chọn monolithic vì phần AI viết bằng Python cần tài nguyên và vòng đời khác phần web."),
       ("P", "Hình 2.10 mô tả đường đi của một yêu cầu trong máy chủ PHP. Bảng 2.4 nêu vai trò của bốn kho dữ liệu."), ("K", 1241), ("K", 1242), ("K", 1228), ("K", 1229), ("SP",)])

# ---------- so do domain, CSDL ----------
DM = S + "/dm/"
GN = [("tk", "Tài khoản và phân quyền"), ("sp", "Sản phẩm và danh mục"), ("dh", "Giỏ hàng, đơn hàng và khuyến mãi"), ("da", "Hồ sơ da và quét nhãn"), ("kho", "Tồn kho theo lô"), ("cskh", "Đánh giá và chăm sóc khách hàng"),
      ("bot", "Chatbot Syna"), ("live", "Livestream"), ("thuong", "Xem video và phần thưởng"), ("syna", "Syna - KOC ảo"), ("hv", "Hành vi và tìm kiếm")]
for m_, pre in (("D", "SoDo_Domain"), ("C", "SoDo_CSDL")):
    FIG[m_ + "0"] = DM + pre + "_00_TongThe.png"
    for j, (g, n) in enumerate(GN, 1):
        FIG[m_ + str(j)] = f"{DM}{pre}_{j:02d}_{g}.png"
i43 = iH("4.3  ")
prev = B[i43].getprevious()
it = [("H3", "4.2.4  Sơ đồ domain"), ("P", "Sơ đồ domain tổng thể ở «H:D0» gồm 57 lớp, chia thành 11 nhóm nghiệp vụ. Các hình tiếp theo phân rã từng nhóm với thuộc tính đầy đủ. Ô màu xám là lớp thuộc nhóm khác. Nét liền là liên kết, nét đứt là liên kết yếu (tham chiếu theo email, mã phiên hoặc có thể rỗng), hình thoi đặc chỉ lớp thành phần của lớp cha; số ở hai đầu đường nối là lượng số."),
      ("F", "D0", "D0", "Sơ đồ domain tổng thể hệ thống")]
for j, (g, n) in enumerate(GN, 1):
    it.append(("F", f"D{j}", f"D{j}", f"Sơ đồ domain phân rã: {n}"))
Put(prev, 4).run(it)
cap85 = next(e for e in body.iterchildren(qn("w:p")) if st(e).startswith("Caption") and txt(e).startswith("Hình 4.85"))
img85 = cap85.getprevious()
it = [("P", "Sơ đồ CSDL tổng thể ở «H:C0» gồm 57 collection và 68 quan hệ. MongoDB không có ràng buộc khóa ngoại, nên quan hệ trong sơ đồ là tham chiếu do mã nguồn bảo đảm. Trong các sơ đồ CSDL, PK là khóa chính, FK là trường tham chiếu, 1 và n ở hai đầu đường nối là lượng số của quan hệ; nét đứt là tham chiếu logic không được kiểm tra khi ghi."), ("F", "C0", "C0", "Sơ đồ CSDL tổng thể hệ thống")]
for j, (g, n) in enumerate(GN, 1):
    it.append(("F", f"C{j}", f"C{j}", f"Sơ đồ CSDL phân rã: {n}"))
at = img85.getprevious()
body.remove(img85); body.remove(cap85)
KEY["OLD:Hình 4.85"] = None
Put(at, 4).run(it)

# ---------- hinh tong the dat trang ngang ----------
# (chen sau khi tinh xong so thu tu)


# ---------- sua chu ----------
def rep(a, b, n=1):
    c = 0
    for p in body.iter(qn("w:p")):
        guard = 0
        while a in txt(p) and (a not in b) and guard < 9:
            if not sub_p(p, a, b):
                break
            c += 1; guard += 1
    if n is not None and c != n:
        warn.append((c, n, a[:80]))


rep("dùng chung cho website và ứng dụng di động", "dùng cho website")
rep("Hoàn thiện và phát hành ứng dụng di động để gửi", "Phát triển ứng dụng di động để gửi")
for tb in body.iter(qn("w:tbl")):
    for r in tb.findall(qn("w:tr")):
        if re.match(r"(npm10\.9\.3|Ứng dụng di động \(thử nghiệm\))", txt(r)):
            tb.remove(r)
rep("LLM đa agent và RAG", "Multi-agent LLM và RAG", None)
for p in body.iter(qn("w:p")):
    pass
TERM = [("Hệ đa agent", "Multi-agent"), ("hệ đa agent", "Multi-agent"), ("nhánh đa agent", "nhánh Multi-agent"), ("B2: Đa agent", "B2: Multi-agent"), ("đa agent", "Multi-agent"),
        ("mô hình ngôn ngữ lớn", "LLM"), ("Mô hình ngôn ngữ lớn", "LLM"), ("mô hình thị giác - ngôn ngữ", "Vision Language Model"), ("Mô hình thị giác - ngôn ngữ", "Vision Language Model"),
        ("đồ thị tri thức", "Knowledge Graph"), ("Đồ thị tri thức", "Knowledge Graph"), ("tìm kiếm lai", "Hybrid Search"), ("Tìm kiếm lai", "Hybrid Search"), ("Truy xuất lai", "Hybrid Search"),
        ("Sắp xếp lại và giới hạn thời gian", "Reranking và giới hạn thời gian"), ("bước sắp xếp lại", "bước Reranking"), ("Bước sắp xếp lại", "Bước Reranking"), ("gợi ý lai thích ứng", "Adaptive Hybrid Recommender"),
        ("Gợi ý lai thích ứng", "Adaptive Hybrid Recommender"), ("bộ gợi ý lai", "Hybrid Recommender"), ("Bộ gợi ý lai", "Hybrid Recommender"), ("hệ thống gợi ý lai", "Hybrid Recommender"), ("gợi ý lai", "Hybrid Recommender"),
        ("lọc cộng tác", "Collaborative Filtering"), ("Lọc cộng tác", "Collaborative Filtering"), ("mô hình lai có trọng số", "Weighted Hybrid"), ("Xếp hạng có trọng số", "Weighted Rating"), ("xếp hạng có trọng số", "Weighted Rating"),
        ("hệ thống gợi ý", "Recommender System"), ("Hệ thống gợi ý", "Recommender System"), ("lời nhắc", "prompt"), ("Lời nhắc", "Prompt"), ("mô hình nhúng", "mô hình embedding"), ("ngắt mạch", "circuit breaker"), ("khởi động lạnh (cold-start)", "cold-start")]
a0 = body.index(B[h1[1]])
L = list(body)
end = L.index(B[h1[9]])
cnt = 0
for e in L[:end]:
    for p in ([e] if e.tag == qn("w:p") else list(e.iter(qn("w:p")))):
        if st(p).upper().startswith("TOC"):
            continue
        t = txt(p)
        if not t or "bộ phân loại hệ thống" in t:
            continue
        for a, b in TERM:
            g = 0
            while a in txt(p) and g < 12:
                if not sub_p(p, a, b):
                    break
                cnt += 1; g += 1
print("thuat ngu", cnt)
rep("bộ Adaptive Hybrid Recommender", "Adaptive Hybrid Recommender", None)

# ---------- ket qua do xung dot (7.2.8) ----------
if os.path.exists(S + "/v8/extra7.py"):
    exec(open(S + "/v8/extra7.py", encoding="utf-8").read())

# ---------- doi so muc ----------
MAP = {"1.2": "3.1", "1.2.1": "3.1.1", "1.2.2": "3.1.2", "1.3": "1.2.2", "1.3.2": "1.2.2", "1.4": "1.3", "1.4.2": "1.3.2", "1.4.3": "1.4", "2.1": "2.1", "2.1.3.4": "2.1.7", "2.1.4": "2.1.9", "2.2": "2.3", "2.2.5": "2.8", "2.3.2": "4.3.2",
       "2.4.3": "5.5.2", "2.10": "2.29", "2.9": "2.30"}
for p in body.iter(qn("w:p")):
    if st(p).upper().startswith("TOC") or st(p).startswith("Heading"):
        continue
    t = txt(p)
    ed = []
    for m in re.finditer(r"(mục |các mục |mục|, )?(?<![\d.])mục (\d(?:\.\d+)+)", t):
        pass
    for m in re.finditer(r"mục (\d(?:\.\d+)+)", t):
        s = m[1]
        if s[0] in "12" and s in MAP:
            ed.append((m.start(1), m.end(1), MAP[s]))
        elif s[0] in "12":
            warn.append(("muc chua map", s, t[:60]))
        elif s.startswith("3."):
            q = s.split("."); q[1] = str(int(q[1]) + 1)
            ed.append((m.start(1), m.end(1), ".".join(q)))
    if ed:
        char_edit(p, ed)
for p in body.iter(qn("w:p")):
    while "mục@ " in txt(p):
        sub_p(p, "mục@ ", "mục ")

# ---------- so hinh, bang moi ----------
cur, n = 0, {}
new = {}
for e in body.iterchildren():
    if st(e) == "Heading1":
        m = re.match(r"CHƯƠNG (\d)", txt(e))
        cur = int(m[1]) if m else 0
    if st(e) in ("CaptionHinh", "CaptionBang") and cur:
        kind = "Hình" if st(e) == "CaptionHinh" else "Bảng"
        n[(kind, cur)] = n.get((kind, cur), 0) + 1
        new[id(e)] = f"{kind} {cur}.{n[(kind, cur)]}"
        # so trong truong SEQ
        f = e.find(qn("w:fldSimple"))
        if f is not None:
            list(f.iter(qn("w:t")))[0].text = str(n[(kind, cur)])
MAPL = {k: new.get(id(e)) for k, e in CAP0.items()}
KEYL = {k: new.get(id(e)) for k, e in KEY.items() if e is not None}
gone = set()
for p in body.iter(qn("w:p")):
    if st(p) in ("CaptionHinh", "CaptionBang") or st(p).upper().startswith("TOC") or "table of figures" in st(p).lower() or st(p) == "TableofFigures":
        continue
    t = txt(p)
    ed = []
    for m in re.finditer(r"(Hình|Bảng) ([1-8]\.\d+)(?!\d)", t):
        k = m[0]
        v = MAPL.get(k)
        if v is None:
            gone.add((k, t[:70]))
        elif v != k:
            ed.append((m.start(), m.end(), v))
    for m in re.finditer(r"«([^»]+)»", t):
        ed.append((m.start(), m.end(), KEYL[m[1]]))
    if ed:
        char_edit(p, ed)
for g in sorted(gone):
    print("MAT:", g)
# Bang x, y lien tiep: "Bảng 1.4, câu"
# ---------- bo tai lieu khong con trich ----------
used = set()
for e in body.iterchildren():
    if e.tag == qn("w:p") and any(e is r for r in refs.values()):
        continue
    for m in re.finditer(r"\[(\d{1,2})\]", txt(e)):
        used.add(int(m[1]))
drop = sorted(set(refs) - used)
print("khong con trich:", [(k, txt(refs[k])[:60]) for k in drop])
for k in drop:
    body.remove(refs[k])
keep = [k for k in sorted(refs) if k not in drop]
rn = {k: i for i, k in enumerate(keep, 1)}
for e in body.iterchildren():
    for p in ([e] if e.tag == qn("w:p") else list(e.iter(qn("w:p")))):
        if st(p).upper().startswith("TOC"):
            continue
        t = txt(p)
        ed = [(m.start(1), m.end(1), str(rn[int(m[1])])) for m in re.finditer(r"\[(\d{1,2})\]", t) if int(m[1]) in rn and rn[int(m[1])] != int(m[1])]
        if ed:
            char_edit(p, ed)
# viet tat
for w_ in warn:
    print("WARN", w_)
json.dump({"hinh_bang": MAPL, "moi": KEYL}, open(S + "/v8/map9.json", "w", encoding="utf-8"), ensure_ascii=False, indent=0)
if os.path.exists(S + "/v8/extra9.py"):
    exec(open(S + "/v8/extra9.py", encoding="utf-8").read())
if os.path.exists(S + "/v8/extra8.py"):
    exec(open(S + "/v8/extra8.py", encoding="utf-8").read())
OUTV9 = os.environ.get("OUTV9") or K + r"\KLTN_BaoCao_8Chuong_V9.docx"
d.save(OUTV9)
