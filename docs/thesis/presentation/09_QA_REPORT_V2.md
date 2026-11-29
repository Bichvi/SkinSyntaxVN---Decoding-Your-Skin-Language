# Báo cáo QA — SkinSyntaxVN Defense V2

## Phạm vi kiểm tra

- 24 slide: 15 slide chính và 9 phụ lục.
- Tỷ lệ 16:9, kích thước 1280 × 720.
- Kiểm tra trực quan từng slide sau render PPTX và từng trang sau export PDF.
- Kiểm tra package PPTX, kích thước slide, font, native chart và khả năng import lại bằng artifact runtime.

## Tiêu chí nội dung

- Không dùng nội dung Weav làm nguồn dữ liệu; chỉ học cấu trúc và chất lượng trình bày.
- Không có ghi chú audit, placeholder hoặc dòng “cần bổ sung” trên slide.
- Không tạo thêm số liệu; mọi KPI giữ đúng audit/benchmark hiện có.
- Không tuyên bố deploy, production-ready hoặc hoàn tất regression.
- Phân biệt chatbot legacy, Agent v2, LiveKit và AI Idol.
- Main deck có 13 phút 50 giây lời nói và 40 giây dự phòng chuyển cảnh/demo, trần mục tiêu 14 phút 30 giây.

## Tiêu chí thị giác

- Mỗi slide chính có một thông điệp.
- Ảnh giao diện thật xuất hiện ở các slide trải nghiệm chính.
- Kiến trúc và data flow đọc theo hướng rõ ràng, không có connector giao nhau.
- Use case và knowledge graph đã được vẽ lại để đọc được khi chiếu; sơ đồ UML chi tiết không nhúng vào slide.
- Không có chữ tràn, chồng lấn hoặc nằm ngoài khung an toàn.

## Kết quả cuối

- Finalizer: **pass**, 24/24 slide; package integrity không có finding; layout không có warning/finding.
- Font: 401 text script dùng Arial; font policy pass.
- Native chart: 1 chart ở slide 13; workbook snapshot được đóng gói; quantitative chart gate pass.
- Artifact re-import: pass, nhận đủ 24 slide.
- Kiểm tra trực quan PPTX: đã xem từng slide 1–24. Trình render nội bộ cắt đầu tiêu đề slide 19, nhưng đây là lỗi riêng của renderer; bản PDF xuất từ PowerPoint và bản Canva đều giữ đầy đủ tiêu đề.
- PDF: PowerPoint 2021 xuất 24 trang, 960 × 540 pt, PDF 1.7, không mã hóa. Đã render và xem từng trang 1–24; không thấy chữ tràn, chồng lấn, sai tỷ lệ hoặc sơ đồ chữ quá nhỏ.
- Canva: import thành công design `DAHb2l2MGVQ`, 24 trang, loại `presentation`, kích thước 1920 × 1080.
- SHA-256 PPTX final: `bd1e6dbe390a3de9a2fb02a5151e66f5715730aa30ba72f281920f310f33d301`.

## Kết luận QA

Bản V2 đạt tiêu chí bàn giao về cấu trúc, khả năng đọc, ranh giới bằng chứng và tính nhất quán giữa PPTX, PDF và Canva. Trước ngày bảo vệ, nhóm vẫn cần thay họ tên/MSSV và tên giảng viên hướng dẫn chính thức trên slide bìa nếu thông tin hiện tại mới là placeholder tổ chức.
