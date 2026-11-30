# Chấm mức liên quan trên snapshot Atlas

> Tệp lưu của đợt phiếu trích đoạn. Vòng chấm chính thức dùng hai phiếu có hậu tố **Day_Du** và [hướng dẫn cập nhật](HUONG_DAN_CHAM_DAY_DU.md).

Mỗi tác giả có một workbook XLSX gồm **728 cặp câu–SKU**, thuộc cùng 50 câu. Hai phiếu chứa cùng cặp và trích đoạn, với thứ tự SKU được xáo độc lập trong từng câu. Pool là hợp top 10 của ba cấu hình ở lần chạy đầu; toàn bộ top 10 giữ nguyên qua các lần lặp. Tên cấu hình, thứ hạng, điểm máy và nhãn ứng viên không nằm trong phiếu.

## 1. Chấm độc lập

1. Ngọc mở `Phieu_Ngoc.xlsx`, Vi mở `Phieu_Vi.xlsx`. Chỉ sử dụng phiếu của mình trong vòng độc lập. Thống nhất cách áp dụng tiêu chí trước khi chấm, dùng ví dụ giả định ngoài bộ 50 câu. Giữ bản gốc và lưu bản đã chấm riêng.
2. Đọc câu hỏi, tên sản phẩm, SKU, các thuộc tính và trích đoạn. Khi cần, mở `../catalog.csv` bằng UTF-8 và lọc `ma_san_pham` theo ô **sku**. Nếu chấm trên hai máy, dùng cùng bản sao catalog đã đóng băng. Chỉ lấy bằng chứng từ bản này. `—` nghĩa là đoạn/cột trống trong phiếu. Dấu `…` đánh dấu giới hạn trích đoạn; tìm trong trường đầy đủ trước khi quyết định rằng nội dung vắng mặt.
3. Nhập vào **grade** của sheet **Chấm**.

   | Điểm | Tiêu chí |
   |---|---|
   | 0 | Tài liệu không có bằng chứng cho yêu cầu, sai định danh hoặc trái điều kiện bắt buộc. Biến thể sai dung tích của câu đòi SKU cụ thể nhận 0, dù mô tả giống nhau. |
   | 1 | Có tài liệu hỗ trợ trực tiếp một phần bắt buộc. Ví dụ trả lời được một trong hai vế cần so sánh. |
   | 2 | Có bằng chứng trực tiếp cho toàn bộ yêu cầu ở cấp tài liệu. Ví dụ đúng sản phẩm, đúng biến thể và trường được hỏi. |

   Điền **notes** bằng tên trường và trích dẫn ngắn khi quyết định gặp thiếu dữ liệu, khác biệt biến thể hoặc mâu thuẫn. Nếu kết luận một tài liệu không hỗ trợ do trường bị thiếu, chấm 0 cho tài liệu và ghi rõ thiếu trường; đánh giá khả năng trả lời của cả câu ở vòng phân xử. Ô grade trống dành cho mục chưa chấm. Không xem việc khớp tên là đủ khi câu hỏi yêu cầu bằng chứng ở một trường cụ thể.
4. Giữ nguyên `question_id` và `sku`. Từ sheet **Chấm**, dùng **Save As → CSV UTF-8** để lưu `ngoc.csv` hoặc `vi.csv`; Excel chỉ xuất sheet đang mở. Kiểm tra cột `grade` còn trong header. Giữ cả XLSX đã điền để đối chiếu.

## 2. Đo đồng thuận và phân xử

Chạy từ thư mục gốc repo. Trong ví dụ, thay đường dẫn file tác giả bằng file thực tế và dùng thư mục đầu ra mới.

```powershell
$tool = 'research/ssrc_2026/atlas_snapshot/tools/human_review.py'
python -X utf8 $tool merge --ngoc ngoc.csv --vi vi.csv --out review-round-1
```

`agreement.json` ghi số cặp đủ hai điểm, số mục trống, ma trận 3×3, tỷ lệ trùng điểm và Cohen’s κ trọng số tuyến tính từ hai điểm độc lập **trước phân xử**. κ để trống nếu mức bất đồng kỳ vọng bằng 0 hoặc chưa có cặp chấm. Nếu hai phiếu còn ô trống, hoàn thành độc lập rồi merge vào thư mục mới. [Cohen, 1968](https://doi.org/10.1037/h0026256)

Mở `pairs_for_adjudication.csv` và chốt `adjudicated_grade` cho mọi cặp. Các điểm giống nhau được sao chép từ hai phiếu để tác giả xác nhận. Mọi bất đồng hoặc sửa điểm đã trùng cần `decision_reason`. Giữ hai cột điểm độc lập, hai tệp nộp và `submissions.json` cạnh tệp phân xử.

Với mỗi câu trong `question_review.csv`, hai tác giả xác nhận:

- `answerability=yes` nếu câu có yêu cầu đủ rõ và có bằng chứng trong snapshot. Nếu chỉ trả lời được một phần hoặc vắng bằng chứng/mơ hồ, chọn `partial`, `no` hoặc `ambiguous`, đặt `coverage=excluded` và ghi lý do vào `scope_note`.
- Với câu trả lời được, chọn `coverage=pool` khi chỉ thẩm định hợp top 10. Chọn `coverage=complete` khi có căn cứ đã tìm đủ toàn bộ SKU liên quan theo phạm vi câu hỏi. Ghi cột `scope_note` về cách kiểm tra; thí dụ đối chiếu ID, biến thể, alias, các trường thiếu và truy tìm ngoài pool. Nếu còn nghi ngờ về độ đủ, dùng `pool`. Các câu pool và complete được báo cáo riêng.
- Ghi `cluster_id` giống nhau cho các câu cùng SKU đích hoặc cùng biến thể ý định phụ thuộc nhau; nếu có chuỗi liên hệ, dùng cùng mã cho cả chuỗi. Câu độc lập có thể dùng chính `question_id`. Quyết định nhóm dựa trên nội dung/bằng chứng trước khi xem metric.
- Ngọc điền `ngoc_confirmed=yes` và Vi điền `vi_confirmed=yes` sau khi đã thẩm định điểm phân xử, phạm vi câu và nhãn ngoài pool nếu có.
- Nếu thêm tài liệu ngoài pool cho câu `complete`, dùng mẫu `optional_outside_pool.csv` để hai tác giả chấm độc lập, ghi bằng chứng theo từng người rồi thống nhất. Chỉ thêm SKU thật có trong catalog và chưa có trong pool. Làm bước này sau khi khóa hai phiếu ban đầu. Hữu ích khi SKU đúng không xuất hiện trong bất kỳ top 10 nào.

## 3. Tính lại chỉ số sau khi chốt

```powershell
python -X utf8 $tool score --ngoc ngoc.csv --vi vi.csv --adjudication review-round-1/pairs_for_adjudication.csv --questions review-round-1/question_review.csv --out reviewed-atlas-01
```

Nếu có nhãn bổ sung, thêm `--supplement review-round-1/optional_outside_pool.csv`. Script kiểm tra hash tệp gốc, đối chiếu điểm hai phiếu với điểm lưu khi phân xử, đòi đủ mọi cặp và xác nhận cả hai người. Script xuất qrels thống nhất, điểm từng câu và bảng tổng hợp.

Điểm dương là 1 hoặc 2, nDCG dùng mức 0/1/2. Với phạm vi `pool`, Recall@5 và nDCG@5 được tính theo tập đã chấm. Câu trả lời được mà không có nhãn dương trong pool có P@5, MRR@10, Hit@5 bằng 0, riêng Recall@5 và nDCG@5 để thiếu; bảng xuất số câu dùng cho từng chỉ số. Câu `complete` phải có ít nhất một nhãn dương. Nhãn của tài liệu ngoài pool chỉ tham gia khi được tác giả xác nhận trong tệp bổ sung.

Khoảng tin cậy percentile 95% dùng 5.000 bootstrap theo cụm câu hỏi, ghép cặp cho từng chênh lệch E2–E1 và E3–E2. Công cụ để trống khoảng nếu dưới 10 cụm hợp lệ cho chỉ số đó. Khoảng tin cậy mô tả biến thiên tương đối của nhóm câu đã thẩm định, phụ thuộc cách nhóm cụm và phạm vi nhãn. 150 lượt của mỗi cấu hình dùng để tổng hợp độ trễ; phần chất lượng sử dụng một thứ hạng cho mỗi câu.

**Trạng thái hiện tại:** hai phiếu trống. Chờ tác giả chấm, phân xử và xác nhận phạm vi trước khi chạy `score`.
