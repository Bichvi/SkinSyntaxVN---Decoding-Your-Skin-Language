# Phân tích tham khảo cho Defense V2

## Phạm vi

Tài liệu tham khảo được dùng để học chất lượng trình bày, không dùng làm nguồn nội dung. Defense V2 không sao chép màu xanh dương, logo, câu chữ, hình minh họa hay nhận diện của Weav.

Hai đầu vào được đối chiếu:

- `C:/Users/ACER/Downloads/weav-presentation-en.pdf`: tham khảo về nhịp kể chuyện, tỷ lệ hình/chữ, sơ đồ và cách đưa số liệu lên slide.
- `SkinSyntaxVN_KhoaLuan_Defense_V1_FINAL_v3.pdf`: bản hiện trạng để xác định nội dung cần giữ, điểm nghẽn thị giác và phần cần rút gọn.

## Bài học áp dụng

| Nguyên tắc | Quan sát từ tài liệu tham khảo | Quyết định cho SkinSyntaxVN V2 |
|---|---|---|
| Mạch kể chuyện | Đi từ vấn đề đến kết luận, demo và kiểm thử nằm trong mạch chính | 15 slide chính: vấn đề → mục tiêu → hành trình → bằng chứng giao diện → kiến trúc → dữ liệu → AI → live/media → demo → đo lường → giới hạn → kết luận |
| Một thông điệp/slide | Tiêu đề nêu kết luận, phần thân chỉ hỗ trợ kết luận đó | Tiêu đề V2 dùng câu khẳng định; bỏ cấu trúc giống báo cáo audit |
| Bằng chứng trực quan | Giao diện thật thay cho mô tả dài | Dùng ảnh E2E thật cho recommendation, SYNA, live commerce và Syna Studio |
| Kiến trúc | Phân tầng và luồng được đọc theo một hướng | Kiến trúc bốn lớp; catalog flow theo trái→phải; serving layer dùng một bus, không có đường chéo giao nhau |
| Thuật toán | Giải thích bằng chuỗi bước | Recommendation được trình bày theo bốn bước từ ngữ cảnh đến giải thích |
| Kết quả | KPI và biểu đồ lớn, có ngữ cảnh | Chỉ dùng số liệu đã có bằng chứng; tách các tập đo, không gộp thành “độ chính xác chung” |
| Liên kết lời nói | Slide hỗ trợ lời thuyết trình thay vì chứa toàn bộ lời | Có kịch bản riêng, timing và điểm chuyển người nói |
| Tối giản | Khoảng trắng lớn, ít chữ | Forest Green + Sage + Ivory + Gold; typography lớn; phụ lục giữ chi tiết kỹ thuật |

## Các vấn đề của V1 đã xử lý

- Rút từ 16 slide chính xuống 15 slide chính, giữ 9 phụ lục cho phần hỏi đáp.
- Loại các bố cục mang cảm giác “audit dashboard” và các cụm card lặp lại không tạo nhịp kể chuyện.
- Sửa các vùng chồng chữ và nhãn bị ngắt dòng khó đọc.
- Vẽ lại luồng catalog, use case và knowledge graph theo cấu trúc trình chiếu, tránh sơ đồ chữ nhỏ.
- Đưa ảnh giao diện thực tế vào các slide trọng tâm.
- Giữ nguyên ranh giới bằng chứng: chưa deploy, chưa hoàn tất regression toàn hệ thống và không suy diễn benchmark thành production SLA.

## Bản sắc thị giác

- Forest Green: nền hoặc điểm neo kiến trúc.
- Sage: lớp dữ liệu dẫn xuất, trạng thái hỗ trợ và nền phụ.
- Ivory: nền chính, tạo cảm giác mỹ phẩm cao cấp.
- Gold: bước xác nhận, kiểm duyệt và điểm nhấn.
- Syna: xuất hiện ở kết luận và các ảnh giao diện thật, không dùng như trang trí trên mọi slide.
