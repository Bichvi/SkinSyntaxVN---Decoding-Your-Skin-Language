# Admin quản lý luật xung đột thành phần — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Admin thêm/sửa/bật-tắt/xóa luật xung đột trên một trang admin; luật có hiệu lực ở giỏ hàng, quét nhãn, chatbot.

**Architecture:** Luật admin lưu MongoDB `conflict_rules_custom`, ghép sau luật YAML trong `graph_sync.conflicts.load_rule_set()` (cache 60 giây mỗi tiến trình). AI service sở hữu kiểm tra + API nội bộ; lưu xong thì ghi lại cạnh `CONFLICTS_WITH` và tăng cache generation. PHP chỉ là giao diện + proxy.

**Tech Stack:** Python 3 / Flask / pymongo / neo4j driver / pytest; PHP 8 MVC; Bootstrap 5 + JS thuần; Playwright.

**Spec:** `docs/superpowers/specs/2026-12-12-admin-conflict-rules-design.md`

## Global Constraints

- Collection: `conflict_rules_custom`; `rule_id` luôn có tiền tố `custom_`, chỉ mục duy nhất.
- severity ∈ `high|medium|low`; timing ∈ `same_routine|same_session|ok_alternate_days`; evidence ∈ `strong|moderate|limited` (mặc định `moderate`); `advice_vi`, `source` bắt buộc.
- Mỗi phần tử của `a`/`b` phải là khóa trong `ingredient_aliases.yaml` hoặc tên nhóm trong `groups` của YAML.
- Luật admin lỗi: bỏ qua + log. Luật YAML lỗi: vẫn ném `RuleError` như cũ. Mongo hỏng: chỉ dùng YAML.
- TTL ghép luật: 60 giây. `load_rule_set(path=...)` có path thì KHÔNG đọc Mongo.
- Danh sách hoạt chất chọn được: role `active` hoặc `uv_filter`.
- Xác thực nội bộ: header `X-Internal-Token` = `SEARCH_INTERNAL_TOKEN`, dùng lại `search_service.routes.is_authorized`.
- Pytest: đặt rỗng `MONGO_URI` và dùng Mongo giả (mongomock hoặc fake object); không chạm Atlas. Không chạy hàng loạt `backend/tests`.
- Không commit (người dùng chưa yêu cầu); không ghi Co-Authored-By Claude.

## Review Focus

- Hai admin cùng tạo luật trùng `rule_id` → lỗi 409 rõ ràng, không ghi đè. (Task 3)
- Admin tắt/xóa luật → cảnh báo giỏ biến mất (cache cart:analyze bị vô hiệu bằng generation). (Task 2, 5)
- Luật mà A và B chỉ gồm cùng một hoạt chất → sinh 0 cặp → API trả lỗi "luật không sinh cặp nào". (Task 1)
- Neo4j tắt khi lưu → luật vẫn lưu Mongo, API trả `synced: false` kèm cảnh báo; giỏ vẫn đúng qua đường văn bản (rule set). (Task 2, 3)
- Nội dung tiếng Việt / ký tự HTML trong `advice_vi` → lưu nguyên, hiển thị đã escape. (Task 3, 4)

---

### Task 1: Nạp + kiểm tra luật admin, ghép vào RuleSet

**Files:**
- Create: `ai-service-flask/graph_sync/custom_rules.py`
- Modify: `ai-service-flask/graph_sync/conflicts.py` (`load_rule_set`, ~dòng 85-121)
- Test: `ai-service-flask/tests/graph_sync/test_custom_rules.py`

**Interfaces:**
- Produces:
  - `CUSTOM_COLLECTION = "conflict_rules_custom"`, `CUSTOM_PREFIX = "custom_"`, `RULESET_TTL_SECONDS = 60`
  - `validate_custom_rule(doc: Mapping, groups: Mapping[str, list[str]], known_keys: set[str]) -> tuple[ConflictRule | None, dict[str, str]]` — lỗi theo tên trường (`rule_id`, `a`, `b`, `severity`, `timing`, `evidence`, `advice_vi`, `source`, `pairs`).
  - `load_custom_rules(db, groups, known_keys) -> list[ConflictRule]` — chỉ `enabled: true`, sắp theo `rule_id`, bỏ qua luật lỗi (log warning có rule_id).
  - `load_rule_set(path=None, *, include_custom: bool | None = None) -> RuleSet` — `include_custom` mặc định `path is None`; kết quả có custom được cache 60 s; `invalidate_rule_set_cache() -> None`.
  - `load_yaml_groups() -> dict[str, list[str]]` (nhóm của YAML, dùng cho UI/kiểm tra).

- [ ] **Step 1: Viết test hỏng**
  - `test_valid_rule_expands_groups`: doc `{rule_id:"custom_bpo_vitc", a:["benzoyl_peroxide"], b:["vitamin_c"], severity:"medium", timing:"same_session", advice_vi:"x", source:"y"}` → ConflictRule với `b == ("ascorbic_acid",)`, errors `{}`.
  - `test_missing_source_and_bad_severity`: errors có khóa `source` và `severity`.
  - `test_unknown_key_rejected`: `a:["khong_ton_tai"]` → `"a" in errors`.
  - `test_prefix_required`: `rule_id:"retinoid_aha"` → `"rule_id" in errors`.
  - `test_no_pairs_rejected`: `a:["retinol"], b:["retinol"]` → `"pairs" in errors`.
  - `test_load_skips_bad_and_disabled`: fake db có 1 luật hợp lệ, 1 lỗi, 1 `enabled:false` → trả 1 luật.
  - `test_load_rule_set_merges_after_yaml`: patch db → `ids[:11]` là luật YAML, luật cuối là `custom_...`.
  - `test_path_given_skips_mongo` và `test_db_down_yaml_only` (get db ném lỗi → 11 luật).
  - `test_ttl_cache`: hai lần gọi trong 60 s chỉ đọc db một lần; sau `invalidate_rule_set_cache()` đọc lại.
- [ ] **Step 2:** `cd ai-service-flask; $env:MONGO_URI=""; python -m pytest tests/graph_sync/test_custom_rules.py -q` → FAIL (import error).
- [ ] **Step 3: Cài đặt.** Lấy db qua `search_service.catalog.get_mongo_db()` (import trễ, bọc try). Khóa hợp lệ = `graph_sync.ingredients.load_aliases().keys()`. Tách phần kiểm tra severity/timing/evidence trong `load_rule_set` thành helper dùng chung để không lặp. Cache: biến module `(timestamp, RuleSet)` dùng `time.monotonic()`.
- [ ] **Step 4:** chạy lại test trên + `python -m pytest tests/graph_sync tests/label_service -q` → PASS, test cũ không đổi.

### Task 2: Áp dụng luật: ghi Neo4j + vô hiệu cache

**Files:**
- Create: `ai-service-flask/graph_sync/conflict_apply.py`
- Modify: `ai-service-flask/graph_sync/__main__.py` (`run_conflicts_only` gọi lại `compute_conflict_pairs`)
- Modify: `ai-service-flask/graph_sync/rules.py` (`conflict_pairs()` không tham số phải dùng `load_rule_set()` đã ghép — kiểm tra nó đang đọc YAML qua đâu, đổi sang rule set ghép)
- Test: `ai-service-flask/tests/graph_sync/test_conflict_apply.py`

**Interfaces:**
- Consumes: `load_rule_set`, `invalidate_rule_set_cache` (Task 1).
- Produces: `apply_conflict_rules(*, driver_factory=None, publish=None) -> dict` trả `{"rules": int, "conflict_pairs": int, "synced": bool, "warning": str | None}`. Thứ tự: `invalidate_rule_set_cache()` → tính cặp → ghi Neo4j bằng `GraphLoader.load_conflicts` (lỗi → `synced False`, `warning`) → `pubsub.publish_invalidate("conflict_rules")`.

- [ ] **Step 1: Test hỏng:** `test_apply_writes_pairs_and_publishes` (loader giả ghi nhận số cặp = số cặp từ rule set có luật custom; `publish` giả được gọi với `"conflict_rules"`); `test_neo4j_down_still_publishes` (`driver_factory` ném lỗi → `synced is False`, publish vẫn gọi).
- [ ] **Step 2:** chạy → FAIL.
- [ ] **Step 3:** cài đặt; `run_conflicts_only` dùng chung hàm tính cặp.
- [ ] **Step 4:** `python -m pytest tests/graph_sync -q` → PASS.

### Task 3: API nội bộ Flask

**Files:**
- Create: `ai-service-flask/conflict_rules_service/__init__.py`, `ai-service-flask/conflict_rules_service/routes.py`
- Modify: `ai-service-flask/chatbot_service/chatbot_flask.py` (đăng ký blueprint cạnh `label_bp`, cùng mẫu try/except)
- Test: `ai-service-flask/tests/conflict_rules_service/test_routes.py`

**Interfaces:**
- Consumes: Task 1, Task 2.
- Produces (blueprint `conflict_rules_bp`, mọi route 401 nếu `is_authorized()` sai):
  - `GET /api/internal/conflict-rules` → `{"base_rules":[{id,a,b,severity,timing,evidence,advice_vi,source}], "custom_rules":[... + enabled, updated_by, updated_at], "ingredients":[{key,inci,name_vi}], "groups":[{name,keys}]}`. `a`/`b` trả dạng gốc (tên nhóm hoặc khóa), không mở rộng.
  - `POST /api/internal/conflict-rules` body có `actor` (email admin) → 201 `{"rule": ..., "pairs": int, "apply": {...}}`; 422 `{"errors": {...}}`; 409 khi trùng `rule_id`.
  - `PUT /api/internal/conflict-rules/<rule_id>` (đổi được mọi trường trừ `rule_id`; dùng cho bật/tắt) → 200 / 404 / 422.
  - `DELETE /api/internal/conflict-rules/<rule_id>` → 200 / 404.
  - Ghi Mongo bằng `insert_one` / `update_one` / `delete_one`; tạo chỉ mục duy nhất `rule_id` khi khởi tạo (bỏ qua lỗi). Sau mỗi ghi gọi `apply_conflict_rules()`.

- [ ] **Step 1: Test hỏng** (Flask test client, mongomock hoặc fake collection, patch `apply_conflict_rules`): 401 không token; GET có 11 `base_rules`; POST hợp lệ 201 + apply được gọi; POST trùng 409; POST thiếu source 422 có `errors.source`; PUT `enabled:false` 200; DELETE không tồn tại 404; `advice_vi` chứa `<b>Đừng</b> dùng` lưu nguyên.
- [ ] **Step 2:** chạy → FAIL.
- [ ] **Step 3:** cài đặt.
- [ ] **Step 4:** `python -m pytest tests/conflict_rules_service tests/graph_sync -q` → PASS.

### Task 4: PHP client, controller, route, menu, giao diện

**Files:**
- Create: `backend/app/services/ConflictRuleClient.php` (theo mẫu `SearchRecommendClient.php`: base URL + `SEARCH_INTERNAL_TOKEN`, timeout 15 s)
- Create: `backend/app/controllers/AdminConflictRuleController.php` (theo mẫu `AdminSearchOpsController.php`: `requireAdmin`, `render`)
- Create: `frontend/views/admin/conflict_rules.php`, `frontend/public/assets/js/admin-conflict-rules.js`
- Modify: `backend/public/index.php` và `frontend/public/index.php` (require + `case`), `frontend/views/admin/layouts/header.php` (mục menu sau `admin_search_ops`: icon `bi bi-exclamation-triangle-fill`, nhãn "Xung đột thành phần", meta "Luật cảnh báo giỏ hàng")
- Test: `backend/tests/unit/AdminConflictRuleControllerTest.php`

**Interfaces:**
- Consumes: API Task 3.
- Produces: `ConflictRuleClient::list(): array`, `create(array $rule, string $actor): array`, `update(string $id, array $rule, string $actor): array`, `delete(string $id, string $actor): array` — mỗi hàm trả `['status'=>int, 'body'=>array]`.
- Routes: `admin_conflict_rules` (GET trang), `admin_conflict_rules_api` (POST JSON, tham số `op` = `create|update|delete`; kiểm CSRF token phiên giống các form admin khác; chuyển nguyên status + body từ AI service).

- [ ] **Step 1: Test hỏng** (client giả tiêm qua constructor): không phải admin → 403; thiếu CSRF → 419/403 theo quy ước hiện có; `op` lạ → 400; 422 từ AI được chuyển nguyên.
- [ ] **Step 2:** `php backend/tests/unit/AdminConflictRuleControllerTest.php` (chạy đúng cách các test unit cùng thư mục) → FAIL.
- [ ] **Step 3:** cài đặt controller/client/route/menu. View: bảng luật (nhãn "Gốc" xám cho luật YAML, chỉ xem), nút "Thêm luật", modal form: A/B chọn nhiều có ô tìm kiếm (hoạt chất + nhóm), mức độ, thời điểm, mức bằng chứng, lời khuyên, nguồn, Bật/Tắt; nút xóa có `confirm()`; hiện lỗi theo trường từ 422; hiện số cặp sinh ra và cảnh báo khi `synced:false`. Mọi chuỗi ra HTML đi qua `h()` (PHP) / `textContent` (JS).
- [ ] **Step 4:** test PASS; `php -l` cho mọi file PHP mới/sửa.

### Task 5: Kiểm tra trên app thật

**Files:**
- Create: `e2e/admin-conflict-rules.e2e.cjs` (theo mẫu `e2e/cart-insights.playwright.cjs`)

- [ ] **Step 1:** Viết E2E: admin đăng nhập → tạo `custom_e2e_<timestamp>` với hai hoạt chất chọn từ hai sản phẩm có sẵn trong catalog chưa có luật nào giữa chúng → khách thêm hai sản phẩm vào giỏ → thấy cảnh báo (đợi ≤ 70 s) → tắt luật → cảnh báo biến mất → `finally` xóa luật.
- [ ] **Step 2:** chạy theo `.claude/skills/e2e/SKILL.md` trên localhost → PASS. Không chạy được thì ghi `E2E NOT RUN` và lý do.
- [ ] **Step 3:** `git diff --check`; GitNexus `detect_changes --scope all`; tổng kết file đã đổi. Không commit.
