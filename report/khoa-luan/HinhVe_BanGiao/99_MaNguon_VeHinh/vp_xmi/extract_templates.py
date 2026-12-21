"""Trich cac khoi XML mau tu file xuat cua Visual Paradigm (vp_mau.xmi) ra thu muc templates/.
Chay mot lan: python -X utf8 extract_templates.py [duong_dan_vp_mau.xmi]
Cac khoi duoc chep NGUYEN VAN (giu nguyen phan xmi:Extension cua VP); vpxmi.py chi thay id, geometry, subject, mau, ten.
"""
import os, re, sys

SRC = sys.argv[1] if len(sys.argv) > 1 else r'D:\vp_mau.xmi'
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'templates')
os.makedirs(OUT, exist_ok=True)
lines = open(SRC, encoding='utf-8').read().split('\n')

def diagram_range(dtype):
    s = next(i for i, l in enumerate(lines) if l.startswith('\t<uml:Diagram ') and f'diagramType="{dtype}"' in l)
    e = next(i for i in range(s, len(lines)) if lines[i].startswith('\t</uml:Diagram>'))
    return s, e

def elements(dtype):
    """Tra ve list (shape_type, start, end) cua cac DiagramElement trong 1 diagram."""
    s, e = diagram_range(dtype)
    res = []
    i = s
    while i < e:
        if lines[i].startswith('\t\t\t<uml:DiagramElement '):
            m = re.search(r'preferredShapeType="([^"]+)"', lines[i])
            j = next(k for k in range(i, e) if lines[k].startswith('\t\t\t</uml:DiagramElement>'))
            res.append((m.group(1), i, j))
            i = j
        i += 1
    return res

log = []
def save(name, a, b, note):
    txt = '\n'.join(lines[a:b + 1]) + '\n'
    open(os.path.join(OUT, name), 'w', encoding='utf-8', newline='\n').write(txt)
    log.append(f'{name}\tlines {a+1}-{b+1}\t{note}')

# --- dau diagram (thuoc tinh + properties) cho 4 loai
for dtype in ['UseCaseDiagram', 'ClassDiagram', 'InteractionDiagram', 'ActivityDiagram']:
    s, e = diagram_range(dtype)
    h_end = next(i for i in range(s, e) if lines[i].strip() == '<uml:Diagram.element>')
    save(f'diagram_head_{dtype}.xml', s, h_end, f'{dtype} header + properties')

def first(dtype, shape, pred=None):
    for (sh, a, b) in elements(dtype):
        if sh == shape and (pred is None or pred('\n'.join(lines[a:b + 1]))):
            return a, b
    raise KeyError((dtype, shape))

jobs = [
    ('de_Actor.xml', 'UseCaseDiagram', 'Actor', None),
    ('de_UseCase.xml', 'UseCaseDiagram', 'UseCase', None),
    ('de_System.xml', 'UseCaseDiagram', 'System', None),
    ('de_Association_simple.xml', 'UseCaseDiagram', 'Association', None),
    ('de_Class.xml', 'ClassDiagram', 'Class', lambda t: 'Cr:241,152,163' in t),
    ('de_Association_roleAB.xml', 'ClassDiagram', 'Association', lambda t: 'ahasRoleAShape value="true"' in t),
    ('de_Generalization.xml', 'ClassDiagram', 'Generalization', None),
    ('de_Activation.xml', 'InteractionDiagram', 'Activation', None),
    ('de_InteractionLifeLine.xml', 'InteractionDiagram', 'InteractionLifeLine', None),
    ('de_Message.xml', 'InteractionDiagram', 'Message', None),
    ('de_InitialNode.xml', 'ActivityDiagram', 'InitialNode', None),
    ('de_ActivityAction.xml', 'ActivityDiagram', 'ActivityAction', None),
    ('de_DecisionNode.xml', 'ActivityDiagram', 'DecisionNode', None),
    ('de_ActivityFinalNode.xml', 'ActivityDiagram', 'ActivityFinalNode', None),
    ('de_ControlFlow.xml', 'ActivityDiagram', 'ControlFlow', None),
    ('de_Activity.xml', 'ActivityDiagram', 'Activity', None),
]
for name, dt, sh, pred in jobs:
    a, b = first(dt, sh, pred)
    save(name, a, b, f'{dt}/{sh}')

# Dependency (dung lam co so cho Include/Extend): nam o Component/Composite diagram
for dt in ['ComponentDiagram', 'DeploymentDiagram', 'CompositeStructureDiagram']:
    try:
        a, b = first(dt, 'Dependency'); save('de_Dependency.xml', a, b, f'{dt}/Dependency'); break
    except KeyError:
        pass

# header toan file (XMI root + Documentation + project Extension) den truoc <uml:Model
m = next(i for i, l in enumerate(lines) if l.startswith('\t<uml:Model '))
save('file_header.xml', 0, m - 1, 'XMI header (Documentation + project Extension)')
open(os.path.join(OUT, '_SOURCES.txt'), 'w', encoding='utf-8').write('Nguon: %s\n' % SRC + '\n'.join(log) + '\n')
print('\n'.join(log))
