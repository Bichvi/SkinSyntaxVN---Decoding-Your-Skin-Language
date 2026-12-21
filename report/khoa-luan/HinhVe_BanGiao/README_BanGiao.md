# Bàn giao hình vẽ báo cáo khóa luận SkinSyntaxVN

Thư mục này chứa toàn bộ 311 hình trong file báo cáo `report/khoa-luan/KLTN_BaoCao_8Chuong_V9.docx`, chia theo loại hình. Mỗi hình được đặt tên theo đúng số hình trong báo cáo, nên muốn sửa Hình 3.25 chỉ cần tìm file bắt đầu bằng `Hinh_3.25_`.

## Cách tìm một hình

1. Mở file `DanhMucHinh.csv` bằng Excel. Mỗi dòng là một hình, gồm số hình, tên hình trong báo cáo, thư mục chứa hình, tên file ảnh, file sửa được và cách sửa.
2. Hoặc tìm thẳng theo tên file: mọi file đều có dạng `Hinh_<số hình>_<tên hình không dấu>`, ví dụ `Hinh_4.12_So_do_tuan_tu_UC12.1_Cap_nhat_thong_tin_ca_nhan.svg`.

## Các thư mục

| Thư mục | Nội dung | Định dạng |
|---|---|---|
| `01_SoDo_UseCase` | Sơ đồ use case tổng quát (Hình 3.7) và 4 sơ đồ phân rã (Hình 3.8 đến 3.11) | PNG, SVG, DRAWIO |
| `02_SoDo_Activity_QuyTrinh` | Sơ đồ activity của quy trình: mua hàng có tư vấn (1.2), các quy trình ở chương 3, quét nhãn (5.4), CI/CD | PNG, SVG |
| `03_SoDo_Activity_UseCase` | 82 sơ đồ activity (chương 3): 27 use case thường và 55 use case con của các use case "Quản lý", mỗi use case con một sơ đồ riêng | PNG, SVG |
| `04_SoDo_Sequence` | 82 sơ đồ sequence của use case và use case con (chương 4) | PNG, SVG, DRAWIO |
| `05_ThietKe_GiaoDien` | 82 bản thiết kế giao diện (chương 4) | PNG, SVG |
| `06_SoDo_LyThuyet_KienTruc` | Sơ đồ chức năng (1.1), sơ đồ lý thuyết (2.1 đến 2.4), kiến trúc và triển khai | PNG, SVG, DRAWIO |
| `07_AnhChupManHinh` | Ảnh chụp màn hình website, Neo4j, MongoDB Atlas | PNG |
| `08_BieuDo_KhaoSat` | Biểu đồ khảo sát Google Form (Hình 3.1 đến 3.5 và Phụ lục A) | PNG |
| `09_BieuDo_ThucNghiem` | Biểu đồ kết quả thực nghiệm (Hình 7.1 đến 7.3) | PNG |
| `10_SoDo_Domain_CSDL` | Sơ đồ domain và sơ đồ CSDL: 1 tổng thể và 11 phân rã mỗi loại (Hình 4.86 đến 4.109). File `SoDo_Domain_DayDu.drawio` và `SoDo_CSDL_DayDu.drawio` gom đủ các trang | PNG, SVG, DRAWIO |
| `98_KhongDungTrongV9` | Hình của bản cũ không còn dùng trong V9 | PNG, SVG |
| `99_MaNguon_VeHinh` | Script Python đã dùng để vẽ các sơ đồ | PY |

## Cách sửa từng loại file

**File `.drawio`.** Mở bằng draw.io: bản web tại https://app.diagrams.net hoặc bản cài đặt Desktop. Sửa xong chọn File, Export as, PNG, đặt tỉ lệ 200% để ảnh nét.

**File `.svg`.** Chữ trong mọi file SVG là chữ thật, gõ sửa trực tiếp được. Có ba cách mở:

- Xem nhanh: nhấp đúp, file sẽ mở bằng Chrome hoặc Edge (chỉ xem, không sửa).
- Sửa bằng Inkscape (miễn phí, tải tại https://inkscape.org): File, Open, chọn file SVG. Nhấp đúp vào chữ để sửa, nhấp một lần vào ô để đổi màu, kéo để đổi vị trí. Nếu các phần bị gom thành nhóm, chọn Object, Ungroup (Ctrl+Shift+G) để tách ra. Sửa xong chọn File, Export (Ctrl+Shift+E), chọn PNG, đặt DPI 200 rồi bấm Export.
- Sửa bằng draw.io (https://app.diagrams.net): kéo thả file SVG vào trang vẽ. Cách này hợp để sửa chữ hoặc màu nhỏ; muốn sửa nhiều thì dùng Inkscape vì draw.io nhập SVG thành một khối ảnh.

**Chỉ có `.png`.** Ảnh chụp màn hình thì chụp lại từ hệ thống. Biểu đồ khảo sát thì chụp lại từ trang Câu trả lời của Google Form. Các sơ đồ ở thư mục 06 có ghi chú "Chỉ có PNG" trong `DanhMucHinh.csv`: sửa chữ trong script tương ứng ở `99_MaNguon_VeHinh/pil` rồi chạy lại, hoặc vẽ lại trên draw.io theo ảnh gốc.

## Thay hình đã sửa vào báo cáo Word

1. Trong Word, nhấp chuột phải vào hình cần thay, chọn **Change Picture** (Thay đổi ảnh), chọn **From a File** (Từ tệp) rồi chọn file PNG mới. Cách này giữ nguyên vị trí, kích thước và chú thích của hình.
2. Không cần sửa chú thích hay số hình, trừ khi đổi tên hình. Nếu đổi tên, sửa luôn dòng chú thích bên dưới hình rồi nhấn chuột phải vào Danh mục hình ở đầu báo cáo, chọn **Update Field**, **Update entire table** để cập nhật.

## Quy ước màu và kiểu vẽ

- Các sơ đồ dùng nền ô trắng, viền xám đậm `#333333`, chữ đen, phông Arial.
- Sơ đồ activity theo ký hiệu UML: có 2 làn (tác nhân và Hệ thống), đúng 1 trạng thái bắt đầu và 1 trạng thái kết thúc. Hình thoi để trống, mọi nhánh ra ghi điều kiện trong ngoặc vuông `[ ]`. Chỗ nhiều luồng hội tụ đi qua merge node (hình thoi rỗng). Ô hành động ghi rõ chủ ngữ ("Khách hàng chọn…", "Hệ thống hiển thị…").
- Sơ đồ activity dài được tách thành nhiều ảnh `_phan1`, `_phan2`…; các phần nối với nhau bằng connector tròn ghi chữ cái (A, B…). Trạng thái bắt đầu nằm ở phần đầu, trạng thái kết thúc nằm ở phần cuối.

## Vẽ lại hàng loạt bằng script (khi đặc tả thay đổi)

Các script nằm trong `99_MaNguon_VeHinh` và cần Python 3 với thư viện `matplotlib`, `pillow`, `python-docx`.

- `gen_activity.py`: sinh 45 sơ đồ activity từ file JSON đặc tả use case (`specs_act.json`).
- `gen_activity_con.py`: sinh sơ đồ activity riêng cho từng use case con (UC12.1, UC12.2...).
- `gen_quytrinh.py`: sinh 7 sơ đồ activity quy trình (Hình 1.2, 3.12 đến 3.15, 5.4, 6.10).
- `kiemtra_activity.py`: kiểm tra tự động số trạng thái bắt đầu, kết thúc, điều kiện nhánh, merge node và nhãn bị chồng.
- `svg2png.py`: chuyển SVG sang PNG bằng Chrome.
- `figs.py`, `figs2.py`, `fig_vlm.py`, `fig_cicd.py`: vẽ các sơ đồ quy trình và kiến trúc; dùng chung bộ vẽ `diagram.py`.
- `usecase/*.py`: sinh sơ đồ use case dạng `.drawio` và `.svg`.
- `pil/*.py`: các sơ đồ vẽ bằng thư viện Pillow (mô hình đa agent, MVC, luồng RAG...).
