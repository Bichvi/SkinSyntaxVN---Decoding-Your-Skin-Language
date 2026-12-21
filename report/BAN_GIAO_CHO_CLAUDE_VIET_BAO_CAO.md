# Bàn giao cho Claude: tiếp tục viết và hoàn thiện báo cáo SkinSyntaxVN

## 1. Tài liệu chính và mục tiêu

Bản người dùng xác nhận để nộp là [Google Docs 5 chương — Copy of KLTN_BaoCao_VuBichVi_LamNguyenMyNgoc_5Chuong1](https://docs.google.com/document/d/1YkCTFH0heOTme8W1AR3G7JOASQIwm9XmfnoZoEKXiig/edit). Đọc lại nội dung trực tiếp trước khi sửa vì chủ tài liệu có thể đã cập nhật thêm sau lượt chỉnh trước.

Mục tiêu bàn giao: hoàn thiện cách viết học thuật, đồng bộ báo cáo với hành vi thực tế của code, phương pháp đánh giá và slide. Giữ cấu trúc 5 chương và hệ mã của bản này; kiểm tra các bổ sung xuyên suốt yêu cầu, use case, kiến trúc, hiện thực, thực nghiệm và kết luận.

Tên đề tài trong bản Docs ở lần rà soát: “Phát triển nền tảng thương mại điện tử mỹ phẩm đa phương thức ứng dụng AI Agent và Agentic GraphRAG trong sáng tạo nội dung quảng cáo, livestream và tư vấn chu trình dưỡng da”. Kiểm tra lại bìa hiện tại và tên đã được duyệt trước khi đồng bộ tiếng Việt/Anh sang slide.

Không lấy `report/khoa-luan/KLTN_BaoCao_8Chuong.docx` làm bản chính. Không lấy số chương, số use case hoặc mã KOC của bản Word cũ ghép vào bản Docs 5 chương.

## 2. Nguồn cần đọc theo thứ tự

1. Google Docs hiện tại: nguồn cho cấu trúc và nội dung báo cáo đang sử dụng.
2. `report/NHAT_KY_CAP_NHAT_DOCS_RAGAS_VA_CODE.md`: danh sách nội dung đã sửa trực tiếp, có link đến 22 mục trong Docs.
3. Kết quả RAGAS và code tương ứng tại mục 3–5 bên dưới: nguồn số liệu và hành vi hệ thống.
4. `report/DE_XUAT_CAP_NHAT_RAGAS_3_SEED_2026-12-18.md`: phương pháp, số đầy đủ trước làm tròn, đoạn diễn giải và danh sách slide cần sửa. Câu mở đầu “chưa chỉnh Google Docs” là trạng thái trước đây; Docs đã được sửa sau đó.
5. `report/RA_SOAT_BAO_CAO_SLIDE_2026-12-18.md`: audit 17 vấn đề ban đầu. Nội dung “chưa sửa”, số Faithfulness một lượt và danh sách việc cần làm trong file này là lịch sử; dùng nhật ký và kết quả 3 seed để xác định trạng thái sau cùng.

Các file bàn giao/audit này ở workspace local; không nằm trong commit RAGAS vừa push. Nếu Claude làm ở máy khác, cần gửi kèm chúng. Không suy rằng Claude đọc được file local chỉ từ link GitHub.

## 3. Trạng thái Git và phạm vi bằng chứng

- Repo: [Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language](https://github.com/Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language).
- Nhánh RAGAS đã push: [`codex/ragas-three-seeds`](https://github.com/Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language/tree/codex/ragas-three-seeds).
- Commit: [`8be9b9e9cba4a985f536f61777e2066987462d7f`](https://github.com/Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language/commit/8be9b9e9cba4a985f536f61777e2066987462d7f).
- Commit gồm đúng 15 file: 2 script, 2 file test, 9 file theo 3 seed và 2 file tổng hợp.
- Nhánh riêng tạo từ `origin/syna_10_11` ở `b58312162736688ae988dbd9c7ab90ea535f16c2`; chưa merge vào `syna_10_11`.
- Workspace chính vẫn ở `syna_10_11`, HEAD `e6ecf69a4082798a55d33db397dbfd2bdf5cb9d7`, có nhiều thay đổi chưa commit. Audit code trước đó bao gồm cả working tree này. Một clone chỉ có nhánh RAGAS sẽ không chứa toàn bộ hành vi mới được mô tả trong báo cáo.
- Ba commit local chưa được push trong lượt RAGAS: `df6a721d` (chatbot grounding/safety), `e9227cba` (test tải luật YAML), `e6ecf69a` (admin quản lý luật). Các thay đổi chưa commit khác cũng được giữ nguyên.
- Ba file kết quả lượt gốc `stage_b.json`, `stage_b_cache.json`, `summary.md` ngay dưới thư mục run vẫn modified ở workspace chính và **không nằm trong commit 8be9b9e9**. Answer Relevancy/Context Precision dưới đây lấy từ bản local đã đối chiếu và được ghi vào Docs; không lấy bản cũ trên remote để tự ghi đè ngược.

## 4. RAGAS: số liệu đã chốt và cách diễn giải

Thư mục run: `ai-service-flask/report/ragas-benchmark/run-20261126-normalized/`.

### Thiết kế phép đo

- Cùng 30 câu hỏi, ba cấu hình `semantic`, `hybrid_rrf`, `hybrid_rerank`: tổng 90 câu trả lời/ngữ cảnh cố định ở `stage_a.json`.
- Chỉ Faithfulness được chấm qua seed giám khảo `42`, `123`, `2026`, với `gemini-3.5-flash-lite`, temperature 0.
- Mỗi seed có 90/90 điểm hợp lệ; mỗi cấu hình có 30/30 điểm trong mỗi seed; tổng 270/270, không còn NaN.
- Không sinh lại câu trả lời chatbot. 270 là số lượt chấm, không phải 270 câu hỏi độc lập. Seed ở đây khảo sát dao động của giám khảo, chưa đo dao động của bộ sinh câu trả lời.
- Báo cáo trung bình và **độ lệch chuẩn mẫu của ba điểm trung bình theo seed**. Đây không phải độ lệch chuẩn giữa 30 câu hỏi và không phải CI 95%.
- Answer Relevancy và Context Precision thuộc lượt chấm gốc đủ 30/30 mỗi cấu hình; chưa đánh giá lại qua ba seed.
- Các mẫu thiếu đã được chạy tiếp từ cache; không sửa tay điểm. Giữ đúng model và phương pháp đã lưu trong artifact.

### Bảng số liệu dùng trong báo cáo

| Độ đo | Semantic | Hybrid RRF | Hybrid rerank |
|---|---:|---:|---:|
| Faithfulness, mean ± sample SD qua 3 seed | **0,626 ± 0,011** | **0,669 ± 0,024** | **0,698 ± 0,002** |
| Answer Relevancy, lượt gốc | 0,682 | 0,595 | 0,628 |
| Context Precision, lượt gốc | 0,629 | 0,604 | 0,621 |
| Hit@5 | 0,667 | 0,700 | 0,733 |
| MRR@10 | 0,541 | 0,641 | 0,555 |
| nDCG@10 | 0,357 | 0,409 | 0,411 |
| Precision@5 | 0,353 | 0,400 | 0,447 |
| Recall@10 | 0,340 | 0,367 | 0,397 |
| Độ trễ truy xuất trung bình, giây/câu hỏi | 0,02 | 0,08 | 5,28 |

| Seed giám khảo | Semantic | Hybrid RRF | Hybrid rerank |
|---|---:|---:|---:|
| 42 | 0,623 | 0,642 | 0,701 |
| 123 | 0,617 | 0,688 | 0,696 |
| 2026 | 0,639 | 0,678 | 0,697 |

Điểm Faithfulness trung bình đầy đủ: `0.6261994965723036`, `0.6693138288726524`, `0.6979490426059054`. SD tương ứng: `0.011184554103580492`, `0.0242810970302626`, `0.0024558185214640297`. Làm tròn ở bước trình bày cuối.

### Bootstrap và giới hạn kết luận

Đã tính percentile bootstrap 10.000 lần lấy mẫu lại theo câu hỏi, bootstrap seed 42. So sánh ghép cặp dùng cùng chỉ số câu hỏi cho hai cấu hình. Đây là phép lấy mẫu lại dữ liệu đã có, không phải 10.000 câu hỏi mới hay 10.000 lần gọi LLM.

| Chênh lệch RRF − Semantic | Trung bình | CI 95% |
|---|---:|---:|
| Hit@5 | +0,033 | [−0,067; 0,167] |
| Precision@5 | +0,047 | [−0,020; 0,120] |
| MRR@10 | +0,100 | [−0,002; 0,214] |
| nDCG@10 | +0,052 | [0,002; 0,104] |

Nhiều CI chứa 0; không viết mọi cải thiện đều có ý nghĩa thống kê. Chưa hiệu chỉnh so sánh nhiều độ đo. `P(≤0)` là tỷ lệ bootstrap có chênh lệch không dương, không gọi là p-value kiểm định đã hiệu chỉnh.

Diễn giải được phép: rerank có Faithfulness trung bình cao nhất trong phép thử này; RRF có MRR cao nhất và độ trễ thấp hơn rerank. Giữ giới hạn 30 câu hỏi, silver labels, giám khảo LLM và chưa có chấm chuyên gia. Không suy ra hiệu quả điều trị, doanh thu hoặc chất lượng toàn hệ thống từ riêng RAGAS.

### File và lệnh tái lập

- `scripts/eval_ragas_judge.py`: thêm seed, chọn metric và thư mục đầu ra riêng, giữ khả năng tiếp tục từ cache.
- `scripts/eval_ragas_seeds.py`: tổng hợp Faithfulness qua seed và bootstrap retrieval; chỉ dùng thư viện chuẩn, không gọi mạng.
- Mỗi `seed-42/`, `seed-123/`, `seed-2026/` có `stage_b.json`, `stage_b_cache.json`, `summary.md`.
- `seeds_summary.json`, `seeds_summary.md`: số liệu và bảng tổng hợp đã push.
- Runtime lượt chấm: RAGAS 0.4.4; langchain-google-genai 4.5.0; langchain-core 1.8.1.

Từ root repo, lệnh tổng hợp không gọi API:

```powershell
.venv/Scripts/python.exe -X utf8 ai-service-flask/scripts/eval_ragas_seeds.py --run-dir ai-service-flask/report/ragas-benchmark/run-20261126-normalized --seeds 42,123,2026 --bootstrap-seed 42 --n-boot 10000
```

Lệnh trên ghi lại file summary và ngày chạy. Muốn kiểm tra giữ nguyên artifact, chạy trên bản sao. Chỉ chạy lại giám khảo LLM nếu người dùng yêu cầu, vì có chi phí và có thể cho kết quả khác.

## 5. Những phần đã sửa trực tiếp trong Docs

Lượt cập nhật trước đã áp dụng 72 thay đổi văn bản/ô số liệu và thêm 2 dòng bảng. Readback khi đó xác nhận giữ 108 bảng, 163 hình, 182 heading. Đây là kết quả kiểm chứng của lượt cập nhật trước, không phải một lần đọc lại live trong lúc tạo bản bàn giao này.

| Nhóm nội dung | Mục đã sửa | Điều cần giữ khi viết lại |
|---|---|---|
| Yêu cầu chức năng | 1.4.1 | Thêm quản trị luật và hỏi @Syna trong live. |
| Thanh toán | 3.2.2–3.2.3; 3.3; 3.5.8/UC17 | COD, QR, VNPay; return/IPN, thất bại/hủy/thanh toán lại; VNPay 15 phút khác QR 24 giờ; giới hạn với hàng mascot live. |
| Quét nhãn | 3.2.6; 3.5.3/UC07; 4.3.3 | Giữ INCI từ ảnh/văn bản người dùng đã sửa; khớp catalog dùng nhận diện sản phẩm/biến thể. Có matched/ambiguous/none, chọn dung tích, hỏi tiếp và hành động mua theo điều kiện. |
| KOC/video | 3.2.4; 4.3.4 | AUTO/MANUAL là chế độ duyệt kịch bản. Video sản phẩm dựng xong đủ điều kiện vẫn có thể tự xuất bản; có trạng thái chờ can thiệp khi hết lượt sửa. |
| Live Syna | 3.5.10/UC21; 3.11.1–3.11.3; 4.3.4 | Service Flask riêng cổng 5004, hỏi @Syna, chuyển nhân viên, mở widget; phân biệt với chatbot chính và pipeline tạo video. |
| Quản trị luật | 3.4.2/Bảng 3.6; 3.10.1; 4.3.3 | Đã thêm UC46 và collection conflict_rules_custom; ghép luật tùy chỉnh với YAML nền, đồng bộ Neo4j/cache. |
| Kiến trúc/triển khai | 3.11; 4.1 | Bảng 3.60 thêm live-syna-service; phân biệt code/Compose local với tích hợp production và phạm vi CI thực tế. |
| Tìm kiếm/routing | 4.3.1–4.3.2 | Rerank phục vụ tìm kiếm có top-N/ngân sách; KNOWLEDGE có ngoại lệ chuyển ADVISE khi cần an toàn; lỗi cuối cùng vẫn có thông báo. |
| Kiểm thử/thực nghiệm | 4.5.1; 4.6.1 | Phân biệt test lịch sử với hiện tại; cập nhật Bảng 4.5, 4.11–4.13, chi tiết seed/bootstrap và giới hạn Script Council. |
| Giới hạn | 5.2 | Đã có khảo sát sau dùng thử 64 người; chưa đo tác động dài hạn/kinh doanh. Phân biệt chấm LLM, thử nghiệm mock và triển khai thực tế. |

Link đến từng mục cụ thể nằm trong `NHAT_KY_CAP_NHAT_DOCS_RAGAS_VA_CODE.md`. Chưa xác minh số trang sau phân trang; không tự bịa trang để báo người dùng.

### Nơi kiểm chứng hành vi trong code

| Chủ đề | File/nguồn đọc |
|---|---|
| Quét nhãn và sản phẩm/biến thể | `ai-service-flask/label_service/service.py`, `shop_match.py`; `frontend/public/assets/js/ai-chat-label-scan.js` |
| Luật tùy chỉnh | `backend/app/controllers/AdminConflictRuleController.php`; `frontend/views/admin/conflict_rules.php`; `ai-service-flask/conflict_rules_service/routes.py`; `graph_sync/custom_rules.py`, `conflicts.py`, `conflict_apply.py` |
| Hỏi đáp live | `live-syna-service/README.md`, `live_syna/routes.py`; `backend/app/services/LiveSynaAiClient.php`, `LiveSyna.php`, `LiveSynaResponder.php`; `backend/app/controllers/LiveController.php`; `frontend/public/assets/js/live-commerce.js` |
| Thanh toán | `backend/app/controllers/HomeController.php`; `backend/app/models/HoaDon.php`; `backend/public/index.php` |
| Kịch bản và xuất bản | `ai-idol-service/tasks.py`; `ai-idol-service/core/publications.py` |
| An toàn và xử lý lỗi chatbot | `ai-service-flask/agent_graph/graph.py`, `safety.py`, `routes.py` |
| Tìm kiếm | `docker-compose.yml`; `ai-service-flask/search_service/service.py`; `ai-service-flask/chatbot_service/model_config.py` |
| Phạm vi production | `.github/workflows/ci.yml`, `production-release.yml`; `docker-compose.images.prod.yml`; `scripts/deploy.sh`, `validate_production_compose.py`; `update_live_syna_service.md` |

Các đường dẫn rút gọn trong cùng ô tính theo thư mục đã chỉ rõ; kiểm tra code hiện tại và cấu hình môi trường trước khi trích dẫn hành vi. Số dòng có thể thay đổi.

## 6. Phần còn phải hoàn thiện và liệt kê cho người dùng

### Ưu tiên 1 — Báo cáo, hình và truy vết

1. Đọc lại Docs mới nhất; rà tính nhất quán giữa yêu cầu, quy trình, đặc tả, kiến trúc, hiện thực và kết luận ở các mục đã liệt kê.
2. Rà hình/sơ đồ: các hình cũ được giữ nguyên trong lần sửa Docs, chưa được vẽ lại. Tập trung kiến trúc live-syna-service; nhánh safety KNOWLEDGE → ADVISE; quét nhãn/biến thể; VNPay; luật tùy chỉnh; duyệt kịch bản/xuất bản.
3. Rà sự hiện diện của UC46 trong danh sách, sơ đồ và đặc tả cần thiết; đếm lại use case/đặc tả theo chính bản 5 chương. Không mặc định số 46/84 của Word cũ hoặc số 82 trên slide vẫn đúng.
4. Kiểm tra phần thực nghiệm Script Council đã đủ phương pháp, bảng kết quả và giới hạn để làm nguồn cho slide 14. Lượt trước đã thêm giải thích phạm vi; chưa mặc định đã có toàn bộ bảng/phụ lục cần thiết.
5. Xuất PDF để kiểm tra phân trang, mục lục, tham chiếu hình/bảng, ngắt bảng và chữ tràn. Lần chỉnh trước chỉ xác minh native Docs; chưa kiểm tra bố cục PDF từng trang.

### Ưu tiên 2 — Slide và lời thuyết trình

Chưa sửa file slide hoặc lời thuyết trình trong các lượt trước. Bộ được audit là `report/khoa-luan/Slide_BaoVe/SkinSyntaxVN_BaoVe_20slide_v2.pptx` và `LoiThuyetTrinh_15phut_v2.md`, cùng một số slide nháp. Chưa xác nhận bản nháp nào đã được ghép thành bản cuối. Số slide dưới đây theo bộ 20 slide này:

| Slide/nguồn | Việc cần đồng bộ |
|---|---|
| Slide 1 | Tên đề tài tiếng Việt/Anh theo bản được duyệt. |
| Slide 4, 6 và nháp công nghệ | Service live riêng; chức năng luật tùy chỉnh; embedding đúng là `sentence-transformers/static-similarity-mrl-multilingual-v1`. MiniLM là phần tên reranker, không phải embedding đang nêu. |
| Slide 8 | Ngoại lệ an toàn của KNOWLEDGE; số luật nền thuộc snapshot; bỏ khẳng định người dùng không bao giờ thấy lỗi. |
| Slide 9 | Faithfulness Semantic/RRF thành `0,626 ± 0,011` / `0,669 ± 0,024`; phân biệt benchmark rerank 5,28 giây với cấu hình phục vụ top 10/budget 400 ms. |
| Slide 13 | Đủ 3 cấu hình Faithfulness mới; Graph Tool 31/32 phải kèm điều kiện retry có chờ và chạy cách ly. |
| Slide 14 | 28/30 = 93,3% kịch bản B2 không lỗi tất định; không phải tỷ lệ thành công toàn pipeline hay toàn vòng repair. |
| Slide 15–16 | Gắn bộ test/ngày/commit/môi trường và đơn vị đếm; cập nhật Faithfulness RRF; không cộng testcase/assertion/subtest/bước E2E. |
| Slide 19 và notes | Bỏ bảo đảm “KOC không nói sai”; diễn đạt giảm rủi ro qua kiểm duyệt nhiều lớp. |
| Toàn bộ slide/notes | Đồng bộ phương pháp 3 seed, mẫu số, bảng/biểu đồ và lời thuyết trình; kiểm tra lại số slide sau khi ghép. |

### Ưu tiên 3 — Giữ đúng phạm vi các thực nghiệm khác

- **Graph Tool:** kết quả lịch sử được báo cáo là cách ly lần đầu 28/32, sau retry chờ 11 giây đạt 31/32; chạy liên tục 11/32 và 12/32 do Circuit Breaker. Định tuyến đúng 32/32 khác đạt toàn bộ ràng buộc. Đối chiếu nguồn gốc trước khi trích; chưa chạy lại thực nghiệm này.
- **Script Council:** nguồn `report/ai-idol-multiagent-eval/RESULTS.md`. B2 không lỗi tất định 28/30; strict pass A = 3/11, B1 = 4/13, B2 = 7/11. Không đổi mẫu số strict thành 30. So sánh judge mù A–B2: B2 thắng/hòa/thua 8/9/12 trên 29 cặp hợp lệ; chưa có bằng chứng B2 tốt hơn ở mọi tiêu chí. So B1–B2 mới tách riêng tác dụng Biên tập trưởng. Chưa chấm người, chưa chứng minh toàn pipeline video thành công 93,3%.
- **Khảo sát:** Docs đã có sau dùng thử 64 người, 57/64 hài lòng, điểm 4,27/5; giữ rõ đây là cảm nhận chủ quan của mẫu khảo sát, không suy ra doanh thu hoặc hiệu quả dài hạn.
- **Production:** có code/Compose không tự chứng minh đã triển khai công khai đầy đủ. Tại lần audit, live-syna-service còn thiếu trong chuỗi image/deploy production; cần đọc code mới nếu muốn thay đổi kết luận này.
- **Kiểm thử:** các số 488/490, 868/869, 633, 890 hoặc 8/8 E2E thuộc phạm vi/snapshot khác nhau; chỉ dùng khi truy được artifact và cách đếm. Không coi 12 test của script RAGAS là kiểm thử toàn hệ thống.

## 7. Kiểm chứng đã thực hiện khi push RAGAS

- Chạy pytest trên đúng worktree chuẩn bị push: **12 passed**.
- Kiểm tra đủ 270/270 điểm hữu hạn trong [0,1]; khóa case/config khớp 90 mẫu đầu vào; cache và điểm từng mẫu khớp nhau.
- Tính lại trung bình, sample SD, bootstrap 10.000 lần và đối chiếu bảng tổng hợp: khớp. Ngày hiển thị thuộc ngày tạo artifact; không đổi sang ngày viết báo cáo chỉ vì đọc lại.
- `git diff --cached --check`: pass. GitNexus `detect_changes(scope=all)` trên worktree RAGAS: đúng 15 file, 37 symbol, 0 flow được báo ảnh hưởng, risk low, không có cờ partial/truncated trong kết quả.
- Push thành công; SHA trên remote khớp commit nêu ở mục 3.
- Không chạy lại E2E, toàn bộ suite ứng dụng, khảo sát người dùng hoặc xác minh production trong lượt push.

## 8. Đầu ra mong muốn từ Claude

1. Nội dung báo cáo đã biên tập tại đúng các mục cần thiết, thống nhất thuật ngữ và số liệu.
2. Bảng liệt kê **mục/trang — nội dung cũ — nội dung mới — nguồn kiểm chứng — trạng thái**. Chỉ ghi số trang sau khi xác minh bản xuất cuối; trước đó dùng mục và heading link.
3. Danh sách sơ đồ/hình/slide còn phải sửa, tách rõ phần đã sửa văn bản với phần đã thay hình thực tế.
4. Liệt kê giới hạn/bằng chứng còn thiếu; không tự tạo kết quả test, chấm người, triển khai hoặc tài liệu tham khảo.
5. Nếu chỉ có GitHub, nêu rõ thiếu working tree ứng dụng mới và ba file lượt chấm gốc local; không kết luận các chức năng chưa tồn tại chỉ từ nhánh RAGAS.

## 9. Lời nhắn có thể gửi nguyên văn cho Claude

> Hãy đọc bản bàn giao này và Google Docs 5 chương được liên kết, rồi giúp tôi hoàn thiện báo cáo SkinSyntaxVN dựa trên code và bằng chứng hiện có. Docs đã được cập nhật số liệu RAGAS và nhiều hành vi code; ưu tiên rà lại, bổ sung truy vết và biên tập cho thống nhất. Faithfulness đã đủ 3 seed 42/123/2026, tổng 270 lượt chấm trên cùng 30 câu hỏi và 90 câu trả lời cố định. Answer Relevancy và Context Precision vẫn là lượt chấm gốc. Phân biệt nhánh RAGAS đã push với code ứng dụng và kết quả lượt gốc còn local. Đọc nhật ký để biết mục nào đã sửa, audit cũ để biết nguồn phát hiện, và liệt kê hình/slide/notes còn cần đồng bộ. Giữ cấu trúc 5 chương, không lấy Word 8 chương làm chuẩn. Mỗi thay đổi cần có mục/heading, nội dung sửa và nguồn kiểm chứng; chỉ báo số trang khi đã kiểm tra bản xuất cuối.
