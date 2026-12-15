import pytest

from graph_sync import conflict_apply, conflicts, custom_rules
from graph_sync.conflicts import expand_pairs, load_rule_set
from graph_sync.rules import conflict_pairs

from test_custom_rules import FakeDb, doc


@pytest.fixture(autouse=True)
def fresh_cache(monkeypatch):
    conflicts.invalidate_rule_set_cache()
    monkeypatch.setattr(custom_rules, "get_db", lambda: FakeDb([doc()]))
    yield
    conflicts.invalidate_rule_set_cache()


class FakeDriver:
    closed = False

    def close(self):
        self.closed = True


def test_apply_writes_pairs_and_publishes(monkeypatch):
    written = []

    class FakeLoader:
        def __init__(self, driver, batch_size=500):
            pass

        def load_conflicts(self, pairs, names):
            written.append(list(pairs))

    monkeypatch.setattr("graph_sync.load.GraphLoader", FakeLoader)
    published = []
    driver = FakeDriver()
    result = conflict_apply.apply_conflict_rules(driver_factory=lambda: driver,
                                                 publish=lambda scope, *a, **k: published.append(scope))
    expected = len(expand_pairs(load_rule_set()))
    assert result["synced"] is True and result["warning"] is None
    assert result["conflict_pairs"] == len(written[0]) == len(conflict_pairs()) >= expected
    assert result["rules"] == len(load_rule_set().rules)
    assert any(r.id == "custom_bpo_vitc" for r in load_rule_set().rules)
    assert published == ["conflict_rules"] and driver.closed


def test_neo4j_down_still_publishes():
    published = []

    def boom():
        raise RuntimeError("neo4j down")

    result = conflict_apply.apply_conflict_rules(driver_factory=boom, publish=lambda s, *a, **k: published.append(s))
    assert result["synced"] is False and result["warning"]
    assert published == ["conflict_rules"]


def test_default_driver_has_timeouts(monkeypatch):
    import sys
    import types

    from graph_sync import conflict_apply
    seen = {}

    class Driver:
        def verify_connectivity(self):
            pass

    fake = types.ModuleType("neo4j")
    fake.GraphDatabase = types.SimpleNamespace(driver=lambda uri, **kw: seen.update(kw) or Driver())
    monkeypatch.setitem(sys.modules, "neo4j", fake)
    monkeypatch.setenv("NEO4J_PASSWORD", "x")
    conflict_apply._default_driver()
    for key in ("connection_timeout", "connection_acquisition_timeout", "max_transaction_retry_time"):
        assert seen[key] == conflict_apply.NEO4J_TIMEOUT_S
