"""Orchestration of the label scan: read (or take) ingredient text, match the shop catalog, check the cart for
conflicts, judge skin fit, plan a schedule, propose alternatives, summarise and save the chat turn.

Every dependency is injected; every step is guarded so one failure degrades the answer instead of failing it.
Never logs image bytes, ingredient text or e-mail addresses.
"""

from __future__ import annotations

import base64
import binascii
import logging
import threading
import time
from concurrent.futures import ThreadPoolExecutor
from dataclasses import dataclass
from functools import lru_cache
from typing import Any, Callable, Mapping, Sequence

from graph_sync.ingredients import load_aliases, parse_ingredients
from search_service.active_overlaps import MAX_OVERLAPS, OVERLAP_GROUP_LABELS, active_overlaps, rinse_off_of  # noqa: F401
from search_service.cart_analyze import _ID_RE, conflicts_from_ingredients

from . import config, equivalents, schedule, shop_match, summary
from .inci_index import InciIndex, start_warmup
from .skin_fit import Profile, evaluate, load_rules, normalize_profile
from .vision import VisionUnavailable, looks_like_label, read_label

logger = logging.getLogger(__name__)

SCAN_ID = "scan:label"            # not a valid product id (contains ':'), so it can never collide with a cart id
MAX_IDS = 50
PRODUCT_TYPES = {"cleanser", "toner", "serum", "moisturizer", "sunscreen", "mask", "other"}
VERDICT_VI = {"good": "hợp", "caution": "cần lưu ý", "avoid": "không phù hợp", "neutral": "trung tính",
              "unknown": "chưa đánh giá (thiếu hồ sơ da)"}
ALLOWED_MIMES = {"image/jpeg", "image/png", "image/webp"}
SKIN_VALUES = {"dau", "kho", "hon_hop", "thuong", None}
STEP_BY_TYPE = {"cleanser": "sua_rua_mat", "toner": "toner", "serum": "serum", "moisturizer": "kem_duong",
                "sunscreen": "kem_chong_nang"}
TYPE_BY_STEP = {v: k for k, v in STEP_BY_TYPE.items()}
GRAPH_SKIN = {"dau": "da_dau", "kho": "da_kho"}
SKIN_LABEL = {"dau": "da dầu", "kho": "da khô", "hon_hop": "da hỗn hợp", "thuong": "da thường"}
MAX_ALTERNATIVES = 3
NAME_FOR_SUMMARY = 80


# ---------------------------------------------------------------- request


class LabelValidationError(ValueError):
    def __init__(self, field_name: str) -> None:
        super().__init__(field_name)
        self.field = field_name


@dataclass(frozen=True)
class LabelRequest:
    image: bytes | None
    image_mime: str | None
    ingredients_text: str | None
    product_name: str
    brand: str
    product_ids: tuple[str, ...]
    skin_profile: Mapping | None
    skin_type_override: Mapping | None
    conversation_id: str | None
    email: str | None
    product_type: str | None = None
    net_size: str = ""


def _magic_ok(data: bytes, mime: str) -> bool:
    if mime == "image/jpeg":
        return data[:2] == b"\xff\xd8"
    if mime == "image/png":
        return data[:4] == b"\x89PNG"
    return data[:4] == b"RIFF" and data[8:12] == b"WEBP"


def _opt_str(payload: Mapping, name: str, limit: int) -> str | None:
    value = payload.get(name)
    if value is None or value == "":
        return None
    if not isinstance(value, str) or len(value) > limit:
        raise LabelValidationError(name)
    return value


def parse_request(payload: Any, *, max_image_bytes: int) -> LabelRequest:
    """Validate a decoded JSON body (plan 4.1). Raises ``LabelValidationError(field)``;
    an oversized image raises ``LabelValidationError("image_too_large")`` (the route answers 413)."""

    if not isinstance(payload, dict):
        raise LabelValidationError("body")
    b64, text = payload.get("image_b64"), payload.get("ingredients_text")
    has_image, has_text = b64 not in (None, ""), text not in (None, "")
    if has_image == has_text:
        raise LabelValidationError("image_b64")
    image: bytes | None = None
    mime: str | None = None
    clean_text: str | None = None
    if has_image:
        if not isinstance(b64, str):
            raise LabelValidationError("image_b64")
        if len(b64) > (max_image_bytes * 4) // 3 + 16:
            raise LabelValidationError("image_too_large")
        try:
            image = base64.b64decode(b64, validate=True)
        except (binascii.Error, ValueError):
            raise LabelValidationError("image_b64") from None
        if not image:
            raise LabelValidationError("image_b64")
        if len(image) > max_image_bytes:
            raise LabelValidationError("image_too_large")
        mime = payload.get("image_mime")
        if not isinstance(mime, str) or mime not in ALLOWED_MIMES or not _magic_ok(image, mime):
            raise LabelValidationError("image_mime")
    else:
        if not isinstance(text, str):
            raise LabelValidationError("ingredients_text")
        clean_text = text.strip()
        if len(clean_text) > config.MAX_INGREDIENTS_TEXT or len(clean_text) < config.MIN_INGREDIENTS_TEXT:
            raise LabelValidationError("ingredients_text")
    raw_ids = payload.get("product_ids", [])
    if raw_ids is None:
        raw_ids = []
    if not isinstance(raw_ids, list) or len(raw_ids) > MAX_IDS:
        raise LabelValidationError("product_ids")
    ids: list[str] = []
    for value in raw_ids:
        if isinstance(value, bool) or not isinstance(value, (str, int)):
            raise LabelValidationError("product_ids")
        item = str(value).strip()
        if not _ID_RE.match(item):
            raise LabelValidationError("product_ids")
        if item not in ids:
            ids.append(item)
    profile = payload.get("skin_profile")
    if profile is not None:
        if not isinstance(profile, dict):
            raise LabelValidationError("skin_profile")
        for key in ("skin_type", "loai_da_name"):
            if profile.get(key) is not None and not isinstance(profile[key], str):
                raise LabelValidationError("skin_profile")
        concerns = profile.get("concerns")
        if concerns is not None and (not isinstance(concerns, list) or len(concerns) > 20
                                     or not all(isinstance(c, str) for c in concerns)):
            raise LabelValidationError("skin_profile")
    ptype = payload.get("product_type")
    if ptype is not None and (not isinstance(ptype, str) or ptype not in PRODUCT_TYPES):
        raise LabelValidationError("product_type")
    net_size = payload.get("net_size")
    if net_size is None:
        net_size = ""
    if not isinstance(net_size, str) or len(net_size.strip()) > 20:
        raise LabelValidationError("net_size")
    override = payload.get("skin_type_override")
    if override is not None:
        if not isinstance(override, dict):
            raise LabelValidationError("skin_type_override")
        if "skin_type" in override:
            wanted = override["skin_type"]
            if not (wanted is None or (isinstance(wanted, str) and wanted in SKIN_VALUES)):
                raise LabelValidationError("skin_type_override")
        if "sensitive" in override and not isinstance(override["sensitive"], bool):
            raise LabelValidationError("skin_type_override")
        override = {k: override[k] for k in ("skin_type", "sensitive") if k in override}
    return LabelRequest(
        image=image, image_mime=mime, ingredients_text=clean_text,
        product_name=(_opt_str(payload, "product_name", 200) or "").strip(),
        brand=(_opt_str(payload, "brand", 200) or "").strip(),
        product_ids=tuple(ids), skin_profile=profile, skin_type_override=override,
        conversation_id=_opt_str(payload, "conversation_id", 64), email=_opt_str(payload, "email", 254),
        product_type=ptype, net_size=net_size.strip())


# ---------------------------------------------------------------- helpers


@lru_cache(maxsize=1)
def _default_aliases() -> Any:
    return load_aliases()


def _entries(aliases: Mapping[str, Any]) -> dict[str, Any]:
    return {e.key: e for e in aliases.values()}


def _default_saver(conv_id: str, email: str, user_text: str, assistant_text: str, products: list, conflicts: list,
                   label_scan: dict | None = None) -> Any:
    from chatbot_service.conversation_repository import save_chat_messages

    return save_chat_messages(conv_id, email, user_text, assistant_text, products=products, conflicts=conflicts,
                              label_scan=label_scan)


def _empty_profile() -> dict:
    return {"verdict": "unknown", "profile": {"skin_type": None, "sensitive": False, "concerns": []},
            "good": [], "caution": [], "avoid": []}


def _blank(status: str, name: str = "", brand: str = "", ptype: str = "other", source: str = "photo",
           warnings: Sequence[str] = ()) -> dict:
    result = {
        "status": status,
        "product": {"name": name, "brand": brand, "product_type": ptype, "matched_product_id": None,
                    "match_score": None, "net_size": "", "match_status": "none", "variants": [],
                    "selected_variant_id": None, "candidates": []},
        "ingredients": {"source": source, "total": 0, "recognized": 0, "items": [], "raw_text": ""},
        "conflicts": [], "schedule": [], "skin_fit": _empty_profile(), "alternatives": [],
        "alternatives_kind": "same_use",
        "warnings": list(dict.fromkeys(warnings)), "summary_vi": "", "sunscreen_note": False, "took_ms": 0,
    }
    result["summary_vi"] = summary.render(result)
    return result


def _rank_filtered(pairs: Sequence[tuple[str, int | None]], rule_set: Any) -> list[tuple[str, int | None]]:
    return [(k, r) for k, r in pairs if r is None or r <= rule_set.rank_limit(k)]


def _overlaps(cand_keys: set[str], cart_pairs: Mapping[str, Sequence[tuple[str, int | None]]],
              name_of: Callable[[str], str], cand_rinse_off: bool = False,
              cart_rinse_off: Mapping[str, bool] | None = None) -> list[dict]:
    """Watched active groups that the candidate shares with a product already in the cart (warning only)."""

    return active_overlaps(cand_keys, {pid: [k for k, _ in pairs] for pid, pairs in cart_pairs.items()}, name_of,
                           cand_rinse_off, cart_rinse_off)


# Tìm kiếm shop chạy ở luồng riêng để giới hạn thời gian; quá hạn hoặc lỗi thì bỏ nguồn này.
_SEARCH_WORKERS = 2
_SEARCH_POOL = ThreadPoolExecutor(max_workers=_SEARCH_WORKERS, thread_name_prefix="label-search")
# Số tìm kiếm đang chạy/xếp hàng; đủ _SEARCH_WORKERS thì bỏ qua ngay thay vì xếp hàng sau tác vụ treo.
_SEARCH_SLOTS = threading.BoundedSemaphore(_SEARCH_WORKERS)


def _timed_search(fn: Callable[[str], Sequence[Any]], timeout: float = shop_match.SEARCH_TIMEOUT_S
                  ) -> Callable[[str], list[str]]:
    def run(q: str) -> list[str]:
        if not _SEARCH_SLOTS.acquire(blocking=False):
            logger.warning("label shop search skipped: pool saturated")
            return []

        def task() -> Sequence[Any]:
            try:
                return fn(q)
            finally:
                _SEARCH_SLOTS.release()

        try:
            future = _SEARCH_POOL.submit(task)
        except Exception:
            _SEARCH_SLOTS.release()
            return []
        try:
            return [str(pid) for pid in future.result(timeout=timeout)]
        except Exception as exc:
            if future.cancel():
                _SEARCH_SLOTS.release()  # chưa chạy nên task() sẽ không bao giờ giải phóng slot
            logger.warning("label shop search failed: %s", type(exc).__name__)
            return []

    return run


def _variant_dicts(line: shop_match.Line) -> list[dict]:
    return [{"product_id": v.product_id, "size_label": v.size_label, "is_combo": v.is_combo, "in_stock": v.in_stock}
            for v in line.variants]


# ---------------------------------------------------------------- service


class LabelAnalyzeService:
    def __init__(self, *, cart_service: Any, catalog: Any = None, vision: Callable[..., Any] = read_label,
                 text_loader: Callable[[Sequence[str]], Mapping[str, Mapping[str, str]]] | None = None,
                 saver: Callable[..., Any] | None = None, aliases: Mapping[str, Any] | None = None,
                 rules: Any = None, clock: Callable[[], float] = time.monotonic,
                 search: Callable[[str], Sequence[str]] | None = None, formula_index: Any = None) -> None:
        self.formula_index = formula_index
        self.cart_service = cart_service
        self.catalog = catalog
        self.vision = vision
        self.text_loader = text_loader
        self.saver = saver
        self._aliases = aliases
        self._rules = rules
        self.clock = clock
        self.search = search

    # -- public
    def analyze(self, req: LabelRequest, correlation_id: str = "") -> dict:
        started = self.clock()
        usage: list = []   # filled by _analyze with the vision attempts (tokens only, no content)
        try:
            body = self._analyze(req, correlation_id, usage)
        except Exception as exc:       # never raise: the route turns this into a normal 200
            logger.error("label_analyze internal_error type=%s correlation_id=%s", type(exc).__name__, correlation_id)
            body = _blank("vision_unavailable", warnings=["internal_error"])
        body["usage"] = list(usage)
        body["took_ms"] = max(0, int((self.clock() - started) * 1000))
        logger.info("label_analyze status=%s conflicts=%d warnings=%s took_ms=%d correlation_id=%s",
                    body["status"], len(body["conflicts"]), ",".join(body["warnings"]), body["took_ms"], correlation_id)
        return body

    # -- internals
    def aliases(self) -> Mapping[str, Any]:
        return self._aliases if self._aliases is not None else _default_aliases()

    def _text_loader(self) -> Callable[..., Any]:
        if self.text_loader is not None:
            return self.text_loader
        from search_service.cart_analyze import mongo_text_loader

        return mongo_text_loader

    def _formula_pool(self) -> Callable[..., Any] | None:
        """Chỉ mục công thức khi đã dựng xong, không thì None (giữ hành vi cũ)."""

        idx = self.formula_index
        try:
            return idx.keys_for if idx is not None and idx.ready() else None
        except Exception:
            return None

    def _cart_name(self, pid: str) -> str:
        try:
            product = self.catalog.get(pid) if self.catalog is not None else None
        except Exception:
            product = None
        return str((product or {}).get("ten_san_pham") or (product or {}).get("name") or "")

    def _partial_text_usable(self, text: str) -> bool:
        try:
            refs = parse_ingredients((text or "")[: config.MAX_INGREDIENTS_TEXT], self.aliases())
        except Exception:
            return False
        if len(refs) < config.PARTIAL_MIN_REFS:
            return False
        return sum(1 for r in refs if r.inci is not None) / len(refs) >= config.PARTIAL_MIN_RECOGNIZED_RATIO

    def _analyze(self, req: LabelRequest, cid: str, usage: list) -> dict:
        warnings: list[str] = []
        # 1. text source
        name, brand, ptype = req.product_name, req.brand, req.product_type or "other"
        net_size = req.net_size
        partial_ok = False
        if req.ingredients_text:
            text, source = req.ingredients_text, "user_edit"
        else:
            try:
                label = self.vision(req.image, req.image_mime, correlation_id=cid)
            except VisionUnavailable as exc:
                usage.extend(getattr(exc, "attempts", None) or [])
                return _blank("vision_unavailable", name, brand)
            except Exception as exc:
                logger.warning("label vision failed: %s correlation_id=%s", type(exc).__name__, cid)
                return _blank("vision_unavailable", name, brand)
            usage.extend(getattr(label, "usage", None) or ())
            name, brand, ptype = (req.product_name or label.product_name, req.brand or label.brand,
                                  label.product_type or "other")
            net_size = req.net_size or getattr(label, "net_size", "")
            identity = (name + " " + brand).casefold()
            if any(
                word in identity for word in ("purified drinking water", "drinking water", "nước uống", "aquafina")
            ):
                return _blank("out_of_scope", name, brand, ptype)
            status_txt = getattr(label, "text_status", "unknown")
            # "partial" chỉ coi là không đọc được khi chữ chép ra quá ít/vỡ; đủ thành phần thì phân tích tiếp
            partial_ok = status_txt == "partial" and self._partial_text_usable(label.ingredients_text)
            if status_txt == "unreadable" or (status_txt == "partial" and not partial_ok) or (
                label.is_label and len(label.ingredients_text) < config.MIN_INGREDIENTS_TEXT
            ):
                partial = _blank("unreadable", name, brand, ptype)
                partial["ingredients"]["raw_text"] = label.ingredients_text
                return partial
            if getattr(label, 'image_kind', 'unknown') == 'other':
                return _blank('out_of_scope' if identity.strip() else 'unreadable', name, brand, ptype)
            if getattr(label, 'text_status', 'unknown') == 'no_inci':
                return _blank('not_label', name, brand, ptype)
            if not looks_like_label(label):
                return _blank("not_label", name, brand, ptype)
            text, source = label.ingredients_text, "photo"
        name, brand, net_size = name[:200], brand[:200], net_size[:20]
        text = text[: config.MAX_INGREDIENTS_TEXT]

        # 2. parse
        aliases = self.aliases()
        refs = parse_ingredients(text, aliases)
        if not refs:
            return _blank("unreadable", name, brand, ptype, source)
        by_key = _entries(aliases)
        display = {k: e.inci for k, e in by_key.items()}
        pairs: list[tuple[str, int | None]] = [(r.key, r.rank) for r in refs]
        items = [{"key": r.key, "name": r.inci or r.name, "name_vi": r.name_vi, "role": r.role, "rank": r.rank,
                  "highlight": r.role == "active"} for r in refs]
        total, recognized = len(refs), sum(1 for r in refs if r.inci is not None)

        # 3. đối chiếu shop: cùng hãng, cùng loại, công thức khớp; gom các dung tích
        type_categories = self._type_categories(ptype)
        try:
            products = list(self.catalog.products()) if self.catalog is not None else []
        except Exception as exc:
            logger.warning("label catalog products failed: %s correlation_id=%s", type(exc).__name__, cid)
            products = []
        ident = shop_match.identify(name=name, brand=brand, net_size=net_size, scan_keys=[k for k, _ in pairs],
                                    products=products, type_categories=type_categories,
                                    text_loader=self._text_loader(), aliases=aliases, search=self.search,
                                    formula_pool=self._formula_pool())
        match_status = ident.status
        matched_id: str | None = None
        match_score: float | None = None
        selected_id: str | None = None
        variants: list[dict] = []
        candidates: list[dict] = []
        exclude_ids: set[str] = set()
        raw_text = text
        if ident.status == "matched" and ident.line is not None:
            line = ident.line
            selected_id = matched_id = line.selected_variant_id
            match_score = line.score
            variants = _variant_dicts(line)
            exclude_ids = {v.product_id for v in line.variants}
            # Khớp chỉ xác định món, không thay được chữ đã chép hoặc phần khách vừa sửa.
            try:
                catalog_name = str((self.catalog.get(matched_id) or {}).get("ten_san_pham") or "")
            except Exception:
                catalog_name = ""
            name = (catalog_name or name)[:200]
            if ptype == "other" and matched_id:
                ptype = self._type_from_catalog(matched_id)
        elif ident.status == "ambiguous":
            candidates = [{"name": c.name, "variants": _variant_dicts(c), "selected_variant_id": c.selected_variant_id}
                          for c in ident.candidates[: shop_match.MAX_CANDIDATE_LINES]]
        else:
            match_status = "none"
        ratio = recognized / total if total else 0.0
        if total < 5 or ratio < 0.6 or partial_ok:
            warnings.append("low_recognition")

        # 4. cart
        cart_all = list(req.product_ids)
        if not cart_all:
            warnings.append("cart_empty")
        cart_ids = [pid for pid in cart_all if pid not in exclude_ids]
        rule_set = self.cart_service.rule_set
        cart_keys: dict[str, list[tuple[str, int | None]]] = {}
        cart_cats: dict[str, list[str]] = {}
        if cart_ids:
            try:
                cart_keys, cart_cats, degraded = self.cart_service.cart_ingredients(cart_ids)
                if degraded:
                    warnings.append("graph_degraded")
            except Exception as exc:
                logger.warning("label cart_ingredients failed: %s correlation_id=%s", type(exc).__name__, cid)
                warnings.append("graph_degraded")

        # 5. conflicts
        step_key = STEP_BY_TYPE.get(ptype)
        scan_cats = self._catalog_categories(matched_id) if matched_id else []
        if not scan_cats and step_key:
            step = self.cart_service.routine.step(step_key)
            scan_cats = list(step.categories) if step else []
        scan_pairs = _rank_filtered(pairs, rule_set)
        cart_pairs = {pid: _rank_filtered(v, rule_set) for pid, v in cart_keys.items()}
        raw_conflicts: list[dict] = []
        conflicts: list[dict] = []
        try:
            all_conflicts = conflicts_from_ingredients({SCAN_ID: scan_pairs, **cart_pairs},
                                                       {**cart_cats, SCAN_ID: scan_cats}, rule_set, display)
            raw_conflicts = [c for c in all_conflicts if SCAN_ID in (c["a"], c["b"])]
            for c in raw_conflicts:
                other = c["b"] if c["a"] == SCAN_ID else c["a"]
                entry = {"cart_product_id": other, "severity": c["severity"], "timing": c["timing"],
                         "ingredients": list(c["ingredients"]), "advice_vi": c["advice_vi"], "rule_id": c["rule_id"],
                         "evidence": c["evidence"]}
                cart_name = self._cart_name(other)
                if cart_name:
                    entry["cart_product_name"] = cart_name
                conflicts.append(entry)
        except Exception as exc:
            logger.warning("label conflicts failed: %s correlation_id=%s", type(exc).__name__, cid)
            warnings.append("graph_degraded")

        # 6. skin fit
        rules = self._rules
        try:
            rules = rules or load_rules()
            profile = normalize_profile(req.skin_profile, req.skin_type_override)
            fit = evaluate(pairs, profile, rules, ratio)
            fit_dict = fit.to_dict(profile, display)
        except Exception as exc:
            logger.warning("label skin fit failed: %s correlation_id=%s", type(exc).__name__, cid)
            profile, rules = Profile(None, False, frozenset()), None
            fit = evaluate([], profile)
            fit_dict = _empty_profile()
        if not profile.known:
            warnings.append("profile_missing")

        # 7. schedule
        keys_by_product = {SCAN_ID: {k for k, _ in scan_pairs}, **{pid: {k for k, _ in v} for pid, v in cart_pairs.items()}}
        slots = schedule.plan(raw_conflicts, keys_by_product, scan_id=SCAN_ID)
        sunscreen = schedule.needs_sunscreen(keys_by_product[SCAN_ID])

        # 8. gợi ý: chưa bán thì món tương đương, còn lại (hoặc không có) thì cùng công dụng hợp da
        gentle = fit.verdict in ("caution", "avoid") or any(c["severity"] == "high" for c in conflicts)
        alternatives: list[dict] = []
        kind = "gentler" if gentle else "same_use"
        if step_key:
            if match_status == "none":
                alternatives = self._equivalents(pairs, refs, display, ptype, type_categories, products, profile, rules)
                if alternatives:
                    kind = "similar_formula"
            if not alternatives:
                try:
                    alternatives = self._alternatives(step_key, cart_all, exclude_ids, profile, rules, cart_pairs,
                                                      cart_cats)
                except Exception as exc:
                    logger.warning("label alternatives failed: %s correlation_id=%s", type(exc).__name__, cid)
                    warnings.append("graph_degraded")

        result = {
            "status": "ok",
            "product": {"name": name, "brand": brand, "product_type": ptype, "matched_product_id": matched_id,
                        "match_score": match_score, "net_size": net_size, "match_status": match_status,
                        "variants": variants, "selected_variant_id": selected_id, "candidates": candidates},
            "ingredients": {"source": source, "total": total, "recognized": recognized, "items": items,
                            "raw_text": raw_text},
            "conflicts": conflicts, "schedule": slots, "skin_fit": fit_dict, "alternatives": alternatives,
            "alternatives_kind": kind,
            "warnings": list(dict.fromkeys(warnings)), "summary_vi": "", "sunscreen_note": sunscreen, "took_ms": 0,
        }
        result["summary_vi"] = summary.render({**result, "product": {**result["product"], "name": name[:NAME_FOR_SUMMARY]},
                                               "conflicts": conflicts})
        self._save(req, result, cid)
        return result

    def _type_categories(self, ptype: str) -> frozenset[str] | None:
        """Danh mục của bước routine tương ứng loại sản phẩm; None khi chưa rõ loại."""

        step_key = STEP_BY_TYPE.get(ptype)
        if not step_key:
            return None
        try:
            step = self.cart_service.routine.step(step_key)
            return frozenset(step.categories) if step else None
        except Exception:
            return None

    def _equivalents(self, pairs: Sequence[tuple[str, int | None]], refs: Sequence[Any], display: Mapping[str, str],
                     ptype: str, type_categories: frozenset[str] | None, products: Sequence[Mapping[str, Any]],
                     profile: Profile, rules: Any) -> list[dict]:
        if self.search is None:
            return []
        label_vi = equivalents.TYPE_LABEL_VI.get(ptype)
        if not label_vi:
            return []
        active_keys = list(dict.fromkeys(r.key for r in refs if r.role == "active"))

        def keep(pid: str, cand_pairs: list[tuple[str, int | None]]) -> bool:
            return rules is None or evaluate(cand_pairs, profile, rules, 1.0).verdict not in ("caution", "avoid")

        return equivalents.find_equivalents(
            scan_pairs=pairs, active_keys=active_keys, active_names={k: display.get(k) or k for k in active_keys},
            type_label_vi=label_vi, type_categories=type_categories,
            products_by_id={str(p.get("id")): p for p in products if p.get("id") is not None}, search=self.search,
            text_loader=self._text_loader(), aliases=self.aliases(), keep=keep)

    def _catalog_categories(self, pid: str) -> list[str]:
        """Category chain of a matched shop product, exactly as the cart path sees it."""

        try:
            chain = list((self.catalog.get(pid) or {}).get("category_keys") or [])
            if not chain and hasattr(self.cart_service, "_categories"):
                chain = list(self.cart_service._categories([pid]).get(pid, []))
            return chain
        except Exception:
            return []

    def _type_from_catalog(self, pid: str) -> str:
        try:
            chain = set((self.catalog.get(pid) or {}).get("category_keys") or [])
        except Exception:
            return "other"
        for step_key, ptype in TYPE_BY_STEP.items():
            step = self.cart_service.routine.step(step_key)
            if step and chain & set(step.categories):
                return ptype
        return "other"

    @staticmethod
    def _risky_keys(rules: Any, profile: Profile) -> list[str]:
        """Keys of every caution/avoid rule that applies to this profile (candidates holding them are suspect)."""

        if rules is None:
            return []
        keys: set[str] = set()
        for rule in rules.rules:
            if rule.verdict in ("caution", "avoid") and rule.applies(profile):
                for matcher in rule.matchers:
                    keys |= set(matcher.keys)
        return sorted(keys)

    def _alternatives(self, step_key: str, cart_ids: Sequence[str], exclude_ids: set[str], profile: Profile,
                      rules: Any, cart_pairs: Mapping[str, Sequence[tuple[str, int | None]]] | None = None,
                      cart_cats: Mapping[str, Sequence[str]] | None = None) -> list[dict]:
        graph_skin = "da_nhay_cam" if profile.sensitive else GRAPH_SKIN.get(profile.skin_type or "")
        candidates = self.cart_service.step_candidates(step_key, list(cart_ids), graph_skin,
                                                       extra_keys=self._risky_keys(rules, profile), limit=6)
        label = "da nhạy cảm" if profile.sensitive else SKIN_LABEL.get(profile.skin_type or "", "")
        rule_set = self.cart_service.rule_set
        step = self.cart_service.routine.step(step_key)
        cand_rinse = bool(step is not None and set(step.categories) & rule_set.rinse_off_categories)
        cart_rinse = rinse_off_of(cart_cats or {}, rule_set.rinse_off_categories)
        out: list[dict] = []
        for cand in candidates:
            pid = str(cand.get("product_id"))
            ings = [(str(i.get("key")), i.get("rank")) for i in cand.get("conflict_ings") or []]
            if pid in exclude_ids:
                continue
            if rules is not None and evaluate(ings, profile, rules, 1.0).verdict in ("caution", "avoid"):
                continue
            fits = cand.get("reason_code") == "fits_skin_type"
            cand_keys = {k for k, _ in _rank_filtered(ings, self.cart_service.rule_set)}
            overlaps = _overlaps(cand_keys, cart_pairs or {}, self._cart_name, cand_rinse, cart_rinse)
            out.append({"product_id": pid, "reason_code": "gentler_fits_skin" if fits else "no_cart_conflict",
                        "reason_params": [label] if label else [], "overlaps": overlaps})
            if len(out) >= MAX_ALTERNATIVES:
                break
        return out

    def _save(self, req: LabelRequest, result: dict, cid: str) -> None:
        if not (req.conversation_id and req.email):
            return
        try:
            saver = self.saver or _default_saver
            actives = [i["name"] for i in result["ingredients"]["items"] if i["highlight"]][:3]
            lines = [result["summary_vi"]]
            if actives:
                lines.append("- Hoạt chất chính: " + ", ".join(actives))
            if result["conflicts"]:
                top = result["conflicts"][0]
                lines.append(f"- Xung đột: {', '.join(top['ingredients'])} với "
                             f"{top.get('cart_product_name') or 'sản phẩm trong giỏ'} ({top['severity']})")
            lines.append(f"- Hợp da: {VERDICT_VI.get(result['skin_fit']['verdict'], 'chưa đánh giá')}")
            name = result["product"]["name"][:NAME_FOR_SUMMARY] or "không rõ tên"
            extra = {}
            if result.get("status") == "ok":
                # Lưu kết quả (không có usage, không có ảnh) để mở lại hội thoại còn dựng được thẻ quét
                extra["label_scan"] = {k: v for k, v in result.items() if k != "usage"}
            saver(req.conversation_id, req.email, f"📷 Ảnh nhãn: {name}", "\n".join(lines[:5]),
                  products=[{"id": a["product_id"]} for a in result["alternatives"]], conflicts=result["conflicts"],
                  **extra)
        except Exception as exc:
            logger.warning("label save failed: %s correlation_id=%s", type(exc).__name__, cid)


# ---------------------------------------------------------------- singleton

_service: LabelAnalyzeService | None = None
_service_lock = threading.Lock()


def get_label_service() -> LabelAnalyzeService:
    global _service
    if _service is not None:
        return _service
    with _service_lock:
        if _service is None:
            from search_service.service import get_cart_service, get_parts

            def hybrid_search(q: str) -> list[str]:
                return [str(h.product["id"]) for h in get_parts()["memo"].hits(q)]

            from search_service.cart_analyze import mongo_text_loader

            catalog = get_parts().get("catalog")
            index = (InciIndex(products=catalog.products, text_loader=mongo_text_loader, aliases=_default_aliases)
                     if catalog is not None else None)
            _service = LabelAnalyzeService(cart_service=get_cart_service(), catalog=catalog,
                                           search=_timed_search(hybrid_search), formula_index=index)
            if index is not None:
                index.start()      # dựng chỉ mục công thức nền
            start_warmup(get_parts)   # làm nóng tìm kiếm lai nền
    return _service
