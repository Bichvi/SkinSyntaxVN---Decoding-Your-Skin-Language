# Kịch bản thuyết trình Defense V2 — tối đa 15 phút

Tổng lời nói theo timing: **13 phút 50 giây**; cộng khoảng 40 giây chuyển người nói và dự phòng demo, trần mục tiêu là **14 phút 30 giây**. Thành viên A trình bày slide 1–7 và kết luận; Thành viên B trình bày slide 8–14. Phần phụ lục 16–24 chỉ dùng khi Hội đồng hỏi.

## Thành viên A — Bối cảnh, giải pháp và kiến trúc (6 phút 10 giây)

### Slide 1 — Mở đầu (0:25)

“Kính thưa Hội đồng, nhóm em xin trình bày SkinSyntaxVN, nền tảng thương mại điện tử mỹ phẩm tích hợp AI để hỗ trợ tư vấn và bán hàng. Trong phần trình bày, nhóm tập trung vào hành trình người dùng, kiến trúc kiểm soát giao dịch và bằng chứng kiểm thử hiện có.”

### Slide 2 — Vấn đề (0:45)

“Một quyết định mua mỹ phẩm đòi hỏi ba lớp thông tin: hiểu làn da, hiểu sản phẩm và hoàn tất giao dịch đúng giá, tồn kho, voucher. Khoảng trống không nằm ở thiếu sản phẩm, mà ở việc nối tư vấn với hành động mua mà vẫn giữ quyền xác nhận cho người dùng.”

### Slide 3 — Mục tiêu (0:45)

“Hệ thống theo đuổi ba mục tiêu: hỗ trợ khám phá theo nhu cầu và hồ sơ da; dùng SYNA để giải thích và gọi công cụ; mở rộng tương tác bằng live commerce và AI Idol. Nhóm cũng ghi rõ ranh giới hiện tại: hệ thống chưa deploy và regression toàn hệ thống chưa hoàn tất.”

### Slide 4 — Hành trình (0:45)

“Hành trình bắt đầu từ hồ sơ da, đi qua khám phá và tư vấn, sau đó mới đến giao dịch. Live và AI Idol là lớp tương tác bổ sung. Điểm quan trọng là AI không thay backend nghiệp vụ và không tự quyết định giao dịch.”

### Slide 5 — Bằng chứng giao diện (0:50)

“Ba ảnh này cho thấy một hành trình liền mạch: hệ thống đưa gợi ý, SYNA giải thích hoặc chuẩn bị thao tác, và người dùng hoàn tất giỏ hàng. Đây là ảnh E2E của dự án, không phải mockup dựng riêng cho slide.”

### Slide 6 — Kiến trúc (1:20)

“Kiến trúc chia bốn lớp. Web và mobile là lớp trải nghiệm. Laravel/PHP giữ xác thực, giá, tồn kho, voucher và đơn hàng. Lớp AI gồm recommendation, agent, vision và media orchestration. MongoDB là dữ liệu nghiệp vụ; Redis hỗ trợ sự kiện; Neo4j và ChromaDB là chỉ mục dẫn xuất. Ranh giới này giúp AI hỗ trợ quyết định nhưng không trực tiếp thay đổi giao dịch.”

### Slide 7 — Luồng dữ liệu (1:20)

“Catalog trong MongoDB là nguồn chuẩn. Khi dữ liệu thay đổi, sự kiện đi qua Redis đến catalog worker để chuẩn hóa và đồng bộ graph cùng vector index. Search, gợi ý, SYNA và Vision đọc từ serving layer. Nếu chỉ mục cần tái tạo, nguồn nghiệp vụ vẫn còn nguyên trong MongoDB.”

**Chuyển người nói:** “Sau kiến trúc và dữ liệu, thành viên B sẽ trình bày cách các năng lực AI và tương tác vận hành trên nền tảng đó.”

## Thành viên B — AI, demo, kiểm thử và giới hạn (7 phút 15 giây)

### Slide 8 — Recommendation (0:55)

“Recommendation nhận ngữ cảnh từ truy vấn, hồ sơ da hoặc giỏ hàng; tạo ứng viên từ graph, semantic và popularity; xếp hạng bằng rule, BM25, vector và RRF; sau đó áp dụng ràng buộc an toàn và tạo lý do gợi ý. Các bề mặt dùng pipeline khác nhau, không phải một mô hình duy nhất.”

### Slide 9 — SYNA và đơn nháp (0:55)

“SYNA phân loại ý định, truy xuất hoặc gọi tool theo scope, rồi chỉ chuẩn bị đơn nháp. Người dùng xác nhận OTP và PHP mới tạo đơn thật. Agent v2 và chatbot legacy có phạm vi tool khác nhau; slide không gộp hai luồng này.”

### Slide 10 — Live Commerce (0:45)

“Live commerce kết hợp media realtime qua LiveKit với chat, reaction, ghim sản phẩm, voucher và thêm giỏ. Recording và replay phục vụ vận hành. Luồng này khác AI Idol: đây là phiên tương tác trực tiếp, không phải video dựng sẵn.”

### Slide 11 — AI Idol (0:45)

“Syna Studio đi từ brief đến script, review, rồi mới TTS và render. Manual campaign luôn chờ duyệt; auto publish mặc định tắt. Đây là human-in-the-loop để nội dung tạo sinh không tự phát hành ngoài kiểm soát.”

### Slide 12 — Demo 90 giây (1:30)

“Demo gồm ba đoạn. 40 giây đầu tìm sản phẩm theo nhu cầu, xem lý do và để SYNA chuẩn bị thao tác. 25 giây tiếp theo mở phiên live, quan sát sản phẩm ghim, chat và thêm giỏ. 25 giây cuối tạo brief trong Syna Studio, xem script và bước duyệt trước khi render. Nếu môi trường live gặp sự cố, dùng đúng ba ảnh E2E trên slide làm phương án dự phòng.”

### Slide 13 — Kết quả đo (1:10)

“Recommendation benchmark 30 truy vấn cho Hit@5 lần lượt 0; 0,200; 0,233 ở ba cấu hình. Rerank đạt kết quả tốt hơn trong tập đo nhưng có độ trễ 8,55 giây mỗi query. RAGAS chỉ có judge score cho 43 trên 90 trường hợp. AI Idol đo 100 prompt và Vision M7 đạt 44 trên 50. Vì các tập đo khác nhau, nhóm không gộp chúng thành một chỉ số chính xác chung.”

### Slide 14 — Đóng góp, giới hạn, tiếp theo (1:15)

“Đóng góp kỹ thuật là kết nối commerce, recommendation, agent, live và media trong một kiến trúc có ranh giới. Giới hạn hiện tại gồm chưa deploy, regression nghiệp vụ chưa hoàn tất, rerank chậm và benchmark còn thiếu judge score. Bước tiếp theo là đóng băng release candidate, chạy test sandbox, hiệu chỉnh retrieval và đo tải.”

**Chuyển người nói:** “Thành viên A xin kết luận.”

## Thành viên A — Kết luận (0:25)

### Slide 15 — Kết luận

“SkinSyntaxVN đưa gợi ý, tư vấn và tương tác bán hàng vào một hành trình có kiểm soát. Giá trị cốt lõi nằm ở việc tách dữ liệu nghiệp vụ, lớp AI và bước xác nhận giao dịch. Nhóm xin cảm ơn Hội đồng và sẵn sàng trả lời câu hỏi.”

## Quy tắc khi hỏi đáp

- Không khẳng định hệ thống đã production-ready hoặc đã deploy.
- Không gọi benchmark hiện tại là độ chính xác tổng thể hay production SLA.
- Khi hỏi sâu, mở đúng phụ lục tương ứng; không trình bày toàn bộ phụ lục theo tuần tự.
- Không phân công đóng góp cá nhân nếu chưa có dữ liệu xác nhận từ nhóm.
