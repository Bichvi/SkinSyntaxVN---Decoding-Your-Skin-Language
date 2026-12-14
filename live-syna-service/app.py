"""Flask app factory for live-syna-service (composition root)."""

from __future__ import annotations

import logging

from flask import Flask

from config import Settings
from live_syna.llm import LlmPool, build_clients
from live_syna.routes import live_syna_bp
from live_syna.service import LiveSynaService

logger = logging.getLogger("live_syna")


def _configure_logging() -> None:
    root = logging.getLogger()
    if not root.handlers:
        logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s %(message)s")


def create_app(settings: Settings | None = None, service: LiveSynaService | None = None) -> Flask:
    _configure_logging()
    settings = settings or Settings.from_env()
    if not settings.service_token:
        logger.warning("LIVE_SYNA_SERVICE_TOKEN is empty; every request will get 401")
    if service is None:
        clients = build_clients(settings.groq_api_keys, settings.google_api_keys, settings.llm_budget_s)
        if not clients:
            logger.warning("live syna has no LLM client configured; answers will be llm_unavailable")
        pool = LlmPool(clients)
        service = LiveSynaService(pool.available, settings.llm_budget_s, pool.mark_cooldown)
    app = Flask(__name__)
    app.config["LIVE_SYNA_SERVICE_TOKEN"] = settings.service_token
    app.extensions["live_syna_service"] = service
    app.register_blueprint(live_syna_bp)
    return app


app = create_app()
