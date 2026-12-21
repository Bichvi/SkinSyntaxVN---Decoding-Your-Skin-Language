# duoc exec trong extra7.py (build_v9): dien ket qua testcase + muc 6.4.4
import datetime as _dt
from openpyxl import load_workbook as _lw
SST = S + "/sst"
RES = {}
for g_ in range(1, 7):
    RES.update(json.load(open(f"{SST}/results_g{g_}.json", encoding="utf-8")))
NFR = json.load(open(S + "/v8/nfr_final.json", encoding="utf-8"))
FIRST = NFR["lan_dau"]           # so lieu luot chay dau: dat / khong dat / chua chay
DATA = NFR["du_lieu_moi"]        # ma testcase -> du lieu test da doi
LAB_ST = {"Đạt": "Đạt", "Không đạt": "Không đạt", "Không chạy được": "Chưa chạy"}


def vn_day(iso):
    t = _dt.datetime.fromisoformat(iso.replace("Z", "+00:00")) + _dt.timedelta(hours=7)
    return t.strftime("%d/%m/%Y")


# ---------- cot Trang thai, ngay chay ----------
cnt6 = {"Đạt": 0, "Không đạt": 0, "Chưa chạy": 0}
days6, miss6, rows6, notrun, failed = {}, [], 0, [], []
for tb in body.iter(qn("w:tbl")):
    rs = tb.findall(qn("w:tr"))
    cs = rs[0].findall(qn("w:tc"))
    if len(cs) != 5 or txt(cs[0]) != "Tiền điều kiện":
        continue
    for r in rs[1:]:
        tc = r.findall(qn("w:tc"))
        if len(tc) < 5:
            continue
        m = re.match(r"TC-(UC[\d.]+?)-\d\d", txt(tc[1]))
        if not m:
            continue
        rows6 += 1
        x = RES.get(m[0])
        if not x:
            miss6.append(m[0]); continue
        s_ = LAB_ST[x["status"]]
        cnt6[s_] += 1
        if s_ == "Chưa chạy":
            notrun.append(m[0])
        elif s_ == "Không đạt":
            failed.append(m[0])
        p4 = tc[4].find(qn("w:p"))
        if p4.find(qn("w:r")) is None:
            r0 = next(p_ for p_ in tc[3].iter(qn("w:r")) if p_.find(qn("w:t")) is not None)
            p4.append(copy.deepcopy(r0))
        set_text(p4, s_)
        days6.setdefault(m[1], set()).add(vn_day(x["at"]))
        if m[0] in DATA:
            set_text(tc[2].find(qn("w:p")), DATA[m[0]])
print("6.4.3:", rows6, cnt6, "thieu", miss6, "khong dat", failed)
cur6 = None
for p in body.iterchildren(qn("w:p")):
    t = txt(p)
    m = re.match(r"Test case ID: TC-(UC[\d.]*\d)", t)
    if m:
        cur6 = m[1]
    i_ = t.find("....../12/2026")
    if i_ >= 0 and cur6:
        ds = sorted(set().union(*[v for k, v in days6.items() if k == cur6 or k.startswith(cur6 + ".")]) or {"01/12/2026"})
        char_edit(p, [(i_, i_ + len("....../12/2026"), ", ".join(ds))])
# ---------- 6.4.2, 6.4.3 ----------
TOT = sum(cnt6.values())
rep("Chức năng của khách hàng trên phiên bản hiện tại được kiểm tra bằng bộ testcase ở mục 6.4.3.", "Trên phiên bản hiện tại, mọi chức năng được kiểm tra bằng bộ testcase ở mục 6.4.3.", None)
rep("Cột Trạng thái ghi kết quả chạy trên phiên bản hiện tại, gồm Đạt hoặc Không đạt.", "Cột Trạng thái ghi kết quả chạy trên phiên bản hiện tại, gồm Đạt, Không đạt hoặc Chưa chạy.", None)
p643 = next(p for p in body.iterchildren(qn("w:p")) if "gồm Đạt, Không đạt hoặc Chưa chạy." in txt(p))


def grp(c):
    n = int(re.match(r"UC(\d+)", c)[1])
    return 0 if n <= 9 else 1 if n <= 25 else 2 if n <= 33 else 3


G6 = [[0, 0, 0] for _ in range(4)]
for k, x in RES.items():
    j = {"Đạt": 0, "Không đạt": 1, "Không chạy được": 2}[x["status"]]
    G6[grp(k[3:])][j] += 1
TBR = [[n, str(sum(v)), str(v[0]), str(v[1]), str(v[2])] for n, v in zip(("UC01 đến UC09: khách vãng lai", "UC10 đến UC25: khách hàng và chức năng dùng chung", "UC26 đến UC33: nhân viên", "UC34 đến UC45: quản trị viên"), G6)]
TBR.append(["Tổng", str(TOT), str(cnt6["Đạt"]), str(cnt6["Không đạt"]), str(cnt6["Chưa chạy"])])
Put(p643, 6).run([
    ("P", f"Nhóm chạy {TOT} testcase bằng kịch bản Playwright trên trình duyệt Chrome, trong một môi trường Docker tách riêng có MongoDB và Redis riêng, dữ liệu sao từ hệ thống thật. Email được ghi ra tệp, không gửi SMS và không gọi cổng thanh toán. Lỗi hệ thống được giả lập bằng cách chặn yêu cầu của trình duyệt hoặc cho CSDL từ chối thao tác. Syna chạy ở chế độ kiểm duyệt nghiêm ngặt."),
    ("P", f"Lượt chạy đầu có {FIRST['dat']} ca đạt, {FIRST['khong_dat']} ca không đạt và {FIRST['chua_chay']} ca chưa chạy được. Các ca không đạt chủ yếu do thông báo lỗi khác đặc tả, trang bị lỗi khi CSDL từ chối thao tác và giao diện chưa cập nhật ngay sau khi lưu. Nhóm sửa mã nguồn theo đặc tả rồi chạy lại. Kết quả sau khi sửa ở «B:tc6»."),
    ("T", "tc6", "Kết quả chạy testcase theo use case", ["Nhóm use case", "Số ca", "Đạt", "Không đạt", "Chưa chạy"], TBR, [4388, 1100, 1100, 1100, 1100]),
    ("P", NFR["ly_do_chua_chay"]),
] + ([("P", NFR["ly_do_khong_dat"])] if cnt6["Không đạt"] else []))
# Bang tong hop 6.4.2
for tb in body.iter(qn("w:tbl")):
    rs = tb.findall(qn("w:tr"))
    if txt(rs[0]) == "Phạm viNgày chạySố kiểm traĐạtKhông đạt":
        nr = copy.deepcopy(rs[-2])
        for tc, v in zip(nr.findall(qn("w:tc")), ("Tất cả tác nhân: testcase theo use case (mục 6.4.3), không tính ca chưa chạy", "01/12/2026 và 02/12/2026", str(cnt6["Đạt"] + cnt6["Không đạt"]), str(cnt6["Đạt"]), str(cnt6["Không đạt"]))):
            set_text(tc.find(qn("w:p")), v)
        rs[-2].addnext(nr)
        a_ = 392 + cnt6["Đạt"] + cnt6["Không đạt"]
        for tc, v in zip(rs[-1].findall(qn("w:tc")), ("Tổng", "", str(a_), str(392 + cnt6["Đạt"]), str(cnt6["Không đạt"]))):
            if v:
                set_text(tc.find(qn("w:p")), v)
        rep("Trong 392 lượt, 310 lượt là đối chiếu tĩnh", f"Trong {a_} lượt, 310 lượt là đối chiếu tĩnh", None)
# ---------- 6.4.4 ----------
TOOL = {"PER-01": "curl", "PER-02": "Script Python", "PER-03": "Playwright", "SEC-01": "mongosh", "SEC-02": "Playwright", "SEC-03": "Playwright", "SEC-04": "PHPUnit, Playwright", "SEC-05": "curl", "SEC-06": "Playwright", "REL-01": "Docker, Playwright", "USA-01": "Playwright", "COM-01": "Playwright", "DEP-01": "docker ps"}
h65 = next(e for e in body.iterchildren(qn("w:p")) if st(e) == "Heading1" and txt(e).startswith("CHƯƠNG 7"))
at6 = h65.getprevious()
while at6.tag == qn("w:p") and not txt(at6).strip():
    if at6.find(".//" + qn("w:sectPr")) is not None:
        print("CHU Y sectPr truoc chuong 7")
    at6 = at6.getprevious()
Put(at6, 6).run([
    ("SP",),
    ("H3", "6.4.4  Kiểm thử phi chức năng"),
    ("P", "«B:nfr6» là kết quả kiểm thử các yêu cầu ở mục@ 1.4. Các phép đo SEC, USA, COM, REL và PER-03 chạy trên môi trường test tách riêng; PER-01 và SEC-05 đo trên máy chủ AWS."),
    ("T", "nfr6", "Kết quả kiểm thử phi chức năng", ["Mã", "Kết quả đo", "Công cụ kiểm thử", "Đánh giá"], [[r[0], r[1], TOOL[r[0]], r[2]] for r in NFR["bang"]], [1000, 5000, 1500, 1288]),
    ("P", NFR["nhan_xet"]),
])
# ---------- Excel ----------
wb_ = _lw(K + r"\KetQua_Testcase_V8.xlsx")
ws_ = wb_.active
n_ = 0
for r in ws_.iter_rows(min_row=2):
    x = RES.get(r[1].value)
    if not x:
        continue
    n_ += 1
    if r[1].value in DATA:
        r[4].value = DATA[r[1].value]
    r[6].value = LAB_ST[x["status"]]
    r[7].value = re.sub(r"^\[(CODE|DOC)\]\s*", "", x["actual"])[:1500]
    r[7].value = re.sub(r"\s*Tai lieu nen.*$", "", r[7].value, flags=re.S)
    r[8].value = vn_day(x["at"])
    r[9].value = "Kịch bản Playwright"
wb_.save(K + r"\KetQua_Testcase_V9.xlsx")
print("excel", n_)
# nghia cua LLM trong danh muc viet tat bi thay nham
for tb in body.iter(qn("w:tbl")):
    for r in tb.findall(qn("w:tr")):
        tc = r.findall(qn("w:tc"))
        if len(tc) == 3 and txt(tc[0]) == "LLM" and txt(tc[1]) == "Large Language Model":
            set_text(tc[2].find(qn("w:p")), "Mô hình ngôn ngữ lớn")
