# -*- coding: utf-8 -*-
"""BAN KHONG LUONG NGOAI LE (chi ve luong thay the). Sinh lai TOAN BO so do tuan tu (Hinh 4.1-4.82 va 5.2) co khung `alt` theo mau giang vien.
Thay phan sequence cua figs_v8.py (ban cu luu o figs_v8_seq_cu.py).
Dau ra: act_v3/04_SoDo_TuanTu (PNG + SVG, dung ten file nhu HinhVe_BanGiao) + act_v3/seq_map.csv.
Chay: python figs_v9_seq.py [noshot]
"""
import copy, csv, glob, inspect, json, os, re, subprocess, sys, shutil
from concurrent.futures import ThreadPoolExecutor
sys.stdout.reconfigure(encoding="utf-8")
S = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, S)
K = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan"
H = K + r"\HinhVe_BanGiao"
OUT = os.path.join(S, "act_v7", "04_SoDo_Sequence")
TMP = S + r"\seq11"
os.makedirs(OUT, exist_ok=True)
os.makedirs(TMP, exist_ok=True)
import seq_alt, labels9

SPECDIR = "out8" if "spec=out8" in sys.argv else "spec10"
OUTROOT = "act_v5" if "spec=out8" in sys.argv else "act_v6"
specs = json.load(open(S + "/" + SPECDIR + "/all.json", encoding="utf-8"))
spec_by = {s["code"]: s for s in specs}

# ---------- lay thong diep goc tu diagrams.sequence (giu nguyen doi tuong, ten, danh so) ----------
sys.path.insert(0, K + r"\chuan-hoa\_build")
import split_diagrams as sd
import diagrams

src = inspect.getsource(diagrams.sequence)
C1 = "            if target=='C':\n                msgs.append((2,2,f'{i}. '+operation,False))\n"
T1 = "            target,operation=next(system_ops)\n            sub=1\n"
src = src.replace(C1, "")
assert T1 in src
src = src.replace(T1, T1 + C1)
V1 = "            if target=='V':\n                msgs.append((2,1,f'{i}. '+operation,False))\n"
assert V1 in src
src = src.replace(V1, "            if target=='V':\n                ns=sum(1 for q in msgs if str(q[2]).startswith(f'{i}.') and str(q[2])[len(str(i))+1].isdigit())\n                msgs.append((2,1,(f'{i}.{ns+1}: ' if ns else f'{i}. ')+operation,False))\n")
src = src.replace("compact(txt,56)", "short_actor(txt)")
for x, y in (("if not queried:", "if not queried and not (target=='V' and s['query'].startswith('kiemTra')):"),
             ("max(1050,250+len(msgs)*gap)", "max(700,235+len(msgs)*gap)")):
    assert src.count(x) == 1, x
    src = src.replace(x, y)
M = "    # A design-level write is shown only if the actual main flow contains it.\n"
assert M in src
src = src.replace(M, "    s['_msgs']=list(msgs)\n" + M)


def short_label(t, limit=100):
    """Rut gon cau thanh cau hoan chinh (khong cat bang dau ba cham)."""
    t = t.strip().rstrip(".")
    bal = lambda x: x.count("“") == x.count("”")
    if len(t) <= limit:
        return t
    t = re.sub(r"\s*\([^()]*\)", "", t)
    if len(t) > limit:
        parts = re.split(r"(?<=[.”])\s+(?=[A-ZĐÂÊÔƯ“])", t)
        p = parts[0]
        for q in parts[1:]:
            if bal(p):
                break
            p += " " + q
        t = p.rstrip(".")
    if len(t) > limit:
        cut = -1
        for sep in (", ", " và ", " rồi ", "; ", " để "):
            k = t[:limit].rfind(sep)
            while k > 25 and not bal(t[:k]):
                k = t[:k].rfind(sep)
            cut = max(cut, k)
        t = t[:cut] if cut > 25 else t[:limit].rsplit(" ", 1)[0]
    return t.rstrip(" ,;")


diagrams.short_label = short_label


def short_actor(t, LIM=60):
    """Thong diep tac nhan: dong tu + doi tuong that ngan; noi dung dai dua vao ghi chu (tach bang \x01)."""
    t = t.strip().rstrip(".")
    if len(t) <= LIM:
        return t
    bal = lambda x: x.count("“") == x.count("”")
    clean = re.sub(r"\s*\([^()]*\)", "", t)
    first = re.split(r"(?<=[.”])\s+(?=[A-ZĐÂÊÔƯ“])", clean)[0].rstrip(".")
    verb = re.match(r"(Đánh dấu|Trả lời|Thay đổi|Kiểm tra|[^\s“]+)", first)[0]
    label = None
    if len(re.findall(r"“[^”]+”", first)) >= 3 and verb in ("Nhập", "Điền"):
        label = f"{verb} thông tin"
    elif len(first) <= LIM and bal(first):
        label = first
    else:
        best = None
        for sep in (", ", " và ", " rồi ", " để ", "; ", " hoặc ", " ở ", " trên ", " trong ", " tại "):
            for m in re.finditer(re.escape(sep), first):
                k = m.start()
                if 10 <= k <= LIM and bal(first[:k]) and (best is None or k > best):
                    best = k
        label = first[:best] if best else f"{verb} thông tin"
    return label + "\x01" + t
diagrams.short_actor = short_actor
exec(src, diagrams.__dict__)
base = {s["code"]: s for s in sd.ATOMIC}


def get_msgs(s):
    b = copy.deepcopy(base[s["code"]])
    flow = []
    for a, h in s["main"]:
        for who, c in (("A", a), ("S", h)):
            if c:
                flow.append((who, re.sub(r"^\d+\.\s*", "", c)))
    b["flow"] = [(w, re.sub(r"^(Ở|Trên|Tại) [^,]{3,60}, ", "", t)) if w == "A" else (w, t) for w, t in flow]
    b["flow"] = [(w, t[:1].upper() + t[1:]) for w, t in b["flow"]]
    n_ = re.match(r"UC(\d+)(.*)", s["code"])
    b["code"] = f"UC{int(n_[1]) - 1}{n_[2]}" if int(n_[1]) > 41 else s["code"]
    b["actor"] = re.split(r"[;(,]", s["actor"])[0].strip() if not "," in s["actor"] else s["actor"]
    b["backend_operations"] = ("|".join(s["seq"]["req"]), "|".join(s["seq"]["sys"]))
    b["mutation_step"] = s["seq"]["mut"]
    diagrams.sequence(b)
    label_actor = {"Khách vãng lai": "Khách vãng lai", "Khách hàng": "Khách hàng", "Nhân viên": "Nhân viên", "Quản trị viên": "Quản trị viên"}.get(b["actor"], "Người dùng")
    names = [label_actor, "GD_" + b["code"], "ctrl" + b["entity"], "e" + b["entity"]]
    return b["_msgs"], names, b["code"]


# ---------- bang boundary: ma spec -> (GD xuat phat | None, GD chuc nang) ----------
BOUND = {
    "UC01": ("TrangChu", "DangKyTaiKhoan"), "UC02": (None, "KhaoSatDa"), "UC03": (None, "TraCuu"),
    "UC04": (None, "DanhMucSanPham"), "UC05": (None, "FlashSale"), "UC06": ("DanhSachSanPham", "ChiTietSanPham"),
    "UC07": (None, "ChatSyna"), "UC08": ("TatCaPhienLive", "XemLivestream"), "UC09": (None, "HeThongCuaHang"),
    "UC10": (None, "DangNhap"), "UC11": (None, "TrangChu"),
    "UC12.1": ("TaiKhoan", "CapNhatThongTinCaNhan"), "UC12.2": ("TaiKhoan", "TaiAnhDaiDien"),
    "UC12.3": ("TaiKhoan", "CapNhatHoSoDa"), "UC12.4": ("TaiKhoan", "DoiMatKhau"),
    "UC13": ("TrangChu", "GoiYRoutine"), "UC14": (None, "GoiYRoutine"),
    "UC15.1": (None, "DanhSachSanPham"), "UC15.2": (None, "SanPhamYeuThich"),
    "UC16.1": (None, "ChiTietSanPham"), "UC16.2": (None, "GioHang"), "UC16.3": (None, "GioHang"), "UC16.4": (None, "GioHang"),
    "UC17": ("GioHang", "ThanhToan"),
    "UC18.1": (None, "LichSuDonHang"), "UC18.2": ("LichSuDonHang", "HuyDonHang"), "UC18.3": (None, "LichSuDonHang"),
    "UC18.4": ("LichSuDonHang", "ThanhToanLaiDonHang"),
    "UC19": ("LichSuDonHang", "DanhGiaSanPham"), "UC20": ("ChiTietSanPham", "HoiDapSanPham"),
    "UC21": (None, "PhongLivestream"), "UC22": (None, "PhanThuong"), "UC23": (None, "DanhGiaTinhNang"),
    "UC24": (None, "ChatHoTro"), "UC25": (None, "ChatSyna"),
    "UC26": (None, "DashboardNhanVien"), "UC27": ("DashboardNhanVien", "ThongBao"),
    "UC28.1": ("XuLyDonHang", "ChiTietDonHang"), "UC28.2": ("XuLyDonHang", "CapNhatTrangThaiDonHang"),
    "UC29.1": ("QuanLySanPham", "ThemSanPham"), "UC29.2": ("QuanLySanPham", "SuaSanPham"),
    "UC29.3": ("QuanLySanPham", "XoaSanPham"), "UC29.4": ("QuanLySanPham", "AnHienSanPham"),
    "UC30.1": ("DanhGiaSanPham", "PhanHoiDanhGia"),
    "UC31.1": ("HoiDapSanPham", "TraLoiCauHoi"), "UC31.2": ("HoiDapSanPham", "AnCauHoi"),
    "UC32.1": ("ChatHoTro", "TraLoiTinNhan"), "UC32.2": ("ChatHoTro", "LichSuHoiThoai"),
    "UC33.1": ("LiveStudio", "GhimSanPham"), "UC33.2": ("LiveStudio", "ThemDeal"), "UC33.3": ("LiveStudio", "XoaDeal"),
    "UC34": (None, "DashboardQuanTri"),
    "UC35.1": ("KhachHangNhanVien", "ThemNguoiDung"), "UC35.2": ("KhachHangNhanVien", "SuaNguoiDung"), "UC35.3": ("KhachHangNhanVien", "XoaNguoiDung"),
    "UC36.1": ("QuanLyDanhMuc", "ThemDanhMuc"), "UC36.2": ("QuanLyDanhMuc", "SuaDanhMuc"), "UC36.3": ("QuanLyDanhMuc", "XoaDanhMuc"),
    "UC37.1": ("QuanLyVoucher", "ThemVoucher"), "UC37.2": ("QuanLyVoucher", "SuaVoucher"), "UC37.3": ("QuanLyVoucher", "XoaVoucher"),
    "UC38.1": ("QuanLyFlashSale", "TaoFlashSale"), "UC38.2": ("QuanLyFlashSale", "SuaFlashSale"),
    "UC38.3": ("QuanLyFlashSale", "BatTatFlashSale"), "UC38.4": ("QuanLyFlashSale", "XoaFlashSale"),
    "UC39": ("ChiTietDonHang", "InHoaDon"),
    "UC40.1": ("DanhGiaSanPham", "DuyetDanhGia"), "UC40.2": ("DanhGiaSanPham", "AnDanhGia"), "UC40.3": ("DanhGiaSanPham", "XoaDanhGia"),
    "UC42.1": ("QuanLyPhienLive", "TaoPhienLivestream"), "UC42.2": ("QuanLyPhienLive", "SuaPhienLivestream"),
    "UC42.3": ("QuanLyPhienLive", "XoaPhienLivestream"),
    "UC42.4": ("LiveStudio", "CapNhatTrangThaiLivestream"), "UC42.5": ("LiveStudio", "PhatVoucherLivestream"),
    "UC43.1": ("VideoVaVoucher", "ThietLapChienDichThuong"), "UC43.2": ("VideoVaVoucher", "BatTatChienDichThuong"),
    "UC44.1": ("SynaKocAo", "TaoChienDichVideo"), "UC44.2": ("SynaKocAo", "DuyetKichBanVideo"),
    "UC44.3": ("VideoVaVoucher", "XuatBanVideo"), "UC44.4": ("SynaKocAo", "HuyChienDichVideo"),
    "UC45": (None, "VanHanhTimKiem"), "UC46": (None, "KhaoSatVaDanhGia"),
}


def get_msgs(s):
    b = copy.deepcopy(base[s["code"]])
    flow = []
    for a, h in s["main"]:
        for who, c in (("A", a), ("S", h)):
            if c:
                flow.append((who, re.sub(r"^\d+\.\s*", "", c)))
    b["flow"] = [(w, re.sub(r"^(Ở|Trên|Tại) [^,]{3,60}, ", "", t)) if w == "A" else (w, t) for w, t in flow]
    b["flow"] = [(w, t[:1].upper() + t[1:]) for w, t in b["flow"]]
    n_ = re.match(r"UC(\d+)(.*)", s["code"])
    b["code"] = f"UC{int(n_[1]) - 1}{n_[2]}" if int(n_[1]) > 41 else s["code"]
    b["actor"] = re.split(r"[;(,]", s["actor"])[0].strip() if not "," in s["actor"] else s["actor"]
    b["backend_operations"] = ("|".join(s["seq"]["req"]), "|".join(s["seq"]["sys"]))
    b["mutation_step"] = s["seq"]["mut"]
    diagrams.sequence(b)
    label_actor = {"Khách vãng lai": "Khách vãng lai", "Khách hàng": "Khách hàng", "Nhân viên": "Nhân viên", "Quản trị viên": "Quản trị viên"}.get(b["actor"], "Người dùng")
    return b["_msgs"], [label_actor, None, "ctrl" + b["entity"], "e" + b["entity"]], b["code"]


STEP = lambda m: int(re.match(r"\d+", m[2])[0])
OPOF = lambda lab: re.sub(r"^\d+(?:\.\d+)*[.:]\s*", "", lab)


ACT1 = {"UC36.1": "Chọn “Thêm danh mục”", "UC37.1": "Chọn “Thêm voucher”"}
NEWSTATIC = []


def form_static(txt, ucname):
    """Bieu mau trong / them moi khong can nap du lieu co san thi boundary tu hien thi."""
    t = txt.lower().replace("mật khẩu hiện tại", "")
    if re.search(r"parent_id|danh mục|thương hiệu|ma_vai_tro|items|ma_san_pham|ô tìm|applicable_|danh sách|dữ liệu hiện|hiện có|đang có|hiện tại|đã có", t):
        return False
    if re.search(r"(biểu mẫu|form|hộp thoại)[^.]{0,40}trống", t):
        return True
    return bool(re.match(r"(Thêm|Tạo|Đăng ký|Đổi mật khẩu)", ucname)) and bool(re.match(r"\d+\. Hiển thị (biểu mẫu|form)", txt))


def transform(msgs, start, func, stext=None, ucname="", code=""):
    """Quy tac: mo giao dien tinh do boundary tu lam (khong qua controller); them boundary xuat phat.
    Chi so cu: 0 tac nhan, 1 GD, 2 ctrl, 3 entity."""
    if code in ACT1 and msgs and msgs[0][0] == 0:
        msgs = [(0, 1, "1. " + ACT1[code], msgs[0][3])] + list(msgs[1:])
    newstatic = set()
    if stext:
        kill, rel = set(), {}
        for i, m in enumerate(msgs):
            if m[0] == 2 and m[1] == 1 and OPOF(m[2]).startswith("hienThi"):
                st = STEP(m)
                if form_static(stext.get(st, ""), ucname):
                    for j, q in enumerate(msgs):
                        if STEP(q) == st and (q[1] == 3 or q[0] == 3):
                            kill.add(j)
                        if STEP(q) == st - 1 and q[0] == 1 and q[1] == 2:
                            kill.add(j)
                    rel[i] = (1, 1, f"{st}. " + OPOF(m[2]), m[3])
                    newstatic.add(st)
        if rel:
            msgs = [rel.get(i, m) for i, m in enumerate(msgs) if i not in kill or i in rel]
            NEWSTATIC.append((code, sorted(newstatic)))
    ent = lambda st: any(STEP(q) == st and (q[1] == 3 or q[0] == 3) for q in msgs)
    drop, selfs, static = set(), set(), set()
    for i, m in enumerate(msgs):
        if m[0] == 2 and m[1] == 1:
            st = STEP(m)
            if ent(st) or any(STEP(q) == st and q[0] == 2 and q[1] == 2 for q in msgs):
                continue
            reqs = [j for j, q in enumerate(msgs) if STEP(q) == st - 1 and q[0] == 1 and q[1] == 2]
            if reqs and OPOF(msgs[reqs[-1]][2]).startswith("mo"):
                drop.add(reqs[-1]); selfs.add(i); static.add(st)
    # thong diep thanh cong dang ham: showSuccessMessage("...") lay nguyen van tu dac ta
    rep, ins = {}, {}
    for i, m in enumerate(msgs):
        if m[0] == 2 and m[1] == 1 and i not in selfs and stext:
            st = STEP(m)
            txt = stext.get(st, "")
            mm = re.search(r"(hiển thị|báo)[^“]*“", txt, re.I)
            qs = labels9.quotes_of(txt[mm.start():]) if mm else []
            if not qs:
                continue
            pre = re.match(r"\d+(?:\.\d+)*[.:]\s*", m[2])[0]
            op = OPOF(m[2])
            if op.startswith("hienThiKetQua"):
                rep[i] = pre + 'showSuccessMessage("' + qs[0] + '")'
            elif op.startswith("mo"):
                ins[i] = (pre + 'showSuccessMessage("' + qs[0] + '")', op)
    fld = {}
    for i, m in enumerate(msgs):
        if ((m[0] == 2 and m[1] == 1) or (m[0] == 1 and m[1] == 1)) and stext and i not in rep and i not in ins:
            txt = stext.get(STEP(m), "")
            op = OPOF(m[2])
            if op.startswith("hienThi") and "gồm" in txt and len(txt) > 70:
                pre = re.match(r"\d+(?:\.\d+)*[.:]\s*", m[2])[0]
                fld[i] = pre + op.split("(")[0] + "(" + chr(2) + ")" + chr(1) + re.sub(r"^\d+\.\s*", "", txt).rstrip(".")
    two = start is not None
    mp = {0: 0, 1: 2, 2: 3, 3: 4} if two else {0: 0, 1: 1, 2: 2, 3: 3}
    CTRL, FUNC = mp[2], mp[1]
    out = []
    for i, (a, b, l, d) in enumerate(msgs):
        if i in drop:
            continue
        if i in fld:
            l = fld[i]; FLD.append((i, l))
        if i in selfs:
            out.append((FUNC, FUNC, l, d)); continue
        if i in rep:
            l = rep[i]; SUCC.append((i, l))
        if i in ins:
            first, op = ins[i]
            pre = re.match(r"(\d+)(?:\.(\d+))?[.:]\s*", l)
            n2 = f"{pre[1]}.{int(pre[2]) + 1}: " if pre[2] else f"{pre[1]}.1: "
            out.append((mp[a], mp[b], first, d))
            l = n2 + "moGD" + re.sub(r"^mo", "", op).split("(")[0] + "()"
            SUCC.append((i, first))
        if two:
            if i == 0:
                out.append((0, 1, l, d))
                out.append((1, 2, f"1.1: moGD{func}()", False))
                continue
            m_ = re.match(r"1\.(\d+)(.*)", l)
            if m_:
                l = f"1.{int(m_[1]) + 1}{m_[2]}"
        out.append((mp[a], mp[b], l, d))
    return out, CTRL, FUNC, static | newstatic, two


def anchor_index(msgs, s, ctrl, func):
    idx = [i for i, m in enumerate(msgs) if STEP(m) == s]
    if not idx:
        prev = [i for i, m in enumerate(msgs) if STEP(m) < s]
        return (prev[-1] + 1) if prev else 0
    disp = [i for i in idx if msgs[i][0] == ctrl and msgs[i][1] == func]
    return disp[0] if disp else idx[-1] + 1


def build_tree(msgs, branches, code, ctrl=2, func=1, static=()):
    by = {}
    for b in sorted(branches, key=lambda b: [int(x) for x in b["id"].split(".")]):
        by.setdefault(int(b["id"].split(".")[0]), []).append(b)
    start = {s: anchor_index(msgs, s, ctrl, func) for s in by}
    order = sorted(by, key=lambda s: (start[s], s))
    n = len(msgs)

    def tree_from(i, pending):
        out = []
        while True:
            if pending and start[pending[0]] == i:
                s = pending[0]
                prev = msgs[i - 1] if i > 0 else None
                pre = str(s)
                if prev is not None and STEP(prev) == s:
                    pre = re.match(r"\d+(?:\.\d+)*", prev[2])[0]
                ops = []
                ef = func if s in static else ctrl
                for k, b in enumerate(by[s], 1):
                    ops.append((labels9.guard(b), [("m", ef, func, f"{pre}.{k}: " + labels9.err_label(b, code), False)]))
                ops.append(("[Ngược lại]", tree_from(i, pending[1:])))
                out.append(("alt", ops))
                return out
            if i >= n:
                return out
            a, b_, lab, d = msgs[i]
            out.append(("m", a, b_, lab if a == 0 else lab.replace(",", ", "), d))
            i += 1

    return tree_from(0, order)


def assign_notes(tree):
    """Thay noi dung dai bang ky hieu (*), (**)... va gom ghi chu de ve o cuoi hinh."""
    notes = []

    def rec(block):
        out = []
        for el in block:
            if el[0] == "alt":
                out.append(("alt", [(g, rec(b)) for g, b in el[1]]))
                continue
            _, a, b, lab, d = el
            if "\x01" in lab:
                base, note = lab.split("\x01", 1)
                st = "*" * (len(notes) + 1)
                notes.append(f"({st}) {note}")
                lab = base.replace("\x02", st) if "\x02" in base else f"{base} ({st})"
            else:
                m = re.match(r'^(\d+(?:\.\d+)*[.:]\s*)(show\w+)\((".*")\)$', lab)
                if m and len(lab) > 92:
                    st = "*" * (len(notes) + 1)
                    notes.append(f"({st}) thongBao: {m[3]}")
                    lab = f"{m[1]}{m[2]}(thongBao{st})"
            out.append(("m", a, b, lab, d))
        return out

    return rec(tree), notes


def depth_of(tree):
    d = 0
    for el in tree:
        if el[0] == "alt":
            d = max(d, 1 + max((depth_of(b) for _, b in el[1]), default=0))
    return d


def generic_x(D, two):
    x0 = 95 if D == 0 else max(95, 10 + 8 * (D - 1) + 6 + 150 + 14)
    off = [0, 235, 470, 755, 1025] if two else [0, 245, 530, 800]
    X = [x0 + o for o in off]
    return X, X[-1] + 105


CHANGED = []
SUCC = []
FLD = []


def make_generic(s):
    msgs, names, dcode = get_msgs(s)
    start, func = BOUND[s["code"]]
    stext = {}
    for row in s["main"]:
        for c in row:
            if c:
                stext[int(re.match(r"\d+", c)[0])] = c
    new, CTRL, FUNC, static, two = transform(msgs, start, func, stext, s["ten"], s["code"])
    if static:
        CHANGED.append((s["code"], sorted(static)))
    br = s["alt"]  # bo luong ngoai le theo yeu cau nguoi dung
    tree = build_tree(new, br, dcode, CTRL, FUNC, static)
    tree, notes = assign_notes(tree)
    D = depth_of(tree)
    X, W = generic_x(D, two)
    if two:
        parts = [("A", names[0]), ("B", "GD_" + start), ("B", "GD_" + func), ("C", names[2]), ("E", names[3])]
        bars = {0, 2, 3}
    else:
        parts = [("A", names[0]), ("B", "GD_" + func), ("C", names[2]), ("E", names[3])]
        bars = True
    svg, st = seq_alt.render(parts, X, W, tree, continuous_bars=bars, notes=notes)
    st["notes"] = len(notes)
    st["branches"] = len(br)
    st["errops"] = st["operands"] - st["frames"]
    st["start"], st["func"] = start, func
    return svg, st


# ---------- UC25 va Hinh 5.2 (hai tuyen rieng, nhieu doi tuong hon) ----------
def wide_x(n, D, dx):
    x0 = 120 if D == 0 else max(120, 10 + 8 * (D - 1) + 6 + 150 + 14)
    X = [x0 + dx * i for i in range(n)]
    return X, X[-1] + 125


P25 = [("A", "Khách vãng lai"), ("B", "GD_ChatSyna"), ("C", "ctrlHoiThoaiAI"), ("S", "Nhà cung cấp LLM"), ("E", "eTriThuc\n(ChromaDB, Neo4j)"), ("E", "eHoiThoaiAI")]
M25 = [
    (0, 1, "1. Nhập câu hỏi hoặc yêu cầu và nhấn gửi", 0),
    (1, 2, "1.1: guiTinNhanAI(noiDung)", 0),
    (2, 2, "2. kiemTraVaPhanLoaiYDinh(noiDung)", 0),
    (2, 3, "2.1: phanLoaiYDinh(noiDung)", 0),
    (3, 2, "2.2: traVeDanhSachYDinh(yDinh)", 1),
    (2, 2, "3. xuLyYeuCauAI(yDinh, noiDung)", 0),
    (2, 4, "3.1: truyXuatDuLieu(yDinh, cauHoi)", 0),
    (4, 2, "3.2: traVeDuLieu(sanPham, kienThuc)", 1),
    (2, 3, "3.3: sinhCauTraLoi(cauHoi, duLieu)", 0),
    (3, 2, "3.4: traVeTungDoan(traLoi)", 1),
    (2, 1, "4. hienThiTraLoiTungDoan(traLoi)", 0),
    (0, 1, "5. Chọn thẻ sản phẩm hoặc gửi câu hỏi tiếp theo", 0),
    (1, 2, "5.1: xuLyTuongTacHoiThoai(thaoTac)", 0),
    (2, 2, "6. capNhatLichSuHoiThoai(duLieu)", 0),
    (2, 5, "6.1: luuHoiThoai(tinNhan, traLoi)", 0),
    (5, 2, "6.2: traVeKetQua(ketQua)", 1)]

P52 = [("A", "Khách hàng"), ("B", "GD_ChatSyna"), ("C", "Agent LangGraph"), ("C", "PHP Backend"), ("S", "Dịch vụ email"), ("E", "Đơn nháp"), ("E", "Đơn hàng,\ntồn kho")]
M52 = [
    (0, 1, "1. Yêu cầu mua sản phẩm", 0),
    (1, 2, "1.1: guiTinNhan(noiDung)", 0),
    (2, 2, "2. phanLoaiYDinhBuy(noiDung)", 0),
    (2, 3, "2.1: lapBanNhap(sanPham, nguoiNhan)", 0),
    (3, 6, "2.2: layGiaVaTonKho(sanPham)", 0),
    (3, 5, "2.3: luuBanNhap(banNhap, han10Phut)", 0),
    (2, 2, "3. kiemTraXungDotHoatChat(banNhap)", 0),
    (2, 1, "3.1: hienThiTheDonNhap(banNhap, canhBao)", 0),
    (0, 1, "4. Bấm lấy mã OTP", 0),
    (1, 3, "4.1: yeuCauOtp(maBanNhap)", 0),
    (3, 4, "4.2: guiMaOtp(email, han5Phut)", 0),
    (0, 1, "5. Nhập OTP và bấm xác nhận", 0),
    (1, 3, "5.1: xacNhanBanNhap(maBanNhap, otp)", 0),
    (3, 3, "6. kiemTraOtpChuVaHanDung(maBanNhap, otp)", 0),
    (3, 6, "6.1: doiChieuGiaVaTonKho(banNhap)", 0),
    (3, 5, "7. danhDauBanNhapDaDung(maBanNhap)", 0),
    (3, 6, "7.1: taoDonVaTruTonKho(banNhap)", 0),
    (3, 1, "7.2: hienThiMaDon(maDon)", 0),
    (3, 5, "8. thayBangBanNhapMoi(banNhap)", 0),
    (3, 1, "8.1: yeuCauXemLaiVaXacNhan(banNhapMoi)", 0)]


def make_uc25():
    s = spec_by["UC25"]
    br = s["alt"]  # bo luong ngoai le theo yeu cau nguoi dung
    tree = build_tree(M25, br, "UC25")
    tree, notes = assign_notes(tree)
    X, W = wide_x(len(P25), depth_of(tree), 215)
    svg, st = seq_alt.render(P25, X, W, tree, continuous_bars=False, lblk=7.4, notes=notes)
    st["notes"] = len(notes)
    st["branches"] = len(br)
    st["errops"] = st["operands"] - st["frames"]
    st["start"], st["func"] = None, "ChatSyna"
    st.setdefault("notes", 0)
    return svg, st


def make_52():
    m = [("m",) + t for t in M52]
    tree = m[:15] + [("alt", [("[Giá, tồn kho và voucher không đổi]", m[15:18]), ("[Ngược lại]", m[18:20])])]
    X, W = wide_x(len(P52), 1, 195)
    svg, st = seq_alt.render(P52, X, W, tree, continuous_bars=False)
    st["branches"] = None
    st["errops"] = None
    st["start"], st["func"] = None, "ChatSyna"
    st.setdefault("notes", 0)
    return svg, st


# ---------- anh xa ma -> ten file ----------
def old(u):
    return u if u < 41 else u + 1


rows = list(csv.reader(open(H + r"\DanhMucHinh.csv", encoding="utf-8-sig")))
figs = []  # (so hinh, ma spec, ten file stem)
for r in rows[1:]:
    q = re.match(r"Sơ đồ (?:tuần tự|sequence) UC(\d+)((?:\.\d+)?) ", r[1])
    if q:
        figs.append((r[0], f"UC{old(int(q[1])):02d}{q[2]}", os.path.splitext(r[3])[0].replace("So_do_tuan_tu", "So_do_sequence")))
    if r[0] == "5.2":
        figs.append(("5.2", "DATHANG_CHAT", os.path.splitext(r[3])[0].replace("So_do_tuan_tu", "So_do_sequence")))

if __name__ == "__main__":
    res = []
    for num, code, stem in figs:
        if code == "UC25":
            svg, st = make_uc25()
        elif code == "DATHANG_CHAT":
            svg, st = make_52()
        else:
            svg, st = make_generic(spec_by[code])
        f = f"{OUT}\\{stem}.svg"
        open(f, "w", encoding="utf-8").write(svg)
        res.append((num, stem, code, st))
    print(len(res), "svg")

    ch = next(p for p in (r"C:\Program Files\Google\Chrome\Application\chrome.exe", r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe") if os.path.exists(p))

    def shot(f):
        t = open(f, encoding="utf-8").read()
        w, h = re.search(r'width="([\d.]+)" height="([\d.]+)"', t).groups()
        html = f[:-4] + ".html"
        open(html, "w", encoding="utf-8").write('<meta charset="utf-8"><style>body{margin:0}svg{display:block}</style>' + t)
        prof = TMP + "\\prof_" + os.path.basename(f)[:-4][:30]
        subprocess.run([ch, "--headless", "--disable-gpu", "--hide-scrollbars", "--force-device-scale-factor=1.5", f"--user-data-dir={prof}",
                        f"--window-size={int(float(w))},{int(float(h))}", "--screenshot=" + f[:-4] + ".png", "file:///" + html.replace("\\", "/")], capture_output=True, timeout=180)
        os.remove(html)
        shutil.rmtree(prof, ignore_errors=True)

    if "noshot" not in sys.argv:
        fs = glob.glob(OUT + "\\*.svg")
        for f in fs:
            p = f[:-4] + ".png"
            if os.path.exists(p):
                os.remove(p)
        with ThreadPoolExecutor(4) as ex:
            list(ex.map(shot, fs))
        print("png", len(glob.glob(OUT + "\\*.png")), "/", len(fs))

    with open(os.path.join(S, "act_v7", "seq_map.csv"), "w", encoding="utf-8-sig", newline="") as fo:
        w = csv.writer(fo)
        w.writerow(["So hinh", "Ten file", "Ma UC", "So khung alt", "So operand", "So operand loi", "So nhanh dac ta (alt+exc)", "GD xuat phat", "GD chuc nang", "So ghi chu", "Do sau long nhau", "Rong", "Cao", "Cao/Rong"])
        for num, stem, code, st in res:
            w.writerow([num, stem + ".png", code, st["frames"], st["operands"], st["errops"], st["branches"], st["start"] or "", st["func"], st.get("notes", 0), st["depth"], st["W"], st["H"], round(st["H"] / st["W"], 2)])
    print("bang kiem tra:")
    print("Hinh | Ma UC | khung | operand loi | nhanh dac ta | khop | cao/rong")
    bad = 0
    for num, stem, code, st in res:
        ok = "-" if st["branches"] is None else ("OK" if st["branches"] == st["errops"] else "LECH")
        bad += ok == "LECH"
        print(f"{num} | {code} | {st['frames']} | {st['errops']} | {st['branches']} | {ok} | {st['H'] / st['W']:.2f}")
    print("lech:", bad)
    print("Bang boundary: Hinh | Ma UC | GD xuat phat | GD chuc nang")
    for num, stem, code, st in res:
        print(f"{num} | {code} | {('GD_' + st['start']) if st['start'] else '(cung giao dien)'} | GD_{st['func']}")
    print("Hinh doi theo quy tac bieu mau tinh moi:", NEWSTATIC)
    print("Ghi chu truong form:", len(FLD))
    print("Thong diep thanh cong dang ham:", len(SUCC), [x[1] for x in SUCC])
    print("Hinh doi theo quy tac mo giao dien tinh:", len(CHANGED), CHANGED)
