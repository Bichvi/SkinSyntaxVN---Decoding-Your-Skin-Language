# duoc exec cuoi extra7.py: doi so dem viet bang chu sang chu so ("tám chương" -> "8 chương")
_U = {"một": 1, "mốt": 1, "hai": 2, "ba": 3, "bốn": 4, "tư": 4, "năm": 5, "lăm": 5, "sáu": 6, "bảy": 7, "tám": 8, "chín": 9}
_NOUN = sorted("""chương|nhóm|bước|thành phần|loại|tác nhân|kho|tầng|lớp|agent|luật|phần|mục|yêu cầu|vai trò|cách|chỉ số|tiêu chí|giai đoạn|lần|ca|trường hợp|dịch vụ|container|hình|bảng|chức năng|module|câu|người|tuần|tháng|ngày|giờ|phút|giây|sản phẩm|cặp|hoạt chất|nguồn|mô hình|thuật toán|đối tượng|trang|nút|bộ|lượt|thành viên|use case|nhánh|vector|trường|mức|cột|hàng|dòng|kênh|tính năng|hướng|vấn đề|khối|thao tác|làn|tệp|vòng|điểm|cấp|khung|chiều|biến thể|phiên bản|kiểu|nhãn|ý định|máy|môi trường|tác vụ|tiến trình|luồng|trạng thái|đặc điểm|chủ đề|hạng|tài khoản|video|đơn|phép đo|khía cạnh|hạn chế|mục tiêu|câu hỏi|phân hệ|kịch bản|sơ đồ|ô|chế độ|màn hình|quy trình|điều kiện|quy tắc|chuyên gia|thiệt hại|vai|danh mục|testcase|biến|tham số|tiêu đề|bản|kết quả|công cụ|cơ chế|tín hiệu|vùng|đầu vào|đầu ra|hộp thoại|lựa chọn|ứng viên|nhân viên|khách hàng|tuyến|thành viên|lý do|cấu hình|nhận định|collection|độ đo|nền tảng|dạng|giới hạn|lỗi|thực nghiệm|truy vấn|hạt giống|tập hợp|danh sách|trọng số|mật khẩu|mô tả|từ khóa|retinoid|AHA""".split("|"), key=len, reverse=True)
_W = r"(?:một|mốt|hai|ba|bốn|tư|năm|lăm|sáu|bảy|tám|chín)"
_NUM = rf"(?:(?:{_W}\s+mươi|mười)(?:\s+{_W})?|{_W})"
_RX = re.compile(rf"(?<![\wÀ-ỹ])({_NUM})(?=\s+(?:{'|'.join(map(re.escape, _NOUN))})(?![\wÀ-ỹ]))", re.I)


def _val(s):
    w = s.lower().split()
    if w[0] == "mười":
        return 10 + (_U[w[1]] if len(w) > 1 else 0)
    if len(w) >= 2 and w[1] == "mươi":
        return _U[w[0]] * 10 + (_U[w[2]] if len(w) > 2 else 0)
    return _U[w[0]]


SO8 = []
_SKIP = set()
for tb in body.iter(qn("w:tbl")):                       # bang dac ta use case va bang testcase giu nguyen
    r0 = txt(tb.findall(qn("w:tr"))[0])
    if r0.startswith("Tên use case") or r0.startswith("Tiền điều kiện"):
        _SKIP.update(tb.iter(qn("w:p")))
for p in body.iter(qn("w:p")):
    if st(p).startswith("TOC") or p in _SKIP:
        continue
    t = txt(p)
    ed = []
    for m in _RX.finditer(t):
        if m[1].lower() in ("một", "mốt", "tư", "lăm"):
            continue                                      # "một" la mao tu, giu nguyen
        pre = t[max(0, m.start() - 4):m.start()].lower()
        if pre.endswith("thứ ") or re.match(r"\s+là\b", t[m.end():]):
            continue
        ed.append((m.start(), m.end(), str(_val(m[1]))))
        SO8.append(m[0] + " -> " + str(_val(m[1])) + " | " + t[max(0, m.start() - 30):m.end() + 25])
    if ed:
        char_edit(p, ed)
print("so viet bang chu da doi:", len(SO8))
open(S + "/v8/so8_log.txt", "w", encoding="utf-8").write("\n".join(SO8))
# ky hieu stereotype UML: <<include>> -> «include» (chay sau buoc thay «khoa» cua build)
_ST = 0
for p in body.iter(qn("w:p")):
    t = txt(p)
    ed = [(m.start(), m.end(), "«" + m[1].lower() + "»") for m in re.finditer(r"<<\s*(include|extend)\s*>>", t, re.I)]
    if t.strip() == "Use case con (include / extend)":
        ed = [(0, len(t), "Use case con («include», «extend»)")]
    if ed:
        char_edit(p, ed); _ST += len(ed)
print("doi ky hieu stereotype:", _ST)
# goi la "so do sequence" thay cho "so do tuan tu"
_SQ = 0
for p in body.iter(qn("w:p")):
    t = txt(p)
    ed = [(m.start(), m.end(), ("S" if m[1][0] in "SB" else "s") + "ơ đồ sequence") for m in re.finditer(r"([Ss]ơ đồ|[Bb]iểu đồ) tuần tự", t)]
    if ed:
        char_edit(p, ed); _SQ += len(ed)
print("doi so do tuan tu -> sequence:", _SQ)

exec(open(S + "/v8/extra11.py", encoding="utf-8").read())
