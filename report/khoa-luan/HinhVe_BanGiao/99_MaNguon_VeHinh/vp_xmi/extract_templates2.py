# -*- coding: utf-8 -*-
"""Trich them khoi DiagramElement NGUYEN VAN tu D:/vp_mau2.xmi (mau do nguoi dung ve/chinh trong VP 10)."""
import os, re, sys
SRC = sys.argv[1] if len(sys.argv) > 1 else 'D:/vp_mau2.xmi'
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'templates')
WANT = {  # ten file -> xmi:id cua DiagramElement trong vp_mau2.xmi
    'de2_InteractionActor.xml': 'NNQyDwfVnJudJTuv',
    'de2_InteractionLifeLine.xml': 'kMYhnhxHytn2MsR6',
    'de2_Activation.xml': 'bIgZ_EWGAqBwAQ1U',
    'de2_Message.xml': 'IWYZ_EWGAqBwAQ1.',
    'de2_CombinedFragment.xml': '.wcl_EWGAqBwARDl',
    'de2_InteractionOperand.xml': 'OIcl_EWGAqBwARDq',
    'de2_Note.xml': '.UE1_EWGAqBwARI4',
    'de2_ActivitySwimlane2.xml': '4CFx_EWGAqBwAQqv',
    'de2_ActivityPartitionHeader.xml': 'IiFx_EWGAqBwAQqz',
    'de2_ActivitySwimlane2Compartment.xml': 'QSFx_EWGAqBwAQq3',
    'de2_ActivityAction.xml': 'YTrx_EWGAqBwAQr2',
    'de2_InitialNode.xml': 'mWWJ_EWGAqBwAQt3',
    'de2_DecisionNode.xml': 'ryQJ_EWGAqBwAQsq',
    'de2_ActivityFinalNode.xml': 'ZRGJ_EWGAqBwAQtr',
    'de2_ControlFlow.xml': '1Tzx_EWGAqBwAQrt',
    'de2_ControlFlowGuard.xml': '.qQJ_EWGAqBwAQs7',
}
lines = open(SRC, encoding='utf-8').read().split('\n')
for fn, did in WANT.items():
    start = None
    for i, l in enumerate(lines):
        if '<uml:DiagramElement ' in l and 'xmi:id="%s"' % did in l:
            start = i
            break
    assert start is not None, did
    j = start
    while '</uml:DiagramElement>' not in lines[j]:
        j += 1
    open(os.path.join(OUT, fn), 'w', encoding='utf-8', newline='\n').write('\n'.join(lines[start:j + 1]) + '\n')
    print(fn, j - start + 1, 'dong')
