"""V6 -> V7: bo sung trich dan, sap lai tai lieu tham khao."""
import copy, os, re, sys
sys.stdout.reconfigure(encoding="utf-8")
from docx import Document
from docx.oxml.ns import qn
from docx.text.paragraph import Paragraph
K = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan"
d = Document(K + r"\KLTN_BaoCao_8Chuong_V6.docx")
body = d.element.body
txt = lambda e: "".join(x.text or "" for x in e.iter(qn("w:t")))


def char_edit(p, edits):
    ts = list(p.iter(qn("w:t")))
    for a0, b0, new in sorted(edits, reverse=True):
        pos, first = 0, True
        for x in ts:
            tx = x.text or ""
            s0, e0 = max(a0 - pos, 0), min(b0 - pos, len(tx))
            if a0 < pos + len(tx) and b0 > pos and s0 < e0:
                x.text = tx[:s0] + (new if first else "") + tx[e0:]
                x.set(qn("xml:space"), "preserve")
                first = False
            pos += len(tx)


PS = [Paragraph(e, d._body) for e in body.iterchildren(qn("w:p"))]
refs = {}
for p in PS:
    m = re.match(r"\[(\d+)\]\. ", p.text)
    if m:
        refs[int(m[1])] = p
assert len(refs) == 53
find = lambda s: next(n for n, p in refs.items() if s in p.text)
# tai lieu moi: (khoa, dung truoc tai lieu co chuoi nay, phan thuong, phan nghieng, phan cuoi)
NEW = [("GIANG", "Phòng Thương mại", 'Phạm Xuân Giang, Nguyễn Thị Phương Thảo (2020), "Chính xác hóa một khái niệm trong nghiên cứu định lượng", ', "Tạp chí Khoa học và Công nghệ, Trường Đại học Công nghiệp TP. Hồ Chí Minh", " (46), tr. 158-161."),
       ("IMDB", "B. Järvelin" if False else "K. Järvelin", "IMDb (02/2026), Ratings FAQ, https://help.imdb.com/article/imdb/track-movies-tv/faq-for-imdb-ratings/G67Y87TFYYP6TWAV", "", ""),
       ("OWASP", "The PHP Group", "OWASP Foundation (12/2026), Forgot Password Cheat Sheet, https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html", "", ""),
       ("AHN", "X. Wang, X. He", 'L. von Ahn, M. Blum, N. J. Hopper, J. Langford (2003), "CAPTCHA: Using hard AI problems for security", ', "Advances in Cryptology - EUROCRYPT 2003", ", pp. 294-311.")]
order = [refs[n]._p for n in sorted(refs)]
keyp = {}
for key, before, a, i, z in NEW:
    anchor = refs[find(before)]._p
    e = copy.deepcopy(anchor)
    p = Paragraph(e, d._body)
    for r in list(p._p):
        if r.tag != qn("w:pPr"):
            p._p.remove(r)
    p.add_run("[0]. " + a)
    if i:
        p.add_run(i).italic = True
        p.add_run(z)
    anchor.addprevious(e)
    order.insert(order.index(anchor), e)
    keyp[key] = e
newno = {}
for k, e in enumerate(order, 1):
    for n, p in refs.items():
        if p._p is e:
            newno[n] = k
    for key, q in keyp.items():
        if q is e:
            newno[key] = k
    m = re.match(r"\[\d+\]", txt(e))
    char_edit(e, [(0, m.end(), f"[{k}]")])
refset = set(id(e) for e in order)
for p in body.iter(qn("w:p")):
    if id(p) in refset or p in order:
        continue
    t = txt(p)
    ed = [(m.start(1), m.end(1), str(newno[int(m[1])])) for m in re.finditer(r"\[(\d{1,2})\]", t) if int(m[1]) in newno and newno[int(m[1])] != int(m[1])]
    if ed:
        char_edit(p, ed)
for p in body.iter(qn("w:p")):
    t = txt(p)
    for m in reversed(list(re.finditer(r"\[\d{1,2}\](?:, \[\d{1,2}\])+", t))):
        s = ", ".join(f"[{x}]" for x in sorted({int(x) for x in re.findall(r"\d+", m[0])}))
        if s != m[0]:
            char_edit(p, [(m.start(), m.end(), s)])
N = lambda k: f"[{newno[k]}]"
by = lambda s: f"[{newno[find(s)]}]"
# ---------- trich dan bo sung ----------
CITE = [
    ("2.1.3.1", "công thức trung bình có trọng số kiểu Bayes thay cho điểm đánh giá trung bình thông thường.", f"công thức trung bình có trọng số kiểu Bayes thay cho điểm đánh giá trung bình thông thường. Đây là dạng công thức mà IMDb công bố cho bảng xếp hạng phim {N('IMDB')}."),
    ("2.1.3.1", f"đánh giá 5 sao đứng đầu {by('Adomavicius')}.", f"đánh giá 5 sao đứng đầu."),
    ("2.8.2", "giới hạn số lần nhập sai và giới hạn tần suất gửi.", f"giới hạn số lần nhập sai và giới hạn tần suất gửi {N('OWASP')}."),
    ("2.8.4", "giúp giảm tình trạng đăng ký hàng loạt.", f"giúp giảm tình trạng đăng ký hàng loạt {N('AHN')}."),
    ("2.10.1", "Với thang năm mức, khoảng cách giữa các mức được tính bằng (5 − 1) / 5 = 0,8. Từ đó, điểm trung bình được diễn giải theo năm mức. Cụ thể, 1,00-1,80 là rất không hài lòng, 1,81-2,60 là không hài lòng, 2,61-3,40 là bình thường, 3,41-4,20 là hài lòng và 4,21-5,00 là rất hài lòng.",
     f"Để diễn giải điểm trung bình, nhóm dùng cách phân tổ mà Phạm Xuân Giang và Nguyễn Thị Phương Thảo đề xuất {N('GIANG')}. Với thang năm mức, khoảng cách mỗi tổ là (5 − 1) / 5 = 0,8 và hai tổ liền kề có giới hạn trùng nhau. Cụ thể, từ 1,0 đến 1,8 là rất không hài lòng, 1,8 đến 2,6 là không hài lòng, 2,6 đến 3,4 là bình thường. Từ 3,4 đến 4,2 là hài lòng và 4,2 đến 5,0 là rất hài lòng. Nhóm quy ước giá trị trùng giới hạn được xếp vào tổ phía trên."),
    ("5.1", "xếp hạng sản phẩm bằng điểm đánh giá có trọng số Bayes.", f"xếp hạng sản phẩm bằng điểm đánh giá có trọng số Bayes {N('IMDB')}."),
    ("5.1", "hệ thống dùng mô hình lai gồm điểm hành vi và điểm hồ sơ.", f"hệ thống dùng mô hình lai có trọng số {by('R. Burke')} gồm điểm hành vi và điểm hồ sơ."),
    ("5.1", "0,25 độ tương đồng nội dung TF-IDF và", f"0,25 độ tương đồng nội dung TF-IDF {by('C. D. Manning')} và"),
    ("5.1", "sẽ được đánh giá lại bằng các độ đo ở chương 4.", "sẽ được đánh giá lại bằng các độ đo ở mục 2.1.4."),
    ("5.2", "thành đồ thị trạng thái gồm bốn nút:", f"thành đồ thị trạng thái {by('LangGraph (')} gồm bốn nút:"),
    ("5.3", "chatbot dùng kỹ thuật RAG để", f"chatbot dùng kỹ thuật RAG {by('P. Lewis')} để"),
    ("5.3", "song song bằng BM25 theo từ khóa và bằng vector trong ChromaDB,", f"song song bằng BM25 theo từ khóa {by('S. Robertson')} và bằng vector trong ChromaDB {by('Chroma (')},"),
    ("5.3", "bằng Reciprocal Rank Fusion (RRF) theo", f"bằng Reciprocal Rank Fusion (RRF) {by('G. V. Cormack')} theo"),
    ("5.4", "được nạp vào Neo4j thành quan hệ CONFLICTS_WITH,", f"được nạp vào Neo4j {by('Neo4j Inc.')} thành quan hệ CONFLICTS_WITH,"),
    ("5.5", "chuẩn hóa âm lượng bằng FFmpeg.", f"chuẩn hóa âm lượng bằng FFmpeg {by('FFmpeg Dev')}."),
    ("5.5", "bằng mô hình nhúng Sentence Transformers để", f"bằng mô hình nhúng Sentence Transformers {by('N. Reimers')} để"),
    ("5.5", "qua Groq với vai trò và nhiệt độ khác nhau, được điều phối bằng CrewAI.", f"qua Groq {by('Groq Inc.')} với vai trò và nhiệt độ khác nhau, được điều phối bằng CrewAI {by('CrewAI Inc.')}."),
]
sec = ""
done = [0] * len(CITE)
for p in [Paragraph(e, d._body) for e in body.iterchildren(qn("w:p"))]:
    if p.style.name.startswith("Heading"):
        sec = p.text.split()[0] if p.text else ""
    t = txt(p._p)
    for k, (s, a, b) in enumerate(CITE):
        if sec == s and a in t:
            i = t.find(a)
            x = 0
            while x < min(len(a), len(b)) and a[x] == b[x]:
                x += 1
            y = 0
            while y < min(len(a), len(b)) - x and a[-1 - y] == b[-1 - y]:
                y += 1
            x = max(x - 1, 0)
            char_edit(p._p, [(i + x, i + len(a) - y, b[x:len(b) - y])])
            t = txt(p._p)
            assert b in t, (b, t)
            done[k] += 1
print([c[:2] for c, n in zip(CITE, done) if n != 1])
for p in body.iter(qn("w:p")):
    if re.search(r"1,81|3,41|2,61-", txt(p)):
        print("CON", txt(p)[:150])
d.save(K + r"\KLTN_BaoCao_8Chuong_V7.docx")
print({k: v for k, v in newno.items() if isinstance(k, str)})
