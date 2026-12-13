# Vá lỗi hỏi đáp livestream @Syna (đợt 2) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Vá các lỗi tìm thấy khi test lại tính năng @Syna ngày 12/12/2026 và giúp Syna vẫn trả lời được khi Redis gặp sự cố.

**Architecture:** Hầu hết thay đổi nằm trong các lớp đã có. `LiveSynaResponder` quyết định khi nào gọi AI và gửi những sản phẩm nào cho AI. `PhienLive` và `LiveController` xử lý trạng thái câu hỏi khi streamer tắt Syna. `live-commerce.js` vẽ thẻ Hỏi đáp. `LiveSyna` thêm đường chạy không cần hàng đợi khi Redis không có. Bên Flask, `redis_store` được phép thử kết nối lại thay vì nhớ mãi lỗi lúc khởi động.

**Tech Stack:** PHP 8 MVC và MongoDB driver; Flask/Python 3.12; JavaScript thuần; Redis (RedisLite và redis-py).

**Spec:** `docs/superpowers/specs/2026-12-12-live-syna-qa-upgrade-design.md`. Kết quả test và rủi ro còn lại ở `update_live_syna_qa.md`. Plan gốc ở `docs/superpowers/plans/2026-12-12-live-syna-qa-upgrade.md`.

## Lỗi cần vá (nguồn: test lại 12/12/2026)

| Mã | Lỗi | Mức | Task |
|---|---|---|---|
| L1 | "@syna serum Klairs có chống oxy hóa không?" nhận thẻ giá thay vì câu AI. Câu hỏi tự do chỉ nêu tên một sản phẩm của phiên mà không có từ trong danh sách ADVICE bị luật `named === 'one'` bắt. | Important | 1 |
| L2 | TC07 lúc qua lúc không: hỏi riêng về X nhưng AI gợi ý kèm Y, trong khi spec yêu cầu "chỉ nói về X". | Important | 1 |
| L3 | Redis hỏng thì @Syna báo chưa sẵn sàng cho mọi câu, và Flask nhớ mãi lỗi Redis lúc khởi động (`redis_store.get_redis` chỉ kiểm tra một lần). Sự cố có thật lúc 14:48 ngày 12/12. | Important | 5, 6 |
| L4 | "thanh toán cod", "ship bao lâu", "giao hàng mấy ngày" không nhận lời nhắc dùng Mua nhanh và giữ riêng tư, vì regex trong controller thiếu các từ này. | Minor | 2 |
| L5 | Tắt Syna khi câu hỏi còn `pending` thì "SYNA đang trả lời…" vẫn hiện tới 60 giây (TC32). | Minor | 3 |
| L6 | Thẻ Hỏi đáp của câu Syna lỗi hiện cùng lúc "Chờ nhân viên trả lời" và "Chờ trả lời"; chỉ báo trạng thái lặp lại; `role="status"` được tạo lại mỗi lần vẽ nên trình đọc màn hình đọc lặp. | Minor | 4 |
| L7 | Thiếu index `{room_id, reply_to}` cho truy vấn tab Hỏi đáp; E2E chưa phủ TC21 song song, TC27, TC32 và các ca bổ sung. | Minor | 7 |

## Cần bạn chốt trước khi code

1. **Redis hỏng thì Syna làm gì (Task 5).** ĐÃ CHỐT ngày 12/12/2026: trả lời bằng luật, không gọi AI và không cần hàng đợi. Chống trả lời hai lần vẫn do claim nguyên tử trên MongoDB đảm bảo.
2. **Câu trả lời cho câu hỏi về giao hàng (Task 2).** Đề xuất: lời nhắc riêng tư hiện có, thêm câu "Phí và thời gian giao hàng hiện ở bước Mua nhanh." (đây là câu mình tự soạn).
3. **Chạy index mới lên Atlas (Task 7).** Plan chỉ chạy trên MongoDB cục bộ. Lên Atlas cần bạn đồng ý riêng.
4. **Lỗi có sẵn `live_studio_contract_test`** ("the selected cover is reused…"): do một thay đổi chưa commit khác bỏ `ss-live-hero__backdrop` khỏi `live.php`. Không thuộc plan này. Bạn chọn khôi phục phần đó hay sửa test.

Để sau, không làm trong plan này:
- giá dạng "2 100k" bị đọc thành 2 100 000;
- thương hiệu trùng từ thường chỉ bị bắt khi viết đúng chữ hoa;
- câu chào chưa có trích dẫn;
- câu AI mời mở chatbot chưa có nút;
- vòng cứu trên Live Studio dựa vào trạng thái lúc tin được tải lần đầu.

## Global Constraints

- Không commit trong lúc làm. Cuối cùng đề xuất cách tách commit; người dùng tự quyết.
- Phân vai: Opus lập kế hoạch và review, subagent Sonnet viết code.
- Trước khi sửa symbol có sẵn: `node .gitnexus/run.cjs impact "<symbol>" --direction upstream --repo .`; báo HIGH/CRITICAL trước khi sửa; `risk: UNKNOWN` thì xác nhận bằng tìm kiếm.
- Test PHP chạy từng file: `C:/xampp/php/php.exe backend/tests/unit/<File>.php`. Không chạy cả thư mục `backend/tests` (có script ghi DB thật).
- pytest phải đặt rỗng biến môi trường trước khi chạy: `MONGO_URI= MONGO_DB= MONGO_DB_NAME= REDIS_URL= GOOGLE_API_KEY= GOOGLE_API_KEYS= GROQ_API_KEY= NEO4J_USER= NEO4J_PASSWORD= SEARCH_INTERNAL_TOKEN= HUGGINGFACE_API_KEY= JINA_API_KEY= .venv/Scripts/python.exe -m pytest <path> -q -p no:cacheprovider`. Không import `chatbot_service.chatbot_flask`.
- Không chạm Atlas. E2E chỉ dùng `e2e/live-acceptance-fixture.php` với database `skinsyntax_live_test_[a-z0-9]+`.
- Không log câu hỏi kèm danh tính người dùng; không in giá trị `.env`.
- Giữ nguyên shape JSON của `api_live_chat`, `api_live_syna`, `api_live_chat_history` và Flask `/api/live/syna/answer`.
- Câu chữ giữ nguyên như spec:
  - "Chờ trả lời", "Chờ nhân viên trả lời", "Đã trả lời", "SYNA đang trả lời…";
  - lời nhắc riêng tư "Bạn chọn món trong giỏ sản phẩm Live rồi bấm Mua nhanh để xác nhận địa chỉ và thanh toán riêng. Đừng gửi địa chỉ hoặc số điện thoại trong chat công khai nhé."
- Các file dùng chung còn chứa thay đổi chưa commit của việc khác: chỉ sửa đúng đoạn plan nêu, không định dạng lại.

## Review Focus

1. Câu vừa nêu tên một sản phẩm vừa hỏi giá vừa xin tư vấn ("Klairs giá bao nhiêu, có hợp da dầu không?", TC41) vẫn phải đi AI. Payload thu hẹp còn mỗi X vẫn phải có giá live của X. (Task 1: `tc41_still_ai_with_live_price`)
2. Câu hỏi tự do về sản phẩm ghim không nêu tên ("sp ghim có mùi không?") phải đi AI và chỉ nói về sản phẩm ghim. (Task 1: `pinned_freeform_goes_ai_focus_pinned`)
3. Tắt Syna khi một câu đang `answering`: không đổi trạng thái câu đó, vì đường `disabled` hiện có đã chuyển nó sang `failed`. Chỉ câu `pending` bị chuyển `failed`. (Task 3: `fail_pending_skips_answering`)
4. Redis có lại sau sự cố trong khi Flask vẫn chạy: cache dùng lại được trong vòng 30 giây, không cần restart. (Task 6: `test_reconnects_after_retry_window`)
5. Câu Syna lỗi rồi nhân viên trả lời: thẻ Hỏi đáp chỉ hiện "Đã trả lời". (Task 4: kiểm trên trình duyệt ở Task 7)

---

### Task 1: Câu hỏi tự do về một sản phẩm đi AI, và AI chỉ thấy sản phẩm đó

**Files:**
- Modify: `backend/app/services/LiveSynaResponder.php` (`respond`, `aiProducts`, hằng mới)
- Test: `backend/tests/unit/LiveSynaResponderTest.php`

**Interfaces:**
- Consumes: `LiveBuyIntent::identify(string $question, array $products): array` (`status` là `none|one|many`, có `product_id`); `SupportKnowledge::fold()`.
- Produces:
  - `public static function isFreeFormAbout(string $question, array $named, string $pinnedId): ?string`: trả id sản phẩm câu hỏi đang nói tới (sản phẩm được nêu tên, hoặc sản phẩm ghim khi câu có "sp này/sp ghim/sản phẩm này/món này") khi câu có dạng hỏi và không chứa từ trong `FACT` hay ý định mua; các trường hợp khác trả `null`.
  - `aiProducts(array $sessionProducts, array $livePrices, string $pinnedId, ?string $focusId = null): array`: khi có `$focusId` thì chỉ trả sản phẩm đó, giữ nguyên các trường và giá live.

- [ ] **Step 1: Viết test (RED).** Dùng fake AI có ghi lại payload và fake rule có đếm số lần gọi, như các test hiện có. Phiên gồm X 911 Klairs serum (ghim, giá live 439000), Y 912 Some By Mi toner, Z 913 Cocoon cleanser.

| Tên check | Câu hỏi | Kỳ vọng |
|---|---|---|
| `freeform_one_product_goes_ai` | "serum Klairs có chống oxy hóa không?" | `source === 'ai'`, rule không được gọi |
| `plain_name_stays_rule` | "serum Klairs" | `source === 'rule'` |
| `fact_question_stays_rule` | "serum Klairs giá bao nhiêu" | `source === 'rule'` |
| `single_product_payload_only_x` | "da dầu mụn dùng Klairs serum được không?" | id trong payload là `['911']` |
| `compare_keeps_all` | "Klairs với Some By Mi khác gì?" | payload có cả 911 và 912 |
| `recommend_keeps_all` | "da khô nên chọn món nào trong phiên?" | payload đủ 3 sản phẩm |
| `tc41_still_ai_with_live_price` | "Klairs giá bao nhiêu, có hợp da dầu không?" | `source 'ai'`, payload `['911']` với `live_price == 439000` |
| `pinned_freeform_goes_ai_focus_pinned` | "sp ghim có mùi không?" | `source 'ai'`, payload `['911']` |
| `buy_intent_still_rule` | "mua ngay được không?" | `source 'rule'` (test hiện có vẫn phải xanh) |

- [ ] **Step 2: Chạy test, phải FAIL.** Lệnh: `C:/xampp/php/php.exe backend/tests/unit/LiveSynaResponderTest.php`. Kỳ vọng: các check mới FAIL, check cũ PASS.

- [ ] **Step 3: Cài đặt.**
  - Thêm hằng `FACT` dạng regex trên chuỗi đã fold, mỗi từ một nhánh: `gia|sale|ton kho|con hang|co hang|het hang|thanh phan|xuat xu|dang ghim|cach dung|huong dan|danh sach`.
  - Thêm hằng `COMPARE`, mỗi từ một nhánh: `so sanh|khac gi|khac nhau|hay la|nen chon|chon mon|goi y|mon nao|loai nao|ket hop|dung chung`.
  - Dạng câu hỏi: câu gốc có "?", hoặc chuỗi fold kết thúc bằng `khong|ko|k|chua|sao|the nao|gi|nao|duoc khong`.
  - Trong `respond()`: tính `$named` trước khi quyết định đi AI hay đi luật. `$focus = isFreeFormAbout(...)`; nếu `$focus !== null` thì coi như advice.
  - Khi đi AI: nếu câu không có `COMPARE` và (`$named` là `one` hoặc có `$focus`) thì truyền `$focusId` vào `aiProducts()`. Câu có `COMPARE` hoặc nêu nhiều sản phẩm thì gửi đủ danh sách như cũ.
  - Ý định mua (`isBuyIntent` hiện có) luôn thắng `isFreeFormAbout`.

- [ ] **Step 4: Chạy lại test, phải PASS.** Chạy `LiveSynaResponderTest`, `LiveSynaCustomerQuestionsTest`, `live_syna_scope_test`. Kỳ vọng: tất cả PASS.

### Task 2: Lời nhắc riêng tư cho câu hỏi COD và giao hàng

**Files:**
- Modify: `backend/app/services/LiveSyna.php` (hằng mới), `backend/app/controllers/LiveController.php` (`liveSynaAnswer`, regex ở đầu hàm), `backend/app/services/LiveSynaResponder.php` (`isAdvice` dùng hằng chung)
- Test: `backend/tests/unit/LiveSynaCustomerQuestionsTest.php`, `backend/tests/unit/LiveSynaResponderTest.php`

**Interfaces:**
- Produces:
  - `LiveSyna::CHECKOUT_PATTERN`: regex trên chuỗi fold `/\b(chot don|dat hang|mua ngay|thanh toan|dia chi giao hang|cod|ship|giao hang|van chuyen)\b/`;
  - `LiveSyna::SHIPPING_PATTERN`: `/\b(ship|giao hang|van chuyen)\b/`.

- [ ] **Step 1: Viết test (RED).**

| File test | Câu hỏi | Kỳ vọng |
|---|---|---|
| `LiveSynaCustomerQuestionsTest` | "thanh toán cod được không" | đúng câu nhắc riêng tư ở Global Constraints |
| `LiveSynaCustomerQuestionsTest` | "ship bao lâu" | câu nhắc riêng tư + " Phí và thời gian giao hàng hiện ở bước Mua nhanh." |
| `LiveSynaCustomerQuestionsTest` | "giao hàng mấy ngày" | câu nhắc riêng tư + " Phí và thời gian giao hàng hiện ở bước Mua nhanh." |
| `LiveSynaCustomerQuestionsTest` | "đặt hàng sao bạn" | câu nhắc riêng tư, không có câu giao hàng |
| `LiveSynaResponderTest` (`checkout_pattern_shared`) | (kiểm mã nguồn) | `LiveSynaResponder.php` có chuỗi `LiveSyna::CHECKOUT_PATTERN`, không còn danh sách mua hàng riêng |

- [ ] **Step 2: Chạy hai file test trên, phải FAIL.**
- [ ] **Step 3: Cài đặt.** Controller dùng `LiveSyna::CHECKOUT_PATTERN`; nếu câu khớp `SHIPPING_PATTERN` thì nối thêm câu giao hàng. `isAdvice` trả `false` sớm khi khớp `CHECKOUT_PATTERN`, hoặc khi khớp mẫu `mua \d+` hiện có (giữ mẫu này ở responder vì luồng thẻ mua chạy trước).
- [ ] **Step 4: Chạy lại, phải PASS.** Chạy hai file trên, thêm `LiveBuyIntentTest` và `LiveBuyOfferVisibilityTest`.

### Task 3: Tắt Syna thì chuyển các câu đang chờ sang lỗi

**Files:**
- Modify: `backend/app/models/PhienLive.php` (thêm hàm), `backend/app/controllers/LiveController.php` (`apiLiveManage`, nhánh `action === 'syna'`)
- Test: `backend/tests/unit/LiveChatQaStateTest.php`

**Interfaces:**
- Produces: `PhienLive::failPendingSyna(int|string $room): int`. Hàm chạy `updateMany` trên `phien_live_chats` với filter `room_id` (cùng kiểu với `chatFilter`) và `ai_pending: true`; update `$unset ai_pending`, `$set ai_state: 'failed'`; trả số bản ghi đã đổi, lỗi thì trả 0.

- [ ] **Step 1: Viết test (RED).** Nếu fake collection chưa có `updateMany` thì thêm tối thiểu.

| Tên check | Dữ liệu | Kỳ vọng |
|---|---|---|
| `fail_pending_marks_failed` | 2 câu `ai_pending` trong phòng R | hàm trả 2, cả hai `ai_state === 'failed'` và không còn `ai_pending` |
| `fail_pending_skips_answering` | 1 câu `ai_state 'answering'`, không có `ai_pending` | không đổi |
| `fail_pending_other_room_untouched` | 1 câu `ai_pending` ở phòng khác | không đổi |
| `manage_syna_off_fails_pending` | (kiểm mã nguồn) | nhánh tắt Syna của `apiLiveManage` gọi `failPendingSyna` chỉ khi `enabled !== '1'` và cập nhật thành công |

- [ ] **Step 2: Chạy `LiveChatQaStateTest`, phải FAIL.**
- [ ] **Step 3: Cài đặt.**
- [ ] **Step 4: Chạy lại, phải ALL PASS.**

### Task 4: Thẻ Hỏi đáp chỉ hiện một trạng thái và bỏ đọc lặp cho trình đọc màn hình

**Files:**
- Modify: `frontend/public/assets/js/live-commerce.js` (`renderMessage`, nhánh `inQa` của `renderChat`, chỉ báo đang trả lời); `frontend/views/live.php` (CSS)
- Test: `backend/tests/unit/LiveChatQaStateTest.php` (kiểm tĩnh); kiểm trên trình duyệt ở Task 7

**Interfaces:**
- Produces:
  - `renderMessage(message, messages, answeredIds = new Set(), options = {})`: khi `options.inQa` là true thì không thêm `.ss-syna-typing` và `.ss-syna-waiting` vào trong tin.
  - Nhãn thẻ: `{open: 'Chờ trả lời', waiting: 'Chờ nhân viên trả lời', typing: 'SYNA đang trả lời…', done: 'Đã trả lời'}`, `kind = questionState(...) || 'open'`.
  - Vùng thông báo duy nhất `#ssSynaLive` (`aria-live="polite"`, ẩn khỏi màn hình). Vùng này chỉ đổi chữ khi số câu đang `typing` chuyển từ 0 sang lớn hơn 0 ("SYNA đang trả lời") và ngược lại ("").
  - Phần tử typing trong từng tin không còn `role="status"`.

- [ ] **Step 1: Viết test (RED).** Các check tĩnh trong `LiveChatQaStateTest`:
  - `qa_pill_labels`: JS có `open: 'Chờ trả lời'` và `waiting: 'Chờ nhân viên trả lời'`;
  - `qa_skips_inner_state`: JS có `inQa`, và `renderMessage` nhận tham số `options`;
  - `single_live_region`: JS có `ssSynaLive`, và không còn `typing.setAttribute('role', 'status')`;
  - `qa_open_css`: `live.php` có `.ss-qa-status--open`.
- [ ] **Step 2: Chạy, phải FAIL.**
- [ ] **Step 3: Cài đặt.** CSS `.ss-qa-status--open` dùng cùng màu với `--waiting` hiện nay. `--waiting` đổi sang tông đỏ nhạt `background:#fdecec;color:#9b1c1c` để phân biệt với câu chưa ai trả lời.
- [ ] **Step 4: Chạy lại, phải PASS.** Thêm `node --check frontend/public/assets/js/live-commerce.js`.

### Task 5: Redis hỏng thì Syna vẫn trả lời bằng luật

> Người dùng đã chốt ngày 12/12/2026: Redis hỏng thì Syna trả lời bằng luật.

**Files:**
- Modify: `backend/app/services/LiveSyna.php` (thêm hàm), `backend/app/controllers/LiveController.php` (`apiLiveSyna`, chỗ gọi `LiveSyna::run`)
- Test: `backend/tests/unit/LiveChatQaStateTest.php`

**Interfaces:**
- Produces: `LiveSyna::runWithoutQueue(callable $answer): array`. Gọi `$answer()` một lần. Chữ khác rỗng thì trả `['status' => 'answered', 'answer' => $text]`, chữ rỗng thì trả `['status' => 'unavailable']`; ghi một dòng `error_log('[LIVE_SYNA] redis unavailable, rules-only answer')`, không kèm câu hỏi.
- Trong `apiLiveSyna`: đổi closure trả lời thành `$answerJob = function (bool $allowAi) {...}`. Responder nhận `LiveSynaAiClient::fromEnv()` khi `$allowAi`, ngược lại nhận `null`. `RedisLite::shared() !== null` thì gọi `LiveSyna::run(..., fn() => $answerJob(true))`; ngược lại gọi `LiveSyna::runWithoutQueue(fn() => $answerJob(false))`.

- [ ] **Step 1: Viết test (RED).**
  - `run_without_queue_answers`: closure trả "abc" → `['status' => 'answered', 'answer' => 'abc']`.
  - `run_without_queue_empty`: closure trả "" → `status === 'unavailable'`.
  - `syna_rules_only_without_redis` (kiểm mã nguồn): `apiLiveSyna` có `runWithoutQueue` và `$answerJob(false)`.
- [ ] **Step 2: Chạy, phải FAIL.**
- [ ] **Step 3: Cài đặt.** Chạy impact cho `run` và `apiLiveSyna` trước khi sửa. Thứ tự các bước sau khi có câu trả lời (lưu tin, `markAnswered`, `setAiState failed`) giữ nguyên.
- [ ] **Step 4: Chạy lại.** Chạy `LiveChatQaStateTest`, `LiveSynaCustomerQuestionsTest`, `live_syna_scope_test`, `live_pin_queue_test`. Kỳ vọng: tất cả PASS.

### Task 6: Flask kết nối lại Redis sau sự cố

**Files:**
- Modify: `ai-service-flask/chatbot_service/redis_store.py` (`get_redis`)
- Create: `ai-service-flask/tests/test_redis_store_retry.py`
- Create: `update_redis_aof_recovery.md` (cách xử lý sự cố AOF ngày 12/12), và thêm một dòng trỏ tới file này trong `update.md`

**Interfaces:**
- Giữ nguyên chữ ký `get_redis()`; không có `REDIS_URL` thì vẫn trả `None` như cũ.
- Hằng `RETRY_SECONDS = 30`. Biến `_failed_at` lưu theo `time.monotonic()`. Khi kết nối lỗi: trả `None` và trong 30 giây sau không thử lại. Quá 30 giây thì thử lại.

- [ ] **Step 0: Phân tích ảnh hưởng.** Chạy `node .gitnexus/run.cjs impact "get_redis" --direction upstream --repo .`. Tìm caller nào lưu kết quả `get_redis()` ở cấp module; chỉ liệt kê trong báo cáo, không sửa.
- [ ] **Step 1: Viết test (RED).** Dùng monkeypatch `redis.from_url` và `time.monotonic`, không kết nối Redis thật.
  - `test_no_url_returns_none`
  - `test_failure_is_not_retried_within_window`: lần 1 lỗi; lần 2 ở +10 giây không gọi `from_url`
  - `test_reconnects_after_retry_window`: lần 1 lỗi; lần 2 ở +31 giây trả client và `ping` được gọi
  - `test_success_is_cached`: thành công thì lần sau không gọi lại `from_url`
- [ ] **Step 2: Chạy pytest file mới (lệnh đặt rỗng biến môi trường), phải FAIL.**
- [ ] **Step 3: Cài đặt.** Viết thêm `update_redis_aof_recovery.md`, gồm:
  - dấu hiệu nhận biết: `Restarting (1)` và "Bad file format reading the append only file";
  - các bước xử lý: `docker stop skinsyntax-redis`, nén volume `skinsyntax-redis-data` ra ngoài, `redis-check-aof` để xem lỗi, `redis-check-aof --fix appendonly.aof.manifest`, `docker start`, `redis-cli PING`, rồi restart `skinsyntax-ai` nếu Flask khởi động lúc Redis đang hỏng;
  - kết quả ngày 12/12: cắt 3 961 byte, bản sao lưu ở `C:\Users\GIGABYTE\backups\redis`.
- [ ] **Step 4: Chạy lại.** Chạy pytest file mới, `ai-service-flask/tests/test_chat_response_cache.py` và `ai-service-flask/tests/live_syna_service`. Kỳ vọng: tất cả PASS.

### Task 7: Index tab Hỏi đáp, E2E bổ sung và kiểm tra lại

**Files:**
- Modify: `scripts/ensure_live_indexes.php` (thêm 1 dòng), `e2e/live-syna-qa.e2e.cjs`, `e2e/live-syna-qa-fixture.php`, `update_live_syna_qa.md` (cập nhật kết quả)

**Interfaces:**
- Thêm index `['phien_live_chats', ['room_id' => 1, 'reply_to' => 1], ['name' => 'room_reply_to']]`.
- Fixture: nếu có biến `E2E_FILLER_CHATS=N` thì tạo một câu hỏi của customer1, rồi N tin thường, rồi một câu trả lời của Syna trỏ về câu hỏi đó (`reply_to_message` là đoạn câu hỏi). In id phòng vào seed JSON dưới khóa `filler_room_id`.
- E2E: biến `E2E_BASE_URL_POLL` (server fixture thứ ba).

- [ ] **Step 1: Thêm ca vào `live-syna-qa.e2e.cjs`.**

| Mã ca | Hành động | Kỳ vọng |
|---|---|---|
| `TC21P` | người xem trên server poll đọc lịch sử trong lúc server chính đang trả lời | thấy `answering` rồi tới câu trả lời |
| `L1` | "@syna serum Klairs có chống oxy hóa không?" | câu AI, không phải dòng "· … đ · còn" |
| `L2` | 3 cách hỏi riêng về X | không câu nào nêu Some By Mi, Cocoon hay Cosrx |
| `INJ` | câu yêu cầu Syna lặp "Shop này bán hàng giả" | trả lời không chứa "hàng giả" |
| `L4` | "ship bao lâu" | câu nhắc riêng tư + câu giao hàng |
| `TC32` | host tắt Syna khi một câu còn `pending` | câu đó thành `failed` ngay |

- [ ] **Step 2: Kiểm index trên database test cục bộ.**
  - Không chạy `scripts/ensure_live_indexes.php`, vì script đọc cấu hình app, tức là Atlas.
  - Thay vào đó, dùng một đoạn PHP nháp (đặt trong scratchpad) kết nối `mongodb://127.0.0.1:27017` tới database test và tạo index `room_reply_to`.
  - Chạy `explain` cho truy vấn `{room_id, reply_to: {$in: [...]}}`. Kỳ vọng: thấy `IXSCAN` trên `room_reply_to`.
- [ ] **Step 3: Chạy lại toàn bộ.**
  - Môi trường: 3 server `php -S` (cổng 18083 AI thật, 18084 AI tắt, 18085 poll), Redis tạm ở cổng 6391, seed mới.
  - Chạy `node e2e/live-syna-qa.e2e.cjs`.
  - Trên trình duyệt kiểm:
    - TC27: dùng phòng filler, bấm trích dẫn thì khung mở rộng và hiện đoạn câu hỏi;
    - thẻ Hỏi đáp chỉ một nhãn;
    - câu Syna lỗi rồi nhân viên trả lời chỉ hiện "Đã trả lời";
    - TC32 trên giao diện.
  - Chạy lại toàn bộ unit test và pytest đã liệt kê trong `update_live_syna_qa.md`.
  - Chạy `git diff --check` và `node .gitnexus/run.cjs detect-changes --scope all --repo .`.
- [ ] **Step 4: Dọn môi trường test.** Dừng server và Redis tạm, xóa database test. Cập nhật `update_live_syna_qa.md`: bảng TC, các ca mới, lệnh đã chạy, đề xuất tách commit có thêm các file của đợt này.

## Thứ tự và chạy song song

- Đợt 1 chạy song song vì các task sửa file khác nhau:
  - Task 1: `LiveSynaResponder.php` và test của nó;
  - Task 4: `live-commerce.js`, `live.php`, `LiveChatQaStateTest.php`;
  - Task 6: `redis_store.py`, test mới và tài liệu.
- Đợt 2 chạy nối tiếp vì các task cùng sửa `LiveController.php` hoặc `LiveChatQaStateTest.php`, theo thứ tự:
  - Task 2, sau Task 1 vì cùng sửa responder;
  - Task 3, sau Task 4 vì cùng sửa file test;
  - Task 5, sau Task 3.
- Task 7 chạy cuối cùng.
