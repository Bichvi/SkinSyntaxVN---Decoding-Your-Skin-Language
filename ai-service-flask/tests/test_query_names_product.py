"""query_names_product: khách gọi đích danh sản phẩm thì bỏ lọc loai_da/phi mặt cho sản phẩm đó."""
import os
import sys

import pytest

_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
for _p in (_ROOT, os.path.join(_ROOT, "chatbot_service")):
    if _p not in sys.path:
        sys.path.insert(0, _p)

COCOON = "Nước Cân Bằng Cocoon Sen Hậu Giang Làm Dịu Da Nhạy Cảm"


@pytest.fixture(scope="module")
def qnp():
    cf = pytest.importorskip("chatbot_service.chatbot_flask")
    return cf.query_names_product


def test_named_product_true(qnp):
    assert qnp("sen hậu giang cocoon", COCOON)


def test_single_word_not_enough(qnp):
    assert qnp("cocoon", COCOON) is False


def test_generic_phrase_false(qnp):
    assert qnp("kem dưỡng da dầu", "Kem Dưỡng Da Dầu Mụn ABC") is False
    assert qnp("kem dưỡng da dầu", "Kem Dưỡng Ẩm Cho Da Dầu") is False


def test_empty_inputs(qnp):
    assert qnp("", COCOON) is False
    assert qnp("sen hậu giang", "") is False
