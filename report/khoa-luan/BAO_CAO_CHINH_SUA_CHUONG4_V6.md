# Bàn giao Chương 4 — V6

Ngày 02/12/2026. Đầu vào là KLTN_BaoCao_8Chuong_REVISED_V5.docx, theo xác nhận của người dùng và biên bản góp ý ngày 01/12/2026. Bản V5 giữ nguyên, đã kiểm tra SHA-256.

## Nội dung đã chỉnh

| Phần | Kết quả |
|---|---|
| 4.1 | Rà 82 sơ đồ cũ, sửa 22 sơ đồ tiêu biểu từ nguồn draw.io. Bảng ánh xạ bao phủ 45 nhóm UC và các UC con còn trong V5; không khôi phục UC41. Sửa thành phần, dữ liệu và nhánh theo code. |
| 4.2 | Làm rõ PHP MVC/BFF, Flask/Python, worker và AI Idol; phân biệt dữ liệu nghiệp vụ, graph/vector/cache, nguồn tri thức biên soạn, cấu hình local/production và provider tùy chọn. |
| 4.3 | Gom từ điển theo miền dữ liệu; bổ sung giỏ tài khoản, hậu mãi và ledger/khóa giao dịch. Tách catalog_products_v1 khỏi products. Không khẳng định index/validator production hoặc FEFO toàn tuyến khi chưa có bằng chứng. |
| 4.4 | Thay wireframe generic bằng 14 ảnh thật. UC13 dùng ảnh routine người dùng cung cấp. Chụp lại tìm kiếm và đầy đủ vùng cuộn đăng ký trên localhost:8080; không giữ nút/hộp thoại xóa không có trên UI. |

## Hình giữ, bỏ và thay

- Đã quyết định từng hình trong **169 caption cũ**: [bảng giữ/bỏ/thay](./_SPEC_AUDIT/09_Chuong4_V6_20261201/DanhMucHinh_DoiChieu_V5_V6.csv).
- Giữ nguồn SVG cũ **4.87, 4.89** → **4.25, 4.26**, có chú thích giới hạn phạm vi. Sửa nhãn SVG cũ **4.85, 4.86** → **4.23, 4.24**.
- Bỏ ảnh Atlas 4.88 không chứng minh schema/số lượng hiện hành; gộp sơ đồ trùng và bỏ wireframe sai. Tái sử dụng 7 ảnh thật trong bộ bàn giao.
- [Nguồn và danh mục hình V6](./HinhVe_BanGiao/V6_Chuong4) gồm draw.io/SVG/PNG và bản sao đủ 14 ảnh giao diện. Bộ gốc giữ nguyên.

## Kiểm tra Word và PDF

| Mục | Kết quả |
|---|---|
| Chương 4 trước | Trang **340–527: 188 trang**. |
| Chương 4 sau | Trang **331–388: 58 trang**, **40 hình, 14 bảng**. Chương 5 bắt đầu trang 389; toàn V6 569 trang. |
| Đánh số | 54 SEQ; ba mục lục/danh mục tự động. Cả 54 số trang hình/bảng khớp PDF, không thiếu đích liên kết hoặc lỗi field. |
| Bảo toàn | Nội dung Chương 1–3, 5–8 giữ nguyên, ngoại trừ tham chiếu hình triển khai ở Chương 2 đổi 4.86 → 4.24. 118 ảnh ngoài Chương 4 giữ nguyên bytes/thứ tự; giữ lề, header/footer, trường số trang. Chỉ chỉnh ngắt trang tại ranh giới Chương 5. |
| Render | Xuất toàn báo cáo bằng Word rồi tách PDF Chương 4. Rà đủ 58 trang, viền/lặp tiêu đề bảng, ảnh/chú thích và trang kết thúc. Kiểm tra cuối không phát hiện tràn trang, caption tách ảnh hoặc field lỗi. |

## Điểm còn giới hạn

- **UC29.3/UC40.3:** có handler nhưng chưa có nút Xóa trên màn hình được kiểm tra; đã bỏ hình/luồng UI giả định.
- **UC29.4:** form gửi đến route thiếu; fixture trả HTTP 404 “Không tìm thấy sản phẩm.”. V6 ghi lỗi, không mô tả cập nhật thành công.
- **UC33.2:** xác minh vòng gửi từng deal/thành công một phần bằng code; chưa chạy lại batch trên live trong lượt này vì fixture không có phiên.
- **UC44/dịch vụ ngoài:** chưa xác minh lại toàn tuyến render/avatar, LiveKit/egress, thư và thanh toán thật. Chưa kiểm kê đầy đủ index/validator production hoặc hiện trạng VPS.
- Chính sách hậu mãi bổ sung còn nhãn development_proposal, cần đơn vị vận hành xác nhận trước áp dụng chính thức. Các nhận định cũ ở chương khác được giữ theo phạm vi, không dùng làm bằng chứng thay cho code.

Không sửa source nghiệp vụ, reset database, commit, push hoặc deploy trong nhiệm vụ Chương 4.

[Đối chiếu chi tiết](./_SPEC_AUDIT/09_Chuong4_V6_20261201/DOI_CHIEU_CHI_TIET.md) · [Bằng chứng và bản render](./_SPEC_AUDIT/09_Chuong4_V6_20261201).
