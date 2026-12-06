"""Bounded process-local response cache with optional Redis backing."""

from __future__ import annotations

import hashlib
import json
import logging
import time
from collections import OrderedDict
from concurrent.futures import ThreadPoolExecutor
from threading import BoundedSemaphore, Event, Lock
from typing import Any, Callable
from uuid import uuid4

from . import config

logger = logging.getLogger(__name__)


class ResponseCache:
    """Cache public data only, with bounded background refresh and miss leases."""

    def __init__(self, ttl_seconds: int = config.RESPONSE_CACHE_TTL, max_items: int = 256) -> None:
        self.ttl_seconds = min(300, max(0, ttl_seconds))
        self.max_items = max(1, max_items)
        self._items: OrderedDict[str, tuple[float, dict[str, Any]]] = OrderedDict()
        self._lock = Lock()
        self._flights: dict[str, Event] = {}
        self._refresh_slots = BoundedSemaphore(2)
        self._executor = ThreadPoolExecutor(max_workers=2, thread_name_prefix="public-recommendation")

    @staticmethod
    def key(payload: dict[str, Any]) -> str:
        # Cache only anonymous catalog recommendations. Personal profile and
        # history responses stay out of shared Redis and process memory.
        private_fields = ("user_id", "email", "skin_type", "skin_concerns",
                          "sensitive_level", "avoid_ingredients", "current_routine",
                          "view_history", "user_profile")
        if any(payload.get(field) for field in private_fields):
            return ""
        try:
            from shared.redis_store import get_redis
            from shared.redis_kit.keys import SEARCH_CACHE_GEN
            client = get_redis()
            generation = int(client.get(SEARCH_CACHE_GEN) or 0) if client else 0
        except Exception:
            generation = 0
        canonical = json.dumps(payload, ensure_ascii=False, sort_keys=True, default=str)
        return f"recommendation:v3:g{generation}:" + hashlib.sha256(canonical.encode("utf-8")).hexdigest()

    def get(self, key: str) -> dict[str, Any] | None:
        """Read local/Redis cache, returning ``None`` on all cache failures."""

        if not key or self.ttl_seconds <= 0:
            return None
        try:
            with self._lock:
                entry = self._items.get(key)
                if entry and entry[0] > time.monotonic():
                    self._items.move_to_end(key)
                    return dict(entry[1])
                self._items.pop(key, None)
            from shared.redis_store import get_redis

            client = get_redis()
            raw = client.get(key) if client else None
            value = json.loads(raw) if raw else None
            return value if isinstance(value, dict) else None
        except Exception as exc:
            logger.debug("Recommendation cache read skipped: %s", type(exc).__name__)
            return None

    def set(self, key: str, value: dict[str, Any]) -> None:
        """Write local cache and best-effort Redis cache."""
        self._store(key, value, self.ttl_seconds)

    def _store(self, key: str, value: dict[str, Any], ttl: int) -> None:

        if not key or self.ttl_seconds <= 0:
            return
        try:
            with self._lock:
                self._items[key] = (time.monotonic() + ttl, dict(value))
                self._items.move_to_end(key)
                while len(self._items) > self.max_items:
                    self._items.popitem(last=False)
            from shared.redis_store import get_redis

            client = get_redis()
            if client:
                client.setex(key, ttl, json.dumps(value, ensure_ascii=False))
        except Exception as exc:
            logger.debug("Recommendation cache write skipped: %s", type(exc).__name__)

    def remember(self, key: str, load: Callable[[], dict[str, Any]]) -> tuple[dict[str, Any], bool]:
        """Return (data, cache_hit); never delay a stale response for its refresh.

        Generation is part of key, captured before loading. Invalidation during
        a build cannot publish that response under the new generation.
        """
        if not key or self.ttl_seconds <= 0:
            return load(), False
        entry = self.get(key)
        if entry is not None and isinstance(entry.get("data"), dict):
            if entry.get("fresh_until", 0) <= time.time() and self._refresh_slots.acquire(blocking=False):
                owner = self._claim(key)
                if owner is None:
                    self._refresh_slots.release()
                else:
                    try:
                        self._executor.submit(self._refresh, key, load, owner)
                    except RuntimeError:
                        self._release(key, owner)
                        self._refresh_slots.release()
            return dict(entry["data"]), True
        owner = self._claim(key)
        if owner is None:
            # A bounded cold wait shares the producer across PHP/Flask workers.
            deadline = time.monotonic() + 3
            while time.monotonic() < deadline:
                time.sleep(0.05)
                entry = self.get(key)
                if entry is not None and isinstance(entry.get("data"), dict):
                    return dict(entry["data"]), True
            return load(), False  # A failed producer must not block forever.
        try:
            data = load()
            self._publish(key, data, owner)
            return data, False
        finally:
            self._release(key, owner)

    def _claim(self, key: str) -> tuple[Any, str] | None:
        with self._lock:
            if key in self._flights:
                return None
            self._flights[key] = Event()
        token = uuid4().hex
        try:
            from shared.redis_store import get_redis
            client = get_redis()
            if client is not None and not client.set(key + ":lease", token, nx=True, ex=30):
                self._release(key, (None, token))
                return None
            return client, token
        except Exception:
            # Keep process-local protection when Redis is unavailable.
            return None, token

    def _publish(self, key: str, data: dict[str, Any], owner: tuple[Any, str]) -> None:
        if data.get("ok") is False:
            return
        entry = {"data": data, "fresh_until": time.time() + self.ttl_seconds}
        ttl = self.ttl_seconds + 120
        client, token = owner
        if client is None:
            self._store(key, entry, ttl)
            return
        script = """
if redis.call('GET', KEYS[1]) ~= ARGV[1] then return 0 end
redis.call('SETEX', KEYS[2], ARGV[2], ARGV[3])
return 1
"""
        try:
            if client.eval(script, 2, key + ":lease", key, token, ttl, json.dumps(entry, ensure_ascii=False)):
                with self._lock:
                    self._items[key] = (time.monotonic() + ttl, entry)
                    self._items.move_to_end(key)
                    while len(self._items) > self.max_items:
                        self._items.popitem(last=False)
        except Exception as exc:
            logger.debug("Recommendation cache publish skipped: %s", type(exc).__name__)

    def _release(self, key: str, owner: tuple[Any, str]) -> None:
        client, token = owner
        if client is not None:
            try:
                client.eval("if redis.call('GET',KEYS[1]) == ARGV[1] then return redis.call('DEL',KEYS[1]) end return 0",
                            1, key + ":lease", token)
            except Exception:
                pass
        with self._lock:
            completed = self._flights.pop(key, None)
            if completed is not None:
                completed.set()

    def _refresh(self, key: str, load: Callable[[], dict[str, Any]], owner: tuple[Any, str]) -> None:
        try:
            self._publish(key, load(), owner)
        except Exception as exc:
            logger.debug("Recommendation background refresh skipped: %s", type(exc).__name__)
        finally:
            self._release(key, owner)
            self._refresh_slots.release()
