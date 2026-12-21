# duoc exec cuoi build_v9 (truoc extra8): thay anh theo so hinh tu swap9.json {"3.16": [png], "3.27": [png1, png2, png3], ...}
# So anh truoc chu thich duoc tang/giam cho bang so tep (hinh tach nhieu phan).
SW9 = json.load(open(S + "/v8/swap9.json", encoding="utf-8")) if os.path.exists(S + "/v8/swap9.json") else {}
done9, bad9, chg9 = [], [], []
for p in list(body.iter(qn("w:p"))):
    if st(p) != "CaptionHinh":
        continue
    m = re.match(r"Hình (\d\.\d+) ", txt(p))
    if not m or m[1] not in SW9:
        continue
    files = SW9[m[1]]
    imgs, e = [], p.getprevious()
    while e is not None and e.tag == qn("w:p"):
        if list(e.iter(qn("a:blip"))):
            imgs.insert(0, e)
        elif txt(e).strip():
            break
        elif imgs:
            break
        e = e.getprevious()
    if not imgs:
        bad9.append(m[1])
        continue
    while len(imgs) < len(files):
        c_ = copy.deepcopy(imgs[-1])
        pid[0] += 1
        for dp in c_.iter(qn("wp:docPr")):
            dp.set("id", str(pid[0]))
        imgs[-1].addnext(c_)
        imgs.append(c_)
    while len(imgs) > len(files):
        x_ = imgs.pop()
        x_.getparent().remove(x_)
    if len(files) != 1:
        chg9.append((m[1], len(files)))
    for im_p, f in zip(imgs, files):
        ext = next(im_p.iter(qn("wp:extent")))
        cx = int(ext.get("cx"))
        swap(im_p, f, max(cx, int(15.5 * 360000)), int(19.5 * 360000))
    done9.append(m[1])
print("thay anh:", len(done9), "nhieu phan:", chg9, "khong co anh:", bad9, "khong tim thay:", sorted(set(SW9) - set(done9)))
