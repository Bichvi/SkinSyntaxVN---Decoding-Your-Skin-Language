# Đề xuất cập nhật RAGAS sau khi hoàn tất 3 seed

**Trạng thái:** đã hoàn tất phép chấm và kiểm chứng số liệu; chưa chỉnh Google Docs, PowerPoint hoặc lời thuyết trình. Bản này cập nhật đề xuất RAGAS trong mục 02 của `RA_SOAT_BAO_CAO_SLIDE_2026-12-18.md`.

**Báo cáo đích:** [Google Docs 5 chương](https://docs.google.com/document/d/1YkCTFH0heOTme8W1AR3G7JOASQIwm9XmfnoZoEKXiig/edit).

## 1. Phạm vi đã chạy

- Giữ nguyên 30 câu hỏi, context và 90 câu trả lời stage A: 30 câu × 3 cấu hình Semantic, Hybrid RRF và Hybrid rerank.
- Chỉ chấm lại **Faithfulness** qua 3 seed giám khảo `42`, `123`, `2026` bằng `gemini-3.5-flash-lite`, temperature 0.
- Hoàn tất **270/270 điểm hợp lệ**. Mỗi seed có 90/90; mỗi cấu hình trong mỗi seed có 30/30. Không còn NaN.
- Chạy tiếp từ cache trước đó, chỉ gọi API cho mẫu thiếu. Khi API trả 429, 503 hoặc JSON không hợp lệ, mẫu đó vẫn thiếu và được thử lại. Không sửa tay verdict, không gán điểm mặc định, không đổi model/prompt/script để hoàn tất.
- Cache trước đó thuộc lượt 12/12/2026; phần còn thiếu hoàn tất ngày 18/12/2026. Đầu ra seed hiện ghi ngày hoàn tất.
- Không sinh lại câu trả lời của chatbot. Do vậy, phép đo phản ánh dao động của **giám khảo trên câu trả lời cố định**, không đo dao động khi chatbot sinh lại câu trả lời và không làm tăng số câu hỏi độc lập từ 30 lên 270.
- Context Precision và Answer Relevancy vẫn dùng lượt chấm gốc đủ 30/30 mỗi cấu hình; hai metric này **chưa được chấm lại qua 3 seed**.

## 2. Bảng Faithfulness để thay Bảng 4.11

| Cấu hình | Seed 42 | Seed 123 | Seed 2026 | Trung bình ± độ lệch chuẩn | Độ đầy đủ |
|---|---:|---:|---:|---:|---|
| Semantic | 0,623 | 0,617 | 0,639 | **0,626 ± 0,011** | 30/30 mỗi seed |
| Hybrid RRF | 0,642 | 0,688 | 0,678 | **0,669 ± 0,024** | 30/30 mỗi seed |
| Hybrid rerank | 0,701 | 0,696 | 0,697 | **0,698 ± 0,002** | 30/30 mỗi seed |

Độ lệch chuẩn là **sample standard deviation của ba điểm trung bình theo seed**, mẫu số n−1. Nó không phải độ lệch chuẩn của 30 câu hỏi và không phải khoảng tin cậy 95%.

Giá trị đầy đủ trước làm tròn:

| Cấu hình | Trung bình | Độ lệch chuẩn |
|---|---:|---:|
| Semantic | 0.6261994965723036 | 0.011184554103580492 |
| Hybrid RRF | 0.6693138288726524 | 0.0242810970302626 |
| Hybrid rerank | 0.6979490426059054 | 0.0024558185214640297 |

**Chú thích bảng đề xuất:** “Điểm Faithfulness trung bình ± độ lệch chuẩn qua 3 seed giám khảo; mỗi seed chấm cùng 30 câu trả lời của mỗi cấu hình. Tổng số lượt chấm hợp lệ là 270/270.”

## 3. Các vị trí và nội dung cần cập nhật

| Vị trí | Hiện có | Đề xuất thay |
|---|---|---|
| 4.6.1, Bảng 4.5 Thiết lập thực nghiệm | Chưa mô tả rõ ba seed | Thêm: Faithfulness chấm cùng câu trả lời qua seed 42, 123, 2026; temperature 0; tổng 270 điểm. Hai metric LLM còn lại thuộc lượt chấm gốc. |
| 4.6.1, Bảng 4.11 Faithfulness | 0,648; 0,681; 0,704 và số mẫu 21/30, 19/30, 18/30 | Thay bằng bảng mean ± std ở mục 2; mỗi seed đều 30/30. |
| Nhận xét Bảng 4.11 | Dùng kết quả một lượt còn thiếu mẫu | Dùng đoạn thay thế bên dưới, phân biệt độ dao động của giám khảo và chất lượng chatbot. |
| Bảng 4.12 Answer Relevancy | 0,637; 0,553; 0,581, còn thiếu mẫu | **0,682; 0,595; 0,628**, mỗi cấu hình 30/30. Đây vẫn là lượt chấm gốc, không gắn nhãn 3 seed. |
| Bảng 4.13 Context Precision | 0,593; 0,592; 0,472, còn thiếu mẫu | **0,629; 0,604; 0,621**, mỗi cấu hình 30/30. Viết lại nhận xét: RRF thấp nhất, rerank không còn thấp nhất. |
| Nhận xét chung cuối 4.6.1 | “Chỉ 18 đến 21 trên 30 ca được LLM Judge chấm điểm” và Faithfulness 0,681/0,704 | Bỏ mô tả thiếu mẫu hiện hành; ghi đủ mẫu và phân biệt lượt gốc với 3 seed Faithfulness. Giữ giới hạn bộ 30 câu, silver labels và chưa chấm người. |
| Slide 9, bảng Hybrid vs vector | Faithfulness 0,648 → 0,681 | **0,626 ± 0,011 → 0,669 ± 0,024**; ghi chú mean ± std qua 3 seed. |
| Slide 13, hàng Faithfulness | 0,648; 0,681; 0,704 | **0,626 ± 0,011; 0,669 ± 0,024; 0,698 ± 0,002**. |
| Slide 16, hạn chế RAG | Faithfulness 0,681 | **Faithfulness RRF 0,669 ± 0,024** trên bộ 30 câu. |
| Slide nháp `Nhap_slide9_v1.pptx` | Cùng hàng Faithfulness cũ | Đồng bộ mean ± std nếu dùng slide này cho bản cuối. |
| Speaker notes và lời thuyết trình | Nhắc các số Faithfulness cũ | Đồng bộ số và nói rõ 3 lượt chấm trên cùng câu trả lời. |

Các điểm retrieval **không thay đổi**: Hit@5 = 0,667 / 0,700 / 0,733; MRR@10 = 0,541 / 0,641 / 0,555; Precision@5 = 0,353 / 0,400 / 0,447; độ trễ = 0,02 / 0,08 / 5,28 giây. Không lấy ba seed giám khảo để tính lại thời gian truy xuất.

## 4. Đoạn văn đề xuất chèn vào báo cáo

### Thiết lập

“Để khảo sát độ ổn định của giám khảo, nhóm giữ cố định bộ 30 câu hỏi, ngữ cảnh truy xuất và câu trả lời đã sinh từ ba cấu hình. Faithfulness được chấm bằng mô hình gemini-3.5-flash-lite ở nhiệt độ 0 với ba seed 42, 123 và 2026. Mỗi seed chấm 90 mẫu, tương ứng 30 câu hỏi nhân ba cấu hình. Sau khi chạy tiếp các mẫu thiếu và thử lại các phản hồi lỗi, cả 270 lượt chấm đều có điểm hợp lệ. Nhóm báo cáo trung bình và độ lệch chuẩn mẫu của ba điểm trung bình theo seed cho mỗi cấu hình. Phép đo này khảo sát dao động của giám khảo trên câu trả lời cố định; chưa đánh giá dao động của quá trình sinh câu trả lời.”

### Nhận xét Faithfulness

“Faithfulness trung bình qua ba seed lần lượt là 0,626 ± 0,011 với Semantic, 0,669 ± 0,024 với Hybrid RRF và 0,698 ± 0,002 với Hybrid rerank. Hybrid rerank có điểm trung bình cao nhất trong phép thử này; Hybrid RRF có độ dao động giữa các lượt chấm lớn hơn hai cấu hình còn lại. Tuy nhiên, chỉ ba seed trên bộ 30 câu hỏi chưa đủ để kết luận cấu hình nào luôn tốt hơn khi vận hành. Các số liệu phản ánh mức câu trả lời được ngữ cảnh truy xuất hỗ trợ theo đánh giá của mô hình giám khảo, chưa thay thế đánh giá của người hoặc chuyên gia.”

### Nhận xét chung, giới hạn

“Hai cấu hình hybrid có điểm retrieval cao hơn Semantic ở hầu hết độ đo trong bộ thử nghiệm. Hybrid rerank đạt Hit@5 và Precision@5 cao nhất, nhưng MRR@10 thấp hơn Hybrid RRF và độ trễ truy xuất trung bình tăng lên 5,28 giây. Hybrid RRF giữ mức cân bằng giữa điểm retrieval và độ trễ. Kết quả còn giới hạn bởi bộ 30 câu hỏi, silver labels tạo từ metadata và giám khảo LLM chưa được hiệu chỉnh bằng chấm người. Các mẫu còn thiếu trong lượt chấm trước đã được hoàn tất; riêng Faithfulness được đánh giá thêm qua ba seed giám khảo.”

## 5. Khoảng tin cậy retrieval có thể bổ sung

Đã tính percentile bootstrap với 10.000 lần lấy mẫu lại theo **câu hỏi**, bootstrap seed 42; so sánh hai cấu hình dùng cùng chỉ số câu hỏi ở mỗi lần lấy mẫu lại. File `seeds_summary.md` có đầy đủ CI và chênh lệch.

- Chênh lệch Hit@5 RRF − Semantic: **+0,033**, CI 95% **[−0,067; 0,167]**.
- Chênh lệch Precision@5 RRF − Semantic: **+0,047**, CI 95% **[−0,020; 0,120]**.
- Chênh lệch MRR@10 RRF − Semantic: **+0,100**, CI 95% **[−0,002; 0,214]**.
- Chênh lệch nDCG@10 RRF − Semantic: **+0,052**, CI 95% **[0,002; 0,104]**.

Nhiều CI chênh lệch còn chứa 0, nên không viết “mọi chỉ số đều cải thiện có ý nghĩa thống kê”. Việc xem nhiều độ đo chưa hiệu chỉnh so sánh nhiều lần; kết luận nên mang tính thăm dò. Cột `P(≤0)` trong bảng script là tỷ lệ các lần bootstrap có chênh lệch không dương, **không trình bày nó như một p-value kiểm định đã hiệu chỉnh**.

## 6. Hiện vật và xác minh

Thư mục kết quả: `ai-service-flask/report/ragas-benchmark/run-20261126-normalized/`.

- Mỗi `seed-42/`, `seed-123/`, `seed-2026/`: `stage_b.json`, `stage_b_cache.json`, `summary.md` đã hoàn tất.
- `seeds_summary.json`, `seeds_summary.md`: tổng hợp ba seed và bootstrap retrieval.
- Đã kiểm tra 90 khóa `(case_id, config)` trùng khớp stage A trong từng seed; tất cả 270 điểm hữu hạn, thuộc [0,1]; trung bình tính lại khớp aggregate; mỗi nhóm có n_valid = 30 và n_nan = 0.
- SHA-256 stage A giữ nguyên: `02b3cd3bf1ad24113da980662314691cda15c8cc029aba7fa87901078584040e`.
- SHA-256 stage B gốc giữ nguyên: `18423f279db2ce305fa79649023f72b7ca0090a8e0d67841f26b2f9a7b376af5`.
- Môi trường giữ nguyên: ragas 0.4.4; langchain-google-genai 4.5.0; langchain-core 1.8.1.
- Bộ test công cụ chấm và tổng hợp: **12 passed**. Chạy đúng hai file `tests/eval_scripts/test_eval_ragas_judge_args.py`, `test_eval_ragas_seeds.py`, không tải fixture cha và không gọi API/DB trong test.
- Không sửa script đánh giá, code ứng dụng, Google Docs hoặc slide trong lượt này; không commit/push. Các thay đổi script đã có trước lượt chạy được giữ nguyên.

## 7. Tự tìm hiểu seed và phân tích

Từ khóa theo thứ tự học:

1. `random seed là gì Python`, `random seed reproducibility`.
2. `multiple random seeds machine learning evaluation`.
3. `mean standard deviation repeated experiments`.
4. `LLM as a judge reliability seed variance`.
5. `paired bootstrap confidence interval NLP evaluation`.

Ví dụ đọc số của chính bài: “0,669 ± 0,024” nghĩa là điểm trung bình của ba lượt RRF là 0,669; độ lệch chuẩn giữa ba điểm trung bình là 0,024. Seed 42 không tốt hay đáng tin hơn seed 123 chỉ vì giá trị seed nhỏ hơn. Không chọn riêng seed có điểm cao nhất để kết luận.

Nguồn học:

- [Scikit-learn: Controlling randomness](https://scikit-learn.org/stable/common_pitfalls.html#controlling-randomness).
- [RAGAS: Faithfulness](https://docs.ragas.io/en/stable/concepts/metrics/available_metrics/faithfulness/).
- [Google: Seed và giới hạn tái lập](https://docs.cloud.google.com/gemini/platform/models/prompts/adjust-parameter-values).
- [SciPy: bootstrap và paired samples](https://docs.scipy.org/doc/scipy/reference/generated/scipy.stats.bootstrap.html).

Với API Gemini, cùng seed là nỗ lực tái lập, không phải bảo đảm đầu ra giống tuyệt đối. Ba seed này phù hợp để mô tả kiểm tra ban đầu về dao động của giám khảo; cần thêm đánh giá nếu muốn kết luận về độ ổn định rộng hơn.
