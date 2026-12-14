# Tách hỏi đáp @Syna của livestream thành service độc lập — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Chuyển phần trả lời AI của livestream sang service riêng `live-syna-service` (thư mục, image, container, cổng, token, khóa LLM riêng) và đưa chatbot về đúng như trước khi có tính năng livestream.

**Architecture:** `live-syna-service/` là một Flask app nhỏ theo mẫu composition root: `config.py` đọc biến môi trường thành `Settings`, `app.py` dựng `LlmPool` và `LiveSynaService` rồi tiêm vào blueprint; gói `live_syna/` chỉ chứa logic (routes, service, prompt, llm, errors) và không import gì từ `ai-service-flask`. PHP gọi service qua `LiveSynaAiClient` bằng token riêng; các lớp live dùng `LiveText` thay cho `SupportKnowledge`. Hợp đồng HTTP giữ nguyên nên luồng PHP không đổi.

**Tech Stack:** Python 3.11, Flask 3.0.3, gunicorn 23, langchain-openai (Groq), langchain-google-genai (Gemini), pytest; PHP 8 (XAMPP `C:/xampp/php/php.exe`, container `skinsyntax-php`); Docker Compose; Node (E2E harness).

**Spec:** `docs/superpowers/specs/2026-12-13-live-syna-service-design.md`

## Global Constraints

- Không file nào trong `live-syna-service/` được import `chatbot_service`, `search_service` hay module nào của `ai-service-flask`.
- Không khởi động lại, không build lại, không tạo lại container `skinsyntax-ai` (service `ai-service`). Mọi lệnh `docker compose up` phải ghi rõ tên service và `--no-deps`.
- Hợp đồng HTTP giữ nguyên: `POST /api/live/syna/answer`, header `X-Internal-Token`, `MAX_QUESTION = 500`, `MAX_PRODUCTS = 15`, `_LIMITS = {"ingredients": 400, "description": 500, "usage": 300, "skin_type": 120}`, `_TEXT_FIELDS = ("id", "name", "brand", "type", "origin")`; trả `{"ok": true, "answer", "product_ids", "took_ms"}`, `{"ok": false, "reason": "llm_unavailable" | "invalid_output"}`, 401 `{"error": "unauthorized"}`, 400 `{"error": "invalid_request", "field": ...}`.
- Thêm `GET /health` trả 200 `{"ok": true}`, không gọi LLM, không cần token.
- Tên biến môi trường: `LIVE_SYNA_SERVICE_TOKEN`, `LIVE_SYNA_GROQ_API_KEY`, `LIVE_SYNA_GOOGLE_API_KEYS` (phân cách dấu phẩy), `LIVE_SYNA_LLM_BUDGET_S` (mặc định 12). Service không bao giờ đọc `GROQ_API_KEY`, `GOOGLE_API_KEY`, `GOOGLE_API_KEYS`, `GOOGLE_API_KEY_n`, `SEARCH_INTERNAL_TOKEN`.
- Địa chỉ: PHP mặc định `http://127.0.0.1:5004/api/live/syna/answer`; trong Docker `http://live-syna-service:5004/api/live/syna/answer`. Cổng 5004, compose service `live-syna-service`, `container_name: skinsyntax-live-syna`, image `skinsyntax-live-syna:local`.
- (Bổ sung 14/12/2026, Task 2b) `LIVE_SYNA_GROQ_API_KEY` nhận một hoặc nhiều khóa cách nhau dấu phẩy; `Settings.groq_api_keys: tuple[str, ...]`, `build_clients(groq_api_keys, google_api_keys)`, thứ tự từng khóa Groq × `GROQ_MODELS` rồi từng khóa Gemini × `GEMINI_MODELS`.
- LLM theo thứ tự: Groq `openai/gpt-oss-120b`, `openai/gpt-oss-20b` (base URL `https://api.groq.com/openai/v1`), rồi với mỗi khóa Gemini: `gemini-2.5-flash`, `gemini-flash-lite-latest` (Task 2c, 14/12/2026: bỏ `gemini-flash-latest` vì mất 44,6 giây mỗi câu). `temperature=0`, `max_retries=0`, `max_tokens=4096`; Gemini đặt 4 safety category ở `BLOCK_NONE` như chatbot. Không gọi LLM lúc dựng client. Cooldown 300 giây khi lỗi giới hạn (chuỗi lỗi chứa `429`, `resource_exhausted` hoặc `quota`).
- Log không chứa câu hỏi, câu trả lời, token hay khóa. Không đọc, không in giá trị trong `.env`; chỉ được đếm theo tên khóa (`grep -c '^KEY=' .env`).
- Lệnh `docker compose config` chỉ chạy với `--quiet`, `--services`, hoặc `--format json` lọc qua script chỉ in đúng trường cần xem (bản đầy đủ in cả biến trong `.env`).
- pytest chỉ chạy với biến môi trường đặt rỗng, ví dụ trong `live-syna-service`: `LIVE_SYNA_SERVICE_TOKEN= LIVE_SYNA_GROQ_API_KEY= LIVE_SYNA_GOOGLE_API_KEYS= LIVE_SYNA_LLM_BUDGET_S= GROQ_API_KEY= GOOGLE_API_KEY= GOOGLE_API_KEYS= ../.venv/Scripts/python.exe -m pytest tests -q -p no:cacheprovider`. Không bao giờ import `chatbot_flask` trong test.
- Unit test PHP chạy từng file một bằng `C:/xampp/php/php.exe <file>`; không chạy hàng loạt `backend/tests`.
- E2E chỉ dùng MongoDB cục bộ, database `skinsyntax_live_test_*`, tài khoản `*@live.skinsyntax.test`; không chạm Atlas, không chạy `scripts/ensure_live_indexes.php`, không để chatbot được gọi thật.
- File đang có thay đổi chưa commit của người khác: `backend/app/controllers/LiveController.php`, `frontend/public/assets/js/live-commerce.js`, `ai-service-flask/chatbot_service/chatbot_flask.py`, `frontend/views/live.php`. Không sửa hay format lại phần của họ, không `git add` cả file. Đưa vào index đúng phần của task bằng cách dựng blob từ HEAD:
  ```bash
  S=C:/Users/GIGABYTE/AppData/Local/Temp/claude/s/369349998445/scratchpad
  git show HEAD:<path> > "$S/stage.tmp"
  # sửa $S/stage.tmp đúng như phần thay đổi của task trong working tree, không gì khác
  sha=$(git hash-object -w "$S/stage.tmp")
  git update-index --cacheinfo 100644,"$sha",<path>
  git diff --cached -- <path>   # chỉ được thấy dòng của task
  ```
- Giữ nguyên kiểu xuống dòng của từng file (kiểm bằng cách đếm byte `\r\n`, không dùng `grep -c $'\r$'` của Git Bash).
- Trước khi sửa một symbol có sẵn: `node .gitnexus/run.cjs impact "<symbol>" --direction upstream --repo .`. Index đang cũ (12/7/2026), nên kết quả "not found" hay `UNKNOWN` phải xác nhận bằng `git grep` và ghi vào report. HIGH hoặc CRITICAL thì dừng, báo controller.
- Trước mỗi commit: `node .gitnexus/run.cjs detect-changes --scope staged --repo .`, đọc kết quả, ghi vào report.
- Commit theo conventional commits, không có dòng `Co-Authored-By` của Claude, không push.
- Hỏi người dùng trước khi: build image (tải gói từ mạng), tạo hoặc tạo lại container.

## Review Focus

- `.env` soạn trên Windows (CRLF, khoảng trắng quanh giá trị, dấu phẩy thừa, khóa trùng): token và khóa vẫn khớp sau khi cắt. Test: Task 2 `test_settings_strip_and_split`.
- Không cấu hình khóa LLM nào: service vẫn chạy, `/health` 200, mỗi câu trả ngay `llm_unavailable`, không exception. Test: Task 3 `test_no_llm_keys_returns_llm_unavailable`.
- Nhà cung cấp trả 429 giữa phiên: client đó nghỉ 300 giây, câu sau chuyển sang client kế, hết 300 giây thì client quay lại. Test: Task 2 `test_rate_limit_marks_cooldown`, `test_pool_cooldown_expires`.
- Request hỏng (body không phải JSON, thiếu hoặc sai token, service chưa đặt token): 400 hoặc 401, không bao giờ 500 hay lộ chi tiết bên trong. Test: Task 3 `test_non_json_body_400`, `test_rejects_when_service_token_unset`, `test_wrong_token_401`.
- Chuẩn hóa tiếng Việt sau khi chuyển sang `LiveText` (dấu, `đ`, `₫`, emoji, hoa thường, khoảng trắng thừa) cho đúng kết quả như trước, để luật trả lời và nhận ý mua không đổi. Test: Task 6 `LiveTextTest.php`.

---

### Task 1: Commit bản sửa loại da và kết quả test lại (controller làm)

**Files:**
- Modify (đã sửa, chưa commit): `backend/app/services/LiveSynaResponder.php`, `backend/tests/unit/LiveSynaResponderTest.php`, `ai-service-flask/live_syna_service/prompt.py`, `ai-service-flask/live_syna_service/routes.py`, `ai-service-flask/tests/live_syna_service/test_routes.py`, `ai-service-flask/tests/live_syna_service/test_service.py`, `e2e/live-syna-qa-fixture.php`, `e2e/live-syna-qa.e2e.cjs`
- Modify: `update_live_syna_qa.md`

- [ ] **Step 1:** `git diff --stat` trên 9 file trên; xác nhận diff chỉ gồm `skin_type`, TC41 và mục "Test lại toàn bộ (13/12/2026, sau khi commit)".
- [ ] **Step 2:** Chạy lại `C:/xampp/php/php.exe backend/tests/unit/LiveSynaResponderTest.php` (mong đợi 102 passed, 0 failed) và pytest `tests/live_syna_service` trong `ai-service-flask` với biến môi trường rỗng (mong đợi tất cả passed).
- [ ] **Step 3:** Trong `update_live_syna_qa.md`, thay câu "Hướng sửa đề xuất, chưa làm: …" ở mục TC41 bằng: đã sửa ngày 13/12/2026 (gửi `skin_type` từ `loai_da`, bỏ giá trị giữ chỗ, dòng "Loại da phù hợp" trong prompt, luật 3, fixture có `loai_da`, TC41 không nhận câu "chưa có thông tin"); unit test và pytest qua; E2E TC41 chạy lại ở Task 10 của kế hoạch này.
- [ ] **Step 4:** detect-changes, rồi hai commit:
  - `fix(live): send the product skin type to the live Syna AI` (8 file code và test);
  - `docs(live): record the full retest and the skin type fix` (`update_live_syna_qa.md`).

### Task 2: Lõi của live-syna-service (config, LLM pool, prompt, service)

**Files:**
- Create: `live-syna-service/config.py`, `live-syna-service/live_syna/__init__.py`, `live-syna-service/live_syna/errors.py`, `live-syna-service/live_syna/prompt.py`, `live-syna-service/live_syna/llm.py`, `live-syna-service/live_syna/service.py`
- Test: `live-syna-service/tests/conftest.py`, `live-syna-service/tests/test_config.py`, `live-syna-service/tests/test_llm.py`, `live-syna-service/tests/test_service.py`

**Interfaces:**
- Produces:
  - `config.Settings` (frozen dataclass): `service_token: str`, `groq_api_key: str`, `google_api_keys: tuple[str, ...]`, `llm_budget_s: float`; `Settings.from_env(env: Mapping[str, str] | None = None) -> Settings` (mặc định `os.environ`).
  - `live_syna.errors.ValidationError(ValueError)`, `__init__(self, field: str)`, thuộc tính `.field`.
  - `live_syna.prompt.build_prompt(question: str, products: list[dict]) -> str` (chép nguyên).
  - `live_syna.llm`: hằng `GROQ_BASE_URL`, `GROQ_MODELS`, `GEMINI_MODELS`, `COOLDOWN_S = 300`; `build_clients(groq_api_key: str, google_api_keys: Sequence[str]) -> list`; `class LlmPool(clients: list, cooldown_s: float = COOLDOWN_S, clock: Callable[[], float] = time.time)` với `available() -> list` và `mark_cooldown(client) -> None`.
  - `live_syna.service.LiveSynaService(llm_provider: Callable[[], list], budget_s: float, on_rate_limit: Callable[[object], None] | None = None)` với `answer(question: str, products: list[dict]) -> dict`; `live_syna.service.parse_output(text: str) -> dict | None`.

- [ ] **Step 1: Viết test hỏng**
  - `tests/conftest.py`: thêm thư mục `live-syna-service` vào `sys.path`.
  - `tests/test_service.py`: chuyển toàn bộ test từ `ai-service-flask/tests/live_syna_service/test_service.py` (bản working tree), đổi import sang `live_syna.prompt` / `live_syna.service`, dựng service bằng `LiveSynaService(lambda: [...], budget_s=5)`. Thêm:
    ```python
    def test_rate_limit_marks_cooldown():
        hit = []
        svc = LiveSynaService(lambda: [FakeLLM(exc=Exception("429 Too Many Requests")), FakeLLM(GOOD)],
                              budget_s=5, on_rate_limit=hit.append)
        assert svc.answer("q", [P])["ok"] is True and len(hit) == 1

    def test_no_clients_is_llm_unavailable():
        assert LiveSynaService(lambda: [], budget_s=5).answer("q", [P]) == {"ok": False, "reason": "llm_unavailable"}
    ```
  - `tests/test_config.py`:
    ```python
    def test_settings_strip_and_split():
        s = Settings.from_env({"LIVE_SYNA_SERVICE_TOKEN": " tok\r", "LIVE_SYNA_GROQ_API_KEY": " g ",
                               "LIVE_SYNA_GOOGLE_API_KEYS": "a, b,,a ,\r", "LIVE_SYNA_LLM_BUDGET_S": "8"})
        assert (s.service_token, s.groq_api_key, s.google_api_keys, s.llm_budget_s) == ("tok", "g", ("a", "b"), 8.0)

    def test_settings_ignores_chatbot_keys():
        s = Settings.from_env({"GROQ_API_KEY": "x", "GOOGLE_API_KEY": "y", "GOOGLE_API_KEYS": "z", "SEARCH_INTERNAL_TOKEN": "t"})
        assert (s.service_token, s.groq_api_key, s.google_api_keys) == ("", "", ())

    @pytest.mark.parametrize("raw", ["", "abc", "0", "-3"])
    def test_budget_falls_back_to_12(raw):
        assert Settings.from_env({"LIVE_SYNA_LLM_BUDGET_S": raw}).llm_budget_s == 12.0
    ```
  - `tests/test_llm.py`:
    ```python
    def test_pool_cooldown_expires():
        now = [0.0]; a, b = object(), object()
        pool = LlmPool([a, b], cooldown_s=300, clock=lambda: now[0])
        pool.mark_cooldown(a); now[0] = 10
        assert pool.available() == [b]
        now[0] = 301
        assert pool.available() == [a, b]

    def test_build_clients_empty_without_keys():
        assert build_clients("", ()) == []

    def test_build_clients_order():
        clients = build_clients("g", ("k1", "k2"))
        assert len(clients) == 2 + 2 * 3
        # 2 client đầu là Groq theo đúng GROQ_MODELS; 6 client sau là Gemini, k1 trước k2, mỗi khóa theo đúng GEMINI_MODELS
        # (tên model Gemini có thể được thêm tiền tố "models/", so bằng endswith)
    ```
- [ ] **Step 2:** Chạy pytest (lệnh trong Global Constraints). Mong đợi: lỗi import vì module chưa có.
- [ ] **Step 3: Cài đặt**
  - `prompt.py`: chép nguyên `ai-service-flask/live_syna_service/prompt.py` (bản đã commit ở Task 1).
  - `service.py`: lấy từ `ai-service-flask/live_syna_service/service.py`, bỏ `_default_llm_provider`, `_mark_cooldown`, `_default_budget`, `get_default_service`; lỗi giới hạn thì gọi `on_rate_limit(llm)` nếu có. Phần còn lại (ngân sách thời gian, `parse_output`, `_content_text`, thứ tự thử client, các giá trị `reason`) giữ nguyên.
  - `llm.py`: `build_clients` import lazy `langchain_openai.ChatOpenAI` và `langchain_google_genai.ChatGoogleGenerativeAI`; provider nào import hoặc dựng lỗi thì log tên lỗi (không in khóa) và bỏ qua. `LlmPool` dùng `threading.Lock`, ghi thời điểm hết cooldown theo `id(client)`, `available()` giữ thứ tự ban đầu.
  - `config.py`: cắt khoảng trắng mọi giá trị; danh sách khóa Gemini tách dấu phẩy, bỏ mục rỗng, bỏ trùng, giữ thứ tự; ngân sách không phải số dương thì 12.0.
- [ ] **Step 4:** Chạy pytest. Mong đợi: tất cả passed.
- [ ] **Step 5:** detect-changes, commit `feat(live-syna-service): add the core answer service with its own LLM pool`.

### Task 3: Tầng HTTP của live-syna-service (routes, app factory, health, xác thực)

**Files:**
- Create: `live-syna-service/live_syna/routes.py`, `live-syna-service/app.py`, `live-syna-service/requirements.txt`, `live-syna-service/README.md`
- Test: `live-syna-service/tests/test_routes.py`, `live-syna-service/tests/test_isolation.py`

**Interfaces:**
- Consumes: `Settings`, `LlmPool`, `build_clients`, `LiveSynaService`, `ValidationError` (Task 2).
- Produces:
  - `app.create_app(settings: Settings | None = None, service: LiveSynaService | None = None) -> Flask`; biến module `app = create_app()` cho gunicorn `app:app`. Thiếu `service` thì dựng `LlmPool(build_clients(settings.groq_api_key, settings.google_api_keys))` và `LiveSynaService(pool.available, settings.llm_budget_s, pool.mark_cooldown)`; không có client nào thì log một cảnh báo không kèm giá trị.
  - `live_syna.routes.live_syna_bp`; `validate_request(payload) -> tuple[str, list[dict]]` (chép nguyên, dùng `ValidationError` của gói). Handler lấy service từ `current_app.extensions["live_syna_service"]` và token từ `current_app.config["LIVE_SYNA_SERVICE_TOKEN"]`; so token bằng `hmac.compare_digest`, token cấu hình rỗng thì luôn 401. Exception từ service thì log tên lỗi và trả `{"ok": false, "reason": "llm_unavailable"}`.

- [ ] **Step 1: Viết test hỏng**
  - `tests/test_routes.py`: chuyển mọi test từ `ai-service-flask/tests/live_syna_service/test_routes.py`; fixture dựng client bằng `create_app(Settings("unit-test-token", "", (), 12.0), service=FakeService())`. Thêm:
    ```python
    def test_health_ok_without_token(): ...      # GET /health -> 200, {"ok": True}
    def test_wrong_token_401(): ...              # header X-Internal-Token: "nope" -> 401 {"error": "unauthorized"}
    def test_rejects_when_service_token_unset(): # Settings token "" ; header "" và header "x" -> cả hai 401
    def test_non_json_body_400(): ...            # data="not json", content_type="text/plain" -> 400, field == "body"
    def test_no_llm_keys_returns_llm_unavailable():
        c = create_app(Settings("t", "", (), 12.0)).test_client()   # service thật, không khóa
        r = c.post("/api/live/syna/answer", json={"question": "q", "products": [P]}, headers={"X-Internal-Token": "t"})
        assert r.status_code == 200 and r.get_json() == {"ok": False, "reason": "llm_unavailable"}
    ```
  - `tests/test_isolation.py`: `test_no_import_from_ai_service_flask` duyệt mọi file `.py` trong `live-syna-service` bằng `ast`, khẳng định không có `Import`/`ImportFrom` nào có module bắt đầu bằng `chatbot_service` hoặc `search_service`.
- [ ] **Step 2:** Chạy pytest. Mong đợi: lỗi import `app` / `live_syna.routes`.
- [ ] **Step 3: Cài đặt** `routes.py`, `app.py` theo Interfaces. `requirements.txt`: `flask==3.0.3`, `gunicorn==23.0.0`, `langchain-core>=0.3.28`, `langchain-openai>=0.2.10`, `langchain-google-genai>=1.0.0` (cùng mức với `ai-service-flask/requirements.txt`). `README.md` bằng tiếng Việt: mục đích, API, biến môi trường, cách chạy bằng compose, lệnh test.
- [ ] **Step 4:** Chạy pytest. Mong đợi: tất cả passed (gồm test của Task 2).
- [ ] **Step 5:** detect-changes, commit `feat(live-syna-service): expose the answer endpoint with its own token and health check`.

### Task 4: Đóng gói và cấu hình triển khai

**Files:**
- Create: `Dockerfile.live-syna`
- Modify: `docker-compose.yml`, `docker-compose.local.yml`, `docker-compose.prod.yml`, `.env.example`

**Interfaces:**
- Consumes: `app:app` (Task 3), cổng 5004, `/health`.

- [ ] **Step 1:** `Dockerfile.live-syna`: `python:3.11-slim`, `PYTHONUNBUFFERED=1`, `PYTHONDONTWRITEBYTECODE=1`, `WORKDIR /app`, cài `live-syna-service/requirements.txt` với `--no-cache-dir`, chép `live-syna-service/` vào `/app` (thư mục `tests/` đã bị `.dockerignore` loại), chạy bằng user không phải root, `EXPOSE 5004`, `CMD ["gunicorn", "--bind", "0.0.0.0:5004", "--workers", "2", "--threads", "8", "--timeout", "30", "app:app"]`.
- [ ] **Step 2:** `docker-compose.yml`: thêm service `live-syna-service` (build context `.`, dockerfile `Dockerfile.live-syna`, image `skinsyntax-live-syna:local`, `container_name: skinsyntax-live-syna`, `restart: unless-stopped`, `env_file: .env`, `ports: ["5004:5004"]`, networks như `ai-service` trong cùng file, healthcheck `["CMD", "python", "-c", "import urllib.request; urllib.request.urlopen('http://127.0.0.1:5004/health', timeout=3)"]` interval 15s, timeout 5s, retries 3, start_period 10s, không `depends_on`). Thêm `LIVE_SYNA_AI_ENDPOINT: http://live-syna-service:5004/api/live/syna/answer` vào `environment` của `php-backend`.
- [ ] **Step 3:** `docker-compose.local.yml`: thêm service tương tự với networks `skinsyntax-net` và `skinsyntax-ai-egress`, cổng theo cách `ai-service` của file đó; thêm `- LIVE_SYNA_AI_ENDPOINT=http://live-syna-service:5004/api/live/syna/answer` vào `php-backend`. `docker-compose.prod.yml`: thêm `live-syna-service:` với `ports: !reset []`.
- [ ] **Step 4:** `.env.example`: sửa chú thích `LIVE_SYNA_AI_ENDPOINT` (trống thì `http://127.0.0.1:5004/api/live/syna/answer`; Docker đặt trong compose); thêm nhóm `LIVE_SYNA_SERVICE_TOKEN=`, `LIVE_SYNA_GROQ_API_KEY=`, `LIVE_SYNA_GOOGLE_API_KEYS=` kèm chú thích: token dùng chung giữa PHP và service, khóa LLM riêng của livestream, không dùng khóa của chatbot.
- [ ] **Step 5: Kiểm tra**, mong đợi exit 0 và không in biến môi trường:
  - `docker compose -f docker-compose.yml config --quiet`
  - `docker compose -f docker-compose.local.yml config --quiet`
  - `docker compose -f docker-compose.yml -f docker-compose.prod.yml config --format json | python -c "import json,sys; s=json.load(sys.stdin)['services']['live-syna-service']; print(s.get('ports'))"` in ra `None` hoặc `[]`.
- [ ] **Step 6:** detect-changes, commit `build(live-syna-service): add the image and compose service`.

### Task 5: Triển khai service (cần bạn, controller làm)

Không đổi file nào trong repo.

- [ ] **Step 1 (bạn làm):** thêm vào `.env`:
  - token ngẫu nhiên, bằng lệnh PowerShell ở thư mục gốc repo (không in token ra màn hình):
    ```powershell
    $b = New-Object byte[] 32; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b); Add-Content -Path .env -Encoding ascii -Value ("`nLIVE_SYNA_SERVICE_TOKEN=" + (-join ($b | ForEach-Object { $_.ToString('x2') })))
    ```
  - `LIVE_SYNA_GROQ_API_KEY=<khóa Groq riêng>` và `LIVE_SYNA_GOOGLE_API_KEYS=<khóa Gemini riêng, cách nhau dấu phẩy>`.
- [ ] **Step 2:** Kiểm có đủ 3 khóa chỉ bằng `grep -c '^LIVE_SYNA_SERVICE_TOKEN=\|^LIVE_SYNA_GROQ_API_KEY=\|^LIVE_SYNA_GOOGLE_API_KEYS=' .env` (mong đợi 3). Ghi lại `docker inspect -f '{{.State.StartedAt}}' skinsyntax-ai`.
- [ ] **Step 3 (hỏi bạn trước):** `docker compose build live-syna-service`.
- [ ] **Step 4 (hỏi bạn trước):** `docker compose up -d --no-deps live-syna-service`; chờ `docker inspect -f '{{.State.Health.Status}}' skinsyntax-live-syna` thành `healthy`.
- [ ] **Step 5: Smoke test:**
  - `curl -s http://127.0.0.1:5004/health` trả `{"ok":true}`;
  - POST không token trả 401;
  - POST có token (đọc từ `.env` vào biến shell, không echo) với một sản phẩm mẫu và câu "Sản phẩm này giá bao nhiêu?" trả 200 `ok: true`.
- [ ] **Step 6:** `docker logs skinsyntax-live-syna` không có traceback, không có câu hỏi hay khóa; `StartedAt` của `skinsyntax-ai` không đổi.

### Task 6: LiveText, tiện ích chữ riêng của livestream (PHP)

**Files:**
- Create: `backend/app/services/LiveText.php`
- Modify: `backend/app/services/LiveSyna.php`, `backend/app/services/LiveSynaGuard.php`, `backend/app/services/LiveSynaResponder.php`, `backend/app/services/LiveBuyIntent.php`, `backend/app/controllers/LiveController.php`
- Test: `backend/tests/unit/LiveTextTest.php`

**Interfaces:**
- Produces: `final class LiveText` với `public static function fold(string $text): string` và `public static function itemText(mixed $item): string`, chép nguyên thuật toán từ `SupportKnowledge::fold` và `SupportKnowledge::itemText`.

- [ ] **Step 1: Viết test hỏng** `LiveTextTest.php` theo kiểu `$check` của các test live khác; require cả `SupportKnowledge.php` và `LiveText.php`:
  - `fold_matches_support_knowledge` với các câu: `"Kem chống nắng ĐƯỢC không?"`, `"Giá 259.000₫ nhé"`, `"Serum B5 cho da dầu/mụn 😊"`, `"  nhiều   khoảng   trắng  "`, `"Cosrx Low pH Good Morning"`, `"Đường đi"`, `""`. Mỗi câu: `LiveText::fold($s) === SupportKnowledge::fold($s)`.
  - `item_text_matches_support_knowledge` với mọi dạng đầu vào mà `SupportKnowledge::itemText` xử lý (đọc hàm để lấy đủ dạng: chuỗi, mảng chuỗi, mảng có khóa, giá trị rỗng, số). Mỗi dạng: hai kết quả bằng nhau.
- [ ] **Step 2:** `C:/xampp/php/php.exe backend/tests/unit/LiveTextTest.php`. Mong đợi: lỗi vì thiếu `LiveText.php`.
- [ ] **Step 3: Cài đặt** `LiveText.php`. Đổi mọi `SupportKnowledge::fold` / `SupportKnowledge::itemText` trong 4 file service và trong `LiveController.php` (cả `liveSynaAnswer` lẫn `apiLiveProducts`, vì đều thuộc phân hệ livestream) sang `LiveText::`. Thêm `require_once` tới `LiveText.php`; bỏ `require_once` tới `SupportKnowledge.php` ở file nào không còn dùng `SupportKnowledge`. `SupportKnowledge.php` không đổi. `LiveController.php` có thay đổi của người khác ở dòng khoảng 270 đến 480: chỉ đụng các dòng của task, stage bằng blob từ HEAD.
- [ ] **Step 4:** `php -l` từng file đã sửa; chạy riêng từng file: `LiveTextTest.php`, `LiveSynaResponderTest.php` (102/0), `LiveSynaGuardTest.php` (53/0), `LiveBuyIntentTest.php` (39/0), `LiveChatQaStateTest.php` (ALL PASS), `LiveSynaAiClientTest.php` (14/0), `LiveSynaCustomerQuestionsTest.php` (24/0), `live_syna_scope_test.php` (PASS), `LiveBuyOfferVisibilityTest.php` (6/0). Mong đợi: không có FAIL mới.
- [ ] **Step 5:** detect-changes, commit `refactor(live): give the live module its own text helper`.

### Task 7: LiveSynaAiClient gọi service riêng

**Files:**
- Modify: `backend/app/services/LiveSynaAiClient.php`
- Test: `backend/tests/unit/LiveSynaAiClientTest.php`

**Interfaces:**
- Produces: `LiveSynaAiClient::fromEnv(): ?self`. Trả `null` khi `LIVE_SYNA_AI_ENABLED` tắt, hoặc khi `LIVE_SYNA_SERVICE_TOKEN` rỗng (kèm `error_log('[LIVE_SYNA_AI] disabled: LIVE_SYNA_SERVICE_TOKEN not set')`). URL lấy từ `LIVE_SYNA_AI_ENDPOINT`, trống thì `http://127.0.0.1:5004/api/live/syna/answer`. Token là `LIVE_SYNA_SERVICE_TOKEN`.

- [ ] **Step 1: Sửa test.** Thay `from_env_derives_url` bằng các ca dưới, và đặt `putenv('LIVE_SYNA_SERVICE_TOKEN=t')` trước các ca `f8_timeout_*`:
  - `from_env_default_url`: ENDPOINT trống, token `t`, `AI_CHAT_ENDPOINT=http://example:5001/api/chat/auto`; mong đợi `url() === 'http://127.0.0.1:5004/api/live/syna/answer'`.
  - `from_env_uses_endpoint`: ENDPOINT `http://live-syna-service:5004/api/live/syna/answer`; `url()` trả đúng chuỗi đó.
  - `from_env_null_without_token`: `LIVE_SYNA_SERVICE_TOKEN=` và `SEARCH_INTERNAL_TOKEN=s`; mong đợi `null`.
- [ ] **Step 2:** Chạy test. Mong đợi: FAIL ở 3 ca mới.
- [ ] **Step 3:** Sửa `fromEnv()` và chú thích đầu file theo Interfaces.
- [ ] **Step 4:** Chạy riêng `LiveSynaAiClientTest.php`, `LiveSynaResponderTest.php`, `LiveChatQaStateTest.php`. Mong đợi: không có FAIL.
- [ ] **Step 5:** detect-changes, commit `feat(live): call the live Syna service with its own token`.
- [ ] **Step 6 (controller, hỏi bạn trước):** `docker compose up -d --no-deps php-backend`, để container PHP nhận `LIVE_SYNA_AI_ENDPOINT` mới. Website gián đoạn vài giây; chatbot Flask không bị đụng tới. Kiểm `docker exec skinsyntax-php printenv LIVE_SYNA_AI_ENDPOINT`. Chạy trong container một lệnh `php -r` gọi `LiveSynaAiClient::fromEnv()->answer('Giá bao nhiêu?', [mẫu])`, mong đợi kết quả khác `null`. Kiểm `StartedAt` của `skinsyntax-ai` không đổi.

### Task 8: Nút "Hỏi chatbot Syna" chỉ mở chatbot; widget chatbot về bản cũ

**Files:**
- Modify: `frontend/public/assets/js/live-commerce.js`, `frontend/views/components/ai_chat_widget.php`

- [ ] **Step 1:** `git status --porcelain -- frontend/views/components/ai_chat_widget.php` phải rỗng. Chạy `git restore --source=910c56f3^ --staged --worktree -- frontend/views/components/ai_chat_widget.php`.
- [ ] **Step 2:** Trong `live-commerce.js`, nút "Hỏi chatbot Syna" gọi `window.openSynaChat?.()` không tham số; bỏ biến `products` nếu không còn dùng. File có thay đổi của người khác ở dòng khoảng 767 và 1640: stage bằng blob từ HEAD.
- [ ] **Step 3:** `git grep -nE "livepick|openSynaChat(\?\.)?\([^)]" -- frontend e2e backend/tests` không có kết quả (không còn chỗ nào gọi `openSynaChat` kèm tham số). `git diff --cached 910c56f3^ -- frontend/views/components/ai_chat_widget.php` rỗng. `node --check frontend/public/assets/js/live-commerce.js`, `C:/xampp/php/php.exe -l frontend/views/components/ai_chat_widget.php`.
- [ ] **Step 4:** detect-changes, commit `revert(chat): keep the chatbot widget free of live-stream code`.

### Task 9: Gỡ phần livestream khỏi ai-service-flask

**Files:**
- Modify: `ai-service-flask/chatbot_service/chatbot_flask.py`
- Delete: `ai-service-flask/live_syna_service/`, `ai-service-flask/tests/live_syna_service/`

- [ ] **Step 1:** Xóa đúng khối từ dòng chú thích `# Live-stream Syna grounded answers (/api/live/syna/answer). Isolated blueprint.` tới dòng `print(f"[WARN] live_syna_service not registered: ...")` và một dòng trống sau nó. Khối này nằm sát hunk của người khác (khối label phía dưới): stage bằng blob từ HEAD.
- [ ] **Step 2:** `git rm -r ai-service-flask/live_syna_service ai-service-flask/tests/live_syna_service`.
- [ ] **Step 3:**
  - `git grep -n "live_syna" -- ai-service-flask` không còn kết quả trong mã (`*.py`, `*.cfg`, `*.toml`, `*.txt`);
  - `../.venv/Scripts/python.exe -m py_compile ai-service-flask/chatbot_service/chatbot_flask.py`;
  - `docker inspect -f '{{.State.StartedAt}} {{.State.Health.Status}}' skinsyntax-ai` có `StartedAt` như ở Task 5 và trạng thái `healthy`. Không khởi động lại container này.
- [ ] **Step 4:** detect-changes, commit `refactor(ai): drop the live Syna endpoint from the chatbot app`.

### Task 10: Kiểm thử toàn bộ và tài liệu

**Files:**
- Create: `update_live_syna_service.md`
- Modify: `update_live_syna_qa.md`, `update.md` (nếu file tồn tại: thêm một dòng trỏ tới `update_live_syna_service.md`)

- [ ] **Step 1: E2E HTTP.** Làm theo quy trình của mục "Test lại toàn bộ (13/12/2026, sau khi commit)" trong `update_live_syna_qa.md`, với database mới `skinsyntax_live_test_<hậu tố>` và Redis tạm ở cổng 6391. Khác so với lần trước:
  - server A (18083): `LIVE_SYNA_AI_ENDPOINT=http://127.0.0.1:5004/api/live/syna/answer`, token lấy từ `.env` qua bộ nạp config (không export biến rỗng đè lên);
  - server B (18084): `LIVE_SYNA_AI_ENDPOINT=http://127.0.0.1:59/api/live/syna/answer`, `LIVE_SYNA_SERVICE_TOKEN=e2e-unreachable` (để AI "bật nhưng không dùng được", câu tư vấn chờ nhân viên), `LIVE_SYNA_AI_TIMEOUT_MS=3000`;
  - server poll (18085) như cũ.

  Chạy `node e2e/live-syna-qa.e2e.cjs` với `E2E_SEED`, `E2E_RESULTS`, `E2E_BASE_URL`, `E2E_BASE_URL_NOAI`, `E2E_BASE_URL_POLL`. Mong đợi: 29 PASS (28 ca cũ cộng TC41), 0 FAIL, 19 NOT RUN như cũ.
- [ ] **Step 2: Trình duyệt** (server 18085, tài khoản fixture, chặn mọi request tới `/api/chat` bằng monkeypatch `fetch` như lần trước):
  - hỏi một sản phẩm ngoài phiên, thấy câu "Tiếc quá…" và nút "Hỏi chatbot Syna";
  - bấm nút thì khung chatbot mở, không có thẻ sản phẩm, không có nút `livepick`;
  - nút "Chat với Syna" vẫn mở chatbot.
- [ ] **Step 3: Test còn lại:**
  - pytest của `live-syna-service`;
  - mọi unit test PHP của phân hệ live, chạy riêng từng file như lần test lại trước;
  - `git diff 910c56f3^ -- frontend/views/components/ai_chat_widget.php` rỗng;
  - `git grep -n live_syna -- ai-service-flask/chatbot_service` rỗng;
  - `StartedAt` của `skinsyntax-ai` vẫn như ở Task 5;
  - `git diff --check`.
- [ ] **Step 4: Tài liệu.** Viết `update_live_syna_service.md` theo văn phong báo cáo của dự án (văn xuôi, không gạch đầu dòng chấm tròn, không gạch dài, thuật ngữ kỹ thuật giữ tiếng Anh), gồm:
  - lý do tách;
  - kiến trúc (tóm tắt mục 6 của spec);
  - cấu trúc thư mục;
  - biến môi trường;
  - cách triển khai (Task 5, Task 7 Step 6);
  - kết quả kiểm thử.

  Trong `update_live_syna_qa.md`, sửa bảng cấu hình (dòng `LIVE_SYNA_AI_ENDPOINT` và câu về `SEARCH_INTERNAL_TOKEN`) theo service mới, ghi kết quả TC41. Các mục lịch sử giữ nguyên.
- [ ] **Step 5: Dọn dẹp:** dừng các server fixture và Redis tạm, xóa database test bằng `scratchpad/e2e2/dropdb.php`, kiểm các cổng 18083 đến 18087 đã trống.
- [ ] **Step 6:** detect-changes, commit `docs(live): document the standalone live Syna service`.
