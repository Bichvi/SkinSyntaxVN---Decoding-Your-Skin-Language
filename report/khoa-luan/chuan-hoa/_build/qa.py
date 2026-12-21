"""Content, pagination and diagram checks for the rendered Word document."""
import json
import re
import subprocess
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont
from pypdf import PdfReader

BASE=Path(__file__).resolve().parents[1]
QA=BASE/'_qa'
MANIFEST=QA/'render_manifest.json'
PDF=Path(json.loads(MANIFEST.read_text(encoding='utf-8-sig'))['pdf']) if MANIFEST.exists() else QA/'KLTN_BaoCao_8Chuong_da_chuan_hoa.pdf'
POPPLER=Path('C:/Program Files/WindowsApps/OpenAI.CodexPrimaryRuntime.v26-1123-915-0_26.1123.915.0_x64__3k8sg7r9htsxt/dependencies/native/poppler/Library/bin')


def analyze():
    reader=PdfReader(PDF)
    texts=[p.extract_text() or '' for p in reader.pages]
    ranges={}
    for key,pattern in [('spec',r'3\.2\.(\d+)\s+UC\d+'),('sequence',r'4\.1\.(\d+)\s+UC\d+'),('ui',r'4\.4\.(\d+)\s+UC\d+'),('testcase',r'6\.4\.3\.(\d+)\s+Testcase')]:
        pages=[]
        for i,text in enumerate(texts):
            # Ignore cached TOC entries, which lack the section's actual body.
            body=('Luồng sự kiện chính' in text if key=='spec' else 'Người thiết kế test case' in text if key=='testcase' else 'Kịch bản sử dụng' in text if key=='ui' else 'Sơ đồ tuần tự UC' in text)
            match=re.search(pattern,text)
            if match and body:
                pages.append({'uc':int(match[1]),'page':i+1})
        ranges[key]=pages
    result={'page_count':len(texts),'starts':ranges,'suspected_spills':{}}
    for key,pages in ranges.items():
        result['suspected_spills'][key]=[(a['uc'],a['page'],b['page']-a['page']) for a,b in zip(pages,pages[1:]) if b['page']-a['page']>1]
    (QA/'pagination.json').write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
    (QA/'text.txt').write_text('\n\n'.join(f'PAGE {i+1}\n{t}' for i,t in enumerate(texts)),encoding='utf-8')
    print(json.dumps({k:v for k,v in result.items() if k!='starts'},ensure_ascii=False))
    print('Detected starts:',{k:len(v) for k,v in ranges.items()})
    return result


def render_all():
    folder=QA/'pages'
    folder.mkdir(exist_ok=True)
    subprocess.run([str(POPPLER/'pdftoppm.exe'),'-scale-to','1500','-png',str(PDF),str(folder/'page')],check=True,capture_output=True)
    print('Rendered all PDF pages',flush=True)


def sheets():
    paths=sorted((QA/'pages').glob('page-*.png'))
    font=ImageFont.truetype('C:/Windows/Fonts/arial.ttf',18)
    for start in range(0,len(paths),12):
        canvas=Image.new('RGB',(1800,2070),'#dddddd')
        draw=ImageDraw.Draw(canvas)
        for j,path in enumerate(paths[start:start+12]):
            im=Image.open(path); im.thumbnail((430,630))
            x=10+(j%4)*450; y=10+(j//4)*690
            canvas.paste(im,(x,y+30))
            draw.text((x,y),path.stem,font=font,fill='black')
        canvas.save(QA/f'sheet-{start//12+1:02d}.jpg',quality=88)
    print(f'Created {(len(paths)+11)//12} review sheets',flush=True)


if __name__=='__main__':
    import sys
    mode=sys.argv[1] if len(sys.argv)>1 else 'analyze'
    {'analyze':analyze,'render':render_all,'sheets':sheets}[mode]()
