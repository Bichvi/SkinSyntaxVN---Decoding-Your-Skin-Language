# -*- coding: utf-8 -*-
"""Sinh TOAN BO so do cua bao cao thanh file XMI cho Visual Paradigm 10.
Chay: python -X utf8 build_all.py
Ket qua (../../11_VisualParadigm/): 01_UseCase.xmi, 02_Activity.xmi, 03_Sequence.xmi, 04_Domain.xmi, 05_CSDL.xmi,
SkinSyntaxVN_TatCa_SoDo.xmi va build_all_log.txt (danh sach so do, file nguon, loi).
Ten so do trong VP theo dung danh so Google Docs: "Hình 4.6 Sơ đồ activity UC01 Đăng ký tài khoản (phần 1)".
"""
import glob
import json
import os
import re
import sys
import unicodedata

import read_drawio
import read_svg_act
import read_svg_seq
import vpxmi
from vpxmi import Project, vp_color, path_points

HERE = os.path.dirname(os.path.abspath(__file__))
BASE = os.path.abspath(os.path.join(HERE, '..', '..'))
OUT = os.path.join(BASE, '11_VisualParadigm')
LOG = []          # (nhom, ten so do, nguon, ghi chu)
FAIL = []


def rel(path):
    return os.path.relpath(path, BASE).replace('\\', '/')


def slug(s):
    s = s.replace('đ', 'd').replace('Đ', 'D')
    s = unicodedata.normalize('NFD', s)
    s = ''.join(c for c in s if unicodedata.category(c) != 'Mn')
    return re.sub(r'[^A-Za-z0-9]+', '_', s).strip('_').lower()


SPECS = json.load(open(os.path.join(BASE, '99_MaNguon_VeHinh', 'specs_act.json'), encoding='utf-8'))
SPEC_BY_SLUG = {slug(s['name']): s['name'] for s in SPECS}


def uc_title(code_us, fname):
    """tieu de co dau cua UC: khop phan tieu de trong ten file voi ten trong specs_act.json."""
    m = re.search(r'_' + re.escape(code_us) + r'_(.+?)(?:_phan\d)?(?:_KhachHang)?\.(?:svg|drawio)$', fname)
    t = slug(m.group(1)) if m else ''
    return SPEC_BY_SLUG.get(t) or SPEC_BY_SLUG.get(t.replace('_khachhang', '')) or (m.group(1).replace('_', ' ') if m else code_us)


# ------------------------------------------------------------------------------------------------ use case
UC_FILES = [
    ('Hình 4.1 Sơ đồ use case tổng quát của hệ thống SkinSyntaxVN', 'Hinh_3.7_So_do_use_case_tong_quat_cua_he_thong_SkinSyntaxVN_bo_UC13_sua_include.drawio'),
    ('Hình 4.2 Sơ đồ use case phân rã của Khách vãng lai', 'Hinh_3.8_So_do_use_case_phan_ra_cua_Khach_vang_lai_bo_UC02.drawio'),
    ('Hình 4.3 Sơ đồ use case phân rã của Khách hàng', 'Hinh_3.9_So_do_use_case_phan_ra_cua_Khach_hang_bo_UC13.drawio'),
    ('Hình 4.4 Sơ đồ use case phân rã của Nhân viên', 'Hinh_3.10_So_do_use_case_phan_ra_cua_Nhan_vien.drawio'),
    ('Hình 4.5 Sơ đồ use case phân rã của Quản trị viên', 'Hinh_3.11_So_do_use_case_phan_ra_cua_Quan_tri_vien.drawio'),
]


def add_usecase(p, name, path):
    src = read_drawio.read_usecase(path)
    color = vp_color(src['fill'])
    d = p.usecase_diagram(name)
    s = src['system']
    # VP tu dat ten khung he thong cach mep tren ~70 px, nen noi khung len tren de ten khong bi use case che
    SYS_TOP_PAD = 30
    sysm = d.add_system(s['name'], s['x'], s['y'] - SYS_TOP_PAD, s['w'], s['h'] + SYS_TOP_PAD,
                        color=vp_color(s.get('fill') or '#7FCCEF')) if s else None
    shapes = {}
    for a in src['actors']:
        cx, cy = a['x'] + a['w'] / 2.0, a['y'] + a['h'] / 2.0
        shapes[a['id']] = d.add_actor(a['name'], int(cx - 15), int(cy - 30))
    for u in src['usecases']:
        shapes[u['id']] = d.add_usecase(u['name'], u['x'], u['y'], u['w'], u['h'], system=sysm, color=color, font=u.get('font', 14))
    skipped = 0
    for e in src['edges']:
        a, b = shapes.get(e['source']), shapes.get(e['target'])
        if a is None or b is None:
            skipped += 1
            continue
        if e['kind'] in ('include', 'extend'):
            getattr(d, 'add_' + e['kind'])(a, b, label=e['label'] or None)
        elif e['kind'] == 'assoc':
            d.add_assoc(a, b)
        else:
            d.add_generalization(a, b)
    note = '%d actor, %d use case, %d quan he' % (len(src['actors']), len(src['usecases']), len(src['edges']) - skipped)
    if skipped:
        note += ' (BO QUA %d canh khong du dau mut)' % skipped
    return note


def build_usecases(p, grp='01_UseCase'):
    for name, fn in UC_FILES:
        path = os.path.join(BASE, '01_SoDo_UseCase', fn)
        try:
            note = add_usecase(p, name, path)
            LOG.append((grp, name, rel(path), note))
        except Exception as ex:
            FAIL.append((grp, name, rel(path), repr(ex)))


# ------------------------------------------------------------------------------------------------ activity
def newest(files):
    return max(files, key=os.path.getmtime)


def pick_activity_files(code_us):
    """tat ca phan (phan1, phan2...) cua 1 UC; moi phan chon ban moi nhat (mtime).
    Neu da co ban gop lien khoi (gen_activity_gop.py -> GopLienKhoi/) thi dung 1 so do do thay cho cac phan."""
    gop = glob.glob(os.path.join(BASE, '03_SoDo_Activity_UseCase', 'GopLienKhoi', '*_activity_%s_*.svg' % code_us))
    if gop:
        return [(0, newest(gop), len(gop))]
    files = glob.glob(os.path.join(BASE, '03_SoDo_Activity_UseCase', '*_activity_%s_*.svg' % code_us))
    parts = {}
    for f in files:
        m = re.search(r'_phan(\d)', f)
        parts.setdefault(int(m.group(1)) if m else 0, []).append(f)
    return [(k, newest(v), len(v)) for k, v in sorted(parts.items())]


def act_from_drawio(path):
    """so do activity ve bang draw.io (lane*/lh* + node co id + canh co waypoint) -> cung dang dict voi read_svg_act."""
    name, gm = read_drawio._load_model(path)
    cells = {c.get('id'): c for c in gm.iter('mxCell')}
    G = lambda c: read_drawio._geom(c)
    lanes, nodes, idx = [], [], {}
    for cid, c in cells.items():
        if re.match(r'lane\d+$', cid or ''):
            g = G(c)
            lanes.append(dict(id=cid[4:], x0=g['x'], x1=g['x'] + g['w'], y0=g['y'], y1=g['y'] + g['h'], name='', hdr=None))
    lanes.sort(key=lambda l: l['x0'])
    for ln in lanes:
        h = cells.get('lh' + ln['id'])
        ln['name'] = (h.get('value') or '') if h is not None else ''
        hh = G(h)['h'] if h is not None else 40
    for cid, c in cells.items():
        if c.get('vertex') != '1' or re.match(r'(lane|lh)\d+$', cid or ''):
            continue
        st = read_drawio._style(c.get('style'))
        g = G(c)
        s0 = (c.get('style') or '').split(';')[0]
        txt = re.sub(r'<[^>]+>', ' ', (c.get('value') or '').replace('<br>', ' ')).strip()
        if 'rhombus' in s0:
            kind = 'decision'
        elif 'endState' in (c.get('style') or ''):
            kind = 'final'
        elif s0 == 'ellipse':
            kind = 'initial'
        else:
            kind = 'action'
        n = dict(kind=kind, bbox=(g['x'], g['y'], g['x'] + g['w'], g['y'] + g['h']), text=txt, fill=st.get('fillColor'), i=len(nodes), cid=cid)
        idx[cid] = n['i']
        nodes.append(n)
    edges = []
    for cid, c in cells.items():
        if c.get('edge') != '1':
            continue
        a, b = idx.get(c.get('source')), idx.get(c.get('target'))
        if a is None or b is None:
            continue
        st = read_drawio._style(c.get('style'))
        na, nb = nodes[a], nodes[b]
        via = [(float(p.get('x')), float(p.get('y'))) for p in c.findall('.//mxPoint') if p.get('x') and p.get('as') != 'sourcePoint' and p.get('as') != 'targetPoint']

        def port(n, kx, ky, toward):
            x0, y0, x1, y1 = n['bbox']
            if st.get(kx) is not None and st.get(ky) is not None:
                return (x0 + float(st[kx]) * (x1 - x0), y0 + float(st[ky]) * (y1 - y0))
            cx, cy = (x0 + x1) / 2, (y0 + y1) / 2
            sh = vpxmi.Shape('n', 0, 0, x0, y0, x1 - x0, y1 - y0, 'rect')
            return vpxmi.clip(sh, *toward)
        p0 = port(na, 'exitX', 'exitY', via[0] if via else ((nb['bbox'][0] + nb['bbox'][2]) / 2, (nb['bbox'][1] + nb['bbox'][3]) / 2))
        p1 = port(nb, 'entryX', 'entryY', via[-1] if via else ((na['bbox'][0] + na['bbox'][2]) / 2, (na['bbox'][1] + na['bbox'][3]) / 2))
        lab = (c.get('value') or '').strip()
        edges.append(dict(pts=[p0] + via + [p1], label=re.sub(r'<[^>]+>', '', lab), label_rect=None, src=a, dst=b, bad=False))
    for c in cells.values():     # nhan canh tach roi (edgeLabel con cua canh)
        if c.get('vertex') == '1' and 'edgeLabel' in (c.get('style') or ''):
            par = cells.get(c.get('parent'))
            if par is not None and par.get('edge') == '1':
                for e in edges:
                    pass
    for ln in lanes:
        ln['x0'], ln['x1'] = ln['x0'], ln['x1']
    return dict(lanes=lanes, y0=lanes[0]['y0'], y1=lanes[0]['y1'], header_h=hh, nodes=nodes, edges=edges, unused_segments=0)


def add_activity(p, name, data, scale=1.25, blue=True):
    d = p.activity_diagram(name)
    S, X0, Y0 = scale, 40, 40
    lanes = data['lanes']
    ox, oy = lanes[0]['x0'], data['y0']
    H = int((data['y1'] - data['y0']) * S)
    ws = []
    for i, ln in enumerate(lanes):
        w = int((ln['x1'] - ln['x0']) * S)
        ws.append((ln['name'] or ('Lane %d' % (i + 1)), w + (10 if i == len(lanes) - 1 else 0)))
    d.set_swimlanes(X0, Y0, 24, H, ws)
    X = lambda x: X0 + (x - ox) * S
    Y = lambda y: Y0 + (y - oy) * S
    nmap = {}
    for n in data['nodes']:
        x0, y0, x1, y1 = n['bbox']
        cx = (x0 + x1) / 2
        lane = 0
        for i, ln in enumerate(lanes):
            if ln['x0'] - 1 <= cx <= ln['x1'] + 1:
                lane = i
        k = n['kind']
        if k == 'action':
            m = d.add_action(n['text'], int(X(x0)), int(Y(y0)), max(40, int((x1 - x0) * S)), max(30, int((y1 - y0) * S)), lane)
        elif k == 'decision':
            m = d.add_decision(int(X(x0)), int(Y(y0)), lane, max(30, int((x1 - x0) * S)), max(24, int((y1 - y0) * S)))
        elif k == 'initial':
            m = d.add_initial(int(X(cx)) - 10, int(Y((y0 + y1) / 2)) - 10, lane, 20, 20)
        elif k == 'final':
            m = d.add_final(int(X(cx)) - 10, int(Y((y0 + y1) / 2)) - 10, lane, 20, 20)
        else:        # connector A/B: ActivityAction nho, nen trang
            m = d.add_action(n['text'], int(X(cx)) - 11, int(Y((y0 + y1) / 2)) - 11, 22, 22, lane)
            m.color = vpxmi.WHITE
        nmap[n['i']] = m
    dropped = 0
    for e in data['edges']:
        if e.get('bad') or e['src'] not in nmap or e['dst'] not in nmap:
            dropped += 1
            continue
        pts = [(int(round(X(x))), int(round(Y(y)))) for x, y in e['pts']]
        cap = None
        if e.get('label') and e.get('label_rect'):
            r = e['label_rect']
            cap = '%d,%d,%d,%d' % (X(r[0]), Y(r[1]), max(int((r[2] - r[0]) * S), int(len(e['label']) * 6.2)), max(15, int((r[3] - r[1]) * S)))
        elif e.get('label'):
            mx, my = pts[len(pts) // 2]
            cap = '%d,%d,%d,15' % (mx + 4, my + 2, int(len(e['label']) * 6.4) + 8)
        d.add_flow(nmap[e['src']], nmap[e['dst']], e.get('label', ''), pts, cap=cap)
    return '%d lane, %d node, %d canh%s' % (len(lanes), len(data['nodes']), len(data['edges']) - dropped, ' (BO QUA %d canh)' % dropped if dropped else '')


ACT_UCS = ['UC01', 'UC03', 'UC07', 'UC02', 'UC10', 'UC12_3', 'UC14', 'UC16_1', 'UC16_4', 'UC17', 'UC19', 'UC21', 'UC24', 'UC25',
           'UC28_2', 'UC29_1', 'UC33_2', 'UC35_1', 'UC41_1', 'UC43_1', 'UC43_2', 'UC43_3']

QT = [  # (ten so do, file nguon svg/drawio trong 02_SoDo_Activity_QuyTrinh)
    ('Hình 3.12 Sơ đồ activity quy trình đặt hàng và thanh toán', 'Hinh_3.12_So_do_activity_dat_hang_va_thanh_toan_xanh.svg'),
    ('Hình 3.13 Sơ đồ activity quy trình tư vấn và đặt hàng qua chatbot', 'Hinh_3.13_So_do_activity_tu_van_va_dat_hang_qua_chatbot_xanh.svg'),
    ('Hình 3.14 Sơ đồ activity quy trình phân tích giỏ hàng', 'Hinh_3.14_So_do_activity_phan_tich_gio_hang.svg'),
    ('Hình 3.15 Sơ đồ activity quy trình tạo video Syna - KOC ảo', 'Hinh_3.15_So_do_activity_tao_video_Syna_KOC_ao.svg'),
    ('Sơ đồ activity quy trình xác nhận đơn hàng', 'Hinh_QT_xac_nhan_don_hang.drawio'),
]


def build_activities(p, grp='02_Activity'):
    for i, code in enumerate(ACT_UCS):
        no = '4.%d' % (6 + i)
        files = pick_activity_files(code)
        if not files:
            FAIL.append((grp, 'Hình %s %s' % (no, code), '', 'khong tim thay file SVG'))
            continue
        for part, f, nvar in files:
            fn = os.path.basename(f)
            title = uc_title(code, fn)
            name = 'Hình %s Sơ đồ activity %s %s' % (no, code.replace('_', '.'), title)
            if len(files) > 1:
                name += ' (phần %d)' % part
            try:
                note = add_activity(p, name, read_svg_act.read_activity(f))
                LOG.append((grp, name, rel(f), note + ('; %d ban, lay ban moi nhat' % nvar if nvar > 1 else '')))
            except Exception as ex:
                FAIL.append((grp, name, rel(f), repr(ex)))
    for name, fn in QT:
        f = os.path.join(BASE, '02_SoDo_Activity_QuyTrinh', fn)
        try:
            if fn.endswith('.drawio'):
                note = add_activity(p, name, act_from_drawio(f), scale=1.0)
            else:
                note = add_activity(p, name, read_svg_act.read_activity(f))
            LOG.append((grp, name, rel(f), note))
        except Exception as ex:
            FAIL.append((grp, name, rel(f), repr(ex)))


# ------------------------------------------------------------------------------------------------ sequence
def add_sequence(p, name, path):
    src = read_svg_seq.read_sequence(path)
    d = p.sequence_diagram(name)
    ll = {}
    for nm, kind, x in src['lifelines']:
        ll[x] = d.add_lifeline(nm, kind, x=x)
    nmsg = 0
    for ev in src['events']:
        if ev[0] == 'msg':
            _, y, xs, xd, num, text, kind = ev
            d.add_message(ll[xs], ll[xd], text, y=y, number=num, kind=kind)
            nmsg += 1
        elif ev[0] == 'fbegin':
            d.begin_fragment(ev[4], y=ev[1], x0=ev[2], x1=ev[3])
            d.begin_operand(ev[5], y=ev[1])
        elif ev[0] == 'sep':
            d.begin_operand(ev[2], y=ev[1])
        else:
            d.end_fragment(y=ev[1])
    ny = int(src['y_end']) + 35
    for x, y, text in src['notes']:
        d.add_note(text, int(x), ny, max(200, int(len(text) * 7.2) + 20), 24)
        ny += 34
    nf = sum(1 for e in src['events'] if e[0] == 'fbegin')
    return '%d lifeline, %d message, %d fragment, %d ghi chu' % (len(src['lifelines']), nmsg, nf, len(src['notes']))


def pick_sequence(code_us):
    files = glob.glob(os.path.join(BASE, '04_SoDo_Sequence', '*_sequence_%s_*.svg' % code_us))
    kh = [f for f in files if f.endswith('_KhachHang.svg')]
    return (kh[0] if kh else newest(files)) if files else None, len(files)


def build_sequences(p, grp='03_Sequence'):
    for i, code in enumerate(ACT_UCS):
        no = '4.%d' % (28 + i)
        f, nvar = pick_sequence(code)
        if not f:
            FAIL.append((grp, 'Hình %s %s' % (no, code), '', 'khong tim thay file SVG'))
            continue
        fn = os.path.basename(f)
        name = 'Hình %s Sơ đồ sequence %s %s' % (no, code.replace('_', '.'), uc_title(code, fn))
        try:
            note = add_sequence(p, name, f)
            LOG.append((grp, name, rel(f), note + ('; %d ban, chon %s' % (nvar, 'KhachHang' if f.endswith('_KhachHang.svg') else 'moi nhat') if nvar > 1 else '')))
        except Exception as ex:
            FAIL.append((grp, name, rel(f), repr(ex)))
    f = os.path.join(BASE, '04_SoDo_Sequence', 'Hinh_5.2_So_do_sequence_dat_hang_qua_chatbot.svg')
    name = 'Hình 5.2 Sơ đồ sequence đặt hàng qua chatbot'
    if os.path.exists(f):
        try:
            LOG.append((grp, name, rel(f), add_sequence(p, name, f)))
        except Exception as ex:
            FAIL.append((grp, name, rel(f), repr(ex)))
    else:
        FAIL.append((grp, name, '', 'khong co SVG'))


# ------------------------------------------------------------------------------------------------ domain / CSDL
GROUPS = ['Tài khoản và phân quyền', 'Sản phẩm và danh mục', 'Giỏ hàng, đơn hàng và khuyến mãi', 'Hồ sơ da và quét nhãn',
          'Tồn kho theo lô', 'Đánh giá và chăm sóc khách hàng', 'Chatbot Syna', 'Livestream', 'Xem video và phần thưởng',
          'Syna - KOC ảo', 'Hành vi và tìm kiếm']
KEYS = ['01_tk', '02_sp', '03_dh', '04_da', '05_kho', '06_cskh', '07_bot', '08_live', '09_thuong', '10_syna', '11_hv']


def read_frames(cells):
    """khung nhom xam tren so do tong the: vertex fillColor=none + strokeColor=#888888, co tieu de."""
    fr = []
    for c in cells.values():
        st = c.get('style') or ''
        if c.get('vertex') == '1' and 'fillColor=none' in st and 'strokeColor=#888888' in st and (c.get('value') or '').strip():
            g = read_drawio._geom(c)
            fr.append(dict(text=re.sub(r'<[^>]+>', '', c.get('value')).strip(), x=g['x'], y=g['y'], w=g['w'], h=g['h']))
    return fr


STATS = []   # (nhom, ten hinh, composite, dashed, canh co waypoint, so khung)


def add_classes(p, name, data, blue_all=False, grp=''):
    d = p.class_diagram(name)
    shapes = {}
    for c in data['classes']:
        col = vpxmi.BLUE if blue_all else vp_color(c['fill'])
        shapes[c['id']] = d.add_class(c['name'], c['attrs'], c['ops'], c['x'], c['y'], c['w'], c['h'], color=col, font=c.get('font', 14))
    skipped = 0
    ncomp = ndash = npts = 0
    boxes = {c['id']: c for c in data['classes']}
    for e in data['edges']:
        a, b = shapes.get(e['source']), shapes.get(e['target'])
        if a is None or b is None:
            skipped += 1
            continue
        pts = read_drawio.route_edge(boxes[e['source']], boxes[e['target']], e)
        npts += 1 if e['points'] else 0
        if e['generalization']:
            d.add_generalization(a, b, points=pts)
        else:
            agg = e['aggregation']
            # dau kim cuong o dau nao thi dau do la "toan the"; end kieu "bo phan" (dau doi dien) mang aggregation
            ag_a = agg if e['diamond_end'] == 'target' else 'none'
            ag_b = agg if e['diamond_end'] == 'source' else 'none'
            ncomp += agg == 'composite'
            d.add_class_assoc(a, b, e['src_mult'], e['tgt_mult'], name_a='', name_b=e['label'], aggregation_a=ag_a,
                              aggregation_b=ag_b, points=pts, dashed=e['dashed'])
            ndash += bool(e['dashed'])
    nfr = 0
    if vpxmi.ENABLE_GROUP_FRAMES:
        for fr in data.get('frames', []):
            d.add_frame(fr['text'], fr['x'], fr['y'], fr['w'], fr['h'])
            nfr += 1
    STATS.append((grp, name, ncomp, ndash, npts, nfr, len(data['edges']) - skipped))
    return '%d lop/bang, %d quan he, %d thuoc tinh%s' % (len(data['classes']), len(data['edges']) - skipped,
                                                      sum(len(c['attrs']) for c in data['classes']), ' (BO QUA %d)' % skipped if skipped else '')


def read_csdl(path):
    """bang CSDL: swimlane = bang, con = 'ten (PK)  <font>Kieu</font>'; canh co edgeLabel con (boi so)."""
    name, gm = read_drawio._load_model(path)
    cells = {c.get('id'): c for c in gm.iter('mxCell')}
    kids = {}
    for c in cells.values():
        kids.setdefault(c.get('parent'), []).append(c)
    out = dict(name=name, classes=[], edges=[])
    for cid, c in cells.items():
        if c.get('vertex') == '1' and (c.get('style') or '').startswith('swimlane'):
            g = read_drawio._geom(c)
            st = read_drawio._style(c.get('style'))
            attrs = []
            for ch in kids.get(cid, []):
                if ch.get('vertex') != '1':
                    continue
                raw = ch.get('value') or ''
                typ = re.search(r'<font[^>]*>(.*?)</font>', raw)
                txt = re.sub(r'<[^>]+>', '', raw.replace('&nbsp;', ' ')).strip()
                typ = typ.group(1).strip() if typ else ''
                nm = txt[:len(txt) - len(typ)].strip() if typ and txt.endswith(typ) else txt
                if nm:
                    attrs.append(('-', nm, typ))
            out['classes'].append(dict(id=cid, name=c.get('value') or '', fill='#7FCCEF', attrs=attrs, ops=[],
                                       font=int(st.get('fontSize', 14)), **g))
    out['edges'] = read_drawio.read_edges(cells, kids)
    out['frames'] = read_frames(cells)
    return out


def pick_variant(folder, stem):
    cand = [f for f in glob.glob(os.path.join(BASE, '10_SoDo_Domain_CSDL', folder, stem + '*.drawio'))
            if os.path.basename(f)[:-7] in (stem, stem + '_xanh')]
    xan = [f for f in cand if f.endswith('_xanh.drawio')]
    return xan[0] if xan else (newest(cand) if cand else None)


def build_domain(p, grp='04_Domain'):
    items = [('Hình 4.72 Sơ đồ domain tổng thể', 'SoDo_Domain_00_TongThe')]
    for i, (g, k) in enumerate(zip(GROUPS, KEYS)):
        items.append(('Hình 4.%d Sơ đồ domain phân rã %s' % (73 + i, g), 'SoDo_Domain_' + k))
    for name, stem in items:
        f = pick_variant('Domain', stem)
        if not f:
            FAIL.append((grp, name, '', 'khong tim thay drawio'))
            continue
        try:
            LOG.append((grp, name, rel(f), add_classes(p, name, read_drawio.read_classes(f), grp=grp)))
        except Exception as ex:
            FAIL.append((grp, name, rel(f), repr(ex)))


def build_csdl(p, grp='05_CSDL'):
    items = [('Hình 4.84 Sơ đồ CSDL tổng thể', 'SoDo_CSDL_00_TongThe')]
    for i, (g, k) in enumerate(zip(GROUPS, KEYS)):
        items.append(('Hình 4.%d Sơ đồ CSDL phân rã %s' % (85 + i, g), 'SoDo_CSDL_' + k))
    for name, stem in items:
        f = pick_variant('CSDL', stem)
        if not f:
            FAIL.append((grp, name, '', 'khong tim thay drawio'))
            continue
        try:
            LOG.append((grp, name, rel(f), add_classes(p, name, read_csdl(f), blue_all=True, grp=grp)))
        except Exception as ex:
            FAIL.append((grp, name, rel(f), repr(ex)))


# ------------------------------------------------------------------------------------------------ main
GROUP_FUNCS = [('01_UseCase', build_usecases), ('02_Activity', build_activities), ('03_Sequence', build_sequences),
               ('04_Domain', build_domain), ('05_CSDL', build_csdl)]


def main():
    os.makedirs(OUT, exist_ok=True)
    total = Project('SkinSyntaxVN - Tất cả sơ đồ', seed=20261301)
    for i, (grp, fn) in enumerate(GROUP_FUNCS):
        p = Project('SkinSyntaxVN - ' + grp, seed=20261310 + i)
        fn(p, grp)
        path = p.write(os.path.join(OUT, grp + '.xmi'))
        print(path, os.path.getsize(path), len(p.diagrams), 'so do')
    LOG.clear()
    FAIL.clear()
    STATS_KEEP = list(STATS)
    for grp, fn in GROUP_FUNCS:       # file tong: chay lai de LOG/FAIL khong bi nhan doi
        fn(total, grp)
    path = total.write(os.path.join(OUT, 'SkinSyntaxVN_TatCa_SoDo.xmi'))
    print(path, os.path.getsize(path), len(total.diagrams), 'so do')
    with open(os.path.join(OUT, 'build_all_log.txt'), 'w', encoding='utf-8') as f:
        for r in LOG:
            f.write('[OK] %s | %s | %s | %s\n' % r)
        f.write('--- THONG KE so do lop (composite / net dut / canh co waypoint / khung nhom / tong canh) ---'+chr(10))
        for r in STATS_KEEP:
            f.write('[CLS] %s | %s | composite=%d | dashed=%d | waypoint_edges=%d | frames=%d | edges=%d' % r + chr(10))
        for r in FAIL:
            f.write('[LOI] %s | %s | %s | %s\n' % r)
    print('OK: %d, loi: %d' % (len(LOG), len(FAIL)))
    for r in FAIL:
        print('  LOI', r)


if __name__ == '__main__':
    main()
