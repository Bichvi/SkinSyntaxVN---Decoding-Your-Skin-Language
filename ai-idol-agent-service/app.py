from __future__ import annotations

import hmac
import logging
import os
import re
from typing import Any

from flask import Flask, jsonify, request
from script_council import run_script_council


def _configure_council_logging() -> None:
    council_logger = logging.getLogger("ai_idol.script_council")
    level = getattr(logging, os.getenv("AI_IDOL_CREW_LOG_LEVEL", "INFO").strip().upper(), logging.INFO)
    council_logger.setLevel(level)
    council_logger.propagate = False
    if not any(getattr(h, "_council_handler", False) for h in council_logger.handlers):
        handler = logging.StreamHandler()
        handler.setFormatter(logging.Formatter("%(asctime)s %(levelname)s %(name)s %(message)s"))
        handler._council_handler = True  # type: ignore[attr-defined]
        council_logger.addHandler(handler)


_configure_council_logging()

app = Flask(__name__)
MAX_REQUEST_BYTES = int(os.getenv("AI_IDOL_CREW_MAX_REQUEST_BYTES", "24000"))
INTERNAL_TOKEN = os.getenv("AI_IDOL_INTERNAL_TOKEN", "").strip()


def _clip(value: Any, limit: int) -> str:
    return str(value or "").strip()[:limit]


def _authorized() -> bool:
    if not INTERNAL_TOKEN:
        return True
    supplied = request.headers.get("Authorization", "")
    expected = f"Bearer {INTERNAL_TOKEN}"
    return hmac.compare_digest(supplied, expected)


def _request_id() -> str | None:
    raw = request.headers.get("X-Request-ID", "")[:64]
    cleaned = re.sub(r"[^A-Za-z0-9_.-]", "", raw)
    return cleaned or None


PURPOSES = {"product_video", "live_and_product", "live_only"}


def _normalize_payload(payload: dict[str, Any]) -> dict[str, Any]:
    raw = payload.get("source") if isinstance(payload.get("source"), dict) else {}
    purpose = str(raw.get("purpose") or "").strip().lower()
    purpose = purpose if purpose in PURPOSES else "live_only"
    evergreen = purpose == "product_video"
    page_purpose = purpose in ("product_video", "live_and_product")
    return {
        "source": {
            "name": _clip(raw.get("name"), 240),
            "brand": _clip(raw.get("brand"), 120),
            "category": _clip(raw.get("category"), 160),
            "origin": _clip(raw.get("origin"), 120),
            # Page scripts speak only the backend-made price phrases, never raw prices.
            "price": "" if page_purpose else _clip(raw.get("price"), 60),
            "market_price": "" if page_purpose else _clip(raw.get("market_price"), 60),
            "price_lines": _clip(raw.get("price_lines"), 600) if page_purpose else "",
            "ingredients": _clip(raw.get("ingredients"), 2000 if evergreen else 1000),
            "description": _clip(raw.get("description"), 1300),
            "usage": _clip(raw.get("usage"), 650),
            "skin_type": _clip(raw.get("skin_type"), 180),
            "knowledge": _clip(raw.get("knowledge"), 2200 if evergreen else 1000),
            "content_mode": _clip(raw.get("content_mode"), 80),
            "length_mode": _clip(raw.get("length_mode"), 80),
            "purpose": purpose,
            "narration_styles": _clip(raw.get("narration_styles"), 300),
        }
    }


@app.get("/api/health")
def health():
    return jsonify({"ok": True, "service": "ai-idol-script-council", "provider": "crewai"})


@app.post("/api/script-council")
def script_council():
    if not _authorized():
        return jsonify({"ok": False, "error": "Unauthorized"}), 401
    if request.content_length and request.content_length > MAX_REQUEST_BYTES:
        return jsonify({"ok": False, "error": "Request is too large"}), 413
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"ok": False, "error": "JSON object is required"}), 400
    normalized = _normalize_payload(payload)
    if not normalized["source"]["name"]:
        return jsonify({"ok": False, "error": "Product name is required"}), 400
    try:
        script = run_script_council(normalized, request_id=_request_id())
        return jsonify({"ok": True, "script": script, "provider": "crewai", "agents": 2})
    except Exception as exc:
        app.logger.exception("Script Council failed")
        return jsonify({"ok": False, "error": str(exc)[:600]}), 503


if __name__ == "__main__":
    app.run(host="0.0.0.0", port=int(os.getenv("AI_IDOL_CREW_PORT", "5013")))
