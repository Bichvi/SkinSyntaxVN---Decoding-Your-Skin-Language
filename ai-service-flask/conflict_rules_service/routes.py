"""Internal CRUD for admin conflict rules (Mongo ``conflict_rules_custom``). Every write re-applies the rule set."""

from __future__ import annotations

import logging
from datetime import datetime, timezone
from typing import Any

from flask import Blueprint, jsonify, request

from graph_sync import conflict_apply, conflicts, custom_rules
from graph_sync.ingredients import load_aliases
from search_service.routes import is_authorized

log = logging.getLogger(__name__)

conflict_rules_bp = Blueprint("conflict_rules_bp", __name__)

_RULE_FIELDS = ("a", "b", "severity", "timing", "evidence", "advice_vi", "source", "enabled")
_index_ready = False


def _db() -> Any | None:
    global _index_ready
    db = custom_rules.get_db()
    if db is not None and not _index_ready:
        try:
            db[custom_rules.CUSTOM_COLLECTION].create_index("rule_id", unique=True)
            _index_ready = True
        except Exception as exc:  # best effort, retried on the next request
            log.warning("conflict_rules index not created: %s", type(exc).__name__)
    return db


def _iso(value: Any) -> Any:
    return value.isoformat() if isinstance(value, datetime) else value


def _public(doc: dict[str, Any]) -> dict[str, Any]:
    return {k: _iso(v) for k, v in doc.items() if k != "_id"}


def _known_keys() -> set[str]:
    return {e.key for e in load_aliases().values()}


def _pairs(rule: Any) -> int:
    return len({tuple(sorted((x, y))) for x in rule.a for y in rule.b if x != y})


def _stored_pairs(doc: dict[str, Any]) -> int:
    """Pair count of a stored rule, 0 when it no longer validates (e.g. a removed ingredient)."""

    rule, _ = _validate(doc)
    return _pairs(rule) if rule is not None else 0


def _apply() -> dict[str, Any]:
    try:
        return conflict_apply.apply_conflict_rules()
    except Exception as exc:
        log.warning("apply_conflict_rules failed: %s", exc)
        return {"rules": 0, "conflict_pairs": 0, "synced": False, "warning": "apply_failed"}


def _body() -> dict[str, Any]:
    data = request.get_json(silent=True)
    return data if isinstance(data, dict) else {}


def _unavailable():
    return jsonify({"error": "database_unavailable"}), 503


@conflict_rules_bp.before_request
def _guard():
    if not is_authorized():
        return jsonify({"error": "unauthorized"}), 401
    return None


@conflict_rules_bp.get("/api/internal/conflict-rules")
def list_rules():
    raw = conflicts._load_raw(str(conflicts.CONFLICT_RULES_PATH))
    base = [{"id": r.get("id"), "a": r.get("a"), "b": r.get("b"), "severity": r.get("severity"),
             "timing": r.get("timing"), "evidence": r.get("evidence"), "advice_vi": r.get("advice_vi"),
             "source": r.get("source")} for r in raw.get("rules") or []]
    db = custom_rules.get_db()
    custom: list[dict[str, Any]] = []
    if db is not None:
        for doc in db[custom_rules.CUSTOM_COLLECTION].find({}):
            d = _public(doc)
            d["id"] = d.get("rule_id")
            custom.append(d)
        custom.sort(key=lambda d: str(d.get("rule_id")))
    ingredients: dict[str, dict[str, Any]] = {}
    for e in load_aliases().values():
        if e.role in ("active", "uv_filter") and e.key not in ingredients:
            ingredients[e.key] = {"key": e.key, "inci": e.inci, "name_vi": e.name_vi}
    groups = [{"name": n, "keys": list(k)} for n, k in conflicts.load_yaml_groups().items()]
    return jsonify({"base_rules": base, "custom_rules": custom,
                    "ingredients": sorted(ingredients.values(), key=lambda i: i["key"]), "groups": groups})


def _validate(doc: dict[str, Any]):
    return custom_rules.validate_custom_rule(doc, conflicts.load_yaml_groups(), _known_keys())


@conflict_rules_bp.post("/api/internal/conflict-rules")
def create_rule():
    db = _db()
    if db is None:
        return _unavailable()
    body = _body()
    doc = {k: body[k] for k in _RULE_FIELDS if k in body}
    doc["rule_id"] = str(body.get("rule_id") or "").strip()
    doc["enabled"] = bool(body.get("enabled", True))
    rule, errors = _validate(doc)
    if rule is None:
        return jsonify({"errors": errors}), 422
    coll = db[custom_rules.CUSTOM_COLLECTION]
    if coll.find_one({"rule_id": doc["rule_id"]}) is not None:
        return jsonify({"errors": {"rule_id": "rule_id already exists"}}), 409
    now = datetime.now(timezone.utc)
    actor = str(body.get("actor") or "")
    doc.update(created_by=actor, updated_by=actor, created_at=now, updated_at=now)
    try:
        coll.insert_one(dict(doc))
    except Exception as exc:
        if exc.__class__.__name__ == "DuplicateKeyError":
            return jsonify({"errors": {"rule_id": "rule_id already exists"}}), 409
        raise
    return jsonify({"rule": _public(doc), "pairs": _pairs(rule), "apply": _apply()}), 201


@conflict_rules_bp.put("/api/internal/conflict-rules/<rule_id>")
def update_rule(rule_id: str):
    db = _db()
    if db is None:
        return _unavailable()
    coll = db[custom_rules.CUSTOM_COLLECTION]
    existing = coll.find_one({"rule_id": rule_id})
    if existing is None:
        return jsonify({"error": "not_found"}), 404
    body = _body()
    changes = {k: body[k] for k in _RULE_FIELDS if k in body}
    if "enabled" in changes:
        changes["enabled"] = bool(changes["enabled"])
    merged = {**existing, **changes}
    rule = None
    if set(changes) == {"enabled"} and changes["enabled"] is False:
        pairs = None          # disabling needs no ingredient check (its ingredients may have left the aliases)
    else:
        rule, errors = _validate(merged)
        if rule is None:
            return jsonify({"errors": errors}), 422
        pairs = _pairs(rule)
    changes.update(updated_by=str(body.get("actor") or ""), updated_at=datetime.now(timezone.utc))
    res = coll.update_one({"rule_id": rule_id}, {"$set": changes})
    if not getattr(res, "matched_count", 1):
        return jsonify({"error": "not_found"}), 404
    merged.update(changes)
    if pairs is None:
        pairs = _stored_pairs(merged)
    return jsonify({"rule": _public(merged), "pairs": pairs, "apply": _apply()}), 200


@conflict_rules_bp.delete("/api/internal/conflict-rules/<rule_id>")
def delete_rule(rule_id: str):
    db = _db()
    if db is None:
        return _unavailable()
    res = db[custom_rules.CUSTOM_COLLECTION].delete_one({"rule_id": rule_id})
    if not getattr(res, "deleted_count", 0):
        return jsonify({"error": "not_found"}), 404
    return jsonify({"deleted": rule_id, "apply": _apply()}), 200
