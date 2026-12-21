"""Change only blue table-cell fills to the existing neutral gray."""
import hashlib
import json
import shutil
import sys
from collections import Counter
from pathlib import Path
from zipfile import ZipFile

from lxml import etree

ROOT=Path(__file__).resolve().parents[1]
TARGET=ROOT.parent/'KLTN_BaoCao_8Chuong.docx'
STAGED=ROOT/'KLTN_BaoCao_8Chuong_da_chuan_hoa.docx'
QA=ROOT/'mau-bang'
BACKUP=QA/'KLTN_BaoCao_8Chuong_truoc_doi_mau_bang.docx'
META=QA/'validation.json'
W='{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'
OLD=b'w:fill="D9E2F3"'
NEW=b'w:fill="D9D9D9"'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def verify(source,result):
    with ZipFile(source) as before,ZipFile(result) as after:
        assert before.namelist()==after.namelist()
        assert after.testzip() is None
        for name in before.namelist():
            expected=before.read(name)
            if name=='word/document.xml': expected=expected.replace(OLD,NEW)
            assert after.read(name)==expected,name
        doc=etree.fromstring(after.read('word/document.xml'))
        fills=Counter(e.get(W+'fill') for e in doc.iter(W+'shd'))
        assert 'D9E2F3' not in fills
        return {'table_count':len(list(doc.iter(W+'tbl'))),'shading_counts':dict(fills),'only_cell_fill_changed':True}


if __name__=='__main__':
    QA.mkdir(exist_ok=True)
    if '--apply' in sys.argv:
        record=json.loads(META.read_text(encoding='utf-8'))
        assert sha(TARGET)==record['source_sha256'],'Concurrent report edits detected.'
        record.update(verify(BACKUP,STAGED))
        shutil.copy2(STAGED,TARGET)
        assert sha(TARGET)==sha(STAGED)
        record.update(target=str(TARGET),final_sha256=sha(TARGET))
    else:
        assert not BACKUP.exists(),'Backup already exists; review before rebuilding.'
        shutil.copy2(TARGET,BACKUP)
        with ZipFile(BACKUP) as source,ZipFile(STAGED,'w') as result:
            doc=etree.fromstring(source.read('word/document.xml'))
            cells=[e for e in doc.iter(W+'shd') if e.get(W+'fill')=='D9E2F3']
            assert all(e.getparent().tag==W+'tcPr' for e in cells)
            count=len(cells)
            assert source.read('word/document.xml').count(OLD)==count
            for entry in source.infolist():
                data=source.read(entry.filename)
                if entry.filename=='word/document.xml': data=data.replace(OLD,NEW)
                result.writestr(entry,data)
        record=verify(BACKUP,STAGED)
        record.update(source_sha256=sha(BACKUP),changed_cells=count,backup=str(BACKUP))
    META.write_text(json.dumps(record,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps(record,ensure_ascii=False),flush=True)
