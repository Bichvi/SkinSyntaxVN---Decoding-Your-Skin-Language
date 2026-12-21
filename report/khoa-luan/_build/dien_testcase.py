# -*- coding: utf-8 -*-
"""Điền kết quả từ KetQua_Testcase_V8.xlsx vào cột Trạng thái và ngày chạy của báo cáo.

Chạy: python dien_testcase.py <file_vao.docx> <KetQua.xlsx> <file_ra.docx>
Chỉ ghi những dòng đã có trạng thái trong Excel; dòng trống giữ nguyên.
"""
import datetime
import re
import sys

from docx import Document
from docx.shared import Pt
from openpyxl import load_workbook

src, xlsx, out = sys.argv[1:4]
res, days, who = {}, {}, {}
for r in load_workbook(xlsx).active.iter_rows(min_row=2, values_only=True):
    uc, code, st, day = r[0], r[1], r[6], r[8]
    if not code or not st:
        continue
    res[code] = str(st).strip()
    if day:
        if isinstance(day, (datetime.datetime, datetime.date)):
            day = day.strftime("%d/%m/%Y")
        days.setdefault(uc, set()).add(str(day).strip())
d = Document(src)
n = m = 0
for t in d.tables:
    if t.rows[0].cells[0].text != "Tiền điều kiện" or len(t.columns) != 5:
        continue
    for row in t.rows[1:]:
        k = re.match(r"TC-UC[\d.]+?-\d+", row.cells[1].text)
        if k and k[0] in res:
            p = row.cells[4].paragraphs[0]
            for r in list(p.runs):
                r._r.getparent().remove(r._r)
            p.add_run(res[k[0]]).font.size = Pt(10.5)
            n += 1
cur = None
for p in d.paragraphs:
    k = re.match(r"Test case ID: TC-(UC[\d.]+)", p.text)
    if k:
        cur = k[1].rstrip(".")
    if p.text.startswith("Ngày thực hiện test:") and cur in days:
        v = ", ".join(sorted(days[cur], key=lambda x: x.split("/")[::-1]))
        for r in p.runs:
            if "....../12/2026" in r.text:
                r.text = r.text.replace("....../12/2026", v)
                m += 1
d.save(out)
print(f"Đã điền {n} trạng thái, {m} ngày chạy.")
