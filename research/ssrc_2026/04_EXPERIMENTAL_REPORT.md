# Đánh giá truy xuất lai và tái xếp hạng cho tư vấn sản phẩm chăm sóc da tiếng Việt

**Lâm Nguyễn Mỹ Ngọc và Vũ Bích Vi · Tư liệu thực nghiệm SSRC-II'2026**

## IV. PHƯƠNG PHÁP NGHIÊN CỨU

### A. Kiến trúc thử nghiệm

Nghiên cứu đo tầng truy xuất của SkinSyntaxVN trong một container offline. Mỗi câu hỏi đi qua mô hình embedding, được đối sánh với index Chroma, rồi có thể kết hợp kết quả từ khóa và tái xếp hạng. Phép đo tái sử dụng BM25, RRF và wrapper CrossEncoder của repository. Các service web, lọc theo hồ sơ và LLM không tham gia vào phép đo.

### B. Cấu hình truy xuất

E1 lấy 20 ứng viên theo khoảng cách L2 trên embedding đã chuẩn hóa. E2 bổ sung 20 ứng viên BM25 và hợp nhất hạng với RRF trọng số vector 0,6, BM25 0,4, hằng số 60. E3 dùng chung 20 ứng viên đứng đầu E2 và chấm theo CrossEncoder. Mọi cấu hình trả 10 kết quả. Chênh lệch E2−E1 ước lượng tác động gộp BM25 và RRF. Chênh lệch E3−E2 ước lượng tác động của reranker trên cùng ứng viên. [Cormack, Clarke và Büttcher, SIGIR 2009](https://doi.org/10.1145/1571941.1572114)

### C. Dữ liệu đánh giá

Snapshot CSV lịch sử chứa 6.377 SKU, mỗi SKU là một tài liệu từ 10 trường, không chia cửa sổ. Trong 50 câu tiếng Việt, 30 câu có 34 nhãn đích cấp SKU dựa trên trường catalog đã đối chiếu. 20 câu mở hoặc dự kiến thiếu nguồn chỉ tham gia đo tốc độ. 0 câu được hai tác giả thẩm định tại thời điểm đo. Danh mục Atlas đang dùng có khoảng 2.000 sản phẩm theo tác giả. Kết quả dưới đây chỉ áp dụng cho snapshot CSV đã nêu.

### D. Thiết kế và chỉ số

P@5, R@5, MRR@10, nDCG@5 và Hit@5 được tính macro theo câu ở lần lặp đầu. Ở phạm vi SKU cố định, phân tích khám phá gán tài liệu ngoài danh sách đích mức 0. nDCG dùng gain $2^g-1$ và discount $\log_2(r+1)$. Độ trễ lấy từ đồng hồ đơn điệu và gồm embedding, lấy ứng viên, hợp nhất, rerank nếu có và đóng gói thứ hạng trong tiến trình. p95 dùng nội suy tuyến tính. Thời gian CPU đo bằng đồng hồ tiến trình. [Thiết kế và công thức](02_EXPERIMENT_DESIGN.md)

### E. Môi trường và quy trình

**Bảng I – Môi trường thực nghiệm**

| Tham số | Giá trị |
|---|---|
| Máy chủ | Intel Core i7-12700H, RAM vật lý khoảng 15,7 GiB |
| Giới hạn đo | Docker Desktop 29.6.1, WSL2, giới hạn 4 CPU, PyTorch 4 luồng |
| Thư viện chính | Python 3.11.16, PyTorch 2.13.0+cpu, ChromaDB 1.5.9, Sentence Transformers 6.0.0 |
| Mô hình | Static MRL multilingual và mMARCO mMiniLMv2, revision cố định |
| Index | 6.377 tài liệu, Chroma HNSW L2 trong bộ nhớ |
| Lịch đo | 50 câu × 3 cấu hình × 3 lần, seed 20261115 |
| Warm-up | Ba truy vấn mỗi cấu hình, loại khỏi số liệu |

Các lượt chạy tuần tự và trộn thứ tự cặp cấu hình–câu hỏi trong mỗi lần lặp. Nạp hai model mất **14,01 s**, dựng index và BM25 mất **59,08 s**, đo một lần cho cả run và loại khỏi latency truy vấn. [Manifest](results/raw/main-20261115/manifest.json) · [Thống kê corpus](results/raw/main-20261115/corpus.json)

## V. KẾT QUẢ VÀ THẢO LUẬN

### A. Chất lượng truy xuất

**Bảng II – Kết quả khám phá trên 30 câu có nhãn đích cấp SKU**

| Cấu hình | n | P@5 | R@5 | MRR@10 | nDCG@5 | Hit@5 |
| --- | --- | --- | --- | --- | --- | --- |
| E1 | 30 | 0,1200 | 0,5500 | 0,3753 | 0,4012 | 0,5667 |
| E2 | 30 | 0,1533 | 0,6833 | 0,4833 | 0,5188 | 0,7000 |
| E3 | 30 | 0,1600 | 0,7000 | 0,4706 | 0,5217 | 0,7333 |

Thứ hạng top 10 của các lượt lặp sau so với lượt đầu thay đổi ở 0/100 lượt đối chiếu cho mỗi cấu hình. Kết quả khám phá cho thấy khi thêm BM25/RRF, cả năm chỉ số đều tăng trên nhóm câu có nhãn SKU. Khi thêm CrossEncoder, Recall@5 và Hit@5 tăng nhẹ, nDCG@5 tăng ít và MRR@10 giảm. MRR đo vị trí của kết quả liên quan đầu tiên, nên sự dịch chuyển tài liệu qua top 5 có thể thuận chiều với Recall và ngược chiều với MRR. [CSV chất lượng](results/metrics/quality.csv)

### B. Độ trễ và chi phí tính toán

**Bảng III – Độ trễ trong tiến trình, đơn vị ms**

| Cấu hình | n | Mean | p50 | p95 | Min | Max | Lỗi |
| --- | --- | --- | --- | --- | --- | --- | --- |
| E1 | 150 | 4,846 | 4,643 | 6,989 | 2,744 | 9,210 | 0 |
| E2 | 150 | 116,326 | 113,468 | 159,335 | 65,158 | 232,741 | 0 |
| E3 | 150 | 5337,981 | 5364,622 | 6436,271 | 3864,030 | 6751,869 | 0 |

p50 E3 dao động 4,82–5,89 s giữa ba lần lặp. Stack local và các tác vụ kiểm tra trên máy chủ vẫn chạy trong cùng khoảng thời gian. Có **450 lượt hoàn chỉnh**, **0 lỗi và 0 ngoại lệ timeout**, không đặt deadline cho mỗi câu. Thời gian BM25 trung bình E2 là **110,797 ms**. Bước rerank trung bình E3 là **5223,239 ms**, gồm chấm lại các tài liệu giữ lại để ghi điểm. Thời gian CPU bình quân E1/E2/E3 là **13,106 / 131,253 / 20321,749 ms** mỗi lượt. RSS đỉnh tiến trình là **2185,4 MiB** cho cả run, bao gồm các mô hình và index cùng tồn tại. Không có chi phí request cho nhà cung cấp mô hình trong phép đo offline. [CSV độ trễ](results/metrics/latency.csv) · [Theo từng lần lặp](results/metrics/latency_by_repeat.csv)

### C. Ablation

**Bảng IV – Chênh lệch điểm tuyệt đối và độ trễ tuyệt đối**

| Cặp | Δ P@5 | Δ R@5 | Δ MRR@10 | Δ nDCG@5 | Δ Hit@5 | Δ Mean (ms) | Δ p50 (ms) | Δ p95 (ms) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| E2 - E1 | +0,0333 | +0,1333 | +0,1081 | +0,1176 | +0,1333 | +111,480 | +108,825 | +152,346 |
| E3 - E2 | +0,0067 | +0,0167 | -0,0128 | +0,0029 | +0,0333 | +5221,655 | +5251,154 | +6276,937 |

E2−E1 cho thấy tác động của bước kết hợp từ khóa và hợp nhất. E3−E2 dùng đúng cùng thứ tự ứng viên lai ở 150 cặp đo. CrossEncoder trả điểm thật cho mọi tài liệu E3 đã lưu. Do wrapper tính điểm hai lần, mức tăng latency đo được áp dụng cho cách tích hợp hiện tại. [CSV ablation](results/metrics/ablation.csv)

### D. Phân tích lỗi

**Bảng V – Trường hợp phân biệt được hạn chế ứng viên và đổi thứ hạng**

| Câu | Diễn biến đo được (lần lặp 1) | Diễn giải |
|---|---|---|
| Q002 | SKU Klairs 180 ml vắng trong tập ứng viên ở cả E1, E2 và E3 | Giới hạn nằm ở tạo ứng viên, trước bước CrossEncoder. |
| Q007 | SKU serum d'Alba không ở top 10 E1, hạng 2 E2 và hạng 1 E3 | Thêm BM25/RRF đưa SKU vào vùng đầu. Tái xếp hạng cải thiện thêm một vị trí. |
| Q017 | Bộ Cocoon sen Hậu Giang và bí đao vắng top 10 E1/E2, hạng 6 E3 | SKU có trong ứng viên lai nhưng nằm ngoài top 5 ngay cả sau rerank. |
| Q027 | Hai cỡ CeraVe vắng top 10 E1, hạng 6 và 7 E2, hạng 2 và 1 E3 | Cùng hai ứng viên, CrossEncoder đưa đủ hai vế so sánh vào top 5. |
| Q028 | Hai bản Bioderma hạng 4 và 1 E2, hạng 8 và 4 E3 | Reranker đẩy một vế ra khỏi top 5 dù cả hai SKU còn trong top 10. |
| Q029 | Kem dưỡng 40 và 100 ml có 1/2 đích ở top 5 E2 và 2/2 ở E3 | Rerank tăng độ phủ hai biến thể kích cỡ trong top 5. |

Có 15/30 câu thiếu ít nhất một đích trong top 5 ở một hoặc nhiều cấu hình. Các diễn biến là đối chiếu theo nhãn ứng viên, chưa giải thích nguyên nhân từ trọng số bên trong mô hình. Các câu chưa đủ đích có hạng, top-1 và độ phủ ứng viên trong [CSV phân tích lỗi](results/metrics/error_cases.csv).

### E. Đối chiếu câu hỏi nghiên cứu

- **RQ1.** Trên nhóm câu đích cố định, Recall@5 tăng từ 0,5500 lên 0,6833 và MRR@10 tăng từ 0,3753 lên 0,4833. Phạm vi câu hỏi có nhiều tên SKU nên chưa thể suy rộng sang truy vấn mở.
- **RQ2.** Reranker cho kết quả hỗn hợp. Recall@5 đạt 0,7000 và MRR@10 còn 0,4706. Sai số chất lượng do nhãn ứng viên và chọn câu vẫn cần thẩm định.
- **RQ3.** p50 tăng từ 4,643 lên 113,468 rồi 5364,622 ms trên cấu hình CPU. Mức tăng chủ yếu nằm ở CrossEncoder theo thời gian riêng của từng giai đoạn.
- **RQ4.** Chưa đo đúng, faithfulness, từ chối khi thiếu nguồn hoặc độ trễ đầu cuối. Chroma local đang rỗng, chưa có inference LLM offline được kiểm chứng và chưa dùng API bên ngoài.

### F. Giới hạn và nguy cơ ảnh hưởng tính hợp lệ

Các câu QA được tạo có chủ đích từ danh mục. Nhiều câu có tên đầy đủ, không đại diện cho tỷ lệ thực tế của chính tả sai, truy vấn mơ hồ, câu có điều kiện hoặc phần lịch sử hội thoại. Tập nhỏ và SKU lặp lại giữa câu đơn và so sánh làm giảm tính độc lập. Các nhãn mới là gợi ý có nguồn. Các sai khác nhỏ về chất lượng cần thẩm định nhãn và xác nhận trên tập giữ lại trước khi kết luận.

Snapshot lịch sử khác với catalog Atlas đang dùng. Trường loại da, INCI và nơi sản xuất còn thiếu. Nhà sản xuất và hiệu quả lâm sàng nằm ngoài phạm vi xác minh. Hồ sơ người dùng, routing, lọc metadata, truy cập HTTP, cache và nhiều người dùng đồng thời chưa được đo. Latency không bao gồm model/index cold-start. Thời gian CPU và RAM phản ánh môi trường Docker này. Chưa đo GPU, thông lượng hoặc chi phí hạ tầng theo thời gian.

## VI. KẾT LUẬN

Benchmark thực thi được E1, E2 và E3 trên cùng snapshot, lưu 450 phép đo và 4.500 kết quả có hạng. Phân tích khám phá ghi nhận E2 cải thiện các chỉ số đích trên nhóm SKU cố định. Thêm CrossEncoder làm thay đổi thứ hạng theo cả hai chiều và mất thêm thời gian xử lý trên CPU. Trước khi dùng kết quả làm kết luận chính thức, hai tác giả cần thẩm định nhãn và xác định rõ có nghiên cứu danh mục lịch sử hay chạy lại trên bản xuất Atlas chỉ gồm trường catalog. Đánh giá chatbot đầu cuối cần một đợt đo riêng.

[Biểu đồ chất lượng](results/figures/01_retrieval_quality.pdf) · [Độ trễ](results/figures/02_latency_summary.pdf) · [Phân bố](results/figures/03_latency_ecdf.pdf) · [Đánh đổi](results/figures/04_quality_latency_tradeoff.pdf) · [Tái lập](README_REPRODUCE.md)
