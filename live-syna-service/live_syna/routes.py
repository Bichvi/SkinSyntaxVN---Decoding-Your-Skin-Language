"""Flask blueprint: POST /api/live/syna/answer and GET /health."""

from __future__ import annotations

import hmac
import logging

from flask import Blueprint, current_app, jsonify, request

from .errors import ValidationError

logger = logging.getLogger("live_syna")
live_syna_bp = Blueprint("live_syna", __name__)

MAX_QUESTION = 500
MAX_PRODUCTS = 15
_LIMITS = {"ingredients": 400, "description": 500, "usage": 300, "skin_type": 120}
_TEXT_FIELDS = ("id", "name", "brand", "type", "origin")


def _text(value, limit: int) -> str:
    return str(value if value is not None else "").strip()[:limit]


def _num(value):
    if isinstance(value, bool) or value is None:
        return None
    return value if isinstance(value, (int, float)) else None


def validate_request(payload) -> tuple[str, list[dict]]:
    if not isinstance(payload, dict):
        raise ValidationError("body")
    question = payload.get("question")
    if not isinstance(question, str) or not question.strip() or len(question.strip()) > MAX_QUESTION:
        raise ValidationError("question")
    products = payload.get("products")
    if not isinstance(products, list) or not 1 <= len(products) <= MAX_PRODUCTS:
        raise ValidationError("products")
    clean = []
    for p in products:
        if not isinstance(p, dict):
            raise ValidationError("products")
        item = {k: _text(p.get(k), 200) for k in _TEXT_FIELDS}
        if not item["id"] or not item["name"]:
            raise ValidationError("products")
        item["price"] = _num(p.get("price"))
        item["live_price"] = _num(p.get("live_price"))
        item["stock"] = _num(p.get("stock"))
        item["pinned"] = bool(p.get("pinned"))
        for key, limit in _LIMITS.items():
            item[key] = _text(p.get(key), limit)
        clean.append(item)
    return question.strip(), clean


def _is_authorized() -> bool:
    expected = current_app.config.get("LIVE_SYNA_SERVICE_TOKEN") or ""
    if not expected:
        return False
    provided = request.headers.get("X-Internal-Token", "")
    return hmac.compare_digest(provided.encode("utf-8"), expected.encode("utf-8"))


@live_syna_bp.get("/health")
def health():
    return jsonify({"ok": True})


@live_syna_bp.post("/api/live/syna/answer")
def answer():
    if not _is_authorized():
        return jsonify({"error": "unauthorized"}), 401
    try:
        question, products = validate_request(request.get_json(silent=True))
    except ValidationError as exc:
        return jsonify({"error": "invalid_request", "field": exc.field}), 400
    try:
        body = current_app.extensions["live_syna_service"].answer(question, products)
    except Exception as exc:  # last-resort boundary
        logger.error("live syna answer failed: %s", type(exc).__name__)
        body = {"ok": False, "reason": "llm_unavailable"}
    return jsonify(body)
