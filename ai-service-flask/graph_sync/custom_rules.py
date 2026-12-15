"""Admin-defined conflict rules (Mongo ``conflict_rules_custom``), validated and merged after the YAML rules
by ``conflicts.load_rule_set``. A bad document is skipped and logged; it never breaks the rule set."""

from __future__ import annotations

import logging
import re
from typing import Any, Mapping

from .conflicts import (CUSTOM_FIND_MAX_MS, RULESET_TTL_SECONDS, ConflictRule, RuleError, _expand, invalidate_rule_set_cache,
                        rule_field_errors)

log = logging.getLogger(__name__)

CUSTOM_COLLECTION = "conflict_rules_custom"
CUSTOM_PREFIX = "custom_"
RULE_ID_RE = re.compile(r"^custom_[a-z0-9_]{1,64}$")
MAX_SIDE_ITEMS = 20
MAX_ADVICE_CHARS = 1000
MAX_SOURCE_CHARS = 300
MAX_PAIRS = 200

__all__ = ["MAX_PAIRS", "RULE_ID_RE", "CUSTOM_COLLECTION", "CUSTOM_PREFIX", "RULESET_TTL_SECONDS", "get_db", "invalidate_rule_set_cache",
           "load_custom_rules", "validate_custom_rule"]


def get_db() -> Any | None:
    """Mongo handle, or None when no URI is configured / Mongo is unreachable (-> YAML rules only)."""

    from search_service import catalog, config

    if not config.MONGO_URI:
        return None
    return catalog.get_mongo_db()


def validate_custom_rule(
    doc: Mapping[str, Any], groups: Mapping[str, list[str]], known_keys: set[str],
) -> tuple[ConflictRule | None, dict[str, str]]:
    """``(rule, {})`` when valid, else ``(None, {field: message})``."""

    errors = rule_field_errors(doc)
    rid = str(doc.get("rule_id") or "").strip()
    if not RULE_ID_RE.match(rid):
        errors["rule_id"] = f"rule_id must match {RULE_ID_RE.pattern}"
    if len(str(doc.get("advice_vi") or "")) > MAX_ADVICE_CHARS:
        errors["advice_vi"] = f"advice_vi must be at most {MAX_ADVICE_CHARS} characters"
    if len(str(doc.get("source") or "")) > MAX_SOURCE_CHARS:
        errors["source"] = f"source must be at most {MAX_SOURCE_CHARS} characters"
    sides: dict[str, tuple[str, ...]] = {}
    for side in ("a", "b"):
        items = doc.get(side)
        if not isinstance(items, (list, tuple)) or not items:
            errors[side] = "at least one ingredient or group is required"
            continue
        if len(items) > MAX_SIDE_ITEMS:
            errors[side] = f"at most {MAX_SIDE_ITEMS} items per side"
            continue
        bad = [str(x) for x in items if str(x) not in groups and str(x) not in known_keys]
        if bad:
            errors[side] = f"unknown ingredient or group: {', '.join(bad)}"
            continue
        try:
            sides[side] = _expand(items, groups, side)
        except RuleError as exc:
            errors[side] = str(exc)
    if "a" in sides and "b" in sides:
        pair_count = len({tuple(sorted((x, y))) for x in sides["a"] for y in sides["b"] if x != y})
        if pair_count == 0:
            errors["pairs"] = "a and b produce no pair of different ingredients"
        elif pair_count > MAX_PAIRS:
            errors["pairs"] = f"expands to {pair_count} pairs, at most {MAX_PAIRS} allowed"
    if errors:
        return None, errors
    return ConflictRule(
        id=rid, a=sides["a"], b=sides["b"], severity=str(doc["severity"]), timing=str(doc["timing"]),
        advice_vi=str(doc["advice_vi"]).strip(), source=str(doc["source"]).strip(),
        evidence=str(doc.get("evidence") or "moderate"),
    ), {}


def load_custom_rules(db: Any, groups: Mapping[str, list[str]], known_keys: set[str]) -> list[ConflictRule]:
    """Enabled, valid admin rules ordered by ``rule_id``; invalid ones are skipped with a warning."""

    rules: list[ConflictRule] = []
    for doc in db[CUSTOM_COLLECTION].find({"enabled": True}, max_time_ms=CUSTOM_FIND_MAX_MS):
        rule, errors = validate_custom_rule(doc, groups, known_keys)
        if rule is None:
            log.warning("skip custom conflict rule %s: %s", doc.get("rule_id"), errors)
        else:
            rules.append(rule)
    return sorted(rules, key=lambda r: r.id)
