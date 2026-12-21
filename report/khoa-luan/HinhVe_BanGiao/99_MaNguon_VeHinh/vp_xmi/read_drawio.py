# -*- coding: utf-8 -*-
"""Doc file draw.io (mxGraph) cua bao cao thanh dict don gian cho vpxmi."""
import base64
import re
import urllib.parse
import xml.etree.ElementTree as ET
import zlib


def _load_model(path):
    root = ET.parse(path).getroot()
    d = root.find('diagram') if root.tag == 'mxfile' else None
    name = d.get('name') if d is not None else ''
    if d is not None:
        gm = d.find('mxGraphModel')
        if gm is None:        # nen: base64 + raw deflate + url-encoding
            raw = base64.b64decode(d.text.strip())
            xml = urllib.parse.unquote(zlib.decompress(raw, -15).decode('utf-8'))
            gm = ET.fromstring(xml)
    else:
        gm = root if root.tag == 'mxGraphModel' else root.find('.//mxGraphModel')
    return name, gm


def _style(s):
    d = {}
    for part in (s or '').split(';'):
        if not part:
            continue
        k, _, v = part.partition('=')
        d[k] = v
    return d


def _geom(c):
    g = c.find('mxGeometry')
    if g is None:
        return None
    f = lambda k: float(g.get(k)) if g.get(k) not in (None, '') else None
    return dict(x=f('x'), y=f('y'), w=f('width'), h=f('height'))


def _cells(gm):
    return {c.get('id'): c for c in gm.iter('mxCell')}


def read_usecase(path):
    name, gm = _load_model(path)
    cells = _cells(gm)
    out = dict(name=name, system=None, actors=[], usecases=[], edges=[])
    for cid, c in cells.items():
        st = _style(c.get('style'))
        g = _geom(c)
        if c.get('vertex') == '1':
            item = dict(id=cid, name=(c.get('value') or '').replace('<br>', ' '), **g)
            if 'umlActor' in st.get('shape', '') or st.get('shape') == 'umlActor':
                out['actors'].append(item)
            elif st.get('ellipse') is not None or 'ellipse' in (c.get('style') or '').split(';')[0:1]:
                out['usecases'].append(item)
            elif st.get('fillColor'):
                item['fill'] = st.get('fillColor')
                out['system'] = out['system'] or item
        elif c.get('edge') == '1':
            lab = (c.get('value') or '').strip()
            low = lab.lower().replace(' ', '')
            if '<<include>>' in low or '&lt;&lt;include&gt;&gt;' in low:
                kind = 'include'
            elif '<<extend>>' in low or '&lt;&lt;extend&gt;&gt;' in low:
                kind = 'extend'
            elif st.get('endArrow') == 'block' and st.get('endFill') == '0':
                kind = 'generalization'
            else:
                kind = 'assoc'
            out['edges'].append(dict(id=cid, source=c.get('source'), target=c.get('target'), kind=kind, label=lab))
    # use case la hinh elip: phan loai lai theo style goc
    out['usecases'] = []
    for cid, c in cells.items():
        if c.get('vertex') == '1' and (c.get('style') or '').startswith('ellipse'):
            out['usecases'].append(dict(id=cid, name=(c.get('value') or ''), font=int(_style(c.get('style')).get('fontSize', 12)),
                                        fill=_style(c.get('style')).get('fillColor'), stroke=_style(c.get('style')).get('strokeColor'), **_geom(c)))
    fills = [_style(c.get('style')).get('fillColor') for c in cells.values() if (c.get('style') or '').startswith('ellipse')]
    out['fill'] = next((f for f in fills if f), '#7FCCEF')
    return out


def read_edges(cells, by_parent):
    """canh class/bang: nguon, dich, boi so (edgeLabel con), kieu mui ten (generalization / diamond), net dut, waypoint, cong thoat/vao."""
    edges = []
    for cid, c in cells.items():
        if c.get('edge') != '1':
            continue
        e = dict(id=cid, source=c.get('source'), target=c.get('target'), src_mult='', tgt_mult='', label='')
        for ch in by_parent.get(cid, []):
            g = ch.find('mxGeometry')
            pos = float(g.get('x')) if g is not None and g.get('x') else 0.0
            t = re.sub(r'<[^>]+>', '', (ch.get('value') or '')).strip()
            if pos < -0.3:
                e['src_mult'] = t
            elif pos > 0.3:
                e['tgt_mult'] = t
            else:
                e['label'] = t
        st = _style(c.get('style'))
        e['generalization'] = st.get('endArrow') == 'block' and st.get('endFill') == '0'
        e['aggregation'], e['diamond_end'] = 'none', None      # diamond o dau nao thi dau do la "toan the"
        for end, arrow, fillk in (('source', st.get('startArrow') or '', 'startFill'), ('target', st.get('endArrow') or '', 'endFill')):
            if arrow.startswith('diamond'):
                e['diamond_end'] = end
                e['aggregation'] = 'composite' if st.get(fillk) == '1' else 'shared'
        e['dashed'] = st.get('dashed') == '1'
        e['points'] = [(float(p.get('x')), float(p.get('y'))) for p in c.findall('mxGeometry/Array/mxPoint')
                       if p.get('x') is not None and p.get('y') is not None]
        f = lambda k: float(st[k]) if k in st else None
        e['exit'] = (f('exitX'), f('exitY')) if f('exitX') is not None and f('exitY') is not None else None
        e['entry'] = (f('entryX'), f('entryY')) if f('entryX') is not None and f('entryY') is not None else None
        edges.append(e)
    return edges


def _side(frac):
    """cong (fx, fy) tren mep hop -> huong: 'l','r','t','b'."""
    fx, fy = frac
    if fx <= 0.001:
        return 'l'
    if fx >= 0.999:
        return 'r'
    return 't' if fy <= 0.5 else 'b'


def route_edge(a, b, e):
    """toa do duong noi (tuyet doi) tu hop a (nguon) toi hop b (dich), truc giao: cong exit/entry + waypoint draw.io."""
    def port(box, frac, toward):
        if frac is not None:
            return (box['x'] + frac[0] * box['w'], box['y'] + frac[1] * box['h']), _side(frac)
        cx, cy = box['x'] + box['w'] / 2.0, box['y'] + box['h'] / 2.0
        dx, dy = toward[0] - cx, toward[1] - cy
        if abs(dx) * box['h'] >= abs(dy) * box['w']:
            return ((box['x'] + box['w'] if dx > 0 else box['x']), cy), ('r' if dx > 0 else 'l')
        return (cx, (box['y'] + box['h'] if dy > 0 else box['y'])), ('b' if dy > 0 else 't')
    via = e.get('points') or []
    ca = (a['x'] + a['w'] / 2.0, a['y'] + a['h'] / 2.0)
    cb = (b['x'] + b['w'] / 2.0, b['y'] + b['h'] / 2.0)
    p0, s0 = port(a, e.get('exit'), via[0] if via else cb)
    p1, s1 = port(b, e.get('entry'), via[-1] if via else ca)
    pts = [p0] + list(via) + [p1]
    out = [pts[0]]
    n = len(pts)
    horiz_prev = s0 in ('l', 'r')       # huong doan truoc (di ra khoi cong)
    for i in range(1, n):
        p, q = out[-1], pts[i]
        dx, dy = q[0] - p[0], q[1] - p[1]
        if abs(dx) > 1.0 and abs(dy) > 1.0:           # doan cheo -> chen goc vuong
            last = (i == n - 1)
            if i == 1 and n == 2:                       # khong waypoint: elbow theo 2 cong
                h0, h1 = s0 in ('l', 'r'), s1 in ('l', 'r')
                if h0 and h1:
                    mx = (p[0] + q[0]) / 2.0
                    out += [(mx, p[1]), (mx, q[1])]
                elif (not h0) and (not h1):
                    my = (p[1] + q[1]) / 2.0
                    out += [(p[0], my), (q[0], my)]
                elif h0:
                    out.append((q[0], p[1]))
                else:
                    out.append((p[0], q[1]))
            else:
                if last:
                    corner = (p[0], q[1]) if s1 in ('l', 'r') else (q[0], p[1])
                elif i == 1:
                    corner = (q[0], p[1]) if s0 in ('l', 'r') else (p[0], q[1])
                else:
                    corner = (q[0], p[1]) if not horiz_prev else (p[0], q[1])
                out.append(corner)
        out.append(q)
        horiz_prev = abs(out[-1][1] - out[-2][1]) < 1.0
    res = []                                            # bo diem trung, diem thang hang
    for p in out:
        if res and abs(res[-1][0] - p[0]) < 0.5 and abs(res[-1][1] - p[1]) < 0.5:
            continue
        res.append(p)
    return res


_ATTR = re.compile(r'^\s*([+\-#~]?)\s*([^:(]+?)\s*(?::\s*(.+))?$')
_OP = re.compile(r'^\s*([+\-#~]?)\s*([^(]+)\(([^)]*)\)\s*(?::\s*(.+))?$')


def read_classes(path):
    name, gm = _load_model(path)
    cells = _cells(gm)
    out = dict(name=name, classes=[], edges=[])
    by_parent = {}
    for cid, c in cells.items():
        by_parent.setdefault(c.get('parent'), []).append(c)
    for cid, c in cells.items():
        st = _style(c.get('style'))
        if c.get('vertex') == '1' and 'swimlane' in (c.get('style') or '').split(';')[0]:
            g = _geom(c)
            attrs, ops = [], []
            for ch in by_parent.get(cid, []):
                if ch.get('vertex') != '1':
                    continue
                t = (ch.get('value') or '').strip()
                if not t:
                    continue
                m = _OP.match(t)
                if m:
                    params = []
                    for p in [q.strip() for q in m.group(3).split(',') if q.strip()]:
                        pn, _, pt = p.partition(':')
                        params.append((pn.strip(), pt.strip()))
                    ops.append((m.group(1) or '+', m.group(2).strip(), (m.group(4) or '').strip(), params))
                else:
                    m = _ATTR.match(t)
                    attrs.append((m.group(1) or '-', m.group(2).strip(), (m.group(3) or '').strip()))
            out['classes'].append(dict(id=cid, name=c.get('value') or '', fill=st.get('fillColor', '#7FCCEF'),
                                       attrs=attrs, ops=ops, font=int(st.get('fontSize', 14)), **g))
    out['edges'] = read_edges(cells, by_parent)
    out['frames'] = [dict(text=re.sub(r'<[^>]+>', '', c.get('value')).strip(), **_geom(c)) for c in cells.values()
                     if c.get('vertex') == '1' and 'fillColor=none' in (c.get('style') or '') and 'strokeColor=#888888' in (c.get('style') or '')
                     and (c.get('value') or '').strip()]
    return out
