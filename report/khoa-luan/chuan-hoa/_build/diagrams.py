"""Plain editable wireframes and boundary-control-entity sequence diagrams."""
import html
import math
import re
import xml.etree.ElementTree as ET
from pathlib import Path

BLUE = '#87CEEB'
INK = '#222222'


def wrap(text, width):
    words, lines, line = str(text).split(), [], ''
    for word in words:
        if len(line) + len(word) + 1 > width and line:
            lines.append(line)
            line = word
        else:
            line = (line + ' ' + word).strip()
    if line:
        lines.append(line)
    return lines


class Scene:
    def __init__(self, width, height, name):
        self.width, self.height, self.name = width, height, name
        self.items = []

    def rect(self, x, y, w, h, fill='white', stroke=INK, sw=1.5):
        self.items.append(dict(kind='rect', x=x, y=y, w=w, h=h, fill=fill, stroke=stroke, sw=sw))

    def circle(self, x, y, r, fill=BLUE, stroke=INK):
        self.items.append(dict(kind='ellipse', x=x-r, y=y-r, w=r*2, h=r*2, fill=fill, stroke=stroke, sw=1.4))

    def line(self, x1, y1, x2, y2, color=INK, dashed=False, arrow=False, sw=1.2):
        self.items.append(dict(kind='line', x=x1, y=y1, x2=x2, y2=y2, stroke=color, dashed=dashed, arrow=arrow, sw=sw))

    def text(self, x, y, text, size=16, color=INK, bold=False, center=False, width=80):
        for i, line in enumerate(wrap(text, width)):
            self.items.append(dict(kind='text', x=x, y=y+i*(size+4), text=line, size=size, color=color, bold=bold, center=center))

    def button(self, x, y, label, w=145):
        self.rect(x, y, w, 32)
        self.text(x+w/2, y+21, label, 14, center=True, width=22)

    def svg(self, path):
        parts = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{self.width}" height="{self.height}" viewBox="0 0 {self.width} {self.height}">', '<rect width="100%" height="100%" fill="white"/>']
        for v in self.items:
            k = v['kind']
            if k == 'text':
                a = 'middle' if v['center'] else 'start'
                b = 'bold' if v['bold'] else 'normal'
                parts.append(f'<text x="{v["x"]}" y="{v["y"]}" font-family="Arial" font-size="{v["size"]}" font-weight="{b}" text-anchor="{a}" fill="{v["color"]}">{html.escape(v["text"])}</text>')
            elif k in ('rect', 'ellipse'):
                common = f'fill="{v["fill"]}" stroke="{v["stroke"]}" stroke-width="{v["sw"]}"'
                if k == 'rect':
                    parts.append(f'<rect x="{v["x"]}" y="{v["y"]}" width="{v["w"]}" height="{v["h"]}" {common}/>')
                else:
                    parts.append(f'<ellipse cx="{v["x"]+v["w"]/2}" cy="{v["y"]+v["h"]/2}" rx="{v["w"]/2}" ry="{v["h"]/2}" {common}/>')
            else:
                dash = 'stroke-dasharray="6 5"' if v['dashed'] else ''
                parts.append(f'<line x1="{v["x"]}" y1="{v["y"]}" x2="{v["x2"]}" y2="{v["y2"]}" stroke="{v["stroke"]}" stroke-width="{v["sw"]}" {dash}/>')
                if v['arrow']:
                    a = math.atan2(v['y2']-v['y'], v['x2']-v['x'])
                    pts = [(v['x2'], v['y2'])] + [(v['x2']-8*math.cos(a+d), v['y2']-8*math.sin(a+d)) for d in (-0.45, 0.45)]
                    parts.append('<polygon points="'+' '.join(f'{x},{y}' for x,y in pts)+'" fill="'+v['stroke']+'"/>')
        path.write_text('\n'.join(parts+['</svg>']), encoding='utf-8')

    def drawio(self, mxfile):
        diagram = ET.SubElement(mxfile, 'diagram', name=self.name, id=self.name)
        model = ET.SubElement(diagram, 'mxGraphModel', dx=str(self.width), dy=str(self.height), grid='1', gridSize='10', page='1', pageWidth=str(self.width), pageHeight=str(self.height))
        root = ET.SubElement(model, 'root')
        ET.SubElement(root, 'mxCell', id='0')
        ET.SubElement(root, 'mxCell', id='1', parent='0')
        for i, v in enumerate(self.items, 2):
            k = v['kind']
            cell = dict(id=str(i), parent='1')
            if k == 'line':
                cell.update(edge='1', style=f'endArrow={"block" if v["arrow"] else "none"};endFill=1;strokeColor={v["stroke"]};strokeWidth={v["sw"]};dashed={int(v["dashed"])};')
                el = ET.SubElement(root, 'mxCell', cell)
                g = ET.SubElement(el, 'mxGeometry', relative='1', attrib={'as':'geometry'})
                ET.SubElement(g, 'mxPoint', x=str(v['x']), y=str(v['y']), attrib={'as':'sourcePoint'})
                ET.SubElement(g, 'mxPoint', x=str(v['x2']), y=str(v['y2']), attrib={'as':'targetPoint'})
            elif k == 'text':
                width = max(100, len(v['text'])*v['size']*.62)
                x = v['x']-width/2 if v['center'] else v['x']
                cell.update(vertex='1', value=v['text'], style=f'text;html=0;whiteSpace=nowrap;overflow=visible;align={"center" if v["center"] else "left"};verticalAlign=middle;fontFamily=Arial;fontSize={v["size"]};fontColor={v["color"]};fontStyle={int(v["bold"])};spacing=0;')
                el=ET.SubElement(root,'mxCell',cell)
                ET.SubElement(el,'mxGeometry',x=str(x),y=str(v['y']-v['size']),width=str(width),height=str(v['size']+5),attrib={'as':'geometry'})
            else:
                cell.update(vertex='1', style=f'shape={"ellipse" if k=="ellipse" else "rectangle"};fillColor={v["fill"]};strokeColor={v["stroke"]};strokeWidth={v["sw"]};rounded=0;')
                el=ET.SubElement(root,'mxCell',cell)
                ET.SubElement(el,'mxGeometry',x=str(v['x']),y=str(v['y']),width=str(v['w']),height=str(v['h']),attrib={'as':'geometry'})


def wireframe(s):
    scene = Scene(1000, 730, s['code']+'-Giao-dien')
    scene.rect(20,20,960,690)
    scene.rect(20,20,960,55)
    scene.text(500,55,s['name'],22,'#c62828',True,True,65)
    kind, fields, buttons=s['ui']
    if kind == 'form':
        scene.text(50,110,'Thông tin',18,bold=True)
        for i,label in enumerate(fields):
            yy=132+i*67
            scene.text(55,yy,label,16)
            scene.rect(55,yy+9,570,30)
        scene.rect(665,125,280,190)
        scene.text(685,153,'Thông báo',17,bold=True)
        scene.text(685,184,'Vui lòng kiểm tra thông tin trước khi xác nhận.',15,width=29)
        scene.text(685,260,'Nội dung hợp lệ được lưu sau khi gửi.',15,width=29)
    elif kind == 'catalog':
        scene.rect(45,100,210,520)
        scene.text(60,128,'Bộ lọc / Lựa chọn',17,bold=True)
        for i,label in enumerate(fields[:5]):
            yy=162+i*82
            scene.text(60,yy,label,15,width=21)
            scene.rect(60,yy+13,175,30)
        for i in range(3):
            xx=280+i*225
            scene.rect(xx,110,205,365)
            scene.rect(xx+15,125,175,160,fill='#f5f5f5')
            scene.line(xx+15,125,xx+190,285,color='#999999')
            scene.line(xx+190,125,xx+15,285,color='#999999')
            scene.text(xx+15,315,'Sản phẩm '+str(i+1),17,bold=True)
            scene.text(xx+15,350,'Giá bán: 150.000đ',15)
            scene.text(xx+15,383,'Thông tin sản phẩm',14)
            scene.button(xx+20,418,'Xem chi tiết',165)
        scene.text(550,530,'Trang 1    2    3    Tiếp',16,center=True)
    elif kind in ('chat','live','studio'):
        if kind=='chat':
            scene.rect(45,105,230,485)
            scene.text(60,137,'Danh sách hội thoại',17,bold=True)
            for i in range(4):
                scene.rect(55,165+i*62,210,47,fill=BLUE if i==0 else 'white')
                scene.text(68,194+i*62,'Hội thoại '+str(i+1),15)
            scene.rect(295,105,650,485)
            scene.text(315,137,'Nội dung hội thoại',17,bold=True)
            scene.rect(485,175,430,65,fill='#f5f5f5')
            scene.text(503,201,'Tôi cần tư vấn về sản phẩm.',16,width=40)
            scene.rect(320,270,460,90,fill='white')
            scene.text(337,299,'Nội dung trả lời được hiển thị tại đây.',16,width=43)
            scene.rect(320,520,600,45)
            scene.text(337,548,'Nhập nội dung tin nhắn...',15,color='#666666')
        elif kind=='live':
            scene.rect(45,105,600,320,fill='#f5f5f5')
            scene.text(345,265,'Khu vực video livestream',20,center=True)
            scene.rect(665,105,280,320)
            scene.text(683,139,'Sản phẩm đang ghim',17,bold=True)
            scene.rect(685,160,240,145)
            scene.text(700,334,'Giá ưu đãi / Số lượng',15,width=24)
            scene.rect(45,445,900,142)
            scene.text(65,475,'Bình luận và tương tác',17,bold=True)
            scene.rect(65,510,855,45)
            scene.text(80,538,'Nhập bình luận...',15,color='#666666')
        else:
            scene.rect(45,105,440,485)
            scene.text(65,138,'Thiết lập chiến dịch',18,bold=True)
            for i,label in enumerate(fields[:4]):
                yy=175+i*90
                scene.text(65,yy,label,16)
                scene.rect(65,yy+12,395,42)
            scene.rect(510,105,435,290,fill='#f5f5f5')
            scene.text(727,245,'Video xem trước',20,center=True)
            scene.rect(510,415,435,175)
            scene.text(530,448,'Tiến độ và trạng thái công việc',17,bold=True,width=34)
            scene.text(530,500,'Kịch bản / Chờ duyệt / Hoàn thành',16,width=36)
    elif kind in ('table','feedback','dashboard','receipt'):
        if kind=='dashboard':
            for i,label in enumerate(fields[:4]):
                xx=45+i*230
                scene.rect(xx,110,215,100)
                scene.text(xx+15,140,label,15,width=23)
                scene.text(xx+15,184,'--',22,bold=True)
            yy=250
        else:
            scene.text(48,115,'Danh sách / Thông tin',18,bold=True)
            yy=145
        headers=fields[:4]
        for row in range(4):
            for col,label in enumerate(headers):
                xx=45+col*225
                scene.rect(xx,yy+row*45,225,45,fill='#dddddd' if row==0 else BLUE if row==1 else 'white')
                scene.text(xx+10,yy+row*45+28,label if row==0 else ('Mục '+str(row) if col==0 else 'Thông tin mẫu'),14,bold=row==0,width=24)
        if kind=='feedback':
            scene.text(48,yy+222,'Chi tiết nội dung',17,bold=True)
            scene.rect(45,yy+238,900,60)
            scene.text(60,yy+272,'Nội dung của khách hàng được hiển thị tại đây.',16)
            scene.text(48,yy+330,'Nội dung trả lời / Thao tác xử lý',17,bold=True)
            scene.rect(45,yy+345,900,75)
        elif kind=='receipt':
            scene.text(55,390,'Thông tin người nhận / Địa chỉ giao hàng',17)
            scene.text(55,440,'Tổng tiền: 300.000đ',18,bold=True)
            scene.text(55,478,'Số tiền cần thu hộ: 300.000đ',17)
        elif kind=='dashboard':
            scene.rect(45,460,900,130)
            scene.text(65,490,'Biểu đồ / Chi tiết số liệu',17,bold=True)
            scene.line(80,560,910,560)
            for i,h in enumerate([35,52,43,65,49,76]):
                scene.rect(155+i*105,560-h,45,h,fill='#dddddd')
        else:
            scene.text(50,380,'Chi tiết mục đang chọn',17,bold=True)
            for i,label in enumerate(fields[4:]):
                scene.text(55,420+i*60,label,16)
                scene.rect(300,397+i*60,620,35)
    elif kind=='routine':
        scene.button(45,105,'Buổi sáng',150)
        scene.button(210,105,'Buổi tối',150)
        for i,label in enumerate(fields[2:]):
            yy=165+i*100
            scene.rect(45,yy,900,82)
            scene.text(65,yy+30,str(i+1)+'. '+label,18,bold=True)
            scene.text(65,yy+59,'Sản phẩm gợi ý / Lựa chọn thay thế',16)
            scene.button(750,yy+25,'Đổi sản phẩm',175)
    elif kind=='detail':
        scene.rect(45,110,330,350,fill='#f5f5f5')
        scene.line(45,110,375,460,color='#999999')
        scene.line(375,110,45,460,color='#999999')
        for i,label in enumerate(fields[1:]):
            scene.text(410,140+i*65,label,18,bold=i<2)
        scene.rect(45,490,900,100)
        scene.text(65,520,'Mô tả  |  Thành phần  |  Đánh giá  |  Hỏi đáp',17,bold=True)
        scene.text(65,556,'Nội dung chi tiết sản phẩm',16)
    else:
        for i,label in enumerate(fields):
            yy=115+i*90
            scene.rect(45,yy,900,70)
            scene.text(65,yy+40,label,18,bold=i==0)
    total=sum(max(130,len(b)*9) for b in buttons)+15*(len(buttons)-1)
    xx=max(45,(1000-total)/2)
    for b in buttons:
        ww=max(130,len(b)*9)
        scene.button(xx,650,b,ww)
        xx+=ww+15
    return scene


def compact(text, limit=64):
    text=text.rstrip('.')
    return text if len(text)<=limit else text[:limit-3].rsplit(' ',1)[0]+'...'


def sequence(s):
    # All four roles use the symbols in the reference: stick actor, boundary,
    # circular control with arrow, and underlined entity, with blue fill.
    from sequence_methods import operations
    request_ops,system_ops=operations(s)
    msgs=[]
    queried=saved=False
    flow=s['flow']
    for i,(role,txt) in enumerate(flow,1):
        if role=='A':
            msgs.append((0,1,f'{i}. '+compact(txt,56),False))
            if i<len(flow) and flow[i][0]=='S':
                msgs.append((1,2,f'{i}.1: '+next(request_ops),False))
        else:
            target,operation=next(system_ops)
            sub=1
            if not queried:
                msgs.append((2,3,f'{i}.1: '+s['query'],False))
                msgs.append((3,2,f'{i}.2: traVeDuLieu(duLieu)',True))
                queried=True
                sub=3
            write=bool(re.search(r'\b(lưu|tạo tài khoản|tạo đơn|tạo công việc|cập nhật trạng thái|hủy đơn|thêm sản phẩm|cộng xu|ghi nhận đã xem|cập nhật giỏ|tiếp nhận yêu cầu và hủy|tạo phiên)\b',txt,re.I))
            if 'mutation_step' in s:
                write=i==s['mutation_step']
            if target=='C':
                msgs.append((2,2,f'{i}. '+operation,False))
            if s['save'] and write and not saved:
                msgs.append((2,3,f'{i}.{sub}: '+s['save'],False))
                msgs.append((3,2,f'{i}.{sub+1}: traVeKetQua(ketQua)',True))
                saved=True
            if target=='V':
                msgs.append((2,1,f'{i}. '+operation,False))
    # A design-level write is shown only if the actual main flow contains it.
    gap=55
    h=max(1050,250+len(msgs)*gap)
    sc=Scene(1000,h,s['code']+'-Sequence')
    x=[95,340,625,895]
    label_actor={'Khách vãng lai':'Khách vãng lai','Khách hàng':'Khách hàng','Nhân viên':'Nhân viên','Quản trị viên':'Quản trị viên'}.get(s['actor'],'Người dùng')
    sc.circle(x[0],35,10)
    sc.line(x[0],45,x[0],73)
    sc.line(x[0]-17,55,x[0]+17,55)
    sc.line(x[0],73,x[0]-15,95)
    sc.line(x[0],73,x[0]+15,95)
    # Boundary circle and the small boundary bar to its left.
    sc.circle(x[1]+12,55,19)
    sc.line(x[1]-38,34,x[1]-38,76)
    sc.line(x[1]-38,55,x[1]-7,55)
    # Control: use the oval's own contour as the curved arrow shaft. There is
    # NO separate offset arc. Both head strokes start at the exact same point
    # on the ellipse, computed analytically rather than placed by eye.
    sc.items.append(dict(kind='ellipse',x=x[2]-20,y=30,w=40,h=50,
                         fill=BLUE,stroke=INK,sw=1.4))
    theta=math.radians(-105)
    tip=(x[2]+20*math.cos(theta),55+25*math.sin(theta))
    angle=math.atan2(-25*math.cos(theta),20*math.sin(theta))
    for delta in (-0.52,0.52):
        sc.line(tip[0],tip[1],tip[0]-11*math.cos(angle+delta),
                tip[1]-11*math.sin(angle+delta),sw=1.4)
    # Entity: the baseline is tangent to the BOTTOM of the oval. The name itself
    # has no underline. This is a symbol component, not text decoration.
    sc.items.append(dict(kind='ellipse',x=x[3]-18,y=28,w=36,h=48,
                         fill=BLUE,stroke=INK,sw=1.4))
    sc.line(x[3]-42,76,x[3]+42,76,color=INK,sw=1.5)
    names=[label_actor,'GD_'+s['code'],'ctrl'+s['entity'],'e'+s['entity']]
    for xx,label in zip(x,names):
        sc.text(xx,118,label,16,center=True,width=24)
        sc.line(xx,135,xx,h-100,dashed=True,color='#777777')
    last=175+(len(msgs)-1)*gap
    for idx in [0,1,2]:
        sc.rect(x[idx]-4,150,8,last-128,fill=BLUE,sw=1)
    yy=174
    for a,b,label,dashed in msgs:
        if a!=0:
            label=label.replace(',',', ')
        if a==b:
            sc.line(x[a]+5,yy,x[a]+48,yy)
            sc.line(x[a]+48,yy,x[a]+48,yy+15)
            sc.line(x[a]+48,yy+15,x[a]+5,yy+15,arrow=True)
            sc.text(x[a]+8,yy-22,label,12,width=43)
        else:
            sc.line(x[a],yy,x[b],yy,dashed=dashed,arrow=True)
            mid=(x[a]+x[b])/2
            sc.text(mid,yy-22,label,12,center=True,width=max(26,int(abs(x[b]-x[a])/6.1)))
            if b==3 and not dashed:
                sc.rect(x[3]-4,yy,8,gap+4,fill=BLUE,sw=1)
        yy+=gap
    sc.text(50,h-43,'Luồng chính '+s['code']+' - Đối tượng giao diện, điều khiển và thực thể theo mô hình thiết kế.',12,width=120)
    return sc


def generate(specs, out):
    out.mkdir(parents=True,exist_ok=True)
    mxfile=ET.Element('mxfile',host='app.diagrams.net',type='device')
    for s in specs:
        for kind,scene in [('ui',wireframe(s)),('sequence',sequence(s))]:
            scene.svg(out/f'{s["code"]}_{kind}.svg')
            scene.drawio(mxfile)
    ET.indent(mxfile)
    ET.ElementTree(mxfile).write(out.parent/'SkinSyntaxVN_GiaoDien_Sequence.drawio',encoding='utf-8',xml_declaration=True)
