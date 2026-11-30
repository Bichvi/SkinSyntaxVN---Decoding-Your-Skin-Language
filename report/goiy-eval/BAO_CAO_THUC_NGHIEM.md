# Báo cáo thực nghiệm đánh giá gợi ý "Dành cho bạn" của SkinSyntaxVN

## 1. Mục tiêu

Thực nghiệm kiểm tra xem engine gợi ý nội dung (content-based) đứng sau trang "Dành cho bạn" có đưa ra sản phẩm phù hợp hồ sơ da hơn hai phương pháp đối chứng đơn giản hay không, có vi phạm ràng buộc của người dùng (thành phần cần tránh, ngân sách, loại da) hay không, và lời giải thích "Vì sao phù hợp" có đúng với dữ liệu sản phẩm hay không. Đối tượng đánh giá là HomeController::buildContentBasedRoutineProducts gọi GoiYContentBased::recommendFromPost, vì nhánh AI chỉ chạy khi AI_GOIY_SYNC_AI=1 và mặc định tắt. Thực nghiệm không gọi LLM.

## 2. Thiết lập

Hồ sơ: 24 hồ sơ da tổng hợp (profiles.json, sinh bằng make_profiles.py với seed 20261128). Giá trị loại da, vấn đề da, mục tiêu, thành phần cần tránh lấy đúng từ biểu mẫu khảo sát (7 loại da hợp lệ, bỏ "Unknown"), ngân sách lấy từ bảng quy đổi của AuthController (200.000, 500.000, 1.000.000, 1.500.000 đồng hoặc không giới hạn). Mỗi hồ sơ có 1 đến 3 vấn đề da, 0 đến 2 thành phần tránh; 4 hồ sơ dùng thành phần tránh nhập tự do (Retinol, AHA, BHA) vì biểu mẫu không có các lựa chọn này. Hệ thống chạy thật trên dữ liệu MongoDB Atlas, chỉ đọc.

Tập ứng viên: toàn bộ sản phẩm thuộc các danh mục routine (1353 sản phẩm trong snapshot, 1348 sản phẩm bán được thuộc chăm sóc da mặt), sau lọc ngân sách còn trung bình 1148,75 sản phẩm mỗi hồ sơ. Phần kiểm tra nhất quán xác nhận kích thước tập tính lại khớp số sản phẩm hệ thống đã chấm ở cả 24 hồ sơ và không sản phẩm nào hệ thống trả nằm ngoài tập.

Ba phương pháp, cùng bố cục routine (mỗi bước 1 sản phẩm chính cộng tối đa 3 thay thế không trùng dòng sản phẩm, sản phẩm chính của mọi bước đứng trước, rồi tới phần thay thế; bước spot_treatment chỉ có khi hồ sơ có vấn đề liên quan mụn):

A, hệ thống: danh sách do hệ thống trả (24 hoặc 28 sản phẩm), lấy theo đúng thứ tự trả về. Top-5 vì vậy là sản phẩm chính của 5 bước đầu (tẩy trang, sữa rửa mặt, toner, treatment, dưỡng ẩm) và top-10 gồm sản phẩm chính của mọi bước cộng vài sản phẩm thay thế.
B, mốc phổ biến: trong từng bước, xếp theo điểm IMDb weighted rating (m = 21, C = 4,889, không dùng hồ sơ), cùng bố cục.
C, mốc ngẫu nhiên: trong từng bước, xếp ngẫu nhiên có seed, trung bình 200 lần lặp mỗi hồ sơ.

Biến thể bổ sung: B và C không lọc ngân sách (hệ thống luôn lọc ngân sách ở bước truy vấn nên biến thể chính cho B và C cũng lọc để cùng tập ứng viên).

Nhãn đúng: luật minh bạch trong relevance_rules.md (vi phạm cứng thì relevance 0; relevance 2 khi hợp loại da và có hoạt chất nhắm đúng vấn đề; còn lại relevance 1). Độ đo: Precision@5 và @10 (relevance từ 1 trở lên, relevance bằng 2, cùng biến thể chặt), nDCG@10 với độ lợi 2^rel - 1, tỉ lệ vi phạm cứng, số thương hiệu, độ phủ. Kiểm định Wilcoxon ghép cặp hai phía theo hồ sơ (scipy), kèm kiểm định hoán vị dấu 100000 lần để đối chiếu vì nhiều chỉ số có giá trị bằng nhau, và hiệu chỉnh Holm trên 60 kiểm định.

## 3. Kết quả

Bảng đầy đủ nằm ở RESULTS.md, số thô ở summary.json. Các số chính (trung bình 24 hồ sơ, tập ứng viên đã lọc ngân sách):

| Chỉ số | A hệ thống | B phổ biến | C ngẫu nhiên |
|---|---|---|---|
| P@5 (rel ≥ 1) | 0,967 | 0,917 | 0,742 |
| P@5 (rel = 2) | 0,808 | 0,558 | 0,458 |
| P@10 (rel ≥ 1) | 0,942 | 0,787 | 0,724 |
| P@10 (rel = 2) | 0,713 | 0,513 | 0,424 |
| nDCG@10 | 0,803 | 0,614 | 0,522 |
| Vi phạm cứng @10 | 0,058 | 0,212 | 0,276 |
| Vi phạm thành phần cần tránh @10 | 0,008 | 0,108 | 0,218 |
| Thương hiệu khác nhau trong top-10 | 8,21 | 5,88 | 9,14 |

Số liệu trên là của hệ thống SAU khi sửa lỗi dò thành phần cần tránh (mục 4). Số liệu trước khi sửa được giữ trong thư mục truoc_sua_loi.

Kiểm định (p hai phía của Wilcoxon; p sau hiệu chỉnh Holm trên toàn bộ kiểm định trong ngoặc):

A so với B: P@5 rel ≥ 1 p = 0,0143 (Holm 0,243); P@5 rel = 2 p = 0,000102 (Holm 0,0035); P@10 rel ≥ 1 p = 0,000515 (Holm 0,0129); P@10 rel = 2 p = 0,0018 (Holm 0,0377); nDCG@10 p = 0,000108 (Holm 0,0036); vi phạm @10 p = 0,000555 (Holm 0,0133); vi phạm thành phần tránh @10 p = 0,000796 (Holm 0,0183); số thương hiệu p = 3,2e-05 (Holm 0,0014, A đa dạng hơn).
A so với C: mọi chỉ số chất lượng và vi phạm đều có p sau Holm dưới 0,006 (nDCG@10 0,803 so với 0,522, Holm 3,4e-05); riêng số thương hiệu C cao hơn A (9,14 so với 8,21, Holm 0,0019).

Diễn giải: hệ thống tốt hơn ngẫu nhiên ở mọi chỉ số chất lượng. So với mốc phổ biến, hệ thống tốt hơn có ý nghĩa thống kê sau hiệu chỉnh Holm ở P@10, P@5 và P@10 khắt khe, nDCG@10 và cả hai tỉ lệ vi phạm; chỉ P@5 rel ≥ 1 là chưa đủ ngưỡng sau Holm. Khi mốc B không lọc ngân sách, nDCG@10 của B còn 0,537 và vi phạm @10 là 0,300.

Độ cá nhân hóa: top-10 của 24 hồ sơ gồm 126 sản phẩm khác nhau với A (Jaccard trung bình giữa hai hồ sơ 0,047), chỉ 17 sản phẩm với B (Jaccard 0,758, gần như mọi người nhận cùng một danh sách).

Vi phạm cứng của A trong top-10 (240 vị trí): 12 sản phẩm ghi rõ không hợp loại da, 1 BHA, 1 tinh dầu; 5 trên 24 hồ sơ có ít nhất một vi phạm. Vi phạm ngân sách bằng 0 vì hệ thống lọc giá ở truy vấn.

Kiểm tra lời giải thích (6208 khẳng định trên toàn bộ sản phẩm hệ thống trả): đúng 0,839 theo tiêu chí chặt và 0,882 theo tiêu chí lỏng; riêng top-10 là 0,836 và 0,891. Khẳng định lấy thẳng từ số liệu (giá trong ngân sách, điểm đánh giá, ghi chú dịu nhẹ) đúng 100 phần trăm; tên hoạt chất nêu trong phần giải thích có thật trong bảng thành phần ở 0,962 trường hợp; khẳng định "phù hợp loại da của bạn" chỉ đúng 0,688 (570 trên 828); hỗ trợ vấn đề da và khớp mục tiêu đúng khoảng 0,75 đến 0,76 theo tiêu chí chặt.

## 4. Lỗi phát hiện nhờ thực nghiệm và kết quả sau khi sửa

Lần chạy đầu cho thấy hệ thống không gắn cờ thành phần cần tránh nào: tỉ lệ vi phạm thành phần tránh trong top-10 là 0,125, không thấp hơn mốc phổ biến vốn không biết hồ sơ (0,108). Có hai nguyên nhân. Thứ nhất, GoiYContentBased so khớp nguyên văn nhãn trên phiếu khảo sát với bảng thành phần, trong khi nhãn không xuất hiện nguyên văn trong bảng INCI ("Fragrance/Parfum" không khớp "fragrance", "Silicone" không khớp "dimethicone", "BHA" không khớp "salicylic acid"). Thứ hai, bảng thành phần bị cắt ở ký tự 2000 khi tải, mà chất bảo quản và silicone thường nằm cuối bảng; 155 sản phẩm (khoảng 11 phần trăm) có bảng dài hơn 2000 ký tự.

Cách sửa (backend/app/models/GoiYContentBased.php): thêm bảng mẫu tên INCI cho từng nhãn trên phiếu (hàm containsAvoidIngredient, dùng chung cho chấm điểm và đánh giá độ phù hợp), phân biệt cồn khô với cồn béo (cetyl, cetearyl alcohol không bị coi là cồn); nâng giới hạn đọc bảng thành phần lên 8000 ký tự; đổi khóa cache ứng viên sang v2. Kiểm thử đơn vị: backend/tests/unit/GoiYAvoidIngredientTest.php (18 trường hợp, đạt).

| Chỉ số của A | Trước khi sửa | Sau khi sửa |
|---|---|---|
| P@10 (rel ≥ 1) | 0,829 | 0,942 |
| P@10 (rel = 2) | 0,654 | 0,713 |
| nDCG@10 | 0,739 | 0,803 |
| Vi phạm cứng @10 | 0,171 | 0,058 |
| Vi phạm thành phần cần tránh @10 | 0,125 | 0,008 |

Trước khi sửa, lợi thế của hệ thống so với mốc phổ biến không còn ý nghĩa sau hiệu chỉnh Holm; sau khi sửa, lợi thế này có ý nghĩa ở hầu hết chỉ số.

## 5. Thảo luận

Điểm có lợi cho hệ thống: tốt hơn cả hai mốc so sánh; cá nhân hóa thực sự; gần như loại bỏ được sản phẩm chứa thành phần người dùng muốn tránh; không vượt ngân sách; đa dạng thương hiệu cao hơn mốc phổ biến.

Điểm bất lợi, cần nói thẳng:
Thứ nhất, hệ thống vẫn đưa 12 sản phẩm ghi rõ không hợp loại da vào top-10 (0,050 mỗi vị trí), và lời giải thích "phù hợp loại da của bạn" sai khoảng 31 phần trăm. Nguyên nhân là hệ thống suy loại da từ mô tả sản phẩm, không đọc thẻ loại da (loai_da_keys); hồ sơ "Da nhạy cảm" và "Da mụn" chưa được chuẩn hóa thành loại da trong evaluateCompatibility. Đây là hướng sửa tiếp theo.
Thứ hai, còn 2 vi phạm thành phần tránh (1 BHA, 1 tinh dầu) do bảng mẫu chưa bao phủ hết tên gọi.
Thứ ba, đa dạng thương hiệu thấp hơn mốc ngẫu nhiên, một đánh đổi bình thường giữa độ chính xác và đa dạng.
Thứ tư, bố cục routine làm top-5 không chứa kem chống nắng nên các chỉ số @5 chủ yếu phản ánh 5 bước đầu.

## 6. Các mối đe dọa đến độ tin cậy

Vòng lặp nhãn và hệ thống. Nhãn đúng sinh bằng luật nên có nguy cơ vòng lặp với cách hệ thống chấm điểm: cả hai đều so khớp từ khóa hoạt chất với vấn đề da. Mức trùng được đo, không giả định: 33 trên 46 cặp (vấn đề da, nhóm hoạt chất) của bảng nhãn (0,717) cũng nằm trong luật nội bộ của hệ thống, tức phần lớn hoạt chất kinh điển trùng nhau; 13 cặp chỉ có ở bảng nhãn (liệt kê ở mục 7 của RESULTS.md). Vì vậy lợi thế của hệ thống ở relevance bằng 2 có thể bị thổi phồng. Nhãn khác hệ thống ở chỗ đọc bảng INCI đầy đủ và dùng thẻ loại da mà hệ thống không đọc, nhưng điều đó không xóa được nguy cơ vòng lặp. Kiểm tra bằng chuyên gia da liễu chấm tay một mẫu danh sách là cách giảm nguy cơ này.

Hồ sơ tổng hợp. 24 hồ sơ sinh từ trọng số và hạn mức do người làm thực nghiệm đặt, không phải người dùng thật; phân bố vấn đề da và thành phần tránh có thể không phản ánh thực tế. Cỡ mẫu 24 làm kiểm định có công suất vừa phải và khoảng tin cậy rộng.

Chưa đo hành vi thật. Thực nghiệm không đo việc người dùng thật có xem, thêm giỏ hay mua sản phẩm gợi ý hay không, nên không kết luận được về hiệu quả thương mại hay mức hài lòng.

Các hạn chế khác của nhãn: luật không xét nồng độ hoạt chất, thứ tự trong bảng INCI (hoạt chất vết cuối bảng vẫn được tính, nên một số nước tẩy trang có niacinamide vết vẫn đạt relevance 2) hay bước routine; glycerin bị loại khỏi bảng hoạt chất cho da khô, nếu đưa vào nhãn sẽ rộng hơn; 82 sản phẩm thiếu INCI không thể kiểm thành phần tránh (không bị gán vi phạm, có lợi cho mọi phương pháp); 5 sản phẩm không có loại da; relevance 1 gộp cả sản phẩm không có thông tin loại da (biến thể chặt được báo riêng); thành phần tránh được quy về họ thành phần bằng regex tự viết, có thể sai ở biên (ví dụ nhận cồn béo, tên dầu thơm).

Các hạn chế của baseline: B và C dùng bố cục routine giống A nhưng không áp dụng việc hạ hạng combo và ngưỡng độ phù hợp 40 phần trăm cho phần thay thế của hệ thống; B chỉ dùng điểm phổ biến toàn catalog theo công thức IMDb tính lại cho mọi sản phẩm (kể cả sản phẩm ít hơn 21 đánh giá), không phải danh sách top-24 đã cache của SanPham::getSimpleRecommenderProducts.

Tái hiện và nhiễu. Dữ liệu catalog là ảnh chụp tại thời điểm chạy (snapshot), kết quả hệ thống có thể đổi nếu catalog đổi; mốc ngẫu nhiên có seed nên tái lập được. p-value hoán vị có giá trị sàn khoảng 1e-5 do số lần hoán vị hữu hạn. Phần trích dẫn da liễu trong relevance_rules.md viết từ kiến thức văn liệu và cần được đối chiếu bản gốc. Bảng mẫu thành phần tránh của nhãn đúng và của hệ thống sau khi sửa được viết độc lập nhưng cùng dựa trên tên INCI phổ biến, nên chỉ số vi phạm thành phần tránh sau khi sửa có thể lạc quan hơn thực tế.

## 7. Tái lập

Yêu cầu: Docker đang chạy container skinsyntax-php có kết nối tới Atlas (mạng chậm có thể mất vài phút ở lần chụp catalog), Python 3 với numpy, scipy, matplotlib. Harness chỉ dùng find, aggregate và các hàm đọc; không ghi DB, không sửa mã ứng dụng, không bật AI_GOIY_SYNC_AI. Chuỗi kết nối chỉ được đọc từ cấu hình trong container và không được in hay ghi ra tệp.

Chạy lại toàn bộ (từ thư mục report/goiy-eval):

    sh run_all.sh

Làm mới ảnh chụp catalog: đặt biến môi trường REFRESH_CATALOG=1 trước lệnh trên. Chỉ chạy lại phần phân tích khi đã có results_system.json: python analyze.py.

Các tệp: profiles.json, relevance_rules.md, harness_bootstrap.php, export_catalog.php, run_system.php, analyze.py, make_profiles.py, run_all.sh, catalog_snapshot.json (khoảng 9 MB, dữ liệu sản phẩm, không nên commit), results_system.json, results_labels.json, results_baselines.json, results_explanations.json, summary.json, RESULTS.md, fig_so_sanh_phuong_phap.png, fig_chenh_lech_theo_ho_so.png.
