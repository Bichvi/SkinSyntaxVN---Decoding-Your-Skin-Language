# -*- coding: utf-8 -*-
"""Ghép báo cáo theo khung 8 chương (giống mẫu IUH) và tự đánh số lại mục, hình, bảng, công thức.

Cách dùng:  python assemble.py <out_content_all.py> <figs_out_dir>
Sau đó:     FIG_DIR=<figs_out_dir> python build_ch12.py <out.docx> <out_content_all.py>
Nội dung gốc nằm ở content_ch*.py (giữ nguyên), phần mới ở parts/*.py.
"""
import os, re, sys, shutil, json

B = os.path.dirname(os.path.abspath(__file__))
OUT, FIG_OUT = sys.argv[1], sys.argv[2]


def read(name):
    return open(os.path.join(B, name), encoding="utf-8").read()


def flatten(code):
    """Chạy thử phần nội dung với hàm giả, ghi lại từng lời gọi rồi sinh lại thành dòng lệnh tường minh,
    để tiêu đề/chú thích sinh bằng vòng lặp hay hàm phụ vẫn được đánh số."""
    calls = []
    def rec(name):
        return lambda *a, **k: calls.append((name, a, k))
    env = {n: rec(n) for n in ("H1", "H2", "H3", "H4", "P", "B", "T", "F", "PB", "EQ", "FIELD", "REF")}
    env.update({"Cm": lambda x: x, "Pt": lambda x: x, "re": re})
    try:
        exec(compile(code, "<part>", "exec"), env)
    except Exception as e:  # nếu không chạy được thì giữ nguyên văn bản
        print("  (không làm phẳng được: %s)" % e)
        return code
    out = []
    for name, a, k in calls:
        lit = lambda x: json.dumps(x, ensure_ascii=False) if isinstance(x, (str, list)) else repr(x)
        args = [lit(x) for x in a] + ["%s=%s" % (kk, lit(vv)) for kk, vv in k.items()]
        out.append("%s(%s)" % (name, ", ".join(args)))
    tail = ""
    if "NEW_REFS" in env:
        tail = "\nNEW_REFS = %r\n" % (env["NEW_REFS"],)
    return "\n".join(out) + tail


def part(name):
    p = os.path.join(B, "parts", name)
    if not os.path.exists(p):
        print("  (thiếu parts/%s – bỏ qua)" % name)
        return ""
    t = flatten(open(p, encoding="utf-8").read()) + "\n"
    # số hình/bảng tạm của từng phần mới được gắn tiền tố riêng để không trùng số cũ
    _PARTN[0] += 1
    return re.sub(r'(Hình|Bảng) (\d+\.(?:\d+|[xyz]))(?!\.\d|\d)', lambda m: "%s Q%d_%s" % (m.group(1), _PARTN[0], m.group(2)), t)


_PARTN = [0]


def cut(src, start, end=None):
    """Lấy đoạn từ dòng chứa `start` (kể cả) tới trước dòng chứa `end`."""
    i = src.index(start)
    i = src.rfind("\n", 0, i) + 1
    if end is None:
        return src[i:] + "\n"
    j = src.index(end, i)
    j = src.rfind("\n", 0, j) + 1
    return src[i:j]


c1, c2, c3, c3b, c4, c5, refs = (read(f) for f in (
    "content_ch1.py", "content_ch2.py", "content_ch3.py", "content_ch3b.py",
    "content_ch4.py", "content_ch5.py", "content_refs.py"))

G = {}  # đoạn nối viết mới
G["ch1_layout"] = '''H3("1.7.2  Cấu trúc các chương")
P("Ngoài phần đầu sách, tài liệu tham khảo và phụ lục, báo cáo gồm tám chương:")
B("Chương 1 – Giới thiệu: tính cấp thiết, khảo sát ba nhóm người dùng và đối thủ cạnh tranh, yêu cầu chức năng và phi chức năng, quy trình nghiệp vụ, mục tiêu và phạm vi dự án.",
  "Chương 2 – Nền tảng lý thuyết: hệ thống gợi ý, mô hình ngôn ngữ lớn và RAG, đồ thị tri thức, LangGraph, các cơ sở dữ liệu, kiến trúc phần mềm, bảo mật và các nghiên cứu liên quan.",
  "Chương 3 – Phân tích yêu cầu: tác nhân, use case, đặc tả use case, quy tắc nghiệp vụ, yêu cầu tích hợp AI và sơ đồ hoạt động.",
  "Chương 4 – Thiết kế hệ thống: sơ đồ tuần tự, kiến trúc, thiết kế cơ sở dữ liệu kèm từ điển dữ liệu và thiết kế giao diện.",
  "Chương 5 – Giải pháp công nghệ: cách nhóm hiện thực hệ thống gợi ý, chatbot LangGraph, RAG, kiểm tra xung đột hoạt chất và Syna AutoStudio.",
  "Chương 6 – Hiện thực và triển khai: môi trường phát triển, kết quả cài đặt, triển khai và kiểm thử.",
  "Chương 7 – Đánh giá và thảo luận: mức đáp ứng yêu cầu, chất lượng các thành phần AI và khảo sát người dùng.",
  "Chương 8 – Kết luận và hướng phát triển.")
P("Chương 1 đã xác định rõ vấn đề và nhu cầu của người dùng. "
  "Để giải quyết các nhu cầu đó, chương tiếp theo trình bày nền tảng lý thuyết và lý do lựa chọn từng công nghệ trong hệ thống.")
PB()
'''
G["ch3_head"] = '''H1("CHƯƠNG 3  PHÂN TÍCH YÊU CẦU")
P("Chương này chuyển các nhu cầu đã khảo sát ở chương 1 thành yêu cầu cụ thể của hệ thống. "
  "Phần đầu xác định tác nhân và danh sách use case, sau đó đặc tả từng use case theo luồng chính, luồng thay thế và ngoại lệ. "
  "Tiếp theo, nhóm tổng hợp các quy tắc nghiệp vụ, yêu cầu tích hợp AI và mô tả các quy trình chính bằng sơ đồ hoạt động.")
'''
G["ch3_tail"] = '''H2("3.9  Tóm tắt chương")
P("Chương 3 đã xác định bốn tác nhân, hai mươi bảy use case và đặc tả từng use case theo luồng chính, luồng thay thế và ngoại lệ. "
  "Các quy tắc nghiệp vụ và yêu cầu tích hợp AI là ràng buộc mà thiết kế ở chương 4 và giải pháp ở chương 5 phải đáp ứng.")
PB()
'''
G["ch4_head"] = '''H1("CHƯƠNG 4  THIẾT KẾ HỆ THỐNG")
P("Chương này trình bày thiết kế hệ thống dựa trên các yêu cầu ở chương 3. "
  "Sơ đồ tuần tự mô tả cách các thành phần phối hợp trong những luồng quan trọng nhất. "
  "Tiếp theo là kiến trúc tổng thể, thiết kế cơ sở dữ liệu kèm từ điển dữ liệu và thiết kế giao diện.")
'''
G["ch4_tail"] = '''H2("4.9  Tóm tắt chương")
P("Chương 4 đã trình bày kiến trúc nhiều dịch vụ, cơ sở dữ liệu MongoDB cùng từ điển dữ liệu, đồ thị tri thức Neo4j, cơ sở dữ liệu vector và giao diện. "
  "Chương 5 sẽ đi sâu vào cách nhóm giải quyết các bài toán kỹ thuật cốt lõi trong phần AI của hệ thống.")
PB()
'''
G["ch5_head"] = '''H1("CHƯƠNG 5  GIẢI PHÁP CÔNG NGHỆ")
P("Chương này trình bày cách nhóm hiện thực các thành phần AI, là phần tạo khác biệt của SkinSyntaxVN so với một website bán hàng thông thường. "
  "Mỗi mục nêu bài toán, giải pháp, công thức hoặc luồng xử lý và các cơ chế kiểm soát rủi ro đi kèm.")
'''
G["ch5_tail"] = '''H2("5.9  Tóm tắt chương")
P("Chương 5 đã trình bày năm giải pháp AI: gợi ý lai có lý do, chatbot điều phối bằng LangGraph, truy xuất và sinh câu trả lời, kiểm tra xung đột hoạt chất và quy trình sinh nội dung Syna AutoStudio. "
  "Điểm chung của các giải pháp là để mô hình ngôn ngữ chỉ diễn đạt, còn giá, tồn kho, đơn hàng và quyết định đăng tải được kiểm soát bằng mã nguồn.")
PB()
'''
G["ch6_head"] = '''H1("CHƯƠNG 6  HIỆN THỰC VÀ TRIỂN KHAI")
P("Chương này trình bày môi trường phát triển, kết quả cài đặt các phân hệ, cách triển khai và kết quả kiểm thử. "
  "Các ảnh màn hình được chụp từ hệ thống chạy thật với dữ liệu sản phẩm của cửa hàng.")
'''
G["ch6_tail"] = '''H2("6.9  Tóm tắt chương")
P("Chương 6 đã trình bày môi trường phát triển, giao diện của ba phân hệ, quy trình triển khai bằng Docker Compose và bộ kiểm thử theo từng use case. "
  "Chương 7 sẽ đánh giá mức đáp ứng yêu cầu và chất lượng các thành phần AI bằng số liệu đo.")
PB()
'''
G["ch7_head"] = '''H1("CHƯƠNG 7  ĐÁNH GIÁ VÀ THẢO LUẬN")
P("Chương này đánh giá hệ thống theo ba góc độ: mức đáp ứng yêu cầu nghiệp vụ, chất lượng các thành phần AI và cảm nhận của người dùng. "
  "Với mỗi kết quả, nhóm nêu rõ điều kiện đo để người đọc đánh giá đúng mức độ tin cậy.")
H2("7.1  Đánh giá mức độ đáp ứng yêu cầu nghiệp vụ")
P("Bảng 7.1 đối chiếu các nhóm yêu cầu đã khảo sát ở chương 1 với chức năng đã hiện thực và nơi kiểm chứng trong báo cáo.")
T("Bảng 7.1 Mức đáp ứng các nhóm yêu cầu",
  ["Nhóm yêu cầu", "Chức năng đã hiện thực", "Tác nhân", "Mức đáp ứng"],
  [["Tìm và chọn đúng sản phẩm", "Tìm kiếm hiểu từ không dấu, viết tắt; lọc theo loại da và vấn đề da; gợi ý lai kèm ô Vì sao phù hợp; sản phẩm tương tự theo thành phần", "Khách vãng lai, khách hàng", "Đáp ứng"],
   ["An toàn thành phần", "Cảnh báo cặp hoạt chất kỵ nhau trong giỏ hàng; đọc thành phần từ ảnh nhãn", "Khách hàng", "Đáp ứng"],
   ["Tư vấn 24/7", "Chatbot Syna trả lời từ dữ liệu cửa hàng, thêm giỏ và đặt hàng có OTP", "Khách hàng", "Đáp ứng"],
   ["Mua hàng", "Giỏ hàng, voucher, điểm tích lũy, thanh toán khi nhận hàng hoặc chuyển khoản QR có đối soát, theo dõi và hủy đơn", "Khách hàng", "Đáp ứng"],
   ["Vận hành cửa hàng", "Xử lý đơn, quản lý sản phẩm, tồn kho theo lô, trả lời đánh giá, hỏi đáp và tin nhắn", "Nhân viên, quản trị viên", "Đáp ứng"],
   ["Nội dung tiếp thị", "Syna AutoStudio tạo video sản phẩm có bước duyệt kịch bản; phòng livestream có ghim sản phẩm và mua ngay", "Quản trị viên, khách hàng", "Đáp ứng"],
   ["Dữ liệu ra quyết định", "Bảng điều khiển, báo cáo doanh thu, truy vấn tìm kiếm không có kết quả", "Quản trị viên", "Đáp ứng một phần"],
   ["Đánh giá sau dùng thử", "Phiếu khảo sát hài lòng theo thang Likert", "Người dùng thử", "Đang thu thập"]],
  [3.2, 7.3, 3, 2], size=10)
P("Phần lớn nhóm yêu cầu đã được đáp ứng và kiểm chứng ở chương 6. "
  "Nhóm dữ liệu ra quyết định mới dừng ở báo cáo mô tả, chưa có dự báo; khảo sát sau dùng thử chưa có kết quả nên chưa thể kết luận về mức hài lòng.")
'''
G["ch7_tail"] = '''H2("7.4  Thảo luận")
P("Kết quả cho thấy cách tách vai trò giữa mô hình ngôn ngữ và mã nguồn là quyết định quan trọng nhất của đề tài. "
  "Bộ định tuyến ý định tăng từ 52,5% lên 92,5% khi kết hợp lớp luật với lớp mô hình có ràng buộc đầu ra, và các công cụ đồ thị trả đúng toàn bộ 32 tình huống. "
  "Ngược lại, chất lượng truy xuất RAG còn thấp (Hit@5 0,233) vì mô hình nhúng chưa hiểu tốt tiếng Việt chuyên ngành mỹ phẩm, đây là điểm cần cải thiện trước tiên.")
P("Về phía người dùng, khảo sát nhu cầu 141 người xác nhận các vấn đề mà hệ thống giải quyết là có thật: 78% khách hàng không biết hoạt chất nào kỵ nhau và 89% muốn được cảnh báo trong giỏ. "
  "Tuy vậy, việc hệ thống có thực sự làm người dùng hài lòng hơn hay không cần được kiểm chứng bằng khảo sát sau dùng thử, nên nhóm chưa đưa ra kết luận ở điểm này.")
PB()
'''
G["ch8_limits"] = '''H2("8.4  Các giới hạn cần lưu ý khi đánh giá")
P("Các kết quả trong báo cáo gắn với phiên bản mã nguồn, cấu hình và dữ liệu tại thời điểm đo. "
  "Bộ đo định tuyến và RAG có quy mô nhỏ (40 và 30 câu) và nhãn được tạo bán tự động, nên chỉ phản ánh xu hướng, chưa đủ để khẳng định độ chính xác trên dữ liệu thực tế. "
  "Kết quả của chatbot và Syna AutoStudio phụ thuộc mô hình ngôn ngữ và hạn mức của nhà cung cấp tại thời điểm chạy. "
  "Hệ thống chưa chạy với lưu lượng người dùng thật, nên các số đo hiệu năng chỉ đúng trong môi trường phát triển và kiểm thử.")
PB()
'''

# ---------------- ghép theo khung 8 chương ----------------
S = []
TOCS = ('H1("MỤC LỤC")\nFIELD(\'TOC \\\\o "1-3" \\\\h \\\\z \\\\u\')\nPB()\n'
        'H1("DANH MỤC HÌNH")\nFIELD(\'TOC \\\\h \\\\z \\\\t "Caption Hinh,1"\')\nPB()\n'
        'H1("DANH MỤC BẢNG")\nFIELD(\'TOC \\\\h \\\\z \\\\t "Caption Bang,1"\')\nPB()\n')
front = part("front.py")
mk = 'H1("DANH MỤC CÁC THUẬT NGỮ VIẾT TẮT")'
S.append(front.replace(mk, TOCS + mk, 1) if mk in front else front + TOCS)
# Chương 1: giữ toàn bộ (khảo sát 3 nhóm, đối thủ, yêu cầu, QTNV, phạm vi) theo góp ý của cô
S.append(cut(c1, 'H1("CHƯƠNG 1  GIỚI THIỆU")', 'H3("1.7.2  Cấu trúc các chương")'))
S.append(G["ch1_layout"])
# Chương 2
ch2 = cut(c2, 'H1("CHƯƠNG 2')
ch2 = ch2.replace('H1("CHƯƠNG 2  CƠ SỞ LÝ THUYẾT VÀ CÔNG NGHỆ")', 'H1("CHƯƠNG 2  NỀN TẢNG LÝ THUYẾT VÀ CÔNG NGHỆ")')
k = ch2.index('H2("2.7  Thang đo Likert')
extra = part("ch2_extra.py")
NEW_REFS = []
if "NEW_REFS = [" in extra:
    import ast as _ast
    _j = extra.index("NEW_REFS = [")
    NEW_REFS = _ast.literal_eval(extra[_j + len("NEW_REFS = "):].strip())
    extra = extra[:_j]
S.append(ch2[:k] + extra + ch2[k:])
# Chương 3: Phân tích yêu cầu
S.append(G["ch3_head"])
S.append(cut(c3, 'H2("3.1  Phân tích yêu cầu")', 'H3("3.1.4  Đặc tả use case")'))
uc = part("uc_specs.py")
if uc:
    S.append('H2("3.2  Đặc tả use case")\n' + uc)
else:
    S.append(cut(c3, 'H3("3.1.4  Đặc tả use case")', 'H2("3.2  Sơ đồ hoạt động")'))
_r = part("rules.py")
if _r:
    S.append('H2("3.x  Quy tắc nghiệp vụ và yêu cầu tích hợp AI")\n' + _r)
S.append(cut(c3, 'H2("3.2  Sơ đồ hoạt động")', 'H2("3.3  Sơ đồ tuần tự")'))
S.append(G["ch3_tail"])
# Chương 4: Thiết kế hệ thống
S.append(G["ch4_head"])
S.append(cut(c3, 'H2("3.3  Sơ đồ tuần tự")'))
db = cut(c3b, 'H2("3.4  Thiết kế kiến trúc hệ thống")', 'H2("3.6  Thiết kế các thành phần AI")')
# ảnh Neo4j đã đưa vào mục 2.3.2, bỏ bản lặp ở thiết kế
db = re.sub(r'P\("Hình 3\.18 là lược đồ thực tế.*?\)\n', "", db, flags=re.S)
db = re.sub(r'F\("Hình 3\.1[89] .*?\)\n', "", db)
dd = part("data_dict.py")
if dd:
    db = db.replace('H3("3.5.3  Cơ sở dữ liệu vector và bộ nhớ đệm")',
                    dd + 'H3("3.5.4  Cơ sở dữ liệu vector và bộ nhớ đệm")')
S.append(db)
S.append(cut(c3b, 'H2("3.7  Thiết kế giao diện")', 'H2("3.8  Tóm tắt chương")'))
S.append(G["ch4_tail"])
# Chương 5: Giải pháp công nghệ
S.append(G["ch5_head"])
ch5 = cut(c3b, 'H2("3.6  Thiết kế các thành phần AI")', 'H2("3.7  Thiết kế giao diện")')
ch5 = ch5.replace('H2("3.6  Thiết kế các thành phần AI")', '')
ch5 = re.sub(r'^H3\(', 'H2(', re.sub(r'^H4\(', 'H3(', ch5, flags=re.M), flags=re.M)
S.append(ch5)
S.append(G["ch5_tail"])
# Chương 6: Hiện thực và triển khai
S.append(G["ch6_head"])
env = part("env.py")
if env:
    S.append(env)
else:
    S.append(cut(c4, 'H2("4.1  Môi trường cài đặt")', 'H2("4.2  Kết quả cài đặt")'))
S.append(cut(c4, 'H2("4.2  Kết quả cài đặt")', 'H2("4.5  Đánh giá các thành phần AI")'))
tc = re.sub(r"^H3\(", "H4(", part("testcases.py"), flags=re.M)
if tc:
    S.append('H3("4.4.3  Kiểm thử theo use case")\n' + tc)
S.append(G["ch6_tail"])
# Chương 7: Đánh giá và thảo luận
S.append(G["ch7_head"])
S.append(cut(c4, 'H2("4.5  Đánh giá các thành phần AI")', 'H2("4.7  Tóm tắt chương")'))
S.append(G["ch7_tail"])
# Chương 8: Kết luận
ch8 = cut(c5, 'H1("KẾT LUẬN VÀ HƯỚNG PHÁT TRIỂN")')
ch8 = ch8.replace('H1("KẾT LUẬN VÀ HƯỚNG PHÁT TRIỂN")', 'H1("CHƯƠNG 8  KẾT LUẬN VÀ HƯỚNG PHÁT TRIỂN")').replace('Bảng KL.1', 'Bảng 8.1')
ch8 = ch8.rstrip()
if ch8.endswith("PB()"):
    ch8 = ch8[:-4]
S.append(ch8 + "\n" + G["ch8_limits"])
# tài liệu mới [Nk] -> số tiếp theo sau danh mục hiện có
_base = max(int(n) for n in re.findall(r'"\[(\d+)\]\.', refs))
nmap = {}
_add = ""
for _t in NEW_REFS:
    _tag = re.match(r"\[(N\d+)\]", _t).group(1)
    _base += 1
    nmap[_tag] = _base
    _add += "REF(%r)\n" % re.sub(r"^\[N\d+\]", "[%d]" % _base, _t)
if _add:
    _mk = "# ===== PHỤ LỤC A"
    refs = refs.replace(_mk, _add + "\n" + _mk, 1) if _mk in refs else refs + _add
S.append(refs)
txt = "\n".join(S)
for _tag in sorted(nmap, key=lambda t: -int(t[1:])):
    txt = txt.replace("[%s]" % _tag, "[%d]" % nmap[_tag])

# ---------------- tham chiếu chương cũ -> mới ----------------
txt = txt.replace("đánh giá ở chương 4", "đánh giá ở chương 7").replace("đo được ở chương 4", "đo được ở chương 7")
txt = txt.replace("thiết kế ở chương 3", "thiết kế ở chương 4")

# ---------------- đánh số lại ----------------
lines = txt.split("\n")
chap = 0
cnt = {}
sec_map, fig_map, tab_map, eq_map = {}, {}, {}, {}
hre = re.compile(r'^(H[234])\("(\d+(?:\.\d+)*|\d+\.[xyz](?:\.\w+)*)\.?\s+(.*)"\)\s*$')
out = []
for ln in lines:
    m1 = re.match(r'^H1\("CHƯƠNG (\d+)', ln)
    if m1:
        chap = int(m1.group(1)); cnt = {"H2": 0, "H3": 0, "H4": 0, "fig": 0, "tab": 0, "eq": 0}
        out.append(ln); continue
    m = hre.match(ln)
    if not m and chap:
        mu = re.match(r'^(H[234])\("(?!\d)(.*)"\)\s*$', ln)
        if mu:
            m = re.match(r'^(H[234])\("(-)\s*(.*)"\)\s*$', '%s("- %s")' % mu.groups())
    if m and chap:
        lvl, old, title = m.groups()
        if lvl == "H2":
            cnt["H2"] += 1; cnt["H3"] = cnt["H4"] = 0; new = "%d.%d" % (chap, cnt["H2"])
        elif lvl == "H3":
            cnt["H3"] += 1; cnt["H4"] = 0; new = "%d.%d.%d" % (chap, cnt["H2"], cnt["H3"])
        else:
            cnt["H4"] += 1; new = "%d.%d.%d.%d" % (chap, cnt["H2"], cnt["H3"], cnt["H4"])
        if re.fullmatch(r"\d+(\.\d+)+", old):
            sec_map.setdefault(old, new)
        out.append('%s("%s  %s")' % (lvl, new, title)); continue
    if chap:
        for kind, key, mp in (("Hình", "fig", fig_map), ("Bảng", "tab", tab_map)):
            mm = re.search(r'^(\s*(?:F|T|UC)\(")%s ((?:Q\d+_)?\d+\.(?:\d+|[xyz])) ' % kind, ln)
            if mm:
                cnt[key] += 1; new = "%d.%d" % (chap, cnt[key])
                mp.setdefault(mm.group(2), new)
                ln = ln[:mm.start(2)] + new + ln[mm.end(2):]
                ln = ln.replace(mm.group(1) + kind + " " + new, "\x00CAP\x00", 1)
                ln = ln.replace("\x00CAP\x00", mm.group(1) + kind + " " + new)
                break
        me = re.search(r'^EQ\((.*),\s*"(\d+\.\d+)"\)', ln)
        if me:
            cnt["eq"] += 1; new = "%d.%d" % (chap, cnt["eq"])
            eq_map.setdefault(me.group(2), new)
            ln = ln[:me.start(2)] + new + ln[me.end(2):]
    out.append(ln)
txt = "\n".join(out)

# thay tham chiếu trong văn bản (không đụng chú thích đã đánh số)
def sub_refs(text, word, mp):
    def f(m):
        return m.group(1) + mp.get(m.group(2), m.group(2))
    return re.sub(r'(%s )((?:Q\d+_)?\d+\.(?:\d+|[xyz]))(?!\.\d|\d)' % word, f, text)

cap_lines = set()
res = []
for ln in txt.split("\n"):
    if re.match(r'^\s*(F|T|UC)\("(Hình|Bảng) ', ln) or re.match(r'^H[1-4]\(', ln):
        res.append(ln); continue
    ln = sub_refs(ln, "Hình", fig_map)
    ln = sub_refs(ln, "Bảng", tab_map)
    ln = re.sub(r'(công thức \(?)(\d+\.\d+)', lambda m: m.group(1) + eq_map.get(m.group(2), m.group(2)), ln)
    ln = re.sub(r'(mục )(\d+(?:\.\d+)+)', lambda m: m.group(1) + sec_map.get(m.group(2), m.group(2)), ln)
    ln = re.sub(r'(mục \d+(?:\.\d+)+ và mục )(\d+(?:\.\d+)+)', lambda m: m.group(1) + sec_map.get(m.group(2), m.group(2)), ln)
    ln = re.sub(r'(mục \d+(?:\.\d+)+, )(\d+(?:\.\d+)+)', lambda m: m.group(1) + sec_map.get(m.group(2), m.group(2)), ln)
    res.append(ln)
txt = "\n".join(res)
open(OUT, "w", encoding="utf-8").write(txt)

# ---------------- ảnh theo số mới ----------------
os.makedirs(FIG_OUT, exist_ok=True)
for f in os.listdir(FIG_OUT):
    if f.endswith(".png"):
        os.remove(os.path.join(FIG_OUT, f))
src = os.path.join(B, "figs")
for old, new in fig_map.items():
    p = os.path.join(src, old + ".png")
    if os.path.exists(p):
        shutil.copyfile(p, os.path.join(FIG_OUT, new + ".png"))
for f in os.listdir(src):  # phụ lục A.x giữ nguyên số
    if f.startswith("A.") and f.endswith(".png"):
        shutil.copyfile(os.path.join(src, f), os.path.join(FIG_OUT, f))
print("chương:", chap, "| mục:", len(sec_map), "| hình:", len(fig_map), "| bảng:", len(tab_map), "| công thức:", len(eq_map))
