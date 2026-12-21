"""Dung KLTN_BaoCao_8Chuong_V5.docx tu ban cu + dac ta moi + hinh moi."""
import copy, io, json, os, re, sys
sys.stdout.reconfigure(encoding="utf-8")
from docx import Document
from docx.text.paragraph import Paragraph
from PIL import Image
S = os.path.dirname(os.path.abspath(__file__))
K = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan"
OUT = K + r"\KLTN_BaoCao_8Chuong_V5.docx"
W = "{http://schemas.openxmlformats.org/wordprocessingml/2006/main}"
A = "{http://schemas.openxmlformats.org/drawingml/2006/main}"
R = "{http://schemas.openxmlformats.org/officeDocument/2006/relationships}"
WP = "{http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing}"
SP = "{http://www.w3.org/XML/1998/namespace}space"
specs = {s["code"]: s for s in json.load(open(S + "/out5/all.json", encoding="utf-8"))}
d = Document(K + r"\KLTN_BaoCao_8Chuong.docx")
body = d.element.body
log = {}
OLD = []


def txt(e):
    return "".join(x.text or "" for x in e.iter(W + "t"))


def set_p(p, text, bold=None):
    runs = [r for r in p.findall(W + "r")]
    keep = runs[0] if runs else None
    for r in runs[1:]:
        p.remove(r)
    if keep is None:
        keep = copy.deepcopy(RUN)
        p.append(keep)
    for x in list(keep):
        if x.tag in (W + "t", W + "br", W + "tab"):
            keep.remove(x)
    t = keep.makeelement(W + "t", {})
    t.text = text
    t.set(SP, "preserve")
    keep.append(t)
    if bold is not None:
        rpr = keep.find(W + "rPr")
        if rpr is None:
            rpr = keep.makeelement(W + "rPr", {})
            keep.insert(0, rpr)
        for b in rpr.findall(W + "b") + rpr.findall(W + "bCs"):
            rpr.remove(b)
        if bold:
            b = rpr.makeelement(W + "b", {})
            fonts = rpr.find(W + "rFonts")
            (fonts.addnext(b) if fonts is not None else rpr.insert(0, b))


def set_cell(tc, text):
    ps = tc.findall(W + "p")
    for p in ps[1:]:
        tc.remove(p)
    set_p(ps[0], text)


def label(tc, lab, val):
    p = tc.findall(W + "p")[0]
    runs = p.findall(W + "r")
    for r in runs[2:]:
        p.remove(r)
    for r, v in zip(runs[:2], (lab, val)):
        for x in r.findall(W + "t")[1:]:
            r.remove(x)
        t = r.find(W + "t")
        t.text = v
        t.set(SP, "preserve")
    assert len(runs) >= 2, (lab, txt(p))


def next_tbl(e):
    t = e.getnext()
    while t.tag != W + "tbl":
        t = t.getnext()
    return t


LABELS = [("mota", "Mô tả sơ lược: "), ("actor", "Actor chính: "), ("actor_phu", "Actor phụ: "),
          ("tien", "Tiền điều kiện (Pre-condition): "), ("hau", "Hậu điều kiện (Post-condition): ")]
RUN = None


def lowfirst(x):
    return x[:1].lower() + x[1:]


def do_spec(cap, code):
    global RUN
    sp = specs[code]
    t = next_tbl(cap)
    trs = t.findall(W + "tr")
    for key, lab in LABELS:
        hit = [tr for tr in trs if len(tr.findall(W + "tc")) == 1 and txt(tr).startswith(lab.strip())]
        assert hit, (code, lab)
        label(hit[0].findall(W + "tc")[0], lab, sp[key])
    idx = lambda s: next(i for i, tr in enumerate(trs) if txt(tr).startswith(s))
    im, ia, ie = idx("Luồng sự kiện chính"), idx("Luồng sự kiện thay thế"), idx("Luồng sự kiện ngoại lệ")
    head = trs[im + 1].findall(W + "tc")
    set_cell(head[0], "Actor (" + re.split(r"[;(]", sp["actor"])[0].strip() + ")")
    mrow = copy.deepcopy(trs[im + 2])
    one = copy.deepcopy(trs[ia + 1])
    RUN = mrow.find(W + "tc").find(W + "p").find(W + "r")
    if RUN is None:
        RUN = one.find(W + "tc").find(W + "p").find(W + "r")
    RUN = copy.deepcopy(RUN)
    for r in trs[im + 2:ia] + trs[ia + 1:ie] + trs[ie + 1:]:
        t.remove(r)
    for hr in (trs[im], trs[im + 1], trs[ia], trs[ie]):
        for q in hr.iter(W + "p"):
            ppr = q.find(W + "pPr")
            if ppr is not None and ppr.find(W + "keepNext") is None:
                k = ppr.makeelement(W + "keepNext", {})
                st = ppr.find(W + "pStyle")
                (st.addnext(k) if st is not None else ppr.insert(0, k))
    an = trs[im + 1]
    for a, s in sp["main"]:
        nr = copy.deepcopy(mrow)
        c = nr.findall(W + "tc")
        set_cell(c[0], a)
        set_cell(c[1], s)
        an.addnext(nr)
        an = nr
    for start, sec in ((trs[ia], "alt"), (trs[ie], "exc")):
        an = start
        for b in sp[sec]:
            nr = copy.deepcopy(one)
            tc = nr.find(W + "tc")
            set_cell(tc, f"{b['id']}. {b['dk']}")
            p0 = tc.find(W + "p")
            last = p0
            for k, x in enumerate(b["xl"], 1):
                p = copy.deepcopy(p0)
                set_p(p, f"{b['id']}.{k}. {x}")
                ppr = p.find(W + "pPr")
                for q in ppr.findall(W + "ind"):
                    ppr.remove(q)
                ind = ppr.makeelement(W + "ind", {W + "left": "340"})
                jc = ppr.find(W + "jc")
                (jc.addprevious(ind) if jc is not None else ppr.append(ind))
                last.addnext(p)
                last = p
            set_p(p0, f"{b['id']}. {b['dk']}", bold=True)
            an.addnext(nr)
            an = nr


def actor_steps(sp):
    return [re.sub(r"^\d+\.\s*", "", a) for a, _ in sp["main"] if a]


def result_of(sp):
    """Ket qua mong muon luong chinh: 2 buoc he thong cuoi."""
    ss = [re.sub(r"^\d+\.\s*", "", s) for _, s in sp["main"] if s]
    return " ".join(ss[-2:])


def do_tc(cap, code):
    sp = specs[code]
    # cac buoc
    ps, e = [], cap.getprevious()
    while not txt(e).startswith("Các bước kiểm tra"):
        ps.append(e)
        e = e.getprevious()
    steps_title = e
    ps = [p for p in reversed(ps) if p.tag == W + "p"]
    st = actor_steps(sp)
    tpl = copy.deepcopy(ps[0])
    for p in ps:
        body.remove(p)
    an = steps_title
    for i, x in enumerate(st, 1):
        p = copy.deepcopy(tpl)
        set_p(p, f"Bước {i}: {x}")
        an.addnext(p)
        an = p
    e = steps_title.getprevious()
    while e is not None and not txt(e).startswith("Test case ID"):
        if txt(e).startswith("Tiền điều kiện:"):
            runs = e.findall(W + "r")
            if len(runs) >= 2:
                for r in runs[2:]:
                    e.remove(r)
                runs[1].find(W + "t").text = (" " if not (runs[0].find(W + "t").text or "").endswith(" ") else "") + sp["tien"]
                runs[1].find(W + "t").set(SP, "preserve")
            else:
                set_p(e, "Tiền điều kiện: " + sp["tien"])
        e = e.getprevious()
    t = next_tbl(cap)
    trs = t.findall(W + "tr")
    tpl = copy.deepcopy(trs[1])
    post = trs[-1]
    assert txt(post).startswith("Hậu điều kiện"), code
    for r in trs[1:-1]:
        t.remove(r)
    rows = [(sp["tien"], "Thực hiện luồng chính", sp["tc_data"], result_of(sp))]
    for sec in ("alt", "exc"):
        for b in sp[sec]:
            n = b["id"].split(".")[0]
            pre = f"Đã đến bước {n} của luồng chính." if sec == "alt" else f"Đã đến bước {n}; mô phỏng lỗi trong môi trường kiểm thử."
            name = re.sub(r"^Hệ thống kiểm tra ", "", b["dk"]).rstrip(".")
            rows.append((pre, name[:1].upper() + name[1:], b["data"], " ".join(b["xl"])))
    for i, (a, n, dt, res) in enumerate(rows, 1):
        nr = copy.deepcopy(tpl)
        c = nr.findall(W + "tc")
        set_cell(c[0], a)
        vals = [f"TC-{code}-{i:02d}", n]
        ps = c[1].findall(W + "p")
        for q in ps[1:]:
            c[1].remove(q)
        rs = ps[0].findall(W + "r")
        first = next(r for r in rs if r.find(W + "t") is not None)
        last = [r for r in rs if r.find(W + "t") is not None][-1]
        r1, r2 = copy.deepcopy(first), copy.deepcopy(last)
        for r in rs:
            ps[0].remove(r)
        for r, v in ((r1, vals[0]), (r2, vals[1])):
            for x in list(r):
                if x.tag in (W + "t", W + "br", W + "tab"):
                    r.remove(x)
            tx = r.makeelement(W + "t", {})
            tx.text = v
            r.append(tx)
            ps[0].append(r)
        br = r1.makeelement(W + "br", {})
        r1.append(br)
        set_cell(c[2], dt)
        set_cell(c[3], res)
        post.addprevious(nr)
    set_cell(post.findall(W + "tc")[0], "Hậu điều kiện: " + sp["hau"] + " Với nhánh bị từ chối hoặc lỗi trước khi lưu, không ghi nhận thao tác là thành công.")


def kichban(sp):
    ac = re.split(r"[;(,]", sp["actor"])[0].strip()
    ac = "Người dùng" if "," in sp["actor"] else ac
    out = []
    for a, s in sp["main"]:
        for who, c in ((ac, a), ("Hệ thống", s)):
            if not c:
                continue
            c = re.sub(r"^\d+\.\s*", "", c)
            m = re.match(r"^((?:Ở|Trên|Tại|Từ|Sau khi|Trong|Khi|Nếu) [^,]+, )(.*)$", c)
            out.append(f"{m[1]}{lowfirst(who)} {lowfirst(m[2])}" if m else f"{who} {lowfirst(c)}")
    return " ".join(x if x.endswith((".", "”")) else x + "." for x in out)


def swap(cap, path, minw=None):
    x = cap.getprevious()
    n = 0
    while not list(x.iter(A + "blip")):
        x = x.getprevious()
        n += 1
        assert n < 4, txt(cap)
    blip = list(x.iter(A + "blip"))[0]
    im = Image.open(path).convert("RGB")
    buf = io.BytesIO()
    im.quantize(128, dither=0).save(buf, "PNG", optimize=True)
    part, _ = None, None
    rid, _ = d.part.get_or_add_image(io.BytesIO(buf.getvalue()))
    OLD.append(blip.get(R + "embed"))
    blip.set(R + "embed", rid)
    iw, ih = im.size
    ext = list(x.iter(WP + "extent"))[0]
    cx = int(minw or ext.get("cx"))
    cx = min(cx, int(15.8 * 360000))
    cy = int(cx * ih / iw)
    mx = int(21.5 * 360000)
    if cy > mx:
        cy, cx = mx, int(mx * iw / ih)
    for el in (ext, next(q for q in x.iter(A + "ext") if q.get("cx"))):
        el.set("cx", str(cx))
        el.set("cy", str(cy))


def cnt(k):
    log[k] = log.get(k, 0) + 1


# ---------- xoa UC41 ----------
kill, n41 = False, 0
for e in list(body.iterchildren()):
    if e.tag == W + "p":
        p = Paragraph(e, d)
        if p.style.name.lower().startswith("heading"):
            kill = bool(re.match(r"^(3\.2|3\.4\.5|4\.1|4\.4|6\.4\.3)\.41(\.\d+)?\s", p.text.strip()))
    if kill:
        assert not list(e.iter(W + "sectPr"))
        body.remove(e)
        n41 += 1
log["xoa41"] = n41
for tr in list(body.iter(W + "tr")):
    c = tr.findall(W + "tc")
    if c and txt(c[0]).strip() == "UC41":
        tr.getparent().remove(tr); cnt("hang UC41")
    if c and txt(c[0]).startswith("tag_source"):
        tr.getparent().remove(tr); cnt("hang tag_source")
names = {"3.1": "tong_quat", "3.2": "khach_vang_lai", "3.3": "khach_hang", "3.4": "nhan_vien", "3.5": "quan_tri_vien"}
for e in list(body.iterchildren()):
    if e.tag != W + "p":
        continue
    p = Paragraph(e, d)
    t = p.text.strip()
    st = p.style.name
    if "Caption" in st:
        m = re.match(r"^Bảng 3\.\d+ Đặc tả use case (UC[\d.]+) ", t)
        if m:
            do_spec(e, m[1]); cnt("spec")
        m = re.match(r"^Bảng 6\.\d+ Các tình huống kiểm tra (UC[\d.]+)", t)
        if m:
            do_tc(e, m[1]); cnt("testcase")
        m = re.match(r"^Hình (3\.[1-5]) ", t)
        if m:
            swap(e, f"{K}/usecase/usecase_{'' if m[1] == '3.1' else 'phan_ra_'}{names[m[1]]}.png", int(15.5 * 360000)); cnt("usecase")
        m = re.match(r"^Hình 3\.\d+ Sơ đồ activity (UC\d+) ", t)
        if m:
            fa = f"{S}/act5/{m[1]}_a.png"
            if os.path.exists(fa):
                x = e.getprevious()
                while not list(x.iter(A + "blip")):
                    x = x.getprevious()
                x2 = copy.deepcopy(x)
                for q in x2.iter(WP + "docPr"):
                    q.set("id", str(90000 + int(m[1][2:])))
                x.addnext(x2)
                swap(e, f"{S}/act5/{m[1]}_b.png", int(15 * 360000))
                body.remove(e)
                x.addnext(e)
                swap(e, fa, int(15 * 360000))
                body.remove(e)
                x2.addnext(e)
                for z in (x,):
                    ppr = z.find(W + "pPr")
                    if ppr is not None:
                        for k in ppr.findall(W + "keepNext"):
                            ppr.remove(k)
                cnt("activity tach")
            else:
                swap(e, f"{S}/act5/{m[1]}.png", int(15 * 360000))
            cnt("activity")
        m = re.match(r"^Hình 4\.\d+ Sơ đồ tuần tự (UC[\d.]+) ", t)
        if m:
            swap(e, f"{S}/seq5/{m[1]}_sequence.png"); cnt("sequence")
        m = re.match(r"^Hình 4\.\d+ Giao diện (UC[\d.]+) ", t)
        if m:
            if m[1] == "UC01":
                swap(e, f"{S}/seq5/UC01_ui.png"); cnt("ui")
            q = e.getnext()
            while not txt(q).startswith("Kịch bản sử dụng"):
                q = q.getnext()
            set_p(q.getnext(), kichban(specs[m[1]])); cnt("kichban")
        if t.startswith("Hình 2.1 ") and os.path.exists(S + "/fig21/2.1.png"):
            swap(e, S + "/fig21/2.1.png"); cnt("hinh2.1")
# ---------- van ban ----------
REP = [
    ("Luồng đăng nhập có gọi session_regenerate_id để đổi mã phiên. Số lần đăng nhập, quên mật khẩu và gửi OTP đăng ký được giới hạn theo email, địa chỉ IP và phiên, với bộ đếm lưu trong Redis.",
     "Luồng đăng nhập có gọi session_regenerate_id để đổi mã phiên. Số lần đăng nhập, quên mật khẩu và gửi OTP đăng ký được giới hạn theo email và địa chỉ IP, hoặc theo phiên khi không xác định được IP tin cậy, với bộ đếm lưu trong Redis."),
    ("chưa tích hợp đơn vị vận chuyển và cổng thanh toán trực tuyến,", "chưa tích hợp đơn vị vận chuyển và ví điện tử,"),
    ("- Hoàn tất triển khai lên máy chủ thật và đo hiệu năng dưới tải thực tế.", "- Đo hiệu năng của hệ thống trên máy chủ AWS dưới tải thực tế."),
    ("theo dõi hành trình, cùng cổng thanh toán trực tuyến.", "theo dõi hành trình, cùng ví điện tử."),
    ("Đã có cấu hình triển khai và CI/CD, chưa đưa lên máy chủ thật", "Đã triển khai trên máy chủ AWS bằng Docker Compose tại https://skinsyntaxvn.app/, có quy trình CI/CD"),
    ("Trong 46 use case cấp trên, 19 nhóm quản lý và kiểm duyệt được phân rã thành 57 use case con.", "Trong 46 use case cấp trên, 19 nhóm quản lý và kiểm duyệt được phân rã thành 57 use case con."),
    ("Mã UCxx.y chỉ use case con thứ y của nhóm UCxx.", "Mã UCxx.y chỉ use case con thứ y của nhóm UCxx. Trong luồng thay thế và luồng ngoại lệ, số đầu của mỗi nhánh là bước của luồng chính nơi nhánh phát sinh, số thứ hai là thứ tự nhánh và số thứ ba là các bước xử lý của nhánh đó."),
    ("Collaborative (kNN, SVD)", "Collaborative (kNN, MF, BPR)"),
]
REP += [
    ('Xem gợi ý "Dành cho bạn" kèm lý do "Tại sao nên mua?"', "Xem gợi ý routine cá nhân hóa kèm lý do “Vì sao Syna chọn cho bạn”"),
    ('Xem lý do gợi ý "Tại sao nên mua?"', "Xem “Vì sao Syna chọn cho bạn”"),
    ('Xem gợi ý "Dành cho bạn"', "Xem gợi ý routine cá nhân hóa"), ('xem gợi ý "Dành cho bạn"', "xem gợi ý routine cá nhân hóa"),
    ("trang Dành cho bạn", "trang Gợi ý routine"),
    ("Quản lý người dùng, danh mục, tag sản phẩm (gắn tag, duyệt tag đề xuất).", "Quản lý người dùng và danh mục sản phẩm."),
    ("kiểm duyệt đánh giá, tag sản phẩm, livestream", "kiểm duyệt đánh giá, livestream"),
    ("tồn kho và nhãn tag phục vụ gợi ý", "tồn kho và các nhãn phục vụ gợi ý"), ("Danh sách khóa tag", "Danh sách khóa nhãn"),
    ("gợi ý, gắn nhãn, vận hành", "gợi ý, vận hành"),
    ("đủ 46 use case chính", "đủ 45 use case chính"), ("đầy đủ 46 use case", "đầy đủ 45 use case"), ("Trong 46 use case", "Trong 45 use case"),
    ("19 nhóm quản lý và kiểm duyệt", "18 nhóm quản lý và kiểm duyệt"), ("57 use case con", "55 use case con"), ("84 đặc tả", "82 đặc tả"),
    ("Mỗi sơ đồ gồm hai làn: làn bên trái", "Use case có nhiều use case con được tách thành hai phần liên tiếp trong cùng một hình. Mỗi sơ đồ gồm hai làn: làn bên trái"), ("activity của 46 use case", "activity của 45 use case"), ("và 46 use case cấp trên", "và 45 use case cấp trên"), ("gồm 84 tác vụ", "gồm 82 tác vụ"),
]
for p in list(body.iter(W + "p")):
    t0 = txt(p)
    for a, b in REP:
        if a in t0 and a != b:
            runs = p.findall(W + "r")
            if len([r for r in runs if txt(r)]) == 1 or True:
                ts = list(p.iter(W + "t"))
                hit = next((x for x in ts if a in (x.text or "")), None)
                if hit is not None:
                    hit.text = hit.text.replace(a, b)
                else:
                    set_p(p, t0.replace(a, b))
                cnt("rep:" + a[:40])
                t0 = txt(p)
for tr in body.iter(W + "tr"):
    if "Triển khai lên máy chủ thật bằng Docker Compose" in txt(tr) and "skinsyntaxvn.app" in txt(tr):
        c = tr.findall(W + "tc")
        set_cell(c[2], "Hoàn thành")
        cnt("8.1 muc do")
# hai dong mo ta collection lay tu ban V3
v3 = {"nguoidung, khach_hang, nhan_vien, vai_tro": None, "danh_gia_san_pham, hoi_dap_san_pham": None}
for tr in body.iter(W + "tr"):
    c = tr.findall(W + "tc")
    if len(c) == 3 and txt(c[0]) == "khach_hang, nhan_vien, vai_tro":
        set_cell(c[0], "nguoidung, khach_hang, nhan_vien, vai_tro")
        set_cell(c[2], "Thông tin đăng nhập và đồng ý chính sách, hồ sơ khách hàng, vai trò và trạng thái nhân viên")
        cnt("collection")
    if len(c) == 3 and txt(c[0]) == "danh_gia_san_pham, hoi_dap_san_pham":
        set_cell(c[2], "Mã sản phẩm và khách, khóa dòng đơn của đánh giá, số sao, tiêu đề, ảnh, trạng thái hiển thị, câu hỏi và phản hồi")
        cnt("collection")
# ---------- danh lai so ----------
def fig(kind, ch, n):
    n = int(n)
    if kind == "Bảng":
        if ch == "3": return n - 2 if n > 73 else n
        if ch == "6": return n - 2 if n > 76 else n
    else:
        if ch == "3": return n - 1 if n > 50 else n
        if ch == "4": return n - 4 if n > 160 else (n - 2 if n > 71 else n)
    return n


def renum(t):
    """Danh sach (dau, cuoi, chuoi moi)."""
    ed = []
    for m in re.finditer(r"(Hình|Bảng)\s+(\d)\.(\d+)((?:\s*(?:đến|tới|và|,|-)\s*(?:Hình\s+|Bảng\s+)?\d\.\d+)*)", t):
        ed.append((m.start(3), m.end(3), str(fig(m[1], m[2], m[3]))))
        off = m.start(4)
        for q in re.finditer(r"(\d)\.(\d+)", m[4]):
            ed.append((off + q.start(2), off + q.end(2), str(fig(m[1], q[1], q[2]))))
    for m in re.finditer(r"(?<![\d.])(3\.2|3\.4\.5|4\.1|4\.4|6\.4\.3)\.(4[2-6])(?!\d)", t):
        if not re.search(r"(Hình|Bảng)\s*$", t[:m.start()]):
            ed.append((m.start(2), m.end(2), str(int(m[2]) - 1)))
    for m in re.finditer(r"UC(4[2-6])(?!\d)", t):
        ed.append((m.start(1), m.end(1), str(int(m[1]) - 1)))
    return sorted({x for x in ed if t[x[0]:x[1]] != x[2]}, reverse=True)


for p in list(body.iter(W + "p")):
    ts = [x for x in p.iter(W + "t")]
    full = "".join(x.text or "" for x in ts)
    for a0, b0, new in renum(full):
        pos = 0
        first = True
        for x in ts:
            tx = x.text or ""
            s0, e0 = max(a0 - pos, 0), min(b0 - pos, len(tx))
            if s0 < e0 and a0 < pos + len(tx) and b0 > pos:
                x.text = tx[:s0] + (new if first else "") + tx[e0:]
                first = False
            pos += len(tx)
        cnt("danh so")
used = {v for e in body.iter() for k, v in e.attrib.items() if k.startswith(R)}
for o in set(OLD) - used:
    d.part.rels.pop(o, None)
d.save(OUT)
print(log, round(os.path.getsize(OUT) / 1e6, 1), "MB")
