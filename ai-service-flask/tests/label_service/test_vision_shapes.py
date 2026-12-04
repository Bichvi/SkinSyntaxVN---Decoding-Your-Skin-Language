import base64
import json
from types import SimpleNamespace

import pytest

from label_service import vision
from label_service.service import LabelAnalyzeService, parse_request


def label(monkeypatch, **fields):
    monkeypatch.setenv('GROQ_API_KEY', 'fixture-only')
    payload = {'is_label': False, 'product_name': 'Cosmetic', 'brand': '',
               'product_type': 'serum', 'ingredients_text': None, **fields}
    response = json.dumps({'choices': [{'message': {'content': json.dumps(payload)}}]})
    return vision.read_label(b'\x89PNGfixture', 'image/png', providers=['groq'],
                             transport=lambda *_: (200, response))


def analyze(lt):
    req = parse_request({'image_b64': base64.b64encode(b'\x89PNGfixture').decode(),
                         'image_mime': 'image/png'}, max_image_bytes=1000)
    service = LabelAnalyzeService(cart_service=SimpleNamespace(), vision=lambda *_a, **_k: lt)
    return service.analyze(req)


def test_cosmetic_without_inci_is_not_provider_failure(monkeypatch):
    lt = label(monkeypatch, image_kind='cosmetic', text_status='no_inci')
    assert analyze(lt)['status'] == 'not_label'


def test_blurred_label_is_unreadable_not_provider_failure(monkeypatch):
    lt = label(monkeypatch, is_label=True, text_status='unreadable')
    assert analyze(lt)['status'] == 'unreadable'


def test_unidentified_blur_cannot_be_declared_outside_cosmetics(monkeypatch):
    lt = label(monkeypatch, product_name='', brand='', image_kind='other', text_status='no_inci')
    assert analyze(lt)['status'] == 'unreadable'


def test_water_is_outside_cosmetics_even_when_provider_omits_scope(monkeypatch):
    lt = label(monkeypatch, product_name='Purified Drinking Water', brand='Aquafina')
    out = analyze(lt)
    assert out['status'] == 'out_of_scope'
    assert 'mỹ phẩm' in out['summary_vi']
    assert out['skin_fit']['verdict'] == 'unknown'


def test_partial_transcription_is_preserved_without_fit_claim(monkeypatch):
    lt = label(monkeypatch, is_label=True, image_kind='cosmetic', text_status='partial',
               ingredients_text='Aqua, Glycerin, Niacinamide')
    out = analyze(lt)
    assert out['status'] == 'unreadable'
    assert out['ingredients']['raw_text'] == lt.ingredients_text
    assert out['skin_fit']['verdict'] == 'unknown'
