"""Kiem tra file JSON dac ta. Chay: python check_spec.py out/chunkN.json [src/chunkN.txt]"""
import json, os, re, sys, unicodedata, collections
sys.stdout.reconfigure(encoding="utf-8")
S = os.path.dirname(os.path.abspath(__file__))
T = open(S + "/corpus.txt", encoding="utf-8").read()
specs = json.load(open(sys.argv[1], encoding="utf-8"))
if len(sys.argv) > 2:
    want = re.findall(r"^######## (UC[\d.]+) ", open(sys.argv[2], encoding="utf-8").read(), re.M)
    if want != [s["code"] for s in specs]:
        print("THIEU/SAI THU TU:", want, [s["code"] for s in specs])
BAD = re.compile(r"HTTP|JSON|\btoken|endpoint|handler|session\b|facet|XAMPP|standalone|MongoDB|fixture|PASS\b|PARTIAL|AJAX|CSRF|redirect|máy chủ|trình duyệt|cooldown|hiện hành|rà soát|tiêu điểm|—|–", re.I)
n = 0


def err(u, *m):
    global n
    n += 1
    print(u, *m)


for s in specs:
    u = s["code"]
    for k in ("code", "ten", "mota", "actor", "actor_phu", "tien", "hau", "main", "alt", "exc", "tc_data", "seq"):
        if k not in s:
            err(u, "thieu truong", k)
    steps, kinds = [], []
    for row in s["main"]:
        if len(row) != 2:
            err(u, "main moi hang phai co 2 o", row)
            continue
        for who, cell in zip("AS", row):
            if cell:
                m = re.match(r"(\d+)\. \S", cell)
                if not m:
                    err(u, "buoc khong co so", cell)
                else:
                    steps.append(int(m[1])); kinds.append(who)
    if steps != list(range(1, len(steps) + 1)):
        err(u, "so buoc khong lien tuc", steps)
    if not 3 <= len(steps) <= 9:
        err(u, "so buoc main nen 3..9:", len(steps))
    if kinds and kinds[0] != "A":
        err(u, "buoc 1 phai la cua actor")
    if not s["alt"] or not s["exc"]:
        err(u, "alt/exc rong")
    lim = 9 if u in ("UC01", "UC10", "UC12.1", "UC17", "UC19", "UC21") else 6
    if len(s["alt"]) > lim:
        err(u, "qua nhieu nhanh alt", len(s["alt"]), "toi da", lim)
    if len(s["exc"]) > 2:
        err(u, "exc toi da 2")
    cnt = collections.defaultdict(int)
    for sec in ("alt", "exc"):
        last = 0
        for b in s[sec]:
            m = re.fullmatch(r"(\d+)\.(\d+)", b.get("id", ""))
            if not m:
                err(u, "id sai", b.get("id")); continue
            st = int(m[1])
            if st not in steps:
                err(u, "id khong ung buoc main", b["id"])
            if st < last:
                err(u, sec, "nhanh chua sap theo buoc", b["id"])
            last = st
            cnt[st] += 1
            if int(m[2]) != cnt[st]:
                err(u, "danh so nhanh khong lien tuc (exc noi tiep alt cung buoc)", b["id"], "mong", f"{st}.{cnt[st]}")
            if not b.get("dk", "").startswith(("Hệ thống kiểm tra", "Hệ thống", s["actor"].split(",")[0], "Người dùng", "Khách", "Nhân viên", "Quản trị viên")):
                err(u, "dk phai co chu the:", b.get("dk"))
            if len(b.get("xl", [])) < 2:
                err(u, b["id"], "can it nhat 2 dong xu ly")
            else:
                z = b["xl"][-1]
                if not re.search(r"quay lại bước \d+|[Kk]ết thúc use case|tiếp tục bước \d+", z):
                    err(u, b["id"], "dong cuoi phai 'quay lại bước N' / 'tiếp tục bước N' / 'kết thúc use case':", z)
                for x in re.findall(r"bước (\d+)", " ".join(b["xl"])):
                    if int(x) not in steps:
                        err(u, b["id"], "tham chieu buoc khong ton tai", x)
            if not b.get("data"):
                err(u, b["id"], "thieu data kiem thu")
            if b.get("data") and b["data"].strip(".") == b.get("dk", "").strip("."):
                err(u, b["id"], "data khong duoc lap lai dk")
    txt = json.dumps({k: v for k, v in s.items() if k != "seq"}, ensure_ascii=False)
    for m in BAD.finditer(txt):
        err(u, "tu cam:", txt[max(0, m.start() - 40):m.end() + 30])
    if '\\"' in txt:
        err(u, "dung ngoac kep cong “ ” thay cho \"")
    for m in re.findall(r"“([^”]+)”", txt):
        segs = [re.sub(r"\s+", " ", x).strip(" .,:…!") for x in re.split(r"\{[^}]*\}|…|\.\.\.", unicodedata.normalize("NFC", m))]
        for x in segs:
            if len(x) > 3 and x.lower() not in T:
                err(u, "trich khong co trong code:", m)
                break
    # sequence
    seq = s.get("seq", {})
    need = sum(k == "A" and i + 1 < len(kinds) and kinds[i + 1] == "S" for i, k in enumerate(kinds))
    if len(seq.get("req", [])) != need:
        err(u, "seq.req can", need, "co", len(seq.get("req", [])))
    if len(seq.get("sys", [])) != kinds.count("S"):
        err(u, "seq.sys can", kinds.count("S"), "co", len(seq.get("sys", [])))
    for o in seq.get("req", []):
        if not re.fullmatch(r"[a-z]\w*\([\w,]*\)", o):
            err(u, "req sai dang", o)
    for o in seq.get("sys", []):
        if not re.fullmatch(r"[CV] [a-z]\w*\([\w,]*\)", o):
            err(u, "sys sai dang", o)
    mu = seq.get("mut")
    if mu is not None and (mu not in steps or kinds[mu - 1] != "S"):
        err(u, "seq.mut phai la buoc cua he thong hoac null", mu)
print("SO LOI:", n, "| so dac ta:", len(specs), "| nhanh:", sum(len(s["alt"]) + len(s["exc"]) for s in specs))
