"""Regression contracts for audited storefront advice; no external model or database writes."""
import re
from types import SimpleNamespace

import pytest

from agent_graph.grounding import reply
from agent_graph.graph import build_graph, run_turn
from agent_graph.state import ConvState
from agent_graph.tools import ToolContext
from fakes import FakePhp, ScriptedChatModel, ScriptedRouter

CATEGORY = 'Serum / Tinh Chất'


@pytest.mark.parametrize('brand,message', [
    ('Cocoon', 'Gợi ý cho tui 3 sản phẩm serum Cocoon phù hợp với da mặt'),
    ('Simple', 'Gợi ý cho tui 3 sản phẩm serum simple phù hợp với da mặt'),
])
def test_requested_brand_never_fills_with_other_brands(brand, message):
    rows = [dict(product(1), brand=brand), dict(product(2), brand='Naruko'), dict(product(3), brand='Neogen')]
    out = reply(ctx(rows, {'skin_type': 'Da dầu'}), message, [])
    assert [p['id'] for p in out['cards']] == ['1']
    assert '1/3' in out['text'] and brand in out['text']


def test_known_requested_brand_with_no_eligible_stock_does_not_leak_other_brands():
    rows = [dict(product(1), brand='Cocoon')]
    out = reply(ctx(rows, {'skin_type': 'Da dầu'}, requested_brands=['Simple']), 'Gợi ý 3 serum Simple', [])
    assert out['cards'] == [] and '0/3' in out['text'] and 'Simple' in out['text']


def test_latest_brand_overrides_previous_brand_without_assistant_mentions():
    rows = [dict(product(1), brand='Simple'), dict(product(2), brand='Cocoon')]
    recent = [{'role': 'user', 'content': 'Gợi ý 3 serum Simple'}, {'role': 'assistant', 'content': 'Cocoon và Simple'}]
    out = reply(ctx(rows, {'skin_type': 'Da dầu'}), 'Gợi ý 3 serum Cocoon', recent)
    assert [p['id'] for p in out['cards']] == ['2']


def test_brand_name_is_a_whole_phrase_and_supports_punctuation():
    rows = [dict(product(1), brand='La Roche-Posay'), dict(product(2), brand='Simple')]
    out = reply(ctx(rows, {'skin_type': 'Da dầu'}), 'Gợi ý 3 serum la roche posay', [])
    assert [p['id'] for p in out['cards']] == ['1']
    out = reply(ctx(rows, {'skin_type': 'Da dầu'}), 'Gợi ý 3 serum simplest', [])
    assert len(out['cards']) == 2


def product(pid, **changes):
    return dict(id=str(pid), name=f'Serum {pid}', price=300000, category=CATEGORY,
                skin_type='Mọi loại da', in_stock=True, ingredients_verified=True,
                ingredients_text='Water, Glycerin, Panthenol', usage='',
                detail_url=f'index.php?r=chitiet&id={pid}', **changes)


def ctx(products=(), profile=None, kind='recommend', **changes):
    return SimpleNamespace(skin_profile=profile or {}, cart_snapshot=[], scanned_product={},
                           verified_support={}, catalog_context={'source':'storefront', 'kind':kind,
                           'products':list(products), 'category':CATEGORY, 'complete':True, **changes})


def test_five_valid_products_text_and_cards_have_same_order_and_prices():
    context = ctx([product(i) for i in range(1, 7)], {'skin_type':'Da dầu', 'budget_max':500000})
    out = reply(context, 'Gợi ý cho tui 5 serum phù hợp với da mặt', [])
    ids = re.findall(r'\(SKU (\d+)\)', out['text'])
    assert ids == [p['id'] for p in out['cards']] == ['1','2','3','4','5']
    assert out['text'].count('300.000đ') == 5


def test_required_filters_exclude_wrong_type_avoid_ingredients_and_missing_inci():
    rows = [product(1), product(2), product(3)]
    rows += [dict(product(4), category='Che Khuyết Điểm'),
             dict(product(5), ingredients_text='Water, Alcohol Denat., Parfum'),
             dict(product(6), ingredients_verified=False, ingredients_text=''),
             dict(product(7), price=600000), dict(product(8), in_stock=False)]
    out = reply(ctx(rows), 'Da tôi dầu. Tránh Alcohol Denat. và Fragrance. Ngân sách 500.000đ. Gợi ý 5 serum.', [])
    assert [p['id'] for p in out['cards']] == ['1','2','3']
    assert '3/5' in out['text'] and 'thiếu INCI' in out['text']
    assert 'chưa đủ' in out['text']


def test_existing_exclusion_groups_are_applied_to_public_inci():
    rows = [product(1), dict(product(2), ingredients_text='Water, Methylparaben')]
    out = reply(ctx(rows, {'skin_type':'Da dầu', 'avoid_ingredients':['Paraben']}), 'Gợi ý 2 serum', [])
    assert [p['id'] for p in out['cards']] == ['1']


@pytest.mark.parametrize('profile', [{}, {'budget_max':500000}])
def test_no_skin_information_asks_for_it_without_claiming_saved_profile(profile):
    out = reply(ctx([product(1)], profile), 'Gợi ý cho tui 5 serum phù hợp với da mặt', [])
    assert out['cards'] == [] and 'loại da nào' in out['text']


def test_exact_sku_does_not_infer_benefit_from_lactic_acid():
    row = dict(product(1400), name='Kem ủ tóc Ellips', category='Ủ Tóc', ingredients_text='Water, Lactic Acid')
    out = reply(ctx([row], kind='product', requested_id='1400'), 'Hỏi kỹ hơn mã 1400', [])
    assert [p['id'] for p in out['cards']] == ['1400']
    assert 'Lactic Acid' in out['text'] and 'tẩy' not in out['text'] and 'tình trạng tóc' in out['text']


def test_missing_product_has_no_fallback_card():
    out = reply(ctx([], kind='product', requested_id='1308'), 'Hỏi kỹ hơn mã 1308', [])
    assert out['cards'] == [] and 'chưa xác minh' in out['text']


def test_skin_words_in_product_name_do_not_override_customer_profile():
    context = ctx([dict(product(191), name='Serum Klairs Cho Da Nhạy Cảm')],
                  {'skin_type':'Da dầu/Hỗn hợp dầu', 'budget_max':500000}, kind='product', requested_id='191')
    out = reply(context, 'Tư vấn Serum Klairs Cho Da Nhạy Cảm mã 191', [])
    assert 'Loại da: Da dầu/Hỗn hợp dầu' in out['text'] and 'Ngân sách tối đa: 500.000đ' in out['text']


def test_graph_greeting_does_not_rewrite_history_or_run_legacy():
    context = ToolContext(claims=None, php=FakePhp(), cart_snapshot=[], emit=lambda *_:None, state=ConvState(), graph_tools=None)
    model = ScriptedChatModel()
    router = ScriptedRouter(None)
    def forbidden(*_):
        raise AssertionError('A current greeting must not continue old product advice')
    graph = build_graph(router, lambda tools:model.bind_tools(tools), forbidden)
    events = list(run_turn(graph, message='hi', ctx=context, history=[],
                          recent_turns=[{'role':'user', 'content':'Tìm 5 serum trị mụn'}], legacy_payload={}))
    assert router.calls == [] and model.calls == []
    assert [e[0] for e in events] == ['token','done']
    assert 'serum' not in events[0][1]['text'].lower()


def test_empty_cart_and_verified_support_terminate_current_intent():
    context = ctx(kind='cart')
    out = reply(context, 'Phân tích giỏ hàng hiện tại', [])
    assert out['cards'] == [] and 'trống' in out['text'] and 'khảo sát' not in out['text']
    context.verified_support = {'answer':'Chính sách từ SupportKnowledge'}
    assert reply(context, 'Điều kiện đổi trả?', [])['text'] == 'Chính sách từ SupportKnowledge'


def test_scanned_alcohol_is_not_confused_with_cetyl_alcohol():
    context = ctx()
    context.scanned_product = {'ingredients':['Water','Cetyl Alcohol']}
    assert reply(context, 'Ảnh này có Alcohol Denat. không?', [])['text'].startswith('Không thấy')
    context.scanned_product['ingredients'].append('Alcohol Denat.')
    assert reply(context, 'Ảnh này có Alcohol Denat. không?', [])['text'].startswith('Có Alcohol Denat.')
