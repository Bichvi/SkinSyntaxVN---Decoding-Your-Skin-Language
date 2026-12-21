# -*- coding: utf-8 -*-
"""Doc so do activity (SVG matplotlib do gen_activity.py sinh ra, 03_SoDo_Activity_UseCase / 02_SoDo_Activity_QuyTrinh)
thanh du lieu: lanes, nodes (action/decision/initial/final/connector), edges (da noi tu cac doan thang + mui ten, kem guard).
Toa do giu nguyen don vi pt cua SVG.
read_activity(path) -> dict(lanes=[dict(name,x0,x1)], y0, y1, header_h, nodes=[...], edges=[...])
"""
import math
import re
import xml.etree.ElementTree as ET

NS = '{http://www.w3.org/2000/svg}'
NUM = re.compile(r'[-+]?\d*\.?\d+(?:e[-+]?\d+)?')


def _path(d):
    cmds, pts = [], []
    for m in re.finditer(r'([MLQCz])([^MLQCz]*)', d):
        c = m.group(1)
        nums = [float(x) for x in NUM.findall(m.group(2))]
        cmds.append(c)
        if c in 'ML':
            pts.append((nums[0], nums[1]))
        elif c == 'Q':
            pts.append((nums[2], nums[3]))
        elif c == 'C':
            pts.append((nums[4], nums[5]))
    return ''.join(cmds), pts


def _style(s):
    d = {}
    for p in (s or '').split(';'):
        if ':' in p:
            k, v = p.split(':', 1)
            d[k.strip()] = v.strip()
    return d


def _bbox(pts):
    xs, ys = [p[0] for p in pts], [p[1] for p in pts]
    return min(xs), min(ys), max(xs), max(ys)


def _near(a, b, t=0.35):
    return abs(a[0] - b[0]) <= t and abs(a[1] - b[1]) <= t


def _dist_pt_seg(p, a, b):
    ax, ay, bx, by = a[0], a[1], b[0], b[1]
    dx, dy = bx - ax, by - ay
    L = dx * dx + dy * dy
    t = 0 if L == 0 else max(0, min(1, ((p[0] - ax) * dx + (p[1] - ay) * dy) / L))
    return math.hypot(p[0] - (ax + t * dx), p[1] - (ay + t * dy))


def _dist_box(p, n):
    x0, y0, x1, y1 = n['bbox']
    dx = max(x0 - p[0], 0, p[0] - x1)
    dy = max(y0 - p[1], 0, p[1] - y1)
    return math.hypot(dx, dy)


def _texts(g):
    """cac dong text trong 1 nhom: (x, y, noi dung, bold, size)."""
    out = []
    for t in g.iter(NS + 'text'):
        st = _style(t.get('style'))
        f = st.get('font', '')
        size = float(re.search(r'([\d.]+)px', f).group(1)) if re.search(r'([\d.]+)px', f) else 11
        bold = f.startswith('700') or 'bold' in f
        if t.get('transform', '').startswith('translate'):
            n = NUM.findall(t.get('transform'))
            x, y = float(n[0]), float(n[1])
            anchor = 'start'
        else:
            x, y = float(t.get('x')), float(t.get('y'))
            anchor = st.get('text-anchor', 'start')
        out.append((x, y, (t.text or '').strip(), bold, size, anchor))
    return out


def read_activity(path):
    root = ET.parse(path).getroot()
    axes = None
    for g in root.iter(NS + 'g'):
        if g.get('id') == 'axes_1':
            axes = g
    nodes, frames, headers, segs, arrows, labels, tgroups = [], [], [], [], [], [], []
    for g in axes:
        gid = g.get('id', '')
        if gid.startswith('text_'):
            tgroups.append(g)
            continue
        paths = [p for p in g.findall(NS + 'path')]
        if gid.startswith('line2d_'):
            c, pts = _path(paths[0].get('d'))
            segs.append((pts[0], pts[1]))
            continue
        if not gid.startswith('patch_') or not paths:
            continue
        c, pts = _path(paths[0].get('d'))
        st = _style(paths[0].get('style'))
        fill, stroke = st.get('fill'), st.get('stroke')
        if len(paths) == 2:                     # mui ten: duong + tam giac
            c2, p2 = _path(paths[1].get('d'))
            arrows.append(dict(p0=pts[0], p1=pts[-1], tip=p2[1]))
        elif c.startswith('MLQLQLQLQ'):
            nodes.append(dict(kind='action', bbox=_bbox(pts), fill=fill))
        elif c == 'MLLLz' and stroke and fill != '#f5f5f5':
            nodes.append(dict(kind='decision', bbox=_bbox(pts), fill=fill))
        elif c == 'MLLLLz':
            frames.append(_bbox(pts))
        elif c == 'MLLLz' and fill == '#f5f5f5':
            headers.append(_bbox(pts))
        elif c.startswith('MC'):
            bb = _bbox(pts)
            cx, cy, r = (bb[0] + bb[2]) / 2, (bb[1] + bb[3]) / 2, (bb[2] - bb[0]) / 2
            if fill == '#ffffff' and stroke == '#333333':
                nodes.append(dict(kind='connector', bbox=bb, fill='#ffffff'))
            elif fill == '#ffffff':
                nodes.append(dict(kind='finalring', bbox=bb, fill='#ffffff'))
            else:
                nodes.append(dict(kind='dot', bbox=bb, fill='#000000'))
    # initial / final: cham den nam trong vong trang = final
    rings = [n for n in nodes if n['kind'] == 'finalring']
    final = []
    for n in nodes:
        if n['kind'] == 'dot':
            cx, cy = (n['bbox'][0] + n['bbox'][2]) / 2, (n['bbox'][1] + n['bbox'][3]) / 2
            ring = next((r for r in rings if r['bbox'][0] <= cx <= r['bbox'][2] and r['bbox'][1] <= cy <= r['bbox'][3]), None)
            if ring is not None:
                ring['kind'] = 'final'
                n['kind'] = 'drop'
            else:
                n['kind'] = 'initial'
    nodes = [n for n in nodes if n['kind'] != 'drop']
    for n in nodes:
        n['text'] = []
    # --- lanes
    frames.sort()
    lanes = []
    for fr in frames:
        hd = next((h for h in headers if abs(h[0] - fr[0]) < 1 and abs(h[2] - fr[2]) < 1), None)
        lanes.append(dict(name='', x0=fr[0], x1=fr[2], hdr=hd))
    y0 = min(f[1] for f in frames) if frames else 0
    y1 = max(f[3] for f in frames) if frames else 0
    hh = (headers[0][3] - headers[0][1]) if headers else 24
    # --- text
    for g in tgroups:
        ts = _texts(g)
        if not ts:
            continue
        has_patch = g.find(NS + 'g') is not None
        if has_patch:
            rp = g.find(NS + 'g').find(NS + 'path')
            _, pp = _path(rp.get('d'))
            labels.append(dict(rect=_bbox(pp), text=' '.join(t[2] for t in ts)))
            continue
        x, y, _, bold, size, anchor = ts[0]
        if bold and size > 10:         # ten lane
            for ln in lanes:
                if ln['x0'] <= x <= ln['x1']:
                    ln['name'] = ' '.join(t[2] for t in ts)
            continue
        if bold and size <= 9:         # chu cai connector
            n = min((n for n in nodes if n['kind'] == 'connector'), key=lambda n: _dist_box((x, y - 3), n), default=None)
            if n is not None:
                n['text'].append(ts[0][2])
            continue
        # text cua node: dong dau (baseline) nam trong bbox node
        cand = [n for n in nodes if n['kind'] in ('action', 'decision') and n['bbox'][0] - 2 <= x <= n['bbox'][2] + 2 and n['bbox'][1] - 2 <= y <= n['bbox'][3] + 2]
        if not cand:
            cand = [min((n for n in nodes if n['kind'] in ('action', 'decision')), key=lambda n: _dist_box((x, y), n), default=None)]
            cand = [c for c in cand if c is not None]
        if cand:
            cand[0]['text'].append(' '.join(t[2] for t in ts))
    for n in nodes:
        n['text'] = ' '.join(n['text']).strip()
    # --- canh: noi cac doan thang voi mui ten
    used = set()
    edges = []
    by_start = {}
    for a in arrows:
        by_start.setdefault((round(a['p0'][0], 1), round(a['p0'][1], 1)), []).append(a)
    for key, grp in by_start.items():
        pred = [i for i, s in enumerate(segs) if i not in used and _near(s[1], key, 0.4)]
        for k, a in enumerate(grp):
            pts = [a['p0'], a['tip']]
            if k < len(pred):
                i = pred[k]
                used.add(i)
                pts = [segs[i][0], segs[i][1]] + pts[1:]
                cur = segs[i][0]
                while True:
                    pp = [j for j, s in enumerate(segs) if j not in used and _near(s[1], cur, 0.4)]
                    if not pp:
                        break
                    used.add(pp[0])
                    cur = segs[pp[0]][0]
                    pts = [cur] + pts
            edges.append(dict(pts=pts, label='', label_rect=None))
    # mui ten khong duong dan: bo, duong dan chua duoc dung: tru khi la doan roi
    # --- nhan canh
    for lb in labels:
        c = ((lb['rect'][0] + lb['rect'][2]) / 2, (lb['rect'][1] + lb['rect'][3]) / 2)
        best, bd = None, 1e9
        for e in edges:
            d = min(_dist_pt_seg(c, e['pts'][i], e['pts'][i + 1]) for i in range(len(e['pts']) - 1))
            if d < bd:
                best, bd = e, d
        if best is not None and bd < 30:
            best['label'] = (best['label'] + ' ' + lb['text']).strip()
            best['label_rect'] = lb['rect']
    # --- dau/cuoi canh -> node
    real = [n for n in nodes]
    for i, n in enumerate(real):
        n['i'] = i
    for e in edges:
        a = min(real, key=lambda n: _dist_box(e['pts'][0], n))
        b = min(real, key=lambda n: _dist_box(e['pts'][-1], n))
        e['src'], e['dst'] = a['i'], b['i']
        e['bad'] = _dist_box(e['pts'][0], a) > 6 or _dist_box(e['pts'][-1], b) > 6
    return dict(lanes=lanes, y0=y0, y1=y1, header_h=hh, nodes=nodes, edges=edges, unused_segments=len(segs) - len(used))


if __name__ == '__main__':
    import sys
    d = read_activity(sys.argv[1])
    print([(l['name'], round(l['x0']), round(l['x1'])) for l in d['lanes']], d['y0'], d['y1'])
    for n in d['nodes']:
        print(n['i'], n['kind'], [round(v) for v in n['bbox']], n['text'][:60])
    for e in d['edges']:
        print(e['src'], '->', e['dst'], e['label'], 'BAD' if e['bad'] else '', len(e['pts']))
    print('unused', d['unused_segments'])
