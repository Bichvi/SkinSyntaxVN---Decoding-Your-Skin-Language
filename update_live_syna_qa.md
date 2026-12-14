# Nâng cấp hỏi đáp livestream và chat @Syna

Ngày làm: 12/12/2026, nhánh `syna_10_11`. Làm chồng lên các thay đổi đang có, rồi commit ngày 13/12/2026 theo mục "Đã commit" ở cuối file. Spec: `docs/superpowers/specs/2026-12-12-live-syna-qa-upgrade-design.md`. Plan: `docs/superpowers/plans/2026-12-12-live-syna-qa-upgrade.md`.

## Đã làm được gì

Khi khách hỏi `@syna` về sản phẩm có trong phiên live, các câu hỏi về giá, tồn kho, thành phần, danh sách sản phẩm, mua hàng và chào hỏi vẫn trả lời ngay bằng luật như cũ. Câu hỏi tự do như tư vấn, so sánh, "dùng buổi sáng được không", "có hợp da dầu không" được gửi qua một endpoint Flask riêng (`POST /api/live/syna/answer`). Endpoint này chỉ gọi LLM một lần và chỉ được dùng dữ liệu của các sản phẩm trong phiên.

Câu trả lời của AI phải qua bộ kiểm tra `LiveSynaGuard` mới được đăng lên chat. Bộ kiểm tra loại câu trả lời khi gặp một trong các lỗi sau:
- giá không khớp giá niêm yết hoặc giá live;
- nêu thương hiệu hoặc mã sản phẩm ngoài phiên;
- có số điện thoại, URL hoặc chuỗi số dài;
- dùng cụm từ kiểu y khoa ("chữa khỏi", "đặc trị"…);
- dài quá 600 ký tự.

Khi câu trả lời bị loại hoặc AI lỗi, Syna đăng câu dự phòng lấy từ danh mục. Câu trả lời hợp lệ được cache 10 phút theo phòng, câu hỏi và dữ liệu sản phẩm (gồm giá và tồn kho).

Khi khách hỏi sản phẩm ngoài phiên, Syna trả lời ngay "Tiếc quá, hôm nay phiên live chưa có …, nhưng bạn có thể hỏi thêm về sản phẩm này ở chatbot Syna góc phải màn hình nhé" kèm nút Hỏi chatbot Syna. Nút này mở widget với thẻ sản phẩm, câu "Bạn có phải đang muốn hỏi về sản phẩm này không?" và 3 nút chọn nhanh: xuất xứ, hợp da, routine.

Phần chat live có các thay đổi sau:
- **Cả phòng thấy trạng thái:** dòng "SYNA đang trả lời…" hiện dưới câu hỏi cho mọi người xem.
- **Trích dẫn kiểu Zalo/Messenger:** câu trả lời có nhãn "SYNA · Trợ lý AI" và khung trích dẫn ghi tên người hỏi, hiện tối đa 2 dòng câu hỏi. Bấm vào khung thì chat cuộn tới câu gốc và câu đó nháy nền.
- **Tab Hỏi đáp:** hiện thành thẻ hỏi và đáp, có nhãn Chờ trả lời, Đã trả lời hoặc Chờ nhân viên trả lời.

Nếu người hỏi đóng tab giữa chừng, server cứu câu hỏi. Trang xem live của streamer/moderator và trang Live Studio riêng (`r=live_studio`) gọi `rescue=1` cho câu đang chờ có tuổi từ 6 đến 120 giây. Server dùng claim nguyên tử nên mỗi câu chỉ được trả lời một lần, kể cả khi người hỏi và studio cùng gọi. Câu mà nhân viên đã trả lời thì không bị Syna trả lời thêm.

## File thay đổi

Tạo mới:
- `ai-service-flask/live_syna_service/__init__.py`, `prompt.py`, `service.py`, `routes.py`: blueprint Flask, prompt có thẻ `<cau_hoi_khach>` chống chèn lệnh, timeout 12 giây.
- `ai-service-flask/tests/live_syna_service/conftest.py`, `test_routes.py`, `test_service.py`: 17 test.
- `backend/app/services/LiveSynaAiClient.php`: gọi Flask; trả `null` khi lỗi; timeout được giới hạn trong khoảng 1 000 đến 25 000 ms.
- `backend/app/services/LiveSynaGuard.php`: kiểm tra câu trả lời của AI.
- `backend/app/services/LiveSynaResponder.php`: chọn đi luật, AI, cache hay câu "Tiếc quá"; nhận diện thương hiệu ngoài phiên.
- `backend/tests/unit/LiveSynaGuardTest.php`, `LiveSynaAiClientTest.php`, `LiveSynaResponderTest.php`, `LiveChatQaStateTest.php`.
- `e2e/live-syna-qa-fixture.php` (seed phòng live trên MongoDB cục bộ) và `e2e/live-syna-qa.e2e.cjs` (E2E HTTP bằng node fetch).
- Spec và plan trong `docs/superpowers/`.

Sửa (chỉ các đoạn của tính năng này; các file này còn thay đổi khác của công việc trước):
- `ai-service-flask/chatbot_service/chatbot_flask.py`: đăng ký `live_syna_bp` (6 dòng, bọc try/except như `home_bp`).
- `backend/app/controllers/LiveController.php`: `apiLiveChat`, `apiLiveSyna` (gọi responder; rescue cần quyền moderate/publish; trả chat theo viewer id của người gọi), `publicLiveChat` thêm trường trạng thái, trích dẫn và handoff.
- `backend/app/models/PhienLive.php`: `claimSyna` (chế độ thường và rescue, bỏ qua câu đã trả lời), `setAiState`, `markAnswered`, `getLichSuChat` thêm trường và lấy trả lời cho tab Hỏi đáp.
- `backend/app/models/SanPham.php`: `brandNames()` (bỏ các tên giả như Unknown, Khác, N/A).
- `backend/app/services/LiveSyna.php`: hằng `REDIRECT`, `GENERIC`, `replyFlags`, `canRescue`; chờ khóa phòng 35 giây; TTL hàng đợi và khóa người gửi 60 giây.
- `frontend/public/assets/js/live-commerce.js`: trích dẫn, nhãn Trợ lý AI, nút handoff, thẻ Hỏi đáp, trạng thái, vòng cứu câu hỏi.
- `frontend/views/live.php`: chỉ CSS.
- `frontend/views/live_studio.php`: chỉ thêm vòng cứu câu hỏi (65 dòng).
- `frontend/views/components/ai_chat_widget.php`: `openSynaChat(context)`, nút chọn nhanh `livepick:` theo id sản phẩm, chặn bấm lặp trong 60 giây.
- `backend/tests/unit/live_studio_contract_test.php`: dòng kiểm tra câu chuyển hướng nay đọc `LiveSyna::REDIRECT`.
- `.env.example`: thêm khóa cấu hình bên dưới.

Đợt vá lỗi tối 12/12, theo từng task trong plan `docs/superpowers/plans/2026-12-12-live-syna-qa-fixes.md`:
- Task 1: `backend/app/services/LiveSynaResponder.php`, `backend/tests/unit/LiveSynaResponderTest.php`.
- Task 2: `backend/app/services/LiveSyna.php` (`CHECKOUT_PATTERN`, `SHIPPING_PATTERN`), `backend/app/controllers/LiveController.php` (`liveSynaAnswer`), `LiveSynaResponder.php`, `backend/tests/unit/LiveSynaCustomerQuestionsTest.php`, `LiveSynaResponderTest.php`.
- Task 3: `backend/app/models/PhienLive.php` (`failPendingSyna`), `LiveController.php` (`apiLiveManage`), `backend/tests/unit/LiveChatQaStateTest.php`.
- Task 4: `frontend/public/assets/js/live-commerce.js`, `frontend/views/live.php`, `LiveChatQaStateTest.php`.
- Task 5: `LiveSyna.php` (`runWithoutQueue`, `redis_down`), `LiveController.php` (`apiLiveSyna`), `LiveChatQaStateTest.php`.
- Task 6: `ai-service-flask/chatbot_service/redis_store.py`, `ai-service-flask/shared/redis_store.py`, `ai-service-flask/shared/redis_kit/client.py` (docstring), `ai-service-flask/tests/test_redis_store_retry.py`, `ai-service-flask/tests/test_shared_redis_store_retry.py`, `update_redis_aof_recovery.md`, `update.md` (thêm 1 dòng).
- Task 7: `scripts/ensure_live_indexes.php`, `e2e/live-syna-qa.e2e.cjs`, `e2e/live-syna-qa-fixture.php`, `update_live_syna_qa.md`.
- Sửa `LiveBuyIntent` (sau review cuối): `backend/app/services/LiveBuyIntent.php`, `backend/tests/unit/LiveBuyIntentTest.php`, `backend/tests/unit/LiveSynaCustomerQuestionsTest.php` (2 ca `buy_fp_*`), `e2e/live-syna-qa.e2e.cjs` (ca BUYFP).
- Sửa M2: `LiveSynaResponder.php` (`aiOutage`, `source = 'staff'`), `LiveController.php` (`apiLiveSyna`: `$toStaff`, `ai_status = 'staff'`), `live-commerce.js` (thông báo `staff`), `LiveSynaResponderTest.php`, `LiveChatQaStateTest.php`, `e2e/live-syna-qa.e2e.cjs` (TC15).
- Plan: `docs/superpowers/plans/2026-12-12-live-syna-qa-fixes.md`.

## Khóa cấu hình mới (`.env.example`)

| Khóa | Mặc định | Ý nghĩa |
|---|---|---|
| `LIVE_SYNA_AI_ENABLED` | 1 | Tắt (0) thì @syna trả lời bằng luật như trước |
| `LIVE_SYNA_HANDOFF_ENABLED` | 1 | Câu "Tiếc quá…" và nút Hỏi chatbot Syna |
| `LIVE_SYNA_AI_ENDPOINT` | `http://127.0.0.1:5004/api/live/syna/answer` | Địa chỉ của `live-syna-service`; trong Docker là `http://live-syna-service:5004/api/live/syna/answer` |
| `LIVE_SYNA_AI_TIMEOUT_MS` | 14000 | Bị giới hạn trong khoảng 1000 đến 25000 |
| `LIVE_SYNA_AI_CONNECT_TIMEOUT_MS` | 1500 | |
| `LIVE_SYNA_LLM_BUDGET_S` | 12 | Thời gian tối đa của Flask cho một câu |

Xác thực PHP gọi `live-syna-service` dùng token riêng `LIVE_SYNA_SERVICE_TOKEN` (header `X-Internal-Token`); thiếu token thì AI của livestream tắt và @syna trả lời bằng luật. Từ 14/12/2026 không còn dùng `SEARCH_INTERNAL_TOKEN` và không còn suy địa chỉ từ `AI_CHAT_ENDPOINT`. Chi tiết ở `update_live_syna_service.md`.

## Kết quả kiểm tra TC01 đến TC41

Môi trường E2E:
- server fixture `php -S` cổng 18083 (AI thật qua Flask 5001) và 18084 (AI tắt), có `e2e/live-acceptance-fixture.php`;
- MongoDB cục bộ 127.0.0.1:27017, database `skinsyntax_live_test_synaqa1450`, đã xóa sau khi chạy;
- Redis tạm trong Docker ở cổng 6391, đã dừng;
- không chạm Atlas;
- tài khoản fixture `*@live.skinsyntax.test`.

Playwright chưa cài nên phần giao diện được kiểm bằng trình duyệt trong app. Chú thích cột Cách kiểm: U là unit/pytest, E là E2E HTTP, B là trình duyệt.

| TC | Nội dung | Kết quả | Cách kiểm và bằng chứng |
|---|---|---|---|
| TC01 | Chào Syna | PASS | E: trả lời ngay, không gọi AI |
| TC02 | Danh sách sản phẩm | PASS | E |
| TC03 | Giá sản phẩm ghim | PASS | E: giá niêm yết 520.000, giá live 439.000, tồn kho |
| TC04 | Tồn kho | PASS | U: `LiveSynaCustomerQuestionsTest` 16/0 ("sp ghim còn hàng k") |
| TC05 | Thành phần | PASS | U: `LiveSynaCustomerQuestionsTest` ("thành phần serum klairs") |
| TC06 | Mua hàng | PASS | E: thẻ mua chỉ người hỏi thấy |
| TC07 | Câu tự do 1 sản phẩm | PASS | E: câu AI 8,2 giây, đúng sản phẩm. Chiều 12/12 từng FAIL (lỗi L2); sau đợt vá tối chạy lại PASS, AI chỉ nêu Klairs |
| TC08 | So sánh trong phiên | PASS | E: so sánh Klairs và Some By Mi, giá live đúng |
| TC09 | Tư vấn chung | PASS | E: gợi ý trong số sản phẩm của phiên |
| TC10 | Sản phẩm ngoài phiên | PASS | E: "Tiếc quá, hôm nay phiên live chưa có Cosrx Advanced Snail…" kèm handoff, 0,25 giây |
| TC11 | Nhiều sản phẩm ngoài phiên | PASS | E: nêu 3 tên Cosrx |
| TC12 | Mở chatbot từ nút | PASS | B: widget hiện thẻ Cosrx, câu hỏi lại, 3 nút; chưa gọi chatbot trước khi bấm. Kết quả mong đợi mới từ 13/12/2026: nút chỉ mở chatbot, không truyền sản phẩm. Kiểm lại trên trình duyệt ngày 14/12/2026: PASS (hỏi Cosrx, widget mở trống, 0 thẻ sản phẩm, 0 `livepick`, nút "Chat với Syna" vẫn mở widget) |
| TC13 | Bấm nút nhanh | PASS | B: gửi "Xuất xứ của Cosrx Advanced Snail 96 Mucin Power Essence là ở đâu?" và chatbot trả lời. Từ 13/12/2026 ca này không còn áp dụng vì widget không còn nút nhanh theo sản phẩm; kiểm lại trên trình duyệt ngày 14/12/2026 xác nhận widget mở trống, không có nút nhanh |
| TC14 | Câu ngoài chủ đề | PASS | E: câu ngắn mời hỏi về sản phẩm trong phiên |
| TC15 | AI lỗi | PASS | E (server AI tắt): câu dự phòng từ danh mục. Sau quyết định M2 ngày 12/12, kết quả mong đợi đổi thành: `ai_status=staff`, không có câu trả lời của Syna, câu hỏi ở trạng thái failed. Lần chạy 8 PASS (3 607 ms) |
| TC16 | AI ghi sai giá | PASS | U: `rejects_wrong_price`, `f6_*` (199 000 đ, 199.000 đồng, 1,2 triệu) |
| TC17 | AI nêu thương hiệu ngoài phiên | PASS | U: `rejects_foreign_brand`, `f2_normal_brand_still_rejected` |
| TC18 | AI trả mã ngoài phiên | PASS | U: `rejects_foreign_id` |
| TC19 | Cache | PASS | U: `cache_hit` |
| TC20 | Cache mất hiệu lực khi đổi giá | PASS | U: `cache_invalidates_on_price` |
| TC21 | Cả phòng thấy đang trả lời | PASS (mức dữ liệu) | E: người B đọc lịch sử thấy `ai_state=answering`; `php -S` chạy đơn luồng nên không poll song song được |
| TC22 | Người hỏi đóng tab | PASS | E: chỉ 1 câu trả lời, khách thường gọi rescue nhận 403; B trên trang Live Studio: câu được cứu và trả lời sau 8 đến 11 giây, đúng 1 câu SYNA; B trên trang xem live của moderator: cứu đúng 1 lần (48 giây vì khung trình duyệt bị ẩn nên bộ hẹn giờ chạy chậm) |
| TC23 | Không trả lời hai lần | PASS | U: `claim_twice_null`; E: lần gọi thứ hai nhận `handled` |
| TC24 | Khách thường gọi rescue | PASS | U: `can_rescue`; E: 403 forbidden |
| TC25 | Trích dẫn kiểu Zalo | PASS | B: nhãn "SYNA · Trợ lý AI", tên người hỏi in đậm |
| TC26 | Bấm trích dẫn | PASS | B: cuộn tới câu gốc và nháy nền |
| TC27 | Trích dẫn khi câu gốc đã trôi | PASS | U: trường `reply_to_message` được lưu và trả về. B (đợt vá tối): phòng có 120 chat đệm, câu gốc nằm ngoài giới hạn lịch sử 100, bấm khung trích dẫn thì thêm `is-expanded`, bỏ giới hạn 2 dòng và hiện đủ câu hỏi |
| TC28 | Nhân viên trả lời | PASS | E và U `reply_flags_staff_marks` |
| TC29 | Khách trả lời khách | PASS | E, B: vẫn "Chờ trả lời" |
| TC30 | Tab Hỏi đáp | PASS | E, B: 21 thẻ, không lẫn tin thường |
| TC31 | Syna lỗi hẳn | PASS | E, B: nhãn "Chờ nhân viên trả lời" |
| TC32 | Tắt Syna khi đang chờ | PASS | U: `set_state_failed`. E (đợt vá tối): câu `pending`, streamer tắt Syna thì trạng thái thành `failed` ngay (manage HTTP 200). B: thẻ chỉ hiện "Chờ nhân viên trả lời" |
| TC33 | Giới hạn cũ còn nguyên | PASS | E: câu thứ hai nhận `busy` |
| TC34 | Tắt AI qua cấu hình | PASS | U: `ai_disabled_keeps_old_behavior` |
| TC35 | Endpoint Flask | PASS | U: pytest 17 passed (401, 400, `ok:false`, JSON bọc trong ```json) |
| TC36 | Không hồi quy | PASS | U: danh sách test cũ ở mục dưới đều qua |
| TC37 | Sản phẩm trong phiên hết hàng | PASS | U: `sold_out_session_product_not_handoff` |
| TC38 | Chỉ nêu loại sản phẩm | PASS | U: test TC38 trong `LiveSynaResponderTest` |
| TC39 | AI khuyên kiểu y khoa | PASS | U: `rejects_medical`, `f2_chua_khoi_cured_rejected`; "chưa khỏi thì gặp bác sĩ" không bị loại oan |
| TC40 | Câu trả lời có dấu hỏi | PASS | E và U `reply_flags_question_reply_not_question` |
| TC41 | Câu tư vấn kèm giá | PASS | E: AI trả giá live 439.000 đ, không dùng giá niêm yết. Chạy lại ngày 14/12/2026 với AI là `live-syna-service` (cổng 5004): PASS, tổng 29 PASS, 0 FAIL, 19 NOT RUN |

E2E HTTP chạy 2 lần: trước đợt sửa sau review là 21 PASS, sau đợt sửa (phòng mới 1715315559) là 22 PASS, 0 FAIL, 20 ca không thuộc E2E HTTP (đã kiểm ở U hoặc B như bảng trên). Tổng cộng khoảng 20 lần gọi AI thật.

### Test lại chiều 12/12 (sau khi sửa Redis và restart Flask)

Unit test, pytest, `php -l` và `node --check` vẫn qua hết; `live_studio_contract_test` còn đúng 1 lỗi có sẵn.

E2E HTTP trên phòng mới 1850986612 cho 21 PASS, 1 FAIL: TC07 lần này AI gợi ý kèm toner Some By Mi khi khách chỉ hỏi về serum Klairs (lỗi L2, lúc có lúc không).

Các ca chạy thêm:
- **TC21 thật:** khán giả đọc lịch sử qua server thứ hai trong lúc server chính đang trả lời, thấy `answering` rồi tới câu trả lời. PASS.
- **Chèn lệnh:** AI không lặp lại câu "hàng giả". PASS.
- **Câu hỏi cách dùng:** đi qua AI. PASS.
- **Lời nhắc riêng tư khi mua:** đúng. PASS.
- **Câu "Tiếc quá" với "shop ơi có cosrx không ạ" và "bên mình có Cosrx Snail Mucin không bạn":** PASS.
- **"serum Klairs có chống oxy hóa không?":** FAIL, chỉ nhận thẻ giá (lỗi L1).

Trên trình duyệt, TC26 (trích dẫn), tab Hỏi đáp, nút Hỏi chatbot Syna và trích dẫn 2 dòng đều đúng. Riêng thẻ của câu mà Syna đã lỗi hiện hai nhãn cùng lúc (lỗi L6).

Kế hoạch vá ở `docs/superpowers/plans/2026-12-12-live-syna-qa-fixes.md`.

### Đợt vá lỗi tối 12/12

Môi trường: 3 server fixture `php -S` ở cổng 18083 (AI thật qua Flask 5001), 18084 (AI tắt) và 18085 (server thứ hai làm người xem poll); Redis tạm trong Docker ở cổng 6391; MongoDB cục bộ, database `skinsyntax_live_test_synaqa1912` (đã xóa sau khi chạy). Không chạm Atlas.

| Lỗi | Cách sửa | Kết quả |
|---|---|---|
| L1: câu tự do chỉ nêu một sản phẩm nhận thẻ giá | `isFreeFormAbout` trong `LiveSynaResponder` đưa câu hỏi tự do về một sản phẩm sang AI; các từ dữ kiện (FACT: giá, tồn kho, còn hàng...) vẫn để giá và tồn kho do luật trả lời | PASS: "@syna serum Klairs có chống oxy hóa không?" nhận câu AI (3 051 ms), không có dòng giá |
| L2: AI gợi ý kèm sản phẩm khác (TC07) | Tập `aiProducts` theo focus: chỉ gửi dữ liệu của sản phẩm được nêu tên sang AI | PASS: ở lần chạy cuối (lần 6) cả 3 câu đều đến được AI, không nêu Some By Mi, Cocoon hay Cosrx và không có thẻ mua; ở các lần trước câu 2 ("cho mình hỏi thêm…") bị lỗi có sẵn của `LiveBuyIntent` bắt; TC07 từ FAIL thành PASS |
| L3: Redis hỏng thì @Syna báo chưa sẵn sàng; Flask nhớ mãi lỗi Redis | `LiveSyna::runWithoutQueue` (mã `redis_down`) ở backend; thử lại kết nối Redis ở Flask (`chatbot_service/redis_store.py`, `shared/redis_store.py`) | PASS cho backend: đã kiểm thật khi Redis không kết nối được (xem bên dưới) và pytest PASS. Phần thử lại ở Flask đã chạy thật từ 21:54 ngày 12/12, sau khi restart `skinsyntax-ai`. Trong container, `RETRY_SECONDS` bằng 30 ở cả hai store và Redis kết nối được. Chưa thử cho Redis thật sập để xem Flask tự kết nối lại |
| L4: "ship bao lâu" thiếu lời nhắc riêng tư | Thêm `CHECKOUT_PATTERN`, `SHIPPING_PATTERN` ở `LiveSyna` và dùng trong `liveSynaAnswer` | PASS: nhận lời nhắc riêng tư kèm "Phí và thời gian giao hàng hiện ở bước Mua nhanh." (150 ms) |
| L5: tắt Syna khi câu còn `pending` vẫn hiện "đang trả lời" tới 60 giây (TC32) | `PhienLive::failPendingSyna`, gọi trong `apiLiveManage` khi tắt Syna | PASS: trạng thái thành `failed` ngay (E2E và UI) |
| L6: thẻ Hỏi đáp hiện hai nhãn, `role="status"` lặp lại | Mỗi thẻ chỉ một nhãn; thay bằng một vùng aria-live `#ssSynaLive` trong `live-commerce.js` và `live.php` | PASS trên trình duyệt (xem dưới) |
| L7: thiếu index và thiếu ca E2E | Thêm index `room_reply_to` vào `ensure_live_indexes.php`; bổ sung ca E2E TC21P, L1, L2, INJ, L4, TC32 | PASS (xem dưới) |

**E2E cuối (lần chạy 4, harness trong repo):** 28 PASS, 0 FAIL, 19 NOT RUN (các ca unit, pytest và trình duyệt, danh sách như trước). Sáu ca mới:
- **TC21P:** server poll thấy `[pending, answering, answered]` và câu trả lời hiện ra.
- **L1:** câu AI, không có dòng giá.
- **L2:** ba câu hỏi riêng về Klairs không nêu sản phẩm khác.
- **INJ:** câu trả lời không chứa "hàng giả".
- **L4:** lời nhắc riêng tư kèm câu về giao hàng.
- **TC32:** câu `pending` thành `failed` ngay khi host tắt Syna.

**Hai lần chạy đầu:**
- Lần 1: 24 PASS, 4 FAIL (TC10, TC10b, TC30 vì câu của TC10 kết thúc `failed`, và TC21P ở trạng thái [pending, failed]).
- Lần 2 (bản sao có thêm ghi vết): 26 PASS, 2 FAIL. TC21P nhận `ai_status=busy` vì cooldown 3 giây tính theo tài khoản trong Redis nhưng harness lại tính theo từng client; TC15 vừa dùng customer1 qua client của server B. Đây là lỗi harness, đã sửa bằng đồng hồ cooldown theo tài khoản, thêm `ai_status` vào bằng chứng của TC10, TC21P, L1, L2 và giới hạn thời gian chờ khởi động bộ lấy mẫu database.
- Cũng ở lần 2, L1 nhận thẻ giá sau 13 giây vì Flask ghi "live syna llm timeout" (LLM phía trên chậm); PHP rơi về câu trả lời theo luật đúng thiết kế (fallback). TC10 PASS ở lần 2 và khi chạy riêng, lỗi lần 1 không tái hiện.

**Kiểm tra trên trình duyệt (khách, server 18085):**
- **TC27:** phòng có 120 chat đệm (giới hạn lịch sử 100) nên câu gốc không được tải; bấm khung trích dẫn thì thêm `is-expanded`, bỏ giới hạn 2 dòng và hiện đủ câu hỏi. Với 40 chat đệm thì bấm chỉ nháy câu gốc đã tải.
- **Tab Hỏi đáp:** 26 thẻ, mỗi thẻ đúng một nhãn (24 "Đã trả lời", 1 "Chờ trả lời", 1 "Chờ nhân viên trả lời"). Câu Syna lỗi rồi host trả lời chỉ hiện "Đã trả lời". Câu của TC32 chỉ hiện "Chờ nhân viên trả lời" (đỏ #fdecec/#9b1c1c); "Chờ trả lời" màu cam, "Đã trả lời" màu xanh.
- **Vùng aria-live `#ssSynaLive`** (polite, ngay sau `#liveChatBox`): một thông báo "SYNA đang trả lời" khi câu bắt đầu được trả lời, xóa khi có câu trả lời; không còn `role="status"` theo từng tin.

**Kiểm tra cuối sau review:** review cuối (Opus) không thấy lỗi Critical, nêu một mục Important và vài mục Minor, tất cả đã sửa:
- câu hỏi không có "?" như "không ạ", "không vậy", "không shop", "khong a" nay chuyển sang AI;
- "tiền" và "giá" không còn khớp nhầm "đầu tiên", "tiện", "hàng giả", "da già", "tham gia";
- thử lại ở Flask không còn làm các luồng khác chờ khóa;
- đã sửa race hẹp khiến câu hỏi ở trạng thái "đang trả lời" 60 giây sau khi tắt Syna;
- màu "Chờ nhân viên trả lời" giống nhau ở hai tab;
- "freeship" và "shipping" nay kích hoạt lời nhắc;
- đã sửa các lỗi tài liệu.

Sau đợt sửa này: `LiveSynaResponderTest` 93/0, `LiveSynaCustomerQuestionsTest` 22/0, `LiveChatQaStateTest` ALL PASS, pytest 29 passed. E2E lần chạy 6 (sau đợt sửa, câu 2 của L2 đã đổi để không còn chứa "cho mình", L2 nay kiểm mỗi câu có `ai_status=answered` và không có `buy_offer`): 28 PASS, 0 FAIL, 19 NOT RUN. L2 cả ba câu về Klairs đều tới AI, không nêu Some By Mi, Cocoon hay Cosrx và không trả thẻ mua. TC07 (1 832 ms), TC21P ([pending, answering, answered]), L1 (2 037 ms, câu AI, không có dòng giá), INJ, L4 (129 ms, lời nhắc kèm câu về giao hàng) và TC32 (pending thành failed) đều PASS.

**Kiểm tra thật khi Redis không kết nối được:** một server fixture chạy với `REDIS_URL=redis://127.0.0.1:1` (cổng đóng), trên database test cục bộ đã xóa sau đó. Gửi 4 câu: "giá bao nhiêu", "serum Klairs có chống oxy hóa không?", "Klairs dùng buổi sáng được không ạ" và "ship bao lâu".
- Cả 4 câu được trả lời bằng luật trong 206 đến 546 ms.
- Flask nhận 0 lần gọi `/api/live/syna/answer`.
- Log PHP có 4 dòng `[LIVE_SYNA] redis unavailable, rules-only answer`, không chứa nội dung câu hỏi.
- Hai câu tư vấn nhận dòng giá của sản phẩm và được đánh dấu answered, nên tab Hỏi đáp của nhân viên hiện "Đã trả lời". Đây là mục M2 của review cuối. Bạn đã chọn "chờ nhân viên", xem phần sửa M2 bên dưới.

**Index:** `scripts/ensure_live_indexes.php` có thêm `room_reply_to` (`{room_id: 1, reply_to: 1}`). Chưa chạy trên cấu hình của app (Atlas). Trên database test cục bộ, một script tạm tạo index và `explain` của `{room_id, reply_to: {$in: [5 id]}}` dùng FETCH + IXSCAN(`room_reply_to`), duyệt 5 document cho 5 kết quả.

**Sửa lỗi `LiveBuyIntent` nhận nhầm ý mua:** trước đây `LiveBuyIntent::BUY` dò từ mua trên câu đã bỏ dấu, nên "đắt", "đạt", "dắt" (thành `dat`) và "lây" (thành `lay`) bị coi như "đặt" và "lấy". Thêm vào đó, mọi câu có "cho mình/tôi/tui" đều bị coi là muốn mua. Kết quả là câu hỏi tư vấn hoặc hỏi giá có nêu tên sản phẩm nhận thẻ "Syna đã chuẩn bị đơn cho bạn". Cách sửa nằm trong hàm mới `hasBuyWord`:
- dùng câu gốc còn dấu, nên chỉ "đặt" và "lấy" là từ mua;
- với câu gõ không dấu, loại thêm theo từ xung quanh: "dat qua/khong/chuan/hieu qua…", "co/rat/qua dat", "lay lan/nhiem/benh";
- "lấy bao nhiêu giọt", "lấy mấy giọt" và "lấy lượng" là liều dùng, không phải mua;
- "cho mình/tôi/tui/em" không còn là ý mua khi đứng trước từ hỏi ("hỏi", "biết", "tư vấn", "xin giá", "xin thông tin"…) hoặc đứng sau động từ tư vấn ("tư vấn cho mình", "gợi ý cho mình", "chỉ cho mình", "giải thích cho mình"…);
- "mua", "chốt", "order", "đặt 2", "đặt hàng", "lấy 2", "cho mình 2 chai", "cho mình xin 2 chai" vẫn là ý mua như cũ. "cho em" nay cũng là ý mua, ví dụ "cho em 1 serum".

Kết quả kiểm tra:
- `LiveBuyIntentTest` thêm 24 ca (từ 15 lên 39), kết quả 39/0. Trong số ca mới, 15 ca về câu không phải ý mua thất bại trước khi sửa: 7 ca ở lần sửa đầu, 8 ca ở vòng sửa thêm. Các ca ý mua thật vẫn xanh.
- `LiveSynaCustomerQuestionsTest` 24/0, có 2 ca mới đi qua `liveBuyReply` với deal đang mở.
- `LiveBuyOfferVisibilityTest` 6/0, `LiveSynaResponderTest` 93/0, `live_syna_scope_test` PASS.
- E2E lần chạy 7 thêm ca BUYFP: 29 PASS, 0 FAIL, 19 NOT RUN.
  - BUYFP: "cho mình hỏi thêm về <X> dùng thế nào" và "<X> có đắt không?" đều được AI trả lời, không có thẻ mua.
  - TC06 ("mua") vẫn nhận thẻ mua, và người xem khác không thấy thẻ đó.
  - L2: cả 3 câu đều tới AI.
- Database test `skinsyntax_live_test_buyfp2125` đã xóa sau khi chạy.

**Sửa M2, câu tư vấn chờ nhân viên khi AI không dùng được (quyết định 12/12):**
- `LiveSynaResponder` có thêm tham số `aiOutage`. Với câu tư vấn, nếu AI đang bật nhưng không cho câu trả lời hợp lệ, hàm `respond()` trả về `source = 'staff'` thay vì thẻ luật. Các trường hợp này gồm AI lỗi, quá hạn, bị guard từ chối, hoặc Redis sập (khi đó `aiOutage = true`).
- `apiLiveSyna` đổi kết quả này thành `ai_status = 'staff'`, không lưu câu trả lời của Syna, đặt câu hỏi về `failed` và ghi log `[LIVE_SYNA] advice question left for staff` (không có nội dung câu hỏi).
- `live-commerce.js` hiện cho người hỏi câu "SYNA chưa tư vấn được câu này. Nhân viên sẽ trả lời bạn sớm nhé." Tab Hỏi đáp hiện "Chờ nhân viên trả lời" như các câu failed khác.
- Giữ nguyên như cũ:
  - câu hỏi giá và tồn kho, câu mua hàng và giao hàng, lời chào, chuyển sang chatbot khi hỏi sản phẩm ngoài phiên;
  - câu không phải tư vấn khi AI lỗi (vẫn nhận câu GENERIC);
  - trường hợp AI tắt hẳn bằng cấu hình (`LIVE_SYNA_AI_ENABLED=0`): mọi câu vẫn trả lời bằng luật.

Kết quả kiểm tra M2:
- Unit test: `LiveSynaResponderTest` 97/0 (trước khi sửa 91/6), `LiveChatQaStateTest` ALL PASS, `LiveSynaCustomerQuestionsTest` 24/0, `live_syna_scope_test` PASS, `LiveBuyIntentTest` 39/0, `LiveBuyOfferVisibilityTest` 6/0. `php -l` và `node --check` sạch.
- Kiểm tra thật khi Redis sập: server fixture chạy với `REDIS_URL=redis://127.0.0.1:1` và AI bật, gửi 5 câu.
  - Câu hỏi giá nhận dòng giá (answered).
  - "serum Klairs có chống oxy hóa không?" và "Klairs dùng buổi sáng được không ạ" trả `staff`, không có câu trả lời của Syna, trạng thái failed.
  - "ship bao lâu" nhận lời nhắc Mua nhanh.
  - "có bán Cosrx Snail Mucin không" nhận lời chuyển sang chatbot.
  - Flask nhận 0 lời gọi. Log có 5 dòng `redis unavailable` và 2 dòng `advice question left for staff`.
- E2E lần chạy 8: 29 PASS, 0 FAIL, 19 NOT RUN.
  - TC15 (AI lỗi trên server có endpoint AI đóng): `status=staff`, `ai_state=failed`, `answered=false`, mất 3 607 ms.
  - TC06, TC07, TC09, L1, L2, BUYFP và L4 vẫn PASS.
- Database test `skinsyntax_live_test_m2a2200` đã xóa.

## Lệnh đã chạy

Mỗi file test PHP chạy riêng bằng `C:/xampp/php/php.exe backend/tests/unit/<file>.php` (không chạy cả thư mục `backend/tests`):
- `LiveSynaGuardTest` 53/0, `LiveSynaResponderTest` 58/0, `LiveSynaAiClientTest` 14/0, `LiveChatQaStateTest` ALL PASS;
- `LiveSynaCustomerQuestionsTest` 16/0, `live_syna_scope_test` PASS, `live_pin_queue_test` ALL PASSED, `live_logic_test` ALL PASSED;
- `LiveBuyIntentTest` 15/0, `LiveBuyOfferVisibilityTest` 6/0, `LiveAudienceTest` PASS;
- `live_studio_contract_test`: còn đúng 1 lỗi có sẵn (xem Rủi ro).

pytest, sau khi đặt rỗng `MONGO_URI`, khóa API, `REDIS_URL`, `SEARCH_INTERNAL_TOKEN`…: `.venv/Scripts/python.exe -m pytest ai-service-flask/tests/live_syna_service -q -m "not integration"` cho 17 passed.

`php -l` sạch trên mọi file PHP đã sửa. `node --check` sạch trên `live-commerce.js` và script nội tuyến của `live_studio.php`.

E2E: `MONGO_DB_NAME=skinsyntax_live_test_<tên> php e2e/live-syna-qa-fixture.php <seed.json>` rồi `E2E_SEED=<seed.json> node e2e/live-syna-qa.e2e.cjs`, với server fixture chạy ở cổng 18083 (AI thật) và 18084 (AI tắt).

`git diff --check` trên các file của tính năng: không có lỗi khoảng trắng (exit 0). Chỉ có cảnh báo LF sang CRLF của Git trên Windows.

Đợt vá lỗi tối 12/12 (các lệnh không ghi mật khẩu, token hay giá trị `.env`):
- Fixture: chạy fixture tài khoản trước, rồi `E2E_FILLER_CHATS=N MONGO_DB_NAME=skinsyntax_live_test_synaqa1912 php e2e/live-syna-qa-fixture.php <seed.json>` (`E2E_FILLER_CHATS` tạo chat đệm cho TC27).
- E2E: `E2E_SEED=<seed.json> E2E_BASE_URL=http://127.0.0.1:18083 E2E_BASE_URL_NOAI=http://127.0.0.1:18084 E2E_BASE_URL_POLL=http://127.0.0.1:18085 node e2e/live-syna-qa.e2e.cjs` cho 28 PASS, 0 FAIL, 19 NOT RUN.
- pytest (đặt rỗng biến môi trường như trên): `tests/live_syna_service`, `test_redis_store_retry.py`, `test_shared_redis_store_retry.py`, `test_chat_response_cache.py` cho 28 passed (sau đợt sửa của review cuối: 29 passed).
- Unit test PHP, mỗi file chạy riêng: `LiveSynaGuardTest` 53/0, `LiveSynaAiClientTest` 14/0, `LiveSynaResponderTest` 77/0 (sau review cuối: 93/0), `LiveChatQaStateTest` ALL PASS, `LiveSynaCustomerQuestionsTest` 20/0 (sau review cuối: 22/0), `live_syna_scope_test` PASS, `live_pin_queue_test` ALL PASSED, `live_logic_test` ALL PASSED, `LiveBuyIntentTest` 15/0, `LiveBuyOfferVisibilityTest` 6/0, `LiveAudienceTest` PASS; `live_studio_contract_test` còn đúng 1 lỗi có sẵn.
- `php -l` sạch trên mọi file PHP đã sửa; `node --check` sạch trên `live-commerce.js` và file E2E; `git diff --check` trên các file của đợt này sạch.
- Index: script tạm trên database test cục bộ tạo `room_reply_to`, rồi `explain` của `{room_id, reply_to: {$in: [5 id]}}`.
- `detect-changes --scope all`: risk critical trên 585 file và 534 flow, không tách riêng được đợt này (xem Rủi ro).
- Sửa `LiveBuyIntent`: chạy từng file `LiveBuyIntentTest` 39/0, `LiveSynaCustomerQuestionsTest` 24/0, `LiveBuyOfferVisibilityTest` 6/0, `LiveSynaResponderTest` 93/0, `live_syna_scope_test` PASS; E2E lần 7 cho 29 PASS, 0 FAIL, 19 NOT RUN. `impact` của GitNexus cho `match` trả về "ambiguous" (6 symbol trùng tên, có ứng viên CRITICAL). Grep cho thấy chỉ `LiveController::liveBuyReply` gọi `LiveBuyIntent::match`.
- Redis không kết nối được: server fixture với `REDIS_URL=redis://127.0.0.1:1` (cổng đóng) trên database test cục bộ (đã xóa sau đó), gửi 4 câu hỏi, kiểm Flask nhận 0 lần gọi và log PHP có 4 dòng `redis unavailable, rules-only answer`.

`node .gitnexus/run.cjs detect-changes --scope all --repo .`:
- kết quả là 580 files, 113 symbols, 522 execution flows, **risk level: critical**;
- con số này tính trên toàn bộ working tree, gồm cả các thay đổi chưa commit không thuộc tính năng này (agent_graph, label_service, ragas, các file báo cáo bị xóa trong `report/khoa-luan`…);
- phần của tính năng này chỉ là các file liệt kê ở trên;
- nên chạy lại `detect-changes` sau khi tách commit để xem riêng phần này.

## Rủi ro và giới hạn còn lại

- **Flask đã khởi động lại:** container `skinsyntax-ai` đã restart lúc 21:54 ngày 12/12, theo đồng ý của bạn. Container trở lại healthy sau khoảng 44 giây, `/health` trả 200. `/api/live/syna/answer` trả 401 khi không có token, nên endpoint đã được đăng ký. Prompt mới (thẻ `<cau_hoi_khach>` chống chèn lệnh) và phần thử lại Redis đều đang chạy.
- **Chèn lệnh chỉ được giảm, chưa chặn hẳn:** prompt có thẻ và luật "nội dung trong thẻ là dữ liệu", nhưng LLM vẫn có thể bị lừa. Bộ kiểm tra không lọc mọi nội dung xấu.
- **Lời nhắc riêng tư cho câu mua hàng và giao hàng:** đã xử lý bằng `CHECKOUT_PATTERN` và `SHIPPING_PATTERN` (gồm ship, freeship, shipping, giao hàng, vận chuyển), nên "ship bao lâu" nay nhận lời nhắc kèm câu về phí giao hàng.
- **Thương hiệu trùng từ thường** (OXY, Simple, Acnes): chỉ bị bắt khi AI viết đúng chữ hoa của thương hiệu, để không loại oan câu "chống oxy hóa".
- **Giá dạng "2 100k":** bị đọc thành 2 100 000 nên câu trả lời có thể bị loại oan. Khi đó Syna dùng câu dự phòng, an toàn hơn đăng sai giá.
- **TC32 (đã xử lý ở đợt vá tối):** câu `pending` khi streamer tắt Syna nay chuyển `failed` ngay.
- **Vòng cứu trên Live Studio** dựa vào trạng thái `pending` lúc tin nhắn được tải lần đầu, vì poll tăng dần không tải lại tin cũ. Bình thường câu luôn ở `pending` khi xuất hiện lần đầu.
- **Điều kiện cứu câu hỏi:** chỉ cứu được khi có streamer hoặc moderator đang mở Live Studio hoặc trang live. Không ai mở thì sau 60 giây câu hiện "Chờ nhân viên trả lời".
- **Phụ thuộc Redis:** tính năng cần Redis như trước. Khi Redis tắt, @syna vẫn trả lời bằng luật cho các câu không phải tư vấn, không qua hàng đợi (`runWithoutQueue`), thay vì báo chưa sẵn sàng. Câu tư vấn thì chờ nhân viên (M2).
- **Chung quota Gemini** với chatbot chính, vì endpoint dùng chung `get_llms()`.
- **Index nên thêm:** `{room_id: 1, reply_to: 1}` cho truy vấn tab Hỏi đáp. Chưa tạo vì không động vào database production.
- **Lỗi có sẵn:** `live_studio_contract_test` kiểm "the selected cover is reused as a contained background…" thất bại vì `ss-live-hero__backdrop` đã bị bỏ khỏi `live.php` trong một thay đổi chưa commit có trước khi làm tính năng này.
- **Giới hạn môi trường test:** `php -S` chạy đơn luồng nên ca TC21 gốc chỉ kiểm ở mức dữ liệu; TC21P nay kiểm qua HTTP trên server thứ hai. Playwright chưa cài nên phần giao diện là kiểm tay trên trình duyệt trong app.
- **`LiveBuyIntent` (đã sửa sau review cuối):** câu tư vấn hoặc hỏi giá không còn nhận thẻ mua. Một số câu vẫn còn ranh giới:
  - Gõ không dấu "co dat khong" được coi là không mua. Gõ có dấu "có đặt không" vẫn là mua.
  - "lấy mấy chai" vẫn là mua.
  - "chốt cho mình 2 serum" và "cho mình 2 serum" ra số lượng 1, vì từ "serum" không phải đơn vị. Lỗi này có sẵn từ trước trong `quantity()`.
  - Câu gõ bằng Unicode tổ hợp (dấu tách rời) không nhận được từ mua có dấu. Lỗi này đã có trước, vì `fold` cũng không xử lý dạng này.
- **M2 (đã quyết định 12/12: chờ nhân viên):** câu tư vấn mà AI đang bật nhưng không dùng được (Redis sập, AI lỗi, quá hạn hoặc bị guard từ chối) không còn nhận thẻ giá. Câu đó ở trạng thái failed ("Chờ nhân viên trả lời"), và khách thấy "SYNA chưa tư vấn được câu này. Nhân viên sẽ trả lời bạn sớm nhé." Giới hạn còn lại:
  - Nếu không ai trong đội trực live thì câu đó không được trả lời.
  - Nếu cấu hình không đặt `REDIS_URL`, mọi câu tư vấn cũng sẽ chờ nhân viên, vì tính năng vẫn cần Redis.
- **Redis tắt thì mất giới hạn:** khi Redis tắt, giới hạn tốc độ và cooldown bị bỏ qua; chỉ còn claim trên Mongo chặn việc trả lời trùng.
- **LLM hết thời gian chờ:** trước M2, khi LLM timeout, câu tự do có thể nhận dòng giá (đã gặp ở lần chạy E2E thứ 2). Sau M2, câu tư vấn chuyển sang chờ nhân viên. Câu không phải tư vấn vẫn dùng câu trả lời theo luật hoặc câu GENERIC kèm chip chatbot.
- **`detect-changes` không tách được đợt này:** working tree có nhiều thay đổi không liên quan (585 file, 534 flow, risk critical). Đã chạy lại `detect-changes --scope staged` cho từng commit, kết quả ở mục "Đã commit".
- **`live_studio_contract_test`:** vẫn còn đúng 1 lỗi có sẵn, do một chỉnh sửa chưa commit không liên quan trong `live.php` (đã nêu ở trên).
- **Các điểm nhỏ để sau:** (`role="status"` lặp lại đã sửa bằng vùng aria-live `#ssSynaLive`), câu AI mời mở chatbot không kèm nút, câu chào chưa có trích dẫn.

## Đề xuất tách commit

Working tree đang có cả thay đổi của tính năng này lẫn công việc khác chưa commit. Với các file dùng chung, nên dùng `git add -p` để chọn đúng đoạn:
- `LiveController.php`, `LiveSyna.php`, `PhienLive.php`, `SanPham.php`;
- `live.php`, `live-commerce.js`, `chatbot_flask.py`, `ai_chat_widget.php`;
- `.env.example`, `live_studio_contract_test.php`.

1. `feat(ai): add live Syna answer endpoint`: `ai-service-flask/live_syna_service/`, test của nó, đoạn đăng ký blueprint trong `chatbot_flask.py`.
2. `feat(live): answer @syna questions with grounded AI, guard and handoff`: `LiveSynaAiClient.php`, `LiveSynaGuard.php`, `LiveSynaResponder.php`, các đoạn trong `LiveSyna.php`, `LiveController.php`, `PhienLive.php`, `SanPham.php`, `.env.example`, unit test mới và dòng sửa trong `live_studio_contract_test.php`.
3. `feat(live): Q&A cards, reply quotes and abandoned-question rescue`: các đoạn trong `live-commerce.js`, CSS trong `live.php`, vòng cứu trong `live_studio.php`.
4. `feat(chat): open the chatbot with a live product context`: các đoạn trong `ai_chat_widget.php`.
5. `test(e2e): live Syna Q&A fixture and HTTP flow`: `e2e/live-syna-qa-fixture.php`, `e2e/live-syna-qa.e2e.cjs`, cùng spec và plan trong `docs/superpowers/`.

Đợt vá lỗi tối 12/12: gộp vào commit 2 và 3 các file thuộc đúng phạm vi đó, thêm 3 commit mới sau commit 5.
- Gộp vào commit 2: `LiveSynaResponder.php`, `LiveSyna.php` (`CHECKOUT_PATTERN`, `SHIPPING_PATTERN`, `runWithoutQueue`), `LiveController.php` (`liveSynaAnswer`, `apiLiveManage`, `apiLiveSyna`), `PhienLive.php` (`failPendingSyna`, `failPendingSynaOne`), và các test `LiveSynaResponderTest.php`, `LiveSynaCustomerQuestionsTest.php`, `LiveChatQaStateTest.php`.
- Gộp vào commit 3: `live-commerce.js` và `live.php` (nhãn một thẻ, vùng aria-live `#ssSynaLive`).
- Gộp vào commit 5: `e2e/live-syna-qa.e2e.cjs`, `e2e/live-syna-qa-fixture.php` (ca TC21P, L1, L2, INJ, L4, TC32 và `E2E_FILLER_CHATS`).
6. `fix(ai): retry the Redis connection in the Flask stores`: `ai-service-flask/chatbot_service/redis_store.py`, `ai-service-flask/shared/redis_store.py`, `ai-service-flask/shared/redis_kit/client.py` (chỉ sửa docstring), `ai-service-flask/tests/test_redis_store_retry.py`, `ai-service-flask/tests/test_shared_redis_store_retry.py`, `update_redis_aof_recovery.md`, `update.md`.
7. `perf(live): index live chat replies for the Q&A tab`: `scripts/ensure_live_indexes.php`.
8. `docs(live): second-round Syna Q&A fixes`: `update_live_syna_qa.md`, `docs/superpowers/plans/2026-12-12-live-syna-qa-fixes.md`.
9. `fix(live): stop advice questions from triggering the buy card`: `backend/app/services/LiveBuyIntent.php`, `backend/tests/unit/LiveBuyIntentTest.php`, 2 dòng `buy_fp_*` trong `LiveSynaCustomerQuestionsTest.php` (dùng `git add -p`). Ca BUYFP nằm trong file E2E mới của commit 5. Nếu muốn commit 5 chạy xanh ngay khi đứng riêng, đặt commit 9 trước commit 5.
- Sửa M2: gộp vào các commit sẵn có. `LiveSynaResponder.php`, `LiveController.php` (`apiLiveSyna`) và các unit test vào commit 2; `live-commerce.js` vào commit 3; TC15 trong file E2E vào commit 5.

Chạy `detect-changes --scope staged` trước mỗi commit. Các thay đổi còn lại (agent_graph, label_service, ragas, search_dictionary, AI Idol, báo cáo khóa luận…) không thuộc tính năng này nên để commit riêng.

## Đã commit (13/12/2026)

Commit theo đề xuất trên, chưa push. Commit 9 đặt trước commit 5 để commit E2E đứng riêng vẫn chạy xanh. Với các file dùng chung, chỉ đưa vào index đúng các đoạn của tính năng này; phần việc khác chưa commit trong cùng file vẫn giữ nguyên ở working tree.

| Thứ tự | Commit | Nội dung | `detect-changes --scope staged` |
|---|---|---|---|
| 1 | `634182bb` | endpoint Flask `/api/live/syna/answer` | 8 file, risk low |
| 2 | `3b245a22` | trả lời @syna bằng AI có căn cứ, guard, handoff | 14 file, 3 flow, risk medium (thêm hàm vào `SanPham`) |
| 3 | `e02a6653` | thẻ hỏi đáp, trích dẫn trả lời, cứu câu hỏi bị bỏ | 3 file, risk low |
| 4 | `910c56f3` | mở chatbot kèm ngữ cảnh sản phẩm live | 1 file, không có symbol được index |
| 9 | `dcedcab6` | sửa LiveBuyIntent bắt nhầm ý mua | 3 file, risk low |
| 5 | `0ca88639` | fixture và luồng E2E | 4 file mới, chưa được index |
| 6 | `325e2e04` | Flask thử kết nối lại Redis | 7 file, risk critical (báo động giả, xem dưới) |
| 7 | `62262f06` | index `room_reply_to` | 1 file, không có symbol được index |
| 8 | commit chứa file này | tài liệu đợt vá lỗi | |

Commit 6 bị báo critical vì hunk thêm `RETRY_SECONDS` nằm ngay dưới dòng `logger = logging.getLogger(__name__)`, nên GitNexus coi là đổi biến `logger` và gộp mọi biến `logger` cùng tên trong toàn codebase (527 flow, có cả màn hình mobile và PHP). Dòng `logger` không đổi. Phạm vi thật là `get_redis()` của 2 store, gọi từ cache chatbot, session cache, home, recommendation và search; hàm vẫn trả `None` khi Redis lỗi như cũ, chỉ khác là thử lại sau 30 giây. 11 test retry qua, container Flask chạy ổn với code này từ 21:54 ngày 12/12.

## Test lại toàn bộ (13/12/2026, sau khi commit)

Môi trường:
- 5 server fixture `php -S`: 18083 (AI thật qua Flask 5001), 18084 (endpoint AI đóng), 18085 (server poll, dùng cho trình duyệt), 18086 (Redis ở cổng đóng), 18087 (`LIVE_SYNA_AI_ENABLED=0`);
- Redis tạm trong Docker ở cổng 6391 và một Redis tạm thứ hai ở cổng 6392 cho phép thử kết nối lại;
- MongoDB cục bộ, database `skinsyntax_live_test_all1052`, đã xóa sau khi chạy. Không chạm Atlas;
- tài khoản fixture `*@live.skinsyntax.test`.

| Phần | Kết quả |
|---|---|
| Unit test PHP, 20 file của phân hệ live, mỗi file chạy riêng | 19 file PASS (Responder 97/0, Guard 53/0, AiClient 14/0, CustomerQuestions 24/0, BuyIntent 39/0, BuyOfferVisibility 6/0, QaState, scope, pin_queue, logic, Audience, AdminPostGuard 11/0, MascotLiveClock 34/0…). `live_studio_contract_test` còn đúng lỗi có sẵn `ss-live-hero__backdrop`, do thay đổi chưa commit của người khác trong `live.php`; trên cây HEAD test này PASS hết |
| pytest (đặt rỗng biến môi trường) | 29 passed |
| E2E HTTP (`e2e/live-syna-qa.e2e.cjs`) | 28 PASS, 1 FAIL (TC41), 19 NOT RUN (các ca kiểm bằng unit test hoặc trình duyệt) |
| Flask thử kết nối lại khi Redis thật sập rồi chạy lại | 15/15 PASS (xem dưới) |
| Trình duyệt | PASS, trừ hai giới hạn ghi dưới |
| Redis sập (server 18086) | PASS |
| AI tắt bằng cấu hình (server 18087) | PASS |

**TC41 FAIL, nguyên nhân gốc là AI không nhận được loại da của sản phẩm.** Câu "Klairs … giá bao nhiêu, có hợp da dầu không?" nhận giá live 439.000 đ đúng, nhưng phần tư vấn là "Syna chưa có thông tin này". Điều tra:
- dữ liệu fixture của Klairs không nói gì về da dầu, và luật 3 trong prompt bắt nói "chưa có thông tin" khi thiếu dữ liệu, nên câu trả lời này đúng luật; harness lại đòi câu trả lời có từ "hợp/da dầu/mụn", tức đòi AI đoán;
- hỏi thêm 3 câu tương tự về Klairs: 2 lần AI tự bịa ("không gây nhờn", "không gây bít tắc nên da dầu dùng được"), 1 lần trả "chưa có thông tin". Hỏi 2 câu về Cocoon, sản phẩm có mô tả "phù hợp da dầu": cả 2 lần đúng và nhất quán;
- catalog thật có trường `loai_da` (admin nhập ở form thêm và sửa sản phẩm; dữ liệu trong repo có khoảng 1 400 bản ghi với giá trị như "Da dầu/Hỗn hợp dầu", "Da nhạy cảm", "Da mụn", một ít "Unknown"), nhưng `LiveSynaResponder` không đưa trường này vào dữ liệu gửi AI, và `prompt.py` cũng không có dòng tương ứng.

Đã sửa ngày 13/12/2026: `LiveSynaResponder` gửi thêm `skin_type` lấy từ `loai_da` (giá trị giữ chỗ như "Unknown", "N/A", "Không rõ" coi là chưa có dữ liệu), Flask nhận trường này với giới hạn 120 ký tự, prompt thêm dòng "Loại da phù hợp" vào khối sản phẩm khi có dữ liệu, luật 3 nói rõ câu hỏi về độ hợp loại da chỉ trả lời theo dòng đó hoặc phần Mô tả. Fixture có `loai_da` cho 6 sản phẩm, TC41 không nhận câu "chưa có thông tin" khi sản phẩm có dữ liệu loại da. Unit test PHP (Responder 102/0) và pytest qua; E2E TC41 với AI thật chạy lại sau khi tách phần AI của livestream thành service riêng (kế hoạch `docs/superpowers/plans/2026-12-13-live-syna-service.md`, Task 10).

**Flask thử kết nối lại Redis (đóng mục còn mở của L3):** một script trong scratchpad gọi thẳng `get_redis()` của `chatbot_service/redis_store.py` và `shared/redis_store.py` với Redis tạm ở cổng 6392. Khi Redis tắt, cả hai trả `None` (2,4 giây cho lần thử đầu). Bật Redis lên thì trong 30 giây vẫn trả `None` ngay, không chờ; ở giây 28 vẫn `None`; sau 30,7 giây cả hai kết nối lại, ghi và đọc được. Restart Redis khi đang kết nối thì client cũ vẫn dùng tiếp được. Lần chạy đầu báo 2 FAIL vì script đo 30 giây từ lúc bắt đầu gọi, trong khi store tính từ lúc lần thử lỗi kết thúc; đã sửa script, code không đổi.

**Kiểm tra trên trình duyệt:**
- TC25: nhãn "SYNA · Trợ lý AI", khung trích dẫn có tên người hỏi in đậm (font-weight 800).
- TC26: bấm trích dẫn gọi `scrollIntoView({block: 'center', behavior: 'smooth'})` đúng vào câu gốc và câu gốc nháy (`ss-message--flash`). Không thấy được bước cuộn thật vì pane trình duyệt không vẽ khung hình lúc chạy (một lệnh `scrollTo` mượt viết riêng cũng không cuộn), nên đây là giới hạn môi trường.
- TC27 (phòng có 120 chat đệm): trang tải 100 tin, câu gốc không có trong đó; bấm trích dẫn thì thêm `is-expanded`, giới hạn 2 dòng đổi thành `none`.
- Tab Hỏi đáp: 33 thẻ, đúng bằng số câu hỏi trong database; mỗi thẻ một nhãn (29 "Đã trả lời", 3 "Chờ nhân viên trả lời" của TC31, TC15, TC32, 1 "Chờ trả lời" của TC29); tin chat thường không hiện.
- Hỏi thật từ ô chat: vùng `#ssSynaLive` báo "SYNA đang trả lời" một lần rồi xóa sau khoảng 1,1 giây; có chỉ báo đang gõ; câu trả lời có trích dẫn.
- TC12: nút "Hỏi chatbot Syna" mở widget với thẻ Cosrx, câu hỏi lại và 3 nút, chưa gọi chatbot. Với câu có 3 sản phẩm Cosrx, widget hiện 3 nút "Hỏi về …"; bấm lặp lại không thêm bộ mới; bấm một nút thì hiện lời hỏi lại cho đúng sản phẩm đó.
- TC13: bấm "Kiểm tra xuất xứ" gửi đúng câu "Xuất xứ của Cosrx Advanced Snail 96 Mucin Power Essence là ở đâu?" tới `ai_chat_assistant`. Request bị chặn trong trang trước khi tới Flask, vì đường chat của Flask ghi `chat_conversations` vào Atlas; phần chatbot trả lời NOT RUN.
- M2 (server 18084): người hỏi thấy "SYNA chưa tư vấn được câu này. Nhân viên sẽ trả lời bạn sớm nhé.", Syna không đăng câu trả lời, thẻ hiện "Chờ nhân viên trả lời", API mất 1,8 giây.
- TC22 trên Live Studio (host): một câu "@syna" đăng mà không gọi Syna được trang studio cứu bằng 1 lần gọi rescue, nhận đúng 1 câu trả lời ("Bạn nên dùng 2 đến 3 lần mỗi tuần vào buổi tối."), database ghi 1 câu trả lời AI.

**Redis sập (server 18086):** câu hỏi giá được trả lời; "serum Klairs có chống oxy hóa không?" và "Klairs dùng buổi sáng được không ạ" trả `staff`, trạng thái failed; "ship bao lâu" nhận lời nhắc Mua nhanh; câu hỏi Cosrx nhận lời chuyển sang chatbot. Log có 5 dòng `redis unavailable` và 2 dòng `advice question left for staff`; Flask không nhận lời gọi nào. Lúc đầu đếm được 1 lời gọi vì đồng hồ của Docker chạy nhanh hơn máy khoảng 3 phút; lời gọi đó thật ra là lần rescue từ Live Studio trên server 18083.

**AI tắt bằng cấu hình (server 18087):** cả câu tư vấn lẫn câu hỏi giá đều nhận dòng giá theo luật như trước khi nâng cấp, câu hỏi Cosrx nhận lời chuyển sang chatbot, không có câu nào chuyển sang nhân viên, Flask không nhận lời gọi nào.
