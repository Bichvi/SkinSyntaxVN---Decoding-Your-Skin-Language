"""Nhận diện sản phẩm quét nhãn trong shop: cùng brand + cùng loại + công thức khớp, gom các biến thể dung tích."""

from __future__ import annotations

import logging
import re
from dataclasses import dataclass
from typing import Any, Callable, Mapping, Sequence

from graph_sync.ingredients import parse_ingredients

from .catalog_match import _jaccard, _significant, _tokens
from .skin_fit import fold

logger = logging.getLogger(__name__)

SAME_BRAND_MIN_JACCARD = 0.5
HIGH_JACCARD = 0.8
SAME_LINE_JACCARD = 0.9
AMBIGUOUS_GAP = 0.05
NAME_TIEBREAK = 0.10
SEARCH_TOP_K = 20
SEARCH_TIMEOUT_S = 1.5
MAX_CANDIDATE_LINES = 3

_SIZE_RE = re.compile(r"(\d+(?:[.,]\d+)?)\s*(fl\s*oz|ml|gr|g|oz)\b")
_SIZE_STRIP_RE = re.compile(r"\d+(?:[.,]\d+)?\s*(?:fl\s*oz|ml|gr|g|oz)\b")
_TAG_RE = re.compile(r"\[[^\]]*\]|\([^)]*\)")
_LEAD_COMBO_RE = re.compile(r"^\s*combo(?:\s+\d+)?\b")
# Từ mô tả tiếng Anh -> tiếng Việt, chỉ để mở rộng token tên khi xếp hạng (không dùng để lọc).
_EN_VI = {
    "normal to oily": ("thuong den da dau",), "normal to dry": ("thuong den kho",),
    "foaming": ("sach sau", "tao bot"), "hydrating": ("duong am", "thuong den kho"),
    "moisturizing": ("duong am",), "oily": ("dau",), "dry": ("kho",), "acne": ("mun",), "blemish": ("mun",),
    "sensitive": ("nhay cam",), "gentle": ("diu nhe",), "exfoliating": ("tay te bao chet",),
    "brightening": ("sang da",),
}
_EN_VI_ORDER = sorted(_EN_VI, key=len, reverse=True)
_LEAD_MINI_RE = re.compile(r"^\s*\[\s*mini\s*\]\s*")


@dataclass(frozen=True)
class Variant:
    product_id: str
    name: str
    size_label: str
    is_combo: bool
    in_stock: bool


@dataclass(frozen=True)
class Line:
    name: str
    base_name: str
    variants: tuple[Variant, ...]
    selected_variant_id: str | None
    score: float
    keys: tuple[tuple[str, int | None], ...]


@dataclass(frozen=True)
class Identification:
    status: str  # "matched" | "ambiguous" | "none"
    line: Line | None
    candidates: tuple[Line, ...]


NONE = Identification("none", None, ())


def norm_brand(text: str) -> str:
    return re.sub(r"[^a-z0-9]", "", fold(text))


def base_name(name: str) -> str:
    """Tên gốc không kèm tag, combo, dung tích: các size cùng dòng có cùng base_name."""

    text = _TAG_RE.sub(" ", fold(name))
    text = _LEAD_COMBO_RE.sub(" ", text)
    text = text.split("+", 1)[0]
    text = _SIZE_STRIP_RE.sub(" ", text)
    return re.sub(r"\s+", " ", text).strip()


def is_combo(name: str) -> bool:
    text = _LEAD_MINI_RE.sub("", fold(name)).strip()
    return text.startswith("combo") or "+" in text


def parse_size(text: str) -> tuple[float, str] | None:
    m = _SIZE_RE.search(fold(text))
    if not m:
        return None
    unit = m.group(2)
    unit = "oz" if "oz" in unit else ("g" if unit in ("g", "gr") else "ml")
    return float(m.group(1).replace(",", ".")), unit


def pick_variant(variants: Sequence[Variant], scanned: tuple[float, str] | None, sold: Mapping[str, float]) -> str | None:
    """Ưu tiên còn hàng; có size thì gần nhất cùng đơn vị (hòa: size lớn hơn), không thì bán chạy nhất."""

    if not variants:
        return None
    pool = [v for v in variants if v.in_stock] or list(variants)
    if scanned is not None:
        sized = [(parse_size(v.size_label or v.name), v) for v in pool]
        same = [(s, v) for s, v in sized if s is not None and s[1] == scanned[1]]
        if same:
            same.sort(key=lambda sv: (abs(sv[0][0] - scanned[0]), -sv[0][0]))
            return same[0][1].product_id
    return max(pool, key=lambda v: float(sold.get(v.product_id, 0) or 0)).product_id


def _scan_tokens(name: str) -> set[str]:
    """Token đặc trưng của tên quét, thêm từ tiếng Việt tương ứng với mô tả tiếng Anh."""

    text = fold(name)
    extra: list[str] = []
    for phrase in _EN_VI_ORDER:
        pattern = r"\b" + re.escape(phrase) + r"\b"
        if re.search(pattern, text):
            extra.extend(_EN_VI[phrase])
            text = re.sub(pattern, " ", text)
    return _significant(_tokens(fold(name)) | _tokens(" ".join(extra)))


def _pid(product: Mapping[str, Any]) -> str:
    return str(product.get("id") or product.get("ma_san_pham") or "")


def _name(product: Mapping[str, Any]) -> str:
    return str(product.get("ten_san_pham") or product.get("name") or "")


def _refs(doc: Mapping[str, str] | None, aliases: Mapping[str, Any]) -> list[Any]:
    doc = doc or {}
    return parse_ingredients(doc.get("full"), aliases) or parse_ingredients(doc.get("sach"), aliases)


def _variant(product: Mapping[str, Any]) -> Variant:
    size = parse_size(_name(product))
    label = f"{size[0]:g}{size[1]}" if size else ""
    return Variant(_pid(product), _name(product), label, is_combo(_name(product)), bool(product.get("in_stock")))


def identify(*, name: str, brand: str, net_size: str, scan_keys: Sequence[str],
             products: Sequence[Mapping[str, Any]], type_categories: frozenset[str] | None,
             text_loader: Callable[[Sequence[str]], Mapping[str, Mapping[str, str]]],
             aliases: Mapping[str, Any],
             search: Callable[[str], Sequence[str]] | None = None,
             formula_pool: Callable[[frozenset[str] | None], Mapping[str, frozenset[str]]] | None = None
             ) -> Identification:
    """Dòng sản phẩm của shop khớp nhãn quét. Không bao giờ raise: lỗi nghĩa là "none"."""

    try:
        return _identify(name, brand, net_size, scan_keys, products, type_categories, text_loader, aliases, search,
                         formula_pool)
    except Exception as exc:
        logger.warning("label shop match skipped: %s", type(exc).__name__)
        return NONE


def _identify(name, brand, net_size, scan_keys, products, type_categories, text_loader, aliases, search,
              formula_pool=None):
    if not scan_keys:
        return NONE
    by_id = {_pid(p): p for p in products if _pid(p)}
    scan_brand = norm_brand(brand)

    def in_type(p: Mapping[str, Any]) -> bool:
        return type_categories is None or bool(set(p.get("category_keys") or []) & type_categories)

    pool: dict[str, Mapping[str, Any]] = {}
    if scan_brand:
        for pid, p in by_id.items():
            if norm_brand(p.get("thuong_hieu")) == scan_brand:
                pool[pid] = p
    if search is not None:
        try:
            for pid in list(search(f"{brand} {name}".strip()))[:SEARCH_TOP_K]:
                if str(pid) in by_id:
                    pool.setdefault(str(pid), by_id[str(pid)])
        except Exception as exc:
            logger.warning("label shop search skipped: %s", type(exc).__name__)
    pool = {pid: p for pid, p in pool.items() if in_type(p)}
    # Không brand hoặc tìm kiếm không ra gì: lấy ứng viên theo công thức từ chỉ mục INCI (nếu đã dựng xong).
    if formula_pool is not None and (not scan_brand or not pool):
        try:
            scored = []
            for pid, keys in formula_pool(type_categories).items():
                if pid in by_id and pid not in pool:
                    jac = _jaccard(list(scan_keys), list(keys))
                    if jac >= HIGH_JACCARD:
                        scored.append((jac, pid))
            for _, pid in sorted(scored, reverse=True)[:SEARCH_TOP_K]:
                if in_type(by_id[pid]):
                    pool[pid] = by_id[pid]
        except Exception as exc:
            logger.warning("label formula pool skipped: %s", type(exc).__name__)
    if not pool:
        return NONE

    texts = text_loader(list(pool))
    parsed: dict[str, list[tuple[str, int | None]]] = {}
    accepted: dict[str, float] = {}
    for pid, p in pool.items():
        refs = _refs(texts.get(pid), aliases)
        if not refs:
            continue
        keys = [(r.key, r.rank) for r in refs]
        parsed[pid] = keys
        jac = _jaccard(list(scan_keys), [k for k, _ in keys])
        same_brand = bool(scan_brand) and norm_brand(p.get("thuong_hieu")) == scan_brand
        if jac >= HIGH_JACCARD or (same_brand and type_categories is not None and jac >= SAME_BRAND_MIN_JACCARD):
            accepted[pid] = jac
    if not accepted:
        return NONE

    # Gom theo (brand, base_name); sản phẩm tốt nhất của dòng làm chuẩn.
    groups: dict[tuple[str, str], list[str]] = {}
    for pid in accepted:
        p = pool[pid]
        groups.setdefault((norm_brand(p.get("thuong_hieu")), base_name(_name(p))), []).append(pid)

    sold = {pid: float(p.get("sold") or 0) for pid, p in by_id.items()}
    scanned = parse_size(net_size) or parse_size(name)
    wanted = _scan_tokens(name)
    lines: list[tuple[float, float, Line]] = []
    plan: list[tuple[str, str, list[str], str, list[str]]] = []
    for (b, bn), pids in groups.items():
        best = max(pids, key=lambda i: (accepted[i], sold.get(i, 0)))
        cats = type_categories if type_categories is not None else frozenset(pool[best].get("category_keys") or [])
        siblings = [pid for pid, p in by_id.items()
                    if norm_brand(p.get("thuong_hieu")) == b and base_name(_name(p)) == bn
                    and set(p.get("category_keys") or []) & cats]
        if best not in siblings:   # sản phẩm thiếu category_keys vẫn là thành viên của dòng
            siblings.append(best)
        plan.append((b, bn, pids, best, siblings))
    # Tải INCI của mọi biến thể còn thiếu trong một lần gọi (tổng cộng tối đa hai lần gọi text_loader).
    missing = list(dict.fromkeys(pid for *_, siblings in plan for pid in siblings if pid not in parsed))
    if missing:
        extra = text_loader(missing)
        for pid in missing:
            refs = _refs(extra.get(pid), aliases)
            if refs:
                parsed[pid] = [(r.key, r.rank) for r in refs]
    for b, bn, pids, best, siblings in plan:
        best_keys = parsed[best]
        members = [pid for pid in siblings
                   if pid == best or (pid in parsed and _jaccard([k for k, _ in best_keys],
                                                                 [k for k, _ in parsed[pid]]) >= SAME_LINE_JACCARD)]
        variants = [_variant(by_id[pid]) for pid in members]
        retail = [v for v in variants if not v.is_combo]
        variants = retail or variants
        top_pid = next((pid for pid in sorted(members, key=lambda i: -accepted.get(i, 0))
                        if pid in {v.product_id for v in variants}), variants[0].product_id)
        line_name = _name(by_id[top_pid])
        score = max(accepted[pid] for pid in pids)
        name_score = len(wanted & _tokens(line_name)) / len(wanted) if wanted else 0.0
        line = Line(line_name, bn, tuple(variants), pick_variant(variants, scanned, sold), round(score, 4),
                    tuple(best_keys))
        lines.append((score, name_score, line))

    # Dòng có bán lẻ xếp trước dòng chỉ có combo (combo chỉ là phương án cuối).
    retail_lines = [t for t in lines if any(not v.is_combo for v in t[2].variants)]
    lines = retail_lines or lines
    lines.sort(key=lambda t: (-t[0], -t[1], t[2].name))
    first = lines[0]
    if len(lines) > 1:
        second = lines[1]
        if second[0] >= first[0] - AMBIGUOUS_GAP and first[1] - second[1] < NAME_TIEBREAK:
            return Identification("ambiguous", None, tuple(t[2] for t in lines[:MAX_CANDIDATE_LINES]))
    return Identification("matched", first[2], ())
