"""inci_index + shop_match.formula_pool: không chạm Atlas, mọi phụ thuộc là giả."""

from graph_sync.ingredients import load_aliases, parse_ingredients
from label_service.inci_index import InciIndex, warm_search
from label_service.shop_match import identify

ALIASES = load_aliases()
TEXT = ("Aqua, Glycerin, Butylene Glycol, Niacinamide, Panthenol, Allantoin, Sodium Hyaluronate, "
        "Centella Asiatica Extract, Phenoxyethanol, Ethylhexylglycerin, Disodium Edta, Citric Acid")
SCAN = [r.key for r in parse_ingredients(TEXT, ALIASES)]
PRODUCTS = [
    {"id": 788, "ten_san_pham": "Nước Cân Bằng Cocoon Sen Hậu Giang 140ml", "thuong_hieu": "Cocoon",
     "category_keys": ["toner"], "in_stock": True},
    {"id": 203, "ten_san_pham": "Nước Cân Bằng Cocoon Sen Hậu Giang 310ml", "thuong_hieu": "Cocoon",
     "category_keys": ["toner"], "in_stock": True},
    {"id": 9, "ten_san_pham": "Sữa rửa mặt X", "thuong_hieu": "X", "category_keys": ["sua_rua_mat"]},
]
TEXTS = {"788": {"full": TEXT}, "203": {"full": TEXT}, "9": {"full": "Aqua, Sodium Laureth Sulfate"}}


def loader(ids):
    return {i: TEXTS[i] for i in ids if i in TEXTS}


def make():
    return InciIndex(products=lambda: PRODUCTS, text_loader=loader, aliases=lambda: ALIASES)


def run(pool):
    return identify(name="", brand="", net_size="", scan_keys=SCAN, products=PRODUCTS,
                    type_categories=frozenset({"toner"}), text_loader=loader, aliases=ALIASES, search=lambda q: [],
                    formula_pool=pool)


def test_brandless_scan_matches_via_formula_pool():
    idx = make()
    idx.build()
    r = run(idx.keys_for)
    assert r.status == "matched"
    assert {v.product_id for v in r.line.variants} == {"788", "203"}


def test_no_pool_keeps_old_behaviour():
    assert run(None).status == "none"


def test_index_not_ready_gives_empty_and_none():
    idx = make()
    assert not idx.ready() and idx.keys_for(None) == {}
    assert run(idx.keys_for).status == "none"


def test_keys_for_filters_by_type():
    idx = make()
    idx.build()
    assert set(idx.keys_for(frozenset({"toner"}))) == {"788", "203"}
    assert "9" in idx.keys_for(None)


def test_build_error_never_raises():
    def boom(_):
        raise RuntimeError("x")
    idx = InciIndex(products=lambda: PRODUCTS, text_loader=boom, aliases=lambda: ALIASES)
    idx.build()
    assert not idx.ready()


def test_pool_error_never_raises():
    def boom(_):
        raise RuntimeError("x")
    assert run(boom).status == "none"


def test_warm_search_swallows_errors():
    def parts():
        raise RuntimeError("cold")
    warm_search(parts)

    class Memo:
        def hits(self, q):
            raise RuntimeError("chroma")
    warm_search(lambda: {"memo": Memo()})
