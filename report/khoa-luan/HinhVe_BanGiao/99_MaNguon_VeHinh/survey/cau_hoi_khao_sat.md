# Khảo sát trải nghiệm, mức độ hài lòng và lợi ích sử dụng SkinSyntaxVN

Form: https://docs.google.com/forms/d/1MGWeZLU_4iI7KMXbssyzL0_eX2dDMXhgUrdDG_XQiwk/edit

Đối tượng: người dùng thử với vai trò khách hàng. Không khảo sát vai trò nhân viên hoặc quản trị.

## Hướng dẫn dùng thử (phần mô tả đầu form)

Dùng thử website khoảng 15 phút:
- Tạo tài khoản mới (xác thực bằng OTP gửi qua email).
- Làm form khảo sát da, sau đó xem các sản phẩm được gợi ý và lý do gợi ý.
- Dùng search và bộ lọc để tìm một sản phẩm.
- Hỏi chatbot Syna một câu; có thể thử chụp ảnh nhãn sản phẩm để đọc thành phần.
- Thêm vào giỏ hàng một sản phẩm chứa retinol và một sản phẩm chứa AHA/BHA để xem cảnh báo xung đột thành phần.
- Đặt thử một đơn COD.
- Xem video giới thiệu sản phẩm của nhân vật ảo Syna và livestream (nếu đang có).

Chức năng chưa dùng thử thì chọn "Chưa trải nghiệm".

## Phần A: Thông tin người trả lời (bắt buộc)

| Mã | Cột trong script | Câu hỏi | Lựa chọn |
|---|---|---|---|
| A1 | nhom | Nhóm đối tượng của bạn? | Sinh viên, Nhân viên văn phòng, Khác |
| A2 | tuoi | Độ tuổi của bạn? | 18-22, 23-30, Trên 30 |
| A3 | loai_da | Loại da của bạn? | Da dầu, Da khô, Da hỗn hợp, Da nhạy cảm, Da thường, Chưa xác định |
| A4 | tan_suat | Tần suất bạn mua mỹ phẩm online? | Hằng tháng, Vài tháng một lần, Hiếm khi |

## Phần B: Mức độ đồng ý (lưới trắc nghiệm, bắt buộc mỗi hàng)

Cột: 1 - Rất không đồng ý, 2 - Không đồng ý, 3 - Trung lập, 4 - Đồng ý, 5 - Rất đồng ý, Chưa trải nghiệm.

| Mã | Nhận định |
|---|---|
| B1 | Search giúp tôi tìm được sản phẩm mong muốn dễ dàng |
| B2 | Bộ lọc giúp tôi thu hẹp danh sách sản phẩm theo nhu cầu |
| B3 | Form khảo sát da giúp tôi cung cấp nhu cầu chăm sóc da để hệ thống gợi ý |
| B4 | Sản phẩm được gợi ý phù hợp với hồ sơ da và nhu cầu của tôi |
| B5 | Điểm phù hợp và lý do gợi ý giúp tôi có thêm cơ sở khi chọn sản phẩm |
| B6 | Câu trả lời của chatbot Syna hữu ích với câu hỏi về sản phẩm và chăm sóc da |
| B7 | Tôi tự tra cứu được thông tin qua chatbot mà không phải chờ nhân viên tư vấn |
| B8 | Cảnh báo trong giỏ hàng giúp tôi nhận biết thành phần cần lưu ý khi kết hợp sản phẩm |
| B9 | Đọc thành phần từ ảnh giúp tôi tra cứu thông tin trên nhãn thuận tiện hơn |
| B10 | Video giới thiệu của nhân vật ảo Syna giúp tôi dễ tiếp cận thông tin sản phẩm |
| B11 | Tương tác trong livestream giúp tôi tìm hiểu thêm về sản phẩm |
| B12 | Đăng ký và xác thực email bằng OTP diễn ra thuận tiện |
| B13 | Quy trình đặt hàng giúp tôi hoàn tất việc mua sắm thuận tiện |
| B14 | SkinSyntaxVN giúp tôi lựa chọn mỹ phẩm dễ dàng hơn |
| B15 | Tôi sẵn sàng tiếp tục sử dụng SkinSyntaxVN khi có nhu cầu mua mỹ phẩm |

## Phần C: Mức độ hài lòng (lưới trắc nghiệm, bắt buộc mỗi hàng)

Cột: 1 - Rất không hài lòng đến 5 - Rất hài lòng, Chưa trải nghiệm.

| Mã | Nội dung |
|---|---|
| C1 | Giao diện tổng thể của website |
| C2 | Tốc độ phản hồi của chatbot Syna |
| C3 | Mức hài lòng tổng thể về SkinSyntaxVN |

## Phần D: Câu hỏi mở (không bắt buộc)

- D1. Chức năng nào hỗ trợ bạn nhiều nhất? Hãy mô tả một tình huống cụ thể khi sử dụng.
- D2. Bạn gặp khó khăn hoặc thấy chức năng nào chưa đáp ứng nhu cầu?
- D3. Bạn mong muốn cải thiện điều gì để hệ thống hữu ích hơn?

## Xử lý dữ liệu

1. Trong form, mở tab Câu trả lời, bấm ba chấm, chọn Tải câu trả lời xuống (.csv).
2. Chạy thẳng trên file đó, không cần đổi tên cột (script tự nhận mã A1 đến D3 từ tiêu đề cột):

```
python ve_bieu_do_khao_sat.py --csv du_lieu_that.csv --out out_that
```

Quy tắc tính:
- "Chưa trải nghiệm" không quy đổi thành điểm 3, bị loại khỏi phép tính của tiêu chí đó.
- Mỗi tiêu chí ghi rõ n (số người thật sự đánh giá) và số người chọn "Chưa trải nghiệm" trong `thong_ke.csv`.
- Báo cáo trình bày: số người tham gia, n từng chức năng, điểm trung bình, tỷ lệ chọn mức 4 đến 5, góp ý nổi bật từ D1 đến D3.
- Kết luận giới hạn ở nhóm người đã tham gia khảo sát; đây là cảm nhận người dùng, không chứng minh độ chính xác chuyên môn, tiết kiệm thời gian hay tăng doanh thu.

Đầu ra:
- fig1_co_cau_doi_tuong.png: tròn, cơ cấu nhóm đối tượng (A1).
- fig2_diem_dong_y_trung_binh.png: barh, điểm đồng ý trung bình B1 đến B15 kèm khoảng tin cậy 95%.
- fig3_phan_bo_muc_dong_y.png: stacked bar, phân bố mức đồng ý B1 đến B13.
- fig4_hai_long_tong_the.png: donut, mức hài lòng tổng thể (C3).
- fig5_so_sanh_nhom.png: barplot, so sánh C1 đến C3, B14, B15 theo nhóm đối tượng.
- thong_ke.csv và tra_loi_mo_D1.txt đến tra_loi_mo_D3.txt.

`mau_du_lieu_mo_phong.csv` và `out_mo_phong/` là dữ liệu mô phỏng có watermark, chỉ để kiểm tra script, không dùng cho báo cáo.
