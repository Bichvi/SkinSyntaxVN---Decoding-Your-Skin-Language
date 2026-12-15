"""Pub/Sub ``conflict_rules`` scope drops the in-process rule set (every gunicorn worker)."""

import sys
import types

import pytest

from graph_sync import conflicts
from search_service import service
from search_service.cart_analyze import CartAnalyzeService


def test_handler_invalidates_on_scope(monkeypatch):
    hits = []
    monkeypatch.setattr(conflicts, "invalidate_rule_set_cache", lambda: hits.append(1))
    for scope in ("conflict_rules", "*"):
        service._on_conflict_rules_invalidate({"scope": scope})
    service._on_conflict_rules_invalidate({"scope": "dictionary"})
    assert len(hits) == 2


def test_handler_resets_graph_runtime(monkeypatch):
    fake = types.SimpleNamespace(_runtime=object())
    monkeypatch.setitem(sys.modules, "chatbot_service.graph_router", fake)
    service._on_conflict_rules_invalidate({"scope": "conflict_rules"})
    assert fake._runtime is None


def test_listener_registers_handler(monkeypatch):
    from shared.redis_kit import pubsub
    monkeypatch.setattr(pubsub, "_handlers", [])
    monkeypatch.setattr(pubsub, "start_listener", lambda *a, **k: None)
    service.start_invalidation_listener()
    assert service._on_conflict_rules_invalidate in pubsub._handlers


def test_cart_service_follows_current_rule_set(monkeypatch):
    first, second = object(), object()
    current = [first]
    monkeypatch.setattr("search_service.cart_analyze.load_rule_set", lambda: current[0])
    svc = CartAnalyzeService(None, None)
    assert svc.rule_set is first
    current[0] = second
    assert svc.rule_set is second
    pinned = CartAnalyzeService(None, None, rule_set=first)
    assert pinned.rule_set is first
