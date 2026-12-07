# Quét nhãn: nhận đúng sản phẩm trong shop và chốt đơn trong chat — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A scanned label is matched to the right shop product line (brand + type + formula), its size variants are offered, three same-use products fitting the customer's skin are suggested, and five text buttons lead to buying in chat through Syna's existing draft-order + OTP flow.

**Architecture:**
- **Flask matching:** a new pure module `label_service/shop_match.py` decides the match. `LabelAnalyzeService` calls it and adds optional fields to `result.product`.
- **PHP:** validates the new fields and enriches every product id with name, price, url and visibility in one lookup.
- **Widget:** renders size chips, the "Bạn đang cầm sản phẩm nào?" picker and the five buttons. "Mua ngay" sends a fixed sentence with `(mã SP N)` to the agent. The agent's prompt gets one rule.

**Tech Stack:** Python 3 / Flask / pytest; PHP 8 (plain test scripts in `backend/tests/unit`); vanilla JS (`node --test`); Playwright E2E (`e2e/label-scan.e2e.cjs`).

**Spec:** `docs/superpowers/specs/2026-12-07-label-scan-shop-match-and-chat-order-design.md`

## Global Constraints

- **Match rules:** a match requires the same brand and the same type (unless `product_type == "other"`, which needs the high threshold) plus a formula check. Never present a different brand or type as the product.
- **Thresholds** (module constants, tunable only via Task 3's measurement):
  - `SAME_BRAND_MIN_JACCARD = 0.5`
  - `HIGH_JACCARD = 0.8`
  - `SAME_LINE_JACCARD = 0.9`
  - `AMBIGUOUS_GAP = 0.05`
  - `NAME_TIEBREAK = 0.10` (lowered from 0.25 during Task 1: real CeraVe cleanser lines share one INCI and the descriptor words differ by one token, gap 0.125; Task 3's eval confirms or retunes it)
  - `SEARCH_TOP_K = 20`
  - `SEARCH_TIMEOUT_S = 1.5`
- **Variants:** retail first. Combos only when the line has no retail variant. The default selection is in stock and has the closest size in the same unit; with no size known, the best-selling in-stock retail variant.
- **Button copy:** text only, no emoji, exact strings:
  - "Nhận routine với sản phẩm này"
  - "Mua ngay"
  - "Hỏi chi tiết sản phẩm"
  - "Thêm vào giỏ"
  - "Gợi ý sản phẩm cùng loại"
- **Sentences sent to Syna** (`{name}` is the selected variant's catalog name, `{id}` its product id, `{type}` the Vietnamese type label):
  - buy: `Mình muốn đặt mua 1 {name} (mã SP {id})`
  - routine: `Xếp routine sáng/tối có {name} (mã SP {id}) cho da của mình`
  - details: `Cho mình biết chi tiết {name} (mã SP {id}): công dụng, cách dùng, ai nên dùng`
  - similar: `Gợi ý thêm {type} cùng công dụng với {name}, hợp da của mình`
  - Product not sold in the shop: the same sentences without ` (mã SP {id})`.
- **Guest note:** `Bạn cần đăng nhập để đặt hàng ngay trong chat` plus a link to `index.php?auth=login`. **Staff note:** `Tài khoản nhân viên không đặt hàng được`.
- **Compatibility:** every new response field is optional. Old clients and stored history without them keep working. `matched_product_id` stays and equals `selected_variant_id` when `match_status == "matched"`, else `null`.
- **Failures:** matching never raises and never fails a scan. Any error yields `match_status: "none"`. A search error or timeout drops only the search source.
- **Tests and data:** tests never touch MongoDB Atlas. Run pytest with `MONGO_URI= MONGODB_URI= GROQ_API_KEY= GEMINI_API_KEY=` and `../.venv/Scripts/python.exe -m pytest`. Never run `backend/tests` scripts in bulk; run only the named pure files.
- **Protected code:** do not modify `SimpleRecommender` / `HybridRecommender` or `catalog_match.match` (keep its tests green).
- **Process:** run GitNexus impact before editing an existing symbol (`node .gitnexus/run.cjs impact "<symbol>" --direction upstream --repo .`). Report HIGH/CRITICAL to the controller before editing. No commits inside tasks: the controller commits once at the end.
- **Comments and copy:** code comments in Vietnamese, short. Copy in Vietnamese.

## Review Focus

1. **Vision reads the brand with different casing or spacing**, e.g. "CERAVE", "Cera Ve", or "La Roche Posay" vs "La Roche-Posay". The brand must still compare equal. Test: `test_brand_compare_ignores_case_space_and_hyphen` (Task 1).
2. **The scanned size uses another unit or comma decimals**, e.g. "12 FL OZ", "50 g", "1,7 oz". Expected: different units never compare, so the fallback is the best seller; "fl oz" parses as oz. Test: `test_parse_size_units` (Task 1).
3. **The selected variant becomes hidden in the shop between scan and history reload.** Expected: the next visible variant is selected. If none is visible, the card shows "not sold". Test: `presentHistory reselects visible variant` (Task 4).
4. **The customer clicks a size chip, then "Mua ngay".** The sentence must carry the newly selected id, also after a page reload, because the selection is persisted in the message. Test: `variant click updates buy and cart ids` (Task 5).
5. **An old history message without the new fields.** It must render as today, with the five buttons in "not sold" mode only if `match_status` is absent and `matched_product_id` is null. Test: `legacy result renders without variants` (Task 5).

---

### Task 1: Pure matcher `shop_match.py` with fixture from real data

**Files:**
- Create: `ai-service-flask/label_service/shop_match.py`
- Create: `ai-service-flask/scripts/dump_label_match_fixture.py` (read-only capture, run in the `skinsyntax-ai` container)
- Create: `ai-service-flask/tests/label_service/fixtures/shop_catalog_sample.json`
- Test: `ai-service-flask/tests/label_service/test_shop_match.py`

**Interfaces:**
- Consumes: `label_service.skin_fit.fold`, `label_service.catalog_match._tokens`, `_significant`, `_jaccard`, `graph_sync.ingredients.parse_ingredients`.
- Produces:
  ```python
  @dataclass(frozen=True)
  class Variant: product_id: str; name: str; size_label: str; is_combo: bool; in_stock: bool
  @dataclass(frozen=True)
  class Line: name: str; base_name: str; variants: tuple[Variant, ...]; selected_variant_id: str | None; score: float; keys: tuple[tuple[str, int | None], ...]
  @dataclass(frozen=True)
  class Identification: status: str  # "matched" | "ambiguous" | "none"
                        line: Line | None; candidates: tuple[Line, ...]
  def norm_brand(text: str) -> str
  def base_name(name: str) -> str
  def parse_size(text: str) -> tuple[float, str] | None      # (value, unit in {"ml","g","oz"})
  def is_combo(name: str) -> bool
  def pick_variant(variants: Sequence[Variant], scanned: tuple[float, str] | None, sold: Mapping[str, float]) -> str | None
  def identify(*, name: str, brand: str, net_size: str, scan_keys: Sequence[str],
               products: Sequence[Mapping[str, Any]], type_categories: frozenset[str] | None,
               text_loader: Callable[[Sequence[str]], Mapping[str, Mapping[str, str]]],
               aliases: Mapping[str, Any],
               search: Callable[[str], Sequence[str]] | None = None) -> Identification
  NONE = Identification("none", None, ())
  ```
  Products are catalog dicts with `id`, `ten_san_pham`, `thuong_hieu`, `category_keys`, `in_stock`, `sold`.

**Semantics** (from the spec):
- **Candidate pool:** the union of (a) and (b), then filtered so `set(category_keys) & type_categories` is non-empty when `type_categories` is not None.
  - (a) Every product with `norm_brand(thuong_hieu) == norm_brand(brand)`.
  - (b) `search(f"{brand} {name}".strip())[:SEARCH_TOP_K]` ids mapped to products.
- **Formula check:** load INCI for the pool in one `text_loader` call (`full` else `sach`). Accept a candidate when either holds:
  - same brand and Jaccard ≥ `SAME_BRAND_MIN_JACCARD`, with a type filter in effect;
  - Jaccard ≥ `HIGH_JACCARD`.
  - Empty `brand`: only the search source is used, and only `HIGH_JACCARD` applies.
- **Line grouping:**
  - Group accepted products by `base_name`.
  - A line's variants are all same-brand, same-type products (from `products`, not only the pool) with the same `base_name` and Jaccard ≥ `SAME_LINE_JACCARD` to the line's best product (INCI loaded in a second `text_loader` call for the missing ids).
  - Retail variants (`not is_combo`) win. When none exists, use the combo variants.
  - Line `score` is the best Jaccard in the line.
- **Ambiguity:** rank lines by `(score, name_score)` desc. `name_score` is the share of `_significant(_tokens(name))` present in the line name, or 0 when the scan name is empty. When `second.score >= first.score - AMBIGUOUS_GAP` and `first.name_score - second.name_score < NAME_TIEBREAK`, return `ambiguous` with up to 3 lines; otherwise `matched` with the first line.
- **Selection:** `selected_variant_id` comes from `pick_variant(..., parse_size(net_size) or parse_size(name), sold)`.
  - Prefer in-stock variants with the same unit and the minimal `|diff|` (on a tie, the larger size).
  - No usable size: the in-stock variant with the highest `sold`.
  - All variants out of stock: the same rules applied over all variants.
- **Helpers:**
  - `base_name`: `fold`, then drop `[...]` and `(...)` tags, a leading `combo( \d+)?`, everything from `+` on, size tokens (`\d+([.,]\d+)?\s*(ml|g|gr|oz|fl oz)`), and extra spaces.
  - `is_combo`: the folded name, after removing a leading `[mini]`, starts with `combo`, or contains `+`.
  - `norm_brand`: `fold`, keep only `[a-z0-9]`.

- [ ] **Step 1: Capture the fixture.**
  - Write `scripts/dump_label_match_fixture.py`. It uses `search_service.service.get_parts()["catalog"].products()` and `search_service.cart_analyze.mongo_text_loader`.
  - It writes JSON `{"products": [...catalog fields above...], "texts": {id: {"full": str, "sach": str}}}` for every product of the brands CeraVe, La Roche-Posay, Anessa, Cocoon and Bioderma.
  - Run it inside the container:
    `MSYS_NO_PATHCONV=1 docker exec skinsyntax-ai python scripts/dump_label_match_fixture.py /app/tests/label_service/fixtures/shop_catalog_sample.json`
  - Expected: the file exists and contains ids `1`, `11`, `228`, `577`, `820`, `90`, `83`.
- [ ] **Step 2: Write the failing tests** in `test_shop_match.py`. They load the fixture plus a `FakeCatalog`-free list. `SCAN` is the 25-key CeraVe Foaming INCI from the spec, parsed with `parse_ingredients`.
  ```python
  def test_english_name_matches_foaming_line():
      r = run(name="CeraVe Foaming Facial Cleanser", brand="CeraVe", net_size="355ml", ptype="cleanser")
      assert r.status == "matched"
      ids = {v.product_id for v in r.line.variants}
      assert {"1", "11", "228", "577"} <= ids and "820" not in ids      # retail wins over [Mini] Combo
      assert r.line.selected_variant_id == "1"                            # 473ml closest to 355ml
  def test_exact_size_selected():                  # net_size "236ml" -> "11"
  def test_empty_name_with_brand_matches():        # name="" -> matched, same line
  def test_same_brand_other_type_is_none():        # ptype="moisturizer" with the cleanser INCI -> "none"
  def test_same_name_other_brand_is_none():        # brand="Cetaphil" -> "none"
  def test_low_recognition_does_not_mismatch():    # only 4 scan keys -> "none"
  def test_only_combos_line_shows_combos():        # fixture copy with retail ids removed -> variants all is_combo, status matched
  def test_out_of_stock_not_preselected():         # "1" in_stock False -> selected "11"
  def test_all_out_of_stock_still_matched():       # all False -> matched, selected "1"
  def test_two_close_lines_ambiguous():            # synthetic: two same-brand lines, same INCI, different base names -> "ambiguous", 2 candidates
  def test_search_error_falls_back_to_brand_pool():  # search raises -> still matched
  def test_brand_compare_ignores_case_space_and_hyphen():  # "CERAVE", "Cera Ve" -> matched; norm_brand("La Roche Posay") == norm_brand("La Roche-Posay")
  def test_parse_size_units():
      assert parse_size("12 FL OZ") == (12.0, "oz") and parse_size("1,7 oz") == (1.7, "oz")
      assert parse_size("50 g") == (50.0, "g") and parse_size("473ml") == (473.0, "ml") and parse_size("no size") is None
  def test_base_name_and_combo():
      assert base_name("[Mini] Combo 5 Sữa Rửa Mặt CeraVe Sạch Sâu Cho Da Thường Đến Da Dầu 30ml") == base_name("Sữa Rửa Mặt CeraVe Sạch Sâu Cho Da Thường Đến Da Dầu 473ml")
      assert is_combo("Combo CeraVe Sữa Rửa Mặt 88ml + Sữa Dưỡng Ẩm 30ml") and not is_combo("Sữa Rửa Mặt CeraVe 88ml")
  def test_identify_never_raises():                # text_loader raises -> NONE
  ```
  The `type_categories` for "cleanser" are `frozenset({"sua_rua_mat"})` in tests, and for "moisturizer" `frozenset({"kem_duong", "lotion_sua_duong"})`. Read the real keys from the fixture's `category_keys` if they differ.
- [ ] **Step 3: Run and confirm the tests fail.**
  `cd ai-service-flask && MONGO_URI= ../.venv/Scripts/python.exe -m pytest tests/label_service/test_shop_match.py -q`
  Expected: ImportError / FAIL.
- [ ] **Step 4: Implement `shop_match.py`** with the interfaces and semantics above.
- [ ] **Step 5: Run the tests again.** Same command; expected all pass. Also run `pytest tests/label_service -q` and expect no regressions.

### Task 2: Wire the matcher into the label service, vision `net_size`, same-use suggestions

**Files:**
- Modify: `ai-service-flask/label_service/vision.py`:
  - `SYSTEM_PROMPT` asks for a `net_size` key (e.g. "355 ml", empty if not printed);
  - `LabelText.net_size: str = ""`;
  - `_parse` uses `_clean_text(data.get("net_size"), 20)`.
- Modify: `ai-service-flask/label_service/service.py`:
  - `LabelRequest.net_size: str = ""`;
  - payload validation accepts `net_size`, a string of at most 20 chars, else `LabelValidationError("net_size")`;
  - `_analyze` step 3 replaces the `catalog_match.match` call;
  - `_blank` gets the new keys;
  - `LabelAnalyzeService.__init__(..., search: Callable[[str], Sequence[str]] | None = None)`;
  - `get_label_service` wires the search.
- Test: `ai-service-flask/tests/label_service/test_label_service.py`, `test_vision.py`, `test_label_contract.py`.

**Interfaces:**
- Consumes: `shop_match.identify`, `Identification`, `Line`, `Variant` (Task 1).
- Produces these `result.product` keys (consumed by Task 4 and Task 5):
  ```
  net_size: str                      # scanned size text, "" if unknown
  match_status: "matched"|"ambiguous"|"none"
  variants: [{product_id, size_label, is_combo, in_stock}]   # [] unless matched
  selected_variant_id: str|None
  candidates: [{name, variants:[...same shape...], selected_variant_id}]   # [] unless ambiguous, max 3
  matched_product_id: = selected_variant_id if matched else None
  match_score: line.score if matched else None
  name: selected variant's catalog name if matched, else the scanned name
  ```
  - Plus top-level `result["alternatives_kind"]`:
    - `"similar_formula"` when `match_status == "none"` and `find_equivalents` returned at least one item;
    - else `"gentler"` when today's condition holds (verdict caution/avoid or a high conflict);
    - else `"same_use"`.
  - `alternatives` is now computed whenever `step_key` is set, and excludes every variant id of the matched line.
- Also produces a new module `ai-service-flask/label_service/equivalents.py` (separate from `shop_match.py`):
  ```python
  EQUIV_MIN_ACTIVE_SHARE = 0.34
  EQUIV_MIN_JACCARD_NO_ACTIVES = 0.3
  MAX_EQUIVALENTS = 3
  def find_equivalents(*, scan_pairs: Sequence[tuple[str, int | None]], active_keys: Sequence[str],
                       active_names: Mapping[str, str], type_label_vi: str,
                       type_categories: frozenset[str] | None, products_by_id: Mapping[str, Mapping[str, Any]],
                       search: Callable[[str], Sequence[str]] | None,
                       text_loader: Callable[[Sequence[str]], Mapping[str, Mapping[str, str]]],
                       aliases: Mapping[str, Any],
                       keep: Callable[[str, list[tuple[str, int | None]]], bool]) -> list[dict]
  # -> [{"product_id", "reason_code": "similar_formula", "reason_params": [shared active display names ≤3], "overlaps": []}]
  ```
  - **Query:** `f"{type_label_vi} {' '.join(names of up to 5 active_keys)}"`.
  - **Filter:** the type filter as in Task 1, and `in_stock`.
  - **Score:** `share = |active_keys ∩ cand_keys| / |active_keys|`, then Jaccard as the tie-break.
  - **Accept:** `share >= EQUIV_MIN_ACTIVE_SHARE` with at least 1 shared active; with no actives, `jaccard >= EQUIV_MIN_JACCARD_NO_ACTIVES`.
  - **Skin fit:** `keep(pid, pairs)` is the service's skin-fit check (drops caution/avoid).
  - **Errors:** never raises; any error returns `[]`.
  - `type_label_vi` uses the same map as Task 5's `typeLabel`: cleanser "sữa rửa mặt", toner "toner", serum "serum", moisturizer "kem dưỡng", sunscreen "kem chống nắng", mask "mặt nạ".

- [ ] **Step 1: Write the failing tests.**
  - **Vision:** `test_vision_parses_net_size`, where the JSON has `"net_size": "355 ml"`, gives `LabelText.net_size == "355 ml"`; a missing key gives `""`.
  - **Service:** `make(...)` gets a `catalog` fake whose `products()` returns the Task 1 fixture products and a `text_loader` over the fixture texts.
    - `test_result_has_variants_and_selection`: the request carries `ingredients_text`=CeraVe Foaming INCI, `product_name`="CeraVe Foaming Facial Cleanser", `brand`="CeraVe", `product_type`="cleanser", `net_size`="355ml". Expect `product.match_status == "matched"`, `product.selected_variant_id == "1"`, `product.matched_product_id == "1"`, `{"1","11","228","577"} <= {v["product_id"] for v in product["variants"]}`.
    - `test_ambiguous_sets_matched_null`.
    - `test_none_has_empty_lists`.
    - `test_alternatives_same_use_when_fit_good`: the fake cart_service `step_candidates` returns ids incl. `"11"`. Expect `alternatives_kind == "same_use"`, alternatives non-empty, and `"11"` excluded.
    - `test_alternatives_kind_gentler_when_avoid`.
    - `test_search_timeout_does_not_fail_scan`: the search callable sleeps beyond the timeout, wrapped by the real timeout helper; status ok and matched via the brand pool.
    - `test_net_size_validation`: a 21-char string raises.
    - Equivalents, in a new file `tests/label_service/test_equivalents.py` using the Task 1 fixture and a fake `search` returning fixture ids:
      - `test_equivalents_rank_by_shared_actives`: a scan with niacinamide + ceramide actives ranks a CeraVe/LRP product sharing both above one sharing one;
      - `reason_params` lists the shared names;
      - `test_equivalents_skip_out_of_stock_and_other_type`;
      - `test_equivalents_keep_filter_applied`;
      - `test_equivalents_search_error_returns_empty`;
      - `test_equivalents_no_actives_uses_jaccard`.
    - Service:
      - `test_not_sold_uses_similar_formula`: the scan matches nothing (brand "UnknownBrand") and the search fake returns fixture ids. Expect `alternatives_kind == "similar_formula"` and every alternative has `reason_code == "similar_formula"`.
      - `test_not_sold_without_equivalents_falls_back_same_use`.
    - `test_saved_label_scan_contains_variants`: the existing saver test asserts `label_scan["product"]["variants"]`.
  - **Contract:** update `test_label_contract.py` so the new keys are part of the documented response shape.
- [ ] **Step 2: Run and confirm the tests fail.**
  `MONGO_URI= ../.venv/Scripts/python.exe -m pytest tests/label_service -q`
  Expected: the new tests FAIL.
- [ ] **Step 3: Implement.**
  - **Type categories:** `type_categories = frozenset(self.cart_service.routine.step(STEP_BY_TYPE[ptype]).categories)` when `ptype` is in `STEP_BY_TYPE` and the step exists, else `None`.
  - **Search:**
    - The default `search` in `get_label_service` wraps `get_parts()["memo"].hits(q)`, mapping hits to `str(hit.product["id"])`.
    - It runs in a module-level `ThreadPoolExecutor(max_workers=2)` with `future.result(timeout=SEARCH_TIMEOUT_S)`.
    - On timeout or error it returns `[]` and logs only the exception type.
  - **`ptype == "other"` after a match:** keep today's `_type_from_catalog(selected_id)`.
  - **Alternatives:** keep `_alternatives` unchanged in logic. Pass the excluded ids set, and change only its gating and exclusion.
- [ ] **Step 4: Run the tests again.** Same command; expected all pass, including the 237 existing ones.

### Task 3: Accuracy measurement and threshold calibration

**Files:**
- Create: `ai-service-flask/scripts/eval_label_shop_match.py` (read-only; prints a report; never writes to the DB)

**Interfaces:** Consumes `shop_match.identify` and the service's type-category mapping (Task 2).

- [ ] **Step 1: Write the script.**
  - For every retail product whose parsed INCI has at least 8 keys, simulate a scan: `name=""`, `brand=thuong_hieu`, `net_size=""`, the type from `_type_from_catalog`, `scan_keys` = its own INCI keys, `search=None`.
  - Count:
    - `correct`: matched, and the line contains the product;
    - `correct_ambiguous`: ambiguous, and one candidate contains it;
    - `wrong`: matched to a different brand, or a different type, or the product's Jaccard to the selected variant is below 0.9;
    - `none`.
  - Print the totals and rates, plus up to 20 `wrong` examples (ids and names).
- [ ] **Step 2: Run it in the container.**
  `MSYS_NO_PATHCONV=1 docker exec skinsyntax-ai python scripts/eval_label_shop_match.py`
  Expected targets: `wrong < 1%` and `correct + correct_ambiguous >= 95%`.
- [ ] **Step 3: Tune if a target is missed.**
  - Adjust only the threshold constants in `shop_match.py`, re-run, and keep the Task 1 tests green.
  - Record the final numbers in the task report.
  - If no threshold set meets both targets, stop and report the trade-off instead of forcing it.

### Task 4: PHP validation and presenter

**Files:**
- Modify: `backend/app/services/SearchRecommendClient.php` (`validateLabelResponse`: product block)
- Modify: `backend/app/services/LabelScanPresenter.php` (`present`)
- Modify: `backend/app/controllers/LabelScanController.php` (forward `net_size`; and `sessionSnapshot`, so it uses the selected variant)
- Test: `backend/tests/unit/LabelScanTest.php`

**Interfaces:**
- Consumes: the Task 2 response keys.
- Produces, for the widget:
  - each variant gains `name`, `price`, `image_url`, `url` (`./index.php?r=chitiet&id=…` via the existing `detailUrl`);
  - `product.url` is the selected variant's url;
  - `candidates[*].variants` are enriched the same way.
- **Validation:**
  - ids must match `PRODUCT_ID_PATTERN`;
  - `size_label` is at most 20 chars, `net_size` at most 20, candidate `name` at most 200;
  - `variants` max 12, `candidates` max 3;
  - `match_status` must be in the set, else `"none"`; `alternatives_kind` must be in `{"gentler","same_use","similar_formula"}`, else `"gentler"`;
  - `LABEL_ALT_REASONS` gains `"similar_formula"`; its `reason_params` keep the existing limits (≤4 items, ≤80 chars);
  - invalid entries are dropped.
- **Presenter, one lookup over all ids:**
  - drop variants not returned by the lookup (hidden);
  - if the selected one was dropped, reselect with the same rule as Task 1 (in-stock first, then the original order, which is already ranked);
  - matched with no visible variant → `match_status="none"`, `matched_product_id=null`;
  - ambiguous candidates with no visible variant are dropped; one left becomes `matched`; zero becomes `none`.
- **Controller:** forward `net_size` (string, at most 20 chars) like `product_name`.

- [ ] **Step 1: Write the failing checks** in `LabelScanTest.php`:
  - `validate keeps variants`
  - `validate drops bad variant id`
  - `present enriches variants and url`
  - `present reselects when selected hidden`
  - `present all hidden becomes none`
  - `ambiguous with one visible becomes matched`
  - `presentHistory reselects visible variant`
  - `controller forwards net_size`, using the existing hooks pattern with a fake client capturing the payload.
- [ ] **Step 2: Run and confirm they fail.**
  `php backend/tests/unit/LabelScanTest.php`
  Expected: failures listed.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run again.**
  - `php backend/tests/unit/LabelScanTest.php` gives `N passed, 0 failed`.
  - `php -l` on the three PHP files is clean.

### Task 5: Widget — sizes, picker, five buttons, buy rules

**Files:**
- Modify: `frontend/public/assets/js/ai-chat-label-scan.js`
- Modify: `frontend/public/assets/css/ai-chat-label-scan.css`
- Modify: `frontend/views/components/ai_chat_widget.php`:
  - add `role: <?= json_encode(current_role()) ?>` and `loginUrl: <?= json_encode(BASE_URL-based 'index.php?auth=login') ?>` to `SkinSyntaxLabelScan.init({...})`;
  - follow how `endpoint` builds its URL.
- Test: `frontend/public/assets/js/tests/label-scan.test.js`

**Interfaces:**
- Consumes: Task 4's presented result. The `opts` of `init` gain `role` (`"guest"|"khach_hang"|"nhanvien"|"admin"`) and `loginUrl`.
- Produces, exported on `_test`:
  - `actionButtons(result) -> Array<{label, action, text?, productId?}>`
  - `buyDecision(role) -> "send"|"login"|"staff"`
  - `applyVariant(result, variantId) -> result`, a new object with `selected_variant_id`, `matched_product_id`, `url` and `name` updated
  - `applyCandidate(result, index) -> result`, which turns the result into `matched` with that candidate
  - `typeLabel(product_type) -> string`: cleanser "sữa rửa mặt", toner "toner", serum "serum", moisturizer "kem dưỡng", sunscreen "kem chống nắng", mask "mặt nạ", other "sản phẩm".

**Behavior:**
- **Header when matched:** name, brand, "Có bán tại shop".
  - When `net_size` is set, the chip row label is `Bạn quét bản {net_size}, shop có:`; otherwise `Shop có:`.
  - One chip per variant (`data-ls-action="variant" data-ls-variant-id`), with `aria-pressed` on the selected chip.
  - An out-of-stock chip is `disabled` with "Hết hàng".
  - All variants out of stock: the "Tạm hết hàng" note, and "Mua ngay" / "Thêm vào giỏ" are disabled.
- **Ambiguous:** the title `Bạn đang cầm sản phẩm nào?` and one button per candidate (`data-ls-action="pick-line" data-ls-index`).
- **Clicks on variant / pick-line:**
  - `opts.replaceMessage(msgId, {...message, labelScan: applyVariant/applyCandidate(...)})`, so the choice persists in sessionStorage and history.
  - The handler finds the message via `results[msgId]` and rebuilds the message object as `toMessage` does.
- **Five buttons** (order as in Global Constraints) replace `renderFollowUps`. When conflicts exist, the conflict question chip `Dùng {name} chung với {other} được không?` stays first.
  - Not sold (`match_status` "none" or absent with null `matched_product_id`): only routine / details / similar, without `(mã SP …)`.
  - Ambiguous: no buttons until a line is picked.
- **"Mua ngay"** (`data-ls-action="buy"`), by `buyDecision(opts.role)`:
  - `send` → `opts.sendMessage(text)`;
  - `login` → insert into the card `<div class="ai-label-card__note" role="note">Bạn cần đăng nhập để đặt hàng ngay trong chat. <a href="{loginUrl}">Đăng nhập</a></div>`, once;
  - `staff` → the note `Tài khoản nhân viên không đặt hàng được`.
  - `guest` maps to `login`; `nhanvien` and `admin` map to `staff`; anything else maps to `send`.
- **"Thêm vào giỏ"** keeps `data-ai-add-cart="{selected id}"`. Remove the old `.ai-label-card__addcart` button from the shop row: one add-to-cart button only.
- **Suggestion block title** (`renderAlternatives`):
  - `alternatives_kind == "same_use"` → `Cùng công dụng, hợp {SKIN_LABEL}` when `skin_fit.profile.skin_type` is set, else `Cùng công dụng`;
  - `alternatives_kind == "similar_formula"` → `Shop chưa bán món này, đây là các món có thành phần gần giống nhất`; each card's reason line is `Cùng hoạt chất: {reason_params joined by ", "}`;
  - otherwise the existing `Gợi ý thay thế dịu nhẹ hơn`.
  - The `SKIN_LABEL` map is dau "da dầu", kho "da khô", hon_hop "da hỗn hợp", thuong "da thường".
- **Re-analyze / edit / quick-pick payloads:** `baseFields` sends `net_size` from `product.net_size`.

- [ ] **Step 1: Write the failing tests:**
  - `five text buttons without emoji`: labels equal the exact strings, and none matches `/[\u{1F300}-\u{1FAFF}☀-➿]/u`;
  - `buy sentence carries selected id`;
  - `variant click updates buy and cart ids` (`applyVariant` then `actionButtons`);
  - `not sold shows three buttons without ma SP`;
  - `ambiguous renders picker and no buttons`;
  - `applyCandidate turns matched`;
  - `buyDecision maps roles`;
  - `out of stock chip disabled and buy disabled when all out`;
  - `same_use title uses skin label`;
  - `similar_formula title and reason line`;
  - `legacy result renders without variants`;
  - `baseFields sends net_size`.
  - Update or remove the old tests for `followUpTexts` and the `ai-label-card__addcart` button to match the new behavior.
- [ ] **Step 2: Run and confirm they fail.**
  `node --test frontend/public/assets/js/tests/label-scan.test.js`
  Expected: failures.
- [ ] **Step 3: Implement the JS, CSS (chips, disabled state, note; reuse card palette variables) and the widget init options.**
- [ ] **Step 4: Run again.**
  - `node --test frontend/public/assets/js/tests/label-scan.test.js`: all pass.
  - `node --check` on the JS file.
  - `php -l frontend/views/components/ai_chat_widget.php`.

### Task 6: Agent prompt rule for `(mã SP N)`

**Files:**
- Modify: `ai-service-flask/agent_graph/prompts.py`, section `# Chuẩn bị đơn (BUY)`
- Test: the existing agent prompt test if one asserts the prompt text (search `tests/agent_graph` for `prompts`). Otherwise add `tests/agent_graph/test_prompt_scan_buy.py`.

- [ ] **Step 1: Write the failing test.** It asserts the system prompt contains `(mã SP` and `prepare_order_draft`, and that the rule says not to switch to another product.
- [ ] **Step 2: Add one bullet:**
  `- Câu của khách có "(mã SP N)" kèm ý muốn mua (ví dụ "Mình muốn đặt mua 1 … (mã SP 577)") → đó là đúng sản phẩm khách chọn trên thẻ quét nhãn: chuẩn bị đơn nháp với product_ids ["N"], scope "mentioned_items" (số lượng 1, có thể bỏ qty), vẫn hỏi lần lượt địa chỉ và thanh toán như trên; không đổi sang sản phẩm khác.`
- [ ] **Step 3: Run the tests.**
  `MONGO_URI= ../.venv/Scripts/python.exe -m pytest tests/agent_graph -q -k "prompt"` passes; also run `tests/agent_graph/test_routes.py`.

### Task 7: End-to-end verification

**Files:**
- Modify: `e2e/label-scan.e2e.cjs` (MOCK section; follow the existing mock route pattern for `chat_label_scan`)

- [ ] **Step 1: Restart Flask so the new code loads.**
  `docker compose restart ai-service`, then wait for `healthy`.
- [ ] **Step 2: Add mock scenarios.** Use a presented-shape response with 4 variants (one out of stock) and `net_size` "355ml":
  - the chip row shows 4 chips and the out-of-stock chip is disabled;
  - the five buttons have exact labels and no emoji;
  - clicking the "236ml" chip, then "Thêm vào giỏ", posts `them_gio_hang_ajax` with that id (assert via a route spy);
  - as a guest, "Mua ngay" shows the login note and sends no chat message;
  - the ambiguous mock shows the picker; picking a line shows the buttons;
  - after a reload, the selected chip persists;
  - a not-sold mock with `alternatives_kind: "similar_formula"` shows the title "Shop chưa bán món này, đây là các món có thành phần gần giống nhất", 3 product cards, and only the three non-buy buttons.
- [ ] **Step 3: Run the mock E2E** the way the file header documents. The previous run used Playwright from the npx cache with only the MOCK section. Expected: PASS for all checks.
- [ ] **Step 4: Run the live check once** (one real Groq call; at least 65 s since the previous image call).
  - Upload a real CeraVe cleanser label image if available under `e2e/fixtures`, else use the text path (`ingredients_text` with brand CeraVe and type cleanser) through the widget's paste box.
  - Expect "Có bán tại shop" and size chips.
  - If a project test account is available (seed / `is_test_account`), log in, click "Mua ngay", and expect a draft-order card. **Do not click "Xác nhận đặt hàng".**
  - If no test account is available, report `E2E logged-in buy NOT RUN` with the reason.
- [ ] **Step 5: Final checks.**
  - `git diff --check` on the changed files.
  - Re-run the Python suite for `label_service` and `agent_graph/test_routes.py`, the PHP `LabelScanTest`, and the JS `label-scan` tests.
