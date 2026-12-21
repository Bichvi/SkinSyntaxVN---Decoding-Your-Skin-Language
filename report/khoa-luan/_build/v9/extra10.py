# duoc exec cuoi extra7.py (TRUOC buoc danh so hinh): so do activity theo tung use case.
# - Use case thuong: thay anh bang ban moi (act_v4).
# - Use case "Quan ly ...": bo so do gop, moi use case con mot so do + mot chu thich rieng (act_con).
import glob as _g
import collections
ACT4 = S + "/act_v4"
ACON = S + "/act_con"
_nat = lambda p: [int(x) if x.isdigit() else x for x in re.split(r"(\d+)", p)]
CON = json.load(open(ACON + "/_con.json", encoding="utf-8"))
KIDS = collections.OrderedDict()
for r in CON:
    if r.get("con"):
        KIDS.setdefault(r["parent"], []).append(r)


def _files4(code):
    return _filescon(code)


def _filescon(code):
    one = ACON + f"/{code}.png"
    return [one] if os.path.exists(one) else sorted(_g.glob(ACON + f"/{code}_phan*.png"), key=_nat)


def _imgs_before(cap):
    out, e = [], cap.getprevious()
    while e is not None and e.tag == qn("w:p"):
        if list(e.iter(qn("a:blip"))):
            out.insert(0, e)
        elif txt(e).strip() or out:
            break
        e = e.getprevious()
    return out


def _new_img(tpl, f):
    c_ = copy.deepcopy(tpl)
    pid[0] += 1
    for dp in c_.iter(qn("wp:docPr")):
        dp.set("id", str(pid[0]))
    swap(c_, f, int(15.5 * 360000), int(19.5 * 360000))
    return c_


def _set_cap(cap, title):
    t = txt(cap)
    i = t.find("Sơ đồ activity ")
    char_edit(cap, [(i, len(t), "Sơ đồ activity " + title)])


n_simple = n_kid = 0
for cap in [p for p in body.iter(qn("w:p")) if st(p) == "CaptionHinh"]:
    m = re.search(r"Sơ đồ activity (UC\d+) ", txt(cap))
    if not m:
        continue
    code = m[1]
    imgs = _imgs_before(cap)
    assert imgs, code
    tpl = copy.deepcopy(imgs[0])
    for x_ in imgs:
        x_.getparent().remove(x_)
    if code not in KIDS:
        for f in _files4(code):
            cap.addprevious(_new_img(tpl, f))
        assert _files4(code), code
        n_simple += 1
        continue
    kids = KIDS[code]
    intro = mk_p(f"{code} gồm {len(kids)} use case con, mỗi use case con có một sơ đồ activity riêng." if len(kids) > 1 else f"{code} có một use case con là {kids[0]['code']}.")
    caps = [cap] + [clean_bm(copy.deepcopy(cap)) for _ in kids[1:]]
    anchor = cap
    first = True
    for k_, c_ in zip(kids, caps):
        fs = _filescon(k_["code"])
        assert fs, k_["code"]
        _set_cap(c_, f"{k_['code']} {k_['name']}")
        if first:
            for f in fs:
                cap.addprevious(_new_img(tpl, f))
            first = False
        else:
            for f in fs:
                im_ = _new_img(tpl, f)
                anchor.addnext(im_)
                anchor = im_
            anchor.addnext(c_)
            anchor = c_
        n_kid += 1
print("activity: thuong", n_simple, "use case con", n_kid)
rep("Với các use case quản lý gồm nhiều use case con, sơ đồ thể hiện việc tác nhân chọn từng thao tác và các bước cốt lõi của thao tác đó. Chi tiết từng nhánh được trình bày trong đặc tả của use case con tương ứng.",
    "Với các use case quản lý gồm nhiều use case con, mỗi use case con có một sơ đồ activity riêng, bám theo đặc tả của use case con đó.", 1)
rep("sơ đồ activity của 45 use case chính trong Bảng", "sơ đồ activity của 45 use case chính và các use case con trong Bảng", 1)
