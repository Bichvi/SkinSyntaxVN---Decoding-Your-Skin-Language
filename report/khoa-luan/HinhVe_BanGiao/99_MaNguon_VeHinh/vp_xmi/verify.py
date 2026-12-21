# -*- coding: utf-8 -*-
"""Kiem tra file xmi sinh ra: XML hop le, id duy nhat, moi tham chieu tro dung, so sanh cau truc voi file mau VP,
dem shape/connector theo diagram. Chay: python -X utf8 verify.py <file.xmi> [vp_mau.xmi]"""
import collections
import sys
import xml.etree.ElementTree as ET

XMI = '{http://schema.omg.org/spec/XMI/2.1}'
UML = '{http://schema.omg.org/spec/UML/2.0}'
REF_ATTRS = ['subject', 'client', 'supplier', 'source', 'target', 'general', 'addition', 'extendedCase', 'type',
             'association', 'represents', 'receiveEvent', 'sendEvent', 'covered', 'message', 'idref']


def local(t):
    return t.split('}')[-1]


def load(path):
    return ET.parse(path).getroot()


def check_refs(root):
    ids = collections.Counter(e.get(XMI + 'id') for e in root.iter() if e.get(XMI + 'id'))
    dup = [i for i, n in ids.items() if n > 1]
    bad = []
    nref = 0
    for e in root.iter():
        for a, v in e.attrib.items():
            la = a.replace(XMI, '')
            if la in ('type', 'idref') and a.startswith(XMI) and la == 'type':
                continue      # xmi:type
            if la not in REF_ATTRS:
                continue
            if la == 'type' and (v in ('false', 'true') or local(e.tag) not in ('ownedAttribute', 'ownedEnd', 'ownedParameter')):
                continue
            nref += 1
            if v not in ids:
                bad.append((local(e.tag), la, v))
        if local(e.tag) == 'activation' and e.get(XMI + 'value'):
            nref += 1
            if e.get(XMI + 'value') not in ids:
                bad.append(('activation', 'xmi:value', e.get(XMI + 'value')))
    return ids, dup, bad, nref


def signature(root):
    sig = collections.defaultdict(lambda: [set(), set(), 0])
    for e in root.iter():
        tag = local(e.tag)
        k = e.get(XMI + 'type') or e.get('preferredShapeType') or e.get('diagramType') or ''
        key = (tag, k)
        s = sig[key]
        s[0] |= {a.replace(XMI, 'xmi:') for a in e.attrib}
        s[1] |= {local(c.tag) for c in e}
        s[2] += 1
    return sig


def diagram_counts(root):
    res = []
    for d in root.iter(UML + 'Diagram'):
        shapes = conns = 0
        kinds = collections.Counter()
        for de in d.iter(UML + 'DiagramElement'):
            kinds[de.get('preferredShapeType')] += 1
            if ';' in de.get('geometry', ''):
                conns += 1
            else:
                shapes += 1
        res.append((d.get('diagramType'), d.get('name'), shapes, conns, dict(kinds)))
    return res


def seq_checks(root):
    """moi message: du sendEvent/receiveEvent (la EventOccurrence), moi su kien co the tro ve message, activation ton tai."""
    ids = {e.get(XMI + 'id'): e for e in root.iter() if e.get(XMI + 'id')}
    for it in root.iter('ownedBehavior'):
        if it.get(XMI + 'type') != 'uml:Interaction':
            continue
        msgs = [m for m in it.findall('message')]
        evs = {e.get(XMI + 'id'): e for e in it.iter('fragment') if e.get(XMI + 'type') == 'uml:EventOccurrence'}
        lls = [l for l in it.findall('lifeline')]
        kinds = collections.Counter(((m.find('signature').get(XMI + 'type') if m.find('signature') is not None else '?') + ('/self' if m.find('.//type') is not None and m.find('.//type').get(XMI + 'value') == 'self' else '')) for m in msgs)
        miss = [m.get(XMI + 'id') for m in msgs if m.get('sendEvent') not in evs or m.get('receiveEvent') not in evs]
        orphan = [i for i, e in evs.items() if e.get('message') not in {m.get(XMI + 'id') for m in msgs}]
        cf = [f for f in it.iter('fragment') if f.get(XMI + 'type') == 'uml:CombinedFragment']
        nested = sum(1 for f in cf for o in f.findall('ownedMember') for g in o.findall('fragment') if g.get(XMI + 'type') == 'uml:CombinedFragment')
        print('  Interaction %r: lifeline %d, message %d %s, event %d, combined fragment %d (long nhau: %d), message thieu event: %d, event mo coi: %d'
              % (it.get('name'), len(lls), len(msgs), dict(kinds), len(evs), len(cf), nested, len(miss), len(orphan)))


def main(out, samples=('D:/vp_mau.xmi', 'D:/vp_mau2.xmi')):
    root = load(out)
    print('XML parse: OK, root =', local(root.tag))
    ids, dup, bad, nref = check_refs(root)
    print('xmi:id: %d, trung: %d %s' % (len(ids), len(dup), dup[:5]))
    print('tham chieu da kiem: %d, hong: %d' % (nref, len(bad)))
    for b in bad[:20]:
        print('  BAD', b)
    print('--- shape / connector theo diagram')
    for r in diagram_counts(root):
        print(' ', r[0], '|', r[1], '| shapes', r[2], '| connectors', r[3], '|', r[4])
    print('--- sequence')
    seq_checks(root)
    so = signature(root)
    ss = collections.defaultdict(lambda: [set(), set(), 0])
    for smp in samples:
        for k, (a_, c_, n_) in signature(load(smp)).items():
            ss[k][0] |= a_
            ss[k][1] |= c_
            ss[k][2] += n_
    print('--- so sanh cau truc voi file mau (khoa = tag + xmi:type/shapeType)')
    ndiff = 0
    for key in sorted(so):
        a_o, c_o, n = so[key]
        if key[1] == '' and key[0] in ('Extension', 'properties', 'Model'):
            continue      # khoi cau hinh VP: chi so sanh khi can
        if key not in ss:
            if key[1]:
                print('  [KHONG CO TRONG MAU] %s %s (x%d) attrs=%s children=%s' % (key[0], key[1], n, sorted(a_o), sorted(c_o)))
                ndiff += 1
            continue
        a_s, c_s, _ = ss[key]
        extra_a, extra_c = a_o - a_s, c_o - c_s
        miss_a, miss_c = a_s - a_o, c_s - c_o
        if extra_a or extra_c or miss_a or miss_c:
            ndiff += 1
            print('  [KHAC] %s %s (x%d): thua attr %s, thua con %s | thieu attr %s, thieu con %s' % (
                key[0], key[1], n, sorted(extra_a), sorted(extra_c), sorted(miss_a), sorted(miss_c)))
    print('so khoa co khac biet:', ndiff)


if __name__ == '__main__':
    main(sys.argv[1], tuple(sys.argv[2:]) or ('D:/vp_mau.xmi', 'D:/vp_mau2.xmi'))
