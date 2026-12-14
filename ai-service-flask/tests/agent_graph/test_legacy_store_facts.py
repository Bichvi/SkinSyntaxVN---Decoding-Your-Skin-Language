"""Legacy bot: the shop's own address/branches/contact come from fixed facts, never from web search."""
from __future__ import annotations

import inspect
import json
from pathlib import Path

import pytest

from chatbot_service import chatbot_flask as bot

ADDRESS = "12 Nguyễn Văn Bảo, Gò Vấp, TP. Hồ Chí Minh"
SUPPORT_JSON = Path(__file__).resolve().parents[3] / "backend" / "app" / "content" / "support.json"


@pytest.mark.parametrize("text", [
    "shop ở đâu vậy",
    "Cửa hàng của bạn nằm ở đâu?",
    "địa chỉ shop",
    "shop có chi nhánh không",
    "mình muốn ghé cửa hàng",
    "số điện thoại của shop",
    "hotline shop là gì",
])
def test_store_info_questions_detected(text):
    assert bot._is_store_info_question(text) is True


@pytest.mark.parametrize("text", [
    "giá vàng hôm nay",
    "thời tiết hôm nay thế nào",
    "serum này mua ở đâu rẻ",
    "retinol là gì",
    "chào shop",
])
def test_other_questions_not_store_info(text):
    assert bot._is_store_info_question(text) is False


def test_store_facts_content():
    assert ADDRESS in bot.STORE_FACTS
    assert "0398606281" in bot.STORE_FACTS
    assert "cskh@skinsyntax.com" in bot.STORE_FACTS
    assert "làm việc 8:00 - 20:00 hằng ngày" in bot.STORE_FACTS
    assert "mở cửa 8:00 - 20:00 hằng ngày" in bot.STORE_FACTS
    assert "chưa được công bố" not in bot.STORE_FACTS


def test_store_facts_match_authored_support_contact():
    contact = json.loads(SUPPORT_JSON.read_text(encoding="utf-8"))["contact"]
    for key in ("address", "phone", "email"):
        assert contact[key] in bot.STORE_FACTS, key
    assert "8:00 - 20:00 hằng ngày" in contact["hours"]


def test_general_prompt_carries_store_facts_block_and_rule():
    prompt = bot.GENERAL_CONVERSATION_SYSTEM_PROMPT
    assert "### THÔNG TIN CỬA HÀNG CHÍNH THỨC" in prompt
    assert "<thong_tin_cua_hang>{store_facts}</thong_tin_cua_hang>" in prompt
    assert "6. " in prompt
    assert "chỉ trả lời dựa trên <thong_tin_cua_hang>" in prompt
    assert "không lấy thông tin cửa hàng, chi nhánh, địa chỉ hay số điện thoại từ <thong_tin_web>" in prompt


def test_general_branch_skips_web_for_store_questions():
    # xu_ly_cau_hoi needs LLMs, vector store and classifier, so the branch is checked structurally.
    src = inspect.getsource(bot.xu_ly_cau_hoi)
    branch = src[src.index('if intent == "GENERAL_CONVERSATION":'):src.index('elif intent == "COSMETIC_KNOWLEDGE":')]
    guard = branch.index("_is_store_info_question(message) or _is_store_info_question(rewritten_query)")
    assert guard < branch.index("_query_web(")
    assert '.replace("{store_facts}", STORE_FACTS)' in src
