# Thiết kế thí nghiệm

- **RQ1.** BM25 kết hợp vector qua RRF thay đổi khả năng truy xuất tài liệu liên quan ra sao so với vector độc lập?
- **RQ2.** CrossEncoder thay đổi thứ hạng ra sao khi cố định tập ứng viên lai?
- **RQ3.** Phần tăng thêm về độ trễ và thời gian CPU khi bổ sung từng bước là bao nhiêu?
- **RQ4.** Truy xuất tốt hơn có giúp trợ lý trả lời đúng và có căn cứ hơn? Cần một LLM cục bộ đã kiểm chứng hoặc provider với ngân sách được tác giả cho phép và đáp án đã thẩm định.

| Mã | Xử lý ứng viên | Kết quả lưu |
|---|---|---:|
| E1 | Chroma HNSW L2, top 20 theo khoảng cách | 10 |
| E2 | Vector top 20 + BM25 top 20, hợp nhất RRF và giữ 20 | 10 |
| E3 | Nhóm 20 ứng viên E2, tái xếp hạng bằng CrossEncoder | 10 |

Mỗi SKU là một tài liệu. Cùng dữ liệu, embedding chuẩn hóa, index và câu hỏi tiếng Việt gốc. BM25 dùng nội dung và giá trị metadata như mã repo, với k1=1,5 và b=0,75. RRF trọng số vector 0,6, từ khóa 0,4 và hằng số 60. Hòa điểm RRF xếp theo ID. E3 dùng wrapper LangChain trong repo, gồm một lượt nén và một lượt chấm điểm lại cho 10 tài liệu giữ lại. Bộ phân tích kiểm tra ứng viên E2/E3 giống nhau cho từng cặp. RQ3 tính cả lượt infer thứ hai.

Văn bản 50 câu hỏi đóng băng trước khi chạy. Trong mỗi lần lặp, xáo thứ tự 150 cặp cấu hình–câu hỏi với seed 20261115. Ba lần lặp tuần tự, cùng một process và bản sao mô hình/index. Warm-up ba câu riêng cho mỗi cấu hình, loại khỏi số liệu. Tính lại embedding ở từng lượt. Cache nội bộ mô hình và hệ điều hành hoạt động bình thường. Phép đo không dùng cache câu trả lời, HTTP, viết lại truy vấn, lọc metadata hoặc người dùng chạy đồng thời.

- **Chất lượng.** Với 30 câu hỏi đóng theo SKU, Precision@5 bằng số tài liệu đích trong top 5 chia 5. Recall@5 chia cho tổng tài liệu đích. MRR@10 dùng nghịch đảo hạng tài liệu đích đầu tiên hoặc 0. nDCG@5 dùng gain `2^grade−1`, discount `log2(rank+1)`. Hit@5 ghi nhận có ít nhất một tài liệu đích. Lấy macro mean theo câu ở lần đầu và kiểm tra thứ hạng giữa các lần. Trong phân tích khám phá, tài liệu ngoài danh sách đích được coi là 0 dựa trên phạm vi câu hỏi. Chỉ dùng số liệu sau thẩm định để kết luận chính thức.
- **Hiệu năng.** Dùng `perf_counter` cho embedding, query Chroma, BM25, RRF, rerank và tổng trong tiến trình. Dùng `process_time` cho thời gian CPU cộng các luồng. Báo cáo mean, median, p95 nội suy tuyến tính, min, max theo ms. Thu RSS đỉnh cả tiến trình. Không đặt deadline từng truy vấn. Ghi lỗi và timeout exception nếu gặp. Chạy ngắt mạng, 0 lượt gọi API mô hình.
- **Sinh câu trả lời.** Khi đủ điều kiện, giữ cùng LLM, prompt, tham số sampling và ngân sách truy xuất. Hai người chấm ẩn cấu hình. Ghi độ đúng theo đáp án, tỷ lệ mệnh đề có nguồn, tỷ lệ câu trả lời có mệnh đề thiếu căn cứ, tỷ lệ từ chối phù hợp trên câu thiếu nguồn và wall time đầu cuối. Lưu tài liệu được đưa vào prompt. Giao thức hiện tại chỉ đánh giá retrieval.

E2−E1 đo tác động của **BM25 cùng RRF**. E3−E2 cô lập CrossEncoder. BM25 độc lập và vector + CrossEncoder chưa được đo. [Bài gốc về RRF tại SIGIR 2009](https://doi.org/10.1145/1571941.1572114)
