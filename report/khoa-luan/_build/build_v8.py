"""V7 -> V8."""
import copy, io, os, re, sys
sys.stdout.reconfigure(encoding="utf-8")
from docx import Document
from docx.oxml import OxmlElement, parse_xml
from docx.oxml.ns import qn, nsdecls
from docx.text.paragraph import Paragraph
from docx.shared import Emu
from PIL import Image
S = r"C:\Users\GIGABYTE\AppData\Local\Temp\claude\c7c23b4401594f00\890c5bf0-4f4a-4fc3-aff5-4b7579afcad5\scratchpad"
K = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan"
sys.path.insert(0, S + "/v8")
from ch5 import CH5, SEV  # noqa
d = Document(K + r"\KLTN_BaoCao_8Chuong_V7.docx")
body = d.element.body
B = list(body.iterchildren())          # chi so V7
MNS = "http://schemas.openxmlformats.org/officeDocument/2006/math"
txt = lambda e: "".join(x.text or "" for x in e.iter(qn("w:t")))
warn = []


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


def sub_p(p, a, b):
    t = txt(p)
    i = t.find(a)
    if i < 0:
        return False
    x = 0
    while x < min(len(a), len(b)) and a[x] == b[x]:
        x += 1
    y = 0
    while y < min(len(a), len(b)) - x and a[-1 - y] == b[-1 - y]:
        y += 1
    if x:
        x -= 1
    elif not a[x:len(a) - y]:
        y -= 1
    char_edit(p, [(i + x, i + len(a) - y, b[x:len(b) - y])])
    assert b in txt(p), (a, b, txt(p))
    return True


def rep(a, b, n=1):
    c = 0
    for p in body.iter(qn("w:p")):
        while a in txt(p) and (b not in txt(p) or a not in b):
            if not sub_p(p, a, b):
                break
            c += 1
    if n is not None and c != n:
        warn.append((c, n, a[:70]))


def set_text(p, t):
    rs = p.findall(qn("w:r"))
    for r in rs[1:]:
        p.remove(r)
    for x in list(rs[0]):
        if x.tag != qn("w:rPr"):
            rs[0].remove(x)
    e = OxmlElement("w:t"); e.text = t; e.set(qn("xml:space"), "preserve"); rs[0].append(e)


# ================= tai lieu tham khao =================
refs = {}
for e in body.iterchildren(qn("w:p")):
    m = re.match(r"\[(\d+)\]\. ", txt(e))
    if m:
        refs[int(m[1])] = e
assert len(refs) == 57
find = lambda s: next(n for n, p in refs.items() if s in txt(p))
NEW = [("HASAKI", "Phạm Xuân Giang", "Hasaki (01/2026), Danh mục sản phẩm Sức khỏe - Làm đẹp, https://hasaki.vn", "", ""),
       ("LQC", "SePay (", "Quốc hội (2012), Luật Quảng cáo số 16/2012/QH13.", "", ""),
       ("LQC25", "SePay (", "Quốc hội (2025), Luật sửa đổi, bổ sung một số điều của Luật Quảng cáo, số 75/2025/QH15.", "", ""),
       ("derm_aha", "Docker Inc.", "DermNet (12/2026), Alpha hydroxy acid facial treatments, https://dermnetnz.org/topics/alpha-hydroxy-acid-facial-treatments", "", ""),
       ("derm_bpo", "Docker Inc.", "DermNet (12/2026), Benzoyl peroxide, https://dermnetnz.org/topics/benzoyl-peroxide", "", ""),
       ("derm_sal", "Docker Inc.", "DermNet (12/2026), Salicylic acid, https://dermnetnz.org/topics/salicylic-acid", "", ""),
       ("derm_ret", "Docker Inc.", "DermNet (12/2026), Topical retinoids, https://dermnetnz.org/topics/topical-retinoids", "", ""),
       ("MARTIN", "D. Merkel", 'B. Martin, C. Meunier, D. Montels, O. Watts (1998), "Chemical stability of adapalene and tretinoin when combined with benzoyl peroxide in presence and in absence of visible light and ultraviolet radiation", ', "British Journal of Dermatology", " 139 (s52), pp. 8-11."),
       ("PINNELL", "N. Provos", 'S. R. Pinnell, H. Yang, M. Omar et al. (2001), "Topical L-ascorbic acid: Percutaneous absorption studies", ', "Dermatologic Surgery", " 27 (2), pp. 137-142.")]
order = [refs[n] for n in sorted(refs)]
newp = {}
for key, before, a, it, z in NEW:
    anchor = refs[find(before)]
    e = copy.deepcopy(anchor)
    for r in list(e):
        if r.tag != qn("w:pPr"):
            e.remove(r)
    p = Paragraph(e, d._body)
    p.add_run("[0]. " + a)
    if it:
        p.add_run(it).italic = True
        p.add_run(z)
    anchor.addprevious(e)
    order.insert(order.index(anchor), e)
    newp[key] = e
newno = {}
for k, e in enumerate(order, 1):
    for n, p in refs.items():
        if p is e:
            newno[n] = k
    for key, q in newp.items():
        if q is e:
            newno[key] = k
    char_edit(e, [(0, re.match(r"\[\d+\]", txt(e)).end(), f"[{k}]")])
for p in body.iter(qn("w:p")):
    if any(p is o for o in order):
        continue
    t = txt(p)
    if "[" not in t:
        continue
    ed = [(m.start(1), m.end(1), str(newno[int(m[1])])) for m in re.finditer(r"\[(\d{1,2})\]", t) if int(m[1]) in newno and newno[int(m[1])] != int(m[1])]
    if ed:
        char_edit(p, ed)
    t = txt(p)
    for m in reversed(list(re.finditer(r"\[\d{1,2}\](?:, \[\d{1,2}\])+", t))):
        s = ", ".join(f"[{x}]" for x in sorted({int(x) for x in re.findall(r"\d+", m[0])}))
        if s != m[0]:
            char_edit(p, [(m.start(), m.end(), s)])
ALIAS = {"Martin, M": "MARTIN", "Pinnell": "PINNELL", "Luật Quảng cáo số": "LQC", "75/2025": "LQC25"}


def cite(t):
    def f(m):
        k = m[1]
        k = ALIAS.get(k, k)
        return f"[{newno[k]}]" if k in newno else f"[{newno[find(k)] if False else newno[next(n for n, p in refs.items() if k in txt(p))]}]"
    return re.sub(r"(?<![A-Za-z])@([^@]+)@", f, t)


# ================= ten de tai =================
NAME_VN = "Xây dựng website thương mại điện tử mỹ phẩm tích hợp gợi ý cá nhân hóa, chatbot LLM-RAG và tạo video nhân vật ảo"
NAME_EN = "BUILDING A COSMETICS E-COMMERCE WEBSITE WITH INTEGRATED PERSONALIZED RECOMMENDATION, LLM-RAG CHATBOT AND VIRTUAL CHARACTER VIDEO GENERATION"
OLD_VN = "Thương mại điện tử mỹ phẩm tích hợp AI hỗ trợ tư vấn và bán hàng"
rep(OLD_VN.upper(), NAME_VN.upper(), 3)
rep(OLD_VN, NAME_VN, 2)
rep("COSMETICS E-COMMERCE WITH INTEGRATED AI FOR CONSULTATION AND SALES SUPPORT", NAME_EN, 2)
for s in d.sections:
    for part in (s.header, s.first_page_header, s.even_page_header):
        for p in part.paragraphs:
            sub_p(p._p, OLD_VN, NAME_VN)

# ================= sua chu =================
T = [
# tom tat
("Measured results are as follows. The intent router reaches 92.5% accuracy on 40 labelled questions. The graph tool routes 32 of 32 questions correctly and returns no product that violates the stated constraints. Skin-profile recommendations reach Precision@10 of 0.942 and nDCG@10 of 0.803, significantly above popularity ranking. For retrieval, combining BM25 with vectors through RRF reaches Hit@5 of 0.700 and Faithfulness of 0.681, above pure vector search. The two-agent script writer raises the share of error-free scripts from 53.3% to 93.3%. Cart analysis has a 95th-percentile latency of 46 ms, and more than 1,500 automated tests passed in the latest runs.",
 "Measured results are as follows. The intent router reaches 92.5% accuracy on 40 questions. The graph tool returns no product that violates the constraints of 32 test questions. Rule-based skin-profile recommendations reach Precision@10 of 0.942, against 0.787 for popularity and 0.724 for random ranking, but the skin-type explanation is correct in only 69% of cases. For retrieval, RRF and pure vector search differ within noise (Hit@5 of 0.700 and 0.667). The two-agent script writer raises the share of scripts without rule violations from 53.3% to 93.3%, though a judge model finds them less engaging. The hybrid recommender, conflict warnings and label scanner have not been evaluated for accuracy."),
("Gợi ý theo hồ sơ da đạt Precision@10 0,942 và nDCG@10 0,803, cao hơn có ý nghĩa thống kê so với cách xếp theo độ phổ biến. Với truy xuất RAG, kết hợp BM25 và vector bằng RRF đạt Hit@5 0,700 và Faithfulness 0,681, cao hơn tìm kiếm thuần vector. Nhóm agent viết kịch bản nâng tỉ lệ kịch bản không lỗi từ 53,3% lên 93,3%. Phân tích giỏ hàng có độ trễ phân vị 95 là 46 ms. Hơn 1.500 kiểm thử tự động đạt ở các lượt chạy gần nhất.",
 "Bộ gợi ý theo hồ sơ da đạt Precision@10 0,942, so với 0,787 của cách xếp theo độ phổ biến và 0,724 của cách xếp ngẫu nhiên, nhưng lời giải thích phù hợp loại da chỉ đúng 69%. Với truy xuất RAG, chênh lệch giữa RRF và tìm kiếm thuần vector nằm trong mức nhiễu (Hit@5 0,700 và 0,667). Nhóm agent viết kịch bản nâng tỉ lệ kịch bản không lỗi tự động từ 53,3% lên 93,3%, nhưng văn phong bị chấm kém hấp dẫn hơn. Bộ gợi ý lai, cảnh báo xung đột và quét nhãn chưa được đo độ chính xác."),
("Architecturally, a PHP MVC server acts as the single gateway for browsers, while Python AI services run separately on an internal network. Data is stored in MongoDB Atlas, Neo4j, ChromaDB and Redis, and everything is packaged with Docker Compose.", "A PHP MVC server is the single gateway for browsers, while Python AI services run on an internal network. Data is stored in MongoDB Atlas, Neo4j, ChromaDB and Redis."),
("Fifth, Syna - Virtual KOC automates product video production with multi-agent LLM and RAG. Syna, the store's virtual key opinion consumer (KOC), writes compliance-checked scripts, voices them, produces product videos and runs livestreams on the website.", "Fifth, Syna, the store's virtual key opinion consumer (KOC), writes checked scripts with multi-agent LLM and RAG, voices them, produces product videos and runs livestreams."),
("Các dịch vụ AI viết bằng Python chạy tách riêng trong mạng nội bộ. Dữ liệu lưu ở MongoDB Atlas, Neo4j, ChromaDB và Redis, toàn bộ được đóng gói bằng Docker Compose.", "Các dịch vụ AI viết bằng Python chạy riêng trong mạng nội bộ. Dữ liệu lưu ở MongoDB Atlas, Neo4j, ChromaDB và Redis."),
("Thứ năm, Syna - KOC ảo tự viết kịch bản đã qua kiểm duyệt nội dung quảng cáo, lồng tiếng và dựng video giới thiệu sản phẩm. Nhân vật ảo này còn phát livestream trên website.", "Thứ năm, nhân vật ảo Syna - KOC ảo viết kịch bản có kiểm duyệt, lồng tiếng, dựng video và phát livestream trên website."),
# 1.1.4, 1.2.1, 2.10.2: thoi diem khao sat
("Thứ ba, khảo sát 141 người giúp nhóm xác định đúng nhu cầu trước khi thiết kế.", "Thứ ba, khảo sát 141 người giúp nhóm kiểm chứng các nhu cầu đã xác định và thứ tự ưu tiên của chúng."),
("Để tránh xây dựng hệ thống theo cảm tính, nhóm tiến hành khảo sát theo hai hướng: khảo sát người dùng và khảo sát đối thủ cạnh tranh. Kết quả khảo sát là cơ sở để xác định yêu cầu chức năng, yêu cầu phi chức năng và điểm khác biệt của hệ thống.",
 "Yêu cầu ban đầu của hệ thống được nhóm xác định từ việc phân tích nghiệp vụ và các website hiện có ở phiên bản đầu của sản phẩm. Để tránh phát triển theo cảm tính, nhóm khảo sát thêm theo hai hướng là khảo sát người dùng và khảo sát đối thủ cạnh tranh. Kết quả khảo sát dùng để kiểm chứng các yêu cầu đã có, xếp thứ tự ưu tiên và làm rõ điểm khác biệt của hệ thống."),
("Khảo sát được thực hiện trong tháng 11 năm 2026 với tổng cộng 141 người tham gia.", "Khảo sát được thực hiện trong tháng 11 năm 2026, khi phần lớn chức năng đã được xây dựng, với tổng cộng 141 người tham gia. Vì vậy, kết quả có vai trò kiểm chứng nhu cầu chứ không phải nguồn yêu cầu ban đầu."),
("Trước khi xây dựng, phiếu khảo sát nhu cầu đo mức độ đồng ý", "Trong tháng 11 năm 2026, phiếu khảo sát nhu cầu đo mức độ đồng ý"),
# 1.2.3, 1.3.2, 1.4.2, 1.4.3
("mọi kịch bản của Syna đều được đối chiếu với dữ liệu gốc và luật quảng cáo trước khi dựng video.", "mọi kịch bản của Syna đều được đối chiếu với dữ liệu gốc và danh sách từ cấm quảng cáo trước khi dựng video."),
("Khoảng trống", "Khoảng trống") if False else None,
("livestream gồm tám phần (thêm lời chào, giá và lời kêu gọi đặt hàng). Hai mô hình ngôn ngữ lớn được giao hai vai trò: một mô hình viết bản nháp, mô hình còn lại kiểm tra độ chính xác và tính an toàn quảng cáo rồi chỉnh sửa.",
 "livestream gồm tám phần (chào, gợi vấn đề, giới thiệu, lợi ích, cách dùng, giá, kêu gọi đặt hàng, kết). Mô hình ngôn ngữ lớn được gọi hai lần với hai vai trò: vai biên kịch viết bản nháp, vai biên tập kiểm tra độ chính xác và tính an toàn quảng cáo rồi chỉnh sửa."),
("livestream gồm tám phần (thêm lời chào, giá và lời kêu gọi đặt hàng). Sau bước kiểm tra", "livestream gồm tám phần (chào, gợi vấn đề, giới thiệu, lợi ích, cách dùng, giá, kêu gọi đặt hàng, kết). Sau bước kiểm tra"),
("Dữ liệu sản phẩm được thu thập phục vụ mục đích học tập và chưa kết nối với phần mềm quản lý bán hàng bên ngoài.", "Dữ liệu sản phẩm được nhóm thu thập tự động từ trang công khai của Hasaki @HASAKI@ chỉ để phục vụ học tập, gồm tên, giá, thành phần, mô tả và ảnh. Một số ảnh còn logo hoặc giá khuyến mãi của trang gốc, khác với giá bán đang áp dụng trên hệ thống. Nếu vận hành thương mại, cửa hàng phải thay bằng dữ liệu và ảnh có quyền sử dụng. Hệ thống chưa kết nối với phần mềm quản lý bán hàng bên ngoài."),
("hoặc để hệ thống tự duyệt và tự đăng, nhưng mọi kịch bản đều phải qua bước kiểm tra tự động trước.", "hoặc để hệ thống tự duyệt và tự đăng lên trang sản phẩm của cửa hàng. Ở cả hai chế độ, mọi kịch bản đều phải qua bước kiểm tra tự động trước, còn bước duyệt của con người chỉ bắt buộc ở chế độ thủ công."),
("Hệ thống là website tiếng Việt hiển thị tốt trên máy tính và điện thoại, chưa có ứng dụng di động riêng.", "Hệ thống là website tiếng Việt hiển thị tốt trên máy tính và điện thoại. Mã nguồn có một bản thử nghiệm ứng dụng di động bằng React Native dùng chung tài khoản và giỏ hàng, nhưng bản này chưa phát hành và không thuộc phạm vi đánh giá của khóa luận."),
("Các chỉ tiêu được lấy từ cấu hình thật của hệ thống.", "Các chỉ tiêu do nhóm đặt ra khi thiết kế và được cài đặt thành cấu hình của hệ thống. Riêng chỉ tiêu về thời gian tải trang, số đo hiện tại được trình bày ở mục 7.2.5."),
("OTP đăng ký gồm 6 số, hiệu lực 10 phút, nhập sai 5 lần phải lấy mã mới.", "Mật khẩu khi đăng ký dài 8 đến 32 ký tự, gồm chữ hoa, chữ thường, số và ký tự đặc biệt; khi đặt lại hoặc đổi mật khẩu, bản hiện tại chỉ yêu cầu từ 6 ký tự. OTP đăng ký gồm 6 số, hiệu lực 10 phút, nhập sai 5 lần phải lấy mã mới."),
("Chatbot chỉ trả lời từ dữ liệu truy xuất của cửa hàng.", "Chatbot được ràng buộc trả lời từ dữ liệu truy xuất của cửa hàng; giá và trạng thái đơn được mã nguồn kiểm tra lại."),
("Thứ ba, chatbot chỉ tư vấn trên dữ liệu sản phẩm thật của cửa hàng, hạn chế việc bịa thông tin.", "Thứ ba, chatbot được ràng buộc tư vấn trên dữ liệu sản phẩm thật của cửa hàng để hạn chế việc bịa thông tin."),
("đã được triển khai lên máy chủ AWS và đang hoạt động tại địa chỉ https://skinsyntaxvn.app/, kèm", "đã được triển khai lên máy chủ AWS và đang chạy thử nghiệm công khai tại địa chỉ https://skinsyntaxvn.app/, kèm"),
("Gợi ý theo hồ sơ da đạt Precision@10 0,942 và giảm tỉ lệ gợi ý vi phạm hồ sơ từ 21,2% xuống 5,8% so với cách xếp theo độ phổ biến. Nhóm agent viết kịch bản nâng tỉ lệ kịch bản không lỗi từ 53,3% lên 93,3%.", "Gợi ý theo hồ sơ da đạt Precision@10 0,942, so với 0,787 của cách xếp theo độ phổ biến và 0,724 của cách xếp ngẫu nhiên. Nhóm agent viết kịch bản nâng tỉ lệ kịch bản không lỗi tự động từ 53,3% lên 93,3%, đổi lại văn phong kém hấp dẫn hơn. Các điểm còn yếu là lời giải thích loại da, tốc độ tải trang và việc chưa có người dùng thật."),
("Nhóm áp dụng phương pháp phát triển lặp,", "Khóa luận phát triển tiếp từ phiên bản đầu của sản phẩm do chính nhóm xây dựng trong nửa đầu năm 2026. Nhóm áp dụng phương pháp phát triển lặp,"),
# chuong 2
("Nhóm dùng công thức trung bình", "Nhóm dùng công thức trung bình") if False else None,
("Ngoài ra, hệ thống cộng 42 điểm cho mức khớp với từ khóa khi người dùng tìm kiếm.", "Ngoài ra, hệ thống cộng điểm cho mức khớp với từ khóa khi người dùng tìm kiếm, và ở chế độ chu trình cộng thêm 0,6 lần độ phù hợp theo công thức (5.7)."),
("gồm 8 nhãn nút và 11 loại quan hệ.", "gồm 8 nhãn nút và 11 loại quan hệ (Bảng 4.3)."),
("Kết quả ở chương 7 cho thấy tìm kiếm lai cải thiện rõ so với chỉ dùng vector. Bước sắp xếp lại tăng thêm MRR nhưng tốn thời gian, nên nhóm chỉ áp dụng cho 10 kết quả đầu và có giới hạn thời gian.", "Kết quả ở chương 7 cho thấy tìm kiếm lai nhỉnh hơn tìm kiếm thuần vector nhưng chênh lệch nằm trong mức nhiễu. Bước sắp xếp lại tăng Hit@5 và Recall@10 nhưng làm giảm MRR@10 và tốn thời gian, nên nhóm chỉ áp dụng cho 10 kết quả đầu, trộn với điểm cũ và có giới hạn thời gian."),
("Nhóm vận dụng đúng các kỹ thuật này:", "Nhóm vận dụng các kỹ thuật này:"),
# chuong 3
("BR21", "BR21") if False else None,
("Trạng thái đơn đi theo thứ tự Chờ xử lý, Đã xác nhận, Đang giao, Hoàn thành; hủy được ghi nhận bằng Đã hủy kèm lý do bắt buộc. Đơn đã hủy không chuyển sang trạng thái khác.", "Đơn có các trạng thái Chờ xử lý, Đã xác nhận, Đang giao, Hoàn thành và Đã hủy. Giao diện hướng dẫn nhân viên cập nhật theo thứ tự này. Hệ thống bắt buộc lý do khi hủy và chặn đơn đã hủy chuyển sang trạng thái khác, nhưng chưa chặn việc bỏ qua hoặc lùi một trạng thái."),
("Đơn chuyển khoản quá 24 giờ chưa thanh toán sẽ tự hủy và hoàn tồn kho.", "Đơn chuyển khoản quá 24 giờ chưa thanh toán được hủy và hoàn tồn kho. Việc kiểm tra chạy khi có khách mở trang tài khoản, chưa có tác vụ định kỳ riêng."),
("Công cụ check_conflicts truy vấn đồ thị tri thức Neo4j; cảnh báo hiển thị", "Công cụ check_conflicts đối chiếu bằng bộ luật xung đột, qua cạnh CONFLICTS_WITH trong Neo4j khi kiểm tra theo sản phẩm và bằng luật trong bộ nhớ khi kiểm tra theo hoạt chất; cảnh báo hiển thị"),
# chuong 4
("Nhận yêu cầu từ Internet, phục vụ tệp tĩnh và chuyển tiếp tới PHP.", "Nhận yêu cầu từ Caddy, phục vụ tệp tĩnh và chuyển tiếp tới PHP."),
("Toàn bộ hệ thống được mô tả trong một tệp Docker Compose, nên có thể dựng lại trên máy chủ mới bằng một lệnh.", "Hệ thống được mô tả bằng Docker Compose gồm một tệp nền và các tệp bổ sung theo môi trường (cục bộ, triển khai, Atlas, giọng nói...). Khi dựng trên máy chủ mới, các tệp được kết hợp trong cùng một lệnh."),
("Các thông tin luôn đi cùng nhau như chi tiết đơn hàng được lưu gần tài liệu cha để đọc trong ít lần truy vấn.", "Chi tiết đơn hàng được tách thành collection riêng và liên kết với đơn qua mã hóa đơn, vì dòng hàng còn được dùng cho đánh giá sản phẩm và thống kê bán chạy. Các thông tin nhỏ luôn đi cùng nhau như danh sách hàng trong giỏ được nhúng trong một tài liệu."),
("Do kiểu", "Do kiểu") if False else None,
("Collection chi_tiet", "Collection chi_tiet") if False else None,
# chuong 6
("và đang hoạt động tại địa chỉ https://skinsyntaxvn.app/. Khi đo", "và đang chạy thử nghiệm công khai tại địa chỉ https://skinsyntaxvn.app/. Hệ thống chưa có khách hàng thật. Khi đo"),
("Ứng dụng di động", "Ứng dụng di động (thử nghiệm)"),
("Quản lý thư viện cho ứng dụng di động", "Quản lý thư viện cho ứng dụng di động thử nghiệm"),
("Nhóm cũng soạn 24 ca kiểm thử cho khách hàng và 20 ca cho nhân viên, quản trị viên, mỗi ca gồm mã, mô tả, dữ liệu vào, các bước và kết quả mong đợi. Bảng 6.5 tổng hợp kết quả các lượt kiểm tra đã chạy, danh sách ca kiểm thử chi tiết được trình bày ở Phụ lục.",
 "Bảng 6.5 tổng hợp kết quả các lượt kiểm tra đã chạy trên phiên bản hiện tại. Trong 392 lượt, 310 lượt là đối chiếu tĩnh, chỉ chứng minh rằng route, quyền và hàm xử lý tồn tại chứ chưa chứng minh chức năng chạy đúng. Ở phiên bản đầu của sản phẩm, nhóm đã chạy thủ công 28 ca kiểm thử theo chức năng trong tháng 4 và tháng 5 năm 2026, phần lớn đạt, còn một số tình huống không đạt ở đăng nhập và chatbot. Chức năng của khách hàng trên phiên bản hiện tại được kiểm tra bằng bộ testcase ở mục 6.4.3."),
("Ngày thực hiện và kết quả thực tế được ghi khi tổ chức kiểm thử.", "Với chức năng đã có ở phiên bản đầu, ngày thiết kế và ngày chạy lần 1 được ghi theo hồ sơ kiểm thử của phiên bản đó. Cột Trạng thái ghi kết quả chạy trên phiên bản hiện tại, gồm Đạt hoặc Không đạt."),
("với tỉ lệ đạt hoàn toàn ở lượt chạy gần nhất.", "và đều đạt ở lượt chạy gần nhất."),
# chuong 7
("Tư vấn 24/7 ||", "Tư vấn 24/7 ||") if False else None,
("RRF tăng Hit@5 lên 0,700 và Faithfulness lên 0,681 so với chỉ dùng vector", "Hit@5 của RRF là 0,700, của vector là 0,667; chênh lệch trong mức nhiễu"),
("Kịch bản không lỗi tăng từ 53,3% lên 93,3% (p < 0,001)", "Kịch bản không lỗi tự động tăng từ 53,3% lên 93,3% (p < 0,001); văn phong kém tự nhiên và kém hấp dẫn hơn một lần gọi (p < 0,001)"),
("Precision@10 0,942 và nDCG@10 0,803, so với 0,787 và 0,614 khi xếp theo phổ biến; tỉ lệ vi phạm giảm từ 21,2% xuống 5,8%", "Precision@10 0,942 và nDCG@10 0,803, so với 0,787 và 0,614 khi xếp theo phổ biến; xếp ngẫu nhiên đạt 0,724 và 0,522"),
("bộ định tuyến đúng 37 trên 40 câu, tức 92,5%.", "bộ định tuyến đúng 37 trên 40 câu, tức 92,5%. Với cỡ mẫu này, khoảng tin cậy 95% theo phương pháp Wilson là từ 80% đến 97%."),
("lần đo lại đạt kết quả trên.", "lần đo lại đạt kết quả trên. Lần đo lại dùng chính 40 câu cũ, nên kết quả có thể cao hơn thực tế vì nhóm đã biết các câu sai khi sửa."),
("Kết quả quan trọng nhất là không có sản phẩm nào", "Lần thử 2 chạy lại đúng 32 câu của lần thử 1 sau khi sửa, nên chưa phải là kết quả trên dữ liệu mới. Kết quả quan trọng nhất là không có sản phẩm nào"),
("còn kiểm tra xung đột chỉ mất dưới 1 ms vì dùng luật.", "còn kiểm tra xung đột theo hoạt chất chỉ mất dưới 1 ms vì dùng luật trong bộ nhớ, không truy vấn Neo4j."),
("Đây là lý do hệ thống dùng cấu hình RRF làm mặc định.", "Hit@5 chỉ hơn một câu trên 30 câu nên chưa thể coi là cải thiện rõ. Nhóm chọn RRF làm mặc định vì chi phí thời gian rất nhỏ và không chỉ số truy xuất nào giảm."),
("Mục này đánh giá engine gợi ý của trang Gợi ý routine (GoiYContentBased) trên dữ liệu sản phẩm thật,", "Mục này đánh giá bộ gợi ý theo hồ sơ da của trang Gợi ý routine (mục 5.1.4, lớp GoiYContentBased) trên dữ liệu sản phẩm thật. Kết quả không đại diện cho bộ gợi ý lai thích ứng ở mục 5.1.3, bộ này chưa được đo và nhóm chưa làm thí nghiệm loại bỏ từng thành phần. Thực nghiệm"),
("Riêng Precision@5 chưa đủ ngưỡng sau hiệu chỉnh.", "Precision@10 và tỉ lệ vi phạm là hai cách nhìn của cùng một số đo, vì mọi sản phẩm không vi phạm đều được tính là phù hợp (0,942 + 0,058 = 1). Do đó, thực chất chỉ có ba kết quả độc lập. Xếp ngẫu nhiên đã đạt 0,724, nên phần hệ thống đóng góp thêm ở Precision@10 là 0,218 so với ngẫu nhiên và 0,155 so với phổ biến. Riêng Precision@5 chưa đủ ngưỡng sau hiệu chỉnh."),
("Hệ thống tốt hơn xếp ngẫu nhiên ở mọi chỉ số.", "Hệ thống tốt hơn xếp ngẫu nhiên ở mọi chỉ số chất lượng."),
("Thực nghiệm còn ba giới hạn.", "Thực nghiệm còn bốn giới hạn. Kết quả sau khi sửa được đo trên chính 24 hồ sơ đã dùng để phát hiện lỗi."),
("Thực nghiệm còn hạn chế: mỗi sản phẩm chỉ sinh một lần,", "Thực nghiệm còn hạn chế. Nhánh A không được qua vòng tự sửa như khi vận hành, nên phép so sánh chưa công bằng với cách một lần gọi kèm tự sửa. Ngoài ra, mỗi sản phẩm chỉ sinh một lần,"),
("Thứ nhất, gợi ý theo hồ sơ da đạt Precision@10 0,942 và nDCG@10 0,803, cao hơn có ý nghĩa thống kê so với cách xếp theo độ phổ biến, đồng thời giảm tỉ lệ gợi ý vi phạm hồ sơ từ 21,2% xuống 5,8%. Thứ hai, nhóm agent viết kịch bản tăng tỉ lệ kịch bản không lỗi từ 53,3% lên 93,3%. Thứ ba, tìm kiếm lai bằng RRF cải thiện cả độ chính xác truy xuất lẫn độ bám ngữ cảnh của câu trả lời so với chỉ dùng vector.",
 "Thứ nhất, gợi ý theo hồ sơ da đạt Precision@10 0,942 và nDCG@10 0,803, cao hơn có ý nghĩa thống kê so với cách xếp theo độ phổ biến. Thứ hai, nhóm agent viết kịch bản tăng tỉ lệ kịch bản không lỗi tự động từ 53,3% lên 93,3%. Thứ ba, công cụ đồ thị không trả về sản phẩm sai điều kiện trong 32 câu thử. Tìm kiếm lai bằng RRF cho số đo truy xuất cao hơn tìm kiếm thuần vector, nhưng chênh lệch còn nằm trong mức nhiễu."),
("Hệ thống có ba kết quả nổi bật.", "Hệ thống có ba kết quả đáng chú ý."),
("Kiểm tra xung đột chạy dưới 1 ms và luôn cho cùng một kết quả với cùng một giỏ hàng.", "Kiểm tra xung đột luôn cho cùng một kết quả với cùng một giỏ hàng, dù tính đúng của bộ luật vẫn cần chuyên gia duyệt."),
# chuong 8
("tìm kiếm thông minh năm nhánh, kèm lý do phù hợp", "tìm kiếm thông minh năm nhánh, kèm lý do phù hợp; mới đo chất lượng bộ gợi ý theo hồ sơ da"),
("Các ngưỡng như thứ hạng thành phần và việc hạ mức cho sản phẩm rửa trôi do nhóm tự đặt. Chatbot và trang giỏ hàng còn dùng hai bộ luật khác nhau.", "Các ngưỡng như thứ hạng thành phần và việc hạ mức cho sản phẩm rửa trôi do nhóm tự đặt. Trang giỏ hàng, công cụ của agent và quét nhãn dùng chung bộ 55 cặp, nhưng mức dự phòng cuối và luồng hội thoại cũ vẫn dùng bộ luật ba cặp. Nhóm chưa đo độ chính xác của cảnh báo xung đột và của bước đọc ảnh nhãn."),
("Bộ dữ liệu đánh giá còn nhỏ. Bộ định tuyến được đo trên 40 câu, nhãn đúng của bộ RAG được sinh tự động và chưa có người gán.", "Bộ dữ liệu đánh giá còn nhỏ. Bộ định tuyến được đo trên 40 câu, bộ RAG trên 30 câu, nhãn đúng của bộ RAG được sinh tự động và chưa có người gán. Bốn thực nghiệm (định tuyến, công cụ đồ thị, RAG và gợi ý) được chạy lại trên chính bộ dữ liệu đã dùng để phát hiện lỗi. Kết quả vì vậy gắn với phiên bản mã nguồn, cấu hình và hạn mức mô hình tại thời điểm đo, chỉ phản ánh xu hướng. Bộ gợi ý lai thích ứng chưa được đo."),
("Hạ tầng vận hành còn đơn giản.", "Hiệu năng và hạ tầng vận hành. Trang chủ trên máy chủ AWS cần khoảng 5,6 đến 6,4 giây mới trả byte đầu tiên, chưa đạt trải nghiệm mua sắm tốt. Hệ thống chưa chạy với lưu lượng người dùng thật."),
("Hợp nhất kiểm tra xung đột của chatbot về cùng bộ luật với trang giỏ hàng, và mời dược sĩ", "Bỏ bộ luật ba cặp ở mức dự phòng và luồng hội thoại cũ, và mời dược sĩ"),
("- Đo hiệu năng của hệ thống trên máy chủ AWS dưới tải thực tế.", "- Tìm nguyên nhân trang chủ phản hồi chậm trên máy chủ AWS, tối ưu rồi đo lại dưới tải thực tế."),
("Phát triển ứng dụng di động để gửi", "Hoàn thiện và phát hành ứng dụng di động để gửi"),
("Thứ nhất, mỗi gợi ý đều kèm lý do phù hợp, giúp khách hiểu vì sao sản phẩm được đề xuất.", "Thứ nhất, mỗi gợi ý đều kèm lý do phù hợp, giúp khách hiểu vì sao sản phẩm được đề xuất, dù độ đúng của lý do loại da còn phải cải thiện."),
("Chương 6 đã trình bày", "Chương 6 đã trình bày") if False else None,
("mỗi gợi ý đều kèm lý do phù hợp. Thứ hai, đồ thị", "mỗi gợi ý đều kèm lý do phù hợp. Thứ hai, đồ thị") if False else None,
]
for x in T:
    if x:
        rep(cite(x[0]), cite(x[1]))
# muc tieu canh bao xung dot: chen sau bullet chatbot o 1.3.2
p = B[1016]
assert "Xây dựng chatbot tư vấn theo kiến trúc RAG" in txt(p)
e = copy.deepcopy(p); set_text(e, "- Xây dựng chức năng cảnh báo xung đột hoạt chất trong giỏ hàng và trên ảnh nhãn bằng bộ luật có nguồn tham khảo."); p.addnext(e)
for t in (B[4060],):
    rows = t.findall(qn("w:tr"))
    r = next(x for x in rows if "Chatbot RAG" in txt(x))
    n = copy.deepcopy(r)
    for tc, v in zip(n.findall(qn("w:tc")), ("Cảnh báo xung đột hoạt chất trong giỏ hàng và ảnh nhãn", "11 luật, 55 cặp, có cảnh báo ở giỏ hàng, đơn nháp và quét nhãn; chưa đo độ chính xác và chưa có chuyên gia duyệt", "Hoàn thành chức năng")):
        set_text(tc.find(qn("w:p")), v)
    r.addnext(n)
# 4.3: quan he do thi
t = B[2105] if B[2105].tag == qn("w:tbl") else next(x for x in B[2100:2110] if x.tag == qn("w:tbl"))
for r in t.findall(qn("w:tr")):
    c = r.findall(qn("w:tc"))
    if "OF_BRAND" in txt(r):
        set_text(c[1].find(qn("w:p")), "OF_BRAND, IN_CATEGORY, CHILD_OF, MADE_IN")
        set_text(c[2].find(qn("w:p")), "Thương hiệu; danh mục lá và cây danh mục; xuất xứ")
    if "SUITABLE_FOR" in txt(r):
        set_text(c[1].find(qn("w:p")), "SUITABLE_FOR, TARGETS, HAS_BENEFIT, HELPS")
        set_text(c[2].find(qn("w:p")), "Sản phẩm hợp loại da, nhắm vấn đề da, có công dụng; thành phần giúp cải thiện vấn đề da; có ghi nguồn dữ liệu")
    if "CO_PURCHASED" in txt(r):
        t.remove(r)
# 8.4 gop vao 8.2
assert "giới hạn cần lưu ý" in txt(B[4089])
sp = B[4090].find(qn("w:pPr")).find(qn("w:sectPr"))
assert sp is not None
pp = B[4088].find(qn("w:pPr"))
jc = OxmlElement("w:jc"); jc.set(qn("w:val"), "left")
for z in pp.findall(qn("w:jc")):
    pp.remove(z)
pp.append(jc); pp.append(sp)
for i in (4089, 4090):
    body.remove(B[i])
sub_p(B[2662], "Hệ thống gợi ý kết hợp nhiều kỹ thuật, mỗi kỹ thuật phục vụ một vị trí hiển thị khác nhau. Với khách", "Với khách")
for p in body.iter(qn("w:p")):
    if txt(p) == NAME_EN:
        sub_p(p, "LLM-RAG", "LLM\u2011RAG")
# hieu nang web
e = copy.deepcopy(B[4014])
for r in e.findall(qn("w:r"))[1:]:
    e.remove(r)
set_text(e, "Nhóm cũng đo thời gian tải trang chủ trên máy chủ AWS bằng công cụ curl từ máy phát triển, ngày 01/12/2026, năm lần liên tiếp. Lần đầu mất 19,2 giây mới nhận byte đầu tiên, trong đó có khoảng 8,4 giây phân giải tên miền và bắt tay kết nối. Bốn lần sau, byte đầu tiên đến sau 5,6 đến 6,4 giây và tải xong trang HTML khoảng 0,7 MB sau 7,2 đến 10,1 giây. Vì thời gian kết nối ở bốn lần sau dưới 1 giây, phần lớn độ trễ nằm ở máy chủ khi dựng trang. Nhóm chưa xác định nguyên nhân cụ thể. Phép đo chỉ gồm năm lần từ một địa điểm nên chưa phải là kiểm thử tải.")
B[4014].addnext(e)
# SVD, RMSE, MAE
for t in (B[938],):
    for r in t.findall(qn("w:tr")):
        if txt(r.findall(qn("w:tc"))[0]) in ("SVD", "RMSE", "MAE"):
            t.remove(r)
for i in (1110, 1111):
    body.remove(B[i])
rep("RMSE phạt nặng các sai số lớn, còn MAE cho biết sai số tuyệt đối trung bình. SkinSyntaxVN không dự đoán số sao mà xếp hạng danh sách sản phẩm, nên nhóm không dùng hai độ đo này và chọn nhóm độ đo xếp hạng ở mục tiếp theo.",
    "Các độ đo tiêu biểu là căn bậc hai sai số bình phương trung bình và sai số tuyệt đối trung bình. SkinSyntaxVN không dự đoán số sao mà xếp hạng danh sách sản phẩm, nên nhóm không dùng nhóm độ đo này và chọn nhóm độ đo xếp hạng ở mục tiếp theo.")
for p in body.iter(qn("w:p")):
    t = txt(p)
    ed = [(m.start(1), m.end(1), str(int(m[1]) - 2)) for m in re.finditer(r"\(2\.(\d+)\)", t) if int(m[1]) >= 8]
    if ed:
        char_edit(p, ed)

# ================= dac ta =================
import json
specs = {}
for s in json.load(open(S + "/out8/all.json", encoding="utf-8")):
    m = re.match(r"UC(\d+)(.*)", s["code"])
    specs[f"UC{int(m[1]) - 1 if int(m[1]) > 41 else int(m[1]):02d}{m[2]}"] = s
n = k = 0
cur = None
for i in range(1328, 1610):
    e = B[i]
    if e.tag == qn("w:p"):
        m = re.search(r"Đặc tả use case (UC[\d.]+)", txt(e))
        if m:
            cur = m[1]
        continue
    ap = specs[cur]["actor_phu"]
    for p in e.iter(qn("w:p")):
        if txt(p) == "Actor phụ: Không" and ap != "Không":
            sub_p(p, "Không", ap); k += 1
        if cur == "UC02":
            if txt(p) == "Actor chính: Khách vãng lai":
                sub_p(p, "Khách vãng lai", specs[cur]["actor"])
            sub_p(p, "Khách vừa đăng ký xong hoặc đã đăng nhập, và đang ở giao diện Khảo sát da.", specs[cur]["tien"])
print("phat hien", n, "actor phu", k)


def branch_cell(tc, b):
    ps = tc.findall(qn("w:p"))
    lines = [f"{b['id']}. {b['dk']}"] + [f"{b['id']}.{j}. {x}" for j, x in enumerate(b["xl"], 1)]
    while len(ps) < len(lines):
        n_ = copy.deepcopy(ps[-1]); ps[-1].addnext(n_); ps.append(n_)
    for p in ps[len(lines):]:
        tc.remove(p)
    for p, ln in zip(ps, lines):
        set_text(p, ln)


for code in ("UC17", "UC25"):
    tb = next(B[i + 1] for i in range(1328, 1610) if B[i].tag == qn("w:p") and re.search(rf"Đặc tả use case {code} ", txt(B[i])))
    al = {b["id"]: b for b in specs[code]["alt"] + specs[code]["exc"]}
    for tc in tb.iter(qn("w:tc")):
        t = txt(tc)
        if code == "UC17" and t.startswith("5.1."):
            branch_cell(tc, al["5.1"])
        if code == "UC25":
            if t.startswith("3.1."):
                branch_cell(tc, al["3.1"])
            elif t.startswith("3.3."):
                branch_cell(tc, al["3.4"])
            elif t.startswith("3.4."):
                branch_cell(tc, al["3.5"])
    if code == "UC25":
        row = next(r for r in tb.findall(qn("w:tr")) if txt(r).startswith("3.2."))
        new = copy.deepcopy(row)
        branch_cell(new.find(qn("w:tc")), al["3.3"])
        row.addnext(new)

# ================= testcase =================
OLD = {"UC01", "UC02", "UC03", "UC06", "UC10", "UC11", "UC12.1", "UC12.2", "UC12.3", "UC13", "UC17", "UC18.1", "UC18.2", "UC18.3", "UC19", "UC24", "UC25", "UC28.1", "UC28.2",
       "UC29.1", "UC29.2", "UC29.3", "UC30.1", "UC32.1", "UC34", "UC35.1", "UC35.2", "UC36.1", "UC36.2", "UC36.3", "UC37.1", "UC37.2", "UC37.3", "UC39"}
cur = None
cnt = [0, 0, 0]
TC = []
for i in range(2757, 3972):
    e = B[i]
    if e.tag == qn("w:p"):
        t = txt(e)
        m = re.match(r"Test case ID: TC-(UC[\d.]+)", t)
        if m:
            cur = m[1].rstrip(".")
        if t.startswith("Ngày thiết kế test case:"):
            if cur in OLD:
                sub_p(e, t.split(": ")[1], "30/05/2026 (lần 1)" if cur == "UC10" else "20/04/2026 (lần 1)"); cnt[0] += 1
        if t.startswith("Ngày thực hiện test:"):
            v = t.split(": ")[1]
            a = "30/05/2026" if cur == "UC10" else "25/04/2026"
            sub_p(e, v, (f"{a} (lần 1, phiên bản đầu); ....../12/2026 (phiên bản hiện tại)" if cur in OLD else "....../12/2026")); cnt[1] += 1
    else:
        cells0 = [txt(c) for c in e.find(qn("w:tr")).findall(qn("w:tc"))]
        if cells0[:2] != ["Tiền điều kiện", "Mô tả"]:
            continue
        cnt[2] += 1
        ws = [1330, 2080, 1800, 2640, 938]
        g = e.find(qn("w:tblGrid"))
        for c in list(g):
            g.remove(c)
        for w in ws:
            c = OxmlElement("w:gridCol"); c.set(qn("w:w"), str(w)); g.append(c)
        for ri, r in enumerate(e.findall(qn("w:tr"))):
            tcs = r.findall(qn("w:tc"))
            if len(tcs) == 4:
                nc = copy.deepcopy(tcs[-1])
                ps = nc.findall(qn("w:p"))
                for p in ps[1:]:
                    nc.remove(p)
                if ri == 0:
                    set_text(ps[0], "Trạng thái")
                else:
                    for x in ps[0].findall(qn("w:r")):
                        ps[0].remove(x)
                    TC.append((cur, txt(tcs[0]), txt(tcs[1]), txt(tcs[2]), txt(tcs[3])))
                tcs[-1].addnext(nc)
                for c, w in zip(r.findall(qn("w:tc")), ws):
                    c.find(qn("w:tcPr")).find(qn("w:tcW")).set(qn("w:w"), str(w))
            elif len(tcs) == 1:
                gs = tcs[0].find(qn("w:tcPr")).find(qn("w:gridSpan"))
                gs.set(qn("w:val"), "5")
        for uc, bi, key in (("UC25", "3.1", "thẻ đơn nháp gồm sản phẩm"), ("UC17", "5.1", "chờ chuyển khoản")):
            if cur == uc:
                for r in e.findall(qn("w:tr")):
                    c = r.findall(qn("w:tc"))
                    if len(c) == 5 and key in txt(c[3]):
                        ps = c[3].findall(qn("w:p"))
                        for p in ps[1:]:
                            c[3].remove(p)
                        set_text(ps[0], " ".join(next(x for x in specs[uc]["alt"] if x["id"] == bi)["xl"]))
        if cur == "UC25":
            rows = e.findall(qn("w:tr"))
            r = next(x for x in rows if "Vui lòng đăng nhập để xác nhận" in txt(x))
            nr = copy.deepcopy(r)
            c = nr.findall(qn("w:tc"))
            b = [x for x in specs["UC25"]["alt"] if x["id"] == "3.3"][0]
            print("UC25 tc:", [txt(x) for x in rows])
            set_text(c[2].find(qn("w:p")), b["data"])
            set_text(c[3].find(qn("w:p")), " ".join(b["xl"]))
            tp = c[1].find(qn("w:p"))
            m = re.match(r"(TC-UC25-)(\d+)", txt(tp))
            rr = tp.findall(qn("w:r"))
            for x in rr[1:]:
                tp.remove(x)
            set_text(tp, f"{m[1]}{int(m[2]) + 1:02d}")
            r2 = copy.deepcopy(tp.find(qn("w:r")))
            for x in list(r2):
                if x.tag != qn("w:rPr"):
                    r2.remove(x)
            r2.append(OxmlElement("w:br")); t_ = OxmlElement("w:t"); t_.text = "Mã OTP đặt hàng không đúng hoặc đã hết hạn"; r2.append(t_); tp.append(r2)
            r.addnext(nr)
            seen = False
            for x in e.findall(qn("w:tr")):
                if x is nr:
                    seen = True
                    continue
                if seen:
                    for p in x.iter(qn("w:p")):
                        m2 = re.search(r"TC-UC25-(\d+)", txt(p))
                        if m2:
                            char_edit(p, [(m2.start(1), m2.end(1), f"{int(m2[1]) + 1:02d}")])
print("tc", cnt, len(TC))
json.dump(TC, open(S + "/v8/tc.json", "w", encoding="utf-8"), ensure_ascii=False)


# ================= hinh =================
def swap(e, path, wmax=None, hmax=None):
    bl = list(e.iter(qn("a:blip")))[0]
    im = Image.open(path)
    old = bl.get(qn("r:embed"))
    buf = io.BytesIO()
    im.convert("RGB").quantize(colors=128, dither=0).save(buf, "PNG", optimize=True)
    buf.seek(0)
    rid, _ = d.part.get_or_add_image(buf)
    bl.set(qn("r:embed"), rid)
    for ext in list(e.iter(qn("wp:extent"))) + list(e.iter(qn("a:ext"))):
        if ext.get("cx"):
            pass
    w = wmax or int(15 * 360000)
    hm = hmax or int(21 * 360000)
    h = int(w * im.height / im.width)
    if h > hm:
        w, h = int(w * hm / h), hm
    for ext in e.iter(qn("wp:extent")):
        ext.set("cx", str(w)); ext.set("cy", str(h))
    for x in e.iter(qn("a:xfrm")):
        x.find(qn("a:ext")).set("cx", str(w)); x.find(qn("a:ext")).set("cy", str(h))


def img_before(i):
    e = B[i].getprevious()
    while not list(e.iter(qn("a:blip"))):
        e = e.getprevious()
    return e


c = [0, 0]
old_no = lambda u: u if u < 41 else u + 1
miss = []
for i, e in enumerate(B):
    if e.tag != qn("w:p") or not (940 < i < 4655):
        continue
    t = txt(e)
    m = re.match(r"Hình 3\.\d+ Sơ đồ activity UC(\d+) ", t)
    if m:
        f = f"{S}/act8/UC{old_no(int(m[1])):02d}"
        last = img_before(i)
        prev = last.getprevious()
        two = bool(list(prev.iter(qn("a:blip"))))
        if two and os.path.exists(f + "_a.png"):
            swap(prev, f + "_a.png"); swap(last, f + "_b.png")
        elif not os.path.exists(f + "_a.png"):
            if two:
                body.remove(prev)
            swap(last, f + ".png")
        else:
            miss.append((t, two))
        c[0] += 1
    m = re.match(r"Hình 4\.\d+ Sơ đồ tuần tự UC(\d+)((?:\.\d+)?) ", t)
    if m:
        swap(img_before(i), f"{S}/seq8/UC{old_no(int(m[1])):02d}{m[2]}_sequence.png")
        c[1] += 1
    if t.startswith("Hình 4.83 "):
        swap(img_before(i), S + "/v8/4.83.png")
    if t.startswith("Hình 6.1 "):
        im = Image.open(S + "/v8/v8_home0.png").crop((0, 0, 1425, 440)); im.save(S + "/v8/h61.png")
        swap(img_before(i), S + "/v8/h61.png")
print("hinh", c, miss)
rep("Trang chủ với các khối gợi ý theo hồ sơ da", "Trang chủ với thanh tìm kiếm, từ khóa phổ biến và tìm theo hoạt chất", None)
e = copy.deepcopy(B[2716]); set_text(e, "Một số ảnh sản phẩm còn logo hoặc giá khuyến mãi của nguồn dữ liệu như đã nêu ở mục 1.4.2, giá áp dụng là giá hiển thị bằng chữ dưới ảnh.")
B[2716].addnext(e)
rep("AI Idol Service", "Dịch vụ Syna - KOC ảo", None)


# ================= cong thuc =================
def mr(t, plain=False):
    return f'<m:r><m:rPr><m:sty m:val="{"p" if plain else "i"}"/></m:rPr><w:rPr><w:rFonts w:ascii="Cambria Math" w:hAnsi="Cambria Math"/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr><m:t xml:space="preserve">{t.replace("&", "&amp;").replace("<", "&lt;")}</m:t></m:r>'


R = lambda t: mr(t)
Pn = lambda t: mr(t, True)
F = lambda a, b: f"<m:f><m:num>{a}</m:num><m:den>{b}</m:den></m:f>"
SUB = lambda a, b: f"<m:sSub><m:e>{a}</m:e><m:sub>{b}</m:sub></m:sSub>"
SUP = lambda a, b: f"<m:sSup><m:e>{a}</m:e><m:sup>{b}</m:sup></m:sSup>"


def SUM(lo, e, hi=""):
    hide = '<m:supHide m:val="1"/>' if not hi else ""
    lh = '<m:subHide m:val="1"/>' if not lo else ""
    return f'<m:nary><m:naryPr><m:chr m:val="∑"/><m:limLoc m:val="undOvr"/>{lh}{hide}</m:naryPr><m:sub>{lo}</m:sub><m:sup>{hi}</m:sup><m:e>{e}</m:e></m:nary>'


def Q(t):
    """chuoi thuong: chu cai don thi nghieng, tu nhieu chu thi dung thang"""
    return "".join(mr(x, len(re.sub(r"[^A-Za-zÀ-ỹ]", "", x)) > 1) for x in re.findall(r"[A-Za-zÀ-ỹ@]+|[^A-Za-zÀ-ỹ@]+", t))


RP = SUB(R("Rec"), R("K"))
EQ = {
 "WR": Q("WR = ") + F(R("v"), Q("v + m")) + Q(" · R + ") + F(R("m"), Q("v + m")) + Q(" · C"),
 "tfidf": Q("w(t, d) = tf(t, d) · log ") + F(R("N"), Q("df(t)")),
 "cos": Q("cos(A, B) = ") + F(Q("A · B"), Q("‖A‖ · ‖B‖")),
 "jac": Q("J(A, B) = ") + F(Q("|A ∩ B|"), Q("|A ∪ B|")),
 "score": Q("score(u, i) = ") + SUM(R("k"), SUB(R("w"), R("k")) + Q(" · ") + SUB(R("s"), R("k")) + Q("(u, i)")),
 "P": Q("Precision@K = ") + F(Q("|Rel ∩ ") + RP + Q("|"), R("K")),
 "Rc": Q("Recall@K = ") + F(Q("|Rel ∩ ") + RP + Q("|"), Q("|Rel|")),
 "F1": SUB(R("F"), R("1")) + Q("@K = ") + F(Q("2 · Precision@K · Recall@K"), Q("Precision@K + Recall@K")),
 "MRR": Q("MRR = ") + F(R("1"), Q("|Q|")) + SUM(Q("q ∈ Q"), F(R("1"), SUB(Pn("rank"), R("q")))),
 "DCG": Q("DCG@K = ") + SUM(Q("i = 1"), F(SUB(Pn("rel"), R("i")), SUB(Pn("log"), R("2")) + Q("(i + 1)")), R("K")) + Q(" ,    nDCG@K = ") + F(Q("DCG@K"), Q("IDCG@K")),
 "BM": Q("BM") + Pn("25") + Q("(q, d) = ") + SUM(Q("t ∈ q"), Q("IDF(t) · ") + F(Q("tf(t, d) · (") + SUB(R("k"), R("1")) + Q(" + 1)"), Q("tf(t, d) + ") + SUB(R("k"), R("1")) + Q(" · (1 − b + b · ") + F(Q("|d|"), Pn("avgdl")) + Q(")"))),
 "RRF": Q("RRF(d) = ") + SUM(R("r"), F(R("1"), Q("k + ") + SUB(Pn("rank"), R("r")) + Q("(d)"))) + Q(" ,    ") + Pn("thường chọn ") + Q("k = 60"),
 "decay": Q("w(Δt) = ") + SUP(R("e"), Q("−λ·Δt")) + Q(" ,    λ = ") + F(Pn("ln 2"), R("T")),
 "behav": SUB(R("U"), Pn("hv")) + Q(" = ") + SUM(Q("k ∈ A"), F(SUB(R("w"), R("k")), SUM(Q("j ∈ A"), SUB(R("w"), R("j")))) + Q(" · ") + SUB(R("U"), R("k"))),
 "query": R("U") + Q(" = 0,50 · ") + SUB(R("U"), Pn("hv")) + Q(" + 0,50 · ") + SUB(R("V"), Pn("hs")),
 "final": Q("Score(u, i) = 0,70 · cos(U, ") + SUB(R("V"), R("i")) + Q(") + 0,20 · ") + SUB(R("S"), Pn("da")) + Q(" + 0,10 · ") + SUB(R("S"), Pn("ngân sách")),
 "compat": R("C") + Q(" = 100 · ") + F(SUM(Q("k ∈ E"), SUB(R("e"), R("k"))), SUM(Q("k ∈ E"), SUB(R("w"), R("k")))),
 "routine": SUB(Pn("score"), Pn("chu trình")) + Q(" = score(u, i) + 0,6 · C"),
 "sim": Q("sim(a, b) = 0,40 · J(") + SUB(R("I"), R("a")) + Q(", ") + SUB(R("I"), R("b")) + Q(") + 0,25 · c + 0,15 · J(") + SUB(R("G"), R("a")) + Q(", ") + SUB(R("G"), R("b")) + Q(")"),
 "sim2": Q("+ 0,10 · J(") + SUB(R("K"), R("a")) + Q(", ") + SUB(R("K"), R("b")) + Q(") + 0,10 · b"),
 "search": Q("Score = 0,35 · g + 0,30 · m + 0,20 · h + 0,15 · u"),
 "flashp": SUB(R("S"), Pn("cá nhân")) + Q(" = 0,55 · ") + SUB(R("S"), Pn("hành vi")) + Q(" + 0,45 · ") + SUB(R("S"), Pn("hồ sơ")),
 "flash": SUB(R("S"), Pn("Flash Sale")) + Q(" = 0,50 · ") + SUB(R("S"), Pn("cá nhân")) + Q(" + 0,30 · ") + SUB(R("S"), Pn("giảm giá")) + Q(" + 0,20 · ") + SUB(R("S"), Pn("đánh giá")),
}


def eq_into(p, key, num):
    for x in list(p):
        if x.tag != qn("w:pPr"):
            p.remove(x)
    p.append(parse_xml(f'<w:r {nsdecls("w")}><w:tab/></w:r>'))
    p.append(parse_xml(f'<m:oMath xmlns:m="{MNS}" {nsdecls("w")}>{EQ[key]}</m:oMath>'))
    p.append(parse_xml(f'<w:r {nsdecls("w")}><w:tab/><w:t>({num})</w:t></w:r>'))


HEADS = [("WR = v/", "WR"), ("w(t, d) =", "tfidf"), ("cos(A, B) =", "cos"), ("J(A, B) =", "jac"), ("score(u, i) =", "score"), ("Precision@K = |", "P"), ("Recall@K =", "Rc"), ("F1@K =", "F1"), ("MRR = (1", "MRR"), ("DCG@K = Σ", "DCG"), ("BM25(q, d) =", "BM"), ("RRF(d) = Σ", "RRF")]
ne = 0
EQP = B[2663]
for p in list(body.iterchildren(qn("w:p"))):
    t = txt(p)
    m = re.search(r"\((\d\.\d+)\)$", t)
    if not m:
        continue
    for h, key in HEADS:
        if t.startswith(h):
            eq_into(p, key, m[1]); ne += 1
print("eq", ne)

# ================= chuong 5 =================
H3T = B[2698 + 1]           # Heading 3 mau: 6.1.1
assert "6.1.1" in txt(H3T), txt(H3T)
CONT = B[2665]
TBL, CAPT, FIGP, CAPF = B[2688], B[2687], B[2674], B[2675]
bid = [500000]


def mk_head(t):
    e = copy.deepcopy(H3T)
    for x in list(e):
        if x.tag in (qn("w:bookmarkStart"), qn("w:bookmarkEnd")):
            e.remove(x)
    set_text(e, t)
    return e


def mk_p(t):
    e = copy.deepcopy(CONT)
    set_text(e, cite(t))
    return e


def mk_cap(tpl, t):
    e = copy.deepcopy(tpl)
    rs = [r for r in e.findall(qn("w:r"))]
    for x in list(e):
        if x.tag in (qn("w:bookmarkStart"), qn("w:bookmarkEnd")):
            e.remove(x)
    tt = rs[-1].find(qn("w:t")); tt.text = " " + t; tt.set(qn("xml:space"), "preserve")
    return e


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
        base = tcs[0]
        for x in tcs[1:]:
            r.remove(x)
        cells = [base] + [copy.deepcopy(base) for _ in vals[1:]]
        for a_, b_ in zip(cells, cells[1:]):
            a_.addnext(b_)
        for tc, v, w in zip(cells, vals, ws):
            tc.find(qn("w:tcPr")).find(qn("w:tcW")).set(qn("w:w"), str(w))
            set_text(tc.find(qn("w:p")), cite(v))
            if tpl is hr:
                kn = OxmlElement("w:keepNext"); tc.find(qn("w:p")).find(qn("w:pPr")).insert(0, kn)
        return r
    e.append(row(hr, head))
    for v in rows:
        e.append(row(br, v))
    return e


def spacer():
    e = copy.deepcopy(B[2689]) if B[2689].tag == qn("w:p") and not txt(B[2689]) else None
    return e


start, end = 2661, 2695
old = B[start:end + 1]
anchor = B[start - 1]
for e in old:
    body.remove(e)
H3T_sec = None
eqn = 1
at = anchor
keep = set()


def put(e):
    global at
    at.addnext(e)
    at = e


for x in CH5:
    if x[0] == "KEEP":
        put(B[x[1]]); keep.add(x[1])
        if x[1] == 2688 or x[1] == 2671:
            pass
    elif x[0] in ("H3",):
        put(mk_head(x[1]))
    elif x[0] == "P":
        put(mk_p(x[1]))
    elif x[0] == "EQ":
        eqn += 1
        e = copy.deepcopy(EQP); eq_into(e, x[1], f"5.{eqn}"); put(e)
        if x[1] == "sim":
            for z in e.findall(qn("w:r"))[1:]:
                e.remove(z)
            e = copy.deepcopy(EQP); eq_into(e, "sim2", f"5.{eqn}"); put(e)
    elif x[0] == "T":
        put(mk_cap(CAPT, x[1])); put(mk_tbl(x[2], x[3], x[4]))
        s_ = spacer()
        if s_ is not None:
            put(s_)
    elif x[0] == "F":
        e = copy.deepcopy(FIGP)
        for dp in e.iter(qn("wp:docPr")):
            dp.set("id", "95001")
        swap(e, x[1], int(15.5 * 360000)); put(e); put(mk_cap(CAPF, x[2]))
print("bo:", [i for i in range(start, end + 1) if i not in keep], "eq5", eqn)
rep("Hình 5.3 mô tả luồng dữ liệu ở bước viết kịch bản.", "Hình 5.4 mô tả luồng dữ liệu ở bước viết kịch bản.")
rep("Hình 5.2 tóm tắt toàn bộ luồng", "Hình 5.3 tóm tắt toàn bộ luồng")
rep("nên trang giỏ hàng và tính năng đọc ảnh nhãn dùng chung một nguồn.", "nên trang giỏ hàng, công cụ của agent và tính năng đọc ảnh nhãn dùng chung một nguồn.")
rep("Đó là gợi ý lai có lý do,", "Đó là các bộ gợi ý có lý do kèm theo,")

# ================= tu dien bo sung =================
H = ["Trường", "Kiểu", "Ràng buộc", "Ý nghĩa"]
W4 = [2300, 1300, 2500, 2688]
idx = next(i for i in range(2200, 2210) if "4.3.4" in txt(B[i]))
at = B[idx].getprevious()
DICT = [
 ("Collection product_favorites lưu sản phẩm yêu thích, mỗi cặp tài khoản và sản phẩm chỉ có một tài liệu.", "Từ điển dữ liệu collection product_favorites", [
  ["account_key", "String", "Duy nhất cùng product_id", "Khóa tài khoản, dạng email:<địa chỉ>"], ["product_id", "String", "Tham chiếu san_pham.ma_san_pham", "Sản phẩm được lưu"], ["saved_at", "Date", "Có index cùng account_key", "Thời điểm lưu"]]),
 ("Collection flash_sale_campaigns lưu chiến dịch Flash Sale. Danh sách sản phẩm được nhúng trong trường items.", "Từ điển dữ liệu collection flash_sale_campaigns", [
  ["ma_campaign", "Int32", "Sinh tăng dần", "Mã chiến dịch"], ["ten_campaign", "String", "Từ 2 đến 150 ký tự", "Tên chiến dịch"], ["mo_ta", "String", "", "Mô tả"], ["start_at, end_at", "Date", "Kết thúc sau bắt đầu", "Khung thời gian, lưu theo UTC"], ["is_active", "Boolean", "", "Đang bật hay tắt"],
  ["items.ma_san_pham", "String", "Không trùng khung giờ với chiến dịch khác đang bật", "Sản phẩm tham gia"], ["items.regular_price, items.flash_price", "Int32", "Giá Flash Sale thấp hơn giá niêm yết", "Giá niêm yết và giá ưu đãi"], ["items.phan_tram_giam", "Int32", "", "Phần trăm giảm"], ["created_at, updated_at", "Date", "", "Thời điểm tạo và cập nhật"]]),
 ("Collection reward_checkins ghi lượt điểm danh, còn reward_xu_ledger là sổ ghi mọi lần cộng xu. Mỗi nguồn cộng xu chỉ được ghi một lần nhờ khóa source_key.", "Từ điển dữ liệu các collection reward_checkins, reward_xu_ledger", [
  ["reward_checkins.ma_kh, date_vn", "Int32, String", "Duy nhất theo cặp", "Khách và ngày điểm danh theo giờ Việt Nam"], ["reward_checkins.streak_day", "Int32", "", "Ngày thứ mấy trong chuỗi 7 ngày"], ["reward_checkins.xu_awarded", "Int32", "", "Số xu đã nhận"],
  ["reward_xu_ledger.source_key", "String", "Duy nhất (unique index)", "Khóa chống cộng trùng"], ["reward_xu_ledger.source", "String", "video, checkin, watch_milestone, review", "Nguồn cộng xu"], ["reward_xu_ledger.ma_kh, date_vn", "Int32, String", "Có index", "Khách và ngày, dùng tính trần 300 xu"], ["reward_xu_ledger.amount_xu", "Int32", "Lớn hơn 0", "Số xu cộng"], ["reward_xu_ledger.meta", "Object", "", "Thông tin kèm theo"], ["customer_id, created_at", "String, Date", "Có ở cả hai collection", "Định danh khách và thời điểm ghi"]]),
 ("Một số trường có kiểu khác nhau giữa các collection do hệ thống được phát triển qua nhiều giai đoạn. Ví dụ, ma_san_pham là Int64 trong san_pham, String trong chi_tiet_hoa_don và Int32 trong nhật ký hành vi. Mã nguồn chuẩn hóa kiểu khi so khớp. Việc thống nhất kiểu trong cơ sở dữ liệu cần một đợt chuyển đổi dữ liệu và chưa được thực hiện.", None, None)]
for para, cap, rows in DICT:
    put(mk_p(para))
    if cap:
        put(mk_cap(next(B[i] for i in range(2204, 2205)), cap)); put(mk_tbl(H, rows, W4))
        s_ = spacer()
        if s_ is not None:
            put(s_)

# nhat ki: to vang cho can dien
for p in B[4220].iter(qn("w:p")):
    if "(nhóm bổ sung)" in txt(p):
        for r in p.findall(qn("w:r")):
            pr = r.find(qn("w:rPr"))
            if pr is None:
                pr = OxmlElement("w:rPr"); r.insert(0, pr)
            h = OxmlElement("w:highlight"); h.set(qn("w:val"), "yellow"); pr.append(h)

# bia: keo dong cuoi ve cung trang
for i in (5, 15, 24):
    B[i].find(qn("w:pPr")).find(qn("w:spacing")).set(qn("w:before"), "1300")
for i in (9, 19, 28):
    B[i].find(qn("w:pPr")).find(qn("w:spacing")).set(qn("w:before"), "1000")
for i, v in ((49, "right"), (55, "center"), (56, "center"), (57, "center")):
    q = Paragraph(B[i], d._body)
    t_ = txt(B[i])
    set_text(B[i], t_.strip())
    pp = B[i].get_or_add_pPr()
    for tg in ("w:ind", "w:jc", "w:tabs"):
        for z in pp.findall(qn(tg)):
            pp.remove(z)
    q.alignment = {"right": 2, "center": 1}[v]


e = B[60]
assert txt(e) == "Vũ Bích ViLâm Nguyễn Mỹ Ngọc"
pp = e.get_or_add_pPr()
for tg in ("w:ind", "w:jc", "w:tabs"):
    for z in pp.findall(qn(tg)):
        pp.remove(z)
for r in e.findall(qn("w:r")):
    e.remove(r)
q = Paragraph(e, d._body)
q.paragraph_format.tab_stops.add_tab_stop(Emu(2197 * 635), 1)
q.paragraph_format.tab_stops.add_tab_stop(Emu(6591 * 635), 1)
q.add_run("	Vũ Bích Vi	Lâm Nguyễn Mỹ Ngọc")


def is_b(r):
    pr = r.find(qn("w:rPr"))
    b = pr.find(qn("w:b")) if pr is not None else None
    return b is not None and b.get(qn("w:val")) not in ("0", "false")


for e in body.iterchildren(qn("w:p")):
    q = Paragraph(e, d._body)
    if q.style.name != "Content":
        continue
    bl = [r for r in e.findall(qn("w:r")) if is_b(r)]
    s_ = "".join(txt(r) for r in bl)
    if len(s_) < 60 or len(bl) != 1 or "." not in s_:
        continue
    lead = re.match(r"[^.]+\.", s_)[0]
    r = bl[0]
    if len(lead) >= len(s_.rstrip()):
        continue
    n_ = copy.deepcopy(r)
    r.find(qn("w:t")).text = lead
    n_.find(qn("w:t")).text = s_[len(lead):]
    n_.find(qn("w:t")).set(qn("xml:space"), "preserve")
    for tg in ("w:b", "w:bCs"):
        for z in n_.find(qn("w:rPr")).findall(qn(tg)):
            n_.find(qn("w:rPr")).remove(z)
    r.addnext(n_)
    print("bold fix:", lead[:60])

for w_ in warn:
    print("WARN", w_)
d.save(K + r"\KLTN_BaoCao_8Chuong_V8.docx")
