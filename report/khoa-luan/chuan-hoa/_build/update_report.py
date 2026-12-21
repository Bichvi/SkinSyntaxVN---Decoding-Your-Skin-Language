"""Patch only the four requested sections in the existing Word report.

The original document is retained before any replacement. This builder runs
against that retained copy, making formatting iterations repeatable and safe.
"""
import hashlib
import json
import re
import shutil
from collections import defaultdict
from datetime import datetime
from pathlib import Path

from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

from content import SPECS
from opening_context import first_action

BASE = Path(__file__).resolve().parents[2]
OUT = Path(__file__).resolve().parents[1]
TARGET = BASE/'KLTN_BaoCao_8Chuong.docx'
BACKUP = OUT/'KLTN_BaoCao_8Chuong_truoc_chuan_hoa.docx'
STAGED = OUT/'KLTN_BaoCao_8Chuong_da_chuan_hoa.docx'
ASSETS = OUT/'assets'
WIDTH = 15.5


def font(run, size=12, bold=None):
    run.font.name='Times New Roman'
    run.font.size=Pt(size)
    run.font.color.rgb=RGBColor(0,0,0)
    if bold is not None:
        run.bold=bold
    rf=run._element.get_or_add_rPr().find(qn('w:rFonts'))
    for a in ('ascii','hAnsi','eastAsia','cs'):
        rf.set(qn('w:'+a),'Times New Roman')


def paragraph(doc, text='', style=None, size=12, bold=False, before=0, after=5, keep=False):
    p=doc.add_paragraph(style=style)
    p.paragraph_format.space_before=Pt(before)
    p.paragraph_format.space_after=Pt(after)
    p.paragraph_format.line_spacing=1.08
    p.paragraph_format.keep_with_next=keep
    p.paragraph_format.first_line_indent=Cm(0)
    p.alignment=WD_ALIGN_PARAGRAPH.LEFT
    font(p.add_run(text),size,bold)
    return p


def heading(doc, text, level=3, page=True):
    p=paragraph(doc,text,'Heading '+str(level),13,True,after=8,keep=True)
    p.paragraph_format.page_break_before=page
    return p


def labeled(doc, label, value, size=11.5):
    p=paragraph(doc,'',size=size,after=3)
    font(p.add_run(label+': '),size,True)
    font(p.add_run(value),size)
    return p


def cell_text(cell, text, bold=False, fill=None, size=11):
    cell.text=''
    cell.vertical_alignment=WD_CELL_VERTICAL_ALIGNMENT.TOP
    p=cell.paragraphs[0]
    p.paragraph_format.space_before=Pt(0)
    p.paragraph_format.space_after=Pt(0)
    p.paragraph_format.line_spacing=1.0
    p.paragraph_format.keep_with_next=False
    p.paragraph_format.widow_control=False
    p.alignment=WD_ALIGN_PARAGRAPH.LEFT
    for i,line in enumerate(text.split('\n')):
        if i:
            p.add_run().add_break()
        font(p.add_run(line),size,bold)
    if fill:
        sh=OxmlElement('w:shd'); sh.set(qn('w:fill'),fill)
        cell._tc.get_or_add_tcPr().append(sh)


def table(doc, cols):
    t=doc.add_table(rows=0,cols=len(cols))
    t.alignment=WD_TABLE_ALIGNMENT.CENTER
    t.autofit=False
    for col,width in zip(t.columns,cols):
        col.width=Cm(width)
    pr=t._tbl.tblPr
    borders=OxmlElement('w:tblBorders')
    for edge in ('top','left','bottom','right','insideH','insideV'):
        e=OxmlElement('w:'+edge)
        for k,v in [('val','single'),('sz','4'),('color','000000')]:
            e.set(qn('w:'+k),v)
        borders.append(e)
    pr.append(borders)
    margins=OxmlElement('w:tblCellMar')
    for edge,v in [('top','35'),('bottom','35'),('left','65'),('right','65')]:
        e=OxmlElement('w:'+edge); e.set(qn('w:w'),v); e.set(qn('w:type'),'dxa'); margins.append(e)
    pr.append(margins)
    return t


def row(t, values, bold=False, fill=None, merge=False, size=11):
    r=t.add_row()
    if merge:
        c=r.cells[0].merge(r.cells[-1]); cell_text(c,values[0],bold,fill,size)
    else:
        for c,text in zip(r.cells,values):
            cell_text(c,text,bold,fill,size)
    pr=r._tr.get_or_add_trPr()
    pr.append(OxmlElement('w:cantSplit'))
    return r


def branch_text(step, suffix, condition, response, resume):
    ending=f' Quay lại bước {resume}.' if resume else ' Kết thúc nhánh này.'
    return f'{step}{suffix}. {condition}. {response}{ending}'


def caption(doc, text, kind):
    p=paragraph(doc,text,'Caption Hinh' if kind=='figure' else 'Caption Bang',11.5,False,after=6,keep=kind=='table')
    p.alignment=WD_ALIGN_PARAGRAPH.CENTER
    return p


def specs_section(doc):
    paragraph(doc,'Mỗi đặc tả sử dụng mã UC01 đến UC46 tương ứng với Bảng 3.2. Tiền điều kiện xác định trạng thái có sẵn trước thao tác; luồng chính bắt đầu từ hành động tiếp theo của tác nhân. Các nhánh thay thế và ngoại lệ tham chiếu đến đúng bước phát sinh.',after=8)
    for s in SPECS:
        heading(doc,f'3.2.{s["n"]}  {s["code"]} {s["name"]}')
        caption(doc,f'Bảng NEW-SPEC-{s["code"]} Đặc tả use case {s["code"]} {s["name"]}','table')
        t=table(doc,[7.5,8])
        for label,value in [('Tên use case',s['name']),('Mô tả sơ lược',s['description']),('Actor chính',s['actor']),('Actor phụ',s['secondary']),('Tiền điều kiện (Pre-condition)',s['pre']),('Hậu điều kiện (Post-condition)',s['post'])]:
            r=row(t,[label+': '+value],merge=True)
            # Only the label is bold; the content remains ordinary report text.
            c=r.cells[0]; c.text=''
            p=c.paragraphs[0]
            p.paragraph_format.space_before=Pt(0); p.paragraph_format.space_after=Pt(0); p.paragraph_format.line_spacing=1
            font(p.add_run(label+': '),11,True); font(p.add_run(value),11)
        row(t,['Luồng sự kiện chính (main flow)'],True,'D9D9D9',True)
        r=row(t,[f'Actor ({s["actor"]})','Hệ thống'],True)
        hdr=OxmlElement('w:tblHeader'); r._tr.get_or_add_trPr().append(hdr)
        i=0
        while i<len(s['flow']):
            who,txt=s['flow'][i]
            if i==0:
                txt=first_action(s,txt)
            values=['','']; values[0 if who=='A' else 1]=f'{i+1}. {txt}'
            if who=='A' and i+1<len(s['flow']) and s['flow'][i+1][0]=='S':
                values[1]=f'{i+2}. {s["flow"][i+1][1]}'
                i+=1
            row(t,values)
            i+=1
        row(t,['Luồng sự kiện thay thế (alternate flow)'],True,'D9D9D9',True)
        step_branches=defaultdict(int)
        for step,condition,response,resume,data in s['alternate']:
            suffix=chr(97+step_branches[step])
            step_branches[step]+=1
            row(t,[branch_text(step,suffix,condition,response,resume)],merge=True)
        row(t,['Luồng sự kiện ngoại lệ (exception flow)'],True,'D9D9D9',True)
        step,condition,response,resume=s['failure']
        row(t,[branch_text(step,'.1',condition,response,resume)],merge=True)


def sequence_section(doc):
    paragraph(doc,'Các sơ đồ dùng cùng mã UC với mục 3.2. Tác nhân dùng hình người; giao diện dùng ký hiệu boundary; điều khiển dùng hình tròn có mũi tên; thực thể dùng hình tròn có gạch dưới. Các ký hiệu và thanh kích hoạt có màu xanh dương nhạt. Thông điệp nét liền là yêu cầu, nét đứt là dữ liệu trả về.',after=8)
    for s in SPECS:
        heading(doc,f'4.1.{s["n"]}  {s["code"]} {s["name"]}')
        path=ASSETS/f'{s["code"]}_sequence.png'
        from PIL import Image
        with Image.open(path) as im:
            width,height=im.size
        max_h=20.1
        physical_w=min(WIDTH,max_h*width/height)
        p=paragraph(doc,'',after=2,keep=True)
        p.alignment=WD_ALIGN_PARAGRAPH.CENTER
        p.add_run().add_picture(str(path),width=Cm(physical_w))
        caption(doc,f'Hình NEW-SEQ-{s["code"]} Sơ đồ tuần tự {s["code"]} {s["name"]}','figure')


def ui_section(doc):
    paragraph(doc,'Giao diện được phác thảo ở mức wireframe để thể hiện thông tin, vị trí điều khiển và thao tác chính của từng use case. Các bản phác thảo dùng đường viền đơn giản, nội dung tiếng Việt và dữ liệu minh họa. Hình chụp kết quả hiện thực tiếp tục được trình bày ở chương 6.',after=8)
    for s in SPECS:
        heading(doc,f'4.4.{s["n"]}  {s["code"]} {s["name"]}')
        p=paragraph(doc,'',after=5,keep=True)
        p.alignment=WD_ALIGN_PARAGRAPH.CENTER
        p.add_run().add_picture(str(ASSETS/f'{s["code"]}_ui.png'),width=Cm(WIDTH))
        caption(doc,f'Hình NEW-UI-{s["code"]} Giao diện {s["code"]} {s["name"]}','figure')
        paragraph(doc,'Kịch bản sử dụng',bold=True,after=4,keep=True)
        sentences=[]
        for who,txt in s['flow']:
            if who=='A':
                actor=s['actor'].split(',')[0]
                sentences.append(actor+' '+txt[0].lower()+txt[1:])
            else:
                sentences.append('Hệ thống '+txt[0].lower()+txt[1:])
        paragraph(doc,' '.join(sentences),size=12,after=6)


def testcase_section(doc):
    paragraph(doc,'Bộ testcase sau đây được thiết kế theo đặc tả UC01 đến UC46. Mỗi bảng gồm luồng chính, các nhánh thay thế và một tình huống lỗi kỹ thuật. Ngày thiết kế, ngày thực hiện và kết quả thực tế được ghi nhận khi tổ chức kiểm thử; các bảng này không phải biên bản xác nhận đã chạy.',after=8)
    for s in SPECS:
        heading(doc,f'6.4.3.{s["n"]}  Testcase {s["code"]} {s["name"]}',4)
        for label,value in [('Test case ID','TC-'+s['code']),('Người thiết kế test case','Vũ Bích Vi'),('Ngày thiết kế test case','...... / ...... / ............'),('Người thực hiện test','Vũ Bích Vi'),('Ngày thực hiện test','...... / ...... / ............'),('Tên test case',s['name']),('Mô tả','Kiểm tra chức năng '+s['name'][0].lower()+s['name'][1:]+'. '+s['description']),('Tiền điều kiện',s['pre'])]:
            labeled(doc,label,value)
        paragraph(doc,'Các bước kiểm tra',size=11.5,bold=True,after=3,keep=True)
        k=0
        for who,txt in s['flow']:
            if who=='A':
                k+=1
                paragraph(doc,f'Bước {k}: {txt}',size=11.5,after=2)
        caption(doc,f'Bảng NEW-TC-{s["code"]} Các tình huống kiểm tra {s["code"]}','table')
        t=table(doc,[3.0,4.0,3.5,5.0])
        r=row(t,['Tiền điều kiện','Mô tả','Dữ liệu Test','Kết quả mong muốn'],True,'D9D9D9',size=10.5)
        r._tr.get_or_add_trPr().append(OxmlElement('w:tblHeader'))
        row(t,[s['pre'],'TC-'+s['code']+'-01\nThực hiện luồng chính',s['data'],s['post']],size=10.5)
        for j,(step,condition,response,resume,data) in enumerate(s['alternate'],2):
            row(t,[f'Đã đến bước {step} của luồng chính.',f'TC-{s["code"]}-{j:02d}\n{condition}',data,response+(f' Quay lại bước {resume}.' if resume else '')],size=10.5)
        step,condition,response,resume=s['failure']
        j=len(s['alternate'])+2
        row(t,[f'Đã đến bước {step}; có thể mô phỏng lỗi trong môi trường kiểm thử.',f'TC-{s["code"]}-{j:02d}\n{condition}','Dữ liệu luồng chính; mô phỏng lỗi tại bước '+str(step)+'.',response],size=10.5)
        row(t,['Hậu điều kiện: '+s['post']+' Với nhánh bị từ chối hoặc lỗi trước khi lưu, không ghi nhận thao tác là thành công.'],merge=True,size=10.5)


def find_heading(doc, prefix):
    return next(p for p in doc.paragraphs if p.style.name.startswith('Heading') and p.text.startswith(prefix))


def replace_section(doc, start_prefix, end_prefix, builder):
    start=find_heading(doc,start_prefix)._p
    end=find_heading(doc,end_prefix)._p
    cursor=start.getnext()
    while cursor is not end:
        nxt=cursor.getnext(); cursor.getparent().remove(cursor); cursor=nxt
    body=doc.element.body
    old=set(body)
    builder(doc)
    fresh=[el for el in body if el not in old]
    for el in fresh:
        end.addprevious(el)


def all_paragraphs(doc):
    from docx.text.paragraph import Paragraph
    for element in doc.element.body.iter(qn('w:p')):
        yield Paragraph(element,doc._body)


def substitute(p, mapping):
    # Match against the original complete paragraph and then edit only the
    # affected run slices, preserving fields, hyperlinks, bookmarks and drawings.
    runs=p.runs
    text=''.join(r.text for r in runs)
    if not text:
        return
    pattern='|'.join(re.escape(k) for k in sorted(mapping,key=len,reverse=True))
    for m in reversed(list(re.finditer(pattern,text))):
        start,end=m.span(); offset=0
        positions=[]
        for r in runs:
            positions.append((r,offset,offset+len(r.text))); offset+=len(r.text)
        touched=[(r,a,b) for r,a,b in positions if a<end and b>start]
        if not touched:
            continue
        for idx,(r,a,b) in enumerate(touched):
            left=r.text[:max(0,start-a)]
            right=r.text[min(len(r.text),end-a):]
            r.text=left+(mapping[m.group()] if idx==0 else '')+right


def renumber_captions(doc):
    counts=defaultdict(int); mapping={}
    chapter=0
    for p in doc.paragraphs:
        if p.style.name=='Heading 1':
            m=re.match(r'CHƯƠNG\s+(\d+)',p.text)
            if m:
                chapter=int(m[1])
        if p.style.name not in ('Caption Hinh','Caption Bang'):
            continue
        m=re.match(r'(Hình|Bảng)\s+((?:\d+\.\d+)|(?:NEW-[A-Z]+-UC\d+))',p.text)
        if not m or not chapter:
            continue
        label=m[0]
        counts[(chapter,m[1])]+=1
        mapping[label]=f'{m[1]} {chapter}.{counts[(chapter,m[1])]}'
    # Avoid replacing 'Hình 3.1' inside 'Hình 3.10': require a boundary.
    lookup=re.compile('|'.join(re.escape(k)+r'(?!\d)' for k in sorted(mapping,key=len,reverse=True)))
    for p in all_paragraphs(doc):
        text=p.text
        local={m[0]:mapping[m[0]] for m in lookup.finditer(text)}
        if local:
            # substitute() uses longest-first matching and all numeric tokens
            # which share a prefix are provided together.
            substitute(p,local)
    return dict((f'{k[0]}-{k[1]}',v) for k,v in counts.items())


def validate(doc):
    headings=[p.text for p in doc.paragraphs if p.style.name.startswith('Heading')]
    for prefix in ['3.2.','4.1.','4.4.','6.4.3.']:
        found=[p for p in headings if re.match(re.escape(prefix)+r'\d+\s',p)]
        assert len(found)==46,(prefix,len(found))
    text='\n'.join(p.text for p in all_paragraphs(doc))
    assert 'NEW-' not in text
    assert text.count('Người thiết kế test case: Vũ Bích Vi')==46
    assert text.count('Người thực hiện test: Vũ Bích Vi')==46
    assert text.count('Luồng sự kiện chính (main flow)')==46
    assert text.count('Luồng sự kiện thay thế (alternate flow)')==46
    assert text.count('Luồng sự kiện ngoại lệ (exception flow)')==46
    assert all(s['flow'][0][0]=='A' for s in SPECS)
    assert all('đăng nhập' not in s['flow'][0][1].lower() for s in SPECS if s['n']!=10)
    return {'specifications':46,'wireframes':46,'sequences':46,'testcase_suites':46,
            'test_scenarios':sum(2+len(s['alternate']) for s in SPECS),'original_backup':str(BACKUP)}


def main():
    OUT.mkdir(parents=True,exist_ok=True)
    if not BACKUP.exists():
        shutil.copy2(TARGET,BACKUP)
    doc=Document(BACKUP)
    replace_section(doc,'3.2  ','3.3  ',specs_section)
    print('Inserted 46 specification tables',flush=True)
    replace_section(doc,'4.1  ','4.2  ',sequence_section)
    print('Inserted 46 sequence diagrams',flush=True)
    replace_section(doc,'4.4  ','4.5  ',ui_section)
    print('Inserted 46 wireframes',flush=True)
    replace_section(doc,'6.4.3  ','6.5  ',testcase_section)
    print('Inserted 46 testcase suites',flush=True)
    for p in all_paragraphs(doc):
        substitute(p,{'hai mươi bảy use case':'bốn mươi sáu use case','27 use case':'46 use case','UC01–UC27':'UC01–UC46','UC01-UC27':'UC01-UC46'})
    captions=renumber_captions(doc)
    # Newly authored headings always inherit black, with no theme color.
    for name in ['Heading 1','Heading 2','Heading 3','Heading 4']:
        doc.styles[name].font.color.rgb=RGBColor(0,0,0)
    result=validate(doc)
    result['caption_counts']=captions
    result['source_sha256']=hashlib.sha256(BACKUP.read_bytes()).hexdigest()
    doc.core_properties.modified=datetime.now()
    doc.save(STAGED)
    result['staged_docx']=str(STAGED)
    (OUT/'_build/validation.json').write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps(result,ensure_ascii=False))


if __name__=='__main__':
    main()
