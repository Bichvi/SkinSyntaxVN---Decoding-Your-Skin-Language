import logging

import pytest

from app import create_app
from config import Settings

TOKEN = "unit-test-token"
AUTH = {"X-Internal-Token": TOKEN}
P = {"id": "103", "name": "Serum A", "brand": "B", "type": "serum", "price": 320000,
     "live_price": 259000, "stock": 12, "pinned": True, "ingredients": "x",
     "description": "d", "usage": "u", "origin": "KR"}
URL = "/api/live/syna/answer"


class FakeService:
    def __init__(self):
        self.seen = None

    def answer(self, question, products):
        self.seen = (question, products)
        return {"ok": True, "answer": "A", "product_ids": ["103"], "took_ms": 5}


class BoomService:
    def answer(self, question, products):
        raise RuntimeError("secret internals")


@pytest.fixture
def make_client():
    def _make(service, token=TOKEN):
        return create_app(Settings(token, (), (), 12.0), service=service).test_client()

    return _make


def test_health_ok_without_token(make_client):
    r = make_client(FakeService()).get("/health")
    assert r.status_code == 200 and r.get_json() == {"ok": True}


def test_unauthorized_without_token(make_client):
    r = make_client(FakeService()).post(URL, json={"question": "q", "products": [P]})
    assert r.status_code == 401


def test_wrong_token_401(make_client):
    r = make_client(FakeService()).post(URL, json={"question": "q", "products": [P]},
                                        headers={"X-Internal-Token": "nope"})
    assert r.status_code == 401 and r.get_json() == {"error": "unauthorized"}


def test_rejects_when_service_token_unset(make_client):
    c = make_client(FakeService(), token="")
    for headers in ({"X-Internal-Token": ""}, {"X-Internal-Token": "x"}):
        r = c.post(URL, json={"question": "q", "products": [P]}, headers=headers)
        assert r.status_code == 401


def test_non_json_body_400(make_client):
    r = make_client(FakeService()).post(URL, data="not json", content_type="text/plain", headers=AUTH)
    assert r.status_code == 400 and r.get_json()["field"] == "body"


def test_no_llm_keys_returns_llm_unavailable():
    c = create_app(Settings("t", (), (), 12.0)).test_client()
    r = c.post(URL, json={"question": "q", "products": [P]}, headers={"X-Internal-Token": "t"})
    assert r.status_code == 200 and r.get_json() == {"ok": False, "reason": "llm_unavailable"}


def test_rejects_empty_question(make_client):
    r = make_client(FakeService()).post(URL, json={"question": "  ", "products": [P]}, headers=AUTH)
    assert r.status_code == 400 and r.get_json()["field"] == "question"


def test_rejects_no_products(make_client):
    r = make_client(FakeService()).post(URL, json={"question": "q", "products": []}, headers=AUTH)
    assert r.status_code == 400 and r.get_json()["field"] == "products"


def test_rejects_16_products(make_client):
    r = make_client(FakeService()).post(URL, json={"question": "q", "products": [P] * 16}, headers=AUTH)
    assert r.status_code == 400 and r.get_json()["field"] == "products"


def test_rejects_long_question(make_client):
    r = make_client(FakeService()).post(URL, json={"question": "a" * 501, "products": [P]}, headers=AUTH)
    assert r.status_code == 400 and r.get_json()["field"] == "question"


def test_ok_passes_through(make_client):
    r = make_client(FakeService()).post(URL, json={"question": "q", "products": [P]}, headers=AUTH)
    assert r.status_code == 200
    assert r.get_json() == {"ok": True, "answer": "A", "product_ids": ["103"], "took_ms": 5}


def test_service_exception_is_ok_false(make_client):
    r = make_client(BoomService()).post(URL, json={"question": "q", "products": [P]}, headers=AUTH)
    assert r.status_code == 200
    assert r.get_json() == {"ok": False, "reason": "llm_unavailable"}
    assert "detail" not in r.get_json()


def test_truncates_long_fields(make_client):
    svc = FakeService()
    prod = dict(P, ingredients="i" * 2000, description="d" * 2000, usage="u" * 2000)
    make_client(svc).post(URL, json={"question": "q", "products": [prod]}, headers=AUTH)
    sent = svc.seen[1][0]
    assert len(sent["ingredients"]) <= 400
    assert len(sent["description"]) <= 500
    assert len(sent["usage"]) <= 300


def test_skin_type_kept_truncated_and_defaulted(make_client):
    svc = FakeService()
    client = make_client(svc)
    client.post(URL, json={"question": "q", "products": [dict(P, skin_type="Da dầu/Hỗn hợp dầu")]}, headers=AUTH)
    assert svc.seen[1][0]["skin_type"] == "Da dầu/Hỗn hợp dầu"
    client.post(URL, json={"question": "q", "products": [dict(P, skin_type="s" * 500)]}, headers=AUTH)
    assert len(svc.seen[1][0]["skin_type"]) == 120
    client.post(URL, json={"question": "q", "products": [P]}, headers=AUTH)
    assert svc.seen[1][0]["skin_type"] == ""


def test_empty_service_token_logs_warning(caplog):
    caplog.set_level(logging.WARNING, logger="live_syna")
    create_app(Settings("", (), (), 12.0), service=FakeService())
    assert "LIVE_SYNA_SERVICE_TOKEN" in caplog.text and "401" in caplog.text


def test_token_set_logs_no_token_warning(caplog):
    caplog.set_level(logging.WARNING, logger="live_syna")
    create_app(Settings("t", (), (), 12.0), service=FakeService())
    assert "LIVE_SYNA_SERVICE_TOKEN" not in caplog.text


class _RateLimited:
    model_name = "first"

    def __init__(self):
        self.calls = 0

    def invoke(self, messages):
        self.calls += 1
        raise RuntimeError("Error code: 429 - rate limit")


class _Good:
    model_name = "second"

    def __init__(self):
        self.calls = 0

    def invoke(self, messages):
        self.calls += 1

        class R:
            content = '{"answer": "Chào", "product_ids": ["103"]}'

        return R()


def test_create_app_wires_pool_cooldown(monkeypatch):
    import app as app_module

    first, second = _RateLimited(), _Good()
    seen = {}

    def fake_build(groq, google, timeout_s=None):
        seen["timeout_s"] = timeout_s
        return [first, second]

    monkeypatch.setattr(app_module, "build_clients", fake_build)
    client = create_app(Settings(TOKEN, ("g",), (), 9.0)).test_client()
    body = {"question": "q", "products": [P]}
    r1 = client.post(URL, json=body, headers=AUTH)
    assert r1.get_json()["ok"] is True and r1.get_json()["answer"] == "Chào"
    r2 = client.post(URL, json=body, headers=AUTH)
    assert r2.get_json()["ok"] is True
    assert first.calls == 1 and second.calls == 2
    assert seen["timeout_s"] == 9.0
