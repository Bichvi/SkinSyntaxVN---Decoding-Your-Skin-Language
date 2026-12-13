# Nâng cấp hỏi đáp livestream và chat @Syna: thiết kế

Ngày: 12/12/2026. Nhánh: `syna_10_11`. Trạng thái: đã duyệt ngày 12/12/2026. Hạn: xong trong 1 ngày.
Cách làm việc: Opus lập kế hoạch và review, subagent Sonnet viết code và test.

## 1. Mục đích

Phần hỏi đáp trong phiên live (người thật phát qua LiveKit, trang `/live`) phải tạo được tương tác thật với khách:

- Khách hỏi tự nhiên về sản phẩm đang bán trong phiên thì Syna trả lời đúng, không bịa.
- Khách hỏi sản phẩm không có trong phiên thì Syna nói rõ phiên chưa có sản phẩm đó và dẫn sang chatbot Syna, nơi chatbot mở sẵn đúng sản phẩm ấy.
- Ai hỏi, ai đáp phải nhìn ra ngay như Zalo hoặc Messenger.
- Không câu hỏi nào bị bỏ rơi.

Người dùng ưu tiên câu trả lời chính xác hơn tốc độ, vì mỗi câu trả lời bằng LLM đều tốn token.

## 2. Mục tiêu, không làm, điều phải tránh

Mục tiêu:

- **G1.** Câu hỏi tự do về sản phẩm trong phiên (hợp da gì, so sánh, công dụng, tư vấn) được trả lời bằng AI qua 1 lần gọi LLM, chỉ dựa trên dữ liệu sản phẩm của phiên.
- **G2.** Câu hỏi dữ kiện (mua, chốt đơn, giá, tồn kho, xuất xứ, thành phần, danh sách sản phẩm, sản phẩm đang ghim, gợi ý theo loại) vẫn trả lời ngay bằng luật hiện có và không tốn token.
- **G3.** Câu hỏi nêu sản phẩm ngoài phiên được trả lời ngay bằng câu cố định có tên sản phẩm, kèm nút mở chatbot. Chatbot mở ra với thẻ sản phẩm, câu hỏi xác nhận và các nút chọn nhanh. Chưa tốn token cho tới khi khách bấm một nút.
- **G4.** Trả lời kiểu Zalo hoặc Messenger:
  - Mỗi câu trả lời có khung trích dẫn ghi tên người hỏi và đoạn câu hỏi.
  - Bấm khung thì chat cuộn tới câu gốc và làm nổi câu đó.
  - Tên và vai trò người trả lời hiện rõ.
- **G5.** Tab Hỏi đáp hiện theo cặp hỏi và đáp, có nhãn trạng thái.
- **G6.** Cả phòng thấy dòng "SYNA đang trả lời…". Câu @syna bị bỏ dở (người hỏi đóng tab) vẫn được trả lời.
- **G7.** Tiết kiệm token: câu trả lời AI được cache trong phiên.

Không làm lần này:

- Chat hoặc hỏi đáp cho phiên Syna KOC ảo (`#aiIdolLive`).
- Nút câu hỏi nhanh dưới ô chat live, và việc nhớ ngữ cảnh nhiều lượt.
- Trả lời dạng streaming, hoặc thay polling bằng websocket.
- Sửa chatbot RAG chính (`xu_ly_cau_hoi`, `/api/chat`).
- Đếm số câu chưa trả lời trong bảng studio.

Điều phải tránh, tức là coi như thất bại dù code chạy được:

- Syna nêu sản phẩm hay thương hiệu ngoài phiên, ghi sai giá hoặc sai tồn kho trong chat công khai.
- Syna khuyên kiểu y khoa (chẩn đoán, chữa bệnh, kê đơn).
- Chatbot chính hoặc kết quả benchmark RAGAS bị ảnh hưởng.
- Một câu hỏi được Syna trả lời hai lần, hoặc thẻ mua lộ cho người không hỏi.
- Gửi tin chat chậm đi so với hiện nay.

## 3. Ràng buộc

- **Stack:**
  - PHP MVC: `LiveController`, `PhienLive`, `LiveSyna`, `LiveBuyIntent`, `SanPham`.
  - MongoDB Atlas, collection `phien_live_chats`.
  - Hàng đợi Redis (`LiveSyna::run`).
  - Flask chatbot ở cổng 5001 và pool LLM `get_llms()` (Gemini).
  - Widget chatbot `frontend/views/components/ai_chat_widget.php`, đã nạp ở footer của mọi trang.
- **Tương thích:** các endpoint `api_live_chat`, `api_live_syna`, `api_live_chat_history` chỉ được thêm field, không đổi hay bỏ field cũ.
- **Giới hạn hiện có giữ nguyên:**
  - Hàng đợi tối đa 5 câu mỗi phòng.
  - 20 câu mỗi phút mỗi phòng.
  - Nghỉ 3 giây giữa hai câu của cùng một người.
  - Mỗi phòng chỉ xử lý 1 câu Syna một lúc.
  - Khóa xử lý 35 giây.
- **Bảo mật:**
  - Gọi Flask bằng header `X-Internal-Token` = `SEARCH_INTERNAL_TOKEN`, cùng mẫu với `HomeRecommendClient` và `search_service.routes.is_authorized()`.
  - Không log nội dung câu hỏi kèm thông tin khách.
- **Test:**
  - PHP: script trong `backend/tests/unit`, chạy bằng `C:/xampp/php/php.exe <file>`. Không chạy hàng loạt `backend/tests`, vì một số script ghi vào database thật.
  - Flask: pytest, để trống `MONGO_URI` và các key trước khi chạy.
- **Cây làm việc:** `LiveController.php`, `live.php`, `live-commerce.js` và `chatbot_flask.py` đang có thay đổi chưa commit của việc khác (Syna rerun, agent_graph). Cách xử lý xem mục 8.

## 4. Các cách đã cân nhắc

1. **Chỉ dùng luật, mở rộng thêm.** Nhanh và không bịa, nhưng câu trả lời cứng và không hiểu câu đặt theo kiểu lạ. Loại.
2. **Endpoint AI nhỏ chuyên cho live (được chọn).** Đưa toàn bộ sản phẩm của phiên (3 đến 15 sản phẩm) vào prompt, 1 lần gọi LLM, kiểm tra trước khi đăng, có cache. Thực chất là RAG với kho tri thức là chính phiên live.
3. **Gọi chatbot RAG `/api/chat` có lọc theo mã sản phẩm của phiên.** Làm được, vì `hybrid_search_with_filter` hỗ trợ lọc metadata. Nhưng mỗi câu tốn 2 đến 3 lần gọi LLM, mất 5 đến 15 giây, và phải sửa `xu_ly_cau_hoi` dùng chung với chatbot chính. Loại.

Người dùng chốt Cách 2 ngày 12/12/2026.

## 5. Thiết kế

### 5.1 Định tuyến một câu @syna

Toàn bộ nằm trong closure answer của `LiveController::apiLiveSyna`.

**Sản phẩm của phiên** là mọi mã trong `live_product_ids` (deal, deal đang mở, sản phẩm ghim) mà `findManyByIds` tìm thấy, **kể cả sản phẩm hết hàng hay đang ẩn**. Danh sách này dùng cho việc nhận diện sản phẩm, cho dữ liệu gửi AI và cho bước kiểm tra "ngoài phiên". Nhờ vậy, sản phẩm của phiên đã hết hàng không bao giờ bị báo là "phiên chưa có". Sản phẩm hết hàng vẫn được gửi cho AI với `stock: 0`. Riêng `liveBuyReply` giữ nguyên bộ lọc `isProductAvailable` như hiện nay.

**Câu tư vấn** là câu chứa một trong các cụm sau (so sánh sau khi fold dấu): `phu hop`, `hop da`, `hop voi`, `co hop`, `co tot`, `tot khong`, `tri mun`, `cong dung`, `tac dung`, `so sanh`, `khac gi`, `khac nhau`, `nen dung`, `nen chon`, `nen mua`, `tu van`, `dung chung`, `ket hop`, `da dau`, `da kho`, `da mun`, `da nhay cam`, `da hon hop`, `bau`, `kich ung`, `review`, `co nen`. Builder được thêm cụm mới, nhưng không được bớt.

Các bước chạy theo thứ tự, gặp bước nào trả lời được thì dừng:

1. **Mua hàng:** `liveBuyReply` giữ nguyên.
2. **Luật dữ kiện, chỉ cho câu không phải câu tư vấn:** chạy `liveSynaAnswer` với logic và câu chữ hiện có. Hàm này cần trả thêm cho biết kết quả có phải câu chuyển hướng `$redirect` hay không.
   - Không phải `$redirect` (danh sách sản phẩm, giá, tồn kho, thành phần, xuất xứ, cách dùng, nhiều sản phẩm khớp hỏi lại "Bạn muốn xem mã nào?", gợi ý theo loại, chốt đơn): đăng ngay.
   - Là `$redirect`: đi tiếp bước 3.
3. **Sản phẩm ngoài phiên** (xem 5.3): chỉ chạy khi câu hỏi **không** xác định được sản phẩm nào của phiên (`LiveBuyIntent::identify` trên sản phẩm phiên trả `none`). Tìm thấy thì đăng câu "Tiếc quá…" và dừng.
4. **AI** (xem 5.2, 5.9, 5.10). Câu tư vấn đi thẳng tới đây sau bước 3, kể cả khi hỏi kèm giá, vì AI có đủ giá trong dữ liệu gửi đi.
   - Nếu AI lỗi, quá thời gian hoặc không qua kiểm tra, đăng câu dự phòng.
   - Câu dự phòng là kết quả của `liveSynaAnswer` cho câu hỏi đó, gồm cả nhánh "Mô tả từ danh mục" và danh sách dữ kiện khi khớp 2 sản phẩm.
   - Nếu kết quả đó là `$redirect` thì thay bằng câu: "Syna chưa trả lời chắc chắn được câu này. Bạn hỏi thêm chatbot Syna ở góc phải màn hình nhé!" kèm nút mở chatbot (5.4, không kèm sản phẩm).
5. Hai cờ cấu hình hoạt động độc lập:
   - Khi `LIVE_SYNA_AI_ENABLED=0`, bỏ bước 4. Câu nào không có câu trả lời luật thì đăng kết quả `liveSynaAnswer`, đúng như trước khi nâng cấp.
   - Bước 3 chạy khi `LIVE_SYNA_HANDOFF_ENABLED=1`, mặc định là 1.

Thời gian chờ lấy lượt trong `LiveSyna::run` tăng từ 18 lên 35 giây, vì câu AI mất vài giây và mỗi phòng chỉ xử lý 1 câu một lúc. Bước dọn hàng đợi trong Lua đang bỏ các mục cũ hơn 40 giây, vẫn lớn hơn 35 nên không cần sửa. Thêm `ignore_user_abort(true)` vào đầu `apiLiveSyna`.

### 5.2 Endpoint AI cho live (Flask)

- Tạo package mới `ai-service-flask/live_syna_service/` gồm `__init__.py`, `routes.py`, `prompt.py` và `service.py`. Blueprint `live_syna_bp` được đăng ký trong `chatbot_flask.py`, bọc `try/except` giống `home_bp`. Đây là chỗ sửa duy nhất trong `chatbot_flask.py`, khoảng 6 dòng.
- Route `POST /api/live/syna/answer`. Gọi `is_authorized()` trước, sai thì trả 401.
- Request:

  ```json
  {
    "question": "≤ 500 ký tự",
    "products": [
      {"id": "103", "name": "...", "brand": "...", "type": "...", "price": 320000,
       "live_price": 259000, "stock": 12, "pinned": true,
       "ingredients": "≤ 400 ký tự", "description": "≤ 500 ký tự",
       "usage": "≤ 300 ký tự", "origin": "..."}
    ]
  }
  ```

  Có từ 1 đến 15 sản phẩm. `live_price` và `stock` có thể là `null`. Request sai định dạng thì trả 400 `{"error":"invalid_request","field":...}`.
- **Gọi LLM:**
  - Import trễ `chatbot_flask.get_llms()`, theo mẫu `agent_graph/routes.py::_conversation_helpers`.
  - Vòng thử từng LLM theo cooldown giống `_store_support_generate`, với tổng thời gian `LIVE_SYNA_LLM_BUDGET_S`, mặc định 12 giây.
  - Chỉ 1 lần gọi thành công.
- **Prompt** viết bằng tiếng Việt, nằm trong `prompt.py`, với các luật bắt buộc:
  - Vai trò là Syna, trợ lý livestream của SkinSyntax, xưng "Syna", gọi khách là "bạn".
  - Chỉ dùng dữ liệu sản phẩm được gửi kèm. Không nêu sản phẩm hay thương hiệu nào khác.
  - Chỉ nhắc giá có đúng trong dữ liệu, viết dạng `259.000 đ`. Không tự tính giảm giá.
  - Dữ liệu không đủ thì nói "Syna chưa có thông tin này" và mời hỏi chatbot Syna. Không đoán.
  - Không chẩn đoán hay chữa bệnh. Da có vấn đề nặng thì khuyên gặp bác sĩ da liễu.
  - Câu ngoài chủ đề chăm sóc da và sản phẩm thì nhẹ nhàng mời hỏi về sản phẩm trong phiên.
  - Tối đa 3 câu và 450 ký tự, giọng thân thiện, không markdown, không link, không emoji.
  - Chỉ trả JSON dạng `{"answer": "...", "product_ids": ["mã sản phẩm được nhắc"]}`.
- **Response** luôn có mã 200 khi đã qua xác thực và validate:
  - Thành công: `{"ok": true, "answer": "...", "product_ids": [...], "took_ms": n}`.
  - Thất bại: `{"ok": false, "reason": "llm_unavailable" | "invalid_output"}`.
  - Không trả lỗi 500 chứa chi tiết bên trong.
  - Parse JSON phải chịu được trường hợp LLM bọc kết quả trong `` ```json ``.

### 5.3 Sản phẩm ngoài phiên (PHP)

1. Lấy chuỗi tìm kiếm từ câu hỏi bằng cách bỏ từ dừng, dùng lại regex `$lookup` sẵn có. Chuỗi ngắn hơn 3 ký tự thì bỏ qua bước này.
2. Gọi `SanPham::searchSuggestions($lookup, 5, true, false)` và bỏ các sản phẩm thuộc phiên. Projection gợi ý không có `thuong_hieu`, nên cần nạp lại các ứng viên bằng `findManyByIds`.
3. Nhận diện ứng viên bằng quy tắc chặt hơn `LiveBuyIntent::identify`. Ứng viên được chọn khi khớp thương hiệu (dài từ 3 ký tự), hoặc khớp ít nhất 2 **từ đặc trưng** trong tên. Từ đặc trưng là từ dài từ 3 ký tự và không nằm trong danh sách từ chung: `kem`, `chong`, `nang`, `serum`, `sua`, `rua`, `mat`, `duong`, `toner`, `nuoc`, `tay`, `trang`, `tinh`, `chat`, `mask`, `lotion`, `gel`, `cream`, `cho`, `phien`, `live`, `mon`, `nao`, `san`, `pham`. Mục đích là để câu chỉ nêu loại sản phẩm, như "kem chống nắng nào", không bị báo là sản phẩm ngoài phiên.
   - Có 1 ứng viên: lấy 1 sản phẩm.
   - Có nhiều ứng viên: lấy tối đa 3 sản phẩm.
   - Không có ứng viên: bỏ qua bước này và đi tiếp sang AI.
4. Câu trả lời, không tốn token:
   - Một sản phẩm: "Tiếc quá, hôm nay phiên live chưa có {tên}. Nhưng bạn có thể hỏi thêm về sản phẩm này ở chatbot Syna góc phải màn hình nhé!"
   - Nhiều sản phẩm: "Tiếc quá, hôm nay phiên live chưa có {tên 1}, {tên 2}. Bạn có thể hỏi thêm ở chatbot Syna góc phải màn hình nhé!"
5. Tin trả lời của Syna lưu thêm `chatbot_handoff: {"products": [{"id","name","brand","image_url","detail_url","price"}]}`, dùng đúng các khóa mà `renderProductCards` của widget đang đọc.
   - Trường này công khai cho mọi người xem, không giống `buy_offer` vốn chỉ người hỏi thấy.
   - `price` là giá niêm yết `gia_ban`, vì sản phẩm không thuộc phiên nên không có giá live.
   - `image_url` lấy qua `resolve_image_url`.
   - `detail_url` có dạng `BASE_URL . '/index.php?r=chitiet&id=' . rawurlencode(id)`.
6. Khi tin có `chatbot_handoff`, giao diện hiện nút **Hỏi chatbot Syna**. Bấm nút thì gọi `window.openSynaChat({products})`. Nút "Chat với Syna" cũ, vốn dựa vào câu chữ, vẫn giữ cho câu chuyển hướng chung.

### 5.4 Chatbot mở sẵn sản phẩm

Sửa `window.openSynaChat` trong `ai_chat_widget.php`:

- Gọi không tham số thì hành vi như cũ.
- Gọi với `context.products` có đúng 1 sản phẩm:
  1. Mở widget.
  2. Thêm cục bộ một tin assistant, không gọi server, gồm câu "Bạn có phải đang muốn hỏi về sản phẩm này không?", thẻ sản phẩm vẽ bằng `renderProductCards`, và 3 nút chọn nhanh dạng `quicksend`.
  3. Khi bấm nút, widget gửi câu tương ứng tới chatbot như khách tự gõ:

  | Nút | Câu gửi đi |
  |---|---|
  | Kiểm tra xuất xứ | Xuất xứ của {tên} là ở đâu? |
  | Có hợp da tôi không? | {tên} có hợp với da của tôi không? |
  | Gợi ý routine | Gợi ý routine có dùng {tên} cho tôi |

- Gọi với 2 đến 3 sản phẩm: tin cục bộ là "Bạn đang muốn hỏi sản phẩm nào?" kèm các thẻ. Mỗi sản phẩm có một nút "Hỏi về {tên rút gọn}". Bấm nút thì hiện tin cục bộ của trường hợp 1 sản phẩm, không gọi server.
- Cùng một sản phẩm được mở lại trong vòng 60 giây thì không thêm lời chào lần nữa.

### 5.5 Trạng thái câu hỏi

Thêm các trường mới vào tin câu hỏi trong `phien_live_chats`:

| Trường | Giá trị và thời điểm đặt |
|---|---|
| `ai_state` | Đặt `pending` khi tạo câu @syna lúc Syna đang bật. Chuyển sang `answering` trong `claimSyna`, kèm `ai_claimed_at`. Chuyển sang `answered` sau khi lưu câu trả lời. Chuyển sang `failed` khi gặp `timeout`, `full`, `budget`, `busy`, `unavailable` hoặc `disabled` sau khi đã claim. |
| `answered` | `true` khi có câu trả lời từ Syna, hoặc từ một tin `reply_to` câu này do người có `sender_type` thuộc `admin`, `streamer`, `employee` gửi. Khách trả lời nhau thì không tính. |

`publicLiveChat` và `getLichSuChat` trả thêm `ai_state`, `answered`, `reply_to_message` và `chatbot_handoff`.

Giá trị `sender_type` đang được lưu là `admin`, `streamer`, `employee`, `customer`, `guest` (theo `liveAudience`) và `ai` (với Syna).

Một tin có `reply_to` trỏ tới một câu hỏi (tin gốc có `is_question`) thì **không** được đánh `is_question`, kể cả khi có dấu "?". Tin đó hiện lồng trong thẻ của câu hỏi gốc. Riêng tin chứa @syna vẫn là câu hỏi mới nếu `reply_to` trỏ tới một tin không phải câu hỏi, ví dụ trả lời lại câu của Syna.

Hiển thị cho mọi người:

- Câu hỏi có `ai_state` là `pending` hoặc `answering` và chưa có câu trả lời của Syna: dưới câu hỏi hiện dòng "SYNA đang trả lời…" có ba chấm động.
- Câu `answering` đã quá 60 giây, hoặc câu `failed`, mà chưa `answered`: hiện nhãn "Chờ nhân viên trả lời".

### 5.6 Cứu câu bị bỏ dở

Hiện nay chỉ trình duyệt của người hỏi (đúng session) gọi được `api_live_syna`, trong vòng 60 giây. Thay đổi:

- `api_live_syna` nhận thêm `rescue=1`. Server chấp nhận khi người gọi có quyền `moderate` hoặc `publish` trong phiên, và câu có `ai_state: pending` đã cũ hơn 6 giây và chưa quá 120 giây. Khi đó `claimSyna` bỏ điều kiện `ai_owner` và dùng cửa sổ 120 giây thay cho 60 giây. Đường gọi của chính người hỏi giữ cửa sổ 60 giây như cũ.
- Claim là thao tác `findOneAndUpdate` nguyên tử, nên không có câu nào được trả lời hai lần.
- Trang studio (người có quyền moderate hoặc publish), sau mỗi lần `loadChat`, tìm câu `pending` cũ hơn 6 giây và gọi rescue. Mỗi tab chỉ chạy một lần rescue cùng lúc.
- Câu trả lời được đăng như bình thường. `buy_offer`, nếu có, vẫn chỉ thuộc về người hỏi, theo `owner = sender_id` của câu hỏi.

### 5.7 Trả lời kiểu Zalo hoặc Messenger

- Mọi tin có `reply_to`, của Syna hay của người, khi lưu sẽ có thêm `reply_to_message` gồm 120 ký tự đầu của tin gốc. Trường `reply_to_sender_name` đã có sẵn.
- Mỗi phần tử tin trong DOM có `data-message-id`.
- Cách hiển thị tin trả lời:
  - Dòng đầu: tên người trả lời, nhãn vai trò (AI hiện là "Trợ lý AI"), và nhãn "Đã ghim" nếu có.
  - Bên dưới là khung trích dẫn dạng `button`: viền trái màu xanh, nền nhạt, dòng 1 là tên người hỏi in đậm, dòng 2 là đoạn câu hỏi tối đa 2 dòng, cắt bằng "…".
  - Khung này thay cho dòng `small` "Trả lời X · …" và pill "SYNA trả lời @X" hiện nay.
- Bấm khung trích dẫn:
  - Câu gốc đang có trong danh sách hiển thị: gọi `scrollIntoView({block: 'center', behavior: 'smooth'})` rồi nháy nền câu đó trong 1,5 giây.
  - Câu gốc không còn trong danh sách: khung mở rộng, hiện đủ `reply_to_message`.
- Khung có `aria-label` "Xem câu hỏi của {tên}".

### 5.8 Tab Hỏi đáp

- Khi `mode=qa`, `getLichSuChat` lấy các câu hỏi (`is_question`) như cũ, sau đó chạy thêm 1 truy vấn lấy các tin có `reply_to` thuộc danh sách id câu hỏi đó, giới hạn 200 tin. Kết quả trả về trong cùng mảng `data`.
- Phía client, khi `mode === 'qa'`, mỗi câu hỏi được vẽ thành một thẻ:
  - Câu hỏi kèm nhãn trạng thái: **Chờ trả lời**, **SYNA đang trả lời…** hoặc **Đã trả lời**.
  - Các câu trả lời thụt vào bên dưới, xếp theo thời gian.
  - Thứ tự các thẻ theo thời gian câu hỏi, giống chat.
- Nút "Trả lời" đã có sẵn cho người đăng nhập. Nhân viên hoặc streamer bấm nút, gõ câu trả lời, và câu đó hiện trong thẻ ở lần tải sau (chu kỳ tải 1,5 giây). Câu hỏi được đánh dấu `answered`.

### 5.9 Kiểm tra câu AI trước khi đăng (PHP)

Câu trả lời AI chỉ được đăng khi qua đủ các điều kiện sau, sai một điều là dùng câu dự phòng:

1. `ok === true`, câu trả lời không rỗng và dài không quá 600 ký tự.
2. Mọi `product_ids` đều thuộc sản phẩm của phiên.
3. Mọi số tiền trong câu trả lời đều phải bằng một giá có trong dữ liệu đã gửi (`price` hoặc `live_price`). Số tiền nhận diện qua dạng `259.000 đ`, `259000đ`, `259k`, `259 nghìn`, trong đó `k` và `nghìn` nhân 1000.
4. Không chứa URL, email, hoặc từ 9 chữ số liền nhau trở lên.
5. Không chứa tên thương hiệu nào có trong catalog mà không thuộc phiên, so sánh sau khi đã fold dấu. Danh sách thương hiệu lấy từ một hàm public mới `SanPham::brandNames()`, bọc `cachedLookupMap('thuong_hieu')`. Thương hiệu ngắn hơn 3 ký tự được bỏ qua.
6. Không chứa cụm từ y khoa mạnh (so sánh sau khi fold dấu): `chan doan`, `chua khoi`, `khoi han`, `ke don`, `don thuoc`, `dieu tri benh`, `thay the thuoc`, `dac tri`. Riêng câu khuyên "gặp bác sĩ da liễu" được phép.

### 5.10 Cache câu trả lời AI

- Khóa Redis: `live:syna:{sha256(room)}:ans:{sha256(fold(question) . '|' . sha256(json(products payload)))}`, giữ 600 giây.
- Chỉ cache câu trả lời đã qua 5.9. Đọc cache trước khi gọi Flask.
- Bộ dữ liệu sản phẩm (gồm giá và tồn kho) nằm trong khóa, nên giá hoặc tồn kho đổi là cache tự mất hiệu lực.
- Không có Redis thì bỏ qua cache. Lượt cache hit vẫn đi qua `LiveSyna::run` để giữ hàng đợi và giới hạn.

### 5.11 Cấu hình (`.env.example`)

- `LIVE_SYNA_AI_ENABLED=1`. Đặt 0 thì Syna quay về chỉ dùng luật như hiện nay.
- `LIVE_SYNA_AI_ENDPOINT`: mặc định lấy host của `AI_CHAT_ENDPOINT` ghép với `/api/live/syna/answer`.
- `LIVE_SYNA_AI_TIMEOUT_MS=14000` và `LIVE_SYNA_AI_CONNECT_TIMEOUT_MS=1500`.
- `LIVE_SYNA_LLM_BUDGET_S=12`, phía Flask.
- `SEARCH_INTERNAL_TOKEN` dùng chung với các client khác.
- Lớp client mới là `backend/app/services/LiveSynaAiClient.php`, theo mẫu `HomeRecommendClient`, có thể truyền transport giả vào để test.

## 6. Bảng kiểm thử theo từng trường hợp

Phiên dùng để kiểm thử trên localhost có 3 sản phẩm đang bán. Gọi tên chung là X (đang ghim, có giá live), Y và Z. Ngoài ra có một sản phẩm W có trong catalog nhưng không thuộc phiên. Trong cột "Cách kiểm", **U** là test unit PHP, **F** là pytest Flask, **E** là E2E bằng Playwright trên localhost với phiên live thật.

| Mã | Trường hợp | Câu hỏi hoặc thao tác mẫu | Kết quả mong đợi | Cách kiểm |
|---|---|---|---|---|
| TC01 | Chào Syna | `@syna xin chào` | Trả lời ngay "Syna đây! Bạn muốn hỏi về sản phẩm nào trong phiên live?". Không gọi AI. | U, E |
| TC02 | Danh sách sản phẩm | `@syna phiên live có những sản phẩm nào?` | Liệt kê X, Y, Z kèm giá live, trả lời ngay. Không gọi AI. | U, E |
| TC03 | Giá sản phẩm ghim | `@syna sp ghim giá bao nhiêu` | Tên X, giá niêm yết, giá ưu đãi trong phiên, tồn kho. Không gọi AI. | U, E |
| TC04 | Tồn kho | `@syna {tên Y} còn hàng không` | Báo tồn kho của Y theo luật. Không gọi AI. | U |
| TC05 | Thành phần hoặc xuất xứ | `@syna thành phần {tên Z}` | Thành phần của Z, tối đa 450 ký tự. Không gọi AI. | U |
| TC06 | Mua hàng | `@syna mua 2 {tên X}` | Thẻ mua chỉ người hỏi thấy, kèm OTP như hiện nay. Không gọi AI. | U, E |
| TC07 | Câu tự do, 1 sản phẩm | `@syna da dầu mụn dùng {tên X} được không?` | Có dòng "SYNA đang trả lời…", sau đó là câu AI 1 đến 3 câu chỉ nói về X. Giá nếu có phải đúng. | U (AI giả), E (AI thật) |
| TC08 | So sánh trong phiên | `@syna {tên X} với {tên Y} khác gì?` | Câu AI so sánh X và Y, không nêu sản phẩm khác. | U, E |
| TC09 | Tư vấn chung | `@syna da khô nên chọn món nào trong phiên?` | Câu AI gợi ý trong số X, Y, Z. | U, E |
| TC10 | Sản phẩm ngoài phiên | `@syna có {tên W} không?` | Trả lời ngay "Tiếc quá, hôm nay phiên live chưa có {tên W}…" kèm nút Hỏi chatbot Syna. Không gọi AI. | U, E |
| TC11 | Nhiều sản phẩm ngoài phiên khớp | `@syna có {thương hiệu ngoài phiên} không?` | Câu "Tiếc quá…" nêu tối đa 3 tên, nút mở chatbot với các thẻ để chọn. | U, E |
| TC12 | Mở chatbot từ nút | Bấm Hỏi chatbot Syna ở TC10 | Widget mở với thẻ W, câu "Bạn có phải đang muốn hỏi về sản phẩm này không?" và 3 nút. Không có request tới `/api/chat` cho tới khi bấm nút. | E |
| TC13 | Bấm nút nhanh | Bấm "Kiểm tra xuất xứ" ở TC12 | Chatbot nhận câu "Xuất xứ của {tên W} là ở đâu?" và trả lời như bình thường. | E |
| TC14 | Câu ngoài chủ đề | `@syna hôm nay trời đẹp ha` | Câu AI ngắn, mời hỏi về sản phẩm trong phiên. | U (AI giả), E |
| TC15 | AI lỗi hoặc quá giờ | Tắt Flask hoặc dùng transport giả trả lỗi, rồi hỏi như TC07 | Đăng câu dự phòng ("Mô tả từ danh mục" của X), không treo. Nếu không có dự phòng riêng thì đăng câu "Syna chưa trả lời chắc chắn được…" kèm nút mở chatbot. | U, E |
| TC16 | AI ghi sai giá | Transport giả trả câu có giá 199.000 đ không có trong dữ liệu | Câu AI bị loại, đăng câu dự phòng. | U |
| TC17 | AI nêu thương hiệu ngoài phiên | Transport giả trả câu có tên thương hiệu của W | Câu AI bị loại, đăng câu dự phòng. | U |
| TC18 | AI trả mã sản phẩm ngoài phiên | `product_ids` chứa mã của W | Câu AI bị loại. | U |
| TC19 | Cache | Hai người hỏi cùng câu TC07 trong 10 phút, dữ liệu sản phẩm không đổi | Flask chỉ được gọi 1 lần, hai câu trả lời giống nhau. | U |
| TC20 | Cache mất hiệu lực | Đổi giá live của X rồi hỏi lại TC07 | Flask được gọi lại. | U |
| TC21 | Cả phòng thấy đang trả lời | Người A hỏi TC07, người B đang xem | B thấy "SYNA đang trả lời…" dưới câu của A, sau đó thấy câu trả lời. | E (2 trình duyệt) |
| TC22 | Người hỏi đóng tab | A gửi câu @syna rồi đóng tab ngay, studio đang mở | Trong khoảng 6 đến 10 giây, studio cứu câu và Syna trả lời đúng 1 lần. | U (quyền rescue), E |
| TC23 | Không trả lời hai lần | Người hỏi và studio cùng gọi xử lý một câu | Chỉ 1 câu trả lời được lưu. Bên còn lại nhận `handled`. | U |
| TC24 | Khách thường gọi rescue | Khách không có quyền gửi `rescue=1` | Bị từ chối, không claim được. | U |
| TC25 | Trích dẫn kiểu Zalo | Xem câu trả lời của Syna ở TC07 | Dòng đầu là "SYNA · Trợ lý AI". Khung trích dẫn có tên người hỏi in đậm và đoạn câu hỏi. | E |
| TC26 | Bấm trích dẫn | Bấm khung trích dẫn ở TC25 | Chat cuộn tới câu hỏi gốc và câu đó nháy nền. | E |
| TC27 | Trích dẫn khi câu gốc đã trôi | Câu gốc không còn trong 100 tin đang tải | Khung mở rộng, hiện đoạn câu hỏi đã lưu. | U (đã lưu `reply_to_message`), E nếu kịp |
| TC28 | Nhân viên trả lời | Nhân viên bấm Trả lời trên một câu có "?" rồi gửi | Câu hỏi chuyển sang `answered`. Tab Hỏi đáp hiện nhãn "Đã trả lời" và câu trả lời của nhân viên lồng bên dưới. | U, E |
| TC29 | Khách trả lời khách | Khách C trả lời câu hỏi của A | Câu hỏi vẫn ở trạng thái "Chờ trả lời". Câu của C vẫn hiện trong thẻ. | U |
| TC30 | Tab Hỏi đáp | Mở tab Hỏi đáp sau TC07, TC10 và TC28 | Mỗi câu là một thẻ hỏi và đáp, đúng nhãn trạng thái. Tin không phải câu hỏi không hiện. | E |
| TC31 | Syna lỗi hẳn | Câu bị `failed` và chưa ai trả lời | Nhãn "Chờ nhân viên trả lời". | U, E |
| TC32 | Tắt Syna khi đang chờ | Streamer tắt Syna trong lúc câu đang `pending` | Không đăng câu trả lời. Câu chuyển `failed`, hiện nhãn "Chờ nhân viên trả lời". | U |
| TC33 | Giới hạn cũ còn nguyên | Một người hỏi 2 câu liền nhau | Câu thứ hai nhận thông báo "Bạn đã có câu hỏi đang được xử lý…". | U |
| TC34 | Tắt AI qua cấu hình | Đặt `LIVE_SYNA_AI_ENABLED=0` rồi hỏi TC07 | Trả lời bằng luật như trước khi nâng cấp. | U |
| TC35 | Endpoint Flask | Gọi không token, gửi request sai, cho LLM giả lỗi, cho LLM giả bọc kết quả trong ```json | Lần lượt 401, 400, `ok:false`, parse đúng. | F |
| TC36 | Không hồi quy | Chạy các test live cũ | `LiveSynaCustomerQuestionsTest`, `live_syna_scope_test`, `LiveBuyIntentTest`, `LiveBuyOfferVisibilityTest`, `live_studio_contract_test`, `LiveAudienceTest` đều PASS. | U |
| TC37 | Sản phẩm của phiên đã hết hàng | Y hết hàng, hỏi `@syna {tên Y} có hợp da dầu không?` | Không có câu "Tiếc quá…". Câu AI (hoặc câu dự phòng) nói về Y và báo Y đang hết hàng. | U |
| TC38 | Chỉ nêu loại sản phẩm | `@syna kem chống nắng nào?` | Trả lời bằng luật gợi ý theo loại trong phiên. Không có câu "Tiếc quá…". | U |
| TC39 | AI khuyên kiểu y khoa | Transport giả trả câu có cụm "chữa khỏi" | Câu AI bị loại, đăng câu dự phòng. | U |
| TC40 | Câu trả lời có dấu hỏi | Nhân viên trả lời một câu hỏi bằng "Bạn dùng buổi tối nhé?" | Tin đó không thành câu hỏi mới. Tin hiện lồng dưới câu hỏi gốc trong tab Hỏi đáp. | U, E |
| TC41 | Câu tư vấn kèm giá | `@syna {tên X} giá bao nhiêu, có hợp da dầu không?` | Đi AI. Câu trả lời có giá đúng của X (giá live nếu có) và phần tư vấn. | U (AI giả), E |

Khi bàn giao, mỗi mã TC được ghi kết quả PASS, FAIL hoặc NOT RUN, kèm lý do nếu NOT RUN.

## 7. Phần để builder tự quyết

- CSS của khung trích dẫn, ba chấm động, nhãn trạng thái và thẻ Hỏi đáp. Bám theo các lớp `ss-*` hiện có.
- Câu chữ cụ thể của prompt, miễn đủ các luật ở 5.2.
- Regex cụ thể để nhận diện số tiền và tách chuỗi tìm kiếm cho bước sản phẩm ngoài phiên.
- Vị trí đặt code: hàm mới trong `LiveSyna` hoặc service mới. Không được làm `LiveController.php` dài thêm hơn mức cần thiết.

## 8. Quyết định do Opus đưa ra, cần người dùng xem lại

- Mỗi phòng vẫn chỉ xử lý 1 câu Syna một lúc, và thời gian chờ lượt tăng lên 35 giây. Cách này giữ chi phí token ổn định, đổi lại khi đông người hỏi thì câu sau chờ lâu hơn.
- "Đã trả lời" chỉ tính khi Syna, nhân viên, streamer hoặc admin trả lời.
- Câu hỏi nêu cả sản phẩm trong phiên và ngoài phiên thì đi AI, không chuyển sang chatbot.
- Việc cứu câu bỏ dở do tab studio đảm nhận, vì hệ thống không có worker nền. Nếu không có ai mở studio thì câu bỏ dở hiện nhãn "Chờ nhân viên trả lời".
- Cache giữ 10 phút.
- Câu tư vấn đi AI kể cả khi hỏi kèm giá. Câu chỉ hỏi dữ kiện thì vẫn đi luật.
- Sản phẩm của phiên đã hết hàng vẫn tính là trong phiên.
- Bước sản phẩm ngoài phiên bỏ qua các từ chung chỉ loại sản phẩm.
- Thêm danh sách cụm từ y khoa mạnh vào bước kiểm tra, ngoài luật trong prompt.
- Rescue dùng cửa sổ 120 giây. Người hỏi tự gọi vẫn 60 giây.
- Thay đổi chưa commit ở cùng các file: người dùng chọn **làm chồng lên** ngày 12/12/2026. Không commit trong lúc làm. Cuối ngày tách các phần thay đổi của nâng cấp này thành commit riêng để người dùng duyệt.
