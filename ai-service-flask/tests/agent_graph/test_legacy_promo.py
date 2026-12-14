"""Legacy chatbot: promotion and HDSD lines must only appear when data exists."""
from __future__ import annotations

import re

from chatbot_service import chatbot_flask as bot

PROMO_MARKER = "[NẾU sản phẩm có dòng Phần trăm giảm / Giá gốc thị trường / Tiền tiết kiệm:]"


def _fmt(**meta):
    base = {"id": "x", "ten_san_pham": "Serum thử nghiệm", "gia_ban": 200000,
            "thanh_phan_chinh": "Aqua, Niacinamide", "loai_san_pham": "Serum / Tinh Chất"}
    base.update(meta)
    doc = bot.MockDocument(page_content="", metadata=base, id="product_x")
    return bot.format_search_results([doc])


def test_no_promo_data_emits_single_no_promo_line():
    out = _fmt()
    assert "Khuyến mãi: Không có" in out
    for banned in ("Chưa có dữ liệu", "Phần trăm giảm", "Tiền tiết kiệm", "Giá gốc thị trường"):
        assert banned not in out


def test_real_promo_lists_known_values():
    out = _fmt(gia_ban=365000, gia_thi_truong=489000)
    assert "Giá gốc thị trường: 489.000 VNĐ" in out
    assert "Tiền tiết kiệm: 124.000 VNĐ" in out
    m = re.search(r"Phần trăm giảm: ([\d.]+)%", out)
    assert m and float(m.group(1)) > 0
    assert "Khuyến mãi: Không có" not in out


def test_only_percent_given():
    out = _fmt(phan_tram_giam=10)
    assert "Phần trăm giảm: 10%" in out
    assert "Giá gốc thị trường" not in out
    assert "Tiền tiết kiệm" not in out
    assert "Khuyến mãi: Không có" not in out


def test_missing_hdsd_and_present_hdsd():
    out = _fmt()
    assert "Hướng dẫn sử dụng: Không có trong dữ liệu" in out
    assert "Chưa có hướng dẫn" not in out
    out = _fmt(hdsd="Thoa 2 lần mỗi ngày.")
    assert "Hướng dẫn sử dụng: Thoa 2 lần mỗi ngày." in out
    assert "Không có trong dữ liệu" not in out


def test_system_prompt_is_conditional():
    p = bot.SYSTEM_PROMPT
    assert "Khuyến mãi: Không có" in p
    lines = p.splitlines()
    idx = next(i for i, l in enumerate(lines) if "ưu đãi giảm đến [Phần trăm giảm]%" in l and "[Tiền tiết kiệm]" in l)
    assert PROMO_MARKER in lines[idx] or PROMO_MARKER in lines[idx - 1]
    assert "[NẾU CÓ hướng dẫn sử dụng:]" in p


def test_routine_prompt_has_no_implied_discount():
    assert "mức giá ưu đãi" not in bot.ROUTINE_SYSTEM_PROMPT
