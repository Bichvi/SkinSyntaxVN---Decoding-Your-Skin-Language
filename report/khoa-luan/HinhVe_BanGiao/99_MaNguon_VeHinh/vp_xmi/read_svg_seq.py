# -*- coding: utf-8 -*-
"""Doc so do sequence do ban giao (SVG tu 04_SoDo_Sequence) thanh du lieu: lifeline, message (so thu tu + ten),
combined fragment (long nhau) voi operand + guard, ghi chu. Dung de dung lai sequence trong VP dung nhu hinh.

read_sequence(svg_path) -> dict(lifelines=[(ten, kind, x)], events=[...da sap xep theo y...], notes=[(x,y,text)])
events: ('msg', y, x_src, x_dst, number, text, kind)  kind: call|reply|self
        ('fbegin', y, x0, x1, operator, guard0) | ('sep', y, guard) | ('fend', y)
"""
import html
import re

KIND_BY_ELLIPSE = {(10, 10): 'actor', (19, 19): 'boundary', (20, 25): 'control', (18, 24): 'entity'}
NUM = re.compile(r'^(\d+(?:\.\d+)*)[.:]\s*(.*)$', re.S)


def _attrs(tag):
    return dict(re.findall(r'([\w:-]+)="([^"]*)"', tag))


def read_sequence(path):
    s = open(path, encoding='utf-8').read()
    els = []
    for m in re.finditer(r'<(line|polygon|rect|ellipse|text|polyline)\b([^>]*?)(/>|>(.*?)</text>)', s, re.S):
        a = _attrs(m.group(2))
        a['_tag'] = m.group(1)
        if m.group(1) == 'text':
            a['_txt'] = html.unescape(m.group(4) or '')
        els.append(a)
    f = lambda a, k: float(a[k])

    # ---- lifeline: duong doc xam
    xs = sorted(f(a, 'x1') for a in els if a['_tag'] == 'line' and a.get('stroke') == '#777777')
    ell = [a for a in els if a['_tag'] == 'ellipse']
    names = {}
    for a in els:
        if a['_tag'] == 'text' and a.get('font-size') == '16':
            names[round(f(a, 'x'))] = a['_txt']
    lifelines = []
    for x in xs:
        kind = 'lifeline'
        for e in ell:
            if abs(f(e, 'cx') - x) <= 15:
                kind = KIND_BY_ELLIPSE.get((round(f(e, 'rx')), round(f(e, 'ry'))), 'lifeline')
                break
        lifelines.append((names[round(x)], kind, x))
    y_end = max(f(a, 'y2') for a in els if a['_tag'] == 'line' and a.get('stroke') == '#777777')

    # ---- khung (combined fragment)
    frames = [dict(x=f(a, 'x'), y=f(a, 'y'), w=f(a, 'width'), h=f(a, 'height')) for a in els
              if a['_tag'] == 'rect' and a.get('fill') == 'none' and a.get('stroke-width') == '1.4']
    seps = [a for a in els if a['_tag'] == 'line' and a.get('stroke-dasharray') == '7 5']
    guards = [a for a in els if a['_tag'] == 'text' and a.get('font-size') == '11']
    events = []
    for fr in frames:
        mine = sorted(f(a, 'y1') for a in seps if abs(f(a, 'x1') - fr['x']) < 1 and fr['y'] < f(a, 'y1') < fr['y'] + fr['h'])
        bounds = [fr['y']] + mine + [fr['y'] + fr['h']]
        gtxt = []
        for i in range(len(bounds) - 1):
            lines = [a['_txt'] for a in guards if abs(f(a, 'x') - (fr['x'] + 6)) < 1 and bounds[i] < f(a, 'y') < bounds[i + 1]]
            gtxt.append(' '.join(lines))
        events.append(('fbegin', fr['y'], fr['x'], fr['x'] + fr['w'], 'alt', gtxt[0]))
        for y, g in zip(mine, gtxt[1:]):
            events.append(('sep', y, g, fr['y']))
        events.append(('fend', fr['y'] + fr['h']))

    # ---- message: theo thu tu trong file
    i, n = 0, len(els)
    pending_skip = False
    cur = None
    msgs = []
    while i < n:
        a = els[i]
        if a['_tag'] == 'line' and a.get('stroke') == '#222222' and a.get('stroke-width') == '1.2' and a.get('stroke-dasharray') != '7 5' and f(a, 'y1') > 125:
            x1, y1, x2, y2 = f(a, 'x1'), f(a, 'y1'), f(a, 'x2'), f(a, 'y2')
            if abs(y1 - y2) < 0.01 and not pending_skip:
                cur = dict(y=y1, x1=x1, x2=x2, dash=bool(a.get('stroke-dasharray')), self=False, text=[])
                msgs.append(cur)
            elif abs(x1 - x2) < 0.01:              # doan doc -> message tu goi
                cur['self'] = True
                pending_skip = True
            elif pending_skip:                     # doan ngang tro ve
                pending_skip = False
                cur['x2'] = x2
        elif a['_tag'] == 'text' and a.get('font-size') == '12' and a.get('font-weight') == 'normal' and cur is not None and f(a, 'y') < y_end + 1:
            cur['text'].append(a['_txt'])
        i += 1
    lx = [l[2] for l in lifelines]
    nearest = lambda x: min(lx, key=lambda v: abs(v - x))
    for m in msgs:
        txt = ' '.join(m['text'])
        mm = NUM.match(txt)
        num, name = (mm.group(1), mm.group(2)) if mm else ('', txt)
        if m['self']:
            kind, xs_, xd_ = 'self', nearest(m['x1'] - 5), nearest(m['x1'] - 5)
        else:
            kind = 'reply' if m['dash'] else 'call'
            xs_, xd_ = nearest(m['x1']), nearest(m['x2'])
        events.append(('msg', m['y'], xs_, xd_, num, name, kind))

    # ---- ghi chu: text (cung font 12) nam duoi lifeline
    notes = [(f(a, 'x'), f(a, 'y'), a['_txt']) for a in els
             if a['_tag'] == 'text' and a.get('font-size') == '12' and f(a, 'y') > y_end + 5]
    order = {'fbegin': 0, 'sep': 1, 'msg': 2, 'fend': 3}
    events.sort(key=lambda e: (e[1], order[e[0]]))
    return dict(lifelines=lifelines, events=events, notes=notes, y_end=y_end)


if __name__ == '__main__':
    import sys
    d = read_sequence(sys.argv[1])
    for l in d['lifelines']:
        print(l)
    for e in d['events']:
        print(e)
    for n in d['notes']:
        print(n)
