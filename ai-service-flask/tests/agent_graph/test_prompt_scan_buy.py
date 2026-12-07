"""Quy tắc prompt cho câu mua từ thẻ quét nhãn: "(mã SP N)"."""
from agent_graph.prompts import AGENT_PROMPT


def _buy_section() -> str:
    return AGENT_PROMPT.split("# Chuẩn bị đơn", 1)[1].split("# Tra đơn", 1)[0]


def test_buy_section_has_scan_label_rule():
    section = _buy_section()
    assert "(mã SP" in section
    assert "prepare_order_draft" in section
    assert "mentioned_items" in section
    assert "không đổi sang sản phẩm khác" in section
