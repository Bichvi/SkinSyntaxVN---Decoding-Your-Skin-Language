import pytest
from flask import Flask

from live_syna_service import routes
from search_service import config

TOKEN = "unit-test-token"
AUTH = {"X-Internal-Token": TOKEN}
P = {"id": "103", "name": "Serum A", "brand": "B", "type": "serum", "price": 320000,
     "live_price": 259000, "stock": 12, "pinned": True, "ingredients": "x",
     "description": "d", "usage": "u", "origin": "KR"}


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
def make_client(monkeypatch):
    monkeypatch.setattr(config, "INTERNAL_TOKEN", TOKEN)

    def _make(service):
        monkeypatch.setattr(routes, "get_default_service", lambda: service)
        app = Flask(__name__)
        app.register_blueprint(routes.live_syna_bp)
        return app.test_client()

    return _make


URL = "/api/live/syna/answer"


def test_unauthorized_without_token(make_client):
    r = make_client(FakeService()).post(URL, json={"question": "q", "products": [P]})
    assert r.status_code == 401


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
