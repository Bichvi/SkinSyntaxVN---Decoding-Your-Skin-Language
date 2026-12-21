# -*- coding: utf-8 -*-
"""vpxmi - thu vien ghi file XMI 2.1 theo dung "kieu" Visual Paradigm for UML (xuat tu VP 10 / exporter 7.0.1).

Nguyen tac: khoi XML cua tung loai phan tu duoc trich NGUYEN VAN tu file mau VP (templates/*.xml, xem
extract_templates.py); thu vien chi thay id, ten, geometry, subject, mau, parentDiagramElement.
Phan tu mo hinh (uml:Actor, uml:Class, uml:Association, uml:Lifeline, uml:Message, uml:Activity ...) sinh
bang chuoi theo dung cau truc file mau.

Dung:
    p = Project('Ten du an')
    ucd = p.usecase_diagram('UC phan ra ...')
    a = ucd.add_actor('Khach', 95, 708); u = ucd.add_usecase('Dang ky', 355, 163, 250, 50, system=s)
    ...
    p.write('out.xmi')
"""
import math
import os
import random
import re
import string
import time
from xml.sax.saxutils import escape

HERE = os.path.dirname(os.path.abspath(__file__))
TPL_DIR = os.path.join(HERE, 'templates')
EXT = 'Visual Paradigm for UML'
BLUE = 'Cr:127,204,239,255'      # mau xanh cua bao cao (#7FCCEF)
BLUE_ACT = 'Cr:122,207,245,255'  # #7ACFF4 (mau activity trong bao cao)
BLACK = 'Cr:0,0,0,255'
WHITE = 'Cr:255,255,255,255'
DEFAULT_FONT = 12


def esc(s):
    return escape(str(s), {'"': '&quot;', '\n': '&#10;'})


def vp_color(hexrgb):
    h = hexrgb.lstrip('#')
    return 'Cr:%d,%d,%d,255' % (int(h[0:2], 16), int(h[2:4], 16), int(h[4:6], 16))


_tpl_cache = {}


def tpl(name):
    if name not in _tpl_cache:
        _tpl_cache[name] = open(os.path.join(TPL_DIR, name), encoding='utf-8').read()
    return _tpl_cache[name]


def ind(text, n):
    """them n tab vao dau moi dong khong rong."""
    pad = '\t' * n
    return '\n'.join((pad + l if l.strip() else l) for l in text.split('\n'))


class Ids:
    """Sinh id 16 ky tu [A-Za-z0-9] duy nhat (cung do dai/kieu voi id cua VP)."""
    ALPHA = string.ascii_letters + string.digits

    def __init__(self, seed=None):
        self.rnd = random.Random(seed)
        self.used = set()

    def new(self):
        while True:
            i = ''.join(self.rnd.choice(self.ALPHA) for _ in range(16))
            if i not in self.used and not i[0].isdigit():
                self.used.add(i)
                return i

    def derived(self, base, suffix):
        i = base + suffix
        assert i not in self.used
        self.used.add(i)
        return i


# ---------------------------------------------------------------------------------------------- hinh hoc
NL = chr(10)


class Shape:
    def __init__(self, kind, mid, de, x, y, w, h, form='rect', name=''):
        self.kind, self.id, self.de = kind, mid, de
        self.x, self.y, self.w, self.h = x, y, w, h
        self.form, self.name = form, name

    @property
    def center(self):
        return (self.x + self.w / 2.0, self.y + self.h / 2.0)

    def geom(self):
        return '%d,%d,%d,%d' % (round(self.x), round(self.y), round(self.w), round(self.h))


def clip(shape, tx, ty):
    """Giao diem cua doan tu tam shape toi (tx,ty) voi bien shape."""
    cx, cy = shape.center
    dx, dy = tx - cx, ty - cy
    if abs(dx) < 1e-9 and abs(dy) < 1e-9:
        return cx, cy
    a, b = shape.w / 2.0, shape.h / 2.0
    if shape.form == 'ellipse':
        t = 1.0 / math.sqrt((dx / a) ** 2 + (dy / b) ** 2)
    else:
        tx_ = a / abs(dx) if abs(dx) > 1e-9 else float('inf')
        ty_ = b / abs(dy) if abs(dy) > 1e-9 else float('inf')
        t = min(tx_, ty_)
    return cx + dx * t, cy + dy * t


# kieu net dut trong DiagramElement/elementLine (gia dinh VP: 1 lien, 2 gach, 3 cham, 4 gach-cham). DOI Y NEU VP KHAC.
DASH_STYLE = '2'
# khung nhom (xam) tren hai so do tong the: dung shape NOTE trong suot, khong tao package. Tat bang False.
ENABLE_GROUP_FRAMES = True


def set_dashed(de_xml, style=None):
    return re.sub(r'(<elementLine [^>]*?)style="\d+"', lambda m: '%sstyle="%s"' % (m.group(1), style or DASH_STYLE), de_xml, 1)


def path_points(A, B, via=()):
    pts = [A.center] + [tuple(v) for v in via] + [B.center]
    p0 = clip(A, *pts[1])
    p1 = clip(B, *pts[-2])
    return [p0] + [tuple(v) for v in via] + [p1]


def conn_geom(points):
    return ''.join('%d,%d;' % (round(x), round(y)) for x, y in points)


def text_w(s, per=6.2, minw=20):
    return max(minw, int(len(s) * per) + 8)


# ---------------------------------------------------------------------------------------------- template
def fill_de(name, geometry, subject, de_id, caption=None, color=None, parent=None, shape=None,
            fill_type=None, transparency=None, font=None):
    t = tpl(name)
    first, rest = t.split('\n', 1)
    first = re.sub(r'geometry="[^"]*"', 'geometry="%s"' % geometry, first, 1)
    first = re.sub(r'subject="[^"]*"', 'subject="%s"' % subject, first, 1)
    first = re.sub(r'xmi:id="[^"]*"', 'xmi:id="%s"' % de_id, first, 1)
    if shape:
        first = re.sub(r'preferredShapeType="[^"]*"', 'preferredShapeType="%s"' % shape, first, 1)
    if caption is not None:
        rest = re.sub(r'<captionBounds value="[^"]*"/>', '<captionBounds value="%s"/>' % caption, rest, 1)
    if parent:
        rest = re.sub(r'<parentDiagramElement idref="[^"]*"/>', '<parentDiagramElement idref="%s"/>' % parent, rest)
        if '<parentDiagramElement' not in rest:  # mau khong co san -> chen sau </properties>
            rest = rest.replace('\t\t\t\t\t</properties>\n',
                                '\t\t\t\t\t</properties>\n\t\t\t\t\t<parentDiagramElement idref="%s"/>\n' % parent, 1)
    else:
        rest = re.sub(r'\n[ \t]*<parentDiagramElement idref="[^"]*"/>', '', rest)
    if color:
        rest = re.sub(r'<abackground value="[^"]*"/>', '<abackground value="%s"/>' % color, rest)
        # nhu mau VP: type=2 (gradient) voi color1 = color2 -> to mau dac, hien dung tren moi shape
        rest = re.sub(r'<elementFill [^>]*/>',
                      '<elementFill color1="%s" color2="%s" style="1" transparency="%s" type="%s"/>'
                      % (color, color, transparency or '0', fill_type or '2'), rest)
    rest = re.sub(r'(<elementFont [^>]*?)name="[^"]*" size="\d+"',
                  lambda m: '%sname="Arial" size="%d"' % (m.group(1), font or DEFAULT_FONT), rest)
    return first + '\n' + rest


def diagram_head(dtype, name, did):
    t = tpl('diagram_head_%s.xml' % dtype)
    first, rest = t.split('\n', 1)
    first = re.sub(r' name="[^"]*"', ' name="%s"' % esc(name), first, 1)
    first = re.sub(r'xmi:id="[^"]*"', 'xmi:id="%s"' % did, first, 1)
    now = str(int(time.time() * 1000))
    rest = re.sub(r'<apmCreateDateTime value="\d+"/>', '<apmCreateDateTime value="%s"/>' % now, rest)
    rest = re.sub(r'<apmLastModified value="\d+"/>', '<apmLastModified value="%s"/>' % now, rest)
    return first + '\n' + rest


def q_ext(indent_tabs, inner='<qualityScore value="-1"/>'):
    return ind('<xmi:Extension extender="%s">\n\t%s\n</xmi:Extension>' % (EXT, inner), indent_tabs)


# ---------------------------------------------------------------------------------------------- mo hinh
def m_actor(mid, name):
    return ('<ownedMember isAbstract="false" isLeaf="false" name="%s" visibility="public" xmi:id="%s" xmi:type="uml:Actor">\n'
            '\t<xmi:Extension extender="%s">\n\t\t<isRoot xmi:value="false"/>\n\t\t<businessModel xmi:value="false"/>\n'
            '\t\t<qualityScore value="-1"/>\n\t</xmi:Extension>\n</ownedMember>') % (esc(name), mid, EXT)


def m_usecase_open(mid, name, tag='ownedMember'):
    return ('<%s isAbstract="false" isLeaf="false" name="%s" xmi:id="%s" xmi:type="uml:UseCase">\n'
            '\t<xmi:Extension extender="%s">\n\t\t<isRoot xmi:value="false"/>\n\t\t<justification xmi:value=""/>\n'
            '\t\t<businessModel xmi:value="false"/>\n\t\t<qualityScore value="-1"/>\n\t</xmi:Extension>') % (tag, esc(name), mid, EXT)


def m_simple_rel(tag, attrs, rid, xtype):
    a = ' '.join('%s="%s"' % (k, v) for k, v in attrs)
    return ('<%s %s xmi:id="%s" xmi:type="%s">\n\t<xmi:Extension extender="%s">\n\t\t<qualityScore value="-1"/>\n'
            '\t</xmi:Extension>\n</%s>') % (tag, a, rid, xtype, EXT, tag)


def m_assoc_end(assoc_id, end_id, qual_id, type_id, name='', aggregation='none', lower=None, upper=None):
    mult = ''
    if lower is not None:
        mult += '\n\t<lowerValue value="%s" xmi:id="%s_multiplicity_lowerValue" xmi:type="uml:LiteralString"/>' % (esc(lower), end_id)
    if upper is not None:
        mult += '\n\t<upperValue value="%s" xmi:id="%s_multiplicity_upperValue" xmi:type="uml:LiteralString"/>' % (esc(upper), end_id)
    return ('<ownedEnd aggregation="%s" association="%s" isDerived="false" isNavigable="true" name="%s" type="%s" xmi:id="%s" xmi:type="uml:Property">\n'
            '\t<xmi:Extension extender="%s">\n\t\t<associationEnd/>\n'
            '\t\t<qualifier name="" xmi:id="%s" xmi:type="qualifier">\n\t\t\t<xmi:Extension extender="%s">\n'
            '\t\t\t\t<qualityScore value="-1"/>\n\t\t\t</xmi:Extension>\n\t\t</qualifier>\n\t\t<qualityScore value="-1"/>\n'
            '\t</xmi:Extension>%s\n</ownedEnd>') % (aggregation, assoc_id, esc(name), type_id, end_id, EXT, qual_id, EXT, mult)


def m_association(ids, aid, type_a, type_b, a=None, b=None):
    """a, b = dict(name, aggregation, lower, upper) cho dau 1 (from) va dau 2 (to)."""
    a = a or {}
    b = b or {}
    ea, eb = ids.new(), ids.new()
    ea_q, eb_q = ids.new(), ids.new()
    end_a = m_assoc_end(aid, ea, ea_q, type_a, a.get('name', ''), a.get('aggregation', 'none'), a.get('lower'), a.get('upper'))
    end_b = m_assoc_end(aid, eb, eb_q, type_b, b.get('name', ''), b.get('aggregation', 'none'), b.get('lower'), b.get('upper'))
    return ('<ownedMember isAbstract="false" isDerived="false" isLeaf="false" name="" xmi:id="%s" xmi:type="uml:Association">\n'
            '\t<memberEnd xmi:idref="%s"/>\n%s\n\t<memberEnd xmi:idref="%s"/>\n%s\n'
            '\t<xmi:Extension extender="%s">\n\t\t<qualityScore value="-1"/>\n\t</xmi:Extension>\n</ownedMember>'
            ) % (aid, ea, ind(end_a, 1), eb, ind(end_b, 1), EXT)


# ---------------------------------------------------------------------------------------------- lop co so Diagram
class Diagram:
    dtype = None

    def __init__(self, project, name):
        self.p = project
        self.ids = project.ids
        self.name = name
        self.id = self.ids.new()
        self.items = []     # cac DiagramElement (xml)

    def _shape(self, kind, x, y, w, h, form='rect', name=''):
        return Shape(kind, self.ids.new(), self.ids.new(), x, y, w, h, form, name)

    def model_xml(self):
        raise NotImplementedError

    def diagram_xml(self):
        out = [diagram_head(self.dtype, self.name, self.id).rstrip('\n')]
        out += [x.rstrip('\n') for x in self.items]
        out.append('\t\t</uml:Diagram.element>')
        out.append('\t</uml:Diagram>')
        return '\n'.join(out)


# ---------------------------------------------------------------------------------------------- Use case
class UseCaseDiagram(Diagram):
    dtype = 'UseCaseDiagram'

    def __init__(self, project, name):
        super().__init__(project, name)
        self.actors, self.systems, self.usecases, self.rels = [], [], [], []
        # rels: (kind, from, to, id, de, via)

    def add_system(self, name, x, y, w, h, color=BLUE, font=16):
        s = self._shape('system', x, y, w, h, 'rect', name)
        s.color = color
        s.usecases = []
        self.systems.append(s)
        cap = '%d,%d,%d,%d' % (x, y + 4, w, font + 8)   # sat mep tren khung he thong
        self.items.append(fill_de('de_System.xml', s.geom(), s.id, s.de, caption=cap, color=color, font=font))
        return s

    def add_actor(self, name, x, y, w=30, h=60):
        a = self._shape('actor', x, y, w, h, 'rect', name)
        cw = text_w(name, 6.5, 44)
        cap = '%d,%d,%d,15' % (x - (cw - w) // 2, y + h, cw)
        self.actors.append(a)
        self.items.append(fill_de('de_Actor.xml', a.geom(), a.id, a.de, caption=cap))
        return a

    def add_usecase(self, name, x, y, w, h, system=None, color=BLUE, font=14):
        u = self._shape('usecase', x, y, w, h, 'ellipse', name)
        u.includes, u.extends, u.generals = [], [], []
        u.system = system
        (system.usecases if system else self.usecases).append(u)
        self.items.append(fill_de('de_UseCase.xml', u.geom(), u.id, u.de, caption='0,0,%d,%d' % (w, h), color=color, font=font,
                                  parent=system.de if system else None))
        return u

    def _conn(self, template, shape_type, subject, A, B, via=(), cap_text=None):
        pts = path_points(A, B, via)
        mid = ((pts[0][0] + pts[-1][0]) / 2.0, (pts[0][1] + pts[-1][1]) / 2.0)
        if cap_text:   # include/extend: khung ten du rong de VP khong rut thanh "..."
            cw = text_w(cap_text, 8.5, 70)
            cap = '%d,%d,%d,15' % (mid[0] - cw / 2.0, mid[1] - 16, cw)
        else:
            cap = '%d,%d,20,0' % (mid[0] - 10, mid[1] - 3)
        de = self.ids.new()
        self.items.append(fill_de(template, conn_geom(pts), subject, de, caption=cap, shape=shape_type))
        return de

    def add_assoc(self, a, b, via=()):
        rid = self.ids.new()
        de = self._conn('de_Association_simple.xml', 'Association', rid, a, b, via)
        self.rels.append(('assoc', a, b, rid, de))
        return rid

    def add_include(self, base, addition, via=(), label=None):
        rid = self.ids.new()
        base.includes.append((rid, addition, label))
        de = self._conn('de_Dependency.xml', 'Include', rid, base, addition, via, cap_text=label or '<<include>>')
        self.rels.append(('include', base, addition, rid, de))
        return rid

    def add_extend(self, extension, base, via=(), label=None):
        rid = self.ids.new()
        extension.extends.append((rid, base, label))
        de = self._conn('de_Dependency.xml', 'Extend', rid, extension, base, via, cap_text=label or '<<extend>>')
        self.rels.append(('extend', extension, base, rid, de))
        return rid

    def add_generalization(self, child, parent, via=()):
        rid = self.ids.new()
        if not hasattr(child, 'generals'):       # actor ke thua actor
            child.generals = []
        child.generals.append((rid, parent))
        de = self._conn('de_Generalization.xml', 'Generalization', rid, parent, child, via)
        self.rels.append(('general', parent, child, rid, de))
        return rid

    def _uc_xml(self, u):
        s = m_usecase_open(u.id, u.name)
        for rid, add, lab in u.includes:
            s += '\n' + ind(m_simple_rel('include', [('addition', add.id), ('name', esc(lab or '<<include>>'))], rid, 'uml:Include'), 1)
        for rid, base, lab in u.extends:
            s += '\n' + ind(m_simple_rel('extend', [('extendedCase', base.id), ('name', esc(lab or '<<extend>>'))], rid, 'uml:Extend'), 1)
        for rid, par in u.generals:
            s += '\n' + ind(m_simple_rel('generalization', [('general', par.id), ('name', '')], rid, 'uml:Generalization'), 1)
        return s + '\n</ownedMember>'

    def model_xml(self):
        out = []
        for a in self.actors:
            x = m_actor(a.id, a.name)
            gens = getattr(a, 'generals', [])
            if gens:
                rels = ''.join(NL + ind(m_simple_rel('generalization', [('general', par.id), ('name', '')], rid, 'uml:Generalization'), 1)
                               for rid, par in gens)
                x = x.replace(NL + '</ownedMember>', rels + NL + '</ownedMember>')
            out.append(x)
        for s in self.systems:
            inner = '\n'.join(ind(self._uc_xml(u), 1) for u in s.usecases)
            out.append(('<ownedMember isAbstract="false" isLeaf="false" name="%s" xmi:id="%s" xmi:type="uml:Model">\n'
                        '\t<xmi:Extension extender="%s">\n\t\t<system/>\n\t\t<isRoot xmi:value="false"/>\n'
                        '\t\t<qualityScore value="-1"/>\n\t</xmi:Extension>\n%s\n</ownedMember>') % (esc(s.name), s.id, EXT, inner))
        out += [self._uc_xml(u) for u in self.usecases]
        for kind, a, b, rid, de in self.rels:
            if kind == 'assoc':
                out.append(m_association(self.ids, rid, a.id, b.id))
        return '\n'.join(out)


# ---------------------------------------------------------------------------------------------- Class
def _parse_mult(m):
    if m is None or m == '':
        return None, None
    if '..' in m:
        lo, up = m.split('..', 1)
        return lo, up
    return m, None


class ClassDiagram(Diagram):
    dtype = 'ClassDiagram'

    def __init__(self, project, name):
        super().__init__(project, name)
        self.classes, self.rels = [], []
        self.frames, self.frame_items = [], []

    def add_class(self, name, attrs, ops=(), x=0, y=0, w=120, h=60, color=BLUE, font=14):
        """attrs: list (vis, ten, kieu); ops: list (vis, ten, kieu_tra_ve, [(ten_tham_so, kieu), ...])."""
        c = self._shape('class', x, y, w, h, 'rect', name)
        c.attrs = [(self.ids.new(), a) for a in attrs]
        c.ops = [(self.ids.new(), self.ids.new(), o) for o in ops]
        c.generals = []
        self.classes.append(c)
        self.items.append(fill_de('de_Class.xml', c.geom(), c.id, c.de, caption='%d,%d,%d,%d' % (x, y, w, font + 6), color=color, font=font))
        return c

    def add_class_assoc(self, a, b, mult_a=None, mult_b=None, name_a='', name_b='', aggregation_a='none',
                        aggregation_b='none', via=(), points=None, dashed=False):
        """Association a -> b. points: toan bo toa do duong noi (da giao truc) neu co. mult_a la boi so o dau a (canh a), mult_b o dau b."""
        rid = self.ids.new()
        pts = [tuple(p) for p in points] if points and len(points) >= 2 else path_points(a, b, via)
        t = fill_de('de_Association_roleAB.xml', conn_geom(pts), rid, self.ids.new(),
                    caption='%d,%d,20,0' % ((pts[0][0] + pts[-1][0]) / 2 - 10, (pts[0][1] + pts[-1][1]) / 2))
        # nhan boi so: dat canh moi dau, lech ve mot phia
        def label_rect(p, q, text):
            w = text_w(text or '', 6.5, 30)
            dx, dy = q[0] - p[0], q[1] - p[1]
            n = math.hypot(dx, dy) or 1.0
            ux, uy = dx / n, dy / n
            bx, by = p[0] + ux * 14, p[1] + uy * 14
            nx, ny = -uy, ux           # phap tuyen
            lx = bx + nx * 12 - (w / 2.0 if abs(nx) > .5 else 0) + (6 if nx > 0 else 0)
            ly = by + ny * 12 - 10
            return int(lx), int(ly), w, 20
        ra = label_rect(pts[0], pts[1], mult_a)
        rb = label_rect(pts[-1], pts[-2], mult_b)
        t = re.sub(r'<roleA [^>]*/>', '<roleA multiplicity="%d,%d,%d,%d"/>' % ra, t)
        t = re.sub(r'<roleB [^>]*/>', '<roleB multiplicity="%d,%d,%d,%d"/>' % rb, t)
        t = t.replace('<ahasRoleAShape value="true"/>', '<ahasRoleAShape value="false"/>')
        t = t.replace('<ahasRoleBShape value="true"/>', '<ahasRoleBShape value="false"/>')
        t = re.sub(r'\n[ \t]*<aroleARectangle [^>]*/>', '', t)
        t = re.sub(r'\n[ \t]*<aroleBRectangle [^>]*/>', '', t)
        t = re.sub(r'<amultiplicityARectangle value="[^"]*"/>', '<amultiplicityARectangle value="Re:%d.0,%d.0,%d.0,%d.0"/>' % ra, t)
        t = re.sub(r'<amultiplicityBRectangle value="[^"]*"/>', '<amultiplicityBRectangle value="Re:%d.0,%d.0,%d.0,%d.0"/>' % rb, t)
        if dashed:
            t = set_dashed(t)
        self.items.append(t)
        la, ua = _parse_mult(mult_a)
        lb, ub = _parse_mult(mult_b)
        self.rels.append((rid, a, b, dict(name=name_a, aggregation=aggregation_a, lower=la, upper=ua),
                          dict(name=name_b, aggregation=aggregation_b, lower=lb, upper=ub)))
        return rid

    def add_generalization(self, child, parent, via=(), points=None):
        """points: duong noi theo huong child -> parent (se dao lai vi VP ve tu parent)."""
        rid = self.ids.new()
        child.generals.append((rid, parent))
        pts = [tuple(p) for p in reversed(points)] if points and len(points) >= 2 else path_points(parent, child, via)
        self.items.append(fill_de('de_Generalization.xml', conn_geom(pts), rid, self.ids.new(),
                                  caption='%d,%d,20,0' % ((pts[0][0] + pts[-1][0]) / 2 - 10, (pts[0][1] + pts[-1][1]) / 2)))
        return rid

    def add_frame(self, text, x, y, w, h):
        """khung nhom xam (NOTE trong suot, net xam) dat DUOI cac class; khong phai package."""
        n = dict(text=text, x=x, y=y, w=w, h=h, id=self.ids.new(), de=self.ids.new())
        self.frames.append(n)
        g = '%d,%d,%d,%d' % (x, y, w, h)
        d = fill_de('de2_Note.xml', g, n['id'], n['de'], caption='6,2,%d,16' % (w - 12))
        d = re.sub(r'<elementFill [^>]*/>', '<elementFill color1="Cr:255,255,255,0" color2="" style="1" transparency="100" type="1"/>', d)
        d = re.sub(r'<elementLine [^>]*/>', '<elementLine color="Cr:136,136,136,255" style="1" transparency="0" weight="1.0"/>', d)
        d = re.sub(r'<abackground value="[^"]*"/>', '<abackground value="Cr:255,255,255,0"/>', d)
        self.frame_items.append(d)
        return n

    def diagram_xml(self):
        self.items = self.frame_items + [i for i in self.items if i not in self.frame_items]
        return Diagram.diagram_xml(self)

    def _frame_xml(self, n):
        html = ('&lt;html&gt;&lt;body&gt;&lt;p align=&quot;left&quot;&gt;%s&lt;/p&gt;&lt;/body&gt;&lt;/html&gt;' % esc(n['text']))
        return ('<ownedComment body="%s" name="" xmi:id="%s" xmi:type="uml:Comment">\n%s</ownedComment>'
                % (esc(n['text']), n['id'], ind(_ext(['<htmlValue value="%s"/>' % html, '<type value="NOTE"/>', _qs()], 0), 1)))

    def _class_xml(self, c):
        s = [('<ownedMember isAbstract="false" isActive="false" isLeaf="false" name="%s" visibility="public" xmi:id="%s" xmi:type="uml:Class">\n'
              '\t<xmi:Extension extender="%s">\n\t\t<isRoot xmi:value="false"/>\n\t\t<modelType value="Class"/>\n'
              '\t\t<businessModel xmi:value="false"/>\n\t\t<qualityScore value="-1"/>\n\t</xmi:Extension>') % (esc(c.name), c.id, EXT)]
        vis_map = {'-': 'private', '+': 'public', '#': 'protected', '~': 'package'}
        for aid, (vis, an, at) in c.attrs:
            tid = self.p.datatype(at) if at else None
            s.append(ind(('<ownedAttribute aggregation="none" isDerived="false" name="%s" ownerScope="instance" visibility="%s"%s xmi:id="%s" xmi:type="uml:Property">\n'
                          '\t<xmi:Extension extender="%s">\n\t\t<attribute/>\n\t\t<isVisble xmi:value="true"/>\n\t\t<qualityScore value="-1"/>\n'
                          '\t</xmi:Extension>\n</ownedAttribute>') % (esc(an), vis_map.get(vis, 'private'),
                                                                    (' type="%s"' % tid) if tid else '', aid, EXT), 1))
        for oid, rid, (vis, on, rt, params) in c.ops:
            ps = ''
            rtid = self.p.datatype(rt) if rt else None
            ps += '\n\t<ownedParameter isOrdered="false" isUnique="true" kind="return"%s xmi:id="%s_return" xmi:type="uml:Parameter"/>' % (
                (' type="%s"' % rtid) if rtid else '', oid)
            for pn, pt in params:
                ptid = self.p.datatype(pt) if pt else None
                ps += ('\n\t<ownedParameter kind="inout" name="%s"%s xmi:id="%s" xmi:type="uml:Parameter">\n\t\t<xmi:Extension extender="%s">\n'
                       '\t\t\t<qualityScore value="-1"/>\n\t\t</xmi:Extension>\n\t</ownedParameter>') % (
                    esc(pn), (' type="%s"' % ptid) if ptid else '', self.ids.new(), EXT)
            now = str(int(time.time() * 1000))
            s.append(ind(('<ownedOperation isAbstract="false" isLeaf="false" isQuery="false" name="%s" ownerScope="instance" visibility="%s" xmi:id="%s" xmi:type="uml:Operation">%s\n'
                          '\t<xmi:Extension extender="%s">\n\t\t<properties>\n'
                          '\t\t\t<property name="pmAuthor" type="string" value="user"/>\n'
                          '\t\t\t<property name="pmCreateDateTime" type="string" value="%s"/>\n'
                          '\t\t\t<property name="pmLastModified" type="string" value="%s"/>\n'
                          '\t\t\t<property name="userIDLastNumericValue" type="int" value="0"/>\n'
                          '\t\t\t<property name="static" type="boolean" value="false"/>\n'
                          '\t\t\t<property name="qualityScore" type="int" value="-1"/>\n'
                          '\t\t\t<property name="typeModifier" type="stringSelection" value=""/>\n'
                          '\t\t\t<property name="connectToCodeModel" type="int" value="1"/>\n'
                          '\t\t\t<property name="visible" type="boolean" value="true"/>\n'
                          '\t\t\t<property name="ordered" type="boolean" value="false"/>\n'
                          '\t\t\t<property name="unique" type="boolean" value="true"/>\n'
                          '\t\t</properties>\n\t\t<qualityScore value="-1"/>\n\t</xmi:Extension>\n</ownedOperation>')
                         % (esc(on), vis_map.get(vis, 'public'), oid, ps, EXT, now, now), 1))
        for rid, par in c.generals:
            s.append(ind(m_simple_rel('generalization', [('general', par.id), ('name', '')], rid, 'uml:Generalization'), 1))
        s.append('</ownedMember>')
        return '\n'.join(s)

    def model_xml(self):
        out = [self._class_xml(c) for c in self.classes] + [self._frame_xml(n) for n in self.frames]
        for rid, a, b, ea, eb in self.rels:
            out.append(m_association(self.ids, rid, a.id, b.id, ea, eb))
        return '\n'.join(out)


# ---------------------------------------------------------------------------------------------- Sequence
# Ma hoa theo dung kieu VP 10 (mau D:/vp_mau2.xmi):
#   Model > Collaboration(dummyModel) > Interaction(ownedBehavior) > lifeline / ownedAttribute / message /
#   fragment(EventOccurrence, CombinedFragment > InteractionOperand(guard, fragment...)).
#   Lifeline Boundary/Control/Entity = uml:Lifeline + appliedStereotype InteractionLifeLine_<kind>_id.
STEREO = {'boundary': 'InteractionLifeLine_boundary_id', 'control': 'InteractionLifeLine_control_id',
          'entity': 'InteractionLifeLine_entity_id'}
SEQ_BLUE = BLUE


def _qs(v='-1', reason=None):
    s = '<qualityScore value="%s"/>' % v
    if reason:
        s += '<qualityReason value="%s"/>' % reason
    return s


def _ext(inner, n):
    pad = '\t' * n
    body = ''.join('%s\t%s\n' % (pad, x) for x in inner)
    return '%s<xmi:Extension extender="%s">\n%s%s</xmi:Extension>\n' % (pad, EXT, body, pad)


class _Act:
    def __init__(self, ll, y0, caller):
        self.ll, self.y0, self.y1, self.caller = ll, y0, y0 + 20, caller
        self.id = None
        self.de = None


class SeqLifeline:
    def __init__(self, d, name, kind, cx, w):
        self.name, self.kind, self.cx, self.w = name, kind, cx, w
        self.id = d.ids.new()
        self.rep = self.id + '_represents'
        self.mult = d.ids.new()
        self.de = d.ids.new()
        self.acts, self.stack, self.top_events = [], [], []
        self.head_y = None       # None: dau lifeline o hang tren cung; so: lifeline duoc tao (create message)

    @property
    def x(self):
        return int(round(self.cx - self.w / 2.0))


class SequenceDiagram(Diagram):
    """Sequence theo kieu VP 10.
    add_lifeline(name, kind='actor'|'boundary'|'control'|'entity'|'lifeline', x=<tam>)
    add_message(src, dst, text, y=None, number='', kind='call'|'reply'|'self'|'create')
    add_create_message(src, dst, text, y=None, number='')   # dst la lifeline MOI, dau lifeline ha xuong y-20
    begin_fragment('alt', y=, x0=, x1=) / begin_operand(guard, y=) / end_fragment(y=)   # long nhau duoc
    add_note(text, x, y, w, h)
    bracket_guards: VP tu them [ ] quanh guard nen mac dinh bo cap [ ] ngoai cung cua guard."""
    dtype = 'InteractionDiagram'
    TOP = 40

    def __init__(self, project, name, safe=False, strip_brackets=True):
        super().__init__(project, name)
        self.iid = self.ids.new()        # id Interaction (cung la a_rootFrame / aparentFrame)
        self.lifelines, self.messages, self.frags_top, self.notes = [], [], [], []
        self.y = 140
        self._open = []                  # stack (fragment, operand) dang mo
        self.strip = strip_brackets
        self.ymax = 0
        self.all_frags = []

    # ------------------------------------------------------------------ lifeline
    def add_lifeline(self, name, kind='lifeline', x=None, w=None):
        if x is None:
            x = (self.lifelines[-1].cx + 235) if self.lifelines else 190
        if w is None:
            w = max(100 if kind != 'lifeline' else 80, int(len(name) * 8.6) + 24)
        l = SeqLifeline(self, name, kind, x, w)
        self.lifelines.append(l)
        return l

    # ------------------------------------------------------------------ activation
    def _new_act(self, ll, y, caller):
        a = _Act(ll, y, caller)
        a.id, a.de = self.ids.new(), self.ids.new()
        ll.acts.append(a)
        ll.stack.append(a)
        return a

    def _touch(self, a, y):
        if a is not None:
            a.y1 = max(a.y1, y + 12)

    def _cur(self, ll, y):
        if ll.kind == 'actor':
            return None
        return ll.stack[-1] if ll.stack else self._new_act(ll, y - 6, None)

    # ------------------------------------------------------------------ message
    def add_message(self, src, dst, text, y=None, number='', kind='call'):
        if kind == 'self':
            dst = src
        if y is None:
            y = self.y
        self.y = max(self.y, y) + (75 if kind == 'self' else 55)
        m = dict(src=src, dst=dst, text=text, number=str(number), kind=kind, y=y, id=self.ids.new(),
                 ev_s=self.ids.new(), ev_r=self.ids.new(), de=self.ids.new())
        # --- activation
        fa = self._cur(src, y)
        if kind == 'call':
            ta = None
            if dst.kind != 'actor':
                top = dst.stack[-1] if dst.stack else None
                if top is not None and top.caller is src:
                    ta = top
                else:
                    ta = self._new_act(dst, y - 4, src)
        elif kind == 'self':
            ta = fa
            if fa is not None:
                fa.y1 = max(fa.y1, y + 28)
        elif kind == 'reply':
            ta = None
            if dst.kind != 'actor':
                ta = dst.stack[-1] if dst.stack else None
            if fa is not None and fa in src.stack:
                src.stack.remove(fa)
        elif kind == 'create':
            ta = None
            dst.head_y = y - 20
        else:
            raise ValueError(kind)
        m['fa'], m['ta'] = fa, ta
        self._touch(fa, y)
        if kind != 'self':
            self._touch(ta, y)
        # --- su kien
        if self._open:
            op = self._open[-1][1]
            op['items'].append(('ev', m['ev_s'], src.id, m['id']))
            op['items'].append(('ev', m['ev_r'], dst.id, m['id']))
            op['msgs'].append(m['id'])
        else:
            self.frags_top.append(('ev', m['ev_s'], src.id, m['id']))
            self.frags_top.append(('ev', m['ev_r'], dst.id, m['id']))
            src.top_events.append(m['ev_s'])
            dst.top_events.append(m['ev_r'])
        self.messages.append(m)
        self.ymax = max(self.ymax, y + (30 if kind == 'self' else 0))
        return m

    def add_create_message(self, src, dst, text, y=None, number=''):
        return self.add_message(src, dst, text, y, number, kind='create')

    # ------------------------------------------------------------------ fragment (long nhau duoc)
    def begin_fragment(self, operator='alt', y=None, x0=None, x1=None):
        if y is None:
            y = self.y
            self.y += 30
        f = dict(operator=operator, id=self.ids.new(), de=self.ids.new(), ops=[], y0=y, y1=None, x0=x0, x1=x1,
                 depth=len(self._open))
        self.all_frags.append(f)
        if self._open:
            self._open[-1][1]['items'].append(('frag', f))
        else:
            self.frags_top.append(('frag', f))
        self._open.append((f, None))
        return f

    def begin_operand(self, guard, y=None):
        f, cur = self._open[-1]
        if y is None:
            y = self.y
            self.y += 20
        if cur is not None:
            cur['y1'] = y
        g = guard.strip()
        if self.strip and g.startswith('[') and g.endswith(']'):
            g = g[1:-1]
        op = dict(id=self.ids.new(), de=self.ids.new(), gid=self.ids.new(), guard=g, y0=(f['y0'] + 20 if cur is None else y),
                  y1=None, items=[], msgs=[])
        f['ops'].append(op)
        self._open[-1] = (f, op)
        return op

    def end_fragment(self, y=None):
        f, cur = self._open.pop()
        if y is None:
            y = self.y
            self.y += 20
        if cur is not None:
            cur['y1'] = y
        f['y1'] = y
        self.ymax = max(self.ymax, y)
        return f

    def add_note(self, text, x, y, w, h):
        n = dict(text=text, x=x, y=y, w=w, h=h, id=self.ids.new(), de=self.ids.new())
        self.notes.append(n)
        return n

    # ------------------------------------------------------------------ layout
    def _layout(self):
        if getattr(self, '_laid', False):
            return
        self._laid = True
        for f in self.all_frags:
            if f['y1'] is None:
                f['y1'] = self.y
        self.bottom = max(self.ymax, max([a.y1 for l in self.lifelines for a in l.acts] + [0]),
                          max([f['y1'] for f in self.all_frags] + [0])) + 50
        for l in self.lifelines:
            for a in l.acts:
                a.y1 = max(a.y1, a.y0 + 20)
        xs0 = min(l.cx - l.w / 2.0 for l in self.lifelines)
        xs1 = max(l.cx + l.w / 2.0 for l in self.lifelines)
        for f in self.all_frags:
            if f['x0'] is None:
                f['x0'] = int(xs0 - 15 + 6 * f['depth'])
            if f['x1'] is None:
                f['x1'] = int(xs1 + 15 - 6 * f['depth'])

    # ------------------------------------------------------------------ mo hinh
    def _event_xml(self, ev):
        _, eid, lid, mid = ev
        return ('<fragment covered="%s" message="%s" xmi:id="%s" xmi:type="uml:EventOccurrence">\n%s</fragment>\n'
                % (lid, mid, eid, _ext([_qs()], 1)))

    def _frag_xml(self, f, n=0):
        allcov = ''.join('<covered xmi:idref="%s"/>\n' % l.id for l in self.lifelines)
        s = '<fragment interactionOperator="%s" name="CombinedFragment" xmi:id="%s" xmi:type="uml:CombinedFragment">\n' % (f['operator'], f['id'])
        for op in f['ops']:
            s += '\t<ownedMember name="%s" xmi:id="%s" xmi:type="uml:InteractionOperand">\n' % (esc(op['guard']), op['id'])
            s += ind(allcov, 2)
            s += ('\t\t<guard name="InteractionConstraint" xmi:id="%s" xmi:type="uml:InteractionConstraint">\n'
                  '\t\t\t<specification value="%s" xmi:id="%s_constraint" xmi:type="uml:LiteralString"/>\n%s\t\t</guard>\n'
                  % (op['gid'], esc(op['guard']), op['gid'], _ext([_qs()], 3)))
            s += ind(_ext(['<message xmi:value="%s"/>' % m for m in op['msgs']] + [_qs()], 0), 2)
            for it in op['items']:
                s += ind(self._event_xml(it) if it[0] == 'ev' else self._frag_xml(it[1]), 2)
            s += '\t</ownedMember>\n'
        s += ind(allcov, 1)
        s += ind(_ext([_qs()], 0), 1)
        s += '</fragment>\n'
        return s

    def behavior_xml(self):
        """phan tu <ownedBehavior> (Interaction) - dat trong Collaboration cua Project."""
        self._layout()
        s = '<ownedBehavior name="%s" xmi:id="%s" xmi:type="uml:Interaction">\n' % (esc(self.name), self.iid)
        for l in self.lifelines:
            inner = []
            if l.kind != 'actor':
                pass
            inner += ['<unique xmi:value="true"/>', '<ordered xmi:value="false"/>', '<active xmi:value="false"/>',
                      '<stopped xmi:value="false"/>', '<multiObject xmi:value="false"/>']
            t = ('<multiplicityDetail name="" ordered="false" unique="true" xmi:id="%s" xmi:type="multiplicity">\n'
                 '\t\t<xmi:Extension extender="%s">\n\t\t\t<qualityScore value="0"/>\n\t\t</xmi:Extension>\n\t</multiplicityDetail>') % (l.mult, EXT)
            inner.append(t)
            for a in l.acts:
                inner.append('<activation name="Activation" type="false" xmi:id="%s" xmi:type="activation">\n'
                             '\t\t<xmi:Extension extender="%s">\n\t\t\t<qualityScore value="-1"/>\n\t\t</xmi:Extension>\n\t</activation>' % (a.id, EXT))
            inner.append('<lifeline/>')
            inner.append(_qs())
            if l.kind in STEREO:
                inner.append('<appliedStereotype xmi:value="%s"/>' % STEREO[l.kind])
            cov = ''.join('\t<coveredBy xmi:idref="%s"/>\n' % e for e in l.top_events)
            s += ind('<lifeline name="%s" represents="%s" xmi:id="%s" xmi:type="uml:Lifeline">\n%s%s</lifeline>\n'
                     % (esc(l.name), l.rep, l.id, ind(_ext(inner, 0), 1), cov), 1)
            s += '\t<ownedAttribute name="%s" xmi:id="%s"/>\n' % (esc(l.name), l.rep)
        for it in self.frags_top:
            s += ind(self._event_xml(it) if it[0] == 'ev' else self._frag_xml(it[1]), 1)
        for m in self.messages:
            if m['kind'] == 'reply':
                sig = ('<signature name="Return" xmi:id="%s_sig" xmi:type="uml:ReplyAction">\n%s</signature>\n'
                       % (m['id'], _ext(['<iteration xmi:value="false"/>', '<asynshronous xmi:value="false"/>', _qs()], 1)))
            elif m['kind'] == 'create':
                sig = '<signature xmi:id="%s_type" xmi:type="uml:CreateObjectAction"/>\n' % m['id']
            else:
                sig = '<signature xmi:id="%s_type" xmi:type="uml:Action"/>\n' % m['id']
            inner = []
            if m['kind'] == 'self':
                inner.append('<type xmi:value="self"/>')
            if m['number'] != '':
                inner.append('<number xmi:value="%s"/>' % esc(m['number']))
            inner.append('<asynshronous xmi:value="false"/>')
            if m['fa'] is not None:
                inner.append('<fromActivation>\n\t\t<activation xmi:value="%s"/>\n\t</fromActivation>' % m['fa'].id)
            if m['ta'] is not None:
                inner.append('<toActivation>\n\t\t<activation xmi:value="%s"/>\n\t</toActivation>' % m['ta'].id)
            inner.append(_qs())
            s += ind('<message name="%s" receiveEvent="%s" sendEvent="%s" xmi:id="%s" xmi:type="uml:Message">\n%s%s</message>\n'
                     % (esc(m['text']), m['ev_r'], m['ev_s'], m['id'], ind(sig, 1), ind(_ext(inner, 0), 1)), 1)
        for n in self.notes:
            html = ('&lt;head&gt;&#13;&#10;    &lt;style type=&quot;text/css&quot;&gt;&#10;      &lt;!--&#10;        body { color: #000000; font-family: Dialog; font-size: 11px }&#10;'
                    '      --&gt;&#10;    &lt;/style&gt;&#13;&#10;  &lt;/head&gt;&#13;&#10;  &lt;body&gt;&#13;&#10;    &lt;p align=&quot;left&quot; text-align=&quot;left&quot;&gt;&#13;&#10;      %s&#13;&#10;'
                    '    &lt;/p&gt;&#13;&#10;  &lt;/body&gt;') % esc(n['text']).replace('&#10;', '&#13;&#10;      ')
            s += ind('<ownedComment body="%s" name="" xmi:id="%s" xmi:type="uml:Comment">\n%s</ownedComment>\n'
                     % (esc(n['text']), n['id'], ind(_ext(['<htmlValue value="%s"/>' % html, '<type value="NOTE"/>', _qs()], 0), 1)), 1)
        s += ind(_ext([_qs()], 0), 1)
        s += '</ownedBehavior>\n'
        return s

    # ------------------------------------------------------------------ hinh
    def _msg_geom(self, m):
        s, d, y = m['src'], m['dst'], m['y']
        if m['kind'] == 'self':
            x0 = s.cx + 4
            return [(x0, y), (x0 + 32, y), (x0 + 32, y + 20), (x0, y + 20)]
        if m['kind'] == 'create':
            # mui ten toi mep lifeline moi
            if s.cx < d.cx:
                return [(s.cx + 4, y), (d.cx - d.w / 2.0, y)]
            return [(s.cx - 4, y), (d.cx + d.w / 2.0, y)]
        if s.cx < d.cx:
            return [(s.cx + 4, y), (d.cx - 4, y)]
        return [(s.cx - 4, y), (d.cx + 4, y)]

    def diagram_xml(self):
        self._layout()
        items = []
        for l in self.lifelines:
            top = l.head_y if l.head_y is not None else self.TOP
            geom = '%d,%d,%d,%d' % (l.x, top, l.w, self.bottom - top)
            cap = '%d,%d,%d,15' % (l.x + 6, top + 35, l.w - 12)
            tn = 'de2_InteractionActor.xml' if l.kind == 'actor' else 'de2_InteractionLifeLine.xml'
            x = fill_de(tn, geom, l.id, l.de, caption=cap, color=SEQ_BLUE, font=DEFAULT_FONT)
            x = re.sub(r'<aparentFrame value="[^"]*"/>', '<aparentFrame value="%s"/>' % self.iid, x)
            items.append(x)
        for l in self.lifelines:
            for a in l.acts:
                g = '%d,%d,7,%d' % (int(l.cx - 3.5), a.y0, a.y1 - a.y0)
                items.append(fill_de('de2_Activation.xml', g, a.id, a.de, caption=g, color=SEQ_BLUE))
        for m in self.messages:
            pts = self._msg_geom(m)
            label = (m['number'] + ': ' if m['number'] else '') + m['text']
            w = min(max(80, int(len(label) * 7.6) + 24), 520)       # Arial 12 ~7.2 px/ky tu + du dem, tranh VP cat "..."
            lines = max(1, int(len(label) * 7.6 / (w - 24)) + 1)
            if m['kind'] == 'self':
                cap = '%d,%d,%d,%d' % (pts[0][0] + 40, pts[0][1] - 2, w, 15 * lines)
            else:
                cx = (pts[0][0] + pts[-1][0]) / 2.0
                cap = '%d,%d,%d,%d' % (cx - w / 2.0, m['y'] - 15 * lines - 6, w, 15 * lines)
            x = fill_de('de2_Message.xml', conn_geom(pts), m['id'], m['de'], caption=cap, shape='Message', font=DEFAULT_FONT)
            if m['kind'] in ('reply', 'create'):
                pass
            items.append(x)
        for f in self.all_frags:
            geom = '%d,%d,%d,%d' % (f['x0'], f['y0'], f['x1'] - f['x0'], f['y1'] - f['y0'])
            items.append(fill_de('de2_CombinedFragment.xml', geom, f['id'], f['de']))
            for op in f['ops']:
                g = '%d,%d,%d,%d' % (f['x0'], op['y0'], f['x1'] - f['x0'], op['y1'] - op['y0'])
                x = fill_de('de2_InteractionOperand.xml', g, op['id'], op['de'], caption=g)
                x = re.sub(r'<elementFill [^>]*/>', '<elementFill color1="Cr:122,207,245,0" color2="" style="1" transparency="100" type="1"/>', x)
                items.append(x)
        for n in self.notes:
            g = '%d,%d,%d,%d' % (n['x'], n['y'], n['w'], n['h'])
            items.append(fill_de('de2_Note.xml', g, n['id'], n['de'], caption='0,0,%d,0' % n['w'], color=BLUE))
        self.items = items
        out = [diagram_head(self.dtype, self.name, self.id).rstrip('\n')]
        out[0] = re.sub(r'<a_rootFrame value="[^"]*"/>', '<a_rootFrame value="%s"/>' % self.iid, out[0])
        out += [x.rstrip('\n') for x in items]
        out.append('\t\t</uml:Diagram.element>')
        out.append('\t</uml:Diagram>')
        return '\n'.join(out)


STEREO_XML = ''.join(
    '<ownedMember name="%s" xmi:id="InteractionLifeLine_%s_id" xmi:type="uml:Stereotype">\n'
    '\t<xmi:Extension extender="%s">\n\t\t<baseType value="InteractionLifeLine"/>\n\t\t<qualityScore value="21"/>\n'
    '\t\t<qualityReason value="1&#9;1&#10;2&#9;2&#10;5&#9;5"/>\n\t</xmi:Extension>\n</ownedMember>\n' % (k, k, EXT)
    for k in ('boundary', 'control', 'entity'))


# ---------------------------------------------------------------------------------------------- Activity
class ActNode:
    def __init__(self, d, kind, name, x, y, w, h, lane):
        self.kind, self.name, self.x, self.y, self.w, self.h, self.lane = kind, name, x, y, w, h, lane
        self.id, self.de = d.ids.new(), d.ids.new()


class ActivityDiagram(Diagram):
    """Activity co swimlane doc theo kieu VP 10 (activitySwimlane2 + ActivityPartition + containedNode).
    set_swimlanes(x, y, header_h, height, [(ten, rong), ...]); add_action/initial/final/decision(.. , lane=<chi so>);
    add_flow(a, b, guard='', points=[(x,y),...])  (toa do tuyet doi, gom ca hai dau)."""
    dtype = 'ActivityDiagram'

    def __init__(self, project, name, frame=None, safe=False):
        super().__init__(project, name)
        self.sw_id = self.ids.new()
        self.sw_de = self.ids.new()
        self.lanes, self.nodes, self.flows = [], [], []
        self.geo = None

    def set_swimlanes(self, x, y, header_h, height, lanes):
        self.geo = (x, y, header_h, height)
        cx = x
        for name, w in lanes:
            self.lanes.append(dict(name=name, x=cx, w=w, id=self.ids.new(), hde=self.ids.new(), cde=self.ids.new(), nodes=[]))
            cx += w

    def _node(self, kind, name, x, y, w, h, lane):
        n = ActNode(self, kind, name, x, y, w, h, lane)
        self.nodes.append(n)
        self.lanes[lane]['nodes'].append(n)
        return n

    def add_initial(self, x, y, lane, w=40, h=20):
        return self._node('initial', '', x, y, w, h, lane)

    def add_final(self, x, y, lane, w=20, h=20):
        return self._node('final', '', x, y, w, h, lane)

    def add_action(self, name, x, y, w, h, lane):
        return self._node('action', name, x, y, w, h, lane)

    def add_decision(self, x, y, lane, w=30, h=40, name=''):
        return self._node('decision', name, x, y, w, h, lane)

    def add_flow(self, a, b, guard='', points=None, cap=None):
        f = dict(a=a, b=b, guard=guard, pts=points, cap=cap, id=self.ids.new(), de=self.ids.new())
        self.flows.append(f)
        return f

    # ---- mo hinh: dong gop vao Activity "activity_id" cua Project
    def swimlane_xml(self):
        s = '<node name="Swimlane" xmi:id="%s" xmi:type="activitySwimlane2">\n%s' % (self.sw_id, _ext([_qs()], 1))
        for l in self.lanes:
            s += '\t<ownedMember name="%s" xmi:id="%s" xmi:type="uml:ActivityPartition">\n' % (esc(l['name']), l['id'])
            s += ''.join('\t\t<containedNode xmi:idref="%s"/>\n' % n.id for n in l['nodes'])
            s += _ext([_qs()], 2) + '\t</ownedMember>\n'
        for n in self.nodes:
            if n.kind == 'action':
                s += ('\t<ownedMember name="%s" xmi:id="%s" xmi:type="uml:CallBehaviorAction">\n%s\t</ownedMember>\n'
                      % (esc(n.name), n.id, _ext(['<mustIsolate xmi:value="false"/>', '<leaf xmi:value="false"/>', _qs()], 2)))
            else:
                kind, tagx = {'initial': ('initial', 'initialNode'), 'final': ('final', 'activityFinalNode'),
                              'decision': ('junction', 'decisionNode')}[n.kind]
                s += ('\t<ownedMember kind="%s" name="%s" xmi:id="%s" xmi:type="uml:Pseudostate">\n%s\t</ownedMember>\n'
                      % (kind, esc(n.name), n.id, _ext(['<%s/>' % tagx, _qs()], 2)))
        s += '</node>\n'
        return s

    def edges_xml(self):
        s = ''
        for f in self.flows:
            nm = ' name="%s"' % esc(f['guard']) if f['guard'] else ''
            s += ('<edge isLeaf="false"%s source="%s" target="%s" xmi:id="%s" xmi:type="uml:ControlFlow">\n%s</edge>\n'
                  % (nm, f['a'].id, f['b'].id, f['id'], _ext([_qs()], 1)))
        return s

    def model_xml(self):
        return ''

    # ---- hinh
    def diagram_xml(self):
        x0, y0, hh, H = self.geo
        W = sum(l['w'] for l in self.lanes)
        items = []
        sw = fill_de('de2_ActivitySwimlane2.xml', '%d,%d,%d,%d' % (x0, y0, W, H), self.sw_id, self.sw_de,
                     caption='%d,%d,%d,%d' % (x0, y0, W, H))
        sw = re.sub(r'<averticalPartitionIds>.*?</averticalPartitionIds>',
                    '<averticalPartitionIds>\n' + ''.join('\t\t\t\t\t\t\t<value value="%s"/>\n' % l['hde'] for l in self.lanes) + '\t\t\t\t\t\t</averticalPartitionIds>',
                    sw, flags=re.S)
        sw = re.sub(r'<acompartmentIds>.*?</acompartmentIds>',
                    '<acompartmentIds>\n' + ''.join('\t\t\t\t\t\t\t<value value="%s"/>\n' % l['cde'] for l in self.lanes) + '\t\t\t\t\t\t</acompartmentIds>',
                    sw, flags=re.S)
        items.append(sw)
        for l in self.lanes:
            items.append(re.sub(r'<swimlane idref="[^"]*"/>', '<swimlane idref="%s"/>' % self.sw_de,
                                fill_de('de2_ActivityPartitionHeader.xml', '%d,%d,%d,%d' % (l['x'], y0, l['w'], hh), l['id'], l['hde'],
                                        caption='0,0,%d,%d' % (l['w'], hh), parent=self.sw_de, font=DEFAULT_FONT)))
            c = fill_de('de2_ActivitySwimlane2Compartment.xml', '%d,%d,%d,%d' % (l['x'], y0 + hh, l['w'], H - hh), None, l['cde'],
                        caption='0,0,%d,%d' % (l['w'], H - hh), parent=self.sw_de)
            c = re.sub(r'<averticalPartitionId value="[^"]*"/>', '<averticalPartitionId value="%s"/>' % l['hde'], c)
            c = re.sub(r'<containedShapes>.*?</containedShapes>',
                       '<containedShapes>\n' + ''.join('\t\t\t\t\t\t<containedShape idref="%s"/>\n' % n.de for n in l['nodes']) + '\t\t\t\t\t</containedShapes>',
                       c, flags=re.S)
            items.append(c)
        for n in self.nodes:
            lane = self.lanes[n.lane]
            g = '%d,%d,%d,%d' % (n.x, n.y, n.w, n.h)
            if n.kind == 'action':
                items.append(fill_de('de2_ActivityAction.xml', g, n.id, n.de, caption='0,0,%d,%d' % (n.w, n.h), color=n.color if hasattr(n, 'color') else BLUE_ACT,
                                     parent=lane['cde'], font=DEFAULT_FONT))
            elif n.kind == 'decision':
                items.append(fill_de('de2_DecisionNode.xml', g, n.id, n.de, caption='%d,%d,%d,%d' % (n.x, n.y - 20, n.w, 20), color=BLUE_ACT,
                                     parent=lane['cde']))
            elif n.kind == 'initial':
                items.append(fill_de('de2_InitialNode.xml', g, n.id, n.de, caption='%d,%d,%d,%d' % (n.x, n.y + n.h, n.w, 20), parent=lane['cde']))
            else:
                items.append(fill_de('de2_ActivityFinalNode.xml', g, n.id, n.de, caption='%d,%d,%d,%d' % (n.x, n.y + n.h, n.w, 20), parent=lane['cde']))
        for f in self.flows:
            pts = f['pts'] or path_points(f['a'], f['b'])
            tname = 'de2_ControlFlowGuard.xml' if f['guard'] else 'de2_ControlFlow.xml'
            cap = f['cap'] or '%d,%d,%d,%d' % (pts[0][0] + 6, pts[0][1] + 2, 20, 0)
            items.append(fill_de(tname, conn_geom(pts), f['id'], f['de'], caption=cap, font=DEFAULT_FONT if f['guard'] else None))
        self.items = items
        return super().diagram_xml()


# ---------------------------------------------------------------------------------------------- Project
class Project:
    def __init__(self, name, seed=None):
        self.name = name
        self.ids = Ids(seed)
        self.id = self.ids.new()
        self.diagrams = []
        self._datatypes = {}

    def datatype(self, name):
        key = name
        if key not in self._datatypes:
            i = re.sub(r'[^A-Za-z0-9]', '_', name) + '_id'
            self._datatypes[key] = i
        return self._datatypes[key]

    def usecase_diagram(self, name):
        d = UseCaseDiagram(self, name); self.diagrams.append(d); return d

    def class_diagram(self, name):
        d = ClassDiagram(self, name); self.diagrams.append(d); return d

    def sequence_diagram(self, name, safe=False, strip_brackets=True):
        d = SequenceDiagram(self, name, safe, strip_brackets); self.diagrams.append(d); return d

    def activity_diagram(self, name, frame=None, safe=False):
        d = ActivityDiagram(self, name, frame, safe); self.diagrams.append(d); return d

    def xml(self):
        head = tpl('file_header.xml').rstrip('\n')
        parts = [head, '\t<uml:Model name="%s" xmi:id="%s">' % (esc(self.name), self.id)]
        seqs = [d for d in self.diagrams if isinstance(d, SequenceDiagram)]
        acts = [d for d in self.diagrams if isinstance(d, ActivityDiagram)]
        for d in self.diagrams:
            if d not in seqs and d not in acts:
                parts.append(ind(d.model_xml(), 2))
        if seqs:
            col = ('<ownedMember xmi:type="uml:Collaboration">\n\t<xmi:Extension extender="%s">\n\t\t<dummyModel value="true"/>\n'
                   '\t</xmi:Extension>\n' % EXT)
            col += ''.join(ind(d.behavior_xml(), 1) for d in seqs) + '</ownedMember>'
            parts.append(ind(col, 2))
            parts.append(ind(STEREO_XML.rstrip('\n'), 2))
        if acts:
            a = ('<ownedMember xmi:id="activity_id" xmi:type="uml:Activity">\n\t<xmi:Extension extender="%s">\n\t\t<diagram/>\n'
                 '\t</xmi:Extension>\n' % EXT)
            a += ''.join(ind(d.swimlane_xml(), 1) for d in acts) + ''.join(ind(d.edges_xml(), 1) for d in acts) + '</ownedMember>'
            parts.append(ind(a, 2))
        for name, i in self._datatypes.items():
            parts.append('\t\t<ownedMember name="%s" visibility="public" xmi:id="%s" xmi:type="uml:DataType"/>' % (esc(name), i))
        parts.append('\t</uml:Model>')
        for d in self.diagrams:
            parts.append(d.diagram_xml())
        parts.append('</xmi:XMI>')
        return '\n'.join(parts) + '\n'

    def write(self, path):
        txt = self.xml()
        os.makedirs(os.path.dirname(os.path.abspath(path)), exist_ok=True)
        with open(path, 'w', encoding='utf-8', newline='\n') as f:
            f.write(txt)
        return path
