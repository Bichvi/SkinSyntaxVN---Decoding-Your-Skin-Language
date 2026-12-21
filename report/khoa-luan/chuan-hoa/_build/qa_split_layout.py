"""Check every exported page and generate page images for visual review."""
import json
import subprocess
import sys
from pathlib import Path

import pdfplumber
from PIL import Image, ImageDraw, ImageFont

from split_diagrams import ROOT

QA=ROOT/'qa'
QA.mkdir(exist_ok=True)
MANIFEST=ROOT.parent/'_qa/render_manifest.json'
PDF=Path(json.loads(MANIFEST.read_text(encoding='utf-8-sig'))['pdf'])
POPPLER=Path('C:/Program Files/WindowsApps/OpenAI.CodexPrimaryRuntime.v26-1123-915-0_26.1123.915.0_x64__3k8sg7r9htsxt/dependencies/native/poppler/Library/bin')


def scan():
    errors=[]; sparse=[]; counts={'pages':0,'characters':0,'images':0}
    with pdfplumber.open(PDF) as pdf:
        for n,page in enumerate(pdf.pages,1):
            counts['pages']+=1
            for char in page.chars:
                counts['characters']+=1
                if char['x0']<-.5 or char['x1']>page.width+.5 or char['top']<-.5 or char['bottom']>page.height+.5:
                    errors.append((n,'character outside page'))
                if char['text']=='\ufffd': errors.append((n,'replacement glyph'))
            for im in page.images:
                counts['images']+=1
                if im['x0']<-.5 or im['x1']>page.width+.5 or im['top']<-.5 or im['bottom']>page.height+.5:
                    errors.append((n,'image outside page'))
            body=[c for c in page.chars if 55<c['top']<page.height-55]
            if len(body)<90 and not page.images: sparse.append(n)
            page.close()
    result={**counts,'bounds_errors':errors,'sparse_pages':sparse}
    (QA/'bounds.json').write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps(result,ensure_ascii=False),flush=True)
    assert not errors,errors


def render():
    folder=QA/'pages'; folder.mkdir(exist_ok=True)
    subprocess.run([str(POPPLER/'pdftoppm.exe'),'-r','100','-png',str(PDF),str(folder/'page')],check=True,capture_output=True)
    print('Rendered all pages at 100 dpi',flush=True)


def sheets():
    paths=sorted((QA/'pages').glob('page-*.png'))
    font=ImageFont.truetype('C:/Windows/Fonts/arial.ttf',16)
    for start in range(0,len(paths),48):
        canvas=Image.new('RGB',(1800,2700),'#dddddd'); draw=ImageDraw.Draw(canvas)
        for j,path in enumerate(paths[start:start+48]):
            with Image.open(path) as opened:
                im=opened.copy(); im.thumbnail((217,300))
            x=5+j%8*225; y=5+j//8*450
            canvas.paste(im,(x,y+25)); draw.text((x,y),path.stem,font=font,fill='black')
        canvas.save(QA/f'sheet-{start//48+1:02d}.jpg',quality=90)
    print(f'Created {(len(paths)+47)//48} overview sheets',flush=True)


if __name__=='__main__':
    {'scan':scan,'render':render,'sheets':sheets}[sys.argv[1]]()
