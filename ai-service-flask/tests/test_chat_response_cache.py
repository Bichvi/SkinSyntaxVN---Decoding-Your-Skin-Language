import importlib.util
import sys
from pathlib import Path
from types import SimpleNamespace


def test_redis_shares_only_stateless_ingredient_answers(monkeypatch):
    values = {}

    def write(key, ttl, value):
        assert 0 < ttl <= 900
        values[key] = value

    redis = SimpleNamespace(get=values.get, setex=write)
    monkeypatch.setitem(sys.modules, "redis_store", SimpleNamespace(get_redis=lambda: redis))
    monkeypatch.setenv("REDIS_CACHE_TTL", "604800")
    source = Path(__file__).resolve().parents[1] / "chatbot_service" / "response_cache.py"
    spec = importlib.util.spec_from_file_location("chat_response_cache_fixture", source)
    cache = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(cache)

    message = "Công dụng của niacinamide?"
    result = {"ok": True, "answer": "Câu trả lời công khai"}
    values[cache.build_cache_key(message, {}).replace("public-v2:", "")] = '{"answer":"legacy"}'
    assert cache.get_cached_response(message, {}) is None
    cache.store_response(message, {"message": message, "_verified_email": None}, result)
    assert cache.get_cached_response(message, {}) == result
    for context in [
        {"_verified_email": "fixture@example.test"},
        {"customer_profile": {"skin_type": "da dầu"}},
        {"cart_items": ["3879"]},
        {"conversation_history": [{"text": "Mẫu"}]},
        {"session_id": "fixture-session"},
        {"current_product_id": "3879"},
    ]:
        assert cache.get_cached_response(message, context) is None
        cache.store_response(message, context, {"answer": "Ngữ cảnh riêng"})
    cache.store_response(message, {}, {"answer": "Giá sản phẩm", "products": ["3879"]})
    cache.store_response(message, {}, {"answer": "Dự phòng", "fallback": True})
    assert cache.get_cached_response(message, {}) == result
    assert not cache.should_cache_request("Retinol cho hồ sơ của tôi?", {})
    assert not cache.should_cache_request(message, {}, use_agent=True)
