import copy

import pytest
from flask import Flask

from conflict_rules_service import routes
from graph_sync import custom_rules
from search_service import config as search_config

URL = "/api/internal/conflict-rules"
TOKEN = {"X-Internal-Token": "t"}


class _Res:
    def __init__(self, n):
        self.deleted_count = n


class _Upd:
    def __init__(self, n):
        self.matched_count = n


class FakeColl:
    def __init__(self):
        self.docs = []

    def create_index(self, *a, **k):
        pass

    def _match(self, d, q):
        return all(d.get(k) == v for k, v in q.items())

    def find(self, q=None):
        return [copy.deepcopy(d) for d in self.docs if self._match(d, q or {})]

    def find_one(self, q):
        r = self.find(q)
        return r[0] if r else None

    def insert_one(self, d):
        d = copy.deepcopy(d)
        d["_id"] = len(self.docs) + 1
        self.docs.append(d)

    def update_one(self, q, u):
        for d in self.docs:
            if self._match(d, q):
                d.update(u["$set"])
                return _Upd(1)
        return _Upd(0)

    def delete_one(self, q):
        for d in self.docs:
            if self._match(d, q):
                self.docs.remove(d)
                return _Res(1)
        return _Res(0)


@pytest.fixture
def env(monkeypatch):
    coll = FakeColl()
    monkeypatch.setattr(search_config, "INTERNAL_TOKEN", "t")
    monkeypatch.setattr(custom_rules, "get_db", lambda: {custom_rules.CUSTOM_COLLECTION: coll})
    calls = []
    monkeypatch.setattr(routes.conflict_apply, "apply_conflict_rules",
                        lambda: calls.append(1) or {"rules": 1, "conflict_pairs": 2, "synced": True, "warning": None})
    app = Flask(__name__)
    app.register_blueprint(routes.conflict_rules_bp)
    return app.test_client(), coll, calls


def _rule(**over):
    r = {"rule_id": "custom_t1", "a": ["retinoids"], "b": ["ahas"], "severity": "high", "timing": "same_routine",
         "evidence": "strong", "advice_vi": "<b>Đừng</b> dùng chung", "source": "AAD", "actor": "a@x.vn"}
    r.update(over)
    return r


def test_unauthorized(env):
    c, _, _ = env
    assert c.get(URL).status_code == 401
    assert c.post(URL, json=_rule()).status_code == 401


def test_get_lists(env):
    c, _, _ = env
    data = c.get(URL, headers=TOKEN).get_json()
    assert len(data["base_rules"]) == 11
    assert data["custom_rules"] == [] and data["groups"] and data["ingredients"]
    assert set(data["ingredients"][0]) == {"key", "inci", "name_vi"}


def test_post_ok_and_duplicate(env):
    c, coll, calls = env
    r = c.post(URL, json=_rule(), headers=TOKEN)
    assert r.status_code == 201
    body = r.get_json()
    assert body["pairs"] > 0 and body["apply"]["synced"] and calls
    assert body["rule"]["advice_vi"] == "<b>Đừng</b> dùng chung"
    assert "_id" not in body["rule"] and body["rule"]["enabled"] is True
    assert isinstance(body["rule"]["created_at"], str)
    assert c.post(URL, json=_rule(), headers=TOKEN).status_code == 409
    assert len(c.get(URL, headers=TOKEN).get_json()["custom_rules"]) == 1


def test_post_missing_source(env):
    c, _, calls = env
    r = c.post(URL, json=_rule(source=""), headers=TOKEN)
    assert r.status_code == 422 and "source" in r.get_json()["errors"] and not calls


def test_put_toggle_and_missing(env):
    c, coll, calls = env
    c.post(URL, json=_rule(), headers=TOKEN)
    r = c.put(f"{URL}/custom_t1", json={"enabled": False, "actor": "b@x.vn"}, headers=TOKEN)
    assert r.status_code == 200 and r.get_json()["rule"]["enabled"] is False
    assert coll.docs[0]["updated_by"] == "b@x.vn"
    assert c.put(f"{URL}/custom_t1", json={"severity": "bogus"}, headers=TOKEN).status_code == 422
    assert c.put(f"{URL}/custom_nope", json={"enabled": True}, headers=TOKEN).status_code == 404


def test_delete(env):
    c, coll, calls = env
    assert c.delete(f"{URL}/custom_nope", headers=TOKEN).status_code == 404
    c.post(URL, json=_rule(), headers=TOKEN)
    assert c.delete(f"{URL}/custom_t1", headers=TOKEN).status_code == 200
    assert coll.docs == []
