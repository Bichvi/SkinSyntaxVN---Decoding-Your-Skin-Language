"""The legacy chatbot prompts must not present the assistant as a doctor (spec AI04)."""
import pytest

from chatbot_service import chatbot_flask as bot

PROMPTS = {name: getattr(bot, name) for name in ('COSMETIC_KNOWLEDGE_SYSTEM_PROMPT', 'ROUTINE_SYSTEM_PROMPT', 'SYSTEM_PROMPT')}


@pytest.mark.parametrize('name', PROMPTS)
def test_prompt_is_not_a_doctor_persona(name):
    low = PROMPTS[name].lower()
    assert 'bác sĩ da liễu ảo' not in low
    assert 'không phải bác sĩ' in low or 'không bao giờ xưng là bác sĩ' in low


@pytest.mark.parametrize('name', ['ROUTINE_SYSTEM_PROMPT', 'SYSTEM_PROMPT'])
def test_banner_title_line_is_aligned_with_the_border(name):
    # The subtitle line of SYSTEM_PROMPT was already one column too wide before this change; only the
    # borders and the title line (the one we edit) are checked.
    lines = PROMPTS[name].splitlines()
    top = next(l for l in lines if l.startswith('\u2554'))
    title = next(l for l in lines if 'TRỢ LÝ TƯ VẤN MỸ PHẨM SKINSYNTAX' in l)
    bottom = next(l for l in lines if l.startswith('\u255a'))
    assert len(top) == len(title) == len(bottom)


def test_general_prompt_refuses_off_topic_work_and_code():
    prompt = bot.GENERAL_CONVERSATION_SYSTEM_PROMPT
    assert 'không viết code' in prompt.lower()
    assert 'viết code hay lập trình' in prompt
