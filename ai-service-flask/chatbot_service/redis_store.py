# -*- coding: utf-8 -*-
"""Shared Redis client for chat caches."""
from __future__ import annotations

import logging
import os
import threading
import time

logger = logging.getLogger(__name__)

RETRY_SECONDS = 30

_client = None
_checked = False
_failed_at = None
_lock = threading.Lock()


def _blocked() -> bool:
    """True while a previous attempt happened and the retry window has not elapsed."""
    if not _checked:
        return False
    return _failed_at is None or time.monotonic() - _failed_at < RETRY_SECONDS


def get_redis():
    """Return the shared client; after a failure, retry only once RETRY_SECONDS have passed."""
    global _client, _checked, _failed_at
    if _client is not None:
        return _client
    if _blocked():
        return None
    # Non-blocking: while one thread connects (DNS may outlast the connect timeout), the others return at once.
    if not _lock.acquire(blocking=False):
        return _client
    try:
        if _client is not None:
            return _client
        if _blocked():
            return None
        _checked = True
        url = (os.getenv("REDIS_URL") or "").strip()
        if not url:
            return None
        try:
            import redis
            client = redis.from_url(url, decode_responses=True, socket_connect_timeout=2)
            client.ping()
            _client = client
            _failed_at = None
            logger.info("[REDIS] Connected")
        except Exception as exc:
            logger.warning("[REDIS] Unavailable: %s", exc)
            if _client is None:
                _failed_at = time.monotonic()
        return _client
    finally:
        _lock.release()