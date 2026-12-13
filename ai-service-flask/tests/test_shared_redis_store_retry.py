import importlib.util
from pathlib import Path

import pytest
import redis


@pytest.fixture
def store(monkeypatch):
    source = Path(__file__).resolve().parents[1] / "shared" / "redis_store.py"
    spec = importlib.util.spec_from_file_location("shared_redis_store_retry_fixture", source)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    module.reset_redis_singleton()

    clock = {"now": 1000.0}
    monkeypatch.setattr(module.time, "monotonic", lambda: clock["now"])
    calls = {"from_url": 0, "ping": 0, "fail": True}

    class FakeClient:
        def ping(self):
            calls["ping"] += 1
            if calls["fail"]:
                raise ConnectionError("redis down")

    def from_url(url, **kwargs):
        calls["from_url"] += 1
        return FakeClient()

    monkeypatch.setattr(redis.Redis, "from_url", staticmethod(from_url))
    module.clock = clock
    module.calls = calls
    return module


def test_failure_is_not_retried_within_window(store):
    assert store.get_redis() is None
    store.clock["now"] += 10
    assert store.get_redis() is None
    assert store.calls["from_url"] == 1


def test_reconnects_after_retry_window(store):
    assert store.get_redis() is None
    store.calls["fail"] = False
    store.clock["now"] += 31
    assert store.get_redis() is not None
    assert store.calls["from_url"] == 2


def test_success_is_cached(store):
    store.calls["fail"] = False
    first = store.get_redis()
    assert first is not None and store.get_redis() is first
    assert store.calls["from_url"] == 1


def test_reset_clears_failure_state(store):
    assert store.get_redis() is None
    store.reset_redis_singleton()
    store.calls["fail"] = False
    assert store.get_redis() is not None
    assert store.calls["from_url"] == 2
