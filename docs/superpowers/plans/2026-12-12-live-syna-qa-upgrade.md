# Live Syna Q&A Upgrade Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the live-stream @Syna chat answer free-form questions about session products with a grounded one-call LLM, hand off out-of-session products to the Syna chatbot, show who asked and who answered (Zalo/Messenger-style quotes), turn the Q&A tab into question/answer cards, and never leave a @syna question unanswered.

**Architecture:** A new isolated Flask blueprint `live_syna_service` answers one question from the session's product data, using one LLM call. On the PHP side, three new services do the work: `LiveSynaAiClient` (HTTP), `LiveSynaGuard` (checks the answer) and `LiveSynaResponder` (routing: rules, then out-of-session handoff, then AI, then fallback, plus a Redis cache). `LiveController::apiLiveSyna` calls the responder. `PhienLive` gains the question state fields (`ai_state`, `answered`) and a Q&A query that returns replies. The `live-commerce.js` client renders quotes, the typing indicator and Q&A cards, and runs a studio-side rescue loop. `window.openSynaChat(context)` in the chat widget opens the chatbot with a product card and quick chips.

**Tech Stack:** PHP 8 (XAMPP `C:/xampp/php/php.exe`), MongoDB PHP library, Redis via `RedisLite`, Flask + LangChain Gemini pool (`chatbot_flask.get_llms()`), pytest, vanilla JS, Playwright (`e2e/`).

**Spec:** `docs/superpowers/specs/2026-12-12-live-syna-qa-upgrade-design.md`. Read it before any task. Every TC id below refers to its section 6.

## Global Constraints

- **No git commits** in any task (the user chose "làm chồng lên"). The working tree already holds unrelated uncommitted edits in `LiveController.php`, `live.php`, `live-commerce.js` and `chatbot_flask.py`. Never revert, reformat or stage them. Edit only the hunks your task needs. Finish each task by listing the files you changed.
- Do not touch `xu_ly_cau_hoi`, `/api/chat` or any other chatbot RAG code. The only allowed edit in `chatbot_flask.py` is the blueprint registration in Task 1.
- Existing response fields of `api_live_chat`, `api_live_syna` and `api_live_chat_history` stay. New fields are added only.
- `window.openSynaChat()` called with no arguments must behave exactly as today. It has 4 callers.
- Copy is fixed, use these exact strings:
  - `LiveSyna::REDIRECT` = `Syna hỗ trợ các sản phẩm trong phiên live này. Nếu bạn đang tìm món khác, mời bạn mở Chat với Syna để được tư vấn thêm nhé!` (today's literal, moved into a constant)
  - `LiveSyna::GENERIC` = `Syna chưa trả lời chắc chắn được câu này. Bạn hỏi thêm chatbot Syna ở góc phải màn hình nhé!`
  - Out-of-session, one product: `Tiếc quá, hôm nay phiên live chưa có {tên}. Nhưng bạn có thể hỏi thêm về sản phẩm này ở chatbot Syna góc phải màn hình nhé!`
  - Out-of-session, several products: `Tiếc quá, hôm nay phiên live chưa có {tên 1}, {tên 2}. Bạn có thể hỏi thêm ở chatbot Syna góc phải màn hình nhé!`
  - UI strings: `SYNA đang trả lời`, `Chờ nhân viên trả lời`, `Chờ trả lời`, `Đã trả lời`, `Trợ lý AI`, `Hỏi chatbot Syna`, `Bạn có phải đang muốn hỏi về sản phẩm này không?`, `Bạn đang muốn hỏi sản phẩm nào?`
- Limits:
  - Answer ≤ 600 characters (guard) and stored reply ≤ 1800 characters (existing).
  - Products sent to the AI: 1 to 15. `ingredients` ≤ 400, `description` ≤ 500, `usage` ≤ 300, `question` ≤ 500 characters.
  - Cache TTL 600 s. Rescue window 6 to 120 s. The asker's own claim window stays 60 s. `LiveSyna::run` slot wait is 35 s.
  - `reply_to_message` holds the first 120 characters.
- Env names and defaults:
  - `LIVE_SYNA_AI_ENABLED=1`, `LIVE_SYNA_HANDOFF_ENABLED=1`
  - `LIVE_SYNA_AI_ENDPOINT` (default: scheme, host and port of `AI_CHAT_ENDPOINT` + `/api/live/syna/answer`)
  - `LIVE_SYNA_AI_TIMEOUT_MS=14000`, `LIVE_SYNA_AI_CONNECT_TIMEOUT_MS=1500`, `LIVE_SYNA_LLM_BUDGET_S=12`
  - Token header `X-Internal-Token` = `SEARCH_INTERNAL_TOKEN`
- PHP tests are standalone scripts. Run each one as `C:/xampp/php/php.exe backend/tests/unit/<File>.php` (exit 0 = pass). **Never** run `backend/tests` in bulk: some scripts write to the real database.
- Python tests must not import `chatbot_service.chatbot_flask` (it loads `.env` with `override=True`). Run pytest with secrets blanked:
  `MONGO_URI= MONGO_DB= MONGO_DB_NAME= REDIS_URL= GOOGLE_API_KEY= GOOGLE_API_KEYS= GROQ_API_KEY= NEO4J_USER= NEO4J_PASSWORD= SEARCH_INTERNAL_TOKEN= HUGGINGFACE_API_KEY= JINA_API_KEY= .venv/Scripts/python.exe -m pytest ai-service-flask/tests/live_syna_service -q -m "not integration"` (Git Bash, repo root)
- Never log question text together with user identity. Never print `.env` values.

## Review Focus

1. A question that names both a session product and an out-of-session product (e.g. `klairs với bioderma cái nào tốt hơn`, with Klairs in session) must go to the AI, not to the handoff. Pinned by a test in Task 3.
2. Folded, diacritic-free slang (`sp ghim con hang k`, `bao nhieu tien`) must still route to the rules. The existing tests stay green and Task 3 adds `routes_slang_price_to_rules`.
3. AI prices written as `259k`, `259.000đ`, `259.000 đ` or `259 nghìn` must be accepted when 259000 is a real price, and `260k` must be rejected. Pinned in Task 2.
4. With Redis absent (`cache = null`), the responder still answers and only skips the cache. Pinned in Task 3 by `works_without_cache`.
5. Legacy chat documents without `ai_state`, `answered`, `reply_to_message` or `chatbot_handoff` must render without errors and show no status label. Pinned in Task 4 by `legacy_doc_defaults`, and handled by the defaults in Task 5.

---

### Task 1: Flask `live_syna_service` endpoint

**Files:**
- Create: `ai-service-flask/live_syna_service/__init__.py`, `prompt.py`, `service.py`, `routes.py`
- Modify: `ai-service-flask/chatbot_service/chatbot_flask.py`. Add a `try/except` block registering `live_syna_bp` directly after the `home_bp` registration block (around line 3404, ~6 lines, the same shape as `home_bp`).
- Test: `ai-service-flask/tests/live_syna_service/conftest.py` (copy the `sys.path` setup of `tests/home_service/conftest.py`), `test_routes.py`, `test_service.py`

**Interfaces:**
- Produces:
  - HTTP `POST /api/live/syna/answer`. Body `{"question": str, "products": [ {id, name, brand, type, price, live_price|null, stock|null, pinned: bool, ingredients, description, usage, origin} ]}`.
  - Responses: 200 `{"ok": true, "answer": str, "product_ids": [str], "took_ms": int}`, or 200 `{"ok": false, "reason": "llm_unavailable"|"invalid_output"}`, 400 `{"error": "invalid_request", "field": str}`, 401 `{"error": "unauthorized"}`.
  - `prompt.build_prompt(question: str, products: list[dict]) -> str`
  - `service.parse_output(text: str) -> dict | None`, returning `{"answer": str, "product_ids": list[str]}`
  - `service.LiveSynaService(llm_provider: Callable[[], list] | None = None, budget_s: float | None = None)` with `.answer(question: str, products: list[dict]) -> dict`
  - `service.get_default_service() -> LiveSynaService` (module singleton, monkeypatched in tests)
  - `routes.live_syna_bp`, `routes.validate_request(payload) -> tuple[str, list[dict]]`. Raises `search_service.schemas.ValidationError` (with `.field`).

- [ ] **Step 1: Write failing tests**

`test_routes.py` uses the `make_client` fixture pattern of `tests/home_service/test_home_routes.py`, with `monkeypatch.setattr(config, "INTERNAL_TOKEN", TOKEN)` and `monkeypatch.setattr(routes, "get_default_service", lambda: fake)`:
- `test_unauthorized_without_token`: no header → 401.
- `test_rejects_empty_question`: `{"question": "  ", "products": [P]}` → 400, `field == "question"`.
- `test_rejects_no_products` → 400 `products`. `test_rejects_16_products` → 400 `products`.
- `test_rejects_long_question`: 501 characters → 400 `question`.
- `test_ok_passes_through`: a fake service returns `{"ok": True, "answer": "A", "product_ids": ["103"], "took_ms": 5}` → 200, same JSON.
- `test_service_exception_is_ok_false`: the fake raises → 200 `{"ok": False, "reason": "llm_unavailable"}`, and the body has no `detail`.
- `test_truncates_long_fields`: `ingredients` of 2000 characters reaches the service at ≤ 400 characters.

`test_service.py`:
- `test_parse_plain_json`: `'{"answer":"Chào","product_ids":["1"]}'` → `{"answer":"Chào","product_ids":["1"]}`.
- `test_parse_fenced_json`: the same text wrapped in ```` ```json ... ``` ```` → the same dict.
- `test_parse_garbage_returns_none`: `"xin chào"` → `None`. `test_parse_missing_answer_returns_none`.
- `test_falls_through_to_second_llm`: the first fake LLM raises, the second returns valid JSON → `ok True`, answer from the second.
- `test_all_llms_fail`: → `{"ok": False, "reason": "llm_unavailable"}`.
- `test_invalid_output`: the LLM returns non-JSON → `{"ok": False, "reason": "invalid_output"}`.
- `test_prompt_contains_grounding`: `build_prompt("hợp da dầu không", [P])` contains the question, `P["name"]`, `259.000 đ` (for `live_price` 259000), `Chỉ dùng dữ liệu`, `Syna chưa có thông tin này`, and `JSON`.

A fake LLM is an object with `.invoke(messages)` that returns an object with `.content` (str).

- [ ] **Step 2: Run, expect FAIL** (module not found). Use the pytest command from Global Constraints.

- [ ] **Step 3: Implement**
  - `prompt.py`: a Vietnamese prompt containing every rule of spec §5.2 and one product block per product. Prices are formatted `f"{n:,}".replace(",", ".") + " đ"`, and `stock 0` prints as `hết hàng`.
  - `service.py`:
    - The default `llm_provider` lazily does `from chatbot_service import chatbot_flask` and returns `[l for l in chatbot_flask.get_llms() if chatbot_flask._get_llm_cooldown(l) <= time.time()]`.
    - On an exception whose text contains `429`, `RESOURCE_EXHAUSTED` or `quota`, call `chatbot_flask._set_llm_cooldown(llm)` (lazy import, wrapped in `try`).
    - Each `invoke` runs in a `ThreadPoolExecutor(max_workers=1)` with the remaining budget as timeout. The budget comes from `LIVE_SYNA_LLM_BUDGET_S`, default 12.
    - Strip `<think>…</think>`.
  - `routes.py`: auth through `search_service.routes.is_authorized()`, validate, call the service, and catch everything as `llm_unavailable` (log the type name only).
  - Register the blueprint in `chatbot_flask.py`.

- [ ] **Step 4: Run tests, expect PASS.** Also run `.venv/Scripts/python.exe -c "import ast,sys; ast.parse(open('ai-service-flask/chatbot_service/chatbot_flask.py',encoding='utf-8').read())"` and expect no error. Do NOT import `chatbot_flask`.

- [ ] **Step 5: No commit.** List the files you changed.

---

### Task 2: `LiveSynaAiClient`, `LiveSynaGuard`, `SanPham::brandNames()`

**Files:**
- Create: `backend/app/services/LiveSynaAiClient.php`, `backend/app/services/LiveSynaGuard.php`
- Modify: `backend/app/models/SanPham.php`. Add a public `brandNames()` next to `resolveBrandId` (line ~1724).
- Modify: `.env.example`. Add the `LIVE_SYNA_*` keys from Global Constraints, with a short Vietnamese comment, near `AI_CHAT_ENDPOINT`.
- Test: `backend/tests/unit/LiveSynaGuardTest.php`, `backend/tests/unit/LiveSynaAiClientTest.php` (same `$check`/exit-code style as `LiveSynaCustomerQuestionsTest.php`)

**Interfaces:**
- Produces:
  - `LiveSynaAiClient::fromEnv(): ?LiveSynaAiClient`. Returns null when `LIVE_SYNA_AI_ENABLED` ∈ `0,false,off,no`. Reads env the same way as `HomeRecommendClient::fromEnv` (`ss_env` when it exists, else `getenv`).
  - `new LiveSynaAiClient(string $url, string $token, int $timeoutMs = 14000, int $connectTimeoutMs = 1500, ?callable $transport = null)`
  - `LiveSynaAiClient::answer(string $question, array $products): ?array`. Returns `['answer' => string, 'product_ids' => list<string>]`, or null on non-2xx, transport error, bad JSON or `ok !== true`.
  - The transport is `fn(string $url, string $body, array $headers, int $timeoutMs, int $connectTimeoutMs): array{status:int, body:string, error?:string}`, the same contract as `HomeRecommendClient`.
  - `LiveSynaGuard::accept(string $answer, array $productIds, array $products, array $foreignBrands): bool`. `$products` is the list sent to the AI (`id`, `price`, `live_price`). `$foreignBrands` is a list of folded brand names.
  - `LiveSynaGuard::amounts(string $answer): list<int>`
  - `SanPham::brandNames(): list<string>`, the non-empty values of `cachedLookupMap('thuong_hieu')`.

- [ ] **Step 1: Write failing tests**

`LiveSynaGuardTest.php`, with `$P = [['id'=>'103','price'=>380000,'live_price'=>299000], ['id'=>'101','price'=>120000,'live_price'=>null]]` and `$F = ['bioderma','la roche-posay']`:
- `accepts_clean`: `'Serum Klairs hợp da dầu, giá trong phiên 299.000 đ.'`, ids `['103']` → true.
- `accepts_k_suffix`: `'chỉ 299k thôi'` → true. `accepts_nghin`: `'299 nghìn'` → true. `accepts_no_space_d`: `'299.000đ'` → true.
- `rejects_wrong_price`: `'199.000 đ'` → false. `rejects_260k`: `'260k'` → false.
- `rejects_empty` → false. `rejects_601_chars` → false.
- `rejects_foreign_id`: ids `['104']` → false.
- `rejects_url`: `'xem https://x.vn'` → false. `rejects_email`: `'mail a@b.vn'` → false. `rejects_phone`: `'gọi 0901234567'` → false.
- `rejects_foreign_brand`: `'Bioderma cũng tốt'` → false. `ignores_short_brand`: `$F` containing `'ab'` while the answer contains `'ab'` → true.
- `rejects_medical`: `'dùng là chữa khỏi mụn'` → false. `allows_dermatologist`: `'nên gặp bác sĩ da liễu'` → true.
- `amounts_parse`: `amounts('299.000 đ và 120k')` === `[299000, 120000]`.

`LiveSynaAiClientTest.php`, with a fake transport that records its arguments:
- `sends_token_and_url`: the header list contains `X-Internal-Token: T`, and the URL equals the one constructed.
- `returns_answer`: body `{"ok":true,"answer":"A","product_ids":["103"]}` → `['answer'=>'A','product_ids'=>['103']]`.
- `null_on_500`, `null_on_ok_false`, `null_on_bad_json`, `null_on_transport_error` (`status 0, error 'timeout'`).
- `from_env_derives_url`: with `putenv('LIVE_SYNA_AI_ENDPOINT=')` and `putenv('AI_CHAT_ENDPOINT=http://127.0.0.1:5001/api/chat/auto')`, the client URL is `http://127.0.0.1:5001/api/live/syna/answer`. Expose it through a public `url(): string` getter.
- `from_env_disabled`: `putenv('LIVE_SYNA_AI_ENABLED=0')` → `fromEnv() === null`.

- [ ] **Step 2: Run both, expect FAIL.**
- [ ] **Step 3: Implement**
  - Guard: fold with `SupportKnowledge::fold`. The money regex covers `\d{1,3}(?:[.,]\d{3})+|\d+` followed by optional space and `đ|₫|vnđ|vnd|k|nghìn|ngàn|nghin|ngan`, with `k`/`nghìn` × 1000. An amount must equal one of the non-null `price`/`live_price`.
  - Medical phrases (folded): `chan doan, chua khoi, khoi han, ke don, don thuoc, dieu tri benh, thay the thuoc, dac tri`.
  - Brands of length < 3 are skipped.
  - The client uses curl like `HomeRecommendClient::curlPost`.
- [ ] **Step 4: Run both, expect PASS.** `php -l` all changed PHP files.
- [ ] **Step 5: No commit.** List the files you changed.

---

### Task 3: `LiveSynaResponder` routing, handoff, cache

**Files:**
- Create: `backend/app/services/LiveSynaResponder.php`
- Modify: `backend/app/services/LiveSyna.php`. Add `public const REDIRECT` and `public const GENERIC` (exact copy from Global Constraints).
- Modify: `backend/app/controllers/LiveController.php`. In `liveSynaAnswer`, replace the `$redirect` literal with `LiveSyna::REDIRECT`. No other change in this task.
- Test: `backend/tests/unit/LiveSynaResponderTest.php`

**Interfaces:**
- Consumes: the `LiveSynaAiClient::answer`, `LiveSynaGuard::accept` and `SanPham::brandNames` interfaces from Task 2. It also uses `LiveBuyIntent::identify`, `SupportKnowledge::fold`, `SanPham::searchSuggestions`, `findManyByIds` and `getProductStock`.
- Produces:
  - `new LiveSynaResponder(SanPham $catalog, ?LiveSynaAiClient $ai, $cache = null, bool $handoffEnabled = true)`. `$cache` is any object with `command(array $args)`, such as `RedisLite`, or null.
  - `respond(string $room, string $question, array $sessionProducts, array $livePrices, string $pinnedId, callable $ruleAnswer): array{answer:string, handoff:?array, source:string}`
    - `$sessionProducts` is `[id => productDoc]`, **including** sold-out and hidden products.
    - `$livePrices` is `[id => float]`.
    - `$ruleAnswer` is `fn(): string`, today's `liveSynaAnswer`.
    - `source` ∈ `rule|handoff|ai|cache|fallback|generic`.
    - `handoff` is `['products' => list<array{id,name,brand,image_url,detail_url,price}>]` for `handoff`, `['products' => []]` for `generic`, and null otherwise.
  - `LiveSynaResponder::isAdvice(string $folded): bool` (public static, phrase list from spec §5.1)
  - `LiveSynaResponder::aiProducts(array $sessionProducts, array $livePrices, string $pinnedId): list<array>` (public, the payload of spec §5.2)

Routing algorithm (from spec §5.1):

```
folded = fold(question)
advice = isAdvice(folded)
if !advice: r = ruleAnswer(); if r !== LiveSyna::REDIRECT → {r, null, 'rule'}
named = LiveBuyIntent::identify(question, sessionProducts)
if handoffEnabled && named.status === 'none':
    foreign = offSession(question, sessionProducts)       // spec §5.3, ≤3, distinctive-token rule
    if foreign → {Tiếc quá… copy, ['products'=>foreign], 'handoff'}
if ai !== null:
    payload = aiProducts(...); key = cache key (spec §5.10)
    hit = cache GET → {hit, null, 'cache'}
    res = ai->answer(question, payload)
    if res && LiveSynaGuard::accept(res.answer, res.product_ids, payload, foreignBrands) → cache SET EX 600; {res.answer, null, 'ai'}
fallback = r ?? ruleAnswer()
fallback === LiveSyna::REDIRECT → {LiveSyna::GENERIC, ['products'=>[]], 'generic'} if ai !== null else {REDIRECT, null, 'rule'}
else → {fallback, null, advice ? 'fallback' : 'rule'}
```

`foreignBrands` = folded `catalog->brandNames()` minus the folded `thuong_hieu` of the session products. `detail_url` = `(defined('BASE_URL') ? BASE_URL : '') . '/index.php?r=chitiet&id=' . rawurlencode(id)`. `image_url` comes from `resolve_image_url((string)link_hinh_anh)` when that function exists, else the raw value.

- [ ] **Step 1: Write failing tests**

Use a fake catalog subclassing `SanPham` (pattern: `LiveSynaCustomerCatalog` in `LiveSynaCustomerQuestionsTest.php`). Session items are `101` Hada Labo, `103` Klairs (pinned, live 299000) and `105` CeraVe (stock 0). The foreign item is `104` Bioderma. The fake has `searchSuggestions` (returns `104` when the query contains `bioderma`, returns foreign sunscreens `201`, `202` for `kem chong nang`, else `[]`) and `brandNames()` (`['Hada Labo','Klairs','CeraVe','Bioderma','La Roche-Posay']`). The fake AI is a subclass of `LiveSynaAiClient` overriding `answer()`, with a call counter and a programmable return. The fake cache holds an array and supports `GET` and `SET key val EX ttl`. Tests:
- `rule_for_list` (TC02): `phiên live có những sản phẩm nào` with a rule fake returning `LIST` → source `rule`, AI calls 0.
- `rule_for_pinned_price` (TC03): `sp ghim giá bao nhiêu` → `rule`.
- `routes_slang_price_to_rules`: `klairs bao nhieu tien` → `rule`.
- `ai_for_advice` (TC07): `da dầu mụn dùng klairs được không` → `ai`, answer = fake answer, calls 1.
- `ai_for_compare` (TC08): `klairs với hada labo khác gì` → `ai`.
- `ai_for_advice_with_price` (TC41): `klairs giá bao nhiêu, có hợp da dầu không` → `ai`.
- `ai_for_off_topic` (TC14): `hôm nay trời đẹp ha` (rule returns REDIRECT, search empty) → `ai`.
- `handoff_single` (TC10): `có bioderma không` → `handoff`, the answer starts with `Tiếc quá, hôm nay phiên live chưa có Nước tẩy trang Bioderma`, `handoff.products[0].id === '104'`, `detail_url` ends with `r=chitiet&id=104`, `price === 420000`, AI calls 0.
- `handoff_many` (TC11): the search returns 3 foreign items of one brand → the answer names ≤ 3 products, `count(handoff.products) <= 3`.
- `category_not_handoff` (TC38): `kem chống nắng nào` with the rule fake returning `CATEGORY` → `rule`, no handoff.
- `mixed_session_and_foreign_goes_ai` (Review Focus 1): `klairs với bioderma cái nào tốt hơn` → `ai`.
- `sold_out_session_product_not_handoff` (TC37): `cerave có hợp da dầu không` → `ai`, and the payload item `105` has `stock === 0`.
- `fallback_when_ai_null_result` (TC15): the AI returns null, the rule fake returns `MO_TA` → `fallback`, answer `MO_TA`.
- `generic_when_fallback_is_redirect` (TC15b): the AI returns null and the rule returns `LiveSyna::REDIRECT` → `generic`, answer `LiveSyna::GENERIC`, `handoff === ['products'=>[]]`.
- `guard_rejects_price` (TC16), `guard_rejects_brand` (TC17), `guard_rejects_id` (TC18), `guard_rejects_medical` (TC39) → `fallback`.
- `cache_hit` (TC19): the same question twice → AI calls 1, second source `cache`.
- `cache_invalidates_on_price` (TC20): change `livePrices['103']` → AI calls 2.
- `works_without_cache` (Review Focus 4): cache null → `ai`.
- `ai_disabled_keeps_old_behavior` (TC34): AI null → `da dầu mụn dùng klairs được không` returns the rule answer with source `rule`/`fallback`, and the REDIRECT case returns REDIRECT with source `rule`.
- `handoff_disabled`: `handoffEnabled=false` and `có bioderma không` → never `handoff`.
- `payload_limits`: `aiProducts` truncates `ingredients` to 400, `description` to 500, `usage` to 300, at most 15 items, and sets `pinned` true only for `103`.

Re-run the existing `LiveSynaCustomerQuestionsTest.php` and `live_syna_scope_test.php`: they must still pass (REDIRECT copy unchanged).

- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement `LiveSynaResponder`.**
  - For the off-session lookup string, strip `@syna` and the same stop-word list that `liveSynaAnswer` uses for `$lookup`, plus the advice phrases. Skip if shorter than 3 characters.
  - Common words (not distinctive): `kem chong nang serum sua rua mat duong toner nuoc tay trang tinh chat mask lotion gel cream cho phien live mon nao san pham`.
  - The cache key uses `json_encode` of the payload with `JSON_UNESCAPED_UNICODE`.
- [ ] **Step 4: Run the new test and the two existing ones, expect PASS.** `php -l` the changed files.
- [ ] **Step 5: No commit.** List the files you changed.

---

### Task 4: Question state, rescue, Q&A query, controller wiring

**Files:**
- Modify: `backend/app/models/PhienLive.php`: `claimSyna` (line ~592), `getLichSuChat` (line ~637), new `setAiState` and `markAnswered`.
- Modify: `backend/app/services/LiveSyna.php`. Change the `run()` slot wait `18` → `35`, and add the pure helpers below.
- Modify: `backend/app/controllers/LiveController.php`: `publicLiveChat` (~1225), `apiLiveChat` (~1281), `apiLiveSyna` (~1365).
- Test: `backend/tests/unit/LiveChatQaStateTest.php` (new, using in-memory fake collections; copy the `FakeMatcher` pattern of `live_pin_queue_test.php` and add `findOneAndUpdate` with `$set`/`$unset`, plus `updateOne` with `$set`). Also update `live_pin_queue_test.php` assertions D13 and D20 **only if** they fail because the Q&A mode now includes replies. Their fixtures contain no replies, so they should keep passing.

**Interfaces:**
- Consumes: `LiveSynaResponder::respond` (Task 3), `LiveSynaAiClient::fromEnv` (Task 2), `LiveSyna::GENERIC`.
- Produces (fields that Task 5 reads):
  - `PhienLive::claimSyna(string $room, string $id, string $owner, bool $rescue = false): ?array`
    - Normal mode: `ai_owner` matches, `ai_pending` true, `timestamp_ms >= now-60s`.
    - Rescue mode: no owner check, `ai_pending` true, `now-120s <= timestamp_ms <= now-6s`.
    - Both modes `$unset ai_pending` and `$set ['ai_state' => 'answering', 'ai_claimed_at' => ms]`.
  - `PhienLive::setAiState(string $room, string $id, string $state): bool`
  - `PhienLive::markAnswered(string $room, string $id, bool $bySyna = false): bool`. Sets `answered: true`, plus `ai_state: 'answered'` when `$bySyna`.
  - `getLichSuChat` items gain `ai_state` (string, default `''`), `answered` (bool), `reply_to_message` (string), `chatbot_handoff` (array|null). In `qa` mode it also returns the documents whose `reply_to` ∈ the returned question ids (one `$in` query, limit 200, `hidden != true`). The result stays sorted by `timestamp_ms` ascending.
  - `publicLiveChat` returns the same 4 new keys.
  - `LiveSyna::replyFlags(?array $parent, string $senderType, string $message): array{is_question: ?bool, mark_answered: bool, reply_to_message: string}`. `is_question` is `false` when the parent `is_question`, else null (meaning: keep the default rule). `mark_answered` is true when the parent `is_question` and `$senderType` ∈ `admin|streamer|employee`. `reply_to_message` is `mb_substr(parent.message, 0, 120)`.
  - `LiveSyna::canRescue(array $access): bool`. True when `$access['moderate']` or `$access['publish']`.
  - `api_live_syna` accepts `rescue=1`. Without permission it returns 403 `{ok:false, ai_status:'forbidden'}`.

Controller wiring (spec §5.5 to §5.7):
- `apiLiveChat`:
  - A pending doc gets `'ai_state' => 'pending'`.
  - When `$parent` exists, apply `replyFlags`: set `reply_to_message`, override `is_question` when the result is not null, and after the save call `markAnswered($room, $replyTo)` when `mark_answered`.
- `apiLiveSyna`:
  - Call `ignore_user_abort(true)` first.
  - Read `$rescue = ($_POST['rescue'] ?? '') === '1'`. If rescuing and `!LiveSyna::canRescue($this->liveAudience($live))` → 403.
  - Claim with `claimSyna($room, $id, $owner, $rescue)`.
  - Inside the closure:
    - `$sessionProducts = $catalog->findManyByIds($job['live_product_ids'])`, **without** the availability filter.
    - `$liveProducts` = filtered as today, for `liveBuyReply`.
    - After `liveBuyReply`, call `(new LiveSynaResponder($catalog, LiveSynaAiClient::fromEnv(), RedisLite::shared(), <LIVE_SYNA_HANDOFF_ENABLED != 0>))->respond($room, (string)$job['ai_question'], $sessionProducts, $job['live_offer_prices'], (string)($job['ai_pinned_id'] ?? ''), fn() => $this->liveSynaAnswer($catalog, $job))`.
    - Keep `handoff` in a by-ref variable, like `$buyOffer`.
  - The saved Syna reply adds `'reply_to_message' => mb_substr((string)$job['message'], 0, 120)` and `'chatbot_handoff' => $handoff` when non-null.
  - After a successful save, call `markAnswered($room, $id, true)`.
  - For any final status other than `answered` after a successful claim, call `setAiState($room, $id, 'failed')`.

- [ ] **Step 1: Write failing tests** in `LiveChatQaStateTest.php`:
- `claim_owner_ok`: a doc with `ai_pending` and owner `o1`, `ts = now-2s` → `claimSyna(room, id, 'o1')` returns the doc, and the stored `ai_state === 'answering'`.
- `claim_twice_null` (TC23): the second claim (owner or rescue) → null.
- `rescue_too_fresh_null`: `ts = now-3s`, rescue → null. `rescue_ok`: `ts = now-10s`, a different owner, rescue → doc. `rescue_too_old_null`: `ts = now-130s` → null.
- `owner_window_60`: `ts = now-70s`, owner claim → null.
- `set_state_failed` (TC31/TC32): `setAiState(...,'failed')` → stored `failed`.
- `mark_answered_by_syna`: → `answered` true and `ai_state` `answered`.
- `qa_includes_replies` (TC30): questions q1, q2, a reply r1→q1, an unrelated chat c1 → in `qa` mode ids `[q1, r1, q2]` in ts order (c1 absent).
- `legacy_doc_defaults` (Review Focus 5): a doc without the new fields → `ai_state ''`, `answered false`, `reply_to_message ''`, `chatbot_handoff null`.
- `reply_flags_staff_marks` (TC28): `replyFlags(['is_question'=>true,'message'=>str_repeat('a',200)], 'employee', 'ok')` → `mark_answered` true, `is_question` false, `reply_to_message` length 120.
- `reply_flags_customer_no_mark` (TC29): sender `customer` → `mark_answered` false.
- `reply_flags_question_reply_not_question` (TC40): sender `employee`, message `Bạn dùng buổi tối nhé?` → `is_question` false.
- `reply_flags_reply_to_syna_keeps_default`: a parent without `is_question` → `is_question` null.
- `can_rescue` (TC24): `['moderate'=>false,'publish'=>false]` → false. `['moderate'=>true]` → true.

- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement** the model methods, the helpers and the controller wiring above. Then `php -l` `LiveController.php`, `PhienLive.php` and `LiveSyna.php`.
- [ ] **Step 4: Run** `LiveChatQaStateTest.php`, `live_pin_queue_test.php`, `live_logic_test.php`, `LiveSynaCustomerQuestionsTest.php`, `live_syna_scope_test.php`, `LiveBuyIntentTest.php`, `LiveBuyOfferVisibilityTest.php`, `live_studio_contract_test.php`, `LiveAudienceTest.php`, `LiveSynaResponderTest.php`. All must PASS (TC36).
- [ ] **Step 5: No commit.** List the files you changed.

---

### Task 5: Live chat UI (quotes, typing, Q&A cards, handoff button, rescue loop)

**Files:**
- Modify: `frontend/public/assets/js/live-commerce.js`: `renderMessage` (~308), `loadChat` (~398), the interval area (~1560).
- Modify: `frontend/views/live.php`: CSS in the existing `<style>` block only, next to `.ss-live-syna-target` (~159).

**Interfaces:**
- Consumes: the history items' fields `id`, `ts`, `is_ai`, `sender_type`, `sender_name`, `is_question`, `reply_to`, `reply_to_sender_name`, `reply_to_message`, `ai_state`, `answered`, `chatbot_handoff` (Task 4). The history response field `server_time_ms`. `window.openSynaChat(context?)` (Task 6). `api_live_syna` with `rescue: '1'` (Task 4).
- Produces: DOM hooks `data-message-id` on every `.ss-message`, plus the classes `.ss-reply-quote` (button), `.ss-message--flash`, `.ss-syna-typing`, `.ss-qa-card`, `.ss-qa-answers`, `.ss-qa-status`, `.ss-qa-status--waiting|--typing|--done`, `.ss-syna-handoff`.

Behaviour (spec §5.5, §5.7, §5.8):
- **Time:** `serverNow = Date.now() + offset`, where `offset = result.server_time_ms - Date.now()` is updated on every history load.
- **Role label:** `ai` → `Trợ lý AI`. All other labels stay unchanged.
- **Quote:** when `message.reply_to` is set, render a `button.ss-reply-quote` with `<strong>` holding the name (`reply_to_sender_name` || original sender || `Khách`) and a `<span>` holding the text (the original message if loaded, else `reply_to_message`, else `Tin nhắn đã ẩn`). Set `aria-label="Xem câu hỏi của {tên}"`.
  - On click, if `chat.querySelector('[data-message-id="'+CSS.escape(id)+'"]')` exists, call `scrollIntoView({block:'center',behavior:'smooth'})` and add `.ss-message--flash` for 1500 ms. Otherwise toggle `.is-expanded` on the quote.
  - Remove the old `small` line and `.ss-live-syna-target`.
- **Handoff:** when `message.is_ai && message.chatbot_handoff`, add a button `Hỏi chatbot Syna` (`.ss-syna-handoff`). On click: `window.openSynaChat?.(products.length ? {products} : undefined)`. The old text-matching `Chat với Syna` button renders only when there is no `chatbot_handoff`.
- **Answered:** a question is answered when `answered`, or when the loaded list holds a reply to it with `is_ai` or `sender_type` ∈ `admin|streamer|employee`.
- **Typing:** under a question with `ai_state` ∈ `pending|answering`, not answered, and age < 60000 ms, show `div.ss-syna-typing` with `SYNA đang trả lời` and three dot spans.
- **Waiting:** when `ai_state === 'failed'`, or answering/pending with age ≥ 60000, and not answered, show the label `Chờ nhân viên trả lời`. This applies in all modes.
- **Q&A mode:** `mode === 'qa'` renders one `.ss-qa-card` per question in ts order. Each card holds the question element, a `.ss-qa-status` pill (`Chờ trả lời` / `SYNA đang trả lời…` / `Đã trả lời`) and `.ss-qa-answers` with the replies sorted by ts. Replies are not rendered at the top level. Pinned sorting applies only outside qa.
- **Rescue loop:** when `studio || moderator`, after each successful history load, pick the oldest question with `ai_state === 'pending'` and age between 6000 and 120000 ms that is not in a `rescuing` Set.
  - Call `json('api_live_syna', {}, {message_id: id, rescue: '1'})` and keep only one in flight per tab.
  - On `ok`, run `loadChat()` and `broadcastChatUpdate()`.
  - Always remove the id from the Set after 130 s, so it is not retried forever.
- **CSS:**
  - Quote: left border `3px solid #15704a`, background `#eef7f1`, radius 8px.
  - Flash: a 1.5 s background keyframe.
  - Three-dot bounce, disabled under `prefers-reduced-motion`.
  - Q&A card spacing and status pill colours: waiting `#fff4e5/#8a5300`, typing `#e8f5ec/#155c3b`, done `#e7f0ff/#1d4ed8`.
  - Reuse the existing font sizes.

- [ ] **Step 1:** Implement the behaviour above.
- [ ] **Step 2:** Run `node --check frontend/public/assets/js/live-commerce.js` → no output. Run `C:/xampp/php/php.exe -l frontend/views/live.php` → `No syntax errors`.
- [ ] **Step 3:** Run `C:/xampp/php/php.exe backend/tests/unit/live_studio_contract_test.php` → PASS (it checks studio DOM ids).
- [ ] **Step 4: No commit.** List the files you changed. (Behaviour is verified in Task 7, E2E.)

---

### Task 6: Chat widget `openSynaChat(context)`

**Files:**
- Modify: `frontend/views/components/ai_chat_widget.php`. Change the `window.openSynaChat` definition (~3562) and add one branch to the click handler next to the `quicksend:` branch (~3349).

**Interfaces:**
- Consumes: the `context = {products: [{id, name, brand, image_url, detail_url, price}]}` shape produced by Task 3 and passed by Task 5. The widget's own `openWidget`, `addMessage`, `renderProductCards` and `quicksend:` handling.
- Produces: `window.openSynaChat(context?)`.

Behaviour (spec §5.4):
- No context, or an empty `products` array → `openWidget()` only (today's behaviour).
- **One product:**
  - Call `openWidget()`, then `addMessage({role:'assistant', id:'live-handoff-'+id+'-'+Date.now(), content, products:[p]})`.
  - `content` = `Bạn có phải đang muốn hỏi về sản phẩm này không?` followed by 3 chips: `[Kiểm tra xuất xứ](quicksend:<enc('Xuất xứ của '+name+' là ở đâu?')>)`, `[Có hợp da tôi không?](quicksend:<enc(name+' có hợp với da của tôi không?')>)`, `[Gợi ý routine](quicksend:<enc('Gợi ý routine có dùng '+name+' cho tôi')>)`.
  - `enc` = `encodeURIComponent`.
  - **Verify** that `formatMarkdown` turns `quicksend:` links into `.ai-chat-quick-btn` chips for an assistant message without `intent_mode`. If it does not, render the chips the same way the `STORE_SUPPORT` branch does, but without its `📘 Thông tin chính thức` banner.
- **2 to 3 products:**
  - One local assistant message `Bạn đang muốn hỏi sản phẩm nào?` with the cards and one chip per product `[Hỏi về <name ≤ 40 characters>](livepick:<index>)`.
  - Keep the products in a closure variable `liveHandoffProducts`.
  - The click handler branch `href.indexOf('livepick:') === 0` → `preventDefault`, then show the one-product message for `liveHandoffProducts[index]` locally.
- Strip `[ ] ( )` from names used inside markdown labels.
- **Dedupe:** the same product id opened again within 60000 ms → `openWidget()` only.
- No network request is made until a chip that sends a message is clicked (TC12).

- [ ] **Step 1:** Implement.
- [ ] **Step 2:** Run `C:/xampp/php/php.exe -l frontend/views/components/ai_chat_widget.php` → `No syntax errors`.
- [ ] **Step 3: No commit.** List the files you changed. (Verified in Task 7, TC12 and TC13.)

---

### Task 7: Verification against the 41-case table

**Files:**
- Create: `e2e/live-syna-qa.e2e.cjs`. Reuse the setup of `e2e/live-acceptance.e2e.cjs` and `e2e/live-acceptance-fixture.php` (test accounts per `.claude/skills/e2e/SKILL.md`, credentials read from env and never printed).
- Create: `update_live_syna_qa.md` at the repo root (Vietnamese, the report for the user).

- [ ] **Step 1:** Re-run every PHP unit test listed in Task 4 Step 4, plus `LiveSynaGuardTest.php` and `LiveSynaAiClientTest.php`, and the pytest command. Record PASS or FAIL per file.
- [ ] **Step 2:** Make sure the Flask service on 5001 has the new route: `curl -s -o /dev/null -w "%{http_code}" -X POST http://127.0.0.1:5001/api/live/syna/answer` → `401` or `400`, not `404`. A `404` means Flask needs a restart: ask the user before restarting it.
- [ ] **Step 3:** E2E on localhost, against a live session prepared by the fixture with 3 deal products. Syna is on. Customer A and customer B use separate browser contexts, and the admin uses the studio. Cover TC01, TC02, TC03, TC06 (card shown to A only), TC07, TC08, TC09, TC10, TC11, TC12 (no `/api/chat` request before a chip click), TC13, TC14, TC15 (with `LIVE_SYNA_AI_ENDPOINT` pointed at a closed port for that case only, or the case marked NOT RUN with the reason), TC21, TC22, TC25, TC26, TC28, TC30, TC31, TC33, TC40 and TC41. The fixture must clean up the chats and the session it creates.
- [ ] **Step 4:** Write `update_live_syna_qa.md`:
  - Changed files.
  - A table TC01 to TC41 with PASS, FAIL or NOT RUN, plus the reason for each NOT RUN.
  - Commands run.
  - Env keys added.
  - Known risks.
  - The commit split (which hunks belong to this feature, which belong to the rerun work).
- [ ] **Step 5:** Run `git diff --check` and `node .gitnexus/run.cjs detect-changes --scope all --repo .`, and record both outputs in the report. No commit: the user decides.
