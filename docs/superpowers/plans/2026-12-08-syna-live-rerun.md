# Phát lại livestream Syna: kế hoạch triển khai

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Admin bấm "Phát lại livestream" để một phiên Syna đã phát xong lên sóng lại ở `/live` như phiên đang phát, deal và giữ suất chạy bình thường.

**Architecture:** Mỗi lần phát lại là một tài liệu trong collection mới `ai_live_reruns`; campaign gốc không bị sửa. `LiveController::findAiIdolLive` (chỗ duy nhất PHP đọc "phiên Syna đang phát") thêm nhánh dự phòng: không có campaign `LIVE` thật thì lấy phiên phát lại đang chạy và trả về đúng hình dạng mảng cũ, kèm `video_url` (bản ghi R2) và `rerun_id`. Trang admin AI Idol có thêm một khối nhỏ gọi ba route mới.

**Tech Stack:** PHP 8.2 (MVC tự viết, `mongodb/mongodb`), MongoDB Atlas, JavaScript thuần, test PHP dạng script `$check` (`php backend/tests/unit/X.php`), test JS `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-08-syna-live-rerun-design.md`

## Global Constraints

- Không sửa `ai-idol-service`, không sửa tài liệu campaign trong `ai_idol_campaigns`, không đổi logic deal, giữ suất, thanh toán (`MascotDeal`, `MascotLiveClock`, checkout).
- Collection mới: `ai_live_reruns`. Thời lượng phát lại = `ends_at − started_at` của campaign gốc, thiếu thì 1800 giây, kẹp trong [60, 43200].
- Phiên phát lại "đang phát" khi `started_at <= now < ends_at`. Kết thúc sớm: đặt `ended_at`, `ended_by`, và `ends_at = now`.
- Campaign phát lại được: `platforms` chứa `internal`, `status` thuộc `COMPLETED` hoặc `PARTIAL_FAILURE`, có `replay.video_url` khác rỗng.
- Campaign `LIVE` thật luôn thắng phiên phát lại. Không cho hai phiên Syna phát cùng lúc. Thông báo từ chối: "Đang có phiên Syna phát trên kênh nội bộ. Hãy kết thúc phiên đó trước."
- Route mới chỉ dành cho admin (`checkAdmin()`), POST phải qua `verifyCsrf()` của `AdminAiIdolController`.
- Khách không thấy chữ "phát lại" ở bất cứ đâu.
- `findAiIdolLive` không bao giờ ném lỗi; dữ liệu hỏng thì trả `null`.
- Test không chạm Atlas: unit dùng fake, tích hợp chỉ chạy với `MONGO_URI` trỏ `127.0.0.1` và database `skinsyntax_live_test_*`.
- Trước khi sửa một symbol có sẵn phải chạy GitNexus impact (`node .gitnexus/run.cjs impact "<symbol>" --direction upstream --repo .`) và báo rủi ro; HIGH/CRITICAL thì dừng hỏi người dùng.
- Không commit trừ khi người dùng yêu cầu (AGENTS.md). Bước "Commit" trong các task dưới chỉ thực hiện khi đã được cho phép; nếu chưa thì bỏ qua và ghi lại.

## Review Focus

1. Phiên phát lại hết giờ trong lúc khách đang mở trang: lần gọi deal/giữ suất kế tiếp phải coi như không còn phiên (`findAiIdolLive` trả `null`), không mở deal. Test ở Task 1 (`isActive` biên `now == ends_at`) và Task 2 (`liveView` không bịa trạng thái).
2. Admin bấm "Phát lại" hai lần liên tiếp (double click hoặc hai tab): lần hai nhận 409, chỉ có một tài liệu. Test ở Task 3 (`startRerun` kiểm `active()` ngay trước khi gọi `start()`; nút ở Task 4 khóa đến khi có phản hồi).
3. Bấm "Kết thúc" cho phiên đã tự hết giờ hoặc `rerun_id` sai định dạng: hết giờ trả 200, sai định dạng trả 400, không lỗi 500. Test ở Task 3.
4. Campaign gốc bị xóa sau khi tạo phiên phát lại: `/live` không lỗi, coi như không có phiên Syna. Test ở Task 2.
5. Campaign thiếu `started_at`/`ends_at` hoặc giá trị ngược (ends < started): thời lượng rơi về 1800 hoặc kẹp 60. Test ở Task 1.

---

### Task 1: Service `SynaRerun` (logic thuần + kho dữ liệu)

**Files:**
- Create: `backend/app/services/SynaRerun.php`
- Test: `backend/tests/unit/SynaRerunTest.php`

**Interfaces:**
- Produces (dùng ở Task 2, 3):
  - `SynaRerun::COLLECTION = 'ai_live_reruns'`, `MIN_SECONDS = 60`, `MAX_SECONDS = 43200`, `DEFAULT_SECONDS = 1800`
  - `static rerunLength(int $startedTs, int $endsTs): int`
  - `static isEligible(array $campaign): bool` — nhận campaign dạng mảng PHP thuần (`platforms`, `status`, `replay.video_url`)
  - `static isActive(array $rerun, int $now): bool` — `$rerun` có `started_at_ts`, `ends_at_ts`
  - `static liveView(array $rerun, array $base): array` — `$base` là mảng hình dạng `findAiIdolLive`; trả bản sao với `started_at_ts`, `ends_at_ts`, `duration_seconds` lấy từ `$rerun`, `status = 'LIVE'`, thêm `video_url`, `rerun_id`
  - `__construct($db)` (Database thật hoặc fake có thuộc tính `ai_live_reruns`)
  - `active(int $now, string $campaignId = ''): ?array` — trả `['id','campaign_id','video_url','duration_seconds','started_at_ts','ends_at_ts']` của tài liệu đang phát mới nhất (sort `started_at` -1), hoặc `null`
  - `start(array $campaign, string $adminId, int $now): array` — `$campaign` gồm `id`, `started_at_ts`, `ends_at_ts`, `duration_seconds`, `replay` (`video_url`, `duration`); chèn tài liệu, trả cùng hình dạng như `active()`
  - `stop(string $rerunId, string $adminId, int $now): bool` — chỉ cập nhật tài liệu còn `ends_at > now`; trả `true` cả khi không có gì để dừng
  - `ensureIndexes(): void` — chỉ mục `{ends_at: -1}`

- [ ] **Step 1: Viết test thất bại** `SynaRerunTest.php` theo khuôn `$check` của `backend/tests/unit/AdminMascotDealsTest.php`, gồm:
  - `rerunLength(1000, 2800) === 1800`; `rerunLength(0, 0) === 1800`; `rerunLength(1000, 1010) === 60`; `rerunLength(0, 100000) === 43200`; `rerunLength(2000, 1000) === 1800`
  - `isEligible` đúng với `['platforms'=>['internal'],'status'=>'COMPLETED','replay'=>['video_url'=>'https://x/a.mp4']]`; sai khi thiếu `internal`, khi `status='LIVE'`, khi `video_url` rỗng; đúng với `PARTIAL_FAILURE`
  - `isActive(['started_at_ts'=>100,'ends_at_ts'=>200], 100)` true, `…199` true, `…200` false, `…99` false
  - `liveView` giữ `id`, `name`, `product_ids`, `numbers`, `program` của `$base`; ghi đè `started_at_ts`, `ends_at_ts`, `duration_seconds`; `status === 'LIVE'`; có `video_url`, `rerun_id`
  - Với fake collection ghi lại `insertOne`/`updateOne`/`findOne`: `start()` chèn đúng `campaign_id`, `video_url`, `created_by`, `ends_at - started_at == rerunLength(...)`, `duration_seconds` lấy `replay.duration` (thiếu thì `duration_seconds` của campaign); `stop()` gửi bộ lọc có `ends_at > now` và `$set` gồm `ended_at`, `ended_by`, `ends_at`; `active()` gửi bộ lọc `started_at <= now`, `ends_at > now`, thêm `campaign_id` khi truyền id
- [ ] **Step 2: Chạy** `php backend/tests/unit/SynaRerunTest.php` → FAIL (class chưa có).
- [ ] **Step 3: Viết** `backend/app/services/SynaRerun.php` theo Interfaces. Thời điểm lưu dạng `MongoDB\BSON\UTCDateTime`; `active()` đổi sang giây nguyên. `rerun_id` là chuỗi `_id`.
- [ ] **Step 4: Chạy lại** → mọi dòng PASS, exit 0. `php -l backend/app/services/SynaRerun.php`.
- [ ] **Step 5: Test tích hợp** `backend/tests/integration/syna_rerun_store_test.php`: tự thoát nếu `MONGO_URI` không chứa `127.0.0.1` hoặc DB không bắt đầu bằng `skinsyntax_live_test_`; start → active thấy → stop → active `null` → stop lần hai vẫn `true`; xóa database test khi xong. Chạy: `MONGO_URI=mongodb://127.0.0.1:27017 MONGO_DB_NAME=skinsyntax_live_test_rerun php backend/tests/integration/syna_rerun_store_test.php`. Không có MongoDB cục bộ thì ghi "NOT RUN" và lý do.
- [ ] **Step 6: Commit** (chỉ khi được phép): `feat(live): add Syna rerun store`.

### Task 2: `findAiIdolLive` nhận phiên phát lại, `/live` dùng video R2

**Files:**
- Modify: `backend/app/controllers/LiveController.php:397-440` (`findAiIdolLive`)
- Modify: `frontend/views/live.php:372-373` (thuộc tính `src` của `#aiIdolLiveVideo`)
- Test: `backend/tests/unit/SynaRerunLiveViewTest.php`

**Interfaces:**
- Consumes: `SynaRerun::active`, `SynaRerun::liveView` (Task 1)
- Produces: `findAiIdolLive()` có thể trả thêm khóa `video_url` (string URL) và `rerun_id`; phiên thật không có hai khóa này.

- [ ] **Step 1: Impact** `node .gitnexus/run.cjs impact "findAiIdolLive" --direction upstream --repo .` → báo lại số caller (dự kiến 4: trang `/live`, `streamAiIdolLiveVideo`, thêm vào giỏ, deal/checkout mascot) và mức rủi ro.
- [ ] **Step 2: Viết test thất bại** `SynaRerunLiveViewTest.php` cho hàm tĩnh mới `public static function resolveAiIdolLive(?array $liveBase, ?array $rerun, ?array $rerunBase): ?array` trong `LiveController` (hàm thuần, test không cần MongoDB). Kiểm:
  - `resolveAiIdolLive($real, $rerun, $rerunBase) === $real` (phiên thật thắng)
  - `resolveAiIdolLive(null, $rerun, $base)` trả `liveView($rerun, $base)`
  - `resolveAiIdolLive(null, $rerun, null) === null` (campaign gốc đã mất)
  - `resolveAiIdolLive(null, null, null) === null`
- [ ] **Step 3: Chạy** `php backend/tests/unit/SynaRerunLiveViewTest.php` → FAIL.
- [ ] **Step 4: Sửa** `findAiIdolLive`: giữ nguyên truy vấn campaign `LIVE` thật; nếu không có, gọi `(new SynaRerun($mongoDb))->active(time(), $campaignId)`, nạp campaign theo `_id = campaign_id` không lọc trạng thái, map bằng đúng đoạn map hiện có (rút thành hàm riêng, không đổi kết quả cho phiên thật), rồi `resolveAiIdolLive`. Mọi lỗi vẫn bị `catch` trả `null`.
- [ ] **Step 5: Sửa** `live.php`: `src` = `$aiIdolLive['video_url']` khi khác rỗng, ngược lại giữ URL `r=ai_idol_live_video` như cũ. Không thêm chữ nào cho khách.
- [ ] **Step 6: Chạy** test Step 2 → PASS; chạy lại các test hiện có liên quan: `php backend/tests/unit/AdminMascotDealsTest.php`, mọi file `backend/tests/unit/Mascot*Test.php`, `node --test frontend/public/assets/js/tests/ai-idol-live.test.js` → PASS. `php -l` hai file đã sửa.
- [ ] **Step 7: Commit** (chỉ khi được phép): `feat(live): serve an active Syna rerun as the current mascot live`.

### Task 3: Route admin bắt đầu, dừng, liệt kê phát lại

**Files:**
- Modify: `backend/app/controllers/AdminAiIdolController.php` (thêm khối "Phát lại livestream" sau khối Deal livestream, khoảng dòng 1505 trở đi)
- Modify: `backend/app/routes/ai_idol.php` (thêm 3 route)
- Modify: `frontend/public/index.php:127-138` (thêm 3 tên route vào danh sách route AI Idol)
- Test: `backend/tests/unit/AdminSynaRerunTest.php`

**Interfaces:**
- Consumes: `SynaRerun` (Task 1)
- Produces (Task 4 gọi qua HTTP):
  - `GET index.php?r=admin_ai_idol_reruns` → `{ok:true, now:int, active:{rerun_id, campaign_id, name, ends_at_ts}|null, campaigns:[{id, name, completed_at_ts}]}` (tối đa 20, mới nhất trước)
  - `POST index.php?r=admin_ai_idol_rerun_start` body JSON `{csrf, campaign_id}` → 200 `{ok:true, rerun:{…như active}}`; 400 id sai; 404 không thấy campaign; 422 campaign không phát lại được; 409 đang có phiên (thông báo ở Global Constraints)
  - `POST index.php?r=admin_ai_idol_rerun_stop` body JSON `{csrf, rerun_id}` → 200 `{ok:true}` (kể cả đã hết giờ); 400 id sai
  - `public function setRerunDeps(array $deps): void` với khóa `store` (đối tượng có `active/start/stop`), `campaign` (fn(id): ?array thuần, gồm `platforms`, `status`, `replay`, `name`, `started_at_ts`, `ends_at_ts`, `duration_seconds`), `liveExists` (fn(): bool, có campaign `LIVE` thật đang trong giờ), `eligible` (fn(): array), `now` (fn(): int), `input` (fn(): array) — theo đúng kiểu `setLiveDealDeps`
  - Phương thức: `reruns()`, `startRerun()`, `stopRerun()`

- [ ] **Step 1: Impact** cho `AdminAiIdolController` (thêm phương thức mới, không sửa phương thức cũ) và cho danh sách route trong `frontend/public/index.php`; báo rủi ro.
- [ ] **Step 2: Viết test thất bại** `AdminSynaRerunTest.php`, cùng khuôn `AdminMascotDealsTest.php` (fake qua `setRerunDeps`, kịch bản quyền chạy tiến trình con):
  - start hợp lệ → 200, `store->start` được gọi một lần với `adminId` của phiên
  - `liveExists` true → 409, có câu thông báo, không gọi `start`
  - `store->active` khác `null` → 409, không gọi `start`
  - campaign `status='LIVE'` hoặc thiếu `video_url` → 422; campaign `null` → 404; `campaign_id='abc'` → 400
  - stop với id hợp lệ → 200 và gọi `store->stop`; `rerun_id='x'` → 400; gọi stop hai lần → cả hai 200
  - GET `reruns` trả `active` và `campaigns` từ fake
  - Tiến trình con: khách vãng lai POST start không gọi `start`; khách hàng thấy `DENIED_VIEW`; CSRF sai có chữ `CSRF`, không gọi `start`; admin + CSRF đúng gọi `start`
- [ ] **Step 3: Chạy** `php backend/tests/unit/AdminSynaRerunTest.php` → FAIL.
- [ ] **Step 4: Viết** ba phương thức + `setRerunDeps`, trả JSON qua `liveDealJson` có sẵn. `adminId` lấy như `saveLiveDeal` (`ma_nv`, rồi `id`, rồi `email`). Mặc định thật: `liveExists` truy vấn `ai_idol_campaigns` cùng bộ lọc với `findAiIdolLive`; `eligible` truy vấn cùng bộ lọc với `findAiIdolReplays` (projection `name`, `completed_at`, sort `completed_at` -1, limit 20); `campaign` đọc theo `_id` và đổi BSON sang mảng thuần. Gọi `ensureIndexes()` trong `startRerun` bọc `try`.
- [ ] **Step 5: Thêm route** `admin_ai_idol_reruns` (GET `reruns`), `admin_ai_idol_rerun_start` (POST `startRerun`), `admin_ai_idol_rerun_stop` (POST `stopRerun`) vào `backend/app/routes/ai_idol.php` và danh sách trong `frontend/public/index.php`.
- [ ] **Step 6: Chạy** test Step 2 → PASS; `php backend/tests/unit/AdminMascotDealsTest.php` và test route hiện có `php backend/tests/unit/BrokenRoutesWiringTest.php` → PASS; `php -l` ba file.
- [ ] **Step 7: Commit** (chỉ khi được phép): `feat(admin): start and stop Syna live reruns`.

### Task 4: Khối "Phát lại livestream" trong trang admin AI Idol

**Files:**
- Create: `frontend/public/assets/js/admin-syna-rerun.js`
- Modify: `frontend/views/admin/ai_idol/index.php` (thêm `<section id="synaRerunPanel">` sau `#idolHealth` dòng 92; thêm `'admin-syna-rerun.js'` vào `$studioScripts` dòng 12)
- Test: `frontend/public/assets/js/tests/admin-syna-rerun.test.js`

**Interfaces:**
- Consumes: ba route của Task 3, `window.AI_IDOL_CSRF`
- Produces: module UMD giống `admin-mascot-deals.js`, export `_test` gồm:
  - `formatRemaining(seconds: number): string` → `"mm:ss"`, âm thì `"00:00"`, từ 3600 trở lên `"h:mm:ss"`
  - `panelModel(data): {mode:'active'|'idle'|'empty', …}` — `active` khi `data.active` khác `null`; `empty` khi không có phiên nào phát lại được

- [ ] **Step 1: Viết test thất bại**: `formatRemaining(0)==='00:00'`, `formatRemaining(65)==='01:05'`, `formatRemaining(-3)==='00:00'`, `formatRemaining(3725)==='1:02:05'`; `panelModel` cho ba trạng thái; HTML danh sách thoát ký tự tên campaign (`<b>` thành `&lt;b&gt;`).
- [ ] **Step 2: Chạy** `node --test frontend/public/assets/js/tests/admin-syna-rerun.test.js` → FAIL.
- [ ] **Step 3: Viết** module. Giao diện:
  - Tiêu đề "Phát lại livestream"
  - Trạng thái chờ: danh sách phiên, mỗi dòng có nút **Phát lại livestream**; bấm thì hỏi `confirm('Phát lại "<tên>" trên trang Live ngay bây giờ?')`, gửi start, khóa nút đến khi có phản hồi, lỗi thì hiện `message` của server
  - Đang phát: tên phiên, "Đang phát lại · còn mm:ss" (đếm theo `ends_at_ts` và độ lệch `now` của server), link `index.php?r=live&view=syna` mở tab mới, nút **Kết thúc** (hỏi xác nhận)
  - Hết giờ hoặc sau khi Kết thúc: tải lại danh sách. Làm mới định kỳ mỗi 15 giây.
  - Kiểu dáng dùng lớp sẵn có (`studio-panel`, `idol-btn`, `studio-message`).
- [ ] **Step 4: Chạy** test JS → PASS; `node --test frontend/public/assets/js/tests/admin-mascot-deals.test.js` vẫn PASS; `php -l frontend/views/admin/ai_idol/index.php`.
- [ ] **Step 5: Commit** (chỉ khi được phép): `feat(admin): Syna rerun panel in AI Idol studio`.

### Task 5: Kiểm tra toàn bộ trên localhost

**Files:** không sửa code. Ghi kết quả vào `update_syna_live_rerun.md` ở gốc repo (theo quy ước `update_<tên_công_việc>.md`).

- [ ] **Step 1:** Hỏi người dùng đồng ý trước, vì bước này ghi một tài liệu vào `ai_live_reruns` trên Atlas. Người dùng tự đăng nhập tài khoản admin trên localhost; Claude không gõ mật khẩu.
- [ ] **Step 2:** Mở `http://localhost/.../index.php?r=admin_ai_idol`, bấm Phát lại phiên "5 sản phẩm 11/11" (`6af335aa9600bfe53bfda8bf`). Kỳ vọng: khối chuyển sang "Đang phát lại · còn 29:5x".
- [ ] **Step 3:** Ở tab khách vãng lai mở `/live`: thấy badge LIVE, video R2 đang chạy và tua đúng vị trí, thẻ sản phẩm đang giới thiệu đổi theo, không có chữ "phát lại". Thêm một sản phẩm vào giỏ từ phiên: thành công.
- [ ] **Step 4:** Bấm Kết thúc ở admin; tải lại `/live`: không còn phiên Syna đang phát.
- [ ] **Step 5:** Kiểm qua container PHP: campaign `6af335aa…` vẫn `COMPLETED`, `replay.video_url` còn nguyên; tài liệu rerun có `ended_at`.
- [ ] **Step 6:** `git diff --check`; `node .gitnexus/run.cjs detect-changes --scope all --repo .` và báo kết quả. Ghi file `update_syna_live_rerun.md`: file đã đổi, lệnh đã chạy và kết quả, việc bỏ qua, lưu ý deploy (web thật chỉ thấy phát lại sau khi deploy).
