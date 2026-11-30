# Thực nghiệm đánh giá Script Council (hai agent) so với một LLM đơn lẻ trong sinh kịch bản video sản phẩm của Syna

## 1. Mục tiêu và câu hỏi nghiên cứu

Trong hệ thống Syna (AI Idol), kịch bản video giới thiệu sản phẩm có thể được sinh theo hai đường: (i) một lần gọi LLM duy nhất (single-agent, nhánh dự phòng khi `SCRIPT_CANDIDATES=1`), hoặc (ii) Script Council gồm hai agent tuần tự là Biên kịch và Biên tập trưởng (chế độ Tự động, `agent_managed`). Thực nghiệm này nhằm đo, bằng số liệu, việc đường (ii) có thật sự tốt hơn đường (i) hay không, và agent thứ hai đóng góp gì.

Ba câu hỏi nghiên cứu:

- **RQ1.** Kịch bản cuối của Script Council (B2) có ít lỗi kiểm duyệt hơn và đạt kiểm duyệt ngay lần đầu nhiều hơn kịch bản single-agent (A) không?
- **RQ2.** Khi giám khảo mù so sánh, B2 có được đánh giá cao hơn A về độ chính xác, độ tự nhiên, độ hấp dẫn và mức tuân thủ quảng cáo không?
- **RQ3 (ablation).** Biên tập trưởng có thật sự cải thiện bản nháp không? So sánh B1 (bản nháp của Biên kịch) với B2 (bản đã qua Biên tập trưởng). Hai bản này cùng prompt và cùng một lần chạy, nên đây là phép so sánh sạch nhất về vai trò của agent thứ hai.

## 2. Kiến trúc hai agent

Script Council được cài đặt trong `ai-idol-agent-service/script_council.py` trên CrewAI, chạy quy trình tuần tự (`Process.sequential`):

```
Dữ liệu sản phẩm + tri thức RAG
        |
        v
[Agent 1: Biên kịch livestream skincare của Syna]  temperature 0.65
   Task 1: viết bản nháp kịch bản 7 phần
        |  context = [writer_task]
        v
[Agent 2: Biên tập trưởng và phản biện quảng cáo mỹ phẩm]  temperature 0.25
   Task 2: soát lỗi dữ kiện, từ cấm, tạo khan hiếm không xác thực,
           rồi trả bản cuối
        |
        v
Kịch bản cuối (B2)  ->  validate_script (luật cố định + auditor)
```

- **Biên kịch** có temperature cao hơn (0.65) để câu văn đa dạng, tự nhiên. Đầu ra của nó là bản nháp B1.
- **Biên tập trưởng** có temperature thấp (0.25) để sửa có kiểm soát. Task 2 được khai báo `context=[writer_task]`, nghĩa là nhận nguyên đầu ra của Task 1 làm ngữ cảnh. Đầu ra của nó là bản cuối B2.
- Cả hai agent dùng cùng model trong thực nghiệm (`openai/gpt-oss-20b`). Mỗi lần chạy council tốn 2 lần gọi LLM; nhánh single-agent tốn 1.

## 3. Thiết lập thực nghiệm

### 3.1. Dữ liệu

30 sản phẩm thật trong catalog, lấy phân tầng theo 16 danh mục, seed `20261126` (`inputs.json`, trường `meta`). Chỉ lấy sản phẩm có `ingredients`, `description`, `usage` khác rỗng và khác `"UNKNOWN"`, và `price > 0`; mỗi danh mục tối đa `ceil(30/16)` = 2 sản phẩm. Tri thức RAG được truy xuất một lần cho mỗi sản phẩm và dùng chung cho cả ba nhánh (xem Mục 8.1 về một lỗi của bộ truy xuất production).

### 3.2. Ba nhánh

| Nhánh | Cách sinh | Tương ứng trong production |
|---|---|---|
| A_single | `build_script_prompts(...)` rồi một lần gọi `LLMProvider().invoke` | Nhánh fallback khi không dùng council |
| B1_writer | Đầu ra task 1 (Biên kịch) của `run_script_council` | Bước trung gian của council |
| B2_council | Đầu ra cuối của `run_script_council` | Chế độ Tự động (`agent_managed`) |

### 3.3. Biến cố định

Model `openai/gpt-oss-20b` cho mọi nhánh, tắt model dự phòng; purpose `product_video` (7 phần bắt buộc); content_mode "Giới thiệu sản phẩm"; config `{"length_mode": None}`; mỗi sản phẩm sinh một lần cho mỗi nhánh. Mọi bước chạy với `MONGO_URI` trỏ tới địa chỉ không tồn tại nên không có ghi DB, không tạo campaign, không gọi TTS, avatar hay video.

### 3.4. Chỉ số

- `det_errors`, `det_warnings`: số issue mức error/warning của `_deterministic_issues` (luật tất định), kèm phân loại theo `category` và `code`. Phủ cả 90 kịch bản.
- `strict_pass`, `strict_errors`: kết quả `validate_script` ở chế độ nghiêm ngặt (`AI_IDOL_RELAXED_AUDIT=false`: luật cố định cộng auditor LLM). Auditor là `openai/gpt-oss-120b`, dùng chung cho mọi nhánh (xem Mục 8).
- `sections_found` (tối đa 7), `words`, `est_seconds = words / 2.5`, `in_length` (90 <= est_seconds <= 150).
- `gen_seconds`, `llm_calls`; riêng nhánh B có `writer_ms`, `editor_ms`, `editor_changed_pct` lấy từ log `[SCRIPT-COUNCIL]`.

### 3.5. LLM-judge

Giám khảo là `qwen/qwen3.8-27b`, khác họ model với model sinh (`gpt-oss-20b`). Hai cặp được so sánh: A vs B2 và B1 vs B2. Mỗi cặp chấm hai lần với vị trí X/Y đảo nhau để triệt tiêu thiên lệch vị trí; mỗi kịch bản nhận điểm 1-5 cho `accuracy`, `naturalness`, `appeal`, `compliance` và chọn bản thích hơn (X, Y hoặc hòa). Giám khảo được cung cấp dữ liệu sản phẩm để kiểm tra độ chính xác. Một cặp được tính thắng khi cả hai lần chấm cùng chọn một kịch bản, ngược lại tính hòa. Giám khảo không biết nhãn nhánh.

### 3.6. Phương pháp thống kê

Dữ liệu ghép cặp theo sản phẩm. Với chỉ số đếm và điểm: trung bình ± độ lệch chuẩn, trung vị, kiểm định Wilcoxon signed-rank hai phía. Với chỉ số tỉ lệ (`strict_pass`, `det_errors = 0`, `in_length`): McNemar exact (`binomtest` trên các cặp bất đồng). Với tỉ lệ thắng của judge: kiểm định dấu trên các cặp không hòa. Mức ý nghĩa alpha = 0.05; mọi p-value được báo cáo đầy đủ.

## 4. Kết quả

Toàn bộ số liệu dưới đây được tính tự động bởi `analyze.py` từ `scores.csv`, `judge.csv`, và có trong `summary.json`, `RESULTS.md`.

### 4.1. Độ đầy đủ dữ liệu

- Số dòng `scores.csv`: A_single = 30, B1_writer = 30, B2_council = 30 (đủ 90 kịch bản).
- Số kịch bản có kết quả kiểm duyệt nghiêm ngặt (strict): A = 11, B1 = 13, B2 = 11.
- Số cặp judge hợp lệ: A_vs_B2 = 29/30, B1_vs_B2 = 27/30.

Chỉ số tất định (`det_*`) phủ đủ n = 30. Chỉ số strict và judge chỉ phủ một phần, nguyên nhân nêu ở Mục 8.2.

### 4.2. Bảng 1. Chỉ số tự động theo nhánh (trung bình ± sd; tv = trung vị)

| Chỉ số | A: Một LLM (single-agent) | B1: Bản nháp Biên kịch | B2: Script Council (multi-agent) |
|---|---|---|---|
| Lỗi tất định (det_errors), thấp hơn tốt hơn | 0.60 ± 0.77; tv 0.00 (n=30) | 0.70 ± 0.60; tv 1.00 (n=30) | 0.07 ± 0.25; tv 0.00 (n=30) |
| Lỗi kiểm duyệt nghiêm ngặt (strict_errors), thấp hơn tốt hơn | 0.82 ± 0.60; tv 1.00 (n=11) | 0.69 ± 0.48; tv 1.00 (n=13) | 0.36 ± 0.50; tv 0.00 (n=11) |
| Đạt kiểm duyệt nghiêm ngặt (strict_pass), cao hơn tốt hơn | 27.3% (3/11) | 30.8% (4/13) | 63.6% (7/11) |
| Không lỗi tất định (det_errors=0), cao hơn tốt hơn | 53.3% (16/30) | 36.7% (11/30) | 93.3% (28/30) |
| Số phần nhận diện (sections_found, tối đa 7) | 6.97 ± 0.18; tv 7.00 (n=30) | 7.00 ± 0.00; tv 7.00 (n=30) | 7.00 ± 0.00; tv 7.00 (n=30) |
| Số từ (words) | 368.37 ± 44.05; tv 371.00 (n=30) | 368.27 ± 58.90; tv 367.50 (n=30) | 359.43 ± 54.55; tv 359.50 (n=30) |
| Đúng độ dài 90-150 giây (in_length) | 60.0% (18/30) | 56.7% (17/30) | 63.3% (19/30) |
| Thời gian sinh (gen_seconds, giây) | 5.95 ± 6.27; tv 3.71 (n=30) | 14.22 ± 11.97; tv 11.70 (n=30) | 14.22 ± 11.97; tv 11.70 (n=30) |

Lưu ý: B1 và B2 cùng xuất phát từ một lần chạy council nên `gen_seconds` là thời gian của cả hai bước và giống nhau giữa hai nhánh này.

Số lượng issue theo mã, theo pha và nhánh:

| Pha | Nhánh | BLACKLIST_CLAIM | LLM_AUDIT | PRICE_MISMATCH | SCARCITY_UNVERIFIED |
|---|---|---|---|---|---|
| deterministic | A: Một LLM | 6 | 0 | 2 | 10 |
| deterministic | B1: Bản nháp | 1 | 0 | 1 | 19 |
| deterministic | B2: Council | 1 | 0 | 1 | 0 |
| strict | A: Một LLM | 2 | 3 | 0 | 4 |
| strict | B1: Bản nháp | 0 | 2 | 0 | 7 |
| strict | B2: Council | 0 | 4 | 0 | 0 |

Hình 1 (`figs/fig1_errors_by_arm.png`) và Hình 2 (`figs/fig2_pass_rate.png`) minh họa số lỗi và tỉ lệ đạt theo nhánh.

### 4.3. Bảng 2. So sánh A (x) và B2 (y)

n là số sản phẩm ghép cặp có đủ dữ liệu ở cả hai nhánh; hiệu = y - x; b = số cặp x đạt mà y không, c = số cặp y đạt mà x không.

| Chỉ số | n | A (x) | B2 (y) | Hiệu (y-x) | Phụ | p (hai phía) |
|---|---|---|---|---|---|---|
| Lỗi tất định (det_errors) | 30 | 0.60 ± 0.77 | 0.07 ± 0.25 | -0.53 | tv 0.00 / 0.00 | <0.001 (Wilcoxon) |
| Lỗi strict (strict_errors) | 9 | 0.78 ± 0.67 | 0.33 ± 0.50 | -0.44 | tv 1.00 / 0.00 | 0.359 (Wilcoxon) |
| Đạt strict (strict_pass) | 9 | 33.3% | 66.7% | +33.3 điểm % | b=3, c=6 | 0.508 (McNemar exact) |
| Không lỗi tất định (det_errors=0) | 30 | 53.3% | 93.3% | +40.0 điểm % | b=0, c=12 | <0.001 (McNemar exact) |
| Số phần nhận diện | 30 | 6.97 ± 0.18 | 7.00 ± 0.00 | +0.03 | tv 7.00 / 7.00 | 0.728 (Wilcoxon) |
| Số từ (words) | 30 | 368.37 ± 44.05 | 359.43 ± 54.55 | -8.93 | tv 371.00 / 359.50 | 0.440 (Wilcoxon) |
| Đúng độ dài (in_length) | 30 | 60.0% | 63.3% | +3.3 điểm % | b=6, c=7 | 1.000 (McNemar exact) |
| Thời gian sinh (giây) | 30 | 5.95 ± 6.27 | 14.22 ± 11.97 | +8.27 | tv 3.71 / 11.70 | <0.001 (Wilcoxon) |

### 4.4. Bảng 3. Ablation: B1 (x) và B2 (y)

| Chỉ số | n | B1 (x) | B2 (y) | Hiệu (y-x) | Phụ | p (hai phía) |
|---|---|---|---|---|---|---|
| Lỗi tất định (det_errors) | 30 | 0.70 ± 0.60 | 0.07 ± 0.25 | -0.63 | tv 1.00 / 0.00 | <0.001 (Wilcoxon) |
| Lỗi strict (strict_errors) | 10 | 0.60 ± 0.52 | 0.30 ± 0.48 | -0.30 | tv 1.00 / 0.00 | 0.209 (Wilcoxon) |
| Đạt strict (strict_pass) | 10 | 40.0% | 70.0% | +30.0 điểm % | b=1, c=4 | 0.375 (McNemar exact) |
| Không lỗi tất định (det_errors=0) | 30 | 36.7% | 93.3% | +56.7 điểm % | b=0, c=17 | <0.001 (McNemar exact) |
| Số phần nhận diện | 30 | 7.00 ± 0.00 | 7.00 ± 0.00 | +0.00 | tv 7.00 / 7.00 | 1.000 (Wilcoxon) |
| Số từ (words) | 30 | 368.27 ± 58.90 | 359.43 ± 54.55 | -8.83 | tv 367.50 / 359.50 | <0.001 (Wilcoxon) |
| Đúng độ dài (in_length) | 30 | 56.7% | 63.3% | +6.7 điểm % | b=0, c=2 | 0.500 (McNemar exact) |
| Thời gian sinh (giây) | 30 | 14.22 ± 11.97 | 14.22 ± 11.97 | +0.00 | tv 11.70 / 11.70 | 1.000 (Wilcoxon) |

### 4.5. Bảng 4. LLM-judge mù (cặp đôi, đã đổi vị trí)

| Cặp | n hợp lệ | B2 thắng | Hòa | B2 thua | p kiểm định dấu |
|---|---|---|---|---|---|
| A_vs_B2 | 29 | 8 | 9 | 12 | 0.503 (n không hòa = 20) |
| B1_vs_B2 | 27 | 16 | 11 | 0 | <0.001 (n không hòa = 16) |

Điểm theo tiêu chí, cặp A_vs_B2 (thang 1-5):

| Tiêu chí | n | A: Một LLM | B2: Council | Hiệu (B2-A) | p (Wilcoxon) |
|---|---|---|---|---|---|
| Chính xác | 29 | 3.59 ± 0.76 | 3.24 ± 1.22 | -0.34 | 0.195 |
| Tự nhiên | 29 | 4.31 ± 0.54 | 3.62 ± 0.44 | -0.69 | <0.001 |
| Hấp dẫn | 29 | 3.93 ± 0.22 | 3.07 ± 0.35 | -0.86 | <0.001 |
| Tuân thủ | 29 | 3.93 ± 0.51 | 4.07 ± 0.78 | +0.14 | 0.303 |

Điểm theo tiêu chí, cặp B1_vs_B2 (thang 1-5):

| Tiêu chí | n | B1: Bản nháp | B2: Council | Hiệu (B2-B1) | p (Wilcoxon) |
|---|---|---|---|---|---|
| Chính xác | 27 | 3.31 ± 1.13 | 3.31 ± 1.13 | +0.00 | 1.000 |
| Tự nhiên | 27 | 3.78 ± 0.40 | 3.80 ± 0.40 | +0.02 | 0.715 |
| Hấp dẫn | 27 | 3.33 ± 0.44 | 3.28 ± 0.40 | -0.06 | 0.305 |
| Tuân thủ | 27 | 3.35 ± 0.88 | 4.20 ± 0.76 | +0.85 | <0.001 |

Hình 3 (`figs/fig3_judge_scores.png`) và Hình 4 (`figs/fig4_win_rate.png`) minh họa điểm judge và tỉ lệ thắng.

### 4.6. Bảng 5. Độ trễ và số lần gọi LLM

| Nhánh | n | gen_seconds TB | gen_seconds trung vị | llm_calls TB | writer_ms TB | editor_ms TB | editor_changed_pct TB / trung vị / max |
|---|---|---|---|---|---|---|---|
| A: Một LLM (single-agent) | 30 | 5.95 | 3.71 | 1.0 | không áp dụng | không áp dụng | không áp dụng |
| B1: Bản nháp Biên kịch | 30 | 14.22 | 11.70 | 2.0 | 6073 | 8038 | 1.35 / 0.95 / 6.20 |
| B2: Script Council (multi-agent) | 30 | 14.22 | 11.70 | 2.0 | 6073 | 8038 | 1.35 / 0.95 / 6.20 |

Hình 5 (`figs/fig5_editor_changed.png`) cho phân bố tỉ lệ ký tự bị Biên tập trưởng thay đổi; Hình 6 (`figs/fig6_latency.png`) cho độ trễ.

## 5. Ví dụ định tính

Hai ví dụ lấy từ `scores_issues.jsonl`, `scores.csv` và các file trong `raw/`.

**Ví dụ 1: Biên tập trưởng sửa lỗi thật (sản phẩm 1025, "[Mini] Combo 3 Mặt Nạ Ngủ Môi Laneige Hương Quả Mọng 3g", danh mục Mặt Nạ Môi).** Bản nháp B1 có một lỗi `SCARCITY_UNVERIFIED` (HARD_FACT_ERROR, phần `wrap_up`): sản phẩm không có flash sale xác thực kèm hạn kết thúc nên không được dùng từ tạo khan hiếm "ngay hôm nay". Câu lỗi trong `raw/1025/B1_writer.md`: "...Nhấn vào sản phẩm để xem giá mới nhất và đặt hàng ngay hôm nay." Bản B2 (`raw/1025/B2_council.md`) sửa thành: "...Nhấn vào sản phẩm để xem giá mới nhất và đặt hàng." Các dòng còn lại của hai bản giống hệt nhau; `editor_changed_pct` = 0.4 và `det_errors` giảm từ 1 xuống 0. Đây là kiểu sửa điển hình: chỉ loại cụm từ tạo khan hiếm không được xác thực.

**Ví dụ 2: sửa rất ít (sản phẩm 2131, "Kem Dưỡng The Cafuné Mờ Thâm Nám, Tàn Nhang, Đều Màu Da 28g").** Bản B1 và B2 trùng khớp từng ký tự (`diff` không có khác biệt; `editor_changed_pct` = 0.0), cả hai đều có `det_errors` = 0. Biên tập trưởng không thấy gì cần sửa nên trả lại nguyên văn, dù vẫn tốn một lần gọi LLM (`editor_ms` = 7387 ms trong `raw/2131/B2_council.json`). Trong tập mẫu, nhiều sản phẩm có `editor_changed_pct` = 0.0 hoặc rất thấp; trung bình chỉ 1.35% ký tự bị thay đổi (trung vị 0.95%, lớn nhất 6.20%).

## 6. Bằng chứng log từ production

Khi kiểm chứng việc dựng lại dịch vụ, log `[SCRIPT-COUNCIL]` của chạy `verify-rebuild-01` ghi lại như sau:

```
[SCRIPT-COUNCIL] req=verify-rebuild-01 start purpose=product_video product="Kem chống nắng phổ rộng SPF50" agents=2
[SCRIPT-COUNCIL] req=verify-rebuild-01 step=1/2 agent=writer role="Biên kịch livestream skincare của Syna" model=openai/gpt-oss-20b temp=0.65 duration_ms=5118 output_chars=1592 output_words=336
[SCRIPT-COUNCIL] req=verify-rebuild-01 step=2/2 agent=editor role="Biên tập trưởng và phản biện quảng cáo mỹ phẩm" model=openai/gpt-oss-20b temp=0.25 duration_ms=1487 output_chars=1342 output_words=280
[SCRIPT-COUNCIL] req=verify-rebuild-01 done total_ms=6632 draft_chars=1592 final_chars=1342 editor_changed_pct=28.8
```

Log xác nhận hai agent chạy tuần tự với đúng vai trò và temperature đã mô tả (0.65 và 0.25). Chạy kiểm chứng này khác các chạy thực nghiệm ở chỗ Biên tập trưởng đã rút bản nháp từ 336 xuống 280 từ (`editor_changed_pct` = 28.8), cao hơn nhiều so với mức trung bình 1.35% của 30 sản phẩm thực nghiệm. Đây là một quan sát riêng lẻ, không dùng trong thống kê.

## 7. Thảo luận

### 7.1. RQ3: tác dụng của Biên tập trưởng (được ủng hộ mạnh)

Đây là phép so sánh sạch nhất vì B1 và B2 cùng prompt, cùng lần chạy. Tỉ lệ kịch bản không lỗi tất định tăng từ 36.7% (B1) lên 93.3% (B2), McNemar exact p < 0.001 (b = 0, c = 17: không có trường hợp nào Biên tập trưởng làm một bản đang sạch thành có lỗi). Số lỗi tất định trung bình giảm từ 0.70 xuống 0.07 (p < 0.001). Mã `SCARCITY_UNVERIFIED` giảm từ 19 xuống 0; `BLACKLIST_CLAIM` và `PRICE_MISMATCH` mỗi mã còn 1 (so với 1 và 1 ở B1). Về judge, B2 thắng 16, hòa 11, thua 0 (kiểm định dấu p < 0.001); điểm tuân thủ tăng +0.85 (p < 0.001), trong khi chính xác (+0.00), tự nhiên (+0.02) và hấp dẫn (-0.06) không khác biệt có ý nghĩa (p lần lượt 1.000, 0.715, 0.305). Nghĩa là việc sửa không làm giảm chất lượng văn phong.

Điểm đáng chú ý là mức can thiệp rất nhỏ: trung bình chỉ 1.35% ký tự bị đổi. Các ví dụ ở Mục 5 cho thấy đó là các sửa có mục tiêu, chủ yếu loại cụm từ khan hiếm không xác thực và một số tuyên bố nằm trong danh sách cấm. Số từ giảm trung bình 8.83 (p < 0.001) nhưng nhỏ so với độ dài kịch bản (khoảng 360 từ).

Các chỉ số strict (n = 10 cặp) có xu hướng cùng chiều (đạt strict 40.0% lên 70.0%, p = 0.375; lỗi strict 0.60 xuống 0.30, p = 0.209) nhưng không có ý nghĩa thống kê do cỡ mẫu nhỏ; chúng chỉ được xem là bổ trợ.

### 7.2. RQ1: A so với B2 về tuân thủ và số lỗi (được ủng hộ trên chỉ số tất định)

B2 có ít lỗi tất định hơn A: 0.60 xuống 0.07 (p < 0.001), và tỉ lệ không lỗi tăng từ 53.3% lên 93.3% (McNemar exact p < 0.001; b = 0, c = 12). Ở chỉ số strict, B2 tốt hơn về hướng (lỗi 0.78 xuống 0.33; đạt 33.3% lên 66.7%) nhưng với n = 9 cặp, p = 0.359 và 0.508, nên không kết luận được. Phần lớn lỗi của A là `SCARCITY_UNVERIFIED` (10) và `BLACKLIST_CLAIM` (6); các lỗi này được Biên tập trưởng loại đi gần hết. Độ phủ 7 phần và độ dài không khác biệt có ý nghĩa (p = 0.728; 0.440 cho số từ; 1.000 cho `in_length`).

### 7.3. RQ2: chất lượng theo judge, A so với B2 (không được ủng hộ)

Kết quả không có lợi cho multi-agent. Trong 29 cặp hợp lệ, A thắng 12, B2 thắng 8, hòa 9; kiểm định dấu p = 0.503, tức không có khác biệt có ý nghĩa về tỉ lệ thắng, và hướng số liệu nghiêng về A. Theo từng tiêu chí, A được chấm cao hơn rõ rệt về tự nhiên (4.31 so với 3.62, hiệu -0.69, p < 0.001) và hấp dẫn (3.93 so với 3.07, hiệu -0.86, p < 0.001). Độ chính xác (hiệu -0.34, p = 0.195) và tuân thủ (hiệu +0.14, p = 0.303) không khác biệt có ý nghĩa.

Diễn giải: khoảng cách này nhiều khả năng đến từ prompt của Biên kịch chứ không phải từ kiến trúc hai agent. Prompt nhánh A (production, đã tinh chỉnh ở `update_ai_idol_script_quality.md`) có các đoạn mẫu few-shot về văn phong, còn prompt Biên kịch của council thì không. Bằng chứng gián tiếp: ở phép so sánh B1 vs B2 (cùng prompt), Biên tập trưởng không làm thay đổi điểm tự nhiên hay hấp dẫn (+0.02 và -0.06, không có ý nghĩa). Tuy vậy, đây là suy luận, chưa được kiểm chứng trực tiếp. Khuyến nghị: bổ sung cùng các đoạn mẫu few-shot vào prompt Biên kịch rồi chạy lại thực nghiệm. Phiếu chấm của người (Mục 9) có thể xác nhận độc lập kết luận của judge.

### 7.4. Chi phí

Council tốn 2 lần gọi LLM thay vì 1 và thời gian sinh trung bình 14.22 giây so với 5.95 giây (trung vị 11.70 so với 3.71; p < 0.001, Wilcoxon). Trung bình bước Biên kịch mất 6073 ms và bước Biên tập trưởng 8038 ms. Cần cân nhắc giữa mức giảm lỗi kiểm duyệt (Mục 7.1-7.2) và độ trễ cộng thêm khoảng 8 giây mỗi kịch bản; với kịch bản sinh ngoại tuyến cho livestream, độ trễ này thường chấp nhận được.

## 8. Các điểm lệch so với thiết kế và mối đe dọa đến độ tin cậy

### 8.1. Lỗi của bộ truy xuất RAG trong production

Trong quá trình chuẩn bị dữ liệu phát hiện: `engines/knowledge_retriever.py` chuẩn hóa vector truy vấn, trong khi collection Chroma lưu vector chưa chuẩn hóa với khoảng cách L2. Hệ quả là trong production, mọi sản phẩm đều truy xuất về cùng 3 tài liệu không liên quan. Thực nghiệm dùng một truy vấn đã sửa ở phía harness (`normalize_embeddings=False`), áp dụng giống nhau cho cả ba nhánh; kiểm tra cho thấy 30 sản phẩm nhận 30 bộ tri thức khác nhau và liên quan. Do đó kết quả phản ánh hệ thống khi RAG hoạt động đúng. Sau thực nghiệm, lỗi đã được sửa trong dịch vụ (ngày 27/11/2026): truy vấn dùng `normalize_embeddings=False`, có kiểm thử hồi quy `tests/test_knowledge_retriever.py` (thất bại trên mã cũ, đạt trên mã mới), và worker production sau khi build lại trả về tài liệu đúng sản phẩm. Vì vậy kết quả thực nghiệm khớp với hiện trạng production sau khi sửa.

### 8.2. Hạn mức Groq và độ phủ không đầy đủ

Gói miễn phí của Groq có giới hạn token theo ngày (200k mỗi ngày mỗi model) nên một số lượt chạy bị gián đoạn. Các nhánh B được chạy bù vào ngày sau và hiện đủ 30/30. Kiểm duyệt strict bằng auditor LLM (`openai/gpt-oss-120b`, dùng chung cho mọi nhánh; chọn vì hạn mức `gpt-oss-20b` đã cạn) chỉ hoàn thành cho 11/13/11 kịch bản (A/B1/B2), nên các p-value strict (n ghép cặp = 9-10) chỉ mang tính bổ trợ. Judge có 29/30 cặp hợp lệ (A_vs_B2) và 27/30 cặp (B1_vs_B2); các cặp còn lại chạm hạn mức ngày của `qwen`. Kiểm duyệt tất định phủ đủ 90 kịch bản nên là cơ sở chính cho kết luận về lỗi.

### 8.3. Năm mối đe dọa theo thiết kế

1. **Khác biệt prompt.** A dùng prompt production có few-shot, council thì không; do đó A vs B2 so hai đường production như đang triển khai chứ không chỉ so số agent. Chỉ B1 vs B2 tách riêng được tác dụng của agent thứ hai.
2. **Tính ngẫu nhiên của LLM.** Mỗi nhánh mỗi sản phẩm chỉ chạy một lần, chưa có lặp lại để ước lượng phương sai sinh.
3. **Thiên lệch của LLM-judge.** Dù đã dùng model khác họ và đổi vị trí X/Y, judge vẫn có thể thiên về một phong cách văn bản; một số điểm có độ lệch chuẩn lớn (ví dụ chính xác 3.24 ± 1.22).
4. **Chế độ kiểm duyệt.** Production đang bật `RELAXED_AUDIT=true`, còn thực nghiệm dùng chế độ nghiêm ngặt để đo được chất lượng; số lỗi strict không phản ánh trực tiếp trải nghiệm hiện tại. Ngoài ra auditor của thực nghiệm (`gpt-oss-120b`) khác model auditor trong production.
5. **Phạm vi.** Chỉ đo purpose `product_video` với 30 sản phẩm của một catalog; kết quả không tự động áp dụng cho các purpose khác.

## 9. Đánh giá của người

Phiếu chấm mù đã được tạo trong `human/` (`rating_sheet.csv`, hướng dẫn `HUONG_DAN_CHAM.md`, khóa giải mã riêng `rating_key.json`): 10 sản phẩm theo thứ tự đã xáo trộn, mỗi sản phẩm gồm hai kịch bản A và B2 gán nhãn ngẫu nhiên P/Q. Chưa có người điền phiếu, nên báo cáo chưa có kết quả đánh giá của người; cần 2-3 người chấm.

## 10. Hướng dẫn tái lập

Các lệnh chạy từ gốc repo bằng `report/ai-idol-multiagent-eval/run_all.ps1` (cần Docker Compose và `GROQ_API_KEY` trong môi trường; không ghi khóa vào file). Từ Git Bash dùng dạng `powershell -NoProfile -File report/ai-idol-multiagent-eval/run_all.ps1 -Phase N`.

| Pha | Việc | Ghi chú |
|---|---|---|
| 1 | Xuất `inputs.json` (chọn 30 sản phẩm, RAG) | Chỉ đọc DB |
| 2 | Sinh nhánh A_single | Chạy tiếp từ chỗ dừng |
| 3 | Sinh B1_writer và B2_council (Script Council) | Chạy tiếp từ chỗ dừng |
| 4 | Chấm tự động: luật tất định và strict (`RELAXED_AUDIT=false`, auditor `openai/gpt-oss-120b`) | Chạy tiếp từ chỗ dừng |
| 5 | Judge mù cặp đôi (`qwen/qwen3.8-27b`, biến `EVAL_JUDGE_MODEL`) | Chạy tiếp từ chỗ dừng |
| 6 | Tổng hợp: `python report/ai-idol-multiagent-eval/analyze.py` | Sinh `summary.json`, `RESULTS.md`, `figs/` (phiếu chấm người tạo bởi `human_sheet.py`) |

Pha 2-5 chạy với `MONGO_URI` trỏ tới địa chỉ không tồn tại nên mọi lần lỡ gọi DB đều lỗi ngay. Kiểm thử đơn vị của bộ công cụ nằm ở `test_evalkit.py` và `test_human_sheet.py`.

Phép tính tuân theo: kiểm định Wilcoxon signed-rank hai phía cho chỉ số đếm và điểm; McNemar exact cho chỉ số tỉ lệ; kiểm định dấu cho tỉ lệ thắng của judge; alpha = 0.05.
