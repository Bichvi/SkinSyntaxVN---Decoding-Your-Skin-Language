# Rà soát báo cáo và slide SkinSyntaxVN — 18/12/2026

**Bản chính do người dùng xác nhận:** Google Docs 5 chương, bản truy cập được là [Copy of KLTN_BaoCao_VuBichVi_LamNguyenMyNgoc_5Chuong1](https://docs.google.com/document/d/1YkCTFH0heOTme8W1AR3G7JOASQIwm9XmfnoZoEKXiig/edit), sửa lần cuối 10/12/2026 theo metadata. Đã đọc 6.850 đoạn, gồm nội dung bảng do connector trả về. Số mục dưới đây theo bản này; không dùng số chương của Word 8 chương.

**Slide đối chiếu:** `report/khoa-luan/Slide_BaoVe/SkinSyntaxVN_BaoVe_20slide_v2.pptx` (20 slide, kể cả speaker notes), `LoiThuyetTrinh_15phut_v2.md` và các file `Nhap_slide4_v1.pptx`, `Nhap_slide7_v4.pptx`, `Nhap_slide9_v1.pptx`, `Nhap_slide11_v1.pptx`. Chưa có bằng chứng các slide nháp đã được ghép vào một bản thuyết trình cuối.

**Code đối chiếu:** nhánh `syna_10_11`, HEAD `e6ecf69a4082798a55d33db397dbfd2bdf5cb9d7`, gồm nội dung working tree chưa commit. GitNexus đã index thành công HEAD này ngày 18/12/2026; có giới hạn phân giải và cắt bớt execution flows, nên mọi kết luận quan trọng đều đối chiếu trực tiếp file. Không sửa báo cáo, slide hay code ứng dụng; không chạy lại test, gọi LLM, đặt đơn hoặc kiểm tra production. Đây là audit nội dung, không xác nhận bố cục ảnh/sơ đồ từng trang.

## Những điểm cần sửa

### 01. Tên đề tài trên slide bìa khác bản báo cáo chính

- **Vị trí:** bìa Google Docs; slide 1 của bản 20slide_v2 và các bản bìa cũ.
- **Hiện tại:** báo cáo dùng “Phát triển nền tảng thương mại điện tử mỹ phẩm đa phương thức ứng dụng AI Agent và Agentic GraphRAG trong sáng tạo nội dung quảng cáo, livestream và tư vấn chu trình dưỡng da”. Slide dùng tên cũ bắt đầu “Xây dựng website thương mại điện tử mỹ phẩm tích hợp gợi ý cá nhân hóa…”. Bản tiếng Anh cũng khác.
- **Cần sửa:** đồng bộ nguyên tên đề tài được duyệt trên bìa, tiếng Anh và lời mở đầu. Lấy tên trong bản báo cáo chính làm mốc cho lượt đồng bộ, trừ khi nhóm có quyết định tên khác.

### 02. Các bảng RAGAS vẫn dùng kết quả chấm thiếu mẫu

- **Vị trí:** mục 4.6.1, Bảng 4.11, 4.12, 4.13 và nhận xét cuối mục; slide 9, 13, 16; slide nháp `Nhap_slide9_v1`; lời thuyết trình/notes nhắc Faithfulness.
- **Bằng chứng:** `ai-service-flask/report/ragas-benchmark/run-20261126-normalized/stage_b.json`, khóa `aggregate`: cả ba cấu hình đều có `n_valid=30`, `n_nan=0` cho ba metric dưới đây; tổng 90 mẫu. `summary.md` cùng thư mục ghi ngày 12/12/2026.

| Chỉ số | Semantic hiện có → mới | Hybrid RRF hiện có → mới | Hybrid rerank hiện có → mới |
|---|---|---|---|
| Faithfulness | 0,648 → 0,648 | 0,681 → 0,663 | 0,704 → 0,683 |
| Answer Relevancy | 0,637 → 0,682 | 0,553 → 0,595 | 0,581 → 0,628 |
| Context Precision | 0,593 → 0,629 | 0,592 → 0,604 | 0,472 → 0,621 |

- **Cần sửa:** dùng 30/30 cho từng cấu hình ở các bảng này; bỏ nhận định hiện hành “chỉ 18 đến 21 trên 30 ca được chấm”. Viết lại nhận xét Context Precision: rerank không còn thấp nhất; RRF là thấp nhất trong ba giá trị mới. Hit@5, Precision@5, Recall@10, MRR@10, nDCG@10 và độ trễ truy xuất vẫn khớp artifact, không cần thay theo suy đoán.
- **Lưu ý:** đây là kết quả benchmark đã lưu, không phải phép đo mới của code ngày 18/12.

### 03. Kết quả Graph Tool trên slide bỏ mất điều kiện retry và độ ổn định khi chạy liên tục

- **Vị trí:** slide 13, speaker notes; đối chiếu mục 4.6.1, Bảng 4.16 của Google Docs.
- **Hiện tại:** slide nhấn 31/32 đạt và 32/32 định tuyến đúng. Báo cáo đã ghi rõ: cách ly lần đầu 28/32; retry sau 11 giây 31/32; chạy liên tục chỉ 11/32 và 12/32 do Circuit Breaker.
- **Cần sửa:** ghi ngay điều kiện “31/32 sau retry có chờ trong lượt chạy cách ly”. Bổ sung ngắn giới hạn khi chạy liên tục, hoặc đặt số đó ở backup slide. Phân biệt **định tuyến đúng** với **đạt toàn bộ ràng buộc**; không dùng 32/32 để thay cho tỷ lệ thành công toàn luồng.

### 04. Mô tả quét nhãn nói thay INCI đọc được bằng INCI catalog, khác code hiện tại

- **Vị trí:** mục 4.3.3, bước 6, đoạn bắt đầu ở document index 204956; đối chiếu Hình 4.10.
- **Hiện tại:** báo cáo viết khi đủ khớp thì dùng thành phần chuẩn của cửa hàng thay cho chữ đọc từ ảnh.
- **Code:** `ai-service-flask/label_service/service.py:407` gọi `shop_match.identify`; nhánh matched ở khoảng dòng 419–433 chỉ xác định sản phẩm/dung tích và cập nhật tên/loại. Comment ghi rõ không thay chữ đã chép hoặc phần khách vừa sửa. Danh sách `pairs` dùng phân tích vẫn lấy từ ảnh/văn bản nhập.
- **Cần sửa:** mô tả shop matching là xác định món hàng và biến thể để hiển thị/hành động mua; giữ nguyên danh sách thành phần người dùng đã cung cấp để phân tích. Đây là khác biệt hành vi cần sửa trước.

### 05. Đặc tả quét nhãn thiếu chọn biến thể, trạng thái mơ hồ và hành động mua hàng

- **Vị trí:** UC07 mục 3.5.3; quy trình 3.2.6; mục 4.3.3; giao diện liên quan.
- **Code:** `label_service/service.py:407`, `shop_match.py`; `frontend/public/assets/js/ai-chat-label-scan.js:156`, `:195`.
- **Hiện đã có:** `matched`, `ambiguous`, `none`; chọn dòng sản phẩm/dung tích; năm hành động “Nhận routine với sản phẩm này”, “Mua ngay”, “Hỏi chi tiết sản phẩm”, “Thêm vào giỏ”, “Gợi ý sản phẩm cùng loại”. Nhánh chưa chọn trong ambiguous chưa hiện các hành động này; thao tác mua còn chịu điều kiện đăng nhập/vai trò/tồn kho.
- **Cần sửa:** thêm alternate flow cho trường hợp cần khách chọn món, biến thể và trường hợp shop không bán; bổ sung bước chuyển sang mua trong chat. Không mô tả mọi sản phẩm thay thế đều chỉ xuất hiện khi có xung đột cao: code còn có gợi ý cùng công dụng/công thức.

### 06. Kiến trúc và use case chưa có service Syna hỏi đáp livestream mới

- **Vị trí:** mục 3.11.1–3.11.3, Bảng 3.60; UC21 mục 3.5.10; phần mô tả hiện thực; slide 6 và slide công nghệ nháp.
- **Code:** `live-syna-service/README.md`; `live-syna-service/live_syna/routes.py:79`; `backend/app/services/LiveSynaAiClient.php:24`; `LiveController.php:1378`; `frontend/public/assets/js/live-commerce.js:431`.
- **Hiện đã có:** Flask riêng, `POST /api/live/syna/answer`, token `LIVE_SYNA_SERVICE_TOKEN`, cổng 5004; PHP gửi câu hỏi cùng sản phẩm phiên live. Service này tách khỏi chatbot chính. UI có hỏi `@Syna`, trạng thái xử lý, chuyển câu cho nhân viên khi cần và nút “Hỏi chatbot Syna” mở widget.
- **Cần sửa:** thêm container và đường gọi PHP → live Syna; thêm luồng hỏi đáp/handoff vào live. Phân biệt rõ Syna chat, Syna hỏi đáp live và pipeline KOC tạo video. Không gộp hỏi đáp live mới vào `ai-service-flask` hoặc Voice Agent.

### 07. Không được suy từ code service live sang đã triển khai production đầy đủ

- **Vị trí:** mục 3.11.3; câu “image được build trên CI, server chỉ pull image đã kiểm thử” và phạm vi trình bày trên slide triển khai.
- **Bằng chứng:** `docker-compose.yml:192` đã có live-syna-service, nhưng nhóm image trong `.github/workflows/production-release.yml`, `scripts/deploy.sh:155`, `docker-compose.images.prod.yml` và `scripts/validate_production_compose.py:11` chưa đưa service mới vào chuỗi image bất biến. `update_live_syna_service.md` ghi rõ phần production còn lại.
- **Cần sửa:** ghi phạm vi “đã có code và kiểm thử local” cho service này; đánh dấu việc tích hợp production còn lại. Không khẳng định mọi chức năng của nhánh hiện tại đã chạy trên website public chỉ từ Compose.

### 08. Thiếu chức năng admin quản trị quy tắc xung đột và collection mới

- **Vị trí:** danh sách/đặc tả use case quản trị, sitemap admin, mục 3.10.1 MongoDB và phần hiện thực kiểm tra thành phần; slide 4, 8 có số luật cố định.
- **Code:** `backend/app/controllers/AdminConflictRuleController.php:10`; `frontend/views/admin/conflict_rules.php`; `ai-service-flask/conflict_rules_service/routes.py:82`; `graph_sync/custom_rules.py:15`; `graph_sync/conflicts.py:167`; `graph_sync/conflict_apply.py:40`.
- **Hiện đã có:** admin thêm/sửa/xóa/bật tắt luật tùy chỉnh; luật được lưu ở `conflict_rules_custom`, ghép với YAML nền, áp dụng sang Neo4j và làm mới cache.
- **Cần sửa:** bổ sung chức năng, quyền admin và CSRF, collection cùng các trường luật. “11 luật/55 cặp” chỉ nên ghi là số nền của snapshot đánh giá, không phải giới hạn cố định sau khi admin bổ sung luật. Chưa đọc database thật nên không công bố số luật đang bật hiện tại.

### 09. Sơ đồ định tuyến thiếu nhánh an toàn mới của KNOWLEDGE

- **Vị trí:** mục 4.3.2, đoạn định tuyến và Hình 4.7; slide 8 xếp KNOWLEDGE luôn vào RAG.
- **Code:** `ai-service-flask/agent_graph/graph.py:881`; `agent_graph/safety.py:71`, `:112`.
- **Hiện tại:** câu KNOWLEDGE có tín hiệu an toàn có thể được chuyển sang ADVISE/agent để nhận safety notes từ lịch sử: mang thai/cho con bú, kích ứng, hoạt chất cần tránh và xung đột. Câu kiến thức thường mới giữ luồng legacy.
- **Cần sửa:** thêm một nhánh ngoại lệ và mô tả safety notes; không ghi mọi câu kiến thức đều chỉ đi RAG. Không cần đổi con số 10 nhãn chỉ vì có bước đổi tuyến này.

### 10. Đặc tả thanh toán còn chỉ COD và QR dù code đã nối VNPay

- **Vị trí:** mục 3.2.2–3.2.3 và UC17 mục 3.5.8. Trong khi mục 3.11 đã nhắc VNPay.
- **Code:** `HomeController.php:6408`, `:6424`, `:6645`; `backend/public/index.php:464`; `HoaDon.php:855`, `:960`; `agent_graph/router.py:40`.
- **Cần sửa:** thêm nhánh VNPay: điều kiện cấu hình, chuyển cổng, return/IPN, thanh toán lại, thất bại/hủy/quá hạn. Phân biệt thời hạn VNPay 15 phút với QR 24 giờ. Ghi rõ trường hợp hàng từ mascot live ẩn/chặn VNPay theo code, không áp mô tả VNPay cho mọi đơn. Đây là xác nhận có luồng trong code, chưa phải xác nhận thanh toán tiền thật production.

### 11. Đang gộp chế độ duyệt kịch bản với việc xuất bản video

- **Vị trí:** mục 3.2.4, đoạn document index 81488: chế độ thủ công được mô tả luôn cần chọn liên kết và xác nhận xuất bản sau dựng.
- **Code:** `ai-idol-service/tasks.py:108` gọi `publish_product_video_task` và `auto_publish_video` cho job product_video thành công; `core/publications.py:154` không dùng approval_mode làm cổng chờ xuất bản. Điều kiện purpose, clip hợp lệ, ẩn video và publication đã tồn tại vẫn được kiểm tra.
- **Cần sửa:** tách hai khái niệm: AUTO/MANUAL quyết định bước duyệt **kịch bản**; sau khi đã duyệt và dựng xong, video sản phẩm đủ điều kiện có thể được tự gắn trang sản phẩm. UC43.3 vẫn hợp lệ cho thao tác quản lý xuất bản bằng tay, nhưng không phải bước bắt buộc cho mọi job MANUAL.

### 12. Slide nói chưa bật rerank mặc định, nhưng cấu hình Compose đã bật cho Search Service

- **Vị trí:** slide 9 và lời thuyết trình/notes; đối chiếu mục 4.3.1 trong báo cáo vốn đã ghi điều kiện cấu hình.
- **Code:** `docker-compose.yml:166` mặc định `SEARCH_RERANK_ENABLED=true`, top 10, budget 400 ms; `search_service/service.py:270` áp dụng khi bật. Giá trị mặc định thuần Python khác Compose; biến môi trường triển khai có thể override.
- **Cần sửa:** phân biệt rerank toàn bộ trong benchmark (5,28 giây) với rerank giới hạn top-N và ngân sách khi phục vụ tìm kiếm. Không kết luận “reranker không bật khi vận hành” cho toàn hệ thống. Nếu mô tả công thức RRF, phải ghi nhánh/cấu hình: code có cả alpha 0,5 ở entrypoint cũ và alpha 0,6 ở retrieval/benchmark.

### 13. Slide công nghệ nháp ghi nhầm embedding và thiếu giới hạn cấu hình

- **Vị trí:** `Nhap_slide4_v1.pptx`, khối Backend AI ghi “Embedding đa ngôn ngữ (MiniLM)”.
- **Code:** `chatbot_service/model_config.py:4` và `Dockerfile.ai`: embedding là `sentence-transformers/static-similarity-mrl-multilingual-v1`; MiniLM nằm trong tên cross-encoder reranker.
- **Cần sửa:** tách tên embedding với reranker. Trên cùng slide, đánh dấu RTMP YouTube/TikTok/Facebook là khả năng tích hợp/cấu hình, không phải bằng chứng mọi nền tảng đã được thử nghiệm. “CI mỗi lần push” cũng cần ghi đúng phạm vi nhánh: `ci.yml` và production workflow không chạy giống nhau trên mọi nhánh.

### 14. Số liệu kiểm thử ở slide và báo cáo dùng phạm vi khác nhau

- **Vị trí:** slide 15, 16 và notes; đối chiếu mục 4.5, Bảng 4.2–4.4.
- **Hiện tại:** slide đưa 488/490 testcase, 868/869 lượt, 633 và 890 pytest, 8/8 bước E2E, còn bản báo cáo chính ghi rõ tám script thành phần và nhiều luồng chưa có bằng chứng tích hợp. Đây là các đơn vị và snapshot khác nhau.
- **Cần sửa:** lập một bảng truy vết nhỏ: bộ test, ngày/commit, môi trường, thành phần hay tích hợp, số ca chạy/đạt/lỗi/bỏ qua và artifact. Giữ kết quả cũ dưới dạng lịch sử khi có nguồn; không gọi tất cả là kết quả của code hiện tại. Không cộng testcase, assertion, bước E2E và subtest thành một tổng.
- **Giới hạn audit:** chưa chạy lại suite nên không xác nhận các lỗi “2 ca không đạt” vẫn còn, hoặc đã hết, ở HEAD hiện tại. Với code sau 10/12 cần bổ sung bằng chứng cho live Syna, luật admin và an toàn chatbot.

### 15. Slide 14 gán kết quả 93,3% cho cả vòng kiểm duyệt, chưa đúng phạm vi thực nghiệm

- **Vị trí:** slide 14 và speaker notes/lời thuyết trình.
- **Bằng chứng:** `report/ai-idol-multiagent-eval/RESULTS.md`: B2 là đầu ra sau agent Biên tập; 28/30 không lỗi theo kiểm tra tất định. Đây không phải tỷ lệ thành công toàn pipeline tạo video hay sau toàn bộ vòng repair production. Kiểm duyệt nghiêm ngặt chỉ có A 11, B1 13, B2 11 mẫu; chấm người chưa thực hiện.
- **Cần sửa:** ghi “28/30 kịch bản B2 không có lỗi theo bộ kiểm tra tất định”. Thêm mẫu số 3/11, 4/13, 7/11 cho hàng strict. Bản 5 chương hiện chưa trình bày thực nghiệm Script Council này ở mục 4.6: nếu giữ slide 14, cần bổ sung một mục/bảng ngắn hoặc phụ lục để có nguồn đối chiếu cùng phương pháp và giới hạn.

### 16. Lời nói tuyệt đối trên slide vượt bằng chứng của code và thực nghiệm

- **Vị trí:** notes slide 8 “khách thấy chậm hơn, không thấy lỗi”; slide 16/19 và lời thuyết trình “KOC … không nói sai”.
- **Code/bằng chứng:** `agent_graph/routes.py:378`, `:419` vẫn có SSE error khi không còn đường xử lý; thực nghiệm B2 vẫn có 2/30 kịch bản có lỗi tất định và chỉ 7/11 đạt strict trong số được chấm.
- **Cần sửa:** dùng “có cơ chế dự phòng khi một nhà cung cấp lỗi; khi không xử lý được sẽ thông báo” và “giảm rủi ro sai thông tin bằng kiểm duyệt nhiều lớp”. Nguyên tắc thiết kế có thể giữ, nhưng không trình bày như bảo đảm đo được 100%.

### 17. Kết luận còn câu cũ về khảo sát dù mục đánh giá đã có 64 người dùng thử

- **Vị trí:** mục 5.2, đoạn document index 226682: “khảo sát hiện tại phản ánh nhu cầu, chưa đánh giá hiệu quả sau sử dụng”.
- **Đối chiếu:** mục 4.6.2 đã khảo sát sau dùng thử 64 người, 57/64 hài lòng, điểm 4,27/5.
- **Cần sửa:** “Khảo sát sau dùng thử phản ánh cảm nhận chủ quan của mẫu 64 người; chưa đo hiệu quả vận hành dài hạn, tiết kiệm chi phí hoặc tăng doanh thu.” Không cần bổ sung lại khảo sát từ đầu.

## Những điểm không nên sửa theo nhận định cũ

- **Không dùng số 46 use case/84 đặc tả của Word 8 chương để kết luận slide 82 sai.** Bản 5 chương đã đổi sơ đồ/mã: KOC là UC43; Word cũ từng dùng UC44. Nếu thêm chức năng admin luật mới thì cập nhật phạm vi và đếm lại trong chính bộ tài liệu 5 chương, không trộn hai hệ mã.
- Bản 5 chương đã có kết quả RAG tốt hơn lần đầu, khảo sát hài lòng 64 người, triển khai EC2 và CI dùng `ci.yml`/`production-release.yml`. Những câu “chưa có khảo sát”, “deploy chỉ SSH/SCP thành phần gợi ý” xuất hiện ở Word cũ, không phải kết luận về bản nộp chính.
- 10 nhãn intent, 11 agent tools, OTP trước khi tạo đơn thật, cùng các kết quả retrieval Hit@5/MRR/Precision đã nêu vẫn có cơ sở. Cần sửa điều kiện và số đo bị ảnh hưởng, không viết lại toàn bộ bài.

## Thứ tự cập nhật đề nghị

1. Đồng bộ bìa và ba bảng RAGAS, cập nhật các slide/notes dùng cùng số liệu.
2. Sửa hành vi quét nhãn, nhánh VNPay và phân biệt duyệt kịch bản với xuất bản.
3. Bổ sung live Syna riêng, admin luật xung đột và nhánh an toàn; cập nhật sơ đồ/collection liên quan.
4. Đồng bộ điều kiện Graph Tool, phạm vi Script Council, kiểm thử và câu kết luận khảo sát.
5. Ghép slide nháp vào một bản cuối, rồi kiểm tra lại số slide, số bảng/hình và lời thuyết trình theo bản đó.

**Thay đổi của lượt rà soát:** chỉ tạo báo cáo audit này và script/nội dung trích xuất tạm trong `tmp/thesis_audit_20261218/`. Không thay đổi code ứng dụng, Word, PowerPoint hay Google Docs; không commit/push.
