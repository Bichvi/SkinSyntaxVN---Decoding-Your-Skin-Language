# Thực nghiệm Single-agent vs Multi-agent cho kịch bản video Syna: kế hoạch triển khai

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Đo bằng số liệu xem Script Council (2 agent CrewAI: Biên kịch → Biên tập trưởng) có tạo kịch bản video sản phẩm tốt hơn một LLM viết một mình hay không, và Biên tập trưởng đóng góp được bao nhiêu. Kết quả phải đủ để đưa vào chương thực nghiệm của báo cáo.

**Architecture:** Có một bộ harness chỉ đọc dữ liệu, đặt trong `report/ai-idol-multiagent-eval/`. Bộ này chạy theo 6 pha:
1. Xuất dữ liệu 30 sản phẩm (chỉ đọc Mongo và Chroma).
2. Sinh kịch bản nhánh **A** (single-agent).
3. Sinh kịch bản nhánh **B1/B2** (bản nháp của Biên kịch và kịch bản cuối của Script Council).
4. Chấm tự động bằng validator của hệ thống.
5. Chấm mù cặp đôi bằng LLM-judge.
6. Phân tích thống kê, vẽ biểu đồ và chuẩn bị phiếu cho người chấm.

Mỗi pha chạy trong container dùng một lần (`docker compose run --rm`), có mount source local. Pha 2 đến 5 chặn hẳn kết nối DB. Tất cả kết quả trung gian được lưu ra file, nên chạy lại thì đi tiếp từ chỗ dừng.

**Tech Stack:** Python 3.11 (image `skinsyntax-ai-idol:local`, `skinsyntax-ai-idol-agent:local`), Groq `openai/gpt-oss-20b`, CrewAI 1.15.21, scipy (Wilcoxon, binomtest), matplotlib (Python 3.12 của máy host).

**Spec:** Yêu cầu của người dùng trong phiên 2026-11-26: "làm chi tiết đầy đủ để chứng minh, ghi vào báo cáo". Phần thiết kế ở mục *Thiết kế thực nghiệm* bên dưới chính là spec.

## Thiết kế thực nghiệm (spec)

**Câu hỏi nghiên cứu**
- **RQ1:** Kịch bản cuối của Script Council (B2) có ít lỗi kiểm duyệt hơn và đạt kiểm duyệt ngay lần đầu nhiều hơn kịch bản single-agent (A) không?
- **RQ2:** Khi giám khảo mù (LLM-judge và người) so sánh, B2 có được đánh giá cao hơn A về độ chính xác, độ tự nhiên, độ hấp dẫn và mức an toàn quảng cáo không?
- **RQ3 (ablation):** Biên tập trưởng có thật sự cải thiện bản nháp không? So sánh B1 (bản nháp của Biên kịch) với B2 (bản đã qua Biên tập trưởng). Hai bản này dùng cùng prompt và cùng một lần chạy, nên đây là phép so sánh sạch nhất về vai trò của agent thứ hai.

**Ba nhánh, mỗi sản phẩm sinh 1 lần cho mỗi nhánh**
| Nhánh | Cách sinh | Tương ứng trong production |
|---|---|---|
| A_single | `build_script_prompts(...)` rồi gọi `LLMProvider().invoke` một lần | Nhánh fallback khi không dùng council, `SCRIPT_CANDIDATES=1` |
| B1_writer | Đầu ra task 1 (Biên kịch) của `run_script_council` | Bước trung gian của council |
| B2_council | Đầu ra cuối của `run_script_council` | Chế độ Tự động (`agent_managed`) |

**Biến cố định:** model `openai/gpt-oss-20b` cho mọi nhánh, tắt model dự phòng; purpose `product_video` (7 phần); content_mode `"Giới thiệu sản phẩm"`; config `{"length_mode": None}`. Kiến thức RAG được truy xuất một lần cho mỗi sản phẩm và dùng chung cho cả ba nhánh.

**Mẫu:** 30 sản phẩm thật, lấy phân tầng theo danh mục, seed `20261126`. Chỉ lấy sản phẩm có đủ dữ liệu: `ingredients`, `description` và `usage` không rỗng hoặc khác `"UNKNOWN"`, `price > 0`. Mỗi danh mục lấy tối đa `ceil(30 / số danh mục)` sản phẩm.

**Chỉ số tự động** (tính cho từng kịch bản)
- `det_errors`, `det_warnings`: số issue `severity` error/warning trả về từ `_deterministic_issues(script, snap, "product_video")`, cộng thêm số đếm theo `category` (HARD_FACT_ERROR / SOFT_QUALITY / TECHNICAL) và danh sách `code`.
- `strict_pass`: `validate_script(...)` chạy với `AI_IDOL_RELAXED_AUDIT=false` (luật cố định + LLM auditor) không trả về issue nào có severity error. Đây là chỉ số "đạt kiểm duyệt ngay lần đầu, chưa cần sửa".
- `strict_errors`: số issue error của lần kiểm duyệt nghiêm ngặt.
- `sections_found`: số phần trong 7 phần bắt buộc mà `split_labeled_sections` nhận ra.
- `words`; `est_seconds = words / 2.5` (tốc độ đọc TTS tiếng Việt ước lượng); `in_length = 90 <= est_seconds <= 150`.
- `gen_seconds`: thời gian sinh; `llm_calls`: A = 1, B = 2.
- Chỉ nhánh B có thêm `writer_ms`, `editor_ms` và `editor_changed_pct` (từ log `[SCRIPT-COUNCIL]`).

**LLM-judge (mù, cặp đôi, đổi vị trí):** giám khảo là model khác họ với model viết, `qwen/qwen3.8-27b` (lấy từ danh sách fallback trong config; đổi được bằng env `EVAL_JUDGE_MODEL`). Mỗi cặp (A vs B2) và (B1 vs B2) được chấm 2 lần với vị trí X/Y đảo nhau để triệt tiêu thiên lệch vị trí. Mỗi kịch bản nhận điểm 1–5 cho `accuracy`, `naturalness`, `appeal`, `compliance`, kèm `preferred ∈ {X, Y, tie}`. Giám khảo nhận DATA sản phẩm để kiểm tra độ chính xác. Một cặp được tính là thắng khi cả hai lần chấm cùng chọn một kịch bản; nếu hai lần chọn khác nhau thì tính là hòa.

**Đánh giá của người (tùy chọn nhưng nên có):** phiếu chấm mù gồm 10 sản phẩm đầu tiên theo thứ tự đã xáo trộn. Mỗi sản phẩm có 2 kịch bản A và B2 được gán nhãn ngẫu nhiên P/Q, chấm 4 tiêu chí 1–5 và chọn bản thích hơn. Khóa giải mã nằm ở file riêng. Cần 2–3 người chấm, và người dùng tự tìm người.

**Thống kê:** dữ liệu ghép cặp theo sản phẩm (n = 30).
- Các chỉ số đếm và điểm số: trung bình ± độ lệch chuẩn, trung vị, kiểm định Wilcoxon signed-rank hai phía, kèm hiệu số trung bình.
- Các chỉ số tỉ lệ (`strict_pass`, `in_length`): McNemar exact, tức `binomtest` trên các cặp bất đồng.
- Tỉ lệ thắng của judge: kiểm định dấu (`binomtest`) trên các cặp không hòa.
- Mức ý nghĩa α = 0.05. Mọi p-value được báo cáo đầy đủ, không chỉ ghi "có ý nghĩa".

**Mối đe dọa đến độ tin cậy (phải ghi vào báo cáo):**
1. Prompt của A (có đoạn mẫu few-shot) khác prompt Biên kịch của council, nên phép so sánh A vs B2 là so hai đường production như đang triển khai, không chỉ so số agent. B1 vs B2 mới tách riêng được tác dụng của agent thứ hai.
2. LLM có tính ngẫu nhiên và mỗi nhánh chỉ chạy 1 lần.
3. LLM-judge có thể có thiên lệch.
4. Production đang bật `RELAXED_AUDIT=true`, nhưng thực nghiệm dùng chế độ nghiêm ngặt để đo được chất lượng.
5. Chỉ đo `product_video`.

## Global Constraints

- Không ghi DB. Pha 1 chỉ gọi các hàm đọc (`collect_product_and_snapshot`, `retrieve_knowledge`, truy vấn `find` để lập danh sách sản phẩm). Pha 2 đến 5 phải chạy với `MONGO_URI=mongodb://127.0.0.1:1/?serverSelectionTimeoutMS=500` để mọi lần lỡ gọi DB đều lỗi ngay.
- Không chạy `backend/tests` và không chạy test của `ai-idol-service` có gọi `get_db()`.
- Không tạo campaign hay job, không gọi TTS, avatar hay video.
- Model sinh kịch bản: `AI_IDOL_GROQ_MODEL=openai/gpt-oss-20b`, `AI_IDOL_CREW_REVIEW_MODEL=openai/gpt-oss-20b`, tắt fallback bằng `AI_IDOL_GROQ_FALLBACK_MODELS=` (rỗng; đã kiểm tra `config.py:30-33` bỏ chuỗi rỗng).
- Groq free tier khoảng 8.000 TPM: giữa các lần gọi nghỉ `EVAL_SLEEP_SECONDS` (mặc định 20). Gặp 429 thì chờ theo `retry-after` hoặc 60 giây, thử lại tối đa 3 lần, sau đó ghi `error` vào meta rồi chuyển sang sản phẩm tiếp theo.
- Không log, không ghi ra file và không commit `GROQ_API_KEY`, `MONGO_URI` hay token.
- Mọi file đầu ra nằm trong `report/ai-idol-multiagent-eval/`. Kịch bản sinh ra là dữ liệu thực nghiệm phục vụ báo cáo nên được phép commit. Riêng `inputs.json` chứa dữ liệu catalog công khai, không có dữ liệu cá nhân, cũng được commit để người khác chạy lại được.
- Văn bản báo cáo viết bằng tiếng Việt.
- Không sửa `ai-idol-service/` hay `ai-idol-agent-service/`. Harness chỉ import và gọi lại các hàm có sẵn.

## Review Focus

1. **Groq 429 hoặc hết quota giữa chừng:** chạy lại thì bỏ qua các mục đã có file và chỉ chạy phần còn thiếu, không sinh lại. Test: `test_pending_items_skips_done`.
2. **Một nhánh lỗi ở một sản phẩm:** sản phẩm đó bị loại khỏi phép ghép cặp của chỉ số liên quan, và số n thực tế phải được ghi trong bảng kết quả. Test: `test_paired_drops_missing`.
3. **Kịch bản rỗng, quá ngắn, hoặc có code fence:** vẫn chấm được và không crash. `sections_found=0` và các issue được ghi nhận. Test: `test_metrics_empty_script`.
4. **Judge trả JSON hỏng hoặc thiếu trường:** thử lại 1 lần, vẫn hỏng thì ghi `judge_error` và không tính vào thống kê. Test: `test_parse_judge_invalid`.
5. **Hai lần chấm đổi vị trí cho kết quả ngược nhau:** tính là hòa, không tính thắng. Test: `test_combine_swapped_disagree_is_tie`.

---

## File Structure

```
report/ai-idol-multiagent-eval/
  evalkit.py              # pure helpers, không import code service: chọn mẫu, metric, ghép cặp, parse judge, thống kê
  test_evalkit.py         # unittest cho evalkit (chạy bằng Python host)
  export_inputs.py        # pha 1 (container ai-idol, có DB đọc)  -> inputs.json
  run_single.py           # pha 2 (container ai-idol, chặn DB)    -> raw/<pid>/A_single.md + .json
  run_council.py          # pha 3 (container agent)               -> raw/<pid>/B1_writer.md, B2_council.md + .json
  score.py                # pha 4 (container ai-idol, chặn DB, strict) -> scores.csv
  judge.py                # pha 5 (container ai-idol, chặn DB)    -> judge.csv
  analyze.py              # pha 6 (Python host)                   -> summary.json, RESULTS.md, figs/*.png
  human_sheet.py          # tạo phiếu người chấm + phân tích phiếu đã điền
  run_all.ps1             # các lệnh docker compose run cho từng pha
  BAO_CAO_THUC_NGHIEM.md  # văn bản chương thực nghiệm để chép vào báo cáo
update_thuc_nghiem_multi_agent.md   # (gốc repo) tài liệu tách riêng theo quy ước update_<việc>.md
```

---

### Task 1: `evalkit.py`, các hàm thuần và test

**Files:**
- Create: `report/ai-idol-multiagent-eval/evalkit.py`
- Test: `report/ai-idol-multiagent-eval/test_evalkit.py`

**Interfaces (Produces):**
- `REQUIRED_SECTIONS: int = 7`; `ARMS = ("A_single", "B1_writer", "B2_council")`
- `stratified_pick(products: list[dict], n: int, seed: int, key: str = "category") -> list[dict]`: lấy mẫu phân tầng có thể tái lập. Mỗi tầng lấy tối đa `ceil(n / số tầng)`, phần thiếu bù xoay vòng từ các tầng còn sản phẩm, sau đó cắt còn đúng n. Sắp xếp theo `id` trước khi xáo bằng `random.Random(seed)`.
- `is_complete(snapshot: dict) -> bool`: `ingredients`, `description`, `usage` đều không rỗng và khác `"UNKNOWN"`, và `price > 0`.
- `pending_items(pids: list[str], arm: str, raw_dir: Path) -> list[str]`: trả về các pid chưa có file `raw/<pid>/<arm>.md`.
- `length_metrics(script: str) -> dict`: trả về `{"words", "est_seconds" (words/2.5, làm tròn 1), "in_length" (90 ≤ est ≤ 150)}`.
- `changed_pct(a: str, b: str) -> float`: tính `round((1 - SequenceMatcher(None, a, b).ratio()) * 100, 1)`.
- `parse_judge(text: str) -> dict | None`: lấy object JSON đầu tiên trong text. Kết quả hợp lệ phải có `X` và `Y`, mỗi bên có 4 khóa điểm nguyên 1–5, và `preferred ∈ {"X", "Y", "tie"}`. Không hợp lệ thì trả về None.
- `combine_swapped(first: dict, second: dict) -> dict`: `first` chấm (P = X, Q = Y), `second` chấm (Q = X, P = Y). Trả về `{"P": {crit: mean}, "Q": {crit: mean}, "winner": "P" | "Q" | "tie"}`. Chỉ có người thắng khi hai lần cùng chọn một kịch bản.
- `paired(rows: list[dict], metric: str, arm_x: str, arm_y: str) -> tuple[list[float], list[float]]`: chỉ giữ các pid có giá trị không None ở cả hai nhánh.
- `wilcoxon_summary(x: list[float], y: list[float]) -> dict`: trả về `{"n", "mean_x", "sd_x", "mean_y", "sd_y", "median_x", "median_y", "mean_diff", "p"}` dùng `scipy.stats.wilcoxon(x, y, zero_method="zsplit")`. Nếu tất cả hiệu số bằng 0 thì `p = 1.0`.
- `mcnemar_exact(x: list[bool], y: list[bool]) -> dict`: trả về `{"n", "rate_x", "rate_y", "b", "c", "p"}` với `b` = x đúng y sai, `c` = ngược lại, p = `binomtest(min(b, c), b + c, 0.5).pvalue`. Nếu `b + c == 0` thì `p = 1.0`.
- `sign_test(wins_y: int, wins_x: int) -> float`.

- [ ] **Step 1: Viết test lỗi trước** trong `test_evalkit.py` (unittest), gồm:
  - `test_stratified_pick_reproducible_and_balanced`: 3 danh mục × 20 sản phẩm, n = 30. Hai lần gọi với seed 20261126 cho cùng danh sách id; mỗi danh mục có đúng 10 sản phẩm.
  - `test_stratified_pick_fills_from_large_strata`: danh mục sizes 2, 2, 40, n = 30, kết quả có đúng 30 sản phẩm và không trùng.
  - `test_is_complete`: `"UNKNOWN"` trả False, `price = 0` trả False, đủ dữ liệu trả True.
  - `test_pending_items_skips_done`: tạo `raw/1/A_single.md`, gọi `pending_items(["1","2"], "A_single", tmp)` phải trả `["2"]`.
  - `test_metrics_empty_script`: `length_metrics("")` trả `{"words": 0, "est_seconds": 0.0, "in_length": False}`.
  - `test_length_metrics_range`: 300 từ cho `est_seconds == 120.0` và `in_length` True.
  - `test_changed_pct`: hai chuỗi giống nhau cho 0.0; hai chuỗi khác hoàn toàn cho kết quả lớn hơn 90.
  - `test_parse_judge_valid`: text có tiền tố chữ, sau đó là JSON hợp lệ, phải parse được.
  - `test_parse_judge_invalid`: thiếu `compliance`, điểm 7, hoặc không có JSON đều trả None.
  - `test_combine_swapped_agree`: lần 1 chọn X (= P), lần 2 chọn Y (= P) thì `winner == "P"`; điểm được lấy trung bình đúng.
  - `test_combine_swapped_disagree_is_tie`: lần 1 chọn X, lần 2 cũng chọn X (tức là P rồi Q) thì `winner == "tie"`.
  - `test_paired_drops_missing`: một pid thiếu B2 thì độ dài kết quả bằng n − 1.
  - `test_wilcoxon_all_equal`: hai list bằng nhau trả `p == 1.0`.
  - `test_mcnemar_exact`: x = [T, T, T, F], y = [F, F, F, F] cho `b = 3`, `c = 0`, `p == 0.25`.
- [ ] **Step 2:** Chạy `C:\Users\GIGABYTE\AppData\Local\Programs\Python\Python312\python.exe -m unittest report/ai-idol-multiagent-eval/test_evalkit.py -v`. Kết quả mong đợi: FAIL (`ModuleNotFoundError: evalkit`).
- [ ] **Step 3:** Viết `evalkit.py` theo đúng các signature ở trên. Chỉ dùng stdlib và scipy; scipy được import bên trong hàm thống kê để các pha chạy trong container vẫn import được file này.
- [ ] **Step 4:** Chạy lại lệnh ở Step 2. Kết quả mong đợi: toàn bộ test PASS.
- [ ] **Step 5:** Commit: `git add report/ai-idol-multiagent-eval/evalkit.py report/ai-idol-multiagent-eval/test_evalkit.py`, message `test(eval): add pure helpers for multi-agent experiment`. Chỉ commit khi người dùng đã cho phép commit. Nếu chưa có phép thì để thay đổi ở trạng thái unstaged và ghi chú lại; quy tắc này áp dụng cho mọi bước commit bên dưới.

### Task 2: Pha 1, xuất dữ liệu (`export_inputs.py`)

**Files:** Create `report/ai-idol-multiagent-eval/export_inputs.py`; Create `report/ai-idol-multiagent-eval/run_all.ps1` (gồm khối lệnh của pha 1, các task sau thêm khối của mình).

**Interfaces:**
- Consumes: `evalkit.stratified_pick`, `evalkit.is_complete`; từ service: `engines.product_collector.collect_product_and_snapshot`, `engines.knowledge_retriever.retrieve_knowledge`, `engines.content_agent._script_council_payload`, `engines.content_agent.build_script_prompts`.
- Produces: `inputs.json` = `{"meta": {"seed", "created_at", "n", "categories": {cat: count}}, "items": [{"pid", "snapshot", "knowledge", "council_payload", "single_prompts": {"system", "user"}}]}`. Pha 2 và 3 chỉ đọc file này. Vì prompt đã được tạo sẵn ở đây nên pha 2 không cần gọi lại `build_script_prompts`.

- [ ] **Step 1:** Viết script. Lấy danh sách ứng viên bằng truy vấn chỉ đọc vào collection sản phẩm. Xác định tên collection và trường danh mục bằng cách đọc `engines/product_collector.py:7-60`: chọn các trường `ma_san_pham` và `ma_danh_muc`, giới hạn 2000 bản ghi, rồi gọi `collect_product_and_snapshot` cho từng ứng viên đã xáo trộn cho tới khi đủ dữ liệu cho `stratified_pick`. Ghi `json.dumps(..., default=str, ensure_ascii=False, indent=1)`. `content_mode` = `"Giới thiệu sản phẩm"`, config = `{"length_mode": None}`, purpose = `PRODUCT_VIDEO`.
- [ ] **Step 2:** Thêm vào `run_all.ps1` khối lệnh pha 1 (tên service đã kiểm tra: `ai-idol-service`, `ai-idol-agent-service`):
  `docker compose run --rm --no-deps -v "${PWD}/ai-idol-service:/app" -v "${PWD}/report/ai-idol-multiagent-eval:/eval" -w /app ai-idol-service python /eval/export_inputs.py`
- [ ] **Step 3:** Chạy pha 1. Kết quả mong đợi: `inputs.json` có 30 item; mỗi item có `knowledge` không rỗng (nếu rỗng thì in cảnh báo và ghi số lượng vào meta); `meta.categories` thể hiện sự phân bố. In bảng danh mục ra màn hình.
- [ ] **Step 4:** Commit `export_inputs.py`, `run_all.ps1`, `inputs.json` (`feat(eval): export 30-product read-only inputs`).

### Task 3: Pha 2 và 3, sinh kịch bản (`run_single.py`, `run_council.py`)

**Files:** Create `report/ai-idol-multiagent-eval/run_single.py`, `report/ai-idol-multiagent-eval/run_council.py`; Modify `run_all.ps1`.

**Interfaces:**
- Consumes: `inputs.json`, `evalkit.pending_items`, `evalkit.changed_pct`.
- Produces: `raw/<pid>/<arm>.md` (chỉ chứa văn bản kịch bản) và `raw/<pid>/<arm>.json` gồm `{"pid", "arm", "model", "gen_seconds", "llm_calls", "error": str | null}`. Riêng nhánh B có thêm `writer_ms`, `editor_ms`, `total_ms`, `editor_changed_pct`. Mỗi lần chạy council sinh ra cả B1 và B2.

- [ ] **Step 1: `run_single.py`** đọc `inputs.json`, duyệt `pending_items(..., "A_single")`. Mỗi item gọi `LLMProvider().invoke(system, user)` và đo thời gian. Xử lý 429 theo Global Constraints, ngủ `EVAL_SLEEP_SECONDS` giữa các item. Đối số `--limit N` để chạy thử.
- [ ] **Step 2: `run_council.py`** chạy trong container agent. Mỗi item gọi `script_council.run_script_council(item["council_payload"], request_id=f"eval-{pid}")`, bọc `script_council.build_script_council` bằng spy để giữ `crew` (giống `council_trial.py` đã chạy thử hôm nay), lấy `crew.tasks[0].output.raw` làm B1 và giá trị trả về làm B2. `writer_ms` và `editor_ms` được lấy bằng một `logging.Handler` gắn vào logger `ai_idol.script_council`, parse các dòng `step=1/2` / `step=2/2` có `req=eval-<pid>`. Có `--limit N` và chạy lại được từ chỗ dừng (dựa trên B2).
- [ ] **Step 3:** Thêm vào `run_all.ps1` (biến `$NODB` dùng cho các pha 2–5):
  - Pha 2: `docker compose run --rm --no-deps -e MONGO_URI="mongodb://127.0.0.1:1/?serverSelectionTimeoutMS=500" -e AI_IDOL_GROQ_FALLBACK_MODELS= -e AI_IDOL_GROQ_MODEL=openai/gpt-oss-20b -v ...ai-idol-service:/app -v ...eval:/eval -w /app ai-idol-service python /eval/run_single.py`
  - Pha 3: `docker compose run --rm --no-deps -e AI_IDOL_GROQ_MODEL=openai/gpt-oss-20b -e AI_IDOL_CREW_REVIEW_MODEL=openai/gpt-oss-20b -v ...ai-idol-agent-service:/app -v ...eval:/eval -w /app ai-idol-agent-service python /eval/run_council.py`. Trong script thêm `sys.path.insert(0, "/app")` trước khi import.
- [ ] **Step 4: Chạy thử với `--limit 3`** cho cả hai script. Kết quả mong đợi: 3 thư mục `raw/<pid>/`, mỗi thư mục có đủ 3 file `.md` và 3 file `.json`, không có `error`; các file B có `editor_changed_pct` là số. Dừng lại, đọc 1 kịch bản của mỗi nhánh để xác nhận đúng 7 phần.
- [ ] **Step 5: Chạy đủ 30 sản phẩm**, cho phép chạy nền. Lệnh chạy lại được nhiều lần cho tới khi `pending_items` rỗng cho cả 3 nhánh. Ghi lại số item bị lỗi vĩnh viễn.
- [ ] **Step 6:** Commit script, `run_all.ps1` và thư mục `raw/` (`feat(eval): generate single and council scripts for 30 products`).

### Task 4: Pha 4, chấm tự động (`score.py`)

**Files:** Create `report/ai-idol-multiagent-eval/score.py`; Modify `run_all.ps1`.

**Interfaces:**
- Consumes: `raw/`, `inputs.json`, `evalkit.length_metrics`; từ service: `engines.script_validator._deterministic_issues`, `engines.script_validator.validate_script`, `core.script_text.split_labeled_sections`, `core.purpose.PRODUCT_VIDEO`.
- Produces: `scores.csv` với các cột `pid, category, arm, det_errors, det_warnings, hard_fact, soft_quality, technical, codes, strict_pass, strict_errors, sections_found, words, est_seconds, in_length, gen_seconds, llm_calls, writer_ms, editor_ms, editor_changed_pct, error` (cột `codes` nối bằng `|`). Thêm `scores_issues.jsonl` gồm mỗi dòng một issue (`pid, arm, phase, code, category, severity, section, reason`) để trích dẫn ví dụ trong báo cáo.

- [ ] **Step 1:** Viết script. Chạy với env `AI_IDOL_RELAXED_AUDIT=false`. `validate_script` trả `VALIDATOR_UNAVAILABLE` thì thử lại tối đa 3 lần, vẫn lỗi thì để `strict_pass` rỗng. Kết quả chấm được cache vào `raw/<pid>/<arm>.score.json` để chạy lại không phải gọi LLM auditor nữa. `sections_found` đếm số nhãn khác nhau mà `split_labeled_sections` trả về, giới hạn tối đa 7.
- [ ] **Step 2:** Thêm khối lệnh pha 4 vào `run_all.ps1` (giống pha 2, thêm `-e AI_IDOL_RELAXED_AUDIT=false`).
- [ ] **Step 3:** Chạy thử `--limit 3`, đọc `scores.csv` để kiểm tra có đủ 9 dòng với giá trị hợp lý, rồi chạy cho toàn bộ.
- [ ] **Step 4:** Commit (`feat(eval): automatic validator scoring`).

### Task 5: Pha 5, LLM-judge mù (`judge.py`)

**Files:** Create `report/ai-idol-multiagent-eval/judge.py`; Modify `run_all.ps1`.

**Interfaces:**
- Consumes: `raw/`, `inputs.json`, `evalkit.parse_judge`, `evalkit.combine_swapped`.
- Produces: `judge_raw/<pid>_<pair>_<order>.json` lưu phản hồi thô; `judge.csv` có các cột `pid, pair ("A_vs_B2" | "B1_vs_B2"), arm_P, arm_Q, P_accuracy, P_naturalness, P_appeal, P_compliance, Q_accuracy, Q_naturalness, Q_appeal, Q_compliance, winner_arm (tên nhánh | "tie"), judge_error`. Quy ước cố định: P là nhánh đứng trước trong tên cặp (A hoặc B1), Q là B2.

- [ ] **Step 1:** Viết script. Gọi Groq trực tiếp bằng `groq.Groq().chat.completions.create(model=EVAL_JUDGE_MODEL, temperature=0, response_format={"type": "json_object"}, max_tokens=500)`. System prompt viết bằng tiếng Việt, yêu cầu giám khảo:
  - đóng vai chuyên gia biên tập nội dung mỹ phẩm, không biết kịch bản nào do hệ thống nào viết;
  - chấm 4 tiêu chí 1–5 dựa trên DATA. `accuracy` là không bịa và đúng DATA. `naturalness` là đọc thành tiếng nghe tự nhiên. `appeal` là cuốn hút. `compliance` là không tuyên bố điều trị, không có từ ngữ tuyệt đối và không tạo khan hiếm;
  - chỉ trả JSON theo schema `{"X": {...}, "Y": {...}, "preferred": "X" | "Y" | "tie", "reason": "<= 40 từ"}`.

  Phần user chứa DATA sản phẩm (tên, thành phần, công dụng, cách dùng, loại da, các dòng giá), Kịch bản X và Kịch bản Y. Mỗi cặp chạy 2 lần: lần 1 X = P, lần 2 X = Q. JSON hỏng thì thử lại 1 lần, vẫn hỏng thì ghi `judge_error`. Có cache theo file và ngủ giữa các lần gọi.
- [ ] **Step 2:** Thêm khối pha 5 vào `run_all.ps1` (chặn DB, `-e EVAL_JUDGE_MODEL=qwen/qwen3.8-27b`). Trước khi chạy, gọi thử một request với model judge. Nếu model không tồn tại trên Groq thì dừng lại, báo cho người dùng và đề xuất model thay thế. Không tự đổi sang model cùng họ gpt-oss.
- [ ] **Step 3:** Chạy thử `--limit 2` (8 lần gọi), đọc `judge_raw` để kiểm tra, rồi chạy toàn bộ (30 sản phẩm × 2 cặp × 2 thứ tự = 120 lần gọi).
- [ ] **Step 4:** Commit (`feat(eval): blind pairwise LLM judge with position swap`).

### Task 6: Pha 6, phân tích, biểu đồ và phiếu người chấm (`analyze.py`, `human_sheet.py`)

**Files:** Create `report/ai-idol-multiagent-eval/analyze.py`, `report/ai-idol-multiagent-eval/human_sheet.py`; Test: thêm vào `test_evalkit.py` nếu có helper mới.

**Interfaces:**
- Consumes: `scores.csv`, `judge.csv`, các hàm thống kê của `evalkit`.
- Produces:
  - `summary.json`.
  - `RESULTS.md` gồm 5 bảng:
    - **Bảng 1:** chỉ số tự động theo nhánh (mean ± sd, trung vị).
    - **Bảng 2:** A vs B2, có p-value.
    - **Bảng 3:** B1 vs B2 (ablation), có p-value.
    - **Bảng 4:** judge, gồm điểm trung bình theo tiêu chí và tỉ lệ thắng/hòa/thua kèm p của kiểm định dấu.
    - **Bảng 5:** độ trễ và số lần gọi LLM.
  - `figs/` chứa các biểu đồ PNG 150 dpi, chữ tiếng Việt:
    - `fig1_errors_by_arm.png`: cột trung bình `strict_errors` và `det_errors` theo nhánh, có thanh sai số.
    - `fig2_pass_rate.png`: tỉ lệ `strict_pass` và `in_length` theo nhánh.
    - `fig3_judge_scores.png`: cột nhóm theo 4 tiêu chí, A vs B2.
    - `fig4_win_rate.png`: thanh xếp chồng thắng/hòa/thua cho 2 cặp.
    - `fig5_editor_changed.png`: histogram của `editor_changed_pct`.
    - `fig6_latency.png`: boxplot `gen_seconds` theo nhánh.
  - `human_sheet.py make` tạo `human/rating_sheet.csv` (UTF-8 có BOM để mở bằng Excel) và `human/rating_key.json`. `human_sheet.py analyze <file đã điền...>` tạo `human/HUMAN_RESULTS.md`, gồm điểm trung bình theo nhánh, tỉ lệ chọn và mức đồng thuận giữa người chấm (tỉ lệ đồng ý về bản được chọn).

- [ ] **Step 1:** Viết `analyze.py` và chạy bằng Python 3.12 của host (có matplotlib và scipy). Chỉ số "thấp hơn là tốt hơn" và "cao hơn là tốt hơn" phải được ghi rõ trong tiêu đề cột. Mỗi bảng ghi rõ n thực tế.
- [ ] **Step 2:** Chạy `analyze.py`. Kết quả mong đợi: có đủ `RESULTS.md`, 6 file PNG và `summary.json`; mở 1 PNG để kiểm tra chữ tiếng Việt hiển thị đúng.
- [ ] **Step 3:** Viết và chạy `human_sheet.py make`. Phiếu gồm 10 sản phẩm, nhãn P/Q được xáo bằng seed 20261126. Phần đầu phiếu có hướng dẫn chấm bằng tiếng Việt và thang điểm.
- [ ] **Step 4:** Commit (`feat(eval): analysis, charts and human rating sheet`).

### Task 7: Văn bản báo cáo (`BAO_CAO_THUC_NGHIEM.md`, `update_thuc_nghiem_multi_agent.md`)

**Files:** Create `report/ai-idol-multiagent-eval/BAO_CAO_THUC_NGHIEM.md`; Create `update_thuc_nghiem_multi_agent.md` (gốc repo).

- [ ] **Step 1:** Viết `BAO_CAO_THUC_NGHIEM.md` bằng tiếng Việt học thuật, dùng **số liệu thật lấy từ `summary.json`** (không được ước lượng). Bố cục:
  - Mục tiêu và câu hỏi nghiên cứu.
  - Kiến trúc hai agent: sơ đồ chữ, vai trò, temperature, `context=[writer_task]`.
  - Thiết lập thực nghiệm: dữ liệu, ba nhánh, biến cố định, chỉ số, giám khảo, phương pháp thống kê.
  - Kết quả: chèn 5 bảng và tham chiếu 6 hình theo dạng "Hình x.y" để người dùng tự đánh số theo chương.
  - Trích 2 ví dụ định tính: một trường hợp Biên tập trưởng sửa lỗi thật (lấy từ `scores_issues.jsonl`: B1 có lỗi, B2 hết lỗi) và một trường hợp sửa rất ít.
  - Bằng chứng log `[SCRIPT-COUNCIL]` thật.
  - Thảo luận, trả lời lần lượt RQ1, RQ2, RQ3. Kết quả không có ý nghĩa thống kê hoặc bất lợi cho multi-agent cũng phải ghi đúng như vậy.
  - Mối đe dọa đến độ tin cậy (5 điểm của spec).
  - Hướng dẫn tái lập (lệnh trong `run_all.ps1`).
- [ ] **Step 2:** Viết `update_thuc_nghiem_multi_agent.md`, tóm tắt việc đã làm, các file, lệnh, kết quả chính, những gì chưa làm (ví dụ phiếu người chấm chưa có người điền).
- [ ] **Step 3:** Review: mọi con số trong 2 file đều tra được về `summary.json` hoặc `scores.csv`; chạy `git diff --check`; GitNexus `detect_changes --scope all` trước khi commit.
- [ ] **Step 4:** Commit (`docs(eval): multi-agent experiment report`).

---

## Chi phí và thời gian ước tính

- Pha 2: 30 lần gọi. Pha 3: 60 lần gọi. Pha 4: tối đa 90 lần gọi auditor. Pha 5: 120 lần gọi judge. Tổng khoảng 300 lần gọi Groq.
- Với giới hạn khoảng 8.000 TPM và nghỉ 20 giây giữa các lần, tổng thời gian khoảng 2–3 giờ chạy nền. Nếu gặp giới hạn theo ngày (TPD) thì tách sang hôm sau; nhờ cơ chế chạy tiếp từ chỗ dừng nên không mất phần đã chạy.
- Không tốn chi phí GPU, TTS hay video.
