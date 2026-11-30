# Kết quả thực nghiệm Script Council vs Single-agent

Sinh lúc: 2026-11-27T01:30:09+00:00 (UTC). Số liệu được tính lại tự động bởi `analyze.py`.

## Độ đầy đủ dữ liệu

- Số dòng scores.csv theo nhánh: A_single=30, B1_writer=30, B2_council=30
- Số kịch bản đã có kết quả kiểm duyệt nghiêm ngặt (strict): A_single=11, B1_writer=13, B2_council=11
- Số cặp judge hợp lệ: A_vs_B2=29/30, B1_vs_B2=27/30

## Bảng 1. Chỉ số tự động theo nhánh (trung bình ± sd; tv = trung vị; tỉ lệ cho chỉ số đúng/sai)

| Chỉ số | A: Một LLM (single-agent) | B1: Bản nháp Biên kịch | B2: Script Council (multi-agent) |
|---|---|---|---|
| Lỗi tất định (det_errors) ↓ thấp hơn tốt hơn | 0.60 ± 0.77; tv 0.00 (n=30) | 0.70 ± 0.60; tv 1.00 (n=30) | 0.07 ± 0.25; tv 0.00 (n=30) |
| Lỗi kiểm duyệt nghiêm ngặt (strict_errors) ↓ thấp hơn tốt hơn | 0.82 ± 0.60; tv 1.00 (n=11) | 0.69 ± 0.48; tv 1.00 (n=13) | 0.36 ± 0.50; tv 0.00 (n=11) |
| Đạt kiểm duyệt nghiêm ngặt (strict_pass) ↑ cao hơn tốt hơn | 27.3% (3/11) | 30.8% (4/13) | 63.6% (7/11) |
| Không lỗi tất định (det_errors=0) ↑ cao hơn tốt hơn | 53.3% (16/30) | 36.7% (11/30) | 93.3% (28/30) |
| Số phần nhận diện (sections_found, tối đa 7) ↑ cao hơn tốt hơn | 6.97 ± 0.18; tv 7.00 (n=30) | 7.00 ± 0.00; tv 7.00 (n=30) | 7.00 ± 0.00; tv 7.00 (n=30) |
| Số từ (words) | 368.37 ± 44.05; tv 371.00 (n=30) | 368.27 ± 58.90; tv 367.50 (n=30) | 359.43 ± 54.55; tv 359.50 (n=30) |
| Đúng độ dài 90–150 giây (in_length) ↑ cao hơn tốt hơn | 60.0% (18/30) | 56.7% (17/30) | 63.3% (19/30) |
| Thời gian sinh (gen_seconds, giây) ↓ thấp hơn tốt hơn | 5.95 ± 6.27; tv 3.71 (n=30) | 14.22 ± 11.97; tv 11.70 (n=30) | 14.22 ± 11.97; tv 11.70 (n=30) |

### Số lượng issue theo mã, theo pha và nhánh

| Pha | Nhánh | BLACKLIST_CLAIM | LLM_AUDIT | PRICE_MISMATCH | SCARCITY_UNVERIFIED |
|---|---|---|---|---|---|
| deterministic | A: Một LLM | 6 | 0 | 2 | 10 |
| deterministic | B1: Bản nháp | 1 | 0 | 1 | 19 |
| deterministic | B2: Council | 1 | 0 | 1 | 0 |
| strict | A: Một LLM | 2 | 3 | 0 | 4 |
| strict | B1: Bản nháp | 0 | 2 | 0 | 7 |
| strict | B2: Council | 0 | 4 | 0 | 0 |

## Bảng 2. So sánh A (x) và B2 (y)

n = số sản phẩm ghép cặp có đủ dữ liệu ở cả hai nhánh. Hiệu = y − x. b = số cặp x đạt mà y không, c = số cặp y đạt mà x không.

| Chỉ số | n | A: Một LLM (x) | B2 (y) | Hiệu (y−x) | Phụ | p (hai phía) |
|---|---|---|---|---|---|---|
| Lỗi tất định (det_errors) ↓ thấp hơn tốt hơn | 30 | 0.60 ± 0.77 | 0.07 ± 0.25 | -0.53 | tv 0.00 / 0.00 | <0.001 (Wilcoxon) |
| Lỗi kiểm duyệt nghiêm ngặt (strict_errors) ↓ thấp hơn tốt hơn | 9 | 0.78 ± 0.67 | 0.33 ± 0.50 | -0.44 | tv 1.00 / 0.00 | 0.359 (Wilcoxon) |
| Đạt kiểm duyệt nghiêm ngặt (strict_pass) ↑ cao hơn tốt hơn | 9 | 33.3% | 66.7% | +33.3 điểm % | b=3, c=6 | 0.508 (McNemar exact) |
| Không lỗi tất định (det_errors=0) ↑ cao hơn tốt hơn | 30 | 53.3% | 93.3% | +40.0 điểm % | b=0, c=12 | <0.001 (McNemar exact) |
| Số phần nhận diện (sections_found, tối đa 7) ↑ cao hơn tốt hơn | 30 | 6.97 ± 0.18 | 7.00 ± 0.00 | +0.03 | tv 7.00 / 7.00 | 0.728 (Wilcoxon) |
| Số từ (words) | 30 | 368.37 ± 44.05 | 359.43 ± 54.55 | -8.93 | tv 371.00 / 359.50 | 0.440 (Wilcoxon) |
| Đúng độ dài 90–150 giây (in_length) ↑ cao hơn tốt hơn | 30 | 60.0% | 63.3% | +3.3 điểm % | b=6, c=7 | 1.000 (McNemar exact) |
| Thời gian sinh (gen_seconds, giây) ↓ thấp hơn tốt hơn | 30 | 5.95 ± 6.27 | 14.22 ± 11.97 | +8.27 | tv 3.71 / 11.70 | <0.001 (Wilcoxon) |

## Bảng 3. Ablation: B1 (x) và B2 (y)

n = số sản phẩm ghép cặp có đủ dữ liệu ở cả hai nhánh. Hiệu = y − x. b = số cặp x đạt mà y không, c = số cặp y đạt mà x không.

| Chỉ số | n | B1: Bản nháp (x) | B2 (y) | Hiệu (y−x) | Phụ | p (hai phía) |
|---|---|---|---|---|---|---|
| Lỗi tất định (det_errors) ↓ thấp hơn tốt hơn | 30 | 0.70 ± 0.60 | 0.07 ± 0.25 | -0.63 | tv 1.00 / 0.00 | <0.001 (Wilcoxon) |
| Lỗi kiểm duyệt nghiêm ngặt (strict_errors) ↓ thấp hơn tốt hơn | 10 | 0.60 ± 0.52 | 0.30 ± 0.48 | -0.30 | tv 1.00 / 0.00 | 0.209 (Wilcoxon) |
| Đạt kiểm duyệt nghiêm ngặt (strict_pass) ↑ cao hơn tốt hơn | 10 | 40.0% | 70.0% | +30.0 điểm % | b=1, c=4 | 0.375 (McNemar exact) |
| Không lỗi tất định (det_errors=0) ↑ cao hơn tốt hơn | 30 | 36.7% | 93.3% | +56.7 điểm % | b=0, c=17 | <0.001 (McNemar exact) |
| Số phần nhận diện (sections_found, tối đa 7) ↑ cao hơn tốt hơn | 30 | 7.00 ± 0.00 | 7.00 ± 0.00 | +0.00 | tv 7.00 / 7.00 | 1.000 (Wilcoxon) |
| Số từ (words) | 30 | 368.27 ± 58.90 | 359.43 ± 54.55 | -8.83 | tv 367.50 / 359.50 | <0.001 (Wilcoxon) |
| Đúng độ dài 90–150 giây (in_length) ↑ cao hơn tốt hơn | 30 | 56.7% | 63.3% | +6.7 điểm % | b=0, c=2 | 0.500 (McNemar exact) |
| Thời gian sinh (gen_seconds, giây) ↓ thấp hơn tốt hơn | 30 | 14.22 ± 11.97 | 14.22 ± 11.97 | +0.00 | tv 11.70 / 11.70 | 1.000 (Wilcoxon) |

## Bảng 4. LLM-judge mù (cặp đôi, đã đổi vị trí)

| Cặp | n hợp lệ | B2 thắng | Hòa | B2 thua | p kiểm định dấu |
|---|---|---|---|---|---|
| A_vs_B2 | 29 | 8 | 9 | 12 | 0.503 (n không hòa = 20) |
| B1_vs_B2 | 27 | 16 | 11 | 0 | <0.001 (n không hòa = 16) |

### Điểm theo tiêu chí, cặp A_vs_B2 (thang 1–5, cao hơn tốt hơn)

| Tiêu chí | n | A: Một LLM | B2: Council | Hiệu (B2−x) | p (Wilcoxon) |
|---|---|---|---|---|---|
| Chính xác | 29 | 3.59 ± 0.76 | 3.24 ± 1.22 | -0.34 | 0.195 |
| Tự nhiên | 29 | 4.31 ± 0.54 | 3.62 ± 0.44 | -0.69 | <0.001 |
| Hấp dẫn | 29 | 3.93 ± 0.22 | 3.07 ± 0.35 | -0.86 | <0.001 |
| Tuân thủ | 29 | 3.93 ± 0.51 | 4.07 ± 0.78 | +0.14 | 0.303 |

### Điểm theo tiêu chí, cặp B1_vs_B2 (thang 1–5, cao hơn tốt hơn)

| Tiêu chí | n | B1: Bản nháp | B2: Council | Hiệu (B2−x) | p (Wilcoxon) |
|---|---|---|---|---|---|
| Chính xác | 27 | 3.31 ± 1.13 | 3.31 ± 1.13 | +0.00 | 1.000 |
| Tự nhiên | 27 | 3.78 ± 0.40 | 3.80 ± 0.40 | +0.02 | 0.715 |
| Hấp dẫn | 27 | 3.33 ± 0.44 | 3.28 ± 0.40 | -0.06 | 0.305 |
| Tuân thủ | 27 | 3.35 ± 0.88 | 4.20 ± 0.76 | +0.85 | <0.001 |

## Bảng 5. Độ trễ và số lần gọi LLM (↓ thấp hơn tốt hơn)

| Nhánh | n | gen_seconds TB | gen_seconds trung vị | llm_calls TB | writer_ms TB | editor_ms TB | editor_changed_pct TB / trung vị / max |
|---|---|---|---|---|---|---|---|
| A: Một LLM (single-agent) | 30 | 5.95 | 3.71 | 1.0 | chưa có dữ liệu | chưa có dữ liệu | chưa có dữ liệu |
| B1: Bản nháp Biên kịch | 30 | 14.22 | 11.70 | 2.0 | 6073 | 8038 | 1.35 / 0.95 / 6.20 |
| B2: Script Council (multi-agent) | 30 | 14.22 | 11.70 | 2.0 | 6073 | 8038 | 1.35 / 0.95 / 6.20 |

## Lưu ý

- Mỗi nhánh chỉ chạy 1 lần; judge có thể thiên lệch; chỉ đo purpose `product_video`; so sánh A vs B2 là so hai đường production, B1 vs B2 mới tách riêng tác dụng của Biên tập trưởng.
- Chỉ số strict cần kiểm duyệt LLM; các dòng chưa có strict bị loại khỏi phép ghép cặp tương ứng.
