"""Apply the merged conflict rules: rewrite Neo4j CONFLICTS_WITH edges, then bump the cache scope."""

from __future__ import annotations

import logging
from typing import Any, Callable

from .conflicts import invalidate_rule_set_cache

log = logging.getLogger("graph_sync")


NEO4J_TIMEOUT_S = 10.0


def _default_driver() -> Any:
    """Driver with bounded connect / acquire / retry time so an admin write cannot hang on a slow Neo4j."""

    from neo4j import GraphDatabase

    from .config import load_settings

    settings = load_settings()
    if not settings.neo4j_password:
        raise RuntimeError("NEO4J_PASSWORD is not set")
    driver = GraphDatabase.driver(
        settings.neo4j_uri, auth=(settings.neo4j_user, settings.neo4j_password),
        connection_timeout=NEO4J_TIMEOUT_S, connection_acquisition_timeout=NEO4J_TIMEOUT_S,
        max_transaction_retry_time=NEO4J_TIMEOUT_S)
    driver.verify_connectivity()
    return driver


def _batch_size() -> int:
    from .config import load_settings

    return load_settings().batch_size


def apply_conflict_rules(*, driver_factory: Callable[[], Any] | None = None,
                         publish: Callable[..., Any] | None = None) -> dict[str, Any]:
    """invalidate rule cache -> compute pairs -> write Neo4j (failure = ``synced False`` + warning)
    -> ``publish_invalidate("conflict_rules")`` (always)."""

    from .__main__ import compute_conflict_pairs

    invalidate_rule_set_cache()
    pairs, names, rule_set = compute_conflict_pairs()
    result: dict[str, Any] = {"rules": len(rule_set.rules), "conflict_pairs": len(pairs),
                              "synced": False, "warning": None}
    driver = None
    try:
        driver = (driver_factory or _default_driver)()
        from .load import GraphLoader

        GraphLoader(driver, batch_size=_batch_size()).load_conflicts(pairs, names)
        result["synced"] = True
    except Exception as exc:  # Neo4j down/misconfigured must not block the cache bump
        log.warning("conflict rules: Neo4j sync failed (%s)", type(exc).__name__)
        result["warning"] = f"Neo4j sync failed: {type(exc).__name__}"
    finally:
        if driver is not None:
            try:
                driver.close()
            except Exception:
                pass
    if publish is None:
        from shared.redis_kit.pubsub import publish_invalidate as publish
    try:
        publish("conflict_rules")
    except Exception as exc:
        log.warning("conflict rules: publish_invalidate failed (%s)", type(exc).__name__)
    return result
