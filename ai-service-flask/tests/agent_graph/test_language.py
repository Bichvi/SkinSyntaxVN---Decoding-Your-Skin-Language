"""English detection for reply-language selection; pure, no model or database."""
import pytest

from agent_graph.language import is_english


@pytest.mark.parametrize('text', [
    'Can you recommend a serum for oily, acne-prone skin under 300k?',
    'I have dry skin, what moisturizer should I use?',
    'What is niacinamide?',
    'dry skin',
])
def test_english_messages(text):
    assert is_english(text) is True


@pytest.mark.parametrize('text', [
    'da mình dầu', 'shop co serum nao ko', 'Gợi ý serum cho da khô', 'serum', 'ok', 'hi',
    'budget 300k', 'Serum Klairs mã 191', 'da minh dau nhe', '', 'đ',
])
def test_vietnamese_or_ambiguous_messages(text):
    assert is_english(text) is False
