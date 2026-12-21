"""Confirm text outside the requested management sections survived the merge."""
import json
import re
from collections import Counter

from docx import Document
from docx.oxml.ns import qn
from docx.text.paragraph import Paragraph

import update_report as h
from build_split_report import heading_level
from management_children import GROUPS
from merge_latest_report import SNAPSHOT
from split_diagrams import ROOT


def outside(doc):
    result=[]; skipped=None
    patterns=[re.compile(re.escape(prefix)+r'(\d+)\s') for prefix in ['3.2.','4.1.','4.4.','6.4.3.']]
    for el in doc.element.body:
        level=heading_level(el)
        if level<99:
            if skipped and level<=skipped: skipped=None
            label=Paragraph(el,doc._body).text
            if any((m:=pattern.match(label)) and int(m[1]) in GROUPS for pattern in patterns): skipped=level
        if skipped: continue
        # This catalog is intentionally updated with explicit child identifiers.
        if el.tag==qn('w:tbl') and 'UC01' in ''.join(el.itertext())[:1500]: continue
        for p in el.iter(qn('w:p')):
            para=Paragraph(p,doc._body); text=para.text.strip()
            if not text or para.style.name.lower().startswith('toc'): continue
            if text.startswith(('Mỗi đặc tả sử dụng mã UC01 đến UC46','Trong 46 use case cấp trên,','Chương 3 đã xác định bốn tác nhân','Bộ testcase sau đây được thiết kế theo đặc tả','Bộ testcase được thiết kế theo 84')): continue
            text=re.sub(r'(Hình|Bảng)\s+\d+\.\d+',r'\1 #',text)
            result.append(text)
    return Counter(result)


if __name__=='__main__':
    source=outside(Document(SNAPSHOT)); revised=outside(Document(h.STAGED))
    missing=source-revised
    result={'checked_original_paragraphs':sum(source.values()),'missing':dict(missing)}
    (ROOT/'preservation.json').write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps(result,ensure_ascii=False),flush=True)
    assert not missing,dict(missing)
