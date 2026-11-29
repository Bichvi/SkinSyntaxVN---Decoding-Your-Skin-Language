# Bàn giao hình vẽ báo cáo khóa luận SkinSyntaxVN

Thư mục này chứa toàn bộ 293 hình trong file báo cáo `report/khoa-luan/KLTN_BaoCao_8Chuong.docx`, chia theo loại hình. Mỗi hình được đặt tên theo đúng số hình trong báo cáo, nên muốn sửa Hình 3.25 chỉ cần tìm file bắt đầu bằng `Hinh_3.25_`.

## Cách tìm một hình

1. Mở file `DanhMucHinh.csv` bằng Excel. Mỗi dòng là một hình, gồm số hình, tên hình trong báo cáo, thư mục chứa hình, tên file ảnh, file sửa được và cách sửa.
2. Hoặc tìm thẳng theo tên file: mọi file đều có dạng `Hinh_<số hình>_<tên hình không dấu>`, ví dụ `Hinh_4.12_So_do_tuan_tu_UC12.1_Cap_nhat_thong_tin_ca_nhan.svg`.

## Các thư mục

| Thư mục | Nội dung | Định dạng |
|---|---|---|
| `01_SoDo_UseCase` | Sơ đồ use case tổng quát (Hình 3.1) và 4 sơ đồ phân rã (Hình 3.2 đến 3.5) | PNG, SVG, DRAWIO |
| `02_SoDo_Activity_QuyTrinh` | Sơ đồ activity của quy trình: mua hàng có tư vấn (1.7), quét nhãn (2.3), bốn quy trình ở mục 3.4 (3.6 đến 3.9), CI/CD (6.10) | PNG, SVG |
| `03_SoDo_Activity_UseCase` | 46 sơ đồ activity của từng use case (Hình 3.10 đến 3.55) | PNG, SVG |
| `04_SoDo_TuanTu` | 84 sơ đồ tuần tự của use case và use case con (chương 4), kèm 2 file draw.io tổng hợp | PNG, SVG, DRAWIO |
| `05_ThietKe_GiaoDien` | 84 bản thiết kế giao diện (chương 4) | PNG, SVG |
| `06_SoDo_LyThuyet_KienTruc` | Sơ đồ lý thuyết và kiến trúc: phân loại gợi ý, RAG, đồ thị tri thức, chatbot, đa agent, MVC, BFF, kiến trúc tổng thể, triển khai, lược đồ dữ liệu | PNG, một phần có SVG |
| `07_AnhChupManHinh` | Ảnh chụp màn hình website, Neo4j, MongoDB Atlas | PNG |
| `08_BieuDo_KhaoSat` | Biểu đồ kết quả khảo sát Google Form (chương 1 và Phụ lục A) | PNG |
| `09_BieuDo_ThucNghiem` | Biểu đồ kết quả thực nghiệm (Hình 7.1 đến 7.3) | PNG |
| `99_MaNguon_VeHinh` | Script Python đã dùng để vẽ các sơ đồ, dùng khi muốn vẽ lại hàng loạt | PY |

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

- Các sơ đồ dùng nền ô xanh biển `#7ACFF4`, viền `#2C5F7C`, chữ đen, phông Arial.
- Sơ đồ activity có 2 làn: bên trái là tác nhân, bên phải là Hệ thống. Hình thoi là điểm rẽ nhánh, ô bên cạnh ghi "Nếu …: báo …", mũi tên quay về chỉ bước mà luồng tiếp tục.
- Sơ đồ use case dùng nền xanh `#7FCCEF`.

## Vẽ lại hàng loạt bằng script (khi đặc tả thay đổi)

Các script nằm trong `99_MaNguon_VeHinh` và cần Python 3 với thư viện `matplotlib`, `pillow`, `python-docx`.

- `gen_activity.py`: sinh 46 sơ đồ activity từ file JSON đặc tả use case.
- `figs.py`, `figs2.py`, `fig_vlm.py`, `fig_cicd.py`: vẽ các sơ đồ quy trình và kiến trúc; dùng chung bộ vẽ `diagram.py`.
- `usecase/*.py`: sinh sơ đồ use case dạng `.drawio` và `.svg`.
- `pil/*.py`: các sơ đồ vẽ bằng thư viện Pillow (mô hình đa agent, MVC, luồng RAG...).
