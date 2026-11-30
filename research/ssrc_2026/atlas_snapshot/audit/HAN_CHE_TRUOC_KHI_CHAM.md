# Rủi ro còn lại trước khi chấm

**Corpus chính** là 2.853 SKU từ snapshot MongoDB Atlas. Quy trình chấm chỉ dùng snapshot, pool và raw atlas-20261115. Kết quả CSV lịch sử 6.377 SKU nằm ngoài phân tích này. Chưa có phiếu đã điền hoặc qrels đã xác nhận.

| Rủi ro | Cách kiểm soát và cách báo cáo |
|---|---|
| Khả năng suy ra nhãn qua vị trí hoặc thành phần nguồn | Hai phiếu giữ đúng thứ tự riêng đã ban hành, không hiện cấu hình, hạng, score hoặc nhãn ứng viên. Hai người chấm riêng; đo đồng thuận trước thảo luận. Tên, SKU và nội dung catalog vẫn cần hiển thị vì là bằng chứng cho quyết định. |
| Thiếu dữ liệu và biến thể gần giống | 157 SKU thiếu INCI đầy đủ. Có trường hợp lặp mô tả/INCI hoặc INCI gộp nhiều phiên bản trong cùng SKU. Kiểm tra tiêu đề đoạn để gắn bằng chứng đúng đối tượng. Khi thiếu trường hoặc đoạn ghép không phân giải được, ghi lý do và để trống. |
| Độ sâu pool | Hợp top 10 bảo đảm hai tác giả thấy đủ tài liệu đã trả về của ba cấu hình. Recall/nDCG theo pool vẫn phụ thuộc tập này. SKU ngoài pool chưa được chấm có thể liên quan. Chỉ gọi scope đầy đủ khi đã rà phạm vi, ghi phương pháp và bổ sung nhãn ngoài pool nếu cần. |
| Câu không có dương tính | Công cụ tách câu no-positive theo phạm vi đã chấm. Câu vắng nhãn dương trong pool vẫn có thể có tài liệu phù hợp ngoài pool. Q046–Q050 thuộc bài đo nhận biết thiếu thông tin, chưa được thử sinh câu trả lời. |
| Nhiều tài liệu | Điểm liên quan từng sản phẩm chưa chỉ ra hai tài liệu có bao phủ hai vế khác nhau hay lặp cùng vế. Đề xuất gán nhãn theo vế và đánh giá độ bao phủ cùng ràng buộc giữa SKU. |
| Tính đại diện | Nhiều câu được biên soạn quanh sản phẩm biết trước và có SKU lặp. 50 câu không đại diện mặc định cho truy vấn người dùng; ba vòng kỹ thuật không tăng cỡ mẫu độc lập. Nếu dùng CI, ghi số cụm, số câu và giả định bootstrap. |
| Mốc thời gian và trạng thái dùng thử | Snapshot chứa 380 SKU có cờ thử nghiệm. Tồn kho vào lúc xuất file không dùng để xác nhận tồn hiện tại. Phép loại cờ chưa chạy và cần giữ kết quả baseline chính thức. |
| Phạm vi nguồn | Tab bằng chứng giữ toàn bộ nội dung chữ của trường được chọn sau bỏ HTML và chuẩn hoá khoảng trắng. Các trường tham khảo ngoài văn bản index cần được ghi rõ trong notes. Kết luận không dựa trên website đang cập nhật hay thông tin suy ra từ tên hoặc mã. |

Hai tác giả cần thống nhất quy tắc trên ví dụ giả định, lưu hai bản độc lập, xử lý mục thiếu dữ liệu và công bố số câu bị loại kèm lý do. Khi đọc kết quả cuối, tách bảng theo `pool` và `complete`. Không báo điểm xếp hạng chính thức trước khi đủ hai điểm độc lập và phân xử cho từng câu dùng trong metric.
