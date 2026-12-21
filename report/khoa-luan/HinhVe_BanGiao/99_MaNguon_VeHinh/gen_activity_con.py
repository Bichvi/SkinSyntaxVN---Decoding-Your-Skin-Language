# -*- coding: utf-8 -*-
"""Vẽ sơ đồ activity riêng cho từng use case: use case thường (UC01...) và từng use case con của các use case "Quản lý ..." (UC12.1, UC12.2, ...).

Chạy: python gen_activity_con.py specs_act.json <thư_mục_ra>
Đầu ra: <thư_mục_ra>/UCxx.y.png (hoặc UCxx.y_phan1.png ... nếu dài), kèm _con.json liệt kê mã, tên, số phần, kết quả kiểm tra.
Mã đặc tả UC42 đến UC46 ứng với UC41 đến UC45 trong báo cáo (đặc tả không có UC41).
"""
import json
import os
import re
import sys
from collections import OrderedDict

sys.stdout.reconfigure(encoding="utf-8")
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import gen_activity as G  # noqa: E402


def report_code(code):
    m = re.match(r"UC(\d+)(.*)", code)
    n = int(m.group(1))
    return f"UC{n - 1 if n > 41 else n:02d}{m.group(2)}"


def main():
    specs = json.load(open(sys.argv[1], encoding="utf-8"))
    out = sys.argv[2]
    os.makedirs(out, exist_ok=True)
    groups = OrderedDict()
    for s in specs:
        groups.setdefault(s["code"].split(".")[0], []).append(s)
    rows = []
    for code, items in groups.items():
        for sp in items:                               # use case thường (UCxx) và use case con (UCxx.y) đều vẽ riêng
            rc = report_code(sp["code"])
            C = G.build_simple(sp)
            st = G.render(C, os.path.join(out, rc), 1)
            v = G.verify(C, rc, len(sp["alt"]) + len(sp["exc"]))
            rows.append(dict(code=rc, spec=sp["code"], name=sp["name"], parent=report_code(code), con=not (len(items) == 1 and items[0]["code"] == code), n=st["n"],
                             starts=v["starts"], ends=v["ends"], spec_br=v["spec_br"], drawn_br=v["drawn_br"],
                             bad_target=v["bad_target"], merge_bad=v["merge_bad"], overlaps=len(st["overlaps"]),
                             warn=len(st["warnings"]), ratio=max(p[3] for p in st["parts"])))
            print(rows[-1], flush=True)
    json.dump(rows, open(os.path.join(out, "_con.json"), "w", encoding="utf-8"), ensure_ascii=False, indent=1)


if __name__ == "__main__":
    main()
