# Bàn giao: hoàn thiện mục 4.6.2 Đánh giá mức độ hài lòng của người dùng

Tài liệu này dành cho người (hoặc AI) tiếp tục viết mục 4.6.2 trong báo cáo khóa luận SkinSyntaxVN sau khi thu đủ câu trả lời khảo sát. Đọc hết trước khi làm.

## 1. Bối cảnh

- Báo cáo: Google Doc "KLTN_BaoCao_VuBichVi_LamNguyenMyNgoc_5Chuong1".
- Mục 4.6.1 (đánh giá hệ thống RAG) đã xong, dùng bảng số liệu, Hình và Bảng đã đánh số tới Bảng 4.21.
- Mục 4.6.2 hiện chỉ có khung, có một đoạn đánh dấu tạm (highlight) chờ điền số liệu thật. Việc cần làm: điền số liệu, chèn 5 hình, viết nhận xét, xóa đoạn đánh dấu tạm.
- Khảo sát là khảo sát THẬT, chỉ dành cho vai trò khách hàng. Tuyệt đối không bịa số liệu, không dùng file mô phỏng cho báo cáo.

Form: https://docs.google.com/forms/d/1MGWeZLU_4iI7KMXbssyzL0_eX2dDMXhgUrdDG_XQiwk/edit

## 2. Cấu trúc bảng hỏi (mã dùng khi phân tích)

- A1 nhóm đối tượng, A2 độ tuổi, A3 loại da, A4 tần suất mua mỹ phẩm online.
- B1 đến B15: lưới mức độ đồng ý, thang 1 (Rất không đồng ý) đến 5 (Rất đồng ý), có cột "Chưa trải nghiệm".
  + B1 Search, B2 Bộ lọc, B3 Form khảo sát da, B4 Gợi ý theo hồ sơ da, B5 Lý do gợi ý, B6 Chatbot câu trả lời hữu ích, B7 Chatbot tự tra cứu, B8 Cảnh báo xung đột thành phần, B9 Đọc thành phần từ ảnh, B10 Video nhân vật ảo Syna, B11 Livestream, B12 Đăng ký và OTP, B13 Đặt hàng.
  + B14 Giúp chọn mỹ phẩm dễ hơn, B15 Sẵn sàng tiếp tục sử dụng (giá trị tổng thể).
- C1 đến C3: lưới mức độ hài lòng, thang 1 đến 5, có "Chưa trải nghiệm". C1 Giao diện tổng thể, C2 Tốc độ phản hồi chatbot, C3 Hài lòng tổng thể.
- D1 đến D3: câu hỏi mở (chức năng hỗ trợ nhiều nhất kèm tình huống, khó khăn, mong muốn cải thiện).

Chi tiết nguyên văn câu hỏi: `cau_hoi_khao_sat.md` cùng thư mục.

## 3. Chạy script

Thư mục: `report/khoa-luan/HinhVe_BanGiao/99_MaNguon_VeHinh/survey/`

1. Trong Google Form, tab Câu trả lời, ba chấm, "Tải câu trả lời xuống (.csv)". Giải nén, đặt file vào thư mục trên, đổi tên `du_lieu_that.csv`.
2. Xóa các dòng trả lời thử (nếu có) trước khi chạy.
3. Chạy:

```powershell
python ve_bieu_do_khao_sat.py --csv du_lieu_that.csv --out out_that
```

Script tự nhận cột theo mã trong tiêu đề, không cần đổi tên cột. Yêu cầu: pandas, numpy, matplotlib, seaborn.

Đầu ra trong `out_that/`:

| File | Nội dung | Dạng |
|---|---|---|
| fig1_co_cau_doi_tuong.png | Cơ cấu nhóm đối tượng (A1) | pie |
| fig2_diem_dong_y_trung_binh.png | Điểm đồng ý trung bình B1 đến B15, sai số CI 95%, ghi n | barh |
| fig3_phan_bo_muc_dong_y.png | Phân bố mức đồng ý B1 đến B13, tính trên người đã trải nghiệm | stacked barh |
| fig4_hai_long_tong_the.png | Mức hài lòng tổng thể (C3) | donut |
| fig5_so_sanh_nhom.png | So sánh C1 đến C3, B14, B15 theo nhóm đối tượng | barplot |
| thong_ke.csv | n, số "Chưa trải nghiệm", mean, std, ci95, tỷ lệ mức 4 đến 5 từng tiêu chí | bảng |
| tra_loi_mo_D1..D3.txt | Câu trả lời mở | văn bản |

Kiểm tra: hình thật KHÔNG được có dòng watermark "DỮ LIỆU MÔ PHỎNG". Nếu có, nghĩa là đang chạy nhầm file mô phỏng.

Quy tắc tính (đã cài trong script, phải giữ khi viết):
- "Chưa trải nghiệm" bị loại, không quy thành 3 điểm. Mỗi tiêu chí có n riêng.
- Tỷ lệ tích cực = tỷ lệ chọn mức 4 hoặc 5 trên n của tiêu chí đó.
- Nếu một tiêu chí có n quá nhỏ (dưới khoảng 10) thì ghi rõ n và nói kết quả chỉ mang tính tham khảo.

## 4. Chèn hình vào Doc

- Đánh số tiếp theo trong chương 4: dự kiến Hình 4.24 đến Hình 4.28 (kiểm tra số hình cuối cùng hiện có trong chương 4 trước khi đánh số).
- Mỗi hình: ảnh căn giữa, chú thích bên dưới dạng chữ tĩnh, ví dụ "Hình 4.24 Cơ cấu nhóm đối tượng tham gia khảo sát". Chú thích là chữ gõ tay, không dùng caption tự động; thêm hình thì tự đánh số lại các hình phía sau nếu có.
- Sau mỗi hình là một đoạn nhận xét.
- Thứ tự đề xuất:
  + Hình 4.24 Cơ cấu nhóm đối tượng tham gia khảo sát (fig1)
  + Hình 4.25 Điểm đồng ý trung bình theo từng nhận định (fig2)
  + Hình 4.26 Phân bố mức độ đồng ý theo chức năng (fig3)
  + Hình 4.27 Mức độ hài lòng tổng thể về SkinSyntaxVN (fig4)
  + Hình 4.28 So sánh mức độ hài lòng theo nhóm đối tượng (fig5)
- Có thể thêm một bảng "Bảng 4.22 Tổng hợp kết quả khảo sát theo tiêu chí" lấy từ thong_ke.csv (cột: Mã, Tiêu chí, n, Điểm TB, Độ lệch chuẩn, Tỷ lệ mức 4 đến 5). Bảng: header nền xám, căn giữa theo chiều dọc, chú thích đặt phía trên bảng (giống các bảng ở 4.6.1).
- Danh mục hình, danh mục bảng và mục lục để cập nhật sau cùng.

## 5. Nội dung mục 4.6.2

Đoạn mở đầu (văn xuôi, 1 đoạn) nêu đủ:
- Mục tiêu: đánh giá trải nghiệm, mức độ hài lòng và lợi ích sử dụng hệ thống từ góc nhìn khách hàng.
- Đối tượng và số lượng: N người (số thật), gồm các nhóm theo A1.
- Thời gian thu thập (ngày bắt đầu đến ngày kết thúc).
- Phương pháp: người tham gia dùng thử khoảng 15 phút theo kịch bản (đăng ký OTP, khảo sát da, xem gợi ý, search và bộ lọc, chatbot, cảnh báo xung đột trong giỏ hàng, đặt hàng COD, video và livestream), sau đó trả lời bảng hỏi Google Forms gồm thang Likert 5 mức và câu hỏi mở.
- Công cụ phân tích: Python với pandas, matplotlib, seaborn.

Sau đó lần lượt hình, nhận xét. Cuối mục là đoạn tổng kết ngắn kèm hạn chế.

## 6. Cách viết nhận xét sau mỗi hình

Mỗi nhận xét 3 đến 5 câu, theo khung:
1. Con số chính (đọc từ thong_ke.csv, không ước lượng bằng mắt).
2. Điểm nổi bật: tiêu chí cao nhất, thấp nhất, khoảng cách.
3. Diễn giải gắn với chức năng của hệ thống (vì sao cao, vì sao thấp).
4. Hàm ý cải thiện nếu có, lấy ý từ câu trả lời mở D1 đến D3.

Ví dụ khung (thay số thật, KHÔNG giữ số mẫu):
"Nhận định về cảnh báo xung đột thành phần đạt điểm trung bình cao nhất (x,xx/5; n = xx), với xx% người trả lời chọn mức đồng ý hoặc rất đồng ý. Kết quả cho thấy cơ chế kiểm tra thành phần trong giỏ hàng mang lại giá trị rõ ràng khi người dùng kết hợp nhiều sản phẩm. Ngược lại, tốc độ phản hồi của chatbot có điểm thấp nhất (x,xx/5), phù hợp với một số góp ý ở câu hỏi mở về độ trễ khi truy vấn RAG. Đây là điểm cần tối ưu, ví dụ bằng streaming response hoặc cache kết quả retrieval."

Lưu ý khi diễn giải:
- Đây là cảm nhận của người dùng. Không kết luận hệ thống "chính xác về chuyên môn", "tiết kiệm thời gian", "tăng doanh thu".
- Kết luận chỉ áp dụng cho nhóm người tham gia khảo sát.
- Phân biệt thang đồng ý (B) và thang hài lòng (C) khi viết.
- Có thể đối chiếu nhẹ với 4.6.1 (ví dụ chatbot có faithfulness tốt nhưng người dùng góp ý về tốc độ) nếu số liệu ủng hộ.
- Trích câu trả lời mở: tóm ý, có thể trích nguyên văn ngắn trong ngoặc kép, không nêu tên người.

Đoạn hạn chế cuối mục cần nêu: cỡ mẫu nhỏ và chọn mẫu thuận tiện (bạn bè, đồng nghiệp), thời gian dùng thử ngắn, một số chức năng có n thấp do người dùng chưa trải nghiệm, kết quả phản ánh cảm nhận chủ quan.

## 7. Quy ước văn phong (bắt buộc)

- Viết tiếng Việt, chuẩn, gọn, ưu tiên văn xuôi; người làm BA, DA, frontend, backend đọc đều hiểu.
- Dùng thuật ngữ chuyên ngành bằng tiếng Anh khi đó là cách gọi chuẩn: database, frontend, backend, search, filter, chatbot, RAG, retrieval, streaming, cache, popup, form, checkout, OTP, Likert, dashboard. Không Việt hóa gượng (không viết "lưu trữ và truy xuất" thay cho database).
- Không dùng dấu chấm tròn (•) và không dùng gạch dài (—). Liệt kê dùng "-" và "+".
- Đoạn văn thụt đầu dòng 1 cm, đồng bộ với các mục khác của báo cáo.
- Số thập phân dùng dấu phẩy theo kiểu Việt Nam (4,25), ghi kèm n.
- Heading tối đa 3 cấp số (4.6.2 là cấp cuối, không tạo 4.6.2.1).
- Không thêm phần ngoài phạm vi 4.6.2; không sửa các mục khác.

## 8. Checklist hoàn thành

- [ ] Đã xóa câu trả lời thử, N là số thật.
- [ ] Chạy script ra 5 hình, không có watermark mô phỏng.
- [ ] Đoạn mở đầu có N, cơ cấu, thời gian, phương pháp, công cụ.
- [ ] Chèn Hình 4.24 đến 4.28, chú thích đúng số, mỗi hình có nhận xét.
- [ ] (Tùy chọn) Bảng 4.22 tổng hợp.
- [ ] Số liệu trong văn bản khớp thong_ke.csv.
- [ ] Có đoạn tổng kết và hạn chế.
- [ ] Đã xóa đoạn đánh dấu tạm (highlight) trong 4.6.2.
- [ ] Ghi chú cho nhóm: cập nhật danh mục hình, danh mục bảng (thêm Bảng 4.10 đến 4.22, sửa tên Bảng 4.9), refresh mục lục; xóa đoạn trống thừa sau các bảng ở 4.6.1.
