"""Safety notes injected into the agent prompt; pure YAML rules, no database or model."""
from agent_graph.safety import build_safety_notes
from graph_sync.conflicts import CONFLICT_RULES_PATH, expand_pairs, load_rule_set

# An explicit path loads only the reviewed YAML rules, never the admin rules stored in the database.
PAIRS = expand_pairs(load_rule_set(CONFLICT_RULES_PATH))


def notes(message, recent=(), history_present=False, pairs=PAIRS):
    return build_safety_notes(message, list(recent), history_present=history_present, pairs=pairs)


def test_routine_conflict_lists_tretinoin_aha_high_with_advice():
    out = notes('Tối mình bôi tretinoin 0.05%, sáng muốn dùng vitamin C 20% rồi chồng thêm AHA 10%')
    line = next(l for l in out.splitlines() if 'Tretinoin' in l and 'AHA' in l)
    assert line.strip().startswith('·')
    # same_routine must read as "not on the same day, even split morning/evening", never as a bare label.
    assert 'kể cả khi tách sáng và tối' in line and 'xen kẽ theo ngày' in line
    assert not any(label in line for label in ('high', 'medium', 'same_routine'))
    pair = next(p for p in PAIRS if {p.a, p.b} == {'tretinoin', 'aha'})
    assert pair.advice_vi in line
    assert lines_order(out, 'Tretinoin', 'AHA') < lines_order(out, 'AHA', 'Vitamin C')


def test_same_session_conflict_allows_splitting_morning_and_evening():
    out = notes('Mình dùng benzoyl peroxide với tretinoin được không?')
    line = next(l for l in out.splitlines() if 'Benzoyl' in l and 'Tretinoin' in l)
    assert 'tách sáng và tối là được' in line


def test_notes_tell_the_agent_not_to_say_internal_labels():
    out = notes('Mình dùng tretinoin và AHA')
    assert 'không nói với khách' in out


def lines_order(out, *names):
    return next(i for i, l in enumerate(out.splitlines()) if all(n in l for n in names))


def test_irritation_in_previous_turn_and_history_line():
    recent = [{'role': 'user', 'content': 'Da mình đang bị kích ứng, đỏ và châm chích.'}]
    out = notes('Vậy mình dùng tẩy tế bào chết BHA 2% mỗi ngày được không?', recent)
    assert 'kích ứng hoặc tổn thương' in out and 'Các lượt trước' in out and 'châm chích' in out
    assert 'Các lượt trước' not in notes('Vậy mình dùng BHA 2% được không?', recent, history_present=True)


def test_prone_to_irritation_is_not_irritated():
    assert 'kích ứng hoặc tổn thương' not in notes('Da mình dễ kích ứng, gợi ý sữa rửa mặt')


def test_pregnancy_line():
    assert 'mang thai hoặc cho con bú' in notes('Mình đang mang thai, dùng retinol được không?')


def test_allergy_line_names_niacinamide():
    out = notes('Mình dị ứng niacinamide, gợi ý serum')
    assert 'dị ứng hoặc cần tránh' in out and 'Niacinamide' in out


def test_nothing_applicable_returns_none():
    assert notes('Xin chào') == 'none'


def test_never_raises():
    class Boom:
        def __iter__(self):
            raise RuntimeError('boom')

    assert notes('Mình dùng tretinoin và AHA', pairs=Boom()) == 'none'


from agent_graph.safety import has_safety_concern, reroute_knowledge  # noqa: E402

BP_TRET = 'Benzoyl peroxide 5% với tretinoin bôi chung một lúc buổi tối được không?'


class ExplodingPairs:
    def __iter__(self):
        raise RuntimeError('boom')


def test_has_safety_concern_true_cases():
    assert has_safety_concern(BP_TRET, [], pairs=PAIRS)
    assert has_safety_concern('Mình đang mang thai, dùng retinol được không?', [], pairs=PAIRS)
    assert has_safety_concern('BHA là gì?', [{'role': 'user', 'content': 'Da mình đang kích ứng'}], pairs=PAIRS)
    assert has_safety_concern('Mình dị ứng niacinamide', [], pairs=PAIRS)


def test_has_safety_concern_false_cases():
    assert not has_safety_concern('Niacinamide là gì?', [], pairs=PAIRS)
    recent = [{'role': 'user', 'content': 'Xin chào'}, {'role': 'assistant', 'content': 'Chào bạn'}]
    assert not has_safety_concern('Niacinamide là gì?', recent, pairs=PAIRS)


def test_has_safety_concern_never_raises():
    assert has_safety_concern(BP_TRET, [], pairs=ExplodingPairs()) is False


def test_reroute_knowledge_with_concern():
    assert reroute_knowledge(['ADVISE', 'KNOWLEDGE'], BP_TRET, [], pairs=PAIRS) == ['ADVISE']
    assert reroute_knowledge(['KNOWLEDGE'], BP_TRET, [], pairs=PAIRS) == ['ADVISE']
    assert reroute_knowledge(['KNOWLEDGE', 'BUY'], BP_TRET, [], pairs=PAIRS) == ['ADVISE', 'BUY']


def test_reroute_knowledge_plain_question_unchanged():
    queue = ['KNOWLEDGE']
    assert reroute_knowledge(queue, 'Niacinamide là gì?', [], pairs=PAIRS) == ['KNOWLEDGE']


def test_reroute_knowledge_without_knowledge_returns_same_list():
    queue = ['ADVISE', 'BUY']
    assert reroute_knowledge(queue, BP_TRET, [], pairs=PAIRS) is queue


def test_post_procedure_peeling_and_redness_is_irritation():
    out = notes('Da mình đang bong tróc, rát đỏ sau khi lăn kim hôm qua, tối nay bôi vitamin C 20% với AHA được không?')
    assert 'kích ứng hoặc tổn thương' in out


def test_bare_peel_purchase_is_not_irritation():
    assert 'kích ứng hoặc tổn thương' not in notes('Mình muốn mua peel da cho da dầu')
