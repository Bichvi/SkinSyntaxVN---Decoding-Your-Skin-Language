# Đánh giá gợi ý và phản hồi người dùng

## Câu hỏi nghiên cứu

- Danh sách gợi ý xếp các sản phẩm phù hợp cao đến đâu? Đo trên tập yêu cầu đã chấm nhãn, với cùng danh mục và nhãn cho mọi hệ thống đem so sánh.
- Một yêu cầu gợi ý gọi bước truy xuất bao nhiêu lần? Ghi số lời gọi ở tầng tìm kiếm theo từng yêu cầu, phân biệt tầng hybrid, BM25, vector và truy vấn cơ sở dữ liệu.
- Khách hàng, nhân viên và quản trị viên hài lòng ở mức nào sau khi dùng chức năng dành cho vai trò của họ? Thống kê phân bố điểm 1–5 và số mẫu riêng cho mỗi nhóm.

## Đo chất lượng xếp hạng

Đóng băng mã, danh mục, bộ ca và cấu hình. Mỗi ca chứa ID sản phẩm phù hợp do người chấm xác nhận, thứ tự ID hệ thống trả về và tùy chọn số lần truy xuất đã quan sát. Dùng cùng ca, danh mục và mốc cắt với bản hiện hành và baseline phổ biến. Tách tập dùng để chọn tham số khỏi tập kiểm thử.

- Precision@k chia số sản phẩm phù hợp trong top k cho k. Recall@k chia số này cho tổng sản phẩm phù hợp đã gán nhãn. F1@k lấy trung bình điều hòa của hai số.
- nDCG@k thưởng sản phẩm phù hợp xuất hiện sớm. MRR@k dùng nghịch đảo vị trí của sản phẩm phù hợp đầu tiên. Bộ đo hiện dùng nhãn nhị phân.
- Báo trung bình theo ca, số ca có nhãn phù hợp, số ca bị loại vì thiếu nhãn dương, phạm vi gán nhãn và độ trễ p50/p95 từ lượt chạy riêng. Nếu tập nhãn chỉ bao phủ một nhóm sản phẩm, công bố giới hạn này khi diễn giải recall.
- Cấu trúc mỗi ca gồm `relevant_ids`, `ranked_ids` và `retrieval_calls` (tùy chọn). Chạy `python ai-service-flask/eval_ranked_recommendations.py <cases.json> --k 3 5 10`. Giữ cùng k giữa các kết quả đem so sánh.

Nguồn phương pháp [Introduction to Information Retrieval, đánh giá xếp hạng](https://nlp.stanford.edu/IR-book/html/htmledition/evaluation-of-ranked-retrieval-results-1.html).

## Bằng chứng có sẵn trong repo

| Hạng mục | Điều có thể báo cáo | Giới hạn |
| --- | --- | --- |
| Hybrid routine | `recommendation_service/pipeline.py` gọi tìm kiếm một lần mỗi bước sáng hoặc tối trên lần pipeline chạy. Mặc định mỗi nhánh BM25 và vector lấy tối đa 72 ứng viên, hợp nhất trả tối đa 24, rồi rerank tối đa 6 sau lọc. | Đây là giới hạn cấu hình mặc định, chưa có số lần gọi thực tế trên tập người dùng. Lỗi nhánh, cache và fallback ảnh hưởng số lần gọi thấp hơn hoặc cao hơn ở các tầng khác. |
| Item-kNN | [Thí nghiệm CF ba seed](../backend/experiments/recommendation_engine_final_audit/evaluation_summary.md) lưu baseline và bảng Precision, Recall, nDCG, MRR. | Tương tác sinh tổng hợp, mô hình và nhãn khác với mức hài lòng của khách hàng. |
| K-means | [Thí nghiệm chọn K](../backend/experiments/clustering/kmeans_k_selection_v1/kmeans_k_selection_report.md) so sánh WCSS và Silhouette với 40 sản phẩm. | K là số cụm. Silhouette mô tả mức tách cụm trong không gian đặc trưng đã chọn. |
| Decision Tree | Baseline đề xuất cho tác vụ có nhãn, ví dụ phân loại sản phẩm phù hợp hoặc không phù hợp theo đặc trưng đã chốt. | Chưa có kết quả kiểm thử. Cần tách dữ liệu theo hồ sơ hoặc thời gian và chọn tham số trên tập validation. Báo precision, recall và macro-F1 theo lớp. |

## Phản hồi 5 mức

Module hiện dùng bộ câu hỏi theo vai trò và chức năng. Xem [phương pháp khảo sát, câu hỏi và quy trình thu thập](thesis/evaluation/README.md).

## Kiểm thử RCM trên catalog local ngày 01/12/2026

### Luồng dữ liệu và thay đổi

- Autocomplete `r=api_smart_search` tiếp tục lấy ứng viên từ catalog và chỉ mục Redis, với cùng JSON cho web và mobile. Khi gửi truy vấn, `r=tatca` tái sử dụng `GET /api/search/intent` nội bộ để lấy khoảng giá và các loại da mà catalog hỗ trợ. Bộ lọc người dùng chọn có ưu tiên theo từng chiều. Trường tùy chọn `catalog_q` bỏ biểu thức giá đã nhận diện khỏi phần tìm từ khóa. Nếu Flask quá hạn hoặc trả bản hợp đồng cũ, PHP dùng đường tìm kiếm từ khóa sẵn có. `catalog-v1` phân biệt cache intent có trường mới.
- Khối tương tự PDP theo `SIMILAR_PRODUCTS_ENABLED` và dùng breaker riêng. AI ưu tiên cạnh Neo4j, sau đó dùng ChromaDB. PHP lấy lại tên, giá, tồn kho và khả năng hiển thị từ MongoDB trước khi dựng thẻ. Nếu thiếu ứng viên hiển thị được, PHP dùng catalog cùng danh mục và loại các ID đã có, sản phẩm gốc và sản phẩm trong giỏ. Khối trả `204` nếu vẫn dưới hai ứng viên. Khối mua kèm/routine chạy theo endpoint riêng.
- Lý do hiển thị phân biệt cùng danh mục, cùng thương hiệu và chung hoạt chất. Tên INCI trong giới hạn hiển thị được giữ nguyên. Danh sách catalog hiện “Chưa có đánh giá” khi thiếu điểm hoặc số lượt đánh giá hợp lệ.

### Môi trường và phạm vi

Kiểm thử chính chạy với PHP runner tạm ở `127.0.0.1:8182`, `DB_MODE=local`, MongoDB nội bộ Docker và AI service local. Health nội bộ báo Redis, MongoDB, Neo4j và ChromaDB hoạt động. Neo4j và ChromaDB đều có 6.376 sản phẩm, khớp số kỳ vọng từ MongoDB (6.377 bản ghi tổng).

Các lượt baseline đầu tiên đi qua `:8080`. PHP ở profile đó dùng URI Atlas, dù web server chạy local. GET tìm kiếm và PDP có thể ghi log tương tác hoặc tăng bộ đếm lượt xem theo luồng sẵn có. Việc ghi thành công từng bản ghi Atlas chưa được xác minh. Lượt kiểm thử tiếp theo chuyển sang runner MongoDB local.

### Kết quả

| Hạng mục | Trạng thái | Bằng chứng và giới hạn |
|---|---|---|
| Smart Search, giá và loại da | PASS | Playwright gửi “kem chống nắng dưới 500 nghìn”. Trang đầu có 24 thẻ, giá bán cao nhất 480.000đ. Ca thêm “da dầu mụn” có 5 thẻ, tối đa 473.000đ. Bộ lọc tay 700.000đ có kết quả vượt 500.000đ. Ca `sort=price_asc` đúng thứ tự trên trang đầu. |
| Hoạt chất, vấn đề da và phủ định | PARTIAL | “serum niacinamide giảm thâm” trả một sản phẩm catalog 299.000đ. Intent nhận diện `fragrance` trong “không hương liệu”, nhưng đường kết quả chính chưa xác minh loại trừ hương liệu trên toàn bộ INCI. Mẫu nhỏ chưa đủ đo độ chính xác hoặc recall theo nhu cầu da. |
| Autocomplete và 0 kết quả | PASS | API và Playwright trả 5 ứng viên cho `niacinamide`. API trả 0 ứng viên cho truy vấn vô nghĩa. Trang kết quả chính báo chưa có kết quả khớp, với gợi ý tách riêng. Hai URL ảnh catalog bên ngoài trả 404 trong autocomplete, có xử lý ảnh dự phòng ở phía trình duyệt. |
| Trang chủ | PASS với khách vãng lai | Chrome/Playwright tải thẻ từ catalog và mở chi tiết lý do. Các nhánh cá nhân hóa theo hồ sơ hoặc lịch sử tài khoản chưa được kiểm thử E2E. |
| PDP, mua kèm và fallback | PASS cho ca kiểm tra | PDP 261 hiện 8 kem chống nắng, có lý do hoạt chất và nút mua khả dụng. Nút Đổi sản phẩm gọi HTTP 200. Khi cưỡng bức PHP client lỗi kết nối trong tiến trình local, PDP dùng cùng danh mục và đặt cờ degraded. API ID sai trả 400, ID không tồn tại trả 204, endpoint mua kèm trả 200. |
| ChromaDB và tồn kho | PARTIAL | Gọi trực tiếp nhánh Chroma local cho 261 trả 72 ứng viên. Kiểm thử đơn vị của partial xác nhận sản phẩm hết hàng vô hiệu hóa nút mua. Snapshot local có 0 bản ghi với `so_luong_ton_kho=0` hoặc `trang_thai_kho=het_hang`, nên chưa có ca PDP hết hàng E2E. |
| Độ trễ | PARTIAL | Sáu lượt tuần tự local qua HTTP cho autocomplete `niacinamide` mất 28–472 ms và PDP similar 261 mất 173–425 ms. Các trang kết quả kiểm tra mất 436–1.589 ms. Một lần intent cold vượt timeout 300 ms. Lần khởi tạo Chroma trong tiến trình Python mới mất khoảng 15,8 giây, gồm tải model từ cache. Các mẫu này chưa đủ để kết luận p95 hay SLA. |
| Kiểm thử hồi quy backend | PASS | PHP 423 ca ở 10 bộ test mục tiêu. Python 402 ca PASS, 19 SKIP và 42 subtest PASS khi chạy các bộ search, homepage và hồi quy chatbot. Các ca skip thuộc phần tích hợp có điều kiện. |
| Cá nhân hóa và chất lượng tư vấn SYNA | BLOCKED | Playwright mở được ô hỏi SYNA trên PDP ở chế độ khách. Chưa có phiên kiểm thử local được xác nhận có hồ sơ da phù hợp để kiểm thử cá nhân hóa hoặc chất lượng câu trả lời theo hồ sơ. |
| Tính ngân sách trước bản vá | FAIL trước sửa, PASS sau sửa ở local | Ca “da dầu mụn dưới 500 nghìn” trên baseline từng hiển thị 524.000đ và 620.000đ. Ca truy vấn ngắn từng trả 0 khi biểu thức giá bị dùng như từ khóa. |

Chạy lại Python từ gốc repo bằng `python -m pytest ai-service-flask/tests/search_service ai-service-flask/tests/home_service ai-service-flask/tests/test_chat_regressions.py ai-service-flask/tests/test_chat_response_cache.py -q`. Các test PHP tương ứng nằm trong `backend/tests/unit`, gồm `SearchSuggestTest.php`, `SearchRankingTest.php`, `SearchMoreTest.php`, `SearchFallbackTest.php`, `SimilarProductsTest.php`, `CatalogFilterTest.php`, `HomeCardReasonTest.php`, `HomeReasonDetailTest.php`, `HomeWhyFitCopyTest.php` và `SearchOpsClientTest.php`.
