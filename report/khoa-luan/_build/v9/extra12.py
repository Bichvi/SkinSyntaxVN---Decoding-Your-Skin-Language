# duoc exec cuoi extra11.py: thay luong su kien chinh trong 82 bang dac ta bang ban viet gon (spec10/all.json).
# Khop bang voi dac ta theo tieu de muc ngay truoc bang ("3.3.x  UCxx Ten"); ma bao cao UC41..UC45 = ma dac ta UC42..UC46.
_SP10 = os.environ.get("SP10") or S + "/spec10/all.json"
if os.path.exists(_SP10):
    _new = {}
    for _s in json.load(open(_SP10, encoding="utf-8")):
        _m = re.match(r"UC(\d+)(.*)", _s["code"])
        _n = int(_m[1])
        _new[f"UC{_n - 1 if _n > 41 else _n:02d}{_m[2]}"] = _s["main"]
    _last, _done, _bad = "", [], []
    for _e in body.iterchildren():
        if _e.tag == qn("w:p") and st(_e).startswith("Heading"):
            _last = txt(_e)
            continue
        if _e.tag != qn("w:tbl"):
            continue
        _rs = _e.findall(qn("w:tr"))
        if not txt(_rs[0]).startswith("Tên use case"):
            continue
        _mm = re.search(r"\b(UC\d+(?:\.\d+)?)\b", _last)
        _code = _mm[1] if _mm else None
        if _code not in _new and _code and (_code + ".1") in _new and (_code + ".2") not in _new:
            _code = _code + ".1"                       # use case chi co mot use case con (UC30 -> UC30.1)
        if _code not in _new:
            _bad.append((_last[:40], "khong co dac ta moi"))
            continue
        _i0 = next(i for i, r in enumerate(_rs) if txt(r).startswith("Luồng sự kiện chính"))
        _rows = []
        for r in _rs[_i0 + 2:]:
            if txt(r).startswith("Luồng sự kiện thay thế") or txt(r).startswith("Luồng sự kiện ngoại lệ"):
                break
            _rows.append(r)
        _main = _new[_code]
        if len(_rows) != len(_main):
            _bad.append((_code, "so hang", len(_rows), len(_main)))
            continue
        _ok = True
        for r, (a_, b_) in zip(_rows, _main):
            tcs = r.findall(qn("w:tc"))
            for tc, v in zip(tcs, (a_, b_)):
                old = txt(tc).strip()
                no_old, no_new = re.match(r"^(\d+)\.", old), re.match(r"^(\d+)\.", v.strip())
                if (no_old[1] if no_old else None) != (no_new[1] if no_new else None):
                    _ok = False
        if not _ok:
            _bad.append((_code, "lech so buoc"))
            continue
        for r, (a_, b_) in zip(_rows, _main):
            for tc, v in zip(r.findall(qn("w:tc")), (a_, b_)):
                ps_ = tc.findall(qn("w:p"))
                if not ps_[0].findall(qn("w:r")):
                    if not v.strip():
                        continue
                    _r = OxmlElement("w:r"); ps_[0].append(_r)
                    _t = OxmlElement("w:t"); _t.text = ""; _r.append(_t)
                set_text(ps_[0], v.strip())
                for x_ in ps_[1:]:
                    tc.remove(x_)
        _done.append(_code)
    print("dac ta viet gon:", len(_done), "/ 82", "loi:", _bad)

# 2026-12-03: ten bang testcase "Cac tinh huong kiem tra UCxx" -> "Testcase UCxx" (nguoi dung yeu cau)
_ntc = 0
for _t in body.iter(qn("w:t")):
    if _t.text and "Các tình huống kiểm tra UC" in _t.text:
        _t.text = _t.text.replace("Các tình huống kiểm tra UC", "Testcase UC")
        _ntc += 1
print("ten bang testcase:", _ntc)
