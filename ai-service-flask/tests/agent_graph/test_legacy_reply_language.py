"""Legacy bot: an English question gets an English-reply instruction appended to the final prompt."""
from __future__ import annotations

import inspect

from chatbot_service import chatbot_flask as bot


def test_reply_language_note_empty_for_vietnamese():
    assert bot._reply_language_note("da mình dầu nên dùng gì") == ""
    assert bot._reply_language_note("shop co serum nao ko") == ""


def test_reply_language_note_for_english():
    note = bot._reply_language_note("Can you recommend a serum for oily, acne-prone skin?")
    assert note.startswith("NGÔN NGỮ TRẢ LỜI: Khách viết bằng tiếng Anh.")
    assert "giữ nguyên tên sản phẩm, link Markdown và giá" in note


def test_note_is_appended_after_prompt_assembly_and_before_generation():
    src = inspect.getsource(bot.xu_ly_cau_hoi)
    assembled = src.index("# 6. Apply system prompts based on Intent")
    last_branch = src.index("# PRODUCT_INQUIRY", assembled)
    appended = src.index("_reply_language_note(message)", last_branch)
    generation = src.index("llm.invoke([HumanMessage(content=prompt)])", appended)
    assert assembled < last_branch < appended < generation
    assert "prompt += " in src[appended:generation]


def test_language_module_stays_a_leaf():
    import agent_graph.language as language
    assert "from ." not in inspect.getsource(language) and "import agent_graph" not in inspect.getsource(language)
