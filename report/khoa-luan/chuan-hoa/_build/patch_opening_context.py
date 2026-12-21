"""Edit the current document in place without rebuilding unrelated content."""
import hashlib
import json
import re
import shutil
from pathlib import Path

from docx import Document
from lxml import etree
from zipfile import ZipFile

from content import SPECS
from opening_context import first_action
from update_report import TARGET, STAGED, OUT, substitute

backup=OUT/'KLTN_BaoCao_8Chuong_truoc_them_cau_dan.docx'
if not backup.exists():
    shutil.copy2(TARGET,backup)
source_hash=hashlib.sha256(TARGET.read_bytes()).hexdigest()
doc=Document(TARGET)
by_name={s['name']:s for s in SPECS}
changed=[]
for table in doc.tables:
    first=table.rows[0].cells[0].text
    if not first.startswith('Tên use case:'):
        continue
    spec=by_name[first.split(':',1)[1].strip()]
    header=False
    for row in table.rows:
        if row.cells[0].text.startswith('Actor ('):
            header=True
            continue
        if not header:
            continue
        cell=row.cells[0]
        if not re.match(r'^1[.\s]',cell.text):
            continue
        old=cell.text
        action=re.sub(r'^1[.\s]+','',old).strip()
        new='1. '+first_action(spec,action)
        assert len(cell.paragraphs)==1
        substitute(cell.paragraphs[0],{old:new})
        assert cell.text==new
        changed.append(spec['code'])
        break
assert len(changed)==46,changed
document_xml=etree.tostring(doc.element,encoding='UTF-8',xml_declaration=True,standalone=True)
with ZipFile(TARGET) as source, ZipFile(STAGED,'w') as dest:
    for item in source.infolist():
        dest.writestr(item,document_xml if item.filename=='word/document.xml' else source.read(item.filename))
result={'source_sha256':source_hash,'source':str(TARGET),'backup':str(backup),'staged':str(STAGED),'changed':changed}
(OUT/'_build/opening_context_patch.json').write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps({'changed':len(changed),'UC01':first_action(SPECS[0]),'staged':str(STAGED)},ensure_ascii=False))
