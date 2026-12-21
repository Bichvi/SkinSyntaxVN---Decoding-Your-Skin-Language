"""Tu out/chunk*.json sinh: specs_act.json (cho gen_activity), activity PNG/SVG, sequence SVG/PNG."""
import copy, glob, json, os, re, subprocess, sys, collections
from concurrent.futures import ThreadPoolExecutor
sys.stdout.reconfigure(encoding="utf-8")
S = os.path.dirname(os.path.abspath(__file__))
K = r"C:\xampp\htdocs\CNM\SkinSyntaxVN---Decoding-Your-Skin-Language\report\khoa-luan"
specs = json.load(open(S + "/out8/all.json", encoding="utf-8"))
print(len(specs), "dac ta")


def cond_of(dk):
    c = re.sub(r"^Hệ thống (kiểm tra|phát hiện) (thấy )?", "", dk).rstrip(". ")
    c = re.sub(r"^Hệ thống ", "", c)
    return c[:1].upper() + c[1:]


def tail(xl):
    z = xl[-1]
    m = re.search(r"(quay lại|tiếp tục) bước (\d+)", z)
    if m:
        return ("Quay lại bước " if m[1] == "quay lại" else "Tiếp tục bước ") + m[2] + "."
    return "Kết thúc use case."


def to_lines(bs, merge, TH=3, s_code=""):
    groups = collections.OrderedDict()
    for b in bs:
        groups.setdefault((b["id"].split(".")[0], tail(b["xl"]), b["dk"].startswith("Hệ thống")), []).append(b)
    out = []
    for (st, t, sysl), g in groups.items():
        if merge and sysl and len(g) >= TH:
            if len(g) == 2:
                c2 = cond_of(g[1]["dk"])
                out.append((int(st), f"{st}.1. {cond_of(g[0]['dk'])} hoặc {c2[:1].lower() + c2[1:]}. Hệ thống hiển thị lỗi tương ứng. {t}"))
                continue
            out.append((int(st), f"{st}.1. Thông tin không hợp lệ ({len(g)} trường hợp). Hệ thống hiển thị lỗi tương ứng từng trường hợp. {t}"))
        else:
            for b in g:
                act = b["xl"][0]
                if s_code == "UC25" and b["id"] == "3.1":
                    act = "Hệ thống hiển thị thẻ đơn nháp, gửi mã OTP và tạo đơn khi mã đúng."
                if s_code == "UC17" and b["id"] == "5.1":
                    act = "Hệ thống kiểm tra như bước 6, tạo đơn chờ chuyển khoản và hiển thị mã QR."
                if not re.search(r"báo|hiển thị|nhắc", act) or "không hiển thị" in act:
                    act = act.replace("“", "").replace("”", "")
                if len(act) > 120 and "“" not in act:
                    act = re.split(r"[,;] ", act)[0].rstrip(".") + "."
                out.append((int(st), f"{st}.1. {cond_of(b['dk'])}. {act} {t}"))
    out.sort(key=lambda v: v[0])
    return [x for _, x in out]


old = {s["code"]: s for s in json.load(open(r"C:\Users\GIGABYTE\AppData\Local\Temp\claude\c7c23b4401594f00\4e24e78e-d536-44e5-b2aa-222e9b4fe7ef\scratchpad\spec\specs_act.json", encoding="utf-8"))}
DROP = {("UC17", "4.3"), ("UC17", "6.1"), ("UC13", "2.2"), ("UC13", "10.1"), ("UC13", "8.1"), ("UC14", "3.1")}
TIGHT = {"UC01", "UC10", "UC13", "UC14", "UC17", "UC19", "UC21"}


def act_txt(c):
    """Cau trong o activity: giu so buoc va cau dau khi van ban dai."""
    m = re.match(r"(\d+\. )(.*)$", c)
    if not m or len(c) <= 110:
        return c
    t = re.sub(r"\s*\([^()]*\)", "", m[2])
    if len(t) > 110:
        p = re.split(r"(?<=[.”])\s+(?=[A-ZĐÂÊÔƯ“])", t)
        t = p[0]
        for q in p[1:]:
            if t.count("“") == t.count("”"):
                break
            t += " " + q
    if len(t) > 130 and "; " in t:
        t = t.split("; ")[0] + "."
    if len(t) > 150 and "“" not in t[100:]:
        t = t[:140].rsplit(", ", 1)[0].rstrip(".,") + "."
    return m[1] + t


act = []
for s in specs:
    o = old[s["code"]]
    act.append(dict(code=s["code"], name=o["name"], table=o["table"], actor=re.split(r"[;(]", s["actor"])[0].strip(), main=[[act_txt(c) for c in r] for r in s["main"]],
                    alt=to_lines([b for b in s["alt"] if (s["code"], b["id"]) not in DROP], True, 2 if s["code"] in TIGHT else 3, s["code"]), exc=to_lines(s["exc"], False)))
json.dump(act, open(S + "/specs_act_v8.json", "w", encoding="utf-8"), ensure_ascii=False, indent=1)
os.makedirs(S + "/act8", exist_ok=True)
if "noact" not in sys.argv:
    r = subprocess.run([sys.executable, "gen_activity8.py", S + "/specs_act_v8.json", S + "/act8"], cwd=K + r"\_build", capture_output=True, text=True, encoding="utf-8", env={**os.environ, "PYTHONIOENCODING": "utf-8"})
    print(r.stdout[-900:], r.stderr[-1500:])

# ---------- tach so do gop qua cao ----------
from PIL import Image
for f in sorted(glob.glob(S + "/act8/UC*.png")):
    u = os.path.basename(f)[:-4]
    kids = [a for a in act if a["code"].startswith(u + ".")]
    im = Image.open(f)
    if im.height / im.width < 2.05 or len(kids) < 3:
        continue
    h = (len(kids) + 1) // 2
    for part, sub in (("a", kids[:h]), ("b", kids[h:])):
        js = f"{S}/act8/{u}_{part}.json"
        if len(sub) == 1:
            sub = [dict(sub[0], code=u)]
        json.dump(sub, open(js, "w", encoding="utf-8"), ensure_ascii=False)
        tmp = S + "/act8/tmp"
        subprocess.run([sys.executable, "gen_activity8.py", js, tmp], cwd=K + r"\_build", capture_output=True)
        for e in ("png", "svg"):
            os.replace(f"{tmp}/{u}.{e}", f"{S}/act8/{u}_{part}.{e}")
        os.remove(js)
    print("tach", u, len(kids))
# ---------- sequence + wireframe UC01 ----------
sys.path.insert(0, K + r"\chuan-hoa\_build")
import split_diagrams as sd
import diagrams
import inspect
src = inspect.getsource(diagrams.sequence)
C1 = "            if target=='C':\n                msgs.append((2,2,f'{i}. '+operation,False))\n"
T1 = "            target,operation=next(system_ops)\n            sub=1\n"
src = src.replace(C1, "")
assert T1 in src
src = src.replace(T1, T1 + C1)
V1 = "            if target=='V':\n                msgs.append((2,1,f'{i}. '+operation,False))\n"
assert V1 in src
src = src.replace(V1, "            if target=='V':\n                ns=sum(1 for q in msgs if str(q[2]).startswith(f'{i}.') and str(q[2])[len(str(i))+1].isdigit())\n                msgs.append((2,1,(f'{i}.{ns+1}: ' if ns else f'{i}. ')+operation,False))\n")
for x, y in (("if not queried:", "if not queried and not (target=='V' and s['query'].startswith('kiemTra')):"), ("max(1050,250+len(msgs)*gap)", "max(700,235+len(msgs)*gap)"), ("xx,h-100,", "xx,h-35,"), ("h-43,", "h+400,")):
    assert src.count(x) == 1, x
    src = src.replace(x, y)
exec(src, diagrams.__dict__)
base = {s["code"]: s for s in sd.ATOMIC}
os.makedirs(S + "/seq8", exist_ok=True)
for s in specs:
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
    sc = diagrams.sequence(b)
    sc.items = [i for i in sc.items if not (i["kind"] == "text" and str(i.get("text", "")).startswith("Luồng chính UC"))]
    sc.svg(__import__("pathlib").Path(f"{S}/seq8/{s['code']}_sequence.svg"))
    if s["code"] == "UC01":
        b["ui"] = ("form", ["Email", "Mật khẩu", "Xác nhận mật khẩu", "Họ tên", "Mã captcha", "Mã OTP (6 chữ số)"], ["Gửi mã OTP", "Đăng ký"])
        diagrams.wireframe(b).svg(__import__("pathlib").Path(f"{S}/seq8/UC01_ui.svg"))
ch = next(p for p in (r"C:\Program Files\Google\Chrome\Application\chrome.exe", r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe") if os.path.exists(p))


def shot(f):
    t = open(f, encoding="utf-8").read()
    w, h = re.search(r'width="([\d.]+)" height="([\d.]+)"', t).groups()
    html = f[:-4] + ".html"
    open(html, "w", encoding="utf-8").write('<meta charset="utf-8"><style>body{margin:0}svg{display:block}</style>' + t)
    prof = S + "/prof/" + os.path.basename(f)[:-4]
    subprocess.run([ch, "--headless", "--disable-gpu", "--hide-scrollbars", "--force-device-scale-factor=1.5", f"--user-data-dir={prof}",
                    f"--window-size={int(float(w))},{int(float(h))}", "--screenshot=" + f[:-4] + ".png", "file:///" + html.replace("\\", "/")], capture_output=True, timeout=120)
    os.remove(html)


if "noshot" not in sys.argv:
    fs = glob.glob(S + "/seq8/*.svg")
    for f in fs:
        p = f[:-4] + ".png"
        if os.path.exists(p):
            os.remove(p)
    with ThreadPoolExecutor(4) as ex:
        list(ex.map(shot, fs))
    print("png", len(glob.glob(S + "/seq8/*.png")), "/", len(fs))
