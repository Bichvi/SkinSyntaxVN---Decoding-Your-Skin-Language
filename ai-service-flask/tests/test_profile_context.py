"""Tests for chatbot_service.profile_context (pure) + static checks on chatbot_flask.py (never imported)."""
import ast
import pathlib

from chatbot_service.profile_context import normalize_profile, profile_context_lines

SRC = pathlib.Path(__file__).resolve().parent.parent / "chatbot_service" / "chatbot_flask.py"


def test_agent_style():
    n = normalize_profile({"skin_type": "Da dầu", "concerns": ["Mụn", "Thâm mụn"], "goal": "Dưỡng sáng, mờ thâm nám"})
    assert n == {"skin_type": "Da dầu", "skin_issues": ["Mụn", "Thâm mụn"], "avoid_ingredients": [], "goal": "Dưỡng sáng, mờ thâm nám"}


def test_php_legacy_style():
    n = normalize_profile({"loai_da": "Da khô", "concerns": ["Lão hóa"], "muc_tieu_cham_soc": "Căng bóng",
                           "avoid_ingredients": ["Cồn", "Hương liệu"]})
    assert n["skin_type"] == "Da khô"
    assert n["skin_issues"] == ["Lão hóa"]
    assert n["goal"] == "Căng bóng"
    assert n["avoid_ingredients"] == ["Cồn", "Hương liệu"]


def test_old_style_comma_strings():
    n = normalize_profile({"loai_da": "Da hỗn hợp", "tinh_trang_da": "Mụn, Lỗ chân lông to",
                           "thanh_phan_can_tranh": "Cồn, Paraben"})
    assert n["skin_issues"] == ["Mụn", "Lỗ chân lông to"]
    assert n["avoid_ingredients"] == ["Cồn", "Paraben"]
    assert n["goal"] is None


def test_placeholders_dropped():
    n = normalize_profile({"skin_type": "chưa xác định", "concerns": ["Không có", " ", "Mụn"],
                           "avoid_ingredients": "Không có / Không quan tâm", "goal": "KHÔNG CÓ"})
    assert n == {"skin_type": None, "skin_issues": ["Mụn"], "avoid_ingredients": [], "goal": None}


def test_non_dict():
    for bad in (None, "x", 5, []):
        assert normalize_profile(bad) == {"skin_type": None, "skin_issues": [], "avoid_ingredients": [], "goal": None}


def test_canonical_budget_survives_legacy_normalization_and_prompt():
    profile = normalize_profile({'skin_type':'Da dầu', 'budget_max':500000})
    assert profile['budget'] == 500000
    assert '- Ngân sách tối đa: 500.000 VND' in profile_context_lines(profile)


def test_legacy_greeting_is_not_rewritten_as_old_product_question():
    import re
    _, tree = _tree()
    function = next(n for n in tree.body if isinstance(n, ast.FunctionDef) and n.name == 'contextualize_query')
    namespace = {'re':re}
    exec(compile(ast.Module(body=[function], type_ignores=[]), '<legacy-greeting>', 'exec'), namespace)
    class NeverCalled:
        def invoke(self, *_):
            raise AssertionError('Greeting must not be contextualized by a model')
    for message in ['hi', 'Xin chào shop!', 'hello']:
        assert namespace['contextualize_query'](message, 'Tìm serum cho da dầu', [NeverCalled()]) == message


def test_lines():
    n = normalize_profile({"skin_type": "Da dầu", "concerns": ["Mụn", "Thâm"], "avoid_ingredients": ["Cồn"], "goal": "Sáng da"})
    assert profile_context_lines(n) == [
        "- Loại da của khách: Da dầu",
        "- Tình trạng da: Mụn, Thâm",
        "- Thành phần cần tránh: Cồn",
        "- Mục tiêu chăm sóc: Sáng da",
    ]
    assert profile_context_lines(normalize_profile({})) == []


def _tree():
    text = SRC.read_text(encoding="utf-8")
    return text, ast.parse(text)


def test_general_prompt_has_rich_context():
    _, tree = _tree()
    val = None
    for node in tree.body:
        if isinstance(node, ast.Assign) and any(getattr(t, "id", "") == "GENERAL_CONVERSATION_SYSTEM_PROMPT" for t in node.targets):
            val = node.value.value
    assert val is not None and "{rich_context}" in val


def test_general_prompt_build_replaces_rich_context():
    text, tree = _tree()
    found = False
    for node in ast.walk(tree):
        if isinstance(node, ast.Assign) and any(getattr(t, "id", "") == "prompt" for t in node.targets):
            seg = ast.get_source_segment(text, node.value) or ""
            if seg.lstrip().startswith("GENERAL_CONVERSATION_SYSTEM_PROMPT"):
                assert '.replace("{rich_context}", rich_context)' in seg
                found = True
    assert found
def test_cart_conflict_text_accepts_php_objects_and_legacy_strings():
    from chatbot_service.profile_context import cart_conflicts_text

    conflicts = [
        {"product_a": "Serum A", "product_b": "Serum B", "warning": "Dùng cách ngày",
         "recommendation": {"unexpected": True}, "private_note": "excluded"},
        "Cảnh báo cũ",
        None,
    ]
    assert cart_conflicts_text(conflicts) == "Serum A / Serum B / Dùng cách ngày; Cảnh báo cũ"
    assert cart_conflicts_text("Cảnh báo cũ") == "Cảnh báo cũ"
    assert cart_conflicts_text({"warning": "bad root shape"}) == ""
    assert conflicts[0]["recommendation"] == {"unexpected": True}
