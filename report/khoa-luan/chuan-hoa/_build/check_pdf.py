"""Check physical text/image bounds on every page of the final Word render."""
import json
from pathlib import Path
import pdfplumber

QA=Path(__file__).resolve().parents[1]/'_qa'
manifest=json.loads((QA/'render_manifest.json').read_text(encoding='utf-8-sig'))
pagination=json.loads((QA/'pagination.json').read_text(encoding='utf-8'))
new_pages={item['page'] for group in pagination['starts'].values() for item in group}
errors=[]
counts={'pages':0,'characters':0,'images':0}
with pdfplumber.open(manifest['pdf']) as pdf:
    for n,page in enumerate(pdf.pages,1):
        counts['pages']+=1
        for char in page.chars:
            counts['characters']+=1
            if char['x0']<-.5 or char['x1']>page.width+.5 or char['top']<-.5 or char['bottom']>page.height+.5:
                errors.append({'page':n,'kind':'character outside page','new':n in new_pages})
            if char['text']=='\ufffd':
                errors.append({'page':n,'kind':'replacement glyph','new':n in new_pages})
        for image in page.images:
            counts['images']+=1
            if image['x0']<-.5 or image['x1']>page.width+.5 or image['top']<-.5 or image['bottom']>page.height+.5:
                errors.append({'page':n,'kind':'image outside page','new':n in new_pages})
        page.close()
summary={**counts,'bounds_errors':len(errors),'changed_page_errors':sum(e['new'] for e in errors),'errors':errors}
(QA/'pdf_checks.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps({k:v for k,v in summary.items() if k!='errors'},ensure_ascii=False),flush=True)
assert not any(e['new'] for e in errors),errors
