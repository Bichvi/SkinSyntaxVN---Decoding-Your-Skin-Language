"""Graceful Redis singleton used by response caches."""

from __future__ import annotations

import logging
import os
import time
from threading import Lock
from typing import Any

logger = logging.getLogger(__name__)
_redis: Any | None = None
_redis_attempted = False
_failed_at: float | None = None
_redis_lock = Lock()

RETRY_SECONDS = 30


def _retry_due() -> bool:
    """True when the last attempt failed and RETRY_SECONDS have passed."""

    return _redis is None and _failed_at is not None and time.monotonic() - _failed_at >= RETRY_SECONDS


def get_redis() -> Any | None:
    """Return a Redis client or ``None`` when Redis is unavailable."""

    global _redis, _redis_attempted, _failed_at
    if _redis_attempted and not _retry_due():
        return _redis
    with _redis_lock:
        if _redis_attempted and not _retry_due():
            return _redis
        _redis_attempted = True
        try:
            import redis

            client = redis.Redis.from_url(
                os.getenv("REDIS_URL", "redis://127.0.0.1:6379/0"),
                socket_connect_timeout=float(os.getenv("REDIS_CONNECT_TIMEOUT", "0.2")),
                socket_timeout=float(os.getenv("REDIS_TIMEOUT", "0.4")),
                decode_responses=True,
            )
            client.ping()
            _redis = client
            _failed_at = None
        except Exception as exc:  # pragma: no cover - environment dependent
            logger.info("Redis unavailable; using in-process cache: %s", type(exc).__name__)
            _redis = None
            _failed_at = time.monotonic()
        return _redis


def reset_redis_singleton() -> None:
    """Reset the Redis factory for tests or worker restarts."""

    global _redis, _redis_attempted, _failed_at
    with _redis_lock:
        _redis = None
        _redis_attempted = False
        _failed_at = None
