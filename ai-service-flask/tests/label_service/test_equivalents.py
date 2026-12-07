"""find_equivalents: món tương đương theo hoạt chất chung, dùng fixture catalog thật (không chạm DB)."""

import copy

from graph_sync.ingredients import load_aliases, parse_ingredients
from label_service.equivalents import find_equivalents
from test_shop_match import FIX, SCAN_TEXT, TYPES

ALIASES = load_aliases()
REFS = parse_ingredients(SCAN_TEXT, ALIASES)
PAIRS = [(r.key, r.rank) for r in REFS]
ACTIVES = [r.key for r in REFS if r.role == "active"]
NAMES = {r.key: r.inci or r.name for r in REFS}
BY_ID = {str(p["id"]): p for p in FIX["products"]}
LOADER = lambda ids: {i: FIX["texts"][i] for i in ids if i in FIX["texts"]}
KEEP_ALL = lambda pid, pairs: True


def run(*, search, by_id=None, actives=None, pairs=None, keep=KEEP_ALL, loader=LOADER, ptype="cleanser"):
    return find_equivalents(scan_pairs=PAIRS if pairs is None else pairs, active_keys=ACTIVES if actives is None else actives,
                            active_names=NAMES, type_label_vi="sữa rửa mặt", type_categories=TYPES[ptype],
                            products_by_id=BY_ID if by_id is None else by_id, search=search, text_loader=loader,
                            aliases=ALIASES, keep=keep)


def test_equivalents_rank_by_shared_actives():
    by_id = {**BY_ID, "x1": {**BY_ID["1"], "id": "x1"}}
    texts = {**FIX["texts"], "x1": {"full": "Aqua, Glycerin, Niacinamide, Phenoxyethanol, Xanthan Gum, Citric Acid"}}
    out = run(search=lambda q: ["x1", "1", "11"], by_id=by_id, actives=["niacinamide", "ceramide_np"],
               loader=lambda ids: {i: texts[i] for i in ids if i in texts})
    ids = [o["product_id"] for o in out]
    assert ids[-1] == "x1" and set(ids[:2]) == {"1", "11"}          # chung nhiều hoạt chất hơn xếp trước
    assert all(o["reason_code"] == "similar_formula" and o["overlaps"] == [] for o in out)
    assert 0 < len(out[0]["reason_params"]) <= 3 and "Niacinamide" in out[0]["reason_params"]
    assert out[-1]["reason_params"] == ["Niacinamide"]


def test_equivalents_skip_out_of_stock_and_other_type():
    by_id = copy.deepcopy(BY_ID)
    by_id["1"]["in_stock"] = False
    out = run(search=lambda q: ["1", "100", "11"], by_id=by_id)       # 100 là kem trị mụn, không phải sữa rửa mặt
    assert [o["product_id"] for o in out] == ["11"]


def test_equivalents_keep_filter_applied():
    out = run(search=lambda q: ["1", "11", "36"], keep=lambda pid, pairs: pid != "1")
    assert "1" not in [o["product_id"] for o in out] and out


def test_equivalents_search_error_returns_empty():
    def boom(_q):
        raise RuntimeError("down")

    assert run(search=boom) == []
    assert run(search=None) == []
    assert run(search=lambda q: ["1"], loader=lambda ids: 1 / 0) == []


def test_equivalents_no_actives_uses_jaccard():
    out = run(search=lambda q: ["1", "11"], actives=[])
    assert out and out[0]["reason_params"] == []
    assert run(search=lambda q: ["1"], actives=[], pairs=[("glycerin", 1)]) == []      # Jaccard quá thấp


def test_equivalents_query_contains_type_and_actives():
    seen = []
    run(search=lambda q: seen.append(q) or [])
    assert seen[0].startswith("sữa rửa mặt") and "Niacinamide" in seen[0]
