import importlib.util
import sys
from pathlib import Path
from types import SimpleNamespace

import pytest


@pytest.fixture
def store(monkeypatch):
    source = Path(__file__).resolve().parents[1] / "chatbot_service" / "redis_store.py"
    spec = importlib.util.spec_from_file_location("redis_store_retry_fixture", source)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    module._client = None
    module._checked = False
    module._failed_at = None

    clock = {"now": 1000.0}
    monkeypatch.setattr(module.time, "monotonic", lambda: clock["now"])
    module.clock = clock

    calls = {"from_url": 0, "ping": 0, "fail": True}

    class FakeClient:
        def ping(self):
            calls["ping"] += 1
            if calls["fail"]:
                raise ConnectionError("redis down")

    def from_url(url, **kwargs):
        calls["from_url"] += 1
        return FakeClient()

    monkeypatch.setitem(sys.modules, "redis", SimpleNamespace(from_url=from_url))
    monkeypatch.setenv("REDIS_URL", "redis://fixture.invalid:6379/0")
    module.calls = calls
    return module


def test_no_url_returns_none(store, monkeypatch):
    monkeypatch.setenv("REDIS_URL", "")
    assert store.get_redis() is None
    assert store.calls["from_url"] == 0


def test_failure_is_not_retried_within_window(store):
    assert store.get_redis() is None
    store.clock["now"] += 10
    assert store.get_redis() is None
    assert store.calls["from_url"] == 1


def test_reconnects_after_retry_window(store):
    assert store.get_redis() is None
    store.calls["fail"] = False
    store.clock["now"] += 31
    client = store.get_redis()
    assert client is not None
    assert store.calls["from_url"] == 2
    assert store.calls["ping"] == 2


def test_success_is_cached(store):
    store.calls["fail"] = False
    first = store.get_redis()
    second = store.get_redis()
    assert first is second and first is not None
    assert store.calls["from_url"] == 1


def test_concurrent_retry_connects_once(store, monkeypatch):
    import threading

    assert store.get_redis() is None
    store.clock["now"] += 31
    entered = threading.Event()
    release = threading.Event()
    count = {"from_url": 0}
    lock = threading.Lock()

    class SlowClient:
        def ping(self):
            return True

    def slow_from_url(url, **kwargs):
        with lock:
            count["from_url"] += 1
        entered.set()
        release.wait(5)
        return SlowClient()

    monkeypatch.setitem(sys.modules, "redis", SimpleNamespace(from_url=slow_from_url))
    results = []
    threads = [threading.Thread(target=lambda: results.append(store.get_redis())) for _ in range(8)]
    for t in threads:
        t.start()
    assert entered.wait(5)
    threading.Event().wait(0.2)
    release.set()
    for t in threads:
        t.join(5)
    assert count["from_url"] == 1
    # one thread connects; the others return at once (None) instead of waiting behind the lock
    assert len(results) == 8 and sum(r is not None for r in results) >= 1
    assert store.get_redis() is not None


def test_waiters_do_not_block_while_connecting(store, monkeypatch):
    import threading

    assert store.get_redis() is None
    store.clock["now"] += 31
    entered = threading.Event()
    release = threading.Event()

    class SlowClient:
        def ping(self):
            return True

    def slow_from_url(url, **kwargs):
        entered.set()
        release.wait(5)
        return SlowClient()

    monkeypatch.setitem(sys.modules, "redis", SimpleNamespace(from_url=slow_from_url))
    first = threading.Thread(target=store.get_redis)
    first.start()
    assert entered.wait(5)
    waiter = []
    t = threading.Thread(target=lambda: waiter.append(store.get_redis()))
    t.start()
    t.join(1)
    assert not t.is_alive() and waiter == [None]
    release.set()
    first.join(5)


def test_failure_stamped_after_attempt(store, monkeypatch):
    class SlowFailClient:
        def ping(self):
            store.clock["now"] += 5
            raise ConnectionError("redis down")

    store.calls["from_url"] = 0

    def from_url(url, **kwargs):
        store.calls["from_url"] += 1
        return SlowFailClient()

    monkeypatch.setitem(sys.modules, "redis", SimpleNamespace(from_url=from_url))
    assert store.get_redis() is None
    assert store._failed_at == 1005.0
    store.clock["now"] = 1000.0 + 34  # 29 s after the failure
    assert store.get_redis() is None
    assert store.calls["from_url"] == 1
    store.clock["now"] = 1005.0 + 31
    store.get_redis()
    assert store.calls["from_url"] == 2
