"""Món tương đương trong shop cho sản phẩm quét mà shop không bán: cùng loại, cùng hoạt chất nhiều nhất."""

from __future__ import annotations

import logging
from typing import Any, Callable, Mapping, Sequence

from graph_sync.ingredients import parse_ingredients

from .catalog_match import _jaccard
from .shop_match import SEARCH_TOP_K

logger = logging.getLogger(__name__)

EQUIV_MIN_ACTIVE_SHARE = 0.34
EQUIV_MIN_JACCARD_NO_ACTIVES = 0.3
MAX_EQUIVALENTS = 3
MAX_QUERY_ACTIVES = 5
MAX_SHARED_NAMES = 3
TYPE_LABEL_VI = {"cleanser": "sữa rửa mặt", "toner": "toner", "serum": "serum", "moisturizer": "kem dưỡng",
                 "sunscreen": "kem chống nắng", "mask": "mặt nạ"}


def find_equivalents(*, scan_pairs: Sequence[tuple[str, int | None]], active_keys: Sequence[str],
                     active_names: Mapping[str, str], type_label_vi: str,
                     type_categories: frozenset[str] | None, products_by_id: Mapping[str, Mapping[str, Any]],
                     search: Callable[[str], Sequence[str]] | None,
                     text_loader: Callable[[Sequence[str]], Mapping[str, Mapping[str, str]]],
                     aliases: Mapping[str, Any],
                     keep: Callable[[str, list[tuple[str, int | None]]], bool]) -> list[dict]:
    """Tối đa 3 món còn hàng, đúng loại, chung nhiều hoạt chất nhất. Không bao giờ raise: lỗi nghĩa là []."""

    if search is None:
        return []
    try:
        return _find(scan_pairs, active_keys, active_names, type_label_vi, type_categories, products_by_id, search,
                     text_loader, aliases, keep)
    except Exception as exc:
        logger.warning("label equivalents skipped: %s", type(exc).__name__)
        return []


def _find(scan_pairs, active_keys, active_names, type_label_vi, type_categories, products_by_id, search,
          text_loader, aliases, keep) -> list[dict]:
    actives = list(dict.fromkeys(active_keys))
    names = [str(active_names.get(k) or k) for k in actives[:MAX_QUERY_ACTIVES]]
    query = f"{type_label_vi} {' '.join(names)}".strip()
    ids: list[str] = []
    for pid in list(search(query))[:SEARCH_TOP_K]:
        pid = str(pid)
        p = products_by_id.get(pid)
        if p is None or pid in ids or not p.get("in_stock"):
            continue
        if type_categories is not None and not (set(p.get("category_keys") or []) & type_categories):
            continue
        ids.append(pid)
    if not ids:
        return []
    texts = text_loader(ids)
    scan_keys = [k for k, _ in scan_pairs]
    scored: list[tuple[float, float, str, list[str], list[tuple[str, int | None]]]] = []
    for pid in ids:
        doc = texts.get(pid) or {}
        refs = parse_ingredients(doc.get("full"), aliases) or parse_ingredients(doc.get("sach"), aliases)
        if not refs:
            continue
        pairs = [(r.key, r.rank) for r in refs]
        cand_keys = {k for k, _ in pairs}
        jac = _jaccard(list(scan_keys), [k for k, _ in pairs])
        shared = [k for k in actives if k in cand_keys]
        if actives:
            share = len(shared) / len(actives)
            if not shared or share < EQUIV_MIN_ACTIVE_SHARE:
                continue
        else:
            share = 0.0
            if jac < EQUIV_MIN_JACCARD_NO_ACTIVES:
                continue
        scored.append((share, jac, pid, shared, pairs))
    scored.sort(key=lambda t: (-t[0], -t[1], t[2]))
    out: list[dict] = []
    for share, jac, pid, shared, pairs in scored:
        if not keep(pid, pairs):
            continue
        params = [str(active_names.get(k) or k) for k in shared[:MAX_SHARED_NAMES]]
        out.append({"product_id": pid, "reason_code": "similar_formula", "reason_params": params, "overlaps": []})
        if len(out) >= MAX_EQUIVALENTS:
            break
    return out
