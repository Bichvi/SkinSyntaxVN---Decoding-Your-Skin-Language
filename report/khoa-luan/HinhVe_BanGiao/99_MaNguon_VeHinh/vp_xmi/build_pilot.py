# -*- coding: utf-8 -*-
"""Sinh file thu nghiem 4 loai so do (use case, class, sequence, activity) cho Visual Paradigm.
Chay: python -X utf8 build_pilot.py
Ket qua: ../../11_VisualParadigm/ThuNghiem_4_loai_so_do.xmi  (day du)
         ../../11_VisualParadigm/ThuNghiem_4_loai_so_do_co_ban.xmi (bo combined fragment + swimlane, phong khi VP khong nhan)
"""
import os
import sys

import read_drawio
import vpxmi
from vpxmi import Project, vp_color

HERE = os.path.dirname(os.path.abspath(__file__))
BASE = os.path.abspath(os.path.join(HERE, '..', '..'))          # .../HinhVe_BanGiao
OUT = os.path.join(BASE, '11_VisualParadigm')
UC_SRC = os.path.join(BASE, '01_SoDo_UseCase', 'Hinh_3.8_So_do_use_case_phan_ra_cua_Khach_vang_lai_bo_UC02.drawio')
CLS_SRC = os.path.join(BASE, '10_SoDo_Domain_CSDL', 'Domain', 'SoDo_Domain_01_tk_xanh.drawio')

SEQ_SRC = os.path.join(BASE, '04_SoDo_Sequence', 'Hinh_4.1_So_do_sequence_UC01_Dang_ky_tai_khoan.svg')

def build_usecase(p, safe):
    src = read_drawio.read_usecase(UC_SRC)
    color = vp_color(src['fill'])
    d = p.usecase_diagram('UC phân rã Khách vãng lai')
    s = src['system']
    sysm = d.add_system(s['name'], s['x'], s['y'], s['w'], s['h'], color=vp_color(s.get('fill') or '#7FCCEF'))
    shapes = {}
    for a in src['actors']:     # actor VP 30x60, can giua theo tam actor draw.io
        cx, cy = a['x'] + a['w'] / 2.0, a['y'] + a['h'] / 2.0
        shapes[a['id']] = d.add_actor(a['name'], int(cx - 15), int(cy - 30))
    for u in src['usecases']:
        shapes[u['id']] = d.add_usecase(u['name'], u['x'], u['y'], u['w'], u['h'], system=sysm, color=color, font=u.get('font', 14))
    for e in src['edges']:
        a, b = shapes[e['source']], shapes[e['target']]
        if e['kind'] in ('include', 'extend'):
            getattr(d, 'add_' + e['kind'])(a, b, label=e['label'] or None)
        elif e['kind'] == 'assoc':
            d.add_assoc(a, b)
        else:
            d.add_generalization(a, b)
    return d, src


def build_class(p, safe):
    src = read_drawio.read_classes(CLS_SRC)
    d = p.class_diagram('Domain tài khoản')
    shapes = {}
    for c in src['classes']:
        shapes[c['id']] = d.add_class(c['name'], c['attrs'], c['ops'], c['x'], c['y'], c['w'], c['h'],
                                      color=vp_color(c['fill']), font=c.get('font', 14))
    for e in src['edges']:
        a, b = shapes[e['source']], shapes[e['target']]
        if e['generalization']:
            d.add_generalization(a, b)
        else:
            d.add_class_assoc(a, b, e['src_mult'], e['tgt_mult'], name_a='', name_b=e['label'],
                              aggregation_a='none', aggregation_b=e['aggregation'])
    return d, src


def build_sequence(p, safe=False):
    """Hinh 4.1 (UC01 Dang ky tai khoan) day du: 5 lifeline (actor, 2 boundary, control, entity), 33 message,
    3 combined fragment alt LONG NHAU, 2 ghi chu; them 1 cap create/reply 'demo create()' o cuoi."""
    import read_svg_seq
    src = read_svg_seq.read_sequence(SEQ_SRC)
    d = p.sequence_diagram('Sequence UC01 Đăng ký tài khoản')
    ll = {}
    for name, kind, x in src['lifelines']:
        ll[x] = d.add_lifeline(name, kind, x=x)
    for ev in src['events']:
        if ev[0] == 'msg':
            _, y, xs, xd, num, text, kind = ev
            d.add_message(ll[xs], ll[xd], text, y=y, number=num, kind=kind)
        elif ev[0] == 'fbegin':
            d.begin_fragment(ev[4], y=ev[1], x0=ev[2], x1=ev[3])
            d.begin_operand(ev[5], y=ev[1])
        elif ev[0] == 'sep':
            d.begin_operand(ev[2], y=ev[1])
        else:
            d.end_fragment(y=ev[1])
    # (helper add_create_message van co trong vpxmi; ban chinh thuc khong chen demo)
    ny = int(src['y_end']) + 35
    for x, y, text in src['notes']:
        d.add_note(text, int(x), ny, 760, 24)
        ny += 34
    return d


# ---- activity: Hinh 3.16 phan 1 (UC01) - toa do lay tu SVG matplotlib (don vi pt), nhan he so S va dich (X0, Y0)
S, X0, Y0 = 1.25, 40, 40


def _X(x):
    return X0 + (x - 8.424) * S


def _Y(y):
    return Y0 + (y - 8.424) * S


def build_activity(p, safe=False):
    d = p.activity_diagram('Activity UC01 Đăng ký tài khoản (phần 1)')
    hh = 24
    laneW = (303.264 - 8.424) * S
    H = (687.8196 - 8.424) * S
    d.set_swimlanes(X0, Y0, hh, int(H), [('Khách vãng lai', int(laneW)), ('Hệ thống', int(laneW) + 10)])

    def box(lane, x0, y0, x1, y1, text):
        return d.add_action(text, int(_X(x0)), int(_Y(y0)), int((x1 - x0) * S), int((y1 - y0) * S), lane)

    def dia(lane, cx, cy):
        w, h = 29.5 * S, 21.1 * S
        return d.add_decision(int(_X(cx) - w / 2), int(_Y(cy) - h / 2), lane, int(w), int(h))

    ini = d.add_initial(int(_X(80.028)) - 10, int(_Y(51.39)), 0, 20, 20)
    a1 = box(0, 12.636, 77.50, 147.42, 114.57, 'Khách vãng lai chọn “Đăng ký” ở trang chủ')
    a2 = box(1, 307.476, 125.52, 442.26, 209.76,
             'Hệ thống hiển thị form đăng ký gồm ho_ten, email, mat_khau, gioi_tinh, nam_sinh, captcha và Điều khoản và bảo mật')
    mg = dia(0, 80.028, 229.13)
    a3 = box(0, 12.636, 248.51, 147.42, 309.16, 'Khách vãng lai nhập thông tin và tích vào ô Điều khoản và bảo mật')
    a4 = box(0, 12.636, 320.11, 147.42, 357.18, 'Khách vãng lai bấm “Gửi mã OTP”')
    a5 = box(1, 307.476, 368.13, 442.26, 428.78, 'Hệ thống kiểm tra thông tin, captcha, email trùng rồi gửi mã OTP qua email')
    d1 = dia(1, 374.868, 455.74)
    a6 = box(1, 454.896, 468.37, 564.408, 517.23, 'Hệ thống hiển thị lỗi tương ứng từng trường hợp')
    d2 = dia(1, 374.868, 557.67)
    a7 = box(1, 454.896, 570.30, 564.408, 619.16, 'Hệ thống báo không gửi được mã và cho phép gửi lại')
    # diem noi sang trang khac A, B: VP khong co "off-page connector" trong mau -> dung 1 ActivityAction nho, nen trang
    cA = d.add_action('A', int(_X(591.786)) - 11, int(_Y(652.02)) - 11, 22, 22, 1)
    cB = d.add_action('B', int(_X(80.028)) - 11, int(_Y(652.02)) - 11, 22, 22, 0)
    cA.color = cB.color = vpxmi.WHITE

    P = lambda *pts: [(int(round(_X(x))), int(round(_Y(y)))) for x, y in pts]
    d.add_flow(ini, a1, points=P((80.028, 66.55), (80.028, 77.50)))
    d.add_flow(a1, a2, points=P((80.028, 114.57), (80.028, 120.04), (374.868, 120.04), (374.868, 125.52)))
    d.add_flow(a2, mg, points=P((374.868, 209.76), (374.868, 215.23), (80.028, 215.23), (80.028, 220.71)))
    d.add_flow(mg, a3, points=P((80.028, 237.56), (80.028, 248.51)))
    d.add_flow(a3, a4, points=P((80.028, 309.16), (80.028, 320.11)))
    d.add_flow(a4, a5, points=P((80.028, 357.18), (80.028, 362.65), (374.868, 362.65), (374.868, 368.13)))
    d.add_flow(a5, d1, points=P((374.868, 428.78), (374.868, 445.21)))
    d.add_flow(d1, a6, '[Thông tin không hợp lệ]', P((389.61, 455.74), (509.652, 455.74), (509.652, 468.37)),
               cap='%d,%d,%d,15' % (_X(392.6), _Y(432), 150))
    d.add_flow(d1, d2, '[Ngược lại]', P((374.868, 466.27), (374.868, 547.14)),
               cap='%d,%d,%d,15' % (_X(380), _Y(509), 72))
    d.add_flow(a6, mg, points=P((564.408, 492.80), (591.786, 492.80), (591.786, 229.13), (94.78, 229.13)))
    d.add_flow(d2, a7, '[Không gửi được email chứa mã OTP]', P((389.61, 557.67), (509.652, 557.67), (509.652, 570.30)),
               cap='%d,%d,%d,30' % (_X(392.6), _Y(523), 175))
    d.add_flow(a7, mg, points=P((564.408, 594.73), (591.786, 594.73), (591.786, 229.13), (94.78, 229.13)))
    d.add_flow(d2, cB, '[Ngược lại]', P((374.868, 568.20), (374.868, 633.91), (80.028, 633.91), (80.028, 644.86)),
               cap='%d,%d,%d,15' % (_X(380), _Y(611), 72))
    d.add_flow(cA, mg, points=P((591.786, 644.86), (591.786, 229.13), (94.78, 229.13)))
    return d


def build(path, safe=False):
    p = Project('SkinSyntaxVN - Thử nghiệm 4 loại sơ đồ', seed=20261207)
    info = {}
    info['uc'] = build_usecase(p, safe)
    info['cls'] = build_class(p, safe)
    if not safe:
        build_sequence(p)
        build_activity(p)
    p.write(path)
    return p, info


if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    f1 = os.path.join(OUT, 'ThuNghiem_4_loai_so_do.xmi')
    f2 = os.path.join(OUT, 'ThuNghiem_4_loai_so_do_co_ban.xmi')    # chi use case + class (da nhap duoc)
    build(f1, safe=False)
    build(f2, safe=True)
    print(f1, os.path.getsize(f1))
    print(f2, os.path.getsize(f2))
