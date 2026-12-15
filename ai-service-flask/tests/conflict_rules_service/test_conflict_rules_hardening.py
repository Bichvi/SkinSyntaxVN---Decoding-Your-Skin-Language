"""Limits, create/update races and index retry of the admin conflict rules API."""

import pytest
from conflict_rules_service import routes
from graph_sync import custom_rules

from test_conflict_rules_routes import TOKEN, URL, _rule, env  # noqa: F401  (env is a fixture)


def post(c, **over):
    return c.post(URL, json=_rule(**over), headers=TOKEN)


@pytest.mark.parametrize("rid", ["custom_", "custom_ABC", "custom_a-b", "x_custom_a", "custom_" + "a" * 65])
def test_rule_id_pattern(env, rid):
    c, _, _ = env
    r = post(c, rule_id=rid)
    assert r.status_code == 422 and "rule_id" in r.get_json()["errors"]


def test_rule_id_max_ok(env):
    assert post(env[0], rule_id="custom_" + "a" * 64).status_code == 201


def test_side_item_limit(env):
    c, _, _ = env
    r = post(c, a=["retinol"] * 21)
    assert r.status_code == 422 and "a" in r.get_json()["errors"]
    r = post(c, b=["niacinamide"] * 21)
    assert r.status_code == 422 and "b" in r.get_json()["errors"]


def test_text_limits(env):
    c, _, _ = env
    assert "advice_vi" in post(c, advice_vi="x" * 1001).get_json()["errors"]
    assert "source" in post(c, source="y" * 301).get_json()["errors"]
    assert post(c, advice_vi="x" * 1000, source="y" * 300).status_code == 201


def test_pairs_limit(env, monkeypatch):
    c, _, _ = env
    monkeypatch.setattr(custom_rules, "MAX_PAIRS", 1)
    r = post(c, rule_id="custom_big")
    assert r.status_code == 422 and "pairs" in r.get_json()["errors"]


def test_duplicate_key_on_insert_is_409(env, monkeypatch):
    c, coll, calls = env

    class DuplicateKeyError(Exception):
        pass

    def boom(doc):
        raise DuplicateKeyError("dup")
    monkeypatch.setattr(coll, "insert_one", boom)
    r = post(c)
    assert r.status_code == 409 and not calls


def test_put_matched_zero_is_404(env, monkeypatch):
    c, coll, calls = env
    post(c)
    calls.clear()

    class Res:
        matched_count = 0
    monkeypatch.setattr(coll, "update_one", lambda q, u: Res())
    r = c.put(f"{URL}/custom_t1", json={"enabled": False}, headers=TOKEN)
    assert r.status_code == 404 and not calls


def test_disable_skips_validation(env, monkeypatch):
    c, coll, _ = env
    post(c)
    monkeypatch.setattr(routes, "_known_keys", lambda: set())      # every ingredient "removed" from the aliases
    monkeypatch.setattr(routes.custom_rules, "validate_custom_rule",
                        lambda *a, **k: (None, {"a": "unknown ingredient or group"}))
    r = c.put(f"{URL}/custom_t1", json={"enabled": False}, headers=TOKEN)
    assert r.status_code == 200 and coll.docs[0]["enabled"] is False
    # enabling again still validates
    assert c.put(f"{URL}/custom_t1", json={"enabled": True}, headers=TOKEN).status_code == 422


def test_index_flag_only_after_success(env, monkeypatch):
    c, coll, _ = env
    monkeypatch.setattr(routes, "_index_ready", False)
    attempts = []

    def flaky(*a, **k):
        attempts.append(1)
        if len(attempts) == 1:
            raise RuntimeError("down")
    monkeypatch.setattr(coll, "create_index", flaky)
    assert post(c).status_code == 201 and routes._index_ready is False
    post(c, rule_id="custom_t2")
    assert len(attempts) == 2 and routes._index_ready is True
    post(c, rule_id="custom_t3")
    assert len(attempts) == 2
