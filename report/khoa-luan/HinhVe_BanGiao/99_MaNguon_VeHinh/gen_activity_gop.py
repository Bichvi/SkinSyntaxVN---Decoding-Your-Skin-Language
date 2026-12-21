# -*- coding: utf-8 -*-
"""Vẽ lại các sơ đồ activity trong báo cáo đang bị tách phan1/phan2 thành MỘT sơ đồ liền khối, bố cục gọn hơn.

Cùng đặc tả (specs_act.json) và cùng bộ dựng của gen_activity.py, chỉ khác:
  không cắt phần (không có connector A/B), ô bước chính rộng hơn để ít dòng chữ, khoảng cách hàng hẹp hơn.
Không ghi đè ảnh gốc: đầu ra nằm ở 03_SoDo_Activity_UseCase/GopLienKhoi/<tên gốc bỏ _phanN>.png/.svg

Chạy: python gen_activity_gop.py
"""
import glob
import json
import os
import re
import sys

sys.stdout.reconfigure(encoding="utf-8")
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import gen_activity as ga  # noqa: E402
import gen_activity_con as gc  # noqa: E402

SRC = os.path.join(HERE, "..", "03_SoDo_Activity_UseCase")
OUT = os.path.join(SRC, "GopLienKhoi")

# bố cục gọn: ô chính 3.5 (thay 3.2) chứa 25 ký tự/dòng, dời vào trong làn 0.1 để không lấn vạch làn
ga.MAIN_DX, ga.MAIN_W, ga.WM = -1.7, 3.5, 25
ga.GAP, ga.GAP_DEC = 0.18, 0.26
ga.greedy_cuts = lambda C, total: []          # không tách phần


def split_stems():
    """mã UC trong báo cáo (UC12.3) -> tên file gốc bỏ _phanN, chỉ với các sơ đồ đang bị tách."""
    stems = {}
    for f in glob.glob(os.path.join(SRC, "*_phan1.svg")):
        stem = os.path.basename(f)[:-len("_phan1.svg")]
        m = re.search(r"_activity_(UC\d+(?:_\d+)?)_", stem)
        stems[m.group(1).replace("_", ".")] = stem
    return stems


def main():
    os.makedirs(OUT, exist_ok=True)
    stems = split_stems()
    only = set(sys.argv[1:])
    for sp in json.load(open(os.path.join(HERE, "specs_act.json"), encoding="utf-8")):
        rc = gc.report_code(sp["code"])
        if rc not in stems or (only and rc not in only):
            continue
        C = ga.build_simple(sp)
        st = ga.render(C, os.path.join(OUT, stems[rc]), 1)
        v = ga.verify(C, rc, len(sp["alt"]) + len(sp["exc"]))
        print(rc, stems[rc], "cao/rong", st["parts"][0][3], "nhanh", v["spec_br"], v["drawn_br"],
              "sai_dich", v["bad_target"], "chong_net", len(st["overlaps"]), "canh_bao", len(st["warnings"]))


if __name__ == "__main__":
    main()
