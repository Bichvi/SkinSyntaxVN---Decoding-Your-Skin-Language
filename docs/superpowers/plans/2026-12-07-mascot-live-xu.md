# Nhận xu khi tương tác trong livestream mascot Syna — Kế hoạch thực hiện

> **Cách chạy (Opus điều phối, Sonnet code):** phiên chính Opus dùng `superpowers:subagent-driven-development`: mỗi task giao cho một subagent `model: sonnet` mới, kèm nguyên văn "Ràng buộc chung", "Trọng tâm khi review" và đúng task đó (cả khối Interfaces các task trước nó dùng tới). Xong task, Opus đọc diff, tự chạy lại lệnh test của task, rồi commit và giao task kế. Task 1 sửa sổ xu dùng chung nên Opus review từng dòng. Task 7 do Opus tự chạy trên trình duyệt. Subagent không commit, không sửa file ngoài danh sách Files của task; chỗ spec không rõ thì dừng và báo lại.
>
> **Cho người code:** đọc `AGENTS.md` (GitNexus impact trước khi sửa symbol có sẵn, `php -l`, test, `git diff --check`). Không thêm dòng Co-Authored-By.

**Mục tiêu:** Khách nhận xu khi tương tác trong phiên live Syna (nhiệm vụ trong phiên và câu đố popup), trần 100 xu/ngày riêng cho livestream.

**Kiến trúc:** PHP thêm nguồn xu `live` vào `RewardLedger` có sẵn, với trần riêng. Lớp mới `LiveXuService` quyết định hành động nào được bao nhiêu xu và khóa chống trùng. Câu đố lưu trong collection mới `ai_live_quizzes`; AI sinh câu qua endpoint mới trong `ai-service-flask`, PHP gọi qua `SearchRecommendClient` như `/api/label/analyze`.

**Công nghệ:** PHP 8, MongoDB Atlas, `mongodb/mongodb`, Flask + `shared/llm_pool.py`, pytest, JS thuần + `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-07-mascot-live-xu-design.md` (đọc toàn bộ trước khi làm).

## Ràng buộc chung

- Xu livestream: nguồn `live` trong `RewardLedger`; trần **100 xu/ngày/khách** tính riêng trên các dòng `source=live`; các nguồn cũ giữ trần 300 và **không** tính dòng `live` vào 300.
- Mức xu, đúng spec: hỏi Syna `1` (chuỗi đã trim ≥ `5` ký tự, tối đa `5` câu/phiên); xem 10 phút `5` (mỗi mốc 600 giây một lần/phiên); bấm thẻ ghim `2`; tim hoặc bình luận `1`; chia sẻ `4` (ba cái này 1 lần/phiên); trả lời đúng câu đố `1` (mỗi câu một lần).
- Khóa chống trùng: `live:<campaign_id>:<customer_id>:<action>:<index>` với `action` ∈ `ask|watch|pin|react|share|quiz`.
- Chỉ `khach_hang` đăng nhập được cộng xu; khách lạ chơi câu đố được nhưng không cộng.
- Đáp án đúng của câu đố không bao giờ gửi xuống trình duyệt trước khi khách chọn.
- Câu chữ hiển thị đúng spec: "Chính xác! +1 xu", "Oops, chưa đúng rồi", "Đăng nhập để nhận xu", "Nhiệm vụ hôm nay", "Đã nhận x/100 xu hôm nay".
- Test không chạm Atlas: PHP dùng `FakeCollection` như test reward hiện có; pytest đặt rỗng `MONGO_URI` và khóa LLM, mock LLM. Không chạy hàng loạt script trong `backend/tests`.
- Không sửa `ai-idol-service`, không sửa live người thật.

## Trọng tâm khi review

1. Khách đã có 300 xu điểm danh/video trong ngày vẫn nhận được xu livestream (trần tách riêng) và ngược lại (Task 1).
2. Gửi nhịp xem dồn dập hoặc từ hai tab: không vượt 5 xu/10 phút thật (Task 2, dùng `RewardRules::clampCredit`).
3. Trả lời câu đố hai lần hoặc gửi lại yêu cầu: chỉ chấm lần đầu, không cộng hai lần (Task 3).
4. Câu đố `draft` hoặc của chiến dịch khác không bao giờ hiện cho khách (Task 3).
5. AI trả JSON hỏng hoặc dịch vụ AI tắt: admin thấy lỗi rõ ràng, không tạo câu rỗng (Task 4).

---

### Task 1: Nguồn xu `live` và trần riêng trong `RewardLedger`

**Files:**
- Modify: `backend/app/models/RewardLedger.php` (`SOURCES` thêm `'live'`; `grant` chọn trần theo nguồn; `sumXu` thêm tham số lọc nguồn)
- Modify: `backend/app/services/RewardRules.php` (thêm `LIVE_DAILY_CAP_XU = 100`, `trimToCap(int $amountXu, int $todayXu, int $cap = self::DAILY_CAP_XU)`)
- Test: `backend/tests/unit/RewardLedgerLiveCapTest.php`

**Interfaces — Produces:**
- `RewardLedger::sumXu(int $maKh, ?string $dateVn = null, array $options = [], ?array $sourceFilter = null): int` — `$sourceFilter` dạng `['in'=>[...]]` hoặc `['nin'=>[...]]`.
- `grant`: `source=live` → `trimToCap($amount, sumXu(..., ['in'=>['live']]), LIVE_DAILY_CAP_XU)`; nguồn khác → trần 300 trên `sumXu(..., ['nin'=>['live']])`. Hết trần trả mã `DAILY_CAP_REACHED` như cũ.

- [ ] Step 1: Chạy GitNexus impact cho `RewardLedger.grant`, `RewardLedger.sumXu`, `RewardRules.trimToCap`; báo rủi ro cho Opus trước khi sửa.
- [ ] Step 2: Test: đã có 300 xu `checkin` vẫn nhận được 5 xu `live`; đã có 98 xu `live` thì cộng 5 chỉ được 2; đủ 100 trả `DAILY_CAP_REACHED`; 100 xu `live` không làm giảm phần 300 của `checkin`; khóa trùng vẫn trả `DUPLICATE`.
- [ ] Step 3: `php backend/tests/unit/RewardLedgerLiveCapTest.php` → FAIL. Step 4: sửa. Step 5: PASS; chạy lại các test reward thuần có sẵn (`ls backend/tests/unit | grep -i reward`, chỉ chạy những file dùng `FakeCollection`) → PASS.
- [ ] Step 6: Commit `feat(reward): live xu source with its own 100 daily cap`.

### Task 2: `LiveXuService` và API nhiệm vụ

**Files:**
- Create: `backend/app/services/LiveXuService.php`
- Modify: `backend/app/controllers/LiveController.php` (thêm `apiLiveXuAction()`, `apiLiveXuStatus()`; trong `apiLiveSyna()` sau khi trả lời thành công gọi `LiveXuService::award(..., 'ask', ...)` và trả kèm `xu` trong JSON)
- Modify: `backend/public/index.php`, `frontend/public/index.php`, `index.php` (case `api_live_xu_action` POST + csrf `live_csrf`, `api_live_xu_status` GET; khai báo giống `api_live_add_to_cart` ở cả ba file)
- Test: `backend/tests/unit/LiveXuServiceTest.php`

**Interfaces — Produces:**
- `LiveXuService::__construct($db, RewardService $reward, ?callable $clock = null)`
- `LiveXuService::award(array $identity, string $campaignId, string $action, array $ctx = []): array` → `['ok'=>bool,'code'=>string,'xu_awarded'=>int,'today_xu'=>int,'message'=>string]`. Mã: `OK`, `LOGIN_REQUIRED`, `DUPLICATE`, `DAILY_CAP_REACHED`, `LIMIT`, `INVALID`. `ask`: `$ctx['text']` trim < 5 ký tự → `INVALID`; chỉ số = số câu đã nhận trong phiên (0..4), đủ 5 → `LIMIT`. `watch`: `$ctx['index']` = mốc 10 phút, server chỉ cấp khi thời gian xem tích lũy (collection `ai_live_watch` theo `campaign+customer`, cộng bằng `RewardRules::clampCredit` từ nhịp) ≥ `(index+1)*600`. `pin|react|share`: chỉ số 0.
- `LiveXuService::heartbeat(array $identity, string $campaignId, bool $visible, bool $playing): array` → cộng thời gian xem khi cả hai true; tự gọi `award('watch')` khi qua mốc.
- `LiveXuService::status(array $identity, string $campaignId): array` → `{today_xu, cap:100, tasks:[{action, xu, done:bool, progress?:string}]}`.
- `POST r=api_live_xu_action` (`campaign_id`, `action` ∈ `pin|react|share|heartbeat`, `visible`, `playing`) → kết quả `award`/`heartbeat`. `GET r=api_live_xu_status&campaign_id=` → `status`. Header `Cache-Control: no-store`.
- `RewardService` cần một hàm công khai cấp xu cho nguồn `live` (thêm `awardLive(array $identity, string $sourceKey, int $xu, array $meta): array`, dùng `ledger()->award` với `source='live'`).

- [ ] Step 1: Test (fake ledger): chưa đăng nhập → `LOGIN_REQUIRED`; câu hỏi "hi" → `INVALID`; câu thứ 6 → `LIMIT`; `pin` hai lần → lần hai `DUPLICATE`; nhịp gửi liên tục 2 giây một lần trong 10 phút thật được đúng 5 xu một lần; nhịp với `visible=false` không cộng giờ; nhịp dồn (cùng thời điểm 100 lần) không qua mốc.
- [ ] Step 2: FAIL → Step 3: viết (impact `apiLiveSyna` trước) → Step 4: PASS, `php -l` các file sửa.
- [ ] Step 5: Commit `feat(live): live xu tasks service and API`.

### Task 3: Kho câu đố và API khách

**Files:**
- Create: `backend/app/models/LiveQuiz.php` (collection `ai_live_quizzes`)
- Modify: `backend/app/controllers/LiveController.php` (`apiLiveQuizNext()`, `apiLiveQuizAnswer()`)
- Modify: ba file `index.php` (`api_live_quiz_next` GET, `api_live_quiz_answer` POST + csrf)
- Test: `backend/tests/unit/LiveQuizTest.php`

**Interfaces — Produces:**
- Tài liệu câu đố: `{_id, campaign_id, product_id, question, options:[string] (3–4), correct_index:int, status:'draft'|'approved', created_at, updated_at, approved_by}`.
- `LiveQuiz::approvedFor(string $campaignId, string $productId): array`, `LiveQuiz::publicView(array $quiz): array` (bỏ `correct_index`), `LiveQuiz::save(array $quiz): string`, `LiveQuiz::setStatus(string $id, string $status, string $adminId): bool`, `LiveQuiz::delete(string $id): bool`, `LiveQuiz::listForCampaign(string $campaignId): array`.
- Bảng trả lời: collection `ai_live_quiz_answers`, chỉ mục duy nhất `(quiz_id, viewer_key)`; `viewer_key` = `customer_id` hoặc id khách lạ trong session.
- `GET r=api_live_quiz_next&campaign_id=&product_id=` → câu `approved` chưa trả lời của sản phẩm đó (chiến dịch không có `program`: bỏ `product_id`, lấy ngẫu nhiên) dạng `publicView`, hoặc `{ok:true, quiz:null}`.
- `POST r=api_live_quiz_answer` (`quiz_id`, `choice`) → `{ok, correct:bool, correct_index:int, message, xu?:{...}}`; lần đầu chèn bản ghi trả lời, trùng khóa → `{ok:false, code:'ALREADY_ANSWERED'}`; đúng + đăng nhập → `LiveXuService::award(...,'quiz',['index'=>quiz_id])`; đúng + khách lạ → message "Đăng nhập để nhận xu".

- [ ] Step 1: Test: `publicView` không có `correct_index`; câu `draft` không bao giờ được `next` trả; câu của chiến dịch khác không trả; trả lời lần hai `ALREADY_ANSWERED`, không cộng xu; đúng → message "Chính xác! +1 xu"; sai → "Oops, chưa đúng rồi" và có `correct_index`.
- [ ] Step 2: FAIL → Step 3: viết → Step 4: PASS, `php -l`.
- [ ] Step 5: Commit `feat(live): live quiz store and viewer answer API`.

### Task 4: AI sinh câu đố (Flask) và gọi từ PHP

**Files:**
- Create: `ai-service-flask/live_quiz_service/__init__.py`, `routes.py`, `generator.py` (blueprint đăng ký giống `label_service` trong `ai-service-flask/chatbot_service/chatbot_flask.py`, cùng `is_authorized`)
- Create: `ai-service-flask/live_quiz_service/tests/test_generator.py`
- Modify: `backend/app/services/SearchRecommendClient.php` (thêm `generateLiveQuiz(array $product): array` gọi `POST /api/live/quiz/generate`, theo mẫu hàm label quanh dòng 319–360)

**Interfaces — Produces:**
- `POST /api/live/quiz/generate` body `{product:{id, name, description, ingredients}, count:2..3}` → `200 {quizzes:[{question, options:[3..4], correct_index}]}`; dữ liệu AI sai dạng → lọc bỏ câu hỏng; không còn câu nào → `502 {error:'generation_failed'}`; LLM lỗi/không có → `503 {error:'unavailable'}`.
- `generator.generate(product: dict, count: int, llm) -> list[dict]` (nhận `llm` để mock; lấy thật từ `shared/llm_pool.py`). Prompt tiếng Việt: chỉ hỏi điều có trong mô tả/thành phần được gửi; đáp án ngắn.
- `SearchRecommendClient::generateLiveQuiz` trả `['quizzes'=>[...]]` hoặc `['__error'=>'generation_failed'|'unavailable']`.

- [ ] Step 1: pytest (mock llm): JSON hợp lệ → 3 câu; câu có 2 đáp án hoặc `correct_index` ngoài khoảng bị bỏ; JSON hỏng hoàn toàn → `generation_failed`; route không có khóa xác thực → 401/403 như label.
- [ ] Step 2: Chạy với `MONGO_URI=` và khóa LLM rỗng: `cd ai-service-flask && python -m pytest live_quiz_service/tests -q` → FAIL → Step 3: viết → Step 4: PASS. `php -l` client.
- [ ] Step 5: Commit `feat(live): AI quiz generation endpoint`.

### Task 5: Màn hình admin duyệt câu đố

**Files:**
- Modify: `backend/app/controllers/AdminAiIdolController.php` (thêm `liveQuizzes()` GET, `generateLiveQuizzes()` POST, `saveLiveQuiz()` POST, `setLiveQuizStatus()` POST, `deleteLiveQuiz()` POST, đều CSRF + quyền admin như route AI Idol khác)
- Modify: `backend/app/routes/ai_idol.php` (`admin_ai_idol_live_quizzes`, `admin_ai_idol_generate_live_quizzes`, `admin_ai_idol_save_live_quiz`, `admin_ai_idol_live_quiz_status`, `admin_ai_idol_delete_live_quiz`)
- Create: `frontend/public/assets/js/admin-mascot-quiz.js` (khối "Câu đố livestream" trong chi tiết chiến dịch, cạnh khối "Deal livestream" của kế hoạch deal nếu đã có)
- Test: `backend/tests/unit/AdminLiveQuizTest.php`, `frontend/public/assets/js/tests/admin-mascot-quiz.test.js`

**Interfaces:** `generateLiveQuizzes` lấy các `product_id` trong `program` chiến dịch (không có thì sản phẩm của chiến dịch), đọc tên/mô tả/thành phần từ MongoDB, gọi `generateLiveQuiz`, lưu `draft`; trả `{ok, created:int, failed:[product_id]}`. Lỗi dịch vụ AI → `{ok:false, message:'Không tạo được câu đố, thử lại sau.'}`.

- [ ] Step 1: Test PHP: lưu câu 2 đáp án bị từ chối; `correct_index` ngoài khoảng bị từ chối; duyệt chuyển `draft→approved`; không phải admin bị chặn; AI lỗi trả đúng câu báo. Test JS: hiện nhãn "Nháp"/"Đã duyệt"; nút "Duyệt" chỉ ở câu nháp; sửa đáp án đúng bằng chọn radio.
- [ ] Step 2: FAIL → Step 3: viết → Step 4: `php backend/tests/unit/AdminLiveQuizTest.php`, `node --test frontend/public/assets/js/tests/admin-mascot-quiz.test.js` → PASS.
- [ ] Step 5: Commit `feat(live): admin live quiz review panel`.

### Task 6: Giao diện khách: nhiệm vụ, popup câu đố, nhịp xem

**Files:**
- Create: `frontend/public/assets/js/live-xu.js` (module riêng, được `ai-idol-live.js` gọi; xuất hàm thuần qua `_test`)
- Modify: `frontend/views/live.php` (khối `aiIdolLive`: khung "Nhiệm vụ hôm nay", vùng popup góc phải dưới, nạp `live-xu.js`)
- Modify: `frontend/public/assets/js/ai-idol-live.js` (gọi hook khi bấm thẻ ghim, thả tim/bình luận, chia sẻ; khi đoạn `kind=product` kết thúc → `api_live_quiz_next`; hiện `xu` trả về từ Syna)
- Modify: `frontend/public/assets/css/ai-idol-live.css`
- Test: `frontend/public/assets/js/tests/live-xu.test.js`

**Hành vi:** nhịp `heartbeat` mỗi 20 giây với `visible = document.visibilityState==='visible'`, `playing = !video.paused`; popup tự đóng sau 60 giây; khóa nút sau khi chọn; đúng → "Chính xác! +1 xu" (khách lạ: "Đăng nhập để nhận xu"); sai → "Oops, chưa đúng rồi" và tô đáp án đúng; toast "+n xu"; dòng "Đã nhận x/100 xu hôm nay".

- [ ] Step 1: Test JS: phát hiện đoạn sản phẩm vừa kết thúc từ `program` + vị trí; định dạng toast; đếm ngược 60 giây đóng popup; khóa nút sau lần chọn đầu; danh sách nhiệm vụ đánh dấu `done`.
- [ ] Step 2: `node --test frontend/public/assets/js/tests/live-xu.test.js` FAIL → Step 3: viết → Step 4: PASS; chạy lại `node --test frontend/public/assets/js/tests/ai-idol-live.test.js` → PASS.
- [ ] Step 5: Commit `feat(live): viewer xu tasks and quiz popup`.

### Task 7: Kiểm tra cuối trên trình duyệt (Opus)

- [ ] Dựng server fixture cục bộ theo `docs/thesis/livestream/LIVESTREAM_SETUP_GUIDE.md` (database `skinsyntax_live_test_*`), seed chiến dịch `LIVE` có `program` 2 sản phẩm và 2 câu đố `approved` + 1 `draft`.
- [ ] Kịch bản: khách lạ trả lời đúng → "Đăng nhập để nhận xu"; khách đăng nhập hỏi Syna 6 câu → nhận 5 xu; bấm thẻ ghim → +2; trả lời đúng → +1, trả lời lại bị chặn; câu `draft` không hiện; seed sẵn 98 xu live → hành động 4 xu chỉ nhận 2, khung ghi "Đã nhận 100/100 xu hôm nay".
- [ ] Ghi PASS/FAIL từng bước vào `update_mascot_live_xu.md`, kể cả phần chưa chạy và lý do.
- [ ] `git diff --check`, GitNexus `detect_changes`, commit `docs(live): live xu verification`.
