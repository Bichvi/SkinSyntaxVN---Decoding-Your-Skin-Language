"""shop_match: nhận diện sản phẩm quét nhãn theo brand + loại + công thức, gom biến thể dung tích."""

import copy
import json
from pathlib import Path

import pytest

from graph_sync.ingredients import load_aliases, parse_ingredients
from label_service.shop_match import (NONE, Variant, base_name, identify, is_combo, norm_brand, parse_size,
                                      pick_variant)

FIX = json.loads((Path(__file__).parent / "fixtures" / "shop_catalog_sample.json").read_text(encoding="utf-8"))
ALIASES = load_aliases()
SCAN_TEXT = ("Aqua/Water, Cocamidopropyl Hydroxysultaine, Glycerin, Sodium Lauroyl Sarcosinate, "
             "Peg-150 Pentaerythrityl Tetrastearate, Niacinamide, Peg-6 Caprylic/Capric Glycerides, "
             "Sodium Methyl Cocoyl Taurate, Propylene Glycol, Ceramide Np, Ceramide Ap, Ceramide Eop, Carbomer, "
             "Methylparaben, Sodium Chloride, Sodium Lauroyl Lactylate, Cholesterol, Phenoxyethanol, Disodium Edta, "
             "Hydrolyzed Hyaluronic Acid, Citric Acid, Tetrasodium Edta, Phytosphingosine, Xanthan Gum, "
             "Propylparaben")
SCAN = [r.key for r in parse_ingredients(SCAN_TEXT, ALIASES)]
TYPES = {"cleanser": frozenset({"sua_rua_mat"}), "moisturizer": frozenset({"kem_duong", "lotion_sua_duong"})}


def loader_for(texts):
    return lambda ids: {i: texts[i] for i in ids if i in texts}


def run(*, name="CeraVe Foaming Facial Cleanser", brand="CeraVe", net_size="", ptype="cleanser", scan_keys=None,
        products=None, texts=None, search=None):
    return identify(name=name, brand=brand, net_size=net_size, scan_keys=SCAN if scan_keys is None else scan_keys,
                    products=FIX["products"] if products is None else products,
                    type_categories=TYPES.get(ptype), text_loader=loader_for(FIX["texts"] if texts is None else texts),
                    aliases=ALIASES, search=search)


def test_english_name_matches_foaming_line():
    r = run(net_size="355ml")
    assert r.status == "matched"
    ids = {v.product_id for v in r.line.variants}
    assert {"1", "11", "228", "577"} <= ids and "820" not in ids
    assert r.line.selected_variant_id == "1"


def test_exact_size_selected():
    assert run(net_size="236ml").line.selected_variant_id == "11"


def test_hydrating_name_matches_dry_line():
    r = run(name="CeraVe Hydrating Facial Cleanser")
    assert r.status == "matched"
    assert {"90", "36", "584"} <= {v.product_id for v in r.line.variants}


def test_empty_name_is_ambiguous_between_identical_formula_lines():
    r = run(name="")
    assert r.status == "ambiguous" and 2 <= len(r.candidates) <= 3
    ids = [{v.product_id for v in c.variants} for c in r.candidates]
    assert any("1" in i for i in ids) and any("90" in i for i in ids)


def test_same_brand_other_type_is_none():
    assert run(ptype="moisturizer").status == "none"


def test_same_name_other_brand_is_none():
    assert run(brand="Cetaphil").status == "none"


def test_low_recognition_does_not_mismatch():
    assert run(scan_keys=SCAN[:4]).status == "none"


def test_only_combos_line_shows_combos():
    keep = [p for p in FIX["products"] if is_combo(p["ten_san_pham"]) or "sua_rua_mat" not in p["category_keys"]]
    r = run(products=keep)
    assert r.status == "matched"
    assert r.line.variants and all(v.is_combo for v in r.line.variants)


def _with_stock(stock):
    prods = copy.deepcopy(FIX["products"])
    for p in prods:
        if str(p["id"]) in stock:
            p["in_stock"] = stock[str(p["id"])]
        elif "*" in stock:
            p["in_stock"] = stock["*"]
    return prods


def test_out_of_stock_not_preselected():
    r = run(net_size="473ml", products=_with_stock({"1": False}))
    assert r.line.selected_variant_id == "11"


def test_all_out_of_stock_still_matched():
    r = run(net_size="473ml", products=_with_stock({"*": False}))
    assert r.status == "matched" and r.line.selected_variant_id == "1"


def test_two_close_lines_ambiguous():
    texts = {"a": {"full": SCAN_TEXT}, "b": {"full": SCAN_TEXT}}
    prods = [{"id": "a", "ten_san_pham": "Sữa Rửa Mặt Alpha Dịu Nhẹ 100ml", "thuong_hieu": "Zed",
              "category_keys": ["sua_rua_mat"], "in_stock": True, "sold": 1},
             {"id": "b", "ten_san_pham": "Sữa Rửa Mặt Beta Sạch Sâu 100ml", "thuong_hieu": "Zed",
              "category_keys": ["sua_rua_mat"], "in_stock": True, "sold": 1}]
    r = run(name="", brand="Zed", products=prods, texts=texts)
    assert r.status == "ambiguous" and len(r.candidates) == 2


def test_search_error_falls_back_to_brand_pool():
    def boom(_q):
        raise RuntimeError("down")

    assert run(search=boom).status == "matched"


def test_brand_compare_ignores_case_space_and_hyphen():
    assert run(brand="CERAVE").status == "matched"
    assert run(brand="Cera Ve").status == "matched"
    assert norm_brand("La Roche Posay") == norm_brand("La Roche-Posay")


def test_search_source_needs_high_jaccard_without_brand():
    full = [r.key for r in parse_ingredients(FIX["texts"]["1"]["full"], ALIASES)]
    assert run(brand="", search=lambda q: ["1"]).status == "none"          # 0.579 < HIGH_JACCARD
    r = run(brand="", search=lambda q: ["1"], scan_keys=full)
    assert r.status in ("matched", "ambiguous")


def test_parse_size_units():
    assert parse_size("12 FL OZ") == (12.0, "oz") and parse_size("1,7 oz") == (1.7, "oz")
    assert parse_size("50 g") == (50.0, "g") and parse_size("473ml") == (473.0, "ml") and parse_size("no size") is None


def test_base_name_and_combo():
    assert base_name("[Mini] Combo 5 Sữa Rửa Mặt CeraVe Sạch Sâu Cho Da Thường Đến Da Dầu 30ml") == base_name(
        "Sữa Rửa Mặt CeraVe Sạch Sâu Cho Da Thường Đến Da Dầu 473ml")
    assert is_combo("Combo CeraVe Sữa Rửa Mặt 88ml + Sữa Dưỡng Ẩm 30ml") and not is_combo("Sữa Rửa Mặt CeraVe 88ml")
    assert not is_combo("[Mini] Sữa Rửa Mặt CeraVe 30ml")


def test_pick_variant_no_size_uses_best_selling_in_stock():
    vs = [Variant("a", "A", "", False, True), Variant("b", "B", "", False, True), Variant("c", "C", "", False, False)]
    assert pick_variant(vs, None, {"a": 1, "b": 5, "c": 99}) == "b"


def test_identify_never_raises():
    def boom(_ids):
        raise RuntimeError("x")

    r = identify(name="x", brand="CeraVe", net_size="", scan_keys=SCAN, products=FIX["products"],
                 type_categories=TYPES["cleanser"], text_loader=boom, aliases=ALIASES)
    assert r == NONE


def test_text_loader_called_at_most_twice_with_many_lines():
    calls = []

    def counting(ids):
        calls.append(list(ids))
        return {i: FIX["texts"][i] for i in ids if i in FIX["texts"]}

    r = identify(name="", brand="CeraVe", net_size="", scan_keys=SCAN, products=FIX["products"],
                 type_categories=TYPES["cleanser"], text_loader=counting, aliases=ALIASES)
    assert r.status == "ambiguous" and len(r.candidates) >= 2
    assert len(calls) <= 2


def test_text_loader_two_calls_even_with_many_search_lines():
    prods = [{"id": pid, "ten_san_pham": f"Sữa Rửa Mặt {b} {sz}ml", "thuong_hieu": b, "category_keys": ["sua_rua_mat"],
              "in_stock": True, "sold": 1}
             for b, ids in (("Xa", ("a1", "a2")), ("Yb", ("b1", "b2")), ("Zc", ("c1", "c2")))
             for pid, sz in zip(ids, (100, 200))]
    texts = {p["id"]: {"full": SCAN_TEXT} for p in prods}
    calls = []

    def counting(ids):
        calls.append(list(ids))
        return {i: texts[i] for i in ids if i in texts}

    identify(name="", brand="", net_size="", scan_keys=SCAN, products=prods, type_categories=TYPES["cleanser"],
             text_loader=counting, aliases=ALIASES, search=lambda q: ["a1", "b1", "c1"])
    assert len(calls) <= 2


def test_product_without_category_keys_still_matches_when_type_unknown():
    prods = [{"id": "p", "ten_san_pham": "Toner Zed 100ml", "thuong_hieu": "Zed", "in_stock": True, "sold": 1}]
    r = run(name="Toner Zed", brand="Zed", products=prods, texts={"p": {"full": SCAN_TEXT}}, ptype="other")
    assert r.status == "matched" and r.line.selected_variant_id == "p"
