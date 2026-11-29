# Kế hoạch transition và animation trong Canva

Các hiệu ứng dưới đây **chưa được thiết lập**. Connector tạo được design nhưng không cung cấp trạng thái animation/transition trong kết quả generation. Áp dụng thủ công trên Canva sau khi mở link chỉnh sửa.

| Slide | Transition | Đối tượng | Animation | Thứ tự / thời lượng |
|---:|---|---|---|---|
| 1 | Dissolve | Tiêu đề, logo, khối nhận diện | Fade | Cùng lúc, 0,4 s |
| 2 | Dissolve | Ba vấn đề | Rise/Fade | Lần lượt trái → phải, 0,25 s/khối |
| 3 | Match & Move nếu ổn định | Mục tiêu, phạm vi | Fade | Mục tiêu trước, ba phạm vi sau |
| 4 | Match & Move | Hai cột before/after | Wipe nhẹ | Cột cũ rồi cột hiện tại |
| 5 | Dissolve | Năm phân hệ | Fade | Xuất hiện lần lượt, 0,2 s/khối |
| 6 | Dissolve | Use case và bốn tác nhân | Fade | Sơ đồ trước, tác nhân sau |
| 7 | Match & Move | Các lớp kiến trúc | Fade/Wipe | Client → BFF → services → data |
| 8 | Dissolve | Bốn lớp dữ liệu | Fade | MongoDB → Neo4j → ChromaDB → Redis |
| 9 | Match & Move | Sáu khối recommendation | Fade | Theo hàng, không quá 1,2 s tổng |
| 10 | Match & Move | Pipeline Agent v2 | Wipe | Intent → retrieval/tool → guardrail → draft |
| 11 | Dissolve | Ảnh host/viewer, checklist | Fade | Ảnh trước, checklist sau |
| 12 | Match & Move | Bảy bước AI Idol | Fade | Từng bước 0,18 s; nhấn mạnh Review |
| 13 | Dissolve | Bốn khung demo | Fade | Từng khung khi giới thiệu; video phát bằng click |
| 14 | Dissolve | Biểu đồ và badge | Rise | Cột biểu đồ theo nhóm; badge sau |
| 15 | Dissolve | Ba cột | Fade | Đóng góp → hạn chế → hướng phát triển |
| 16 | Dissolve | Kết luận, mascot | Fade | Cùng lúc, 0,4 s |
| 17–26 | None hoặc Dissolve | Nội dung phụ lục | Không bắt buộc | Ưu tiên phản hồi nhanh khi Q&A |

Quy tắc: không dùng spin, bounce, neon hoặc animation lặp. Tắt âm thanh transition. Kiểm tra chế độ “Reduce motion” và tránh dùng Match & Move nếu nó làm sai vị trí sơ đồ sau khi import.
