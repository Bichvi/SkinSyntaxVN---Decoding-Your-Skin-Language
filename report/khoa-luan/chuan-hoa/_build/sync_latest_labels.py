"""Keep the new child conditions consistent with the latest report's UI name."""
from docx import Document
import update_report as h
from build_split_report import validate

if __name__=='__main__':
    doc=Document(h.STAGED)
    count=0
    for paragraph in h.all_paragraphs(doc):
        if 'giao diện Syna AutoStudio' in paragraph.text:
            h.substitute(paragraph,{'giao diện Syna AutoStudio':'giao diện Syna - KOC ảo'})
            count+=1
    validate(doc)
    doc.save(h.STAGED)
    print(f'Updated {count} references to the current Syna interface name',flush=True)
