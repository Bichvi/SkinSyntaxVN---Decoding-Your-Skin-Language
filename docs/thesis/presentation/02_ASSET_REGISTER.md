# Danh mục tài nguyên

## Tài nguyên đã dùng trong slide

| Loại | Đường dẫn repository | Slide | Cách dùng |
|---|---|---:|---|
| Logo SkinSyntaxVN | `frontend/public/assets/images/logo.png` | 1 | Nhận diện dự án |
| Use case | `docs/thesis/diagrams/diagram use case.png` | 6 | Bằng chứng phân tích nghiệp vụ |
| Chatbot draft order | `report/chat-agent-e2e/02-draft-card.png` | 10, 13 | Luồng Agent v2 và demo dự phòng |
| Live host | `report/live-full-e2e/A-host-live.png` | 11 | Giao diện host thật |
| Live viewer | `report/live-full-e2e/D-viewer-live.png` | 11, 13 | Giao diện viewer thật |
| AI Idol approval | `report/syna-self-healing-e2e/desktop-04-approval-card.png` | 12 | Bước review/approval |
| Avatar Syna | `ai-idol-service/storage/avatars/syna.jpg` | 12 | Avatar thật trong hệ thống |
| Mascot | `frontend/public/assets/images/mascot.png` | 16 | Trang kết thúc |
| Recommendation screenshot | `report/upgrade-e2e/u09-mobile-375.png` | 13 | Demo dự phòng |

Ba sơ đồ nguồn có thể chỉnh sửa nằm trong `docs/thesis/presentation/diagrams/`: `system-architecture.drawio`, `chat-order-sequence.drawio`, `ai-idol-pipeline.drawio`. Trong PPTX, các sơ đồ trình chiếu được dựng bằng shape/text native để tiếp tục chỉnh sửa sau khi import.

## Video đã chèn

Chưa có video được nhúng vào PPTX hoặc Canva. Slide 13 của PPTX dùng ảnh thật làm phương án dự phòng; Canva dùng khung media có nhãn. Connector hỗ trợ upload asset nhưng chưa có thao tác an toàn để tự quyết định cắt/chèn từng clip vào đúng frame mà không cần duyệt trực quan.

## Video thật đề xuất để chèn thủ công

| Ưu tiên | Đường dẫn | Kích thước | Khuyến nghị |
|---:|---|---:|---|
| 1 | `report/ai-idol-syna-v6/syna-thuyet-trinh-v6.mp4` | 4,04 MB | Chèn vào khung AI Idol; cắt còn 15–20 giây |
| 2 | `Claude outputs/video_syna/Syna_gioi_thieu_chatbot.mp4` | 10,71 MB | Chỉ dùng nếu nội dung khớp demo và không chứa dữ liệu nhạy cảm |
| 3 | `report/ai-idol-syna-native/syna-vichy-995.mp4` | 4,52 MB | Clip dự phòng để minh họa avatar render |
| 4 | `report/ai-idol-mascot/syna-2d-demo.mp4` | 2,21 MB | Clip ngắn cho phương án mascot 2D |
| 5 | `output/ai-idol-recovery-20261118/syna-smoke.mp4` | 0,09 MB | Chỉ dùng như smoke evidence, không dùng làm clip chính |

Không có clip LiveKit/Recommendation/Chatbot hoàn chỉnh được nhúng sẵn. Nếu quay bổ sung, mỗi clip nên 15–20 giây, che dữ liệu cá nhân, không chạy giao dịch thật và không phát sinh chi phí.

## Tài nguyên Canva Pro

Canva đã kết nối nhưng `list-brand-kits` trả về danh sách rỗng; chưa có Brand Kit để áp dụng tự động. Design generation đã dùng bố cục/icon/infographic Canva theo brief, nhưng API không trả metadata đủ để xác nhận từng element có phải Premium hay không. Chỉ nên bổ sung line icon đồng nhất, browser/device frame và hiệu ứng nhẹ; không thay ảnh giao diện thật bằng mockup minh họa.
