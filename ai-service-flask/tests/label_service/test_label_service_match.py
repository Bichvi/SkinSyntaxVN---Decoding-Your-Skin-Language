"""Service quét nhãn nối bộ đối chiếu shop: biến thể, ambiguous, món tương đương, gợi ý cùng công dụng."""

import time

import pytest

from label_service import service as svc_mod
from label_service.service import LabelAnalyzeService, LabelValidationError, parse_request
from test_label_service import ALIASES, FakeCart, FakeCatalog, alt, label, make, req, vision_of
from test_shop_match import FIX, SCAN_TEXT

LOADER = lambda ids: {i: FIX["texts"][i] for i in ids if i in FIX["texts"]}
CATALOG = lambda: FakeCatalog(FIX["products"])
FOAM = dict(image=None, image_mime=None, ingredients_text=SCAN_TEXT, product_type="cleanser")


def svc(search=None, **kw):
    cs = FakeCart(**kw)
    s = LabelAnalyzeService(cart_service=cs, catalog=CATALOG(), vision=vision_of(label()), text_loader=LOADER,
                            aliases=ALIASES, search=search)
    return s, cs


def test_result_has_variants_and_selection():
    s, _ = svc()
    out = s.analyze(req(product_name="CeraVe Foaming Facial Cleanser", brand="CeraVe", net_size="355ml", **FOAM))
    p = out["product"]
    assert p["match_status"] == "matched" and p["selected_variant_id"] == "1" and p["matched_product_id"] == "1"
    assert {"1", "11", "228", "577"} <= {v["product_id"] for v in p["variants"]}
    assert set(p["variants"][0]) == {"product_id", "size_label", "is_combo", "in_stock"}
    assert p["net_size"] == "355ml" and p["candidates"] == [] and p["match_score"] is not None
    assert p["name"].startswith("Sữa Rửa Mặt CeraVe")


def test_ambiguous_sets_matched_null():
    s, _ = svc()
    out = s.analyze(req(product_name="", brand="CeraVe", **FOAM))
    p = out["product"]
    assert p["match_status"] == "ambiguous" and p["matched_product_id"] is None and p["match_score"] is None
    assert p["variants"] == [] and p["selected_variant_id"] is None
    assert 2 <= len(p["candidates"]) <= 3
    c = p["candidates"][0]
    assert set(c) == {"name", "variants", "selected_variant_id"} and c["selected_variant_id"]


def test_none_has_empty_lists():
    s, _ = svc()
    p = s.analyze(req(product_name="X", brand="UnknownBrand", **FOAM))["product"]
    assert p["match_status"] == "none" and p["matched_product_id"] is None
    assert p["variants"] == [] and p["candidates"] == [] and p["selected_variant_id"] is None
    assert p["name"] == "X"


def test_alternatives_same_use_when_fit_good():
    s, cs = svc(candidates=[alt("11"), alt("90"), alt("36")])
    out = s.analyze(req(product_name="CeraVe Foaming Facial Cleanser", brand="CeraVe",
                        skin_profile={"skin_type": "da dầu"}, **FOAM))
    assert out["skin_fit"]["verdict"] in ("good", "neutral", "unknown") and out["alternatives_kind"] == "same_use"
    ids = [a["product_id"] for a in out["alternatives"]]
    assert ids and "11" not in ids and "1" not in ids and cs.cand_calls


def test_cart_excludes_all_variants_of_matched_line():
    # 228 cùng dòng với món quét: không tính xung đột với chính nó ở dung tích khác
    s, cs = svc(cart={"228": [("niacinamide", 5)], "456": [("retinol", 4)]})
    out = s.analyze(req(product_name="CeraVe Foaming Facial Cleanser", brand="CeraVe",
                        product_ids=("228", "456"), **FOAM))
    assert out["product"]["match_status"] == "matched"
    assert all(c["cart_product_id"] != "228" for c in out["conflicts"])
    assert out["alternatives_kind"] in ("same_use", "gentler")


def test_alternatives_kind_gentler_when_avoid():
    s, _ = make(lt=label("Water, Alcohol Denat., Glycerin, Dimethicone, Squalane, Tocopherol, Ceramide NP",
                         "moisturizer"), candidates=[alt("m1")])
    out = s.analyze(req(skin_profile={"skin_type": "da khô"}))
    assert out["skin_fit"]["verdict"] == "avoid" and out["alternatives_kind"] == "gentler"


def test_search_timeout_does_not_fail_scan():
    def slow(_q):
        time.sleep(0.4)
        return ["1"]

    s, _ = svc(search=svc_mod._timed_search(slow, timeout=0.05))
    out = s.analyze(req(product_name="CeraVe Foaming Facial Cleanser", brand="CeraVe", **FOAM))
    assert out["status"] == "ok" and out["product"]["match_status"] == "matched"


def test_timed_search_swallows_errors():
    def boom(_q):
        raise RuntimeError("x")

    assert svc_mod._timed_search(boom)("q") == []
    assert svc_mod._timed_search(lambda q: [1, "2"])("q") == ["1", "2"]


def test_net_size_validation():
    r = parse_request({"ingredients_text": SCAN_TEXT, "net_size": " 355 ml "}, max_image_bytes=1000)
    assert r.net_size == "355 ml"
    assert parse_request({"ingredients_text": SCAN_TEXT}, max_image_bytes=1000).net_size == ""
    for bad in ("x" * 21, 5):
        with pytest.raises(LabelValidationError) as exc:
            parse_request({"ingredients_text": SCAN_TEXT, "net_size": bad}, max_image_bytes=1000)
        assert exc.value.field == "net_size"


def test_photo_net_size_comes_from_vision_unless_request_overrides():
    from label_service.vision import LabelText

    lt = LabelText(True, "CeraVe Foaming Facial Cleanser", "CeraVe", "cleanser", SCAN_TEXT, "en", "groq", net_size="236 ml")
    cs = FakeCart()
    s = LabelAnalyzeService(cart_service=cs, catalog=CATALOG(), vision=vision_of(lt), text_loader=LOADER, aliases=ALIASES)
    out = s.analyze(req())
    assert out["product"]["net_size"] == "236 ml" and out["product"]["selected_variant_id"] == "11"
    out = s.analyze(req(net_size="473ml"))
    assert out["product"]["net_size"] == "473ml" and out["product"]["selected_variant_id"] == "1"


def test_not_sold_uses_similar_formula():
    s, _ = svc(search=lambda q: ["1", "11", "90"])
    out = s.analyze(req(product_name="Foam", brand="UnknownBrand", **FOAM))
    assert out["product"]["match_status"] == "none" and out["alternatives_kind"] == "similar_formula"
    assert out["alternatives"] and all(a["reason_code"] == "similar_formula" for a in out["alternatives"])


def test_not_sold_without_equivalents_falls_back_same_use():
    s, cs = svc(search=lambda q: [], candidates=[alt("m1")])
    out = s.analyze(req(product_name="Foam", brand="UnknownBrand", **FOAM))
    assert out["alternatives_kind"] == "same_use" and [a["product_id"] for a in out["alternatives"]] == ["m1"]
    assert cs.cand_calls


def test_saved_label_scan_contains_variants():
    saved = []
    s, _ = svc()
    s.saver = lambda *a, **k: saved.append((a, k))
    s.analyze(req(product_name="CeraVe Foaming Facial Cleanser", brand="CeraVe", conversation_id="c", email="a@b.vn", **FOAM))
    ls = saved[0][1]["label_scan"]
    assert ls["product"]["variants"] and ls["alternatives_kind"] in ("same_use", "gentler", "similar_formula")


def test_blank_has_new_keys():
    out = svc_mod._blank("unreadable")
    assert out["alternatives_kind"] == "same_use"
    assert out["product"] | {} and {"net_size": "", "match_status": "none", "variants": [], "selected_variant_id": None,
                                    "candidates": []}.items() <= out["product"].items()
