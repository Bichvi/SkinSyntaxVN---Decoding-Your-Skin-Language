# Gói kiểm toán và thẩm định SSRC-II'2026

Snapshot Atlas 2.853 SKU là corpus chính thức do hai tác giả xác nhận. Bản CSV 6.377 SKU chỉ thuộc lượt lịch sử.

- [Kiểm toán run và hạn chế](01_KIEM_TOAN.md)
- [Chất lượng dữ liệu và thiết kế độ nhạy](02_CHAT_LUONG_DATASET.md)
- [Kiểm tra công bằng và E3-once](03_CONG_BANG_VA_E3_ONCE.md)
- [Bảng kết quả theo trạng thái](04_TRANG_THAI_KET_QUA.md)
- [Phiếu Ngọc](../annotation/Phieu_Ngoc_Day_Du.xlsx) · [Phiếu Vi](../annotation/Phieu_Vi_Day_Du.xlsx)
- [Bảng bằng chứng Atlas 2.853 SKU](../annotation/Bang_chung_Atlas_2853.csv) · [Phân loại 50 câu](../annotation/PHAN_LOAI_50_CAU.csv)
- [Hướng dẫn chấm và tính lại chỉ số](../annotation/HUONG_DAN_CHAM_DAY_DU.md) · [Rủi ro còn lại trước khi chấm](HAN_CHE_TRUOC_KHI_CHAM.md)
- [LaTeX cập nhật](../results/SSRC_METHODS_RESULTS_AUDITED.tex)

Trong vòng chấm độc lập, mỗi tác giả dùng phiếu có tên mình và hướng dẫn chấm. Đọc các bảng thứ hạng, nhãn ứng viên và audit chi tiết sau khi nộp phiếu. Các công cụ trong `tools/` đọc kết quả benchmark đã lưu. `prepare_full_evidence.py`, `build_full_workbooks.mjs` và `add_evidence_links.py` tạo bộ phiếu từ thứ tự gốc, bằng chứng đầy đủ và liên kết nội bộ. `check_review_completion.py` và `human_review.py` nhận trực tiếp XLSX hoặc CSV bằng Python chuẩn.

Tệp LaTeX có thể chèn vào bản thảo UTF-8 ở vị trí Phương pháp và Kết quả. Mẫu Word chính thức dùng trang Letter, 2 cột, lề trái/phải 0,65 inch, lề trên/dưới 0,70 inch và khoảng cột 0,20 inch. Bản chèn đã kiểm tra trong IEEEtran với bề rộng cột của mẫu Word. Liên kết Overleaf do FIT.IUH công bố không trả mã nguồn trong phiên kiểm tra, nên chưa xác nhận preamble Overleaf. [Biểu mẫu FIT.IUH](https://ssrc.fit.iuh.edu.vn/conf/form)
