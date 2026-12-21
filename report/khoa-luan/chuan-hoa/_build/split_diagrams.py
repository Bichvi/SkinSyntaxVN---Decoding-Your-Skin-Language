"""Use the approved blue BCE symbols for each atomic child operation."""
import xml.etree.ElementTree as ET
from pathlib import Path

from diagrams import Scene, wireframe, sequence, BLUE
from management_children import ATOMIC, CHILDREN

ROOT=Path(__file__).resolve().parents[1]/'phan-ra'
ASSETS=ROOT/'assets'


def child_wireframe(spec):
    if spec['ui'][0]!='confirm':
        scene=wireframe(spec)
        if spec.get('edit'):
            for i,label in enumerate(spec['ui'][1]):
                if 'mật khẩu' in label.lower():
                    continue
                sample='Thông tin hiện có'
                if 'mã' in label.lower(): sample='Mã mục đang sửa'
                elif 'giá' in label.lower(): sample='150.000'
                elif 'email' in label.lower(): sample='khachhang.test@example.com'
                elif 'tên sản phẩm' in label.lower(): sample='Sản phẩm thử nghiệm A'
                elif 'thời gian' in label.lower() or 'ngày' in label.lower(): sample='29/11/2026 09:00'
                scene.text(65,132+i*67+30,sample,14,color='#555555',width=58)
        return scene
    scene=Scene(1000,730,spec['code']+'-Giao-dien')
    scene.rect(20,20,960,690)
    scene.rect(20,20,960,55)
    scene.text(500,55,spec['name'],22,'#c62828',True,True,65)
    scene.text(50,112,'Thông tin mục đang chọn',18,bold=True)
    for i,label in enumerate(spec['ui'][1][:4]):
        yy=145+i*43
        scene.text(55,yy,label+':',16,bold=True,width=30)
        scene.text(350,yy,'Thông tin thử nghiệm',16,width=45)
    scene.rect(90,340,820,250)
    scene.rect(90,340,820,45,fill='#eeeeee')
    scene.text(500,369,'Xác nhận thao tác',19,bold=True,center=True)
    scene.text(500,430,'Bạn có chắc muốn '+spec['name'][0].lower()+spec['name'][1:]+'?',18,center=True,width=68)
    if spec['code']=='UC29.3':
        scene.text(500,480,'Sản phẩm sẽ được chuyển sang trạng thái không hoạt động.',15,center=True,width=84)
    scene.button(300,525,'Xác nhận',175)
    scene.button(525,525,'Hủy',175)
    scene.text(500,660,'Kết quả xử lý được thông báo sau khi xác nhận.',15,center=True)
    return scene


def generate():
    ASSETS.mkdir(parents=True,exist_ok=True)
    mx=ET.Element('mxfile',host='app.diagrams.net',type='device')
    child_ids={s['code'] for s in CHILDREN}
    for spec in ATOMIC:
        ui=child_wireframe(spec) if spec['code'] in child_ids else wireframe(spec)
        seq=sequence(spec)
        for kind,scene in [('ui',ui),('sequence',seq)]:
            scene.drawio(mx)
            if spec['code'] in child_ids:
                scene.svg(ASSETS/f'{spec["code"]}_{kind}.svg')
    ET.indent(mx)
    ET.ElementTree(mx).write(ROOT/'SkinSyntaxVN_UseCaseCon.drawio',encoding='utf-8',xml_declaration=True)
    print(f'Generated {len(CHILDREN)} child wireframes and sequence diagrams',flush=True)


if __name__=='__main__':
    generate()
