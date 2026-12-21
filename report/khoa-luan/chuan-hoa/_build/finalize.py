"""Verify the final Word artifact before replacing the user-named document."""
import hashlib
import json
import re
import shutil
import sys
from pathlib import Path
from zipfile import ZipFile

from docx import Document
from PIL import ImageFont

from content import SPECS
from diagrams import sequence, wireframe
from sequence_methods import operations
from update_report import BACKUP, OUT, TARGET, all_paragraphs, validate

FINAL=OUT/'KLTN_BaoCao_8Chuong_kiem_tra_Word.docx'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def main():
    validation_path=OUT/'_build/final_validation.json'
    previous=json.loads(validation_path.read_text(encoding='utf-8')) if validation_path.exists() else {}
    doc=Document(FINAL)
    result=validate(doc)
    text='\n'.join(p.text for p in all_paragraphs(doc))
    ids=re.findall(r'TC-UC\d{2}-\d{2}',text)
    assert len(ids)==184 and len(set(ids))==184
    chapters=[p.text for p in doc.paragraphs if p.style.name=='Heading 1' and re.match(r'CHƯƠNG\s+\d',p.text)]
    assert len(chapters)==8
    bounds=[]
    font_cache={}
    for spec in SPECS:
        operations(spec)
        for scene in [sequence(spec),wireframe(spec)]:
            for item in scene.items:
                if item['kind']!='text':
                    continue
                key=(item['size'],item['bold'])
                if key not in font_cache:
                    font_cache[key]=ImageFont.truetype('C:/Windows/Fonts/arialbd.ttf' if item['bold'] else 'C:/Windows/Fonts/arial.ttf',int(item['size']*10))
                width=font_cache[key].getlength(item['text'])/10
                left=item['x']-width/2 if item['center'] else item['x']
                if left<0 or left+width>scene.width or item['y']>scene.height:
                    bounds.append((scene.name,item['text'],left,left+width))
    assert not bounds,bounds
    with ZipFile(FINAL) as archive:
        assert archive.testzip() is None
        media={hashlib.sha256(archive.read(n)).hexdigest() for n in archive.namelist() if n.startswith('word/media/')}
    images=list((OUT/'assets').glob('*.png'))
    included=[p.name for p in images if sha(p) in media]
    assert len(included)==92,('Missing current diagram in DOCX',len(included))
    result.update(unique_test_ids=len(set(ids)),chapters=len(chapters),current_diagrams_embedded=len(included),diagram_text_overflows=len(bounds))
    if '--apply' in sys.argv:
        allowed={sha(BACKUP),previous.get('final_sha256')}
        assert sha(TARGET) in allowed,'The target changed outside this workflow; refusing to overwrite concurrent edits.'
        shutil.copy2(FINAL,TARGET)
        assert sha(TARGET)==sha(FINAL)
        result['updated_target']=str(TARGET)
        result['final_sha256']=sha(TARGET)
    validation_path.write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps(result,ensure_ascii=False))


if __name__=='__main__':
    main()
