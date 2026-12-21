"""Structural and graphical verification for the separated management cases."""
import hashlib
import json
import re
import shutil
import sys
from pathlib import Path
from zipfile import ZipFile

from docx import Document
from PIL import ImageFont
from pypdf import PdfReader

import update_report as h
from build_split_report import validate, BACKUP
from management_children import GROUPS, CHILDREN, ATOMIC
from split_diagrams import ROOT, ASSETS, child_wireframe
from diagrams import sequence
from sequence_methods import operations

FINAL=h.OUT/'KLTN_BaoCao_8Chuong_kiem_tra_Word.docx'


def digest(path): return hashlib.sha256(path.read_bytes()).hexdigest()


def content(path):
    result=validate(Document(path))
    errors=[]; fonts={}
    for s in CHILDREN:
        operations(s)
        for scene in (child_wireframe(s),sequence(s)):
            for item in scene.items:
                if item['kind']!='text': continue
                key=item['size'],item['bold']
                if key not in fonts:
                    fonts[key]=ImageFont.truetype('C:/Windows/Fonts/arialbd.ttf' if key[1] else 'C:/Windows/Fonts/arial.ttf',int(key[0]*10))
                w=fonts[key].getlength(item['text'])/10
                left=item['x']-w/2 if item['center'] else item['x']
                if left<0 or left+w>scene.width or item['y']>scene.height:
                    errors.append((s['code'],scene.name,item['text']))
    assert not errors,errors
    with ZipFile(path) as archive:
        assert archive.testzip() is None
        media={hashlib.sha256(archive.read(n)).hexdigest() for n in archive.namelist() if n.startswith('word/media/')}
    expected=[ASSETS/f'{s["code"]}_{kind}.png' for s in CHILDREN for kind in ['ui','sequence']]
    expected += [h.ASSETS/f'{s["code"]}_{kind}.png' for s in ATOMIC if s['n'] not in GROUPS for kind in ['ui','sequence']]
    included=sum(digest(p) in media for p in expected)
    assert included==168,(included,168)
    result.update(current_images_in_docx=included,diagram_text_overflows=0)
    return result


def pdf():
    m=json.loads((h.OUT/'_qa/render_manifest.json').read_text(encoding='utf-8-sig'))
    reader=PdfReader(m['pdf'])
    codes={s['code'] for s in ATOMIC}
    starts={k:{} for k in ['spec','sequence','ui','testcase']}
    definitions={'spec':r'3\.2\.\d+(?:\.\d+)?\s+(UC\d+(?:\.\d+)?)\s',
                 'sequence':r'4\.1\.\d+(?:\.\d+)?\s+(UC\d+(?:\.\d+)?)\s',
                 'ui':r'4\.4\.\d+(?:\.\d+)?\s+(UC\d+(?:\.\d+)?)\s',
                 'testcase':r'6\.4\.3\.\d+(?:\.\d+)?\s+Testcase\s+(UC\d+(?:\.\d+)?)\s'}
    texts=[]
    for i,page in enumerate(reader.pages,1):
        txt=page.extract_text() or ''; texts.append(txt)
        for section,pattern in definitions.items():
            marker={'spec':'Tên use case:','sequence':'Sơ đồ tuần tự UC','ui':'Kịch bản sử dụng','testcase':'Người thiết kế test case:'}[section]
            if marker not in txt: continue
            for match in re.finditer(pattern,txt):
                code=match[1]
                if code in codes: starts[section][code]=i
    for section,pages in starts.items(): assert set(pages)==codes,(section,sorted(codes-set(pages)))
    assert not any(t in '\n'.join(texts) for t in ['Error! Bookmark not defined.','Error! Reference source not found.'])
    result={'pdf':m['pdf'],'page_count':len(reader.pages),'starts':starts}
    (ROOT/'pagination.json').write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps({'pages':len(reader.pages),'sections':{k:len(v) for k,v in starts.items()}},ensure_ascii=False))
    return result


def main():
    if '--pdf' in sys.argv:
        pdf(); return
    path=FINAL if '--final' in sys.argv or '--apply' in sys.argv else h.STAGED
    result=content(path)
    if '--apply' in sys.argv:
        previous_path=ROOT/'final_validation.json'
        previous=json.loads(previous_path.read_text(encoding='utf-8')) if previous_path.exists() else {}
        assert digest(h.TARGET) in {digest(BACKUP),previous.get('final_sha256')},'Concurrent edit detected; refusing to overwrite.'
        shutil.copy2(FINAL,h.TARGET)
        assert digest(h.TARGET)==digest(FINAL)
        result.update(updated_target=str(h.TARGET),final_sha256=digest(h.TARGET),backup=str(BACKUP))
        previous_path.write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps(result,ensure_ascii=False),flush=True)


if __name__=='__main__': main()
