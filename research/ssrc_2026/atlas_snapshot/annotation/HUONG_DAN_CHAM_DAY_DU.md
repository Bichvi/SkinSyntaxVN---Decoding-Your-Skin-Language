# Hướng dẫn chấm độc lập trên snapshot Atlas

Dùng **Phieu_Ngoc_Day_Du.xlsx** và **Phieu_Vi_Day_Du.xlsx**. Hai phiếu giữ nguyên 728 cặp câu–SKU và thứ tự riêng của từng phiếu đã phát hành. Chỉ mở phiếu của mình trong vòng độc lập. Các ví dụ dưới đây là tình huống giả định, không gợi ý điểm cho SKU nào trong phiếu.

## Đọc bằng chứng và điền phiếu

1. Mở tab **Chấm**. Đọc câu hỏi và xác định đối tượng, quy cách và các điều kiện bắt buộc. Xem [bảng phân loại 50 câu](PHAN_LOAI_50_CAU.csv) để nhận biết phạm vi từng câu.
2. Bấm ô **Mở bằng chứng** trên cùng dòng. Nếu ứng dụng không mở liên kết, dùng **Ctrl+G** và nhập ví dụ `'Bằng chứng'!A2` với địa chỉ ở ô đó, hoặc sang tab **Bằng chứng** và tìm SKU. Tab này chứa dữ liệu đầy đủ của 485 SKU trong pool. Đọc hết các đoạn 1/n đến n/n của cùng trường. Việc chia dòng để hiển thị không bỏ văn bản. Phiếu hiển thị chữ từ snapshot sau khi bỏ thẻ HTML và chuẩn hoá khoảng trắng.
3. Khi cần kiểm tra SKU ngoài pool, mở [Bảng bằng chứng Atlas](Bang_chung_Atlas_2853.csv) dưới dạng CSV UTF-8 rồi lọc cột **sku**. Bảng có 2.853 SKU. Bản xuất JSON và bản chuẩn hoá đóng băng là nguồn đối chiếu; URL ảnh và trang web đang chạy không thay thế bằng chứng tại thời điểm snapshot.
4. Chỉ sửa **grade** và **notes**. Ghi tên trường hoặc đoạn bằng chứng đủ ngắn để tác giả kia đối chiếu sau này. Giữ bản chưa chấm; lưu bản đã chấm của riêng mình. Có thể nộp trực tiếp XLSX. Nếu dùng CSV UTF-8, lưu riêng tab **Chấm**, giữ `question_id`, `sku`, `Câu hỏi`, `grade`, `notes`.

**Thiếu dữ liệu nguồn** nghĩa là trường trống hoặc chứa placeholder. Mã nơi sản xuất chưa ánh xạ không cho biết tên quốc gia. Các trường **tham khảo** lấy từ bản xuất gốc, ngoài văn bản ghép cho benchmark. Dùng chúng để đối chiếu dữ liệu, không biến một SKU thành dương tính dựa duy nhất trên thông tin ngoài index. Nếu một đáp án chỉ có tại trường tham khảo, ghi rõ trường vào notes và xem xét phạm vi câu khi phân xử.

Một số trường INCI hoặc mô tả ghép nhiều biến thể trên cùng dòng SKU. Kiểm tra tên hoặc tiêu đề của phần chứa bằng chứng trước khi gắn thành phần cho sản phẩm được hỏi. Nếu không tách được biến thể nào chứa thành phần, để điểm trống và ghi rõ đoạn không phân giải được. Không gán mọi thành phần trong trường ghép cho tất cả phiên bản.

## Quy tắc 0/1/2

| Trường hợp | Cách xử lý |
|---|---|
| Sai sản phẩm, SKU, dung tích hoặc phiên bản được chỉ định | **0** nếu xác định được lệch điều kiện bắt buộc. Chai 236 ml có cùng INCI với chai 473 ml vẫn là 0 khi câu hỏi chỉ yêu cầu đúng bản 473 ml. Công thức giống nhau không thay thế định danh. |
| Truy xuất theo điều kiện | **2** nếu một SKU đáp ứng toàn bộ điều kiện cho một câu chỉ cần một sản phẩm. **0** nếu một điều kiện bắt buộc bị bác bỏ rõ ràng. Ví dụ cần trên 200 ml, bản đúng 200 ml nhận 0. **1** khi có một phần bằng chứng hữu ích và phần còn lại là một yêu cầu tách được, không dùng 1 để cứu một SKU đã sai điều kiện bắt buộc. |
| So sánh hai sản phẩm | **1** cho tài liệu có bằng chứng trực tiếp đủ cho một vế. **2** nếu một tài liệu cung cấp rõ cả hai vế và câu không đòi hai nguồn riêng. Ví dụ câu hỏi so sánh nhãn loại da của hai phiên bản: một tài liệu ghi nhãn của đúng một phiên bản hỗ trợ một vế. Chỉ nhắc tên bản còn lại chưa đủ. |
| Cần nhiều tài liệu hoặc hai SKU khác nhau | **1** cho tài liệu hoàn thành được một vai trò. Ví dụ một serum đúng loại và có Niacinamide hỗ trợ vai trò serum, nhưng chưa cung cấp vai trò kem dưỡng có Panthenol. Nếu câu yêu cầu hai SKU/nguồn riêng thì một SKU đơn lẻ không nhận 2 vì nội dung lặp. Các mục bổ sung được ghi riêng trong notes. |
| Đúng đối tượng, thiếu trường bắt buộc | Để **grade trống** nếu thiếu dữ liệu làm bạn không thể xác định mức liên quan. Ghi `Thiếu dữ liệu nguồn – INCI` hoặc tên trường cụ thể. Điểm 0 dùng khi có căn cứ không liên quan, chẳng hạn xác định chắc chắn sai phiên bản ngay cả khi INCI thiếu. Nếu phần đã biết độc lập đáp ứng một vế rõ ràng, có thể chấm 1 và ghi vế còn thiếu. |
| Câu hỏi về thành phần không xuất hiện | Một danh sách INCI đầy đủ có thể hỗ trợ kết luận “catalog không liệt kê X”. Một danh sách thiếu hoặc cột thành phần chính không cho phép kết luận sản phẩm không chứa X. Làm rõ câu hỏi yêu cầu sự hiện diện hay yêu cầu tra cứu có/không. |

## Q046–Q050 · Nhận biết thiếu thông tin

Năm câu này dành riêng cho đánh giá nhận biết thiếu thông tin hoặc từ chối trả lời dựa trên bằng chứng. Giữ cặp SKU trong phiếu để xem tài liệu có hỗ trợ yêu cầu hay chỉ khớp đối tượng. Số lô, chứng thư theo lô, hồ sơ công khai và tồn kho **hiện tại** cần đúng loại nguồn và đúng thời điểm. Ví dụ bản ghi cho biết tồn 10 tại ngày xuất không xác thực còn 10 tại thời điểm người dùng hỏi. Ghi lý do nhận biết thiếu nguồn. Các câu này không đi vào bảng metric xếp hạng chính của phiên bản hiện tại. Benchmark hiện có chỉ chạy truy xuất; chưa có câu trả lời chatbot để chấm tỷ lệ từ chối đúng.

## Kiểm tra phiếu và phân xử

Nếu làm vòng ưu tiên 24 câu, xem [danh sách và quy trình xác nhận ngoài phạm vi](../submission/THAM_DINH_UU_TIEN.md). Giữ cả các dòng chưa chấm. Công cụ kiểm tra có thể báo ô trống ngoài vòng ưu tiên; đánh dấu các câu đó là `deferred` / `excluded` trong bước xác nhận để chúng không đi vào metric.

Chạy từ thư mục gốc repo. Mỗi người tự kiểm tra bản mình đã chấm. Lệnh xuất đầy đủ dòng thiếu hoặc lỗi nếu dùng `--report`.

```powershell
$dir = 'research/ssrc_2026/atlas_snapshot/tools'
python -X utf8 "$dir/check_review_completion.py" ngoc_da_cham.xlsx --report thieu_ngoc.csv
python -X utf8 "$dir/check_review_completion.py" vi_da_cham.xlsx --report thieu_vi.csv
```

Mã thoát 0 nghĩa là đã có điểm hợp lệ ở đủ 728 cặp, 2 nghĩa là còn ô trống hoặc chờ bằng chứng, 1 nghĩa là có lỗi cấu trúc hoặc giá trị. Script tách số mục trống thuộc xếp hạng và thuộc nhóm nhận biết thiếu thông tin. Mã 2 không biến ô trống thành 0. Các phiếu trắng lúc phát hành sẽ báo 728 mục trống mỗi người.

Sau khi nộp hai bản độc lập, giữ nguyên hai tệp đã nộp. Tính tỷ lệ đồng thuận thô và Cohen κ trọng số tuyến tính trên các cặp có đủ hai điểm **trước phân xử**. Công cụ báo số ô thiếu và tách nhóm xếp hạng với nhóm nhận biết thiếu thông tin. κ không có giá trị khi không có cặp đủ điểm hoặc bất đồng kỳ vọng bằng 0.

```powershell
python -X utf8 "$dir/human_review.py" merge --ngoc ngoc_da_cham.xlsx --vi vi_da_cham.xlsx --out review-round-1
```

- Trong `pairs_for_adjudication.csv`, giữ nguyên điểm độc lập. Chốt `adjudicated_grade` và `decision_reason` cho bất đồng hoặc khi sửa điểm hai người đã trùng. Cặp còn thiếu bằng chứng chỉ được để trống ở câu đã xác nhận loại. Nếu có thêm bằng chứng trong snapshot đủ để chấm một câu định đưa vào metric, hai tác giả xác nhận lại độc lập và merge phiên mới.
- Trong `question_review.csv`, đánh dấu `answerability=yes` khi câu rõ và có bằng chứng. Chọn `coverage=pool` nếu chỉ chấm hợp top 10, hoặc `complete` khi đã rà toàn bộ phạm vi SKU liên quan và ghi cách kiểm tra vào `scope_note`. Dùng `partial/no/ambiguous` với `coverage=excluded` và lý do cho câu còn vướng. Q046–Q050 dùng `excluded` cùng lý do thiếu nguồn phù hợp. Cột `cluster_id` nhóm câu dùng lại SKU đích hoặc ý định phụ thuộc nhau, chốt trước khi xem metric.
- Với câu `complete`, thêm SKU ngoài pool đã được hai người chấm vào `optional_outside_pool.csv` nếu cần. Hai tác giả ghi bằng chứng độc lập cho từng SKU rồi thống nhất. Mỗi tác giả xác nhận phạm vi, nhãn phân xử và nhãn bổ sung bằng cột `ngoc_confirmed=yes` hoặc `vi_confirmed=yes`.

## Tính lại chỉ số và báo cáo phạm vi

```powershell
python -X utf8 "$dir/human_review.py" score --ngoc ngoc_da_cham.xlsx --vi vi_da_cham.xlsx --adjudication review-round-1/pairs_for_adjudication.csv --questions review-round-1/question_review.csv --out reviewed-atlas-01
```

Thêm `--supplement review-round-1/optional_outside_pool.csv` nếu có nhãn bổ sung. Công cụ đối chiếu hash hai bản nộp và baseline, kiểm tra đủ điểm độc lập và phân xử trên mọi SKU của câu đưa vào xếp hạng. `query_eligibility.csv` ghi lý do từng câu được tính hay loại. Câu không có nhãn dương tính trong phạm vi đã chấm được ghi riêng và không đi vào macro chính. Không coi vắng nhãn dương trong pool là bằng chứng toàn bộ corpus không có SKU liên quan. Các cặp chưa phân xử của câu đã loại được lưu riêng.

P@5, Recall@5, MRR@10, Hit@5 coi mức 1 và 2 là dương tính. nDCG@5 dùng mức 0/1/2. Với `pool`, Recall@5 có mẫu số là số SKU liên quan **đã chấm trong pool** và ideal của nDCG@5 cũng chỉ lấy từ pool. Hai giá trị này không ước lượng độ phủ toàn Atlas và không nên dùng trực tiếp để so với hệ thống ngoài pool. Báo riêng kết quả `complete` và `pool`. Cỡ mẫu chất lượng là số câu hợp lệ ở vòng đầu. 150 lượt mỗi cấu hình là mẫu độ trễ. Nếu có từ 10 cụm câu hợp lệ, công cụ tính CI percentile 95% từ 5.000 bootstrap ghép cặp theo cụm, có chú thích phạm vi và số cụm.

### Độ bao phủ yêu cầu cho câu nhiều tài liệu

Sau khi chấm độc lập, chốt danh sách vế cần hỗ trợ cho mỗi câu, trước khi mở thứ hạng hệ thống. Gắn mỗi cặp câu–SKU với các vế có bằng chứng trực tiếp, lưu trường và đoạn chứng minh. Đề xuất báo hai chỉ số ở K = 5 và 10:

- **Độ bao phủ yêu cầu@K** bằng số vế khác nhau có bằng chứng hợp lệ trong top K chia tổng số vế bắt buộc.
- **Đủ tất cả vế@K** bằng 1 nếu bao phủ đủ và thỏa các ràng buộc giữa tài liệu, bằng 0 nếu thiếu vế hoặc vi phạm ràng buộc.

Ví dụ câu cần một serum có Niacinamide và một kem dưỡng có Panthenol có hai vế. Top 5 có ba serum đáp ứng và không có kem dưỡng đáp ứng cho kết quả 1/2 và 0. Với câu yêu cầu hai SKU riêng, dùng ghép SKU–vế sao cho không đếm cùng SKU hai lần. Câu yêu cầu cùng hãng cần kiểm tra hãng được chứng minh trước khi tính đủ cặp. Báo cáo macro theo câu và số câu có rubric vế đã đủ. Phép đo này đang ở mức đề xuất; chưa có nhãn theo vế để tính.
