import pytest

from graph_sync import conflicts, custom_rules
from graph_sync.conflicts import load_rule_set, load_yaml_groups
from graph_sync.custom_rules import load_custom_rules, validate_custom_rule

GROUPS = load_yaml_groups()
KEYS = {"benzoyl_peroxide", "ascorbic_acid", "retinol", "niacinamide"}
YAML_COUNT = len(load_rule_set(include_custom=False).rules)


def doc(**over):
    base = {"rule_id": "custom_bpo_vitc", "a": ["benzoyl_peroxide"], "b": ["vitamin_c"], "severity": "medium",
            "timing": "same_session", "advice_vi": "x", "source": "y", "enabled": True}
    base.update(over)
    return base


class FakeDb:
    def __init__(self, docs):
        self.docs, self.reads = docs, 0

    def __getitem__(self, name):
        assert name == custom_rules.CUSTOM_COLLECTION
        return self

    def find(self, query, **kw):
        self.reads += 1
        return [d for d in self.docs if d.get("enabled") == query["enabled"]]


@pytest.fixture(autouse=True)
def fresh_cache():
    conflicts.invalidate_rule_set_cache()
    yield
    conflicts.invalidate_rule_set_cache()


def test_valid_rule_expands_groups():
    rule, errors = validate_custom_rule(doc(), GROUPS, KEYS)
    assert errors == {} and rule.b == ("ascorbic_acid",) and rule.evidence == "moderate"


def test_missing_source_and_bad_severity():
    _, errors = validate_custom_rule(doc(source="", severity="huge"), GROUPS, KEYS)
    assert {"source", "severity"} <= set(errors)


def test_unknown_key_rejected():
    assert "a" in validate_custom_rule(doc(a=["khong_ton_tai"]), GROUPS, KEYS)[1]


def test_prefix_required():
    assert "rule_id" in validate_custom_rule(doc(rule_id="retinoid_aha"), GROUPS, KEYS)[1]


def test_no_pairs_rejected():
    assert "pairs" in validate_custom_rule(doc(a=["retinol"], b=["retinol"]), GROUPS, KEYS)[1]


def test_load_skips_bad_and_disabled():
    db = FakeDb([doc(), doc(rule_id="custom_bad", a=["nope"]), doc(rule_id="custom_off", enabled=False)])
    assert [r.id for r in load_custom_rules(db, GROUPS, KEYS)] == ["custom_bpo_vitc"]


def test_load_rule_set_merges_after_yaml(monkeypatch):
    monkeypatch.setattr(custom_rules, "get_db", lambda: FakeDb([doc()]))
    ids = [r.id for r in load_rule_set().rules]
    assert len(ids) == YAML_COUNT + 1 and ids[-1] == "custom_bpo_vitc"
    assert ids[:YAML_COUNT] == [r.id for r in load_rule_set(include_custom=False).rules]


def test_path_given_skips_mongo(monkeypatch):
    def boom():
        raise AssertionError("mongo touched")
    monkeypatch.setattr(custom_rules, "get_db", boom)
    assert len(load_rule_set(conflicts.CONFLICT_RULES_PATH).rules) == YAML_COUNT


def test_db_down_yaml_only(monkeypatch):
    def boom():
        raise RuntimeError("down")
    monkeypatch.setattr(custom_rules, "get_db", boom)
    assert len(load_rule_set().rules) == YAML_COUNT


def test_ttl_cache(monkeypatch):
    db = FakeDb([doc()])
    monkeypatch.setattr(custom_rules, "get_db", lambda: db)
    load_rule_set()
    load_rule_set()
    assert db.reads == 1
    conflicts.invalidate_rule_set_cache()
    load_rule_set()
    assert db.reads == 2


def test_limits_in_validator():
    assert "rule_id" in validate_custom_rule(doc(rule_id="custom_" + "a" * 65), GROUPS, KEYS)[1]
    assert "rule_id" in validate_custom_rule(doc(rule_id="custom_Bad"), GROUPS, KEYS)[1]
    assert "a" in validate_custom_rule(doc(a=["retinol"] * 21), GROUPS, KEYS)[1]
    assert "advice_vi" in validate_custom_rule(doc(advice_vi="x" * 1001), GROUPS, KEYS)[1]
    assert "source" in validate_custom_rule(doc(source="y" * 301), GROUPS, KEYS)[1]


def test_find_has_max_time(monkeypatch):
    seen = {}

    class Db(FakeDb):
        def find(self, query, **kw):
            seen.update(kw)
            return super().find(query)
    monkeypatch.setattr(custom_rules, "get_db", lambda: Db([doc()]))
    load_rule_set()
    assert seen == {"max_time_ms": conflicts.CUSTOM_FIND_MAX_MS}


def test_failure_fallback_cached_only_briefly(monkeypatch):
    calls = []

    def boom():
        calls.append(1)
        raise RuntimeError("down")
    monkeypatch.setattr(custom_rules, "get_db", boom)
    clock = [1000.0]
    monkeypatch.setattr(conflicts.time, "monotonic", lambda: clock[0])
    load_rule_set()
    load_rule_set()
    assert len(calls) == 1
    clock[0] += conflicts.FALLBACK_TTL_SECONDS + 1          # far below the 60 s TTL
    load_rule_set()
    assert len(calls) == 2


def test_stale_while_revalidate_single_refresher(monkeypatch):
    import threading

    clock = [1000.0]
    monkeypatch.setattr(conflicts.time, "monotonic", lambda: clock[0])
    monkeypatch.setattr(custom_rules, "get_db", lambda: FakeDb([]))
    old = load_rule_set()
    clock[0] += conflicts.RULESET_TTL_SECONDS + 1
    entered, release, builds = threading.Event(), threading.Event(), []

    def slow_db():
        builds.append(1)
        entered.set()
        release.wait(5)
        return FakeDb([doc()])
    monkeypatch.setattr(custom_rules, "get_db", slow_db)
    results = []
    t = threading.Thread(target=lambda: results.append(load_rule_set()))
    t.start()
    assert entered.wait(5)
    assert load_rule_set() is old and len(builds) == 1       # other callers do not block or rebuild
    release.set()
    t.join(5)
    assert len(results[0].rules) == YAML_COUNT + 1
    assert len(load_rule_set().rules) == YAML_COUNT + 1


def test_invalidate_during_build_not_cached(monkeypatch):
    def db_then_invalidate():
        conflicts.invalidate_rule_set_cache()
        return FakeDb([doc()])
    monkeypatch.setattr(custom_rules, "get_db", db_then_invalidate)
    load_rule_set()
    assert conflicts._rule_set_cache is None
