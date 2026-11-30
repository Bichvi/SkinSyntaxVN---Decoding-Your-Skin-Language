# Kết quả thực nghiệm đánh giá gợi ý "Dành cho bạn"

Mọi số liệu dưới đây do analyze.py sinh ra từ results_system.json, catalog_snapshot.json và profiles.json (seed 20261128, 24 hồ sơ, 200 lần lặp ngẫu nhiên).

Tập ứng viên: 1353 sản phẩm trong snapshot, 1348 sản phẩm bán được thuộc chăm sóc da mặt; 82 sản phẩm thiếu bảng thành phần đầy đủ; 5 sản phẩm không có thông tin loại da. Kích thước tập ứng viên trung bình mỗi hồ sơ (sau lọc ngân sách): 1149.

Tỉ lệ nhãn trong tập ứng viên (trung bình theo hồ sơ): relevance 0 = 0.277, relevance 1 = 0.264, relevance 2 = 0.458. Tỉ lệ này cũng là kỳ vọng của mốc ngẫu nhiên nếu không có ràng buộc theo bước routine.

Kiểm tra nhất quán: 0 hồ sơ có kích thước tập ứng viên tính lại lệch số sản phẩm hệ thống đã chấm; 0 sản phẩm do hệ thống trả nằm ngoài tập ứng viên tính lại.

## 1. Số liệu trung bình trên 24 hồ sơ (tập ứng viên giống hệ thống, đã lọc ngân sách)

| Chỉ số | A Hệ thống | B Phổ biến IMDb | C Ngẫu nhiên |
|---|---|---|---|
| P@5 (rel ≥ 1) | 0.867 (SD 0.152) | 0.917 (SD 0.117) | 0.742 (SD 0.145) |
| P@5 (rel = 2) | 0.750 (SD 0.198) | 0.558 (SD 0.186) | 0.458 (SD 0.109) |
| P@10 (rel ≥ 1) | 0.829 (SD 0.194) | 0.787 (SD 0.227) | 0.724 (SD 0.149) |
| P@10 (rel = 2) | 0.654 (SD 0.177) | 0.513 (SD 0.236) | 0.424 (SD 0.094) |
| P@5 (rel ≥ 1, chặt: phải hợp loại da) | 0.808 (SD 0.172) | 0.750 (SD 0.169) | 0.656 (SD 0.126) |
| P@10 (rel ≥ 1, chặt: phải hợp loại da) | 0.754 (SD 0.193) | 0.608 (SD 0.267) | 0.637 (SD 0.125) |
| nDCG@10 | 0.739 (SD 0.155) | 0.614 (SD 0.230) | 0.522 (SD 0.100) |
| Tỉ lệ vi phạm cứng @5 | 0.133 (SD 0.152) | 0.083 (SD 0.117) | 0.258 (SD 0.145) |
| Tỉ lệ vi phạm cứng @10 | 0.171 (SD 0.194) | 0.212 (SD 0.227) | 0.276 (SD 0.149) |
|   trong đó vi phạm thành phần tránh @10 | 0.125 (SD 0.148) | 0.108 (SD 0.164) | 0.218 (SD 0.143) |
|   trong đó vượt ngân sách @10 | 0.000 (SD 0.000) | 0.000 (SD 0.000) | 0.000 (SD 0.000) |
|   trong đó ghi rõ không hợp loại da @10 | 0.050 (SD 0.138) | 0.113 (SD 0.201) | 0.077 (SD 0.090) |
| Số thương hiệu khác nhau trong top-10 | 8.29 (SD 0.86) | 5.88 (SD 0.34) | 9.14 (SD 0.12) |
| Số bước routine khác nhau trong top-10 | 6.88 (SD 0.34) | 6.88 (SD 0.34) | 6.88 (SD 0.34) |
| Độ phủ bước routine @10 | 1.000 (SD 0.000) | 1.000 (SD 0.000) | 1.000 (SD 0.000) |

SD là độ lệch chuẩn giữa các hồ sơ. Với C, mỗi hồ sơ lấy trung bình của 200 lần xếp ngẫu nhiên.

## 2. Kiểm định Wilcoxon ghép cặp theo hồ sơ (hai phía)

W là thống kê của scipy.stats.wilcoxon (zero_method=wilcox). p đầy đủ là p-value hai phía chưa hiệu chỉnh; p Holm là sau hiệu chỉnh Holm trên toàn bộ 60 kiểm định (cả hai biến thể). CI95 là khoảng bootstrap (10000 lần) của chênh lệch trung bình. "A hơn/A kém/Hòa" đếm số hồ sơ có A lớn hơn, nhỏ hơn, bằng.

### Biến thể chính (tập ứng viên đã lọc ngân sách): A so với B

| Chỉ số | TB A | TB đối chứng | Chênh TB | CI95 chênh | W | p (hai phía) | p Holm | A hơn/A kém/Hòa | rank-biserial |
|---|---|---|---|---|---|---|---|---|---|
| p5_ge1 | 0.867 | 0.917 | -0.050 | [-0.117; 0.008] | 10.5 | 0.149664 | 0.207468 | 1 | 3/6/15 | -0.533 |
| p5_eq2 | 0.750 | 0.558 | 0.192 | [0.108; 0.275] | 18.0 | 0.00306504 | 0.00198998 | 0.101146 | 16/2/6 | 0.789 |
| p10_ge1 | 0.829 | 0.787 | 0.042 | [-0.042; 0.129] | 50.0 | 0.345448 | 0.396246 | 1 | 10/6/8 | 0.265 |
| p10_eq2 | 0.654 | 0.513 | 0.142 | [0.050; 0.242] | 47.5 | 0.0177981 | 0.0157298 | 0.498348 | 16/5/3 | 0.589 |
| p5_ge1_strict | 0.808 | 0.750 | 0.058 | [-0.033; 0.150] | 73.5 | 0.232979 | 0.253907 | 1 | 13/7/4 | 0.300 |
| p10_ge1_strict | 0.754 | 0.608 | 0.146 | [0.033; 0.258] | 54.0 | 0.0323008 | 0.0310797 | 0.775218 | 15/6/3 | 0.532 |
| ndcg10 | 0.739 | 0.614 | 0.125 | [0.040; 0.215] | 64.0 | 0.0126048 | 0.0126299 | 0.36554 | 16/8/0 | 0.573 |
| viol5 | 0.133 | 0.083 | 0.050 | [-0.017; 0.117] | 10.5 | 0.140773 | 0.174658 | 1 | 6/3/15 | 0.533 |
| viol10 | 0.171 | 0.212 | -0.042 | [-0.129; 0.046] | 48.0 | 0.298537 | 0.318837 | 1 | 6/10/8 | -0.294 |
| viol10_avoid | 0.125 | 0.108 | 0.017 | [-0.062; 0.092] | 57.5 | 0.583305 | 0.608014 | 1 | 8/8/8 | 0.154 |
| viol10_budget | 0.000 | 0.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| viol10_skin_conflict | 0.050 | 0.113 | -0.062 | [-0.125; -0.013] | 1.0 | 0.0434169 | 0.0621594 | 0.955171 | 1/5/18 | -0.905 |
| brands10 | 8.29 | 5.88 | 2.42 | [2.08; 2.71] | 0.0 | 1.192e-07 | 1.000e-05 | 7.153e-06 | 24/0/0 | 1.000 |
| steps10 | 6.88 | 6.88 | 0.00 | [0.00; 0.00] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| step_cov10 | 1.000 | 1.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |

### Biến thể chính (tập ứng viên đã lọc ngân sách): A so với C

| Chỉ số | TB A | TB đối chứng | Chênh TB | CI95 chênh | W | p (hai phía) | p Holm | A hơn/A kém/Hòa | rank-biserial |
|---|---|---|---|---|---|---|---|---|---|
| p5_ge1 | 0.867 | 0.742 | 0.125 | [0.088; 0.161] | 1.5 | 7.402e-05 | 1.000e-05 | 0.00325701 | 20/1/3 | 0.987 |
| p5_eq2 | 0.750 | 0.458 | 0.292 | [0.225; 0.357] | 2.0 | 3.576e-07 | 1.000e-05 | 1.895e-05 | 23/1/0 | 0.987 |
| p10_ge1 | 0.829 | 0.724 | 0.105 | [0.048; 0.159] | 33.0 | 0.00413721 | 0.00302997 | 0.128253 | 17/4/3 | 0.714 |
| p10_eq2 | 0.654 | 0.424 | 0.231 | [0.168; 0.291] | 10.0 | 5.126e-06 | 1.000e-05 | 0.0002563 | 21/3/0 | 0.933 |
| p5_ge1_strict | 0.808 | 0.656 | 0.152 | [0.102; 0.198] | 18.0 | 3.016e-05 | 6.000e-05 | 0.00141752 | 21/3/0 | 0.880 |
| p10_ge1_strict | 0.754 | 0.637 | 0.117 | [0.051; 0.178] | 52.0 | 0.00390065 | 0.00389996 | 0.124821 | 18/6/0 | 0.653 |
| ndcg10 | 0.739 | 0.522 | 0.217 | [0.166; 0.269] | 0.0 | 1.192e-07 | 1.000e-05 | 7.153e-06 | 24/0/0 | 1.000 |
| viol5 | 0.133 | 0.258 | -0.125 | [-0.160; -0.089] | 1.0 | 6.899e-05 | 1.000e-05 | 0.00310444 | 1/20/3 | -0.991 |
| viol10 | 0.171 | 0.276 | -0.105 | [-0.159; -0.047] | 33.0 | 0.00413721 | 0.00302997 | 0.128253 | 4/17/3 | -0.714 |
| viol10_avoid | 0.125 | 0.218 | -0.093 | [-0.140; -0.046] | 22.0 | 0.0019443 | 0.00101999 | 0.0680032 | 3/17/4 | -0.790 |
| viol10_budget | 0.000 | 0.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| viol10_skin_conflict | 0.050 | 0.077 | -0.027 | [-0.064; 0.018] | 30.0 | 0.0277203 | 0.0255997 | 0.74786 | 2/15/7 | -0.608 |
| brands10 | 8.29 | 9.14 | -0.85 | [-1.18; -0.52] | 11.0 | 6.557e-06 | 1.000e-05 | 0.000321269 | 1/23/0 | -0.927 |
| steps10 | 6.88 | 6.88 | 0.00 | [0.00; 0.00] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| step_cov10 | 1.000 | 1.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |

### Biến thể không lọc ngân sách cho B và C (ứng viên rộng hơn): A so với B

| Chỉ số | TB A | TB đối chứng | Chênh TB | CI95 chênh | W | p (hai phía) | p Holm | A hơn/A kém/Hòa | rank-biserial |
|---|---|---|---|---|---|---|---|---|---|
| p5_ge1 | 0.867 | 0.792 | 0.075 | [-0.033; 0.200] | 22.0 | 0.324937 | 0.355586 | 1 | 7/4/13 | 0.333 |
| p5_eq2 | 0.750 | 0.492 | 0.258 | [0.167; 0.350] | 7.5 | 0.000409737 | 1.000e-04 | 0.0159798 | 18/1/5 | 0.921 |
| p10_ge1 | 0.829 | 0.700 | 0.129 | [0.021; 0.237] | 37.0 | 0.0334312 | 0.0334797 | 0.775218 | 13/5/6 | 0.567 |
| p10_eq2 | 0.654 | 0.454 | 0.200 | [0.108; 0.292] | 26.5 | 0.00194295 | 0.00100999 | 0.0680032 | 18/3/3 | 0.771 |
| p5_ge1_strict | 0.808 | 0.625 | 0.183 | [0.100; 0.267] | 18.5 | 0.00112402 | 0.000539995 | 0.0415889 | 17/3/4 | 0.824 |
| p10_ge1_strict | 0.754 | 0.521 | 0.233 | [0.137; 0.325] | 24.5 | 0.000910729 | 0.000329997 | 0.0346077 | 19/3/2 | 0.806 |
| ndcg10 | 0.739 | 0.537 | 0.202 | [0.111; 0.295] | 29.0 | 0.000205159 | 0.000239998 | 0.00820637 | 18/6/0 | 0.807 |
| viol5 | 0.133 | 0.208 | -0.075 | [-0.192; 0.033] | 21.0 | 0.278517 | 0.346207 | 1 | 4/7/13 | -0.364 |
| viol10 | 0.171 | 0.300 | -0.129 | [-0.233; -0.025] | 35.5 | 0.0290197 | 0.0280797 | 0.74786 | 5/13/6 | -0.585 |
| viol10_avoid | 0.125 | 0.113 | 0.013 | [-0.062; 0.083] | 57.5 | 0.583305 | 0.603394 | 1 | 8/8/8 | 0.154 |
| viol10_budget | 0.000 | 0.096 | -0.096 | [-0.192; -0.021] | 0.0 | 0.0587817 | 0.125739 | 1 | 0/4/20 | -1.000 |
| viol10_skin_conflict | 0.050 | 0.117 | -0.067 | [-0.129; -0.013] | 1.0 | 0.04401 | 0.0621594 | 0.955171 | 1/5/18 | -0.905 |
| brands10 | 8.29 | 6.00 | 2.29 | [1.96; 2.62] | 0.0 | 1.192e-07 | 1.000e-05 | 7.153e-06 | 24/0/0 | 1.000 |
| steps10 | 6.88 | 6.88 | 0.00 | [0.00; 0.00] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| step_cov10 | 1.000 | 1.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |

### Biến thể không lọc ngân sách cho B và C (ứng viên rộng hơn): A so với C

| Chỉ số | TB A | TB đối chứng | Chênh TB | CI95 chênh | W | p (hai phía) | p Holm | A hơn/A kém/Hòa | rank-biserial |
|---|---|---|---|---|---|---|---|---|---|
| p5_ge1 | 0.867 | 0.637 | 0.229 | [0.167; 0.300] | 0.0 | 1.192e-07 | 1.000e-05 | 7.153e-06 | 24/0/0 | 1.000 |
| p5_eq2 | 0.750 | 0.393 | 0.357 | [0.286; 0.424] | 1.0 | 2.384e-07 | 1.000e-05 | 1.287e-05 | 23/1/0 | 0.993 |
| p10_ge1 | 0.829 | 0.639 | 0.190 | [0.115; 0.267] | 25.0 | 0.000107646 | 0.000119999 | 0.00462878 | 22/2/0 | 0.833 |
| p10_eq2 | 0.654 | 0.369 | 0.285 | [0.213; 0.354] | 6.0 | 1.669e-06 | 1.000e-05 | 8.512e-05 | 21/3/0 | 0.960 |
| p5_ge1_strict | 0.808 | 0.563 | 0.245 | [0.191; 0.300] | 3.0 | 5.960e-07 | 1.000e-05 | 3.099e-05 | 23/1/0 | 0.980 |
| p10_ge1_strict | 0.754 | 0.562 | 0.192 | [0.116; 0.263] | 22.0 | 6.390e-05 | 8.000e-05 | 0.00293922 | 20/4/0 | 0.853 |
| ndcg10 | 0.739 | 0.460 | 0.279 | [0.219; 0.340] | 0.0 | 1.192e-07 | 1.000e-05 | 7.153e-06 | 24/0/0 | 1.000 |
| viol5 | 0.133 | 0.363 | -0.229 | [-0.300; -0.167] | 0.0 | 1.192e-07 | 1.000e-05 | 7.153e-06 | 0/24/0 | -1.000 |
| viol10 | 0.171 | 0.361 | -0.190 | [-0.266; -0.114] | 25.0 | 0.000107646 | 0.000119999 | 0.00462878 | 2/22/0 | -0.833 |
| viol10_avoid | 0.125 | 0.211 | -0.086 | [-0.129; -0.041] | 20.0 | 0.00150729 | 0.000759992 | 0.0542623 | 3/17/4 | -0.810 |
| viol10_budget | 0.000 | 0.122 | -0.122 | [-0.204; -0.056] | 0.0 | 0.000131008 | 2.000e-05 | 0.00537133 | 0/19/5 | -1.000 |
| viol10_skin_conflict | 0.050 | 0.076 | -0.026 | [-0.063; 0.018] | 30.0 | 0.0276985 | 0.0254997 | 0.74786 | 2/15/7 | -0.608 |
| brands10 | 8.29 | 9.21 | -0.91 | [-1.26; -0.57] | 12.0 | 8.345e-06 | 1.000e-05 | 0.000400543 | 2/22/0 | -0.920 |
| steps10 | 6.88 | 6.88 | 0.00 | [0.00; 0.00] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| step_cov10 | 1.000 | 1.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |

Ghi chú: p (hai phía) là p-value của scipy.stats.wilcoxon với method=auto (exact khi không có chênh lệch bằng 0, ngược lại xấp xỉ chuẩn; phương pháp thực dùng ghi ở khóa method trong summary.json). Vì nhiều chỉ số là bội của 0,1 nên có nhiều giá trị chênh bằng nhau; cột p hoán vị là kiểm định hoán vị dấu 100000 lần tự cài đặt trên hạng của chênh lệch (bỏ chênh lệch bằng 0, p có cộng 1) để đối chiếu.

## 3. Biến thể không lọc ngân sách cho B và C

Mốc B và C ở biến thể này không biết ngân sách nên có thể chọn sản phẩm vượt ngân sách, trong khi hệ thống luôn lọc ngân sách ở bước truy vấn.

| Chỉ số | A | B (không lọc ngân sách) | C (không lọc ngân sách) |
|---|---|---|---|
| P@5 (rel ≥ 1) | 0.867 | 0.792 | 0.637 |
| P@5 (rel = 2) | 0.750 | 0.492 | 0.393 |
| P@10 (rel ≥ 1) | 0.829 | 0.700 | 0.639 |
| P@10 (rel = 2) | 0.654 | 0.454 | 0.369 |
| P@5 (rel ≥ 1, chặt: phải hợp loại da) | 0.808 | 0.625 | 0.563 |
| P@10 (rel ≥ 1, chặt: phải hợp loại da) | 0.754 | 0.521 | 0.562 |
| nDCG@10 | 0.739 | 0.537 | 0.460 |
| Tỉ lệ vi phạm cứng @5 | 0.133 | 0.208 | 0.363 |
| Tỉ lệ vi phạm cứng @10 | 0.171 | 0.300 | 0.361 |
|   trong đó vi phạm thành phần tránh @10 | 0.125 | 0.113 | 0.211 |
|   trong đó vượt ngân sách @10 | 0.000 | 0.096 | 0.122 |
|   trong đó ghi rõ không hợp loại da @10 | 0.050 | 0.117 | 0.076 |
| Số thương hiệu khác nhau trong top-10 | 8.29 | 6.00 | 9.21 |
| Số bước routine khác nhau trong top-10 | 6.88 | 6.88 | 6.88 |
| Độ phủ bước routine @10 | 1.000 | 1.000 | 1.000 |

## 4. Đa dạng và mức cá nhân hóa giữa các hồ sơ

| Phương pháp | Số sản phẩm khác nhau trong top-10 của 24 hồ sơ | Tỉ lệ so với kho sản phẩm hợp lệ | Jaccard trung bình giữa hai hồ sơ bất kỳ (top-10) |
|---|---|---|---|
| A Hệ thống | 113 | 0.084 | 0.067 |
| B Phổ biến IMDb | 17 | 0.013 | 0.758 |
| C Ngẫu nhiên (một lần chạy mẫu) | 210 | 0.156 | 0.007 |

## 5. Vi phạm cứng trong top-10 theo loại (cộng dồn 24 hồ sơ x 10 vị trí)

| Phương pháp | Số vị trí | Số hồ sơ có vi phạm | Chi tiết |
|---|---|---|---|
| A | 240 | 14 | avoid:aha: 4; avoid:alcohol: 1; avoid:bha: 4; avoid:essential oil: 1; avoid:fragrance/parfum: 13; avoid:paraben: 2; avoid:silicone: 7; skin_conflict: 12 |
| B | 240 | 16 | avoid:aha: 8; avoid:alcohol: 6; avoid:bha: 2; avoid:essential oil: 6; avoid:retinol: 1; avoid:silicone: 3; skin_conflict: 27 |
| C | 240 | 20 | avoid:aha: 1; avoid:alcohol: 22; avoid:bha: 1; avoid:essential oil: 4; avoid:fragrance/parfum: 16; avoid:mineral oil: 3; avoid:paraben: 7; avoid:silicone: 12; skin_conflict: 18 |

Vi phạm thành phần tránh của hệ thống A theo nhãn, trong top-10 (cột "hệ thống tự cảnh báo" là số trường hợp mà chính hệ thống có gắn cờ avoid_ingredient_hits hoặc cảnh báo thành phần tránh):

| Nhãn thành phần | Số vị trí vi phạm trong top-10 | Hệ thống tự cảnh báo |
|---|---|---|
| aha | 4 | 0 |
| alcohol | 1 | 0 |
| bha | 4 | 0 |
| essential oil | 1 | 0 |
| fragrance/parfum | 13 | 0 |
| paraben | 2 | 0 |
| silicone | 7 | 0 |

Trong toàn bộ danh sách 24 đến 28 sản phẩm của A:

| Nhãn thành phần | Số vị trí vi phạm | Hệ thống tự cảnh báo |
|---|---|---|
| aha | 8 | 0 |
| alcohol | 3 | 0 |
| bha | 6 | 0 |
| essential oil | 5 | 0 |
| fragrance/parfum | 41 | 0 |
| paraben | 6 | 0 |
| silicone | 23 | 0 |

Nguyên nhân hệ thống không phát hiện được thành phần tránh (toàn bộ danh sách của A, khớp literal theo cách code của hệ thống làm: nhãn người dùng đã chuẩn hóa phải là chuỗi con của văn bản thành phần; văn bản đầy đủ bị cắt 2000 ký tự):

| Nguyên nhân | Số vị trí |
|---|---|
| nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone) | 85 |
| thành phần chỉ xuất hiện sau ký tự 2000 nên bị cắt bỏ | 7 |
| nhãn có nguyên văn trong phần hệ thống nhìn thấy nhưng vẫn không gắn cờ | 0 |
| hệ thống có gắn cờ | 0 |
| thiếu bảng thành phần | 0 |

Theo nhãn:

| Nhãn | Chi tiết |
|---|---|
| aha | nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone): 7; thành phần chỉ xuất hiện sau ký tự 2000 nên bị cắt bỏ: 1 |
| alcohol | nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone): 3 |
| bha | nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone): 6 |
| essential oil | nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone): 5 |
| fragrance/parfum | nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone): 41 |
| paraben | thành phần chỉ xuất hiện sau ký tự 2000 nên bị cắt bỏ: 6 |
| silicone | nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone): 23 |

## 6. Kiểm tra lời giải thích

### Phạm vi: toàn bộ sản phẩm do hệ thống trả (24 đến 28 mỗi hồ sơ)

Tổng số khẳng định kiểm được: 6370. Đúng theo tiêu chí chặt: 5449 (0.855). Đúng theo tiêu chí lỏng: 5684 (0.892).

| Loại khẳng định | Số lượng | Đúng (chặt) | Tỉ lệ chặt | Đúng (lỏng) | Tỉ lệ lỏng |
|---|---|---|---|---|---|
| active_present | 1153 | 1113 | 0.965 | 1113 | 0.965 |
| budget_in | 520 | 520 | 1.000 | 520 | 1.000 |
| caution_active_present | 355 | 300 | 0.845 | 300 | 0.845 |
| concern_matched_flag | 1054 | 846 | 0.803 | 946 | 0.898 |
| concern_support | 642 | 508 | 0.791 | 563 | 0.877 |
| gentle_note | 123 | 123 | 1.000 | 123 | 1.000 |
| goal_match | 498 | 398 | 0.799 | 438 | 0.880 |
| goal_matched_flag | 498 | 398 | 0.799 | 438 | 0.880 |
| rating_high | 635 | 635 | 1.000 | 635 | 1.000 |
| skin_all | 82 | 54 | 0.659 | 54 | 0.659 |
| skin_match | 810 | 554 | 0.684 | 554 | 0.684 |

### Phạm vi: chỉ top-10

Tổng số khẳng định kiểm được: 2361. Đúng theo tiêu chí chặt: 2018 (0.855). Đúng theo tiêu chí lỏng: 2128 (0.901).

| Loại khẳng định | Số lượng | Đúng (chặt) | Tỉ lệ chặt | Đúng (lỏng) | Tỉ lệ lỏng |
|---|---|---|---|---|---|
| active_present | 427 | 413 | 0.967 | 413 | 0.967 |
| budget_in | 190 | 190 | 1.000 | 190 | 1.000 |
| caution_active_present | 130 | 108 | 0.831 | 108 | 0.831 |
| concern_matched_flag | 381 | 300 | 0.787 | 345 | 0.906 |
| concern_support | 235 | 187 | 0.796 | 212 | 0.902 |
| gentle_note | 47 | 47 | 1.000 | 47 | 1.000 |
| goal_match | 190 | 153 | 0.805 | 173 | 0.911 |
| goal_matched_flag | 190 | 153 | 0.805 | 173 | 0.911 |
| rating_high | 237 | 237 | 1.000 | 237 | 1.000 |
| skin_all | 28 | 20 | 0.714 | 20 | 0.714 |
| skin_match | 306 | 210 | 0.686 | 210 | 0.686 |

Số cặp (hồ sơ, sản phẩm) có ít nhất một khẳng định sai theo tiêu chí chặt: 328 trên 660 (0.497).

## 7. Mức trùng giữa bảng nhãn đúng và luật nội bộ của hệ thống

Trong 46 cặp (vấn đề da, nhóm hoạt chất) của bảng nhãn, 33 cặp cũng xuất hiện trong luật nội bộ của hệ thống (GoiYContentBased::concernKeywords hoặc RecommendationExplainer::ACTIVES_KB), tức 0.717.

| Vấn đề da | Số cặp trong bảng nhãn | Số cặp trùng luật hệ thống |
|---|---|---|
| Mụn viêm, sưng đỏ | 7 | 6 |
| Mụn ẩn, mụn đầu đen | 7 | 5 |
| Lỗ chân lông to | 5 | 3 |
| Thâm mụn, sạm nám, tàn nhang | 11 | 8 |
| Lão hóa, nếp nhăn | 7 | 6 |
| Da khô căng, bong tróc | 9 | 5 |

Các cặp chỉ có trong bảng nhãn: Mụn viêm, sưng đỏ -> retinoid; Mụn ẩn, mụn đầu đen -> azelaic; Mụn ẩn, mụn đầu đen -> benzoyl_peroxide; Lỗ chân lông to -> retinoid; Lỗ chân lông to -> aha; Thâm mụn, sạm nám, tàn nhang -> kojic; Thâm mụn, sạm nám, tàn nhang -> licorice; Thâm mụn, sạm nám, tàn nhang -> butylresorcinol; Lão hóa, nếp nhăn -> niacinamide; Da khô căng, bong tróc -> urea; Da khô căng, bong tróc -> shea; Da khô căng, bong tróc -> petrolatum; Da khô căng, bong tróc -> oat.

## 8. Số liệu theo từng hồ sơ (top-10)

| Hồ sơ | Loại da | Vấn đề | Tránh | Ngân sách | Tập ứng viên | P@10≥1 A/B/C | P@10=2 A/B/C | nDCG@10 A/B/C | Vi phạm@10 A/B/C |
|---|---|---|---|---|---|---|---|---|---|
| P01 | Da nhạy cảm | Da khô căng, bong tróc; Thâm mụn, sạm nám, tàn nhang | không | 1500000 | 1340 | 1.00/1.00/1.00 | 0.60/0.80/0.64 | 0.79/0.86/0.76 | 0.00/0.00/0.00 |
| P02 | Da khô | Da khô căng, bong tróc | không | 500000 | 1145 | 1.00/0.60/0.80 | 0.90/0.30/0.49 | 0.95/0.36/0.57 | 0.00/0.40/0.20 |
| P03 | Da dầu/Hỗn hợp dầu | Mụn ẩn, mụn đầu đen | Paraben | 500000 | 1145 | 1.00/1.00/0.87 | 0.90/0.60/0.45 | 0.85/0.75/0.59 | 0.00/0.00/0.13 |
| P04 | Da dầu/Hỗn hợp dầu | Thâm mụn, sạm nám, tàn nhang; Mụn viêm, sưng đỏ | Silicone, Paraben | không giới hạn | 1348 | 0.80/0.90/0.62 | 0.70/0.80/0.37 | 0.81/0.86/0.46 | 0.20/0.10/0.38 |
| P05 | Da thường/Mọi loại da | Thâm mụn, sạm nám, tàn nhang; Lão hóa, nếp nhăn | Fragrance/Parfum | 500000 | 1145 | 0.60/1.00/0.67 | 0.30/0.20/0.27 | 0.46/0.46/0.39 | 0.40/0.00/0.33 |
| P06 | Da mụn | Thâm mụn, sạm nám, tàn nhang; Lão hóa, nếp nhăn; Mụn ẩn, mụn đầu đen | Silicone, Fragrance/Parfum | 1000000 | 1310 | 0.60/0.90/0.47 | 0.60/0.80/0.28 | 0.68/0.86/0.35 | 0.40/0.10/0.53 |
| P07 | Da khô/Hỗn hợp khô | Da khô căng, bong tróc; Lão hóa, nếp nhăn; Mụn viêm, sưng đỏ | Fragrance/Parfum | 200000 | 520 | 0.60/0.60/0.51 | 0.60/0.60/0.39 | 0.63/0.58/0.42 | 0.40/0.40/0.49 |
| P08 | Da khô/Hỗn hợp khô | Lão hóa, nếp nhăn; Da khô căng, bong tróc | Silicone, Mineral Oil | 500000 | 1145 | 0.80/0.50/0.52 | 0.60/0.30/0.36 | 0.62/0.34/0.43 | 0.20/0.50/0.48 |
| P09 | Da khô/Hỗn hợp khô | Thâm mụn, sạm nám, tàn nhang; Da khô căng, bong tróc; Mụn viêm, sưng đỏ | BHA | không giới hạn | 1348 | 0.40/0.40/0.62 | 0.40/0.20/0.46 | 0.54/0.25/0.50 | 0.60/0.60/0.38 |
| P10 | Da khô | Da khô căng, bong tróc; Thâm mụn, sạm nám, tàn nhang; Lão hóa, nếp nhăn | Mineral Oil | không giới hạn | 1348 | 0.90/0.50/0.76 | 0.90/0.20/0.58 | 0.93/0.30/0.64 | 0.10/0.50/0.24 |
| P11 | Da dầu/Hỗn hợp dầu | Mụn viêm, sưng đỏ; Lỗ chân lông to; Thâm mụn, sạm nám, tàn nhang | Alcohol, Paraben | 1000000 | 1310 | 1.00/0.90/0.66 | 0.90/0.70/0.44 | 0.96/0.81/0.52 | 0.00/0.10/0.34 |
| P12 | Da hỗn hợp thiên dầu | Mụn ẩn, mụn đầu đen | Paraben | 1000000 | 1310 | 1.00/1.00/0.88 | 0.60/0.60/0.45 | 0.68/0.75/0.59 | 0.00/0.00/0.12 |
| P13 | Da thường/Mọi loại da | Da khô căng, bong tróc; Thâm mụn, sạm nám, tàn nhang; Mụn ẩn, mụn đầu đen | Alcohol | 1500000 | 1340 | 1.00/0.90/0.75 | 0.50/0.30/0.42 | 0.64/0.53/0.53 | 0.00/0.10/0.25 |
| P14 | Da dầu/Hỗn hợp dầu | Mụn ẩn, mụn đầu đen; Thâm mụn, sạm nám, tàn nhang | Paraben, Essential Oil | 500000 | 1145 | 0.80/0.40/0.74 | 0.80/0.30/0.48 | 0.85/0.37/0.56 | 0.20/0.60/0.26 |
| P15 | Da mụn | Mụn ẩn, mụn đầu đen; Lão hóa, nếp nhăn; Mụn viêm, sưng đỏ | Fragrance/Parfum | 1500000 | 1340 | 0.80/1.00/0.63 | 0.70/0.70/0.41 | 0.79/0.81/0.47 | 0.20/0.00/0.37 |
| P16 | Da thường/Mọi loại da | Lão hóa, nếp nhăn; Thâm mụn, sạm nám, tàn nhang | AHA, Paraben | 500000 | 1145 | 0.70/0.60/0.77 | 0.50/0.20/0.30 | 0.55/0.32/0.45 | 0.30/0.40/0.23 |
| P17 | Da dầu/Hỗn hợp dầu | Lỗ chân lông to | Retinol, Fragrance/Parfum | 200000 | 520 | 0.70/1.00/0.59 | 0.50/0.70/0.31 | 0.53/0.81/0.40 | 0.30/0.00/0.41 |
| P18 | Da hỗn hợp thiên dầu | Mụn viêm, sưng đỏ; Mụn ẩn, mụn đầu đen | AHA, Retinol | 1000000 | 1310 | 0.90/0.50/0.78 | 0.50/0.20/0.32 | 0.61/0.31/0.47 | 0.10/0.50/0.22 |
| P19 | Da mụn | Mụn ẩn, mụn đầu đen; Lão hóa, nếp nhăn; Thâm mụn, sạm nám, tàn nhang | Mineral Oil, Alcohol | không giới hạn | 1348 | 0.90/0.90/0.71 | 0.80/0.70/0.46 | 0.88/0.81/0.54 | 0.10/0.10/0.29 |
| P20 | Da nhạy cảm | Thâm mụn, sạm nám, tàn nhang | không | 1000000 | 1310 | 1.00/1.00/1.00 | 0.80/0.70/0.48 | 0.91/0.80/0.65 | 0.00/0.00/0.00 |
| P21 | Da nhạy cảm | Thâm mụn, sạm nám, tàn nhang | Alcohol | 200000 | 520 | 1.00/0.90/0.74 | 0.80/0.60/0.38 | 0.89/0.71/0.50 | 0.00/0.10/0.26 |
| P22 | Da khô/Hỗn hợp khô | Da khô căng, bong tróc; Mụn ẩn, mụn đầu đen; Thâm mụn, sạm nám, tàn nhang | Alcohol | không giới hạn | 1348 | 0.40/0.50/0.58 | 0.40/0.30/0.43 | 0.55/0.39/0.48 | 0.60/0.50/0.42 |
| P23 | Da nhạy cảm | Mụn viêm, sưng đỏ; Thâm mụn, sạm nám, tàn nhang | không | 200000 | 520 | 1.00/1.00/1.00 | 0.60/0.80/0.56 | 0.74/0.88/0.71 | 0.00/0.00/0.00 |
| P24 | Da hỗn hợp thiên dầu | Mụn ẩn, mụn đầu đen; Lỗ chân lông to; Thâm mụn, sạm nám, tàn nhang | Alcohol | 1000000 | 1310 | 1.00/0.90/0.71 | 0.80/0.70/0.44 | 0.91/0.81/0.53 | 0.00/0.10/0.29 |

Hình: fig_so_sanh_phuong_phap.png, fig_chenh_lech_theo_ho_so.png.
