"""Replace management groups with child specifications in the CURRENT report.

All unrelated paragraphs, tables and pictures are retained. Parent identifiers
are grouping headings only; each child receives its own specification, sequence,
wireframe, scenario and testcase suite. Captions/references are renumbered once.
"""
import hashlib
import json
import re
import shutil
from collections import defaultdict
from pathlib import Path

from docx import Document
from docx.shared import Cm, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.text.paragraph import Paragraph
from PIL import Image

import update_report as h
from opening_context import first_action
from management_children import BASE, GROUPS, CHILDREN, ATOMIC
from split_diagrams import ROOT, ASSETS

BACKUP=ROOT/'KLTN_BaoCao_8Chuong_truoc_phan_ra.docx'
STAGED=h.STAGED
TARGET=h.TARGET
LEVELS={f'Heading{i}':i for i in range(1,10)}


def heading(doc,text,level,page=True):
    p=h.heading(doc,text,level=level,page=page)
    p.paragraph_format.keep_with_next=True
    return p


def band(table,text):
    r=h.row(table,[text],True,'D9D9D9',True)
    for p in r.cells[0].paragraphs:
        p.paragraph_format.keep_with_next=True
    return r


def metadata(table,label,value):
    r=h.row(table,[''],merge=True)
    p=r.cells[0].paragraphs[0]
    h.font(p.add_run(label+': '),11,True)
    h.font(p.add_run(value),11)


def spec_child(doc,s,first=False):
    heading(doc,f'3.2.{s["n"]}.{s["sub"]}  {s["code"]} {s["name"]}',4,page=not first)
    h.caption(doc,f'Bảng NEW-SPEC-{s["code"]} Đặc tả use case {s["code"]} {s["name"]}','table')
    t=h.table(doc,[7.5,8])
    for label,value in [('Tên use case',s['name']),('Mô tả sơ lược',s['description']),('Actor chính',s['actor']),('Actor phụ','Không'),('Tiền điều kiện (Pre-condition)',s['pre']),('Hậu điều kiện (Post-condition)',s['post'])]:
        metadata(t,label,value)
    band(t,'Luồng sự kiện chính (main flow)')
    h.row(t,[f'Actor ({s["actor"]})','Hệ thống'],True)
    i=0
    while i<len(s['flow']):
        who,text=s['flow'][i]
        if i==0: text=first_action(s,text)
        cells=['','']; cells[0 if who=='A' else 1]=f'{i+1}. {text}'
        if who=='A' and i+1<len(s['flow']) and s['flow'][i+1][0]=='S':
            cells[1]=f'{i+2}. {s["flow"][i+1][1]}'; i+=1
        h.row(t,cells)
        i+=1
    band(t,'Luồng sự kiện thay thế (alternate flow)')
    numbers=defaultdict(int)
    for step,condition,response,resume,data in s['alternate']:
        numbers[step]+=1
        ending=f'Quay lại bước {resume}.' if resume else 'Kết thúc thao tác; không ghi nhận thay đổi mới.'
        text=f'{step}.{numbers[step]}. {condition}\n   1. {response}\n   2. {ending}'
        h.row(t,[text],merge=True)
    band(t,'Luồng sự kiện ngoại lệ (exception flow)')
    step,condition,response,resume=s['failure']
    text=f'{step}.{numbers[step]+1}. {condition}\n   1. {response}\n   2. '+(f'Quay lại bước {resume} để thử lại hoặc hủy thao tác.' if resume else 'Kết thúc nhánh xử lý lỗi.')
    h.row(t,[text],merge=True)


def sequence_child(doc,s,first=False):
    heading(doc,f'4.1.{s["n"]}.{s["sub"]}  {s["code"]} {s["name"]}',4,page=not first)
    path=ASSETS/f'{s["code"]}_sequence.png'
    with Image.open(path) as im: width,height=im.size
    w=min(15.5,(18.8 if first else 20.1)*width/height)
    p=h.paragraph(doc,'',after=3,keep=True); p.alignment=WD_ALIGN_PARAGRAPH.CENTER
    p.add_run().add_picture(str(path),width=Cm(w))
    h.caption(doc,f'Hình NEW-SEQ-{s["code"]} Sơ đồ tuần tự {s["code"]} {s["name"]}','figure')


def ui_child(doc,s,first=False):
    heading(doc,f'4.4.{s["n"]}.{s["sub"]}  {s["code"]} {s["name"]}',4,page=not first)
    p=h.paragraph(doc,'',after=4,keep=True); p.alignment=WD_ALIGN_PARAGRAPH.CENTER
    p.add_run().add_picture(str(ASSETS/f'{s["code"]}_ui.png'),width=Cm(15.5))
    h.caption(doc,f'Hình NEW-UI-{s["code"]} Giao diện {s["code"]} {s["name"]}','figure')
    h.paragraph(doc,'Kịch bản sử dụng',bold=True,keep=True)
    parts=[]
    for role,text in s['flow']:
        subject=s['actor'] if role=='A' else 'Hệ thống'
        parts.append(subject+' '+text[0].lower()+text[1:])
    h.paragraph(doc,' '.join(parts),size=12)


def testcase_child(doc,s,first=False):
    heading(doc,f'6.4.3.{s["n"]}.{s["sub"]}  Testcase {s["code"]} {s["name"]}',5,page=not first)
    for label,value in [('Test case ID','TC-'+s['code']),('Người thiết kế test case','Vũ Bích Vi'),('Ngày thiết kế test case','...... / ...... / ............'),('Người thực hiện test','Vũ Bích Vi'),('Ngày thực hiện test','...... / ...... / ............'),('Tên test case',s['name']),('Mô tả','Kiểm tra chức năng '+s['name'][0].lower()+s['name'][1:]+'. '+s['description']),('Tiền điều kiện',s['pre'])]:
        h.labeled(doc,label,value)
    h.paragraph(doc,'Các bước kiểm tra',bold=True,size=11.5,after=3,keep=True)
    step=0
    for role,text in s['flow']:
        if role=='A':
            step+=1; h.paragraph(doc,f'Bước {step}: {text}',size=11.5,after=2)
    h.caption(doc,f'Bảng NEW-TC-{s["code"]} Các tình huống kiểm tra {s["code"]}','table')
    t=h.table(doc,[3,4,3.5,5])
    r=h.row(t,['Tiền điều kiện','Mô tả','Dữ liệu Test','Kết quả mong muốn'],True,'D9D9D9',size=10.5)
    r._tr.get_or_add_trPr().append(OxmlElement('w:tblHeader'))
    h.row(t,[s['pre'],f'TC-{s["code"]}-01\nThực hiện thành công',s['data'],s['post']+' '+s['flow'][-1][1]],size=10.5)
    for i,(point,condition,response,resume,data) in enumerate(s['alternate'],2):
        expected=response+(f' Quay lại bước {resume}.' if resume else '')
        h.row(t,[f'Đã đến bước {point} của luồng chính.',f'TC-{s["code"]}-{i:02d}\n{condition}',data,expected],size=10.5)
    point,condition,response,resume=s['failure']; i=len(s['alternate'])+2
    h.row(t,[f'Đã đến bước {point}; có thể mô phỏng lỗi trong môi trường kiểm thử.',f'TC-{s["code"]}-{i:02d}\n{condition}',
             s['data']+'; mô phỏng mất kết nối hoặc lỗi khi xử lý.',response],size=10.5)
    h.row(t,['Hậu điều kiện: '+s['post']+' Nếu hủy hoặc bị từ chối trước khi lưu, không cập nhật đối tượng đích.'],merge=True,size=10.5)


def heading_level(el):
    if el.tag!=qn('w:p'): return 99
    val=el.find('./'+qn('w:pPr')+'/'+qn('w:pStyle'))
    return LEVELS.get(val.get(qn('w:val')) if val is not None else '',99)


def text(el):
    return ''.join(el.itertext()) if False else ''.join(t.text or '' for t in el.iter(qn('w:t')))


def replace_group(doc,prefix,parent,level,renderer,aliases):
    start=next(p for p in doc.paragraphs if p.style.name==f'Heading {level}' and re.match(re.escape(prefix)+str(parent)+r'\s',p.text))._p
    end=start.getnext()
    while end is not None and heading_level(end)>level and end.tag!=qn('w:sectPr'):
        end=end.getnext()
    removed=[]; el=start.getnext()
    while el is not end:
        nxt=el.getnext(); removed.append(el); el.getparent().remove(el); el=nxt
    for el in removed:
        if el.tag==qn('w:p'):
            p=Paragraph(el,doc._body)
            if p.style.name in ('Caption Hinh','Caption Bang'):
                match=re.match(r'(Hình|Bảng) \d+\.\d+',p.text)
                if match:
                    kind='SPEC' if prefix=='3.2.' else 'SEQ' if prefix=='4.1.' else 'UI' if prefix=='4.4.' else 'TC'
                    aliases[match[0]]=f'{match[1]} NEW-{kind}-{GROUPS[parent][0]["code"]}'
    before=set(doc.element.body)
    note=('Các use case con: '+ '; '.join(s['code']+' '+s['name'] for s in GROUPS[parent])+'.') if prefix=='3.2.' else 'Nội dung được trình bày riêng cho từng use case con của '+BASE[parent]['code']+'.'
    h.paragraph(doc,note,size=11.5,after=6,keep=True)
    for i,s in enumerate(GROUPS[parent]): renderer(doc,s,first=i==0)
    new=[el for el in doc.element.body if el not in before]
    for el in new: end.addprevious(el)


def renumber(doc,aliases):
    mapping={}; counters=defaultdict(int); chapter=0
    token=re.compile(r'^(Hình|Bảng) ((?:\d+\.\d+)|(?:NEW-[A-Z]+-UC\d+(?:\.\d+)*))(?!\d|\.\d)')
    for p in doc.paragraphs:
        if p.style.name=='Heading 1':
            m=re.match(r'CHƯƠNG\s+(\d+)',p.text)
            if m: chapter=int(m[1])
        if p.style.name not in ('Caption Hinh','Caption Bang'): continue
        m=token.match(p.text)
        if not m: continue
        counters[chapter,m[1]]+=1
        mapping[m[0]]=f'{m[1]} {chapter}.{counters[chapter,m[1]]}'
    for old,temp in aliases.items():
        if temp in mapping: mapping[old]=mapping[temp]
    pattern=re.compile('|'.join(re.escape(k)+r'(?!\d|\.\d)' for k in sorted(mapping,key=len,reverse=True)))
    for p in h.all_paragraphs(doc):
        local={m[0]:mapping[m[0]] for m in pattern.finditer(p.text)}
        if local: h.substitute(p,local)
    return {str(k):v for k,v in counters.items()}


def validate(doc):
    paragraphs=list(h.all_paragraphs(doc)); full='\n'.join(p.text for p in paragraphs)
    assert 'NEW-' not in full
    spec_tables=[t for t in doc.tables if t.rows[0].cells[0].text.startswith('Tên use case:')]
    assert len(spec_tables)==84,len(spec_tables)
    parent_names={BASE[n]['name'] for n in GROUPS}
    assert not any(t.rows[0].cells[0].text.split(':',1)[1].strip() in parent_names for t in spec_tables)
    assert full.count('Người thiết kế test case: Vũ Bích Vi')==84
    assert full.count('Người thực hiện test: Vũ Bích Vi')==84
    heads='\n'.join(p.text for p in doc.paragraphs if p.style.name.startswith('Heading'))
    for s in CHILDREN:
        assert len(re.findall(re.escape(s['code'])+r'(?![\d.])',heads))==4,(s['code'],'missing child section')
        assert all(1<=b[0]<=len(s['flow']) and (b[3] is None or 1<=b[3]<=len(s['flow'])) for b in s['alternate'])
    ids=re.findall(r'TC-UC\d+(?:\.\d+)*-\d{2}',full)
    expected=27*4+sum(2+len(s['alternate']) for s in CHILDREN)
    assert len(ids)==len(set(ids))==expected,(len(ids),len(set(ids)),expected)
    for table in spec_tables:
        first=next(r.cells[0].text for r in table.rows if r.cells[0].text.startswith('1. '))
        assert first.startswith('1. Ở '),first
        assert not re.match(r'^1\. Ở [^,]+, (khách vãng lai|khách hàng|nhân viên|quản trị viên|người dùng)\b',first)
    return {'management_groups':len(GROUPS),'children':len(CHILDREN),'specifications':len(spec_tables),'sequence_diagrams':84,'wireframes':84,'testcase_suites':84,'test_scenarios':expected}


def main():
    ROOT.mkdir(parents=True,exist_ok=True)
    if not BACKUP.exists(): shutil.copy2(TARGET,BACKUP)
    doc=Document(BACKUP); aliases={}
    for prefix,level,renderer in [('3.2.',3,spec_child),('4.1.',3,sequence_child),('4.4.',3,ui_child),('6.4.3.',4,testcase_child)]:
        for parent in sorted(GROUPS): replace_group(doc,prefix,parent,level,renderer,aliases)
        print('Replaced management groups in '+prefix,flush=True)
    # Give every child an explicit identifier in the existing use-case catalog.
    catalog=next(t for t in doc.tables if len(t.rows)==47 and t.rows[1].cells[0].text.strip()=='UC01')
    for r in catalog.rows[1:]:
        parent=int(r.cells[0].text.strip()[2:])
        if parent in GROUPS:
            h.cell_text(r.cells[3],'\n'.join(s['code']+' '+s['name'] for s in GROUPS[parent]),size=10)
    p=h.find_heading(doc,'3.2  ')._p.getnext()
    if p.tag==qn('w:p'):
        pp=Paragraph(p,doc._body); h.substitute(pp,{pp.text:'Trong 46 use case cấp trên, 19 nhóm quản lý và kiểm duyệt được phân rã thành 57 use case con. Phần đặc tả gồm 27 use case còn lại và 57 use case con, tổng cộng 84 đặc tả. Mỗi use case con có điều kiện, luồng xử lý, sơ đồ tuần tự, giao diện và testcase riêng. Mã UCxx.y chỉ use case con thứ y của nhóm UCxx.'})
    for p in h.all_paragraphs(doc):
        if p.text.startswith('Chương 3 đã xác định bốn tác nhân, bốn mươi sáu use case'):
            h.substitute(p,{p.text:'Chương 3 đã xác định bốn tác nhân và 46 use case cấp trên. Trong đó, 19 nhóm quản lý và kiểm duyệt được phân rã thành 57 use case con; phần đặc tả gồm 84 tác vụ với luồng chính, luồng thay thế và ngoại lệ riêng. Các quy tắc nghiệp vụ là ràng buộc cho thiết kế và hiện thực hệ thống.'})
        if p.text.startswith('Bộ testcase sau đây được thiết kế theo đặc tả UC01 đến UC46.'):
            h.substitute(p,{p.text:'Bộ testcase được thiết kế theo 84 đặc tả ở mục 3.2, gồm các use case độc lập và từng use case con của nhóm quản lý, kiểm duyệt. Mỗi bảng kiểm tra riêng luồng chính, dữ liệu không hợp lệ, hủy thao tác và lỗi kỹ thuật phù hợp. Ngày thực hiện và kết quả thực tế được ghi khi tổ chức kiểm thử.'})
    caption_counts=renumber(doc,aliases)
    for name in ['Heading 4','Heading 5']:
        doc.styles[name].font.name='Times New Roman'; doc.styles[name].font.size=Pt(13); doc.styles[name].font.color.rgb=RGBColor(0,0,0)
    result=validate(doc)
    result.update(source_sha256=hashlib.sha256(BACKUP.read_bytes()).hexdigest(),backup=str(BACKUP),staged=str(STAGED),caption_counts=caption_counts)
    doc.save(STAGED)
    (ROOT/'build_validation.json').write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps(result,ensure_ascii=False),flush=True)


if __name__=='__main__': main()
