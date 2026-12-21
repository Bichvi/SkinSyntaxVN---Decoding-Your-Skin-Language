"""Chỉ mục công thức INCI của cả catalog, dựng nền một lần: tra ứng viên theo công thức khi tìm kiếm chậm/lạnh.

Không bao giờ raise; chưa dựng xong thì ``ready()`` là False và người gọi giữ hành vi cũ.
"""

from __future__ import annotations

import logging
import threading
from typing import Any, Callable, Mapping, Sequence

from graph_sync.ingredients import parse_ingredients

from .catalog_match import JACCARD_FIRST_N

logger = logging.getLogger(__name__)

BATCH_SIZE = 200


class InciIndex:
    def __init__(self, *, products: Callable[[], Sequence[Mapping[str, Any]]],
                 text_loader: Callable[[Sequence[str]], Mapping[str, Mapping[str, str]]],
                 aliases: Callable[[], Mapping[str, Any]]) -> None:
        self._products = products
        self._text_loader = text_loader
        self._aliases = aliases
        self._lock = threading.Lock()
        self._keys: dict[str, frozenset[str]] = {}
        self._cats: dict[str, frozenset[str]] = {}
        self._ready = False
        self._started = False

    def ready(self) -> bool:
        return self._ready

    def start(self) -> None:
        """Chạy build() trong luồng nền (daemon), chỉ một lần."""

        with self._lock:
            if self._started:
                return
            self._started = True
        threading.Thread(target=self.build, name="label-inci-index", daemon=True).start()

    def build(self) -> None:
        try:
            products = [p for p in self._products() if p.get("id") is not None]
            aliases = self._aliases()
            keys: dict[str, frozenset[str]] = {}
            cats: dict[str, frozenset[str]] = {}
            for i in range(0, len(products), BATCH_SIZE):
                batch = products[i:i + BATCH_SIZE]
                texts = self._text_loader([str(p["id"]) for p in batch])
                for p in batch:
                    pid = str(p["id"])
                    doc = texts.get(pid) or {}
                    refs = parse_ingredients(doc.get("full"), aliases) or parse_ingredients(doc.get("sach"), aliases)
                    if refs:
                        # Chỉ giữ N khóa đầu: cùng quy tắc Jaccard của shop_match.
                        keys[pid] = frozenset(r.key for r in refs[:JACCARD_FIRST_N])
                        cats[pid] = frozenset(p.get("category_keys") or [])
            with self._lock:
                self._keys, self._cats, self._ready = keys, cats, True
            logger.info("label inci index ready products=%d", len(keys))
        except Exception as exc:
            logger.warning("label inci index build failed: %s", type(exc).__name__)

    def keys_for(self, type_categories: frozenset[str] | None) -> dict[str, frozenset[str]]:
        """{product_id: khóa INCI}, lọc theo danh mục loại sản phẩm (None = tất cả). Rỗng khi chưa sẵn sàng."""

        try:
            if not self._ready:
                return {}
            keys, cats = self._keys, self._cats
            if type_categories is None:
                return dict(keys)
            return {pid: k for pid, k in keys.items() if cats.get(pid, frozenset()) & type_categories}
        except Exception:
            return {}


def warm_search(search_parts: Callable[[], Mapping[str, Any]]) -> None:
    """Gọi tìm kiếm lai một lần cho nóng; nuốt mọi lỗi."""

    try:
        search_parts()["memo"].hits("warmup")
    except Exception as exc:
        logger.warning("label search warmup failed: %s", type(exc).__name__)


def start_warmup(search_parts: Callable[[], Mapping[str, Any]]) -> None:
    threading.Thread(target=warm_search, args=(search_parts,), name="label-search-warmup", daemon=True).start()
