# Chất lượng snapshot Atlas

Corpus chính thức có **2.853 SKU active**, trong đó **380 (13,32%)** có cờ `test_dataset` và `needs_verification`. Các nhóm mô tả cờ trong file xuất. SKU không có cờ vẫn có thể chứa dữ liệu chưa kiểm tra.

| Chỉ tiêu | Toàn bộ | Có cờ thử nghiệm | Không có cờ thử nghiệm |
|---|---:|---:|---:|
| Số SKU | 2.853 | 380 | 2.473 |
| Số nhóm danh mục theo tên lá | 41 | 20 | 21 |
| Thiếu INCI đầy đủ | 157 (5,50%) | 23 (6,05%) | 134 (5,42%) |
| Thiếu thành phần chính | 653 | 173 | 480 |
| Thiếu cả hai trường thành phần | 36 | 9 | 27 |
| Thiếu loại da | 517 | 232 (61,05%) | 285 (11,52%) |
| Thiếu dung tích | 58 | 6 | 52 |

Thiếu nghĩa là trường trống hoặc placeholder. Trong 157 SKU thiếu INCI đầy đủ, 121 SKU còn trường thành phần chính. Không suy ra vắng một chất từ INCI thiếu. Bản xuất có mã hãng, mã xuất xứ và mã nơi sản xuất, chưa có bảng đối chiếu tên được xác minh. Ba trường tên để trống trong index.

- **Phân bố.** Năm nhóm nhiều nhất là Mặt Nạ Giấy 549, Sữa Rửa Mặt 285, Chống Nắng Da Mặt 231, Kem / Gel / Dầu Dưỡng 215 và Bộ Chăm Sóc Da Mặt 211. 20 nhóm có cờ và 21 nhóm không cờ không giao nhau theo tên lá trong bản chuẩn hoá. Lọc nhóm có cờ làm đổi phạm vi danh mục. [Bảng chi tiết](category_distribution.csv)
- **Trùng nội dung.** 0 ID trùng, 0 nhóm tên trùng sau chuẩn hoá NFKC/casefold/whitespace và 0 tài liệu ghép trùng nguyên bản theo run. Có 459 nhóm mô tả trùng chứa 1.663 SKU, 468 nhóm INCI trùng chứa 1.717 SKU và 146 nhóm chứa 320 SKU khi quy đồng dung tích/khối lượng trong tên. Đây là chỉ báo nội dung dùng lại hoặc biến thể. Giữ SKU riêng khi câu yêu cầu một bản dung tích cụ thể.
- **Mức có mặt trong top 5.** Nhóm có cờ chiếm 4/250, 4/250 và 3/250 vị trí E1/E2/E3 ở lần đầu. Mỗi cấu hình có 2 câu nhận ít nhất một SKU có cờ trong top 5. Các bản ghi dù ít xuất hiện vẫn có thể đổi thống kê từ khóa, láng giềng không gian embedding và thời gian chạy. Số liệu này chưa đo hiệu ứng bỏ nhóm đó. [Bảng vị trí](ranking_exposure.csv)

## Phân tích độ nhạy đã thiết kế, chưa chạy

1. Tạo bản dẫn xuất 2.473 SKU loại đúng 380 ID theo cờ, ghi hash và tập ID loại. Dựng lại Chroma và index từ khóa. Lọc top 10 đã lưu không mô phỏng thay đổi IDF hoặc tập ứng viên.
2. Chạy E1/E2/E3 trên baseline và corpus dẫn xuất với cùng commit, image, model, seed, ngân sách, thiết bị và lịch so sánh ghép cặp. Dùng run ID mới và giữ baseline đã lưu. Muốn so độ trễ cần đo hai corpus trong cùng phiên. Giữ tham số cố định.
3. Chốt tập câu có bằng chứng ở cả hai corpus, báo số câu mất đáp án khi loại SKU. Chấm mù bổ sung tài liệu mới từ hai corpus trước khi so chất lượng. Dùng chênh lệch ghép cặp theo câu/cụm. Diễn giải cùng thay đổi danh mục, kích thước index và coverage nhãn.
