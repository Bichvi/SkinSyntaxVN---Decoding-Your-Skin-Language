# Kết quả thực nghiệm đánh giá gợi ý "Dành cho bạn"

Mọi số liệu dưới đây do analyze.py sinh ra từ results_system.json, catalog_snapshot.json và profiles.json (seed 20261128, 24 hồ sơ, 200 lần lặp ngẫu nhiên).

Tập ứng viên: 1353 sản phẩm trong snapshot, 1348 sản phẩm bán được thuộc chăm sóc da mặt; 82 sản phẩm thiếu bảng thành phần đầy đủ; 5 sản phẩm không có thông tin loại da. Kích thước tập ứng viên trung bình mỗi hồ sơ (sau lọc ngân sách): 1149.

Tỉ lệ nhãn trong tập ứng viên (trung bình theo hồ sơ): relevance 0 = 0.277, relevance 1 = 0.264, relevance 2 = 0.458. Tỉ lệ này cũng là kỳ vọng của mốc ngẫu nhiên nếu không có ràng buộc theo bước routine.

Kiểm tra nhất quán: 0 hồ sơ có kích thước tập ứng viên tính lại lệch số sản phẩm hệ thống đã chấm; 0 sản phẩm do hệ thống trả nằm ngoài tập ứng viên tính lại.

## 1. Số liệu trung bình trên 24 hồ sơ (tập ứng viên giống hệ thống, đã lọc ngân sách)

| Chỉ số | A Hệ thống | B Phổ biến IMDb | C Ngẫu nhiên |
|---|---|---|---|
| P@5 (rel ≥ 1) | 0.967 (SD 0.096) | 0.917 (SD 0.117) | 0.742 (SD 0.145) |
| P@5 (rel = 2) | 0.808 (SD 0.172) | 0.558 (SD 0.186) | 0.458 (SD 0.109) |
| P@10 (rel ≥ 1) | 0.942 (SD 0.144) | 0.787 (SD 0.227) | 0.724 (SD 0.149) |
| P@10 (rel = 2) | 0.713 (SD 0.194) | 0.513 (SD 0.236) | 0.424 (SD 0.094) |
| P@5 (rel ≥ 1, chặt: phải hợp loại da) | 0.908 (SD 0.144) | 0.750 (SD 0.169) | 0.656 (SD 0.126) |
| P@10 (rel ≥ 1, chặt: phải hợp loại da) | 0.867 (SD 0.176) | 0.608 (SD 0.267) | 0.637 (SD 0.125) |
| nDCG@10 | 0.803 (SD 0.146) | 0.614 (SD 0.230) | 0.522 (SD 0.100) |
| Tỉ lệ vi phạm cứng @5 | 0.033 (SD 0.096) | 0.083 (SD 0.117) | 0.258 (SD 0.145) |
| Tỉ lệ vi phạm cứng @10 | 0.058 (SD 0.144) | 0.212 (SD 0.227) | 0.276 (SD 0.149) |
|   trong đó vi phạm thành phần tránh @10 | 0.008 (SD 0.028) | 0.108 (SD 0.164) | 0.218 (SD 0.143) |
|   trong đó vượt ngân sách @10 | 0.000 (SD 0.000) | 0.000 (SD 0.000) | 0.000 (SD 0.000) |
|   trong đó ghi rõ không hợp loại da @10 | 0.050 (SD 0.129) | 0.113 (SD 0.201) | 0.077 (SD 0.090) |
| Số thương hiệu khác nhau trong top-10 | 8.21 (SD 1.06) | 5.88 (SD 0.34) | 9.14 (SD 0.12) |
| Số bước routine khác nhau trong top-10 | 6.88 (SD 0.34) | 6.88 (SD 0.34) | 6.88 (SD 0.34) |
| Độ phủ bước routine @10 | 1.000 (SD 0.000) | 1.000 (SD 0.000) | 1.000 (SD 0.000) |

SD là độ lệch chuẩn giữa các hồ sơ. Với C, mỗi hồ sơ lấy trung bình của 200 lần xếp ngẫu nhiên.

## 2. Kiểm định Wilcoxon ghép cặp theo hồ sơ (hai phía)

W là thống kê của scipy.stats.wilcoxon (zero_method=wilcox). p đầy đủ là p-value hai phía chưa hiệu chỉnh; p Holm là sau hiệu chỉnh Holm trên toàn bộ 60 kiểm định (cả hai biến thể). CI95 là khoảng bootstrap (10000 lần) của chênh lệch trung bình. "A hơn/A kém/Hòa" đếm số hồ sơ có A lớn hơn, nhỏ hơn, bằng.

### Biến thể chính (tập ứng viên đã lọc ngân sách): A so với B

| Chỉ số | TB A | TB đối chứng | Chênh TB | CI95 chênh | W | p (hai phía) | p Holm | A hơn/A kém/Hòa | rank-biserial |
|---|---|---|---|---|---|---|---|---|---|
| p5_ge1 | 0.967 | 0.917 | 0.050 | [0.017; 0.083] | 0.0 | 0.0143059 | 0.0307297 | 0.2432 | 6/0/18 | 1.000 |
| p5_eq2 | 0.808 | 0.558 | 0.250 | [0.183; 0.325] | 0.0 | 0.000102398 | 2.000e-05 | 0.00348152 | 19/0/5 | 1.000 |
| p10_ge1 | 0.942 | 0.787 | 0.154 | [0.087; 0.229] | 0.0 | 0.00051507 | 5.000e-05 | 0.0128767 | 15/0/9 | 1.000 |
| p10_eq2 | 0.713 | 0.513 | 0.200 | [0.108; 0.296] | 30.5 | 0.00179594 | 0.00103999 | 0.0377147 | 19/3/2 | 0.759 |
| p5_ge1_strict | 0.908 | 0.750 | 0.158 | [0.075; 0.233] | 29.0 | 0.0036337 | 0.00246998 | 0.072674 | 17/3/4 | 0.724 |
| p10_ge1_strict | 0.867 | 0.608 | 0.258 | [0.142; 0.371] | 32.5 | 0.00129636 | 0.000649994 | 0.0285199 | 19/4/1 | 0.764 |
| ndcg10 | 0.803 | 0.614 | 0.189 | [0.111; 0.274] | 25.0 | 0.000107646 | 0.000119999 | 0.00355232 | 20/4/0 | 0.833 |
| viol5 | 0.033 | 0.083 | -0.050 | [-0.083; -0.017] | 0.0 | 0.0143059 | 0.0307297 | 0.2432 | 0/6/18 | -1.000 |
| viol10 | 0.058 | 0.212 | -0.154 | [-0.229; -0.088] | 0.0 | 0.000555187 | 5.000e-05 | 0.0133245 | 0/15/9 | -1.000 |
| viol10_avoid | 0.008 | 0.108 | -0.100 | [-0.163; -0.046] | 0.0 | 0.000795648 | 0.000219998 | 0.0182999 | 0/13/11 | -1.000 |
| viol10_budget | 0.000 | 0.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| viol10_skin_conflict | 0.050 | 0.113 | -0.062 | [-0.121; -0.017] | 0.0 | 0.0393595 | 0.0622194 | 0.576509 | 0/5/19 | -1.000 |
| brands10 | 8.21 | 5.88 | 2.33 | [1.88; 2.75] | 0.0 | 3.216e-05 | 1.000e-05 | 0.00141502 | 22/0/2 | 1.000 |
| steps10 | 6.88 | 6.88 | 0.00 | [0.00; 0.00] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| step_cov10 | 1.000 | 1.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |

### Biến thể chính (tập ứng viên đã lọc ngân sách): A so với C

| Chỉ số | TB A | TB đối chứng | Chênh TB | CI95 chênh | W | p (hai phía) | p Holm | A hơn/A kém/Hòa | rank-biserial |
|---|---|---|---|---|---|---|---|---|---|
| p5_ge1 | 0.967 | 0.742 | 0.225 | [0.167; 0.283] | 1.0 | 6.890e-05 | 1.000e-05 | 0.00273713 | 20/1/3 | 0.991 |
| p5_eq2 | 0.808 | 0.458 | 0.350 | [0.276; 0.426] | 0.0 | 1.192e-07 | 1.000e-05 | 7.153e-06 | 24/0/0 | 1.000 |
| p10_ge1 | 0.942 | 0.724 | 0.218 | [0.150; 0.282] | 8.0 | 0.000186638 | 4.000e-05 | 0.00559915 | 20/1/3 | 0.931 |
| p10_eq2 | 0.713 | 0.424 | 0.289 | [0.207; 0.369] | 11.0 | 6.557e-06 | 2.000e-05 | 0.000308156 | 21/3/0 | 0.927 |
| p5_ge1_strict | 0.908 | 0.656 | 0.252 | [0.179; 0.319] | 10.0 | 5.126e-06 | 1.000e-05 | 0.000246048 | 21/3/0 | 0.933 |
| p10_ge1_strict | 0.867 | 0.637 | 0.230 | [0.146; 0.308] | 24.0 | 9.084e-05 | 1.000e-04 | 0.00327726 | 20/4/0 | 0.840 |
| ndcg10 | 0.803 | 0.522 | 0.281 | [0.213; 0.348] | 3.0 | 5.960e-07 | 1.000e-05 | 3.397e-05 | 23/1/0 | 0.980 |
| viol5 | 0.033 | 0.258 | -0.225 | [-0.283; -0.166] | 1.0 | 6.899e-05 | 1.000e-05 | 0.00273713 | 1/20/3 | -0.991 |
| viol10 | 0.058 | 0.276 | -0.218 | [-0.282; -0.149] | 8.0 | 0.000186638 | 4.000e-05 | 0.00559915 | 1/20/3 | -0.931 |
| viol10_avoid | 0.008 | 0.218 | -0.210 | [-0.267; -0.154] | 0.0 | 8.857e-05 | 1.000e-05 | 0.00327726 | 0/20/4 | -1.000 |
| viol10_budget | 0.000 | 0.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| viol10_skin_conflict | 0.050 | 0.077 | -0.027 | [-0.061; 0.009] | 42.0 | 0.102434 | 0.108189 | 1 | 3/14/7 | -0.451 |
| brands10 | 8.21 | 9.14 | -0.93 | [-1.35; -0.53] | 20.0 | 4.423e-05 | 2.000e-05 | 0.00190175 | 3/21/0 | -0.867 |
| steps10 | 6.88 | 6.88 | 0.00 | [0.00; 0.00] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| step_cov10 | 1.000 | 1.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |

### Biến thể không lọc ngân sách cho B và C (ứng viên rộng hơn): A so với B

| Chỉ số | TB A | TB đối chứng | Chênh TB | CI95 chênh | W | p (hai phía) | p Holm | A hơn/A kém/Hòa | rank-biserial |
|---|---|---|---|---|---|---|---|---|---|
| p5_ge1 | 0.967 | 0.792 | 0.175 | [0.075; 0.292] | 0.0 | 0.00401651 | 0.00176998 | 0.0763138 | 10/0/14 | 1.000 |
| p5_eq2 | 0.808 | 0.492 | 0.317 | [0.242; 0.392] | 0.0 | 5.160e-05 | 1.000e-05 | 0.00211548 | 21/0/3 | 1.000 |
| p10_ge1 | 0.942 | 0.700 | 0.242 | [0.150; 0.333] | 0.0 | 0.000263725 | 3.000e-05 | 0.0073843 | 17/0/7 | 1.000 |
| p10_eq2 | 0.713 | 0.454 | 0.258 | [0.175; 0.346] | 12.5 | 0.000132763 | 3.000e-05 | 0.00419226 | 22/1/1 | 0.909 |
| p5_ge1_strict | 0.908 | 0.625 | 0.283 | [0.200; 0.367] | 5.5 | 6.843e-05 | 1.000e-05 | 0.00273713 | 21/1/2 | 0.957 |
| p10_ge1_strict | 0.867 | 0.521 | 0.346 | [0.250; 0.438] | 11.5 | 8.345e-06 | 1.000e-05 | 0.000383854 | 22/2/0 | 0.923 |
| ndcg10 | 0.803 | 0.537 | 0.266 | [0.185; 0.348] | 5.0 | 1.192e-06 | 1.000e-05 | 6.318e-05 | 22/2/0 | 0.967 |
| viol5 | 0.033 | 0.208 | -0.175 | [-0.292; -0.075] | 0.0 | 0.00401651 | 0.00176998 | 0.0763138 | 0/10/14 | -1.000 |
| viol10 | 0.058 | 0.300 | -0.242 | [-0.333; -0.154] | 0.0 | 0.000265326 | 3.000e-05 | 0.0073843 | 0/17/7 | -1.000 |
| viol10_avoid | 0.008 | 0.113 | -0.104 | [-0.167; -0.050] | 0.0 | 0.000480707 | 0.000129999 | 0.0124984 | 0/14/10 | -1.000 |
| viol10_budget | 0.000 | 0.096 | -0.096 | [-0.192; -0.021] | 0.0 | 0.0587817 | 0.125739 | 0.764162 | 0/4/20 | -1.000 |
| viol10_skin_conflict | 0.050 | 0.117 | -0.067 | [-0.125; -0.017] | 0.0 | 0.0384339 | 0.0622194 | 0.576509 | 0/5/19 | -1.000 |
| brands10 | 8.21 | 6.00 | 2.21 | [1.79; 2.62] | 0.0 | 3.118e-05 | 1.000e-05 | 0.00140327 | 22/0/2 | 1.000 |
| steps10 | 6.88 | 6.88 | 0.00 | [0.00; 0.00] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| step_cov10 | 1.000 | 1.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |

### Biến thể không lọc ngân sách cho B và C (ứng viên rộng hơn): A so với C

| Chỉ số | TB A | TB đối chứng | Chênh TB | CI95 chênh | W | p (hai phía) | p Holm | A hơn/A kém/Hòa | rank-biserial |
|---|---|---|---|---|---|---|---|---|---|
| p5_ge1 | 0.967 | 0.637 | 0.329 | [0.245; 0.417] | 3.0 | 5.960e-07 | 1.000e-05 | 3.397e-05 | 23/1/0 | 0.980 |
| p5_eq2 | 0.808 | 0.393 | 0.415 | [0.337; 0.494] | 0.0 | 1.192e-07 | 1.000e-05 | 7.153e-06 | 24/0/0 | 1.000 |
| p10_ge1 | 0.942 | 0.639 | 0.303 | [0.220; 0.384] | 6.0 | 1.669e-06 | 1.000e-05 | 8.678e-05 | 23/1/0 | 0.960 |
| p10_eq2 | 0.713 | 0.369 | 0.343 | [0.260; 0.421] | 6.0 | 1.669e-06 | 1.000e-05 | 8.678e-05 | 21/3/0 | 0.960 |
| p5_ge1_strict | 0.908 | 0.563 | 0.345 | [0.270; 0.423] | 3.0 | 5.960e-07 | 1.000e-05 | 3.397e-05 | 22/2/0 | 0.980 |
| p10_ge1_strict | 0.867 | 0.562 | 0.305 | [0.217; 0.388] | 9.0 | 3.934e-06 | 1.000e-05 | 0.000192761 | 22/2/0 | 0.940 |
| ndcg10 | 0.803 | 0.460 | 0.343 | [0.270; 0.414] | 1.0 | 2.384e-07 | 1.000e-05 | 1.383e-05 | 23/1/0 | 0.993 |
| viol5 | 0.033 | 0.363 | -0.329 | [-0.417; -0.243] | 3.0 | 5.960e-07 | 1.000e-05 | 3.397e-05 | 1/23/0 | -0.980 |
| viol10 | 0.058 | 0.361 | -0.303 | [-0.384; -0.219] | 6.0 | 1.669e-06 | 1.000e-05 | 8.678e-05 | 1/23/0 | -0.960 |
| viol10_avoid | 0.008 | 0.211 | -0.203 | [-0.259; -0.146] | 0.0 | 8.857e-05 | 1.000e-05 | 0.00327726 | 0/20/4 | -1.000 |
| viol10_budget | 0.000 | 0.122 | -0.122 | [-0.204; -0.056] | 0.0 | 0.000131008 | 2.000e-05 | 0.00419226 | 0/19/5 | -1.000 |
| viol10_skin_conflict | 0.050 | 0.076 | -0.026 | [-0.060; 0.011] | 42.0 | 0.102386 | 0.105049 | 1 | 3/14/7 | -0.451 |
| brands10 | 8.21 | 9.21 | -1.00 | [-1.43; -0.58] | 20.0 | 4.423e-05 | 5.000e-05 | 0.00190175 | 3/21/0 | -0.867 |
| steps10 | 6.88 | 6.88 | 0.00 | [0.00; 0.00] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |
| step_cov10 | 1.000 | 1.000 | 0.000 | [0.000; 0.000] | n/a | 1 | 1 | 1 | 0/0/24 | n/a |

Ghi chú: p (hai phía) là p-value của scipy.stats.wilcoxon với method=auto (exact khi không có chênh lệch bằng 0, ngược lại xấp xỉ chuẩn; phương pháp thực dùng ghi ở khóa method trong summary.json). Vì nhiều chỉ số là bội của 0,1 nên có nhiều giá trị chênh bằng nhau; cột p hoán vị là kiểm định hoán vị dấu 100000 lần tự cài đặt trên hạng của chênh lệch (bỏ chênh lệch bằng 0, p có cộng 1) để đối chiếu.

## 3. Biến thể không lọc ngân sách cho B và C

Mốc B và C ở biến thể này không biết ngân sách nên có thể chọn sản phẩm vượt ngân sách, trong khi hệ thống luôn lọc ngân sách ở bước truy vấn.

| Chỉ số | A | B (không lọc ngân sách) | C (không lọc ngân sách) |
|---|---|---|---|
| P@5 (rel ≥ 1) | 0.967 | 0.792 | 0.637 |
| P@5 (rel = 2) | 0.808 | 0.492 | 0.393 |
| P@10 (rel ≥ 1) | 0.942 | 0.700 | 0.639 |
| P@10 (rel = 2) | 0.713 | 0.454 | 0.369 |
| P@5 (rel ≥ 1, chặt: phải hợp loại da) | 0.908 | 0.625 | 0.563 |
| P@10 (rel ≥ 1, chặt: phải hợp loại da) | 0.867 | 0.521 | 0.562 |
| nDCG@10 | 0.803 | 0.537 | 0.460 |
| Tỉ lệ vi phạm cứng @5 | 0.033 | 0.208 | 0.363 |
| Tỉ lệ vi phạm cứng @10 | 0.058 | 0.300 | 0.361 |
|   trong đó vi phạm thành phần tránh @10 | 0.008 | 0.113 | 0.211 |
|   trong đó vượt ngân sách @10 | 0.000 | 0.096 | 0.122 |
|   trong đó ghi rõ không hợp loại da @10 | 0.050 | 0.117 | 0.076 |
| Số thương hiệu khác nhau trong top-10 | 8.21 | 6.00 | 9.21 |
| Số bước routine khác nhau trong top-10 | 6.88 | 6.88 | 6.88 |
| Độ phủ bước routine @10 | 1.000 | 1.000 | 1.000 |

## 4. Đa dạng và mức cá nhân hóa giữa các hồ sơ

| Phương pháp | Số sản phẩm khác nhau trong top-10 của 24 hồ sơ | Tỉ lệ so với kho sản phẩm hợp lệ | Jaccard trung bình giữa hai hồ sơ bất kỳ (top-10) |
|---|---|---|---|
| A Hệ thống | 126 | 0.093 | 0.047 |
| B Phổ biến IMDb | 17 | 0.013 | 0.758 |
| C Ngẫu nhiên (một lần chạy mẫu) | 210 | 0.156 | 0.007 |

## 5. Vi phạm cứng trong top-10 theo loại (cộng dồn 24 hồ sơ x 10 vị trí)

| Phương pháp | Số vị trí | Số hồ sơ có vi phạm | Chi tiết |
|---|---|---|---|
| A | 240 | 5 | avoid:bha: 1; avoid:essential oil: 1; skin_conflict: 12 |
| B | 240 | 16 | avoid:aha: 8; avoid:alcohol: 6; avoid:bha: 2; avoid:essential oil: 6; avoid:retinol: 1; avoid:silicone: 3; skin_conflict: 27 |
| C | 240 | 20 | avoid:aha: 1; avoid:alcohol: 22; avoid:bha: 1; avoid:essential oil: 4; avoid:fragrance/parfum: 16; avoid:mineral oil: 3; avoid:paraben: 7; avoid:silicone: 12; skin_conflict: 18 |

Vi phạm thành phần tránh của hệ thống A theo nhãn, trong top-10 (cột "hệ thống tự cảnh báo" là số trường hợp mà chính hệ thống có gắn cờ avoid_ingredient_hits hoặc cảnh báo thành phần tránh):

| Nhãn thành phần | Số vị trí vi phạm trong top-10 | Hệ thống tự cảnh báo |
|---|---|---|
| bha | 1 | 0 |
| essential oil | 1 | 0 |

Trong toàn bộ danh sách 24 đến 28 sản phẩm của A:

| Nhãn thành phần | Số vị trí vi phạm | Hệ thống tự cảnh báo |
|---|---|---|
| alcohol | 1 | 1 |
| bha | 1 | 0 |
| essential oil | 1 | 0 |
| fragrance/parfum | 2 | 2 |

Nguyên nhân hệ thống không phát hiện được thành phần tránh (toàn bộ danh sách của A, khớp literal theo cách code của hệ thống làm: nhãn người dùng đã chuẩn hóa phải là chuỗi con của văn bản thành phần; văn bản đầy đủ bị cắt 2000 ký tự):

| Nguyên nhân | Số vị trí |
|---|---|
| nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone) | 2 |
| thành phần chỉ xuất hiện sau ký tự 2000 nên bị cắt bỏ | 0 |
| nhãn có nguyên văn trong phần hệ thống nhìn thấy nhưng vẫn không gắn cờ | 0 |
| hệ thống có gắn cờ | 3 |
| thiếu bảng thành phần | 0 |

Theo nhãn:

| Nhãn | Chi tiết |
|---|---|
| alcohol | hệ thống có gắn cờ: 1 |
| bha | nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone): 1 |
| essential oil | nhãn gõ vào không xuất hiện nguyên văn trong bảng thành phần (lệch từ đồng nghĩa, ví dụ silicone và dimethicone): 1 |
| fragrance/parfum | hệ thống có gắn cờ: 2 |

## 6. Kiểm tra lời giải thích

### Phạm vi: toàn bộ sản phẩm do hệ thống trả (24 đến 28 mỗi hồ sơ)

Tổng số khẳng định kiểm được: 6208. Đúng theo tiêu chí chặt: 5208 (0.839). Đúng theo tiêu chí lỏng: 5476 (0.882).

| Loại khẳng định | Số lượng | Đúng (chặt) | Tỉ lệ chặt | Đúng (lỏng) | Tỉ lệ lỏng |
|---|---|---|---|---|---|
| active_present | 1114 | 1072 | 0.962 | 1072 | 0.962 |
| avoid_warning | 4 | 3 | 0.750 | 3 | 0.750 |
| budget_in | 520 | 520 | 1.000 | 520 | 1.000 |
| caution_active_present | 319 | 273 | 0.856 | 273 | 0.856 |
| concern_matched_flag | 1050 | 799 | 0.761 | 917 | 0.873 |
| concern_support | 642 | 484 | 0.754 | 544 | 0.847 |
| gentle_note | 123 | 123 | 1.000 | 123 | 1.000 |
| goal_match | 467 | 355 | 0.760 | 400 | 0.857 |
| goal_matched_flag | 467 | 355 | 0.760 | 400 | 0.857 |
| rating_high | 612 | 612 | 1.000 | 612 | 1.000 |
| skin_all | 62 | 42 | 0.677 | 42 | 0.677 |
| skin_match | 828 | 570 | 0.688 | 570 | 0.688 |

### Phạm vi: chỉ top-10

Tổng số khẳng định kiểm được: 2304. Đúng theo tiêu chí chặt: 1926 (0.836). Đúng theo tiêu chí lỏng: 2052 (0.891).

| Loại khẳng định | Số lượng | Đúng (chặt) | Tỉ lệ chặt | Đúng (lỏng) | Tỉ lệ lỏng |
|---|---|---|---|---|---|
| active_present | 407 | 392 | 0.963 | 392 | 0.963 |
| budget_in | 190 | 190 | 1.000 | 190 | 1.000 |
| caution_active_present | 118 | 102 | 0.864 | 102 | 0.864 |
| concern_matched_flag | 383 | 283 | 0.739 | 335 | 0.875 |
| concern_support | 235 | 174 | 0.740 | 204 | 0.868 |
| gentle_note | 48 | 48 | 1.000 | 48 | 1.000 |
| goal_match | 180 | 139 | 0.772 | 161 | 0.894 |
| goal_matched_flag | 180 | 139 | 0.772 | 161 | 0.894 |
| rating_high | 231 | 231 | 1.000 | 231 | 1.000 |
| skin_all | 20 | 12 | 0.600 | 12 | 0.600 |
| skin_match | 312 | 216 | 0.692 | 216 | 0.692 |

Số cặp (hồ sơ, sản phẩm) có ít nhất một khẳng định sai theo tiêu chí chặt: 343 trên 660 (0.520).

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
| P04 | Da dầu/Hỗn hợp dầu | Thâm mụn, sạm nám, tàn nhang; Mụn viêm, sưng đỏ | Silicone, Paraben | không giới hạn | 1348 | 1.00/0.90/0.62 | 0.90/0.80/0.37 | 0.96/0.86/0.46 | 0.00/0.10/0.38 |
| P05 | Da thường/Mọi loại da | Thâm mụn, sạm nám, tàn nhang; Lão hóa, nếp nhăn | Fragrance/Parfum | 500000 | 1145 | 1.00/1.00/0.67 | 0.50/0.20/0.27 | 0.69/0.46/0.39 | 0.00/0.00/0.33 |
| P06 | Da mụn | Thâm mụn, sạm nám, tàn nhang; Lão hóa, nếp nhăn; Mụn ẩn, mụn đầu đen | Silicone, Fragrance/Parfum | 1000000 | 1310 | 1.00/0.90/0.47 | 1.00/0.80/0.28 | 1.00/0.86/0.35 | 0.00/0.10/0.53 |
| P07 | Da khô/Hỗn hợp khô | Da khô căng, bong tróc; Lão hóa, nếp nhăn; Mụn viêm, sưng đỏ | Fragrance/Parfum | 200000 | 520 | 0.70/0.60/0.51 | 0.70/0.60/0.39 | 0.77/0.58/0.42 | 0.30/0.40/0.49 |
| P08 | Da khô/Hỗn hợp khô | Lão hóa, nếp nhăn; Da khô căng, bong tróc | Silicone, Mineral Oil | 500000 | 1145 | 1.00/0.50/0.52 | 0.80/0.30/0.36 | 0.78/0.34/0.43 | 0.00/0.50/0.48 |
| P09 | Da khô/Hỗn hợp khô | Thâm mụn, sạm nám, tàn nhang; Da khô căng, bong tróc; Mụn viêm, sưng đỏ | BHA | không giới hạn | 1348 | 0.40/0.40/0.62 | 0.40/0.20/0.46 | 0.47/0.25/0.50 | 0.60/0.60/0.38 |
| P10 | Da khô | Da khô căng, bong tróc; Thâm mụn, sạm nám, tàn nhang; Lão hóa, nếp nhăn | Mineral Oil | không giới hạn | 1348 | 0.90/0.50/0.76 | 0.90/0.20/0.58 | 0.93/0.30/0.64 | 0.10/0.50/0.24 |
| P11 | Da dầu/Hỗn hợp dầu | Mụn viêm, sưng đỏ; Lỗ chân lông to; Thâm mụn, sạm nám, tàn nhang | Alcohol, Paraben | 1000000 | 1310 | 1.00/0.90/0.66 | 0.80/0.70/0.44 | 0.89/0.81/0.52 | 0.00/0.10/0.34 |
| P12 | Da hỗn hợp thiên dầu | Mụn ẩn, mụn đầu đen | Paraben | 1000000 | 1310 | 1.00/1.00/0.88 | 0.60/0.60/0.45 | 0.68/0.75/0.59 | 0.00/0.00/0.12 |
| P13 | Da thường/Mọi loại da | Da khô căng, bong tróc; Thâm mụn, sạm nám, tàn nhang; Mụn ẩn, mụn đầu đen | Alcohol | 1500000 | 1340 | 1.00/0.90/0.75 | 0.40/0.30/0.42 | 0.59/0.53/0.53 | 0.00/0.10/0.25 |
| P14 | Da dầu/Hỗn hợp dầu | Mụn ẩn, mụn đầu đen; Thâm mụn, sạm nám, tàn nhang | Paraben, Essential Oil | 500000 | 1145 | 0.90/0.40/0.74 | 0.90/0.30/0.48 | 0.93/0.37/0.56 | 0.10/0.60/0.26 |
| P15 | Da mụn | Mụn ẩn, mụn đầu đen; Lão hóa, nếp nhăn; Mụn viêm, sưng đỏ | Fragrance/Parfum | 1500000 | 1340 | 1.00/1.00/0.63 | 0.90/0.70/0.41 | 0.95/0.81/0.47 | 0.00/0.00/0.37 |
| P16 | Da thường/Mọi loại da | Lão hóa, nếp nhăn; Thâm mụn, sạm nám, tàn nhang | AHA, Paraben | 500000 | 1145 | 1.00/0.60/0.77 | 0.50/0.20/0.30 | 0.67/0.32/0.45 | 0.00/0.40/0.23 |
| P17 | Da dầu/Hỗn hợp dầu | Lỗ chân lông to | Retinol, Fragrance/Parfum | 200000 | 520 | 1.00/1.00/0.59 | 0.70/0.70/0.31 | 0.85/0.81/0.40 | 0.00/0.00/0.41 |
| P18 | Da hỗn hợp thiên dầu | Mụn viêm, sưng đỏ; Mụn ẩn, mụn đầu đen | AHA, Retinol | 1000000 | 1310 | 1.00/0.50/0.78 | 0.60/0.20/0.32 | 0.69/0.31/0.47 | 0.00/0.50/0.22 |
| P19 | Da mụn | Mụn ẩn, mụn đầu đen; Lão hóa, nếp nhăn; Thâm mụn, sạm nám, tàn nhang | Mineral Oil, Alcohol | không giới hạn | 1348 | 1.00/0.90/0.71 | 0.90/0.70/0.46 | 0.96/0.81/0.54 | 0.00/0.10/0.29 |
| P20 | Da nhạy cảm | Thâm mụn, sạm nám, tàn nhang | không | 1000000 | 1310 | 1.00/1.00/1.00 | 0.80/0.70/0.48 | 0.91/0.80/0.65 | 0.00/0.00/0.00 |
| P21 | Da nhạy cảm | Thâm mụn, sạm nám, tàn nhang | Alcohol | 200000 | 520 | 1.00/0.90/0.74 | 0.40/0.60/0.38 | 0.61/0.71/0.50 | 0.00/0.10/0.26 |
| P22 | Da khô/Hỗn hợp khô | Da khô căng, bong tróc; Mụn ẩn, mụn đầu đen; Thâm mụn, sạm nám, tàn nhang | Alcohol | không giới hạn | 1348 | 0.70/0.50/0.58 | 0.50/0.30/0.43 | 0.67/0.39/0.48 | 0.30/0.50/0.42 |
| P23 | Da nhạy cảm | Mụn viêm, sưng đỏ; Thâm mụn, sạm nám, tàn nhang | không | 200000 | 520 | 1.00/1.00/1.00 | 0.60/0.80/0.56 | 0.74/0.88/0.71 | 0.00/0.00/0.00 |
| P24 | Da hỗn hợp thiên dầu | Mụn ẩn, mụn đầu đen; Lỗ chân lông to; Thâm mụn, sạm nám, tàn nhang | Alcohol | 1000000 | 1310 | 1.00/0.90/0.71 | 0.90/0.70/0.44 | 0.96/0.81/0.53 | 0.00/0.10/0.29 |

Hình: fig_so_sanh_phuong_phap.png, fig_chenh_lech_theo_ho_so.png.
