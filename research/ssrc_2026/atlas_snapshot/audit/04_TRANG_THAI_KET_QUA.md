# Trạng thái kết quả Atlas

| Phân tích | Đơn vị | Trạng thái |
|---|---|---|
| E1/E2/E3 và độ trễ | 50 câu × 3 lần/cấu hình | Đã chạy, 450 lượt, 0 lỗi, kiểm toán từ raw |
| Chất lượng với nhãn đề xuất | 26 câu, 30 nhãn ứng viên, vòng đầu | Tái tính khớp, khám phá, chờ thẩm định |
| Nhãn người, κ, chất lượng và CI | 728 cặp mù trên 50 câu; tập tính điểm tùy thẩm định | Hai phiếu trống. Chờ chấm và phân xử |
| E3 một lượt | Một truy vấn tổng hợp | Đã xác minh cơ chế. Chưa đo trên tập nghiên cứu |
| Loại 380 SKU có cờ | Corpus dẫn xuất 2.473 SKU | Đã thiết kế, chưa chạy |
| Trả lời chatbot hoặc HTTP đầu cuối | Ngoài benchmark hiện tại | Chưa chạy |

**Độ trễ đã kiểm toán (ms).** 150 lượt/cấu hình, percentile nội suy tuyến tính.

| Cấu hình | Mean | p50 | p95 | Min | Max |
|---|---:|---:|---:|---:|---:|
| E1 | 5,850 | 5,041 | 11,911 | 2,363 | 30,963 |
| E2 | 55,620 | 50,421 | 86,739 | 24,797 | 197,823 |
| E3 | 5.201,149 | 4.935,983 | 6.892,424 | 3.842,284 | 10.771,677 |

**Chất lượng khám phá theo 26 câu có nhãn ứng viên.** Macro theo câu, không có CI ở giai đoạn này.

| Cấu hình | P@5 | R@5 | MRR@10 | nDCG@5 | Hit@5 |
|---|---:|---:|---:|---:|---:|
| E1 | 0,1308 | 0,5962 | 0,4322 | 0,4511 | 0,6154 |
| E2 | 0,1692 | 0,7692 | 0,5615 | 0,6009 | 0,7692 |
| E3 | 0,2000 | 0,8654 | 0,5526 | 0,6344 | 0,8846 |

E3 so với E2 có Δ Recall@5 là 0,0962 và Δ MRR@10 là −0,0090 trên nhãn ứng viên. Chất lượng sau thẩm định sẽ có bảng riêng với phạm vi nhãn, n câu và số cụm cho mỗi chỉ số. [Hướng dẫn](../annotation/HUONG_DAN_CHAM.md)
