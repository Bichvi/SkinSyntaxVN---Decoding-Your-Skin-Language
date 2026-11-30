# Báo cáo QA — Defense V1

Ngày kiểm tra: 25/11/2026 (Asia/Bangkok)

## Kết quả bàn giao

- Canva chính thức: design `DAHb2vFqkaU`, 26 trang, 1920×1080; có link edit và view.
- 26 slide: 16 slide chính + 10 slide phụ lục.
- Tỷ lệ: 16:9, `13.3333 × 7.5 in`.
- File cuối: `output/SkinSyntaxVN_KhoaLuan_Defense_V1_FINAL_v3.pptx`.
- SHA-256: `77a0d24ffe7094a127452ce6d86be8707dfd83bd5ae930bdfbc4d44f8340fd77`.
- Kích thước: 4.451.891 byte.
- Font trong package: Arial; 457 text runs được kiểm tra theo policy.
- PDF: `output/pdf/SkinSyntaxVN_KhoaLuan_Defense_V1_FINAL_v3.pdf`, 26 trang, 960×540 pt, SHA-256 `728EF89FC3CFD2F145FDBF4D605A391A7FA185BFB9FFB144A0E7BC1164C6F1DE`.

## Kiểm tra tự động

| Hạng mục | Kết quả |
|---|---|
| Package integrity | Pass; 26 slide; 0 finding |
| Import lại bằng presentation runtime | Pass; đủ 26 slide |
| Native chart | Pass; chart ở slide 14, workbook snapshot được đóng gói |
| Layout geometry | 0 finding; 2 warning có chủ ý ở slide bìa do hai shape trang trí tràn mép |
| Font policy | Pass với Arial |
| Render lại file FINAL | Pass; tạo đủ 26 PNG và montage |

Biên nhận máy: `build/validation-v3.json`.

## Kiểm tra trực quan

- Đã xem montage của toàn bộ 26 slide và kiểm tra riêng slide 12, 14, 24; PDF render đủ 26 trang.
- Đã sửa lỗi dòng cảnh báo che bước 7 ở slide 12; bản `FINAL_v2` không còn overlap.
- Slide 14 hiển thị đúng Hit@5 `0 / 0,200 / 0,233` và hai nhóm AI Idol `27/15/58` và `50/32/18`; bản Canva đã được kiểm tra thumbnail sau import.
- Slide 24 dùng shape native cho cột phần trăm để tránh lỗi render các giá trị nhỏ.
- Ảnh giao diện đều là file thật trong repository; không dùng stock image giả làm sản phẩm.
- Màu chữ/nền bảo đảm tương phản ở các slide xanh đậm và nền ivory/trắng.

## Giới hạn chưa thể xác minh

- Canva API đã đọc được metadata và toàn bộ text 26 trang. Đã kiểm tra thumbnail các trang trọng yếu 1, 12, 14, 24, 26. Toàn bộ 26 trang được QA trực quan trên bản PPTX/PDF cùng nguồn trước khi import.
- `list-brand-kits` trả rỗng; chưa xác minh Premium Elements, animation hoặc transition.
- Video chưa được nhúng; chỉ có khung demo và danh sách clip thật đề xuất.
- Chưa mở file bằng ứng dụng PowerPoint desktop; native rendering chỉ được kiểm tra bằng presentation runtime.
- Đã xuất và render PDF bằng PowerPoint desktop/Poppler; video và animation không có trong PDF.
- Chưa thay thông tin cá nhân/trang bìa vì người dùng chưa cung cấp bản chốt.

## Checklist trước bảo vệ

- [ ] Cập nhật tên đề tài, hai sinh viên, MSSV và giảng viên hướng dẫn.
- [x] Tạo Canva Presentation mới qua connector chính thức.
- [ ] Mở link Canva và QA trực quan từng trang bằng tài khoản nhóm.
- [ ] Kiểm tra đủ 26 trang sau import.
- [ ] Chèn/cắt video, tổng demo ≤ 1:15.
- [ ] Áp dụng animation/transition theo bảng kế hoạch.
- [ ] Kiểm tra lại tiếng Việt sau đổi font, nếu có.
- [ ] Diễn tập đủ bài ≤ 15:00.
- [ ] Xuất PDF/PPTX offline và thử trên máy trình chiếu.
