# Tách hỏi đáp @Syna của livestream thành service độc lập

Ngày: 13/12/2026, nhánh `syna_10_11`. Thiết kế này nối tiếp `2026-12-12-live-syna-qa-upgrade-design.md`; mọi hành vi đã chốt ở bản đó (chỉ trả lời về sản phẩm trong phiên, guard, cache, câu tư vấn chờ nhân viên khi AI lỗi…) giữ nguyên, trừ phần ghi rõ ở mục "Thay đổi hành vi".

## 1. Mục đích

Bạn muốn phần hỏi đáp @Syna trong livestream có một kiến trúc cụ thể, đúng mẫu sách giáo khoa, để đưa thiết kế vào báo cáo khóa luận. Đồng thời phần này không được sửa hay làm ảnh hưởng tới chatbot.

Hiện tại phần livestream dính vào chatbot ở 4 chỗ:

1. **Chạy chung tiến trình.** Blueprint `live_syna_bp` được đăng ký trong `ai-service-flask/chatbot_service/chatbot_flask.py`, nên endpoint `/api/live/syna/answer` chạy trong cùng container `skinsyntax-ai` với chatbot. Sửa phần livestream thì phải khởi động lại chatbot; livestream quá tải thì chatbot chậm theo.
2. **Dùng chung bộ LLM của chatbot.** `live_syna_service/service.py` gọi `chatbot_flask.get_llms()`, `_get_llm_cooldown()` và `_set_llm_cooldown()`. Khi livestream làm một khóa bị giới hạn, chatbot cũng mất khóa đó 300 giây.
3. **Sửa vào widget chatbot.** Commit `910c56f3` thêm 94 dòng vào `frontend/views/components/ai_chat_widget.php` để mở chatbot kèm thẻ sản phẩm và nút `livepick`.
4. **Mượn cấu hình và tiện ích.** `LiveSynaAiClient` suy ra địa chỉ AI từ `AI_CHAT_ENDPOINT` và dùng `SEARCH_INTERNAL_TOKEN`. Các file PHP của livestream gọi `SupportKnowledge::fold()` và `SupportKnowledge::itemText()` khoảng 35 lần; `SupportKnowledge` là lớp dữ liệu hỗ trợ dùng chung giữa website và chatbot.

## 2. Mục tiêu, không làm, phản mục tiêu

Mục tiêu:
- Phần trả lời AI của livestream chạy trong một service riêng (`live-syna-service`), có mã nguồn, dependency, Dockerfile, container, cổng, token và bộ LLM riêng.
- Sau khi làm xong, mã của chatbot trở về đúng như trước khi có tính năng livestream: không còn dòng nào của livestream trong `chatbot_flask.py` và `ai_chat_widget.php`.
- Có một bản mô tả kiến trúc theo tầng, tên thành phần và mẫu thiết kế rõ ràng để vẽ sơ đồ thành phần, sơ đồ triển khai và sơ đồ tuần tự cho báo cáo (mục 6).
- Hành vi người dùng thấy được giữ nguyên, trừ nút "Hỏi chatbot Syna" (mục 5).

Không làm:
- Không đổi luật trả lời, guard, cache, hàng đợi, giới hạn tốc độ, trạng thái hỏi đáp, tab Hỏi đáp, giao diện thẻ, cứu câu hỏi bị bỏ.
- Không vẽ sơ đồ trong lần này; bạn tự vẽ từ mục 6.
- Không sửa `SupportKnowledge`, `chatbot_service`, widget chatbot ngoài việc gỡ phần livestream đã thêm.

Phản mục tiêu (làm thì coi như hỏng dù chạy được):
- Bất kỳ bước nào bắt buộc phải khởi động lại container chatbot.
- Service mới import bất cứ thứ gì từ `chatbot_service` hoặc `search_service`.
- Chatbot đổi hành vi (kể cả widget) so với trước tính năng livestream.

## 3. Phương án đã cân nhắc

| | Cách làm | Đánh đổi |
|---|---|---|
| A | Giữ mã trong `ai-service-flask/live_syna_service/`, thêm app Flask riêng, chạy container riêng từ cùng image (giống `search-worker`) | Ít việc; nhưng vẫn chung gói mã và `requirements` với chatbot, ranh giới trên sơ đồ chưa sạch |
| **B (đã chọn)** | Thư mục riêng `live-syna-service/` giống `ai-idol-service`: Dockerfile, `requirements`, test, LLM client và token riêng | Nhiều việc hơn A; ranh giới rõ, đúng mẫu "mỗi nghiệp vụ một service" |
| C | Bỏ Flask, PHP gọi thẳng LLM | Loại: PHP phải giữ khóa LLM và viết lại logic chọn nhà cung cấp, trái ranh giới của repo (AI nằm ở service Python) |

Bạn chọn B ngày 13/12/2026.

## 4. Thiết kế

### 4.1 Live Syna Service (Python)

Thư mục mới ở gốc repo:

```
live-syna-service/
  app.py              # create_app(): Flask app, đăng ký blueprint, /health
  config.py           # đọc biến môi trường một lần
  live_syna/
    __init__.py
    routes.py         # Controller: xác thực, kiểm tra dữ liệu vào, gọi service, ánh xạ lỗi
    service.py        # Use case: dựng prompt, gọi LLM theo thứ tự trong ngân sách thời gian, phân tích JSON
    prompt.py         # Prompt builder (chuyển nguyên từ live_syna_service/prompt.py)
    llm.py            # LLM gateway: dựng danh sách client Groq/Gemini, cooldown riêng của service
    errors.py         # ValidationError riêng (không mượn search_service)
  tests/              # chuyển từ ai-service-flask/tests/live_syna_service, sửa import
  requirements.txt
  README.md
Dockerfile.live-syna  # ở gốc repo, cùng chỗ với Dockerfile.ai, Dockerfile.ai-idol
```

API (giữ nguyên hợp đồng hiện tại để PHP không đổi logic):
- `POST /api/live/syna/answer`, body `{"question": str, "products": [...]}` giữ đúng các trường và giới hạn hiện có (gồm `skin_type` của bản sửa loại da). Trả `{"ok": true, "answer", "product_ids", "took_ms"}` hoặc `{"ok": false, "reason": "llm_unavailable" | "invalid_output"}` với mã HTTP như hiện tại (401 `{"error": "unauthorized"}` khi sai token, 400 `{"error": "invalid_request", "field"}` khi dữ liệu sai, 200 kèm `ok:false` khi LLM lỗi hoặc hết ngân sách).
- `GET /health` trả 200 `{"ok": true}`, không gọi LLM.

Xác thực: header `X-Internal-Token` như hiện nay (PHP đã gửi header này), so với biến `LIVE_SYNA_SERVICE_TOKEN` bằng `hmac.compare_digest`. Không đặt token thì mọi request nhận 401. Đây là điểm chặt hơn bản hiện tại: `search_service.is_authorized` cho qua request từ loopback hoặc mạng nội bộ khi chưa đặt token.

LLM gateway (`llm.py`): tự dựng client, không import chatbot. Thứ tự và model ban đầu lấy theo chatbot: Groq (`openai/gpt-oss-120b`, rồi `openai/gpt-oss-20b`) qua `ChatOpenAI` với base URL Groq, sau đó Gemini theo từng khóa (`gemini-2.5-flash`, rồi `gemini-flash-lite-latest`). Điều chỉnh ngày 14/12/2026: bỏ `gemini-flash-latest` vì đo trong container mất 44,6 giây mỗi câu, không bao giờ kịp ngân sách 12 giây; hai model còn lại trả lời trong 1,7 và 1,3 giây. `temperature=0`, `max_retries=0`. Không gọi LLM thật lúc dựng. Cooldown 300 giây khi một client lỗi giới hạn, lưu trong bộ nhớ của chính service. Ngân sách mỗi câu lấy từ `LIVE_SYNA_LLM_BUDGET_S` (mặc định 12) như hiện nay.

Khóa LLM: service chỉ đọc khóa riêng của nó, không bao giờ đọc khóa của chatbot (`GROQ_API_KEY`, `GOOGLE_API_KEY`, `GOOGLE_API_KEYS`, `GOOGLE_API_KEY_n`).
- `LIVE_SYNA_GROQ_API_KEY`: một hoặc nhiều khóa Groq, cách nhau bằng dấu phẩy (bổ sung ngày 14/12/2026 khi người dùng cấp 3 khóa). Mỗi khóa tạo đủ hai model Groq, khóa này hết lượt thì sang khóa kế, giống cách xử lý khóa Gemini.
- `LIVE_SYNA_GOOGLE_API_KEYS`: một hoặc nhiều khóa Gemini, phân cách bằng dấu phẩy, bỏ khoảng trắng và khóa trùng (cùng cách chatbot đọc `GOOGLE_API_KEYS`).
- Thiếu cả hai thì service vẫn chạy, `/health` vẫn trả 200, nhưng mỗi câu hỏi trả `{"ok": false, "reason": "llm_unavailable"}`; PHP xử lý như AI lỗi hiện nay (câu giá, giao hàng vẫn trả bằng luật; câu tư vấn chờ nhân viên). Lúc khởi động service ghi một dòng log cảnh báo thiếu khóa, không in giá trị khóa.
- `.env.example` thêm hai biến này với giá trị rỗng. Bạn tự điền khóa vào `.env`; người làm không đọc, không in giá trị `.env`.

Log: dùng `logging`, không ghi câu hỏi hay câu trả lời; chỉ ghi mã lỗi, tên nhà cung cấp, thời gian.

Container: service `live-syna-service` trong `docker-compose.yml` và `docker-compose.local.yml`, `container_name: skinsyntax-live-syna`, `gunicorn app:app` 2 worker có thread, `healthcheck` gọi `/health`, `restart: unless-stopped`. Container chỉ nhận đúng 4 biến `LIVE_SYNA_SERVICE_TOKEN`, `LIVE_SYNA_GROQ_API_KEY`, `LIVE_SYNA_GOOGLE_API_KEYS`, `LIVE_SYNA_LLM_BUDGET_S` qua `environment` (Compose lấy giá trị từ `.env`), không dùng `env_file: .env`, để khóa của chatbot và chuỗi kết nối MongoDB không lọt vào container này. Service không cần MongoDB, Redis, ChromaDB hay Neo4j, nên không có `depends_on` tới chúng.
- Máy dev: mở cổng `127.0.0.1:5004:5004` ra host (chỉ loopback), giống `ai-service` đang mở 5001, để PHP chạy bằng XAMPP hoặc server fixture `php -S` của E2E gọi được `http://127.0.0.1:5004`. Service chỉ chạy qua compose; có thể thêm khối `if __name__ == "__main__"` trong `app.py` cho tiện chạy tay (người làm tự quyết).
- Prod: thêm vào `docker-compose.prod.yml` (nơi khai báo `ai-service`), chỉ mở trong mạng nội bộ của Docker, không mở cổng ra host, không thêm route nginx. `LIVE_SYNA_AI_ENDPOINT` được đặt ở file prod khai báo `php-backend` (`docker-compose.web.prod.yml`). Các overlay prod khác không đổi.

Image: `Dockerfile.live-syna` từ `python:3.11-slim`, chỉ cài `requirements.txt` của service (flask, gunicorn, langchain-core, langchain-openai, langchain-google-genai, cùng mức phiên bản với `ai-service-flask/requirements.txt`), không có torch hay model embedding. Việc build cần tải gói từ mạng; người làm hỏi bạn trước khi build.

### 4.2 PHP backend

- `LiveSynaAiClient::fromEnv()`: địa chỉ lấy từ `LIVE_SYNA_AI_ENDPOINT`, mặc định `http://127.0.0.1:5004/api/live/syna/answer`; bỏ hẳn việc suy ra từ `AI_CHAT_ENDPOINT`. Token lấy từ `LIVE_SYNA_SERVICE_TOKEN`; thiếu token thì trả `null` (AI coi như tắt bằng cấu hình, mọi câu trả lời bằng luật như trước nâng cấp) và ghi một dòng log. Các biến timeout giữ nguyên.
- `docker-compose*.yml`: thêm `LIVE_SYNA_AI_ENDPOINT: http://live-syna-service:5004/api/live/syna/answer` cho `php-backend`.
- `.env.example`: thêm `LIVE_SYNA_SERVICE_TOKEN=` và giải thích; sửa chú thích `LIVE_SYNA_AI_ENDPOINT`.
- Lớp mới `backend/app/services/LiveText.php` với hai hàm tĩnh `fold()` và `itemText()`, chép nguyên thuật toán từ `SupportKnowledge` (hai hàm thuần, không phụ thuộc dữ liệu). Mọi chỗ dùng trong `LiveSyna.php`, `LiveSynaGuard.php`, `LiveSynaResponder.php`, `LiveBuyIntent.php` và các phần live Syna của `LiveController.php` chuyển sang `LiveText`. `SupportKnowledge.php` không đổi. Unit test hiện có phải qua nguyên vẹn; thêm một test so `LiveText::fold()` với `SupportKnowledge::fold()` trên một bộ câu mẫu tiếng Việt để chắc hai bản cho cùng kết quả.

### 4.3 Frontend

- `live-commerce.js`: nút "Hỏi chatbot Syna" gọi `window.openSynaChat()` không tham số, đúng hàm công khai chatbot đã có từ trước tính năng livestream (trang live đã dùng nó cho nút "Chat với Syna"). Bỏ việc truyền danh sách sản phẩm.
- `ai_chat_widget.php`: trả về đúng nội dung trước commit `910c56f3` (commit đó là commit cuối cùng chạm file này và file không có thay đổi chưa commit), bằng một commit mới, không viết lại lịch sử.
- Các nơi khác gọi `window.openSynaChat()` (`search-fallback.js`, `storefront-navigation.js`, `syna-mascot.js`, `e2e/chat-*.playwright.cjs`) đều gọi không tham số và đã có từ trước `910c56f3`, nên không bị ảnh hưởng; giữ nguyên. `livepick` không được dùng ở đâu khác.

### 4.4 Chatbot

- `chatbot_flask.py`: gỡ khối đăng ký `live_syna_bp` (khối `try/except` đã thêm ở commit `634182bb`), chỉ gỡ đúng các dòng đó; file đang có thay đổi chưa commit của người khác nên phải đưa vào index đúng hunk đó.
- Xóa `ai-service-flask/live_syna_service/` và `ai-service-flask/tests/live_syna_service/` sau khi đã chuyển sang service mới.
- Không khởi động lại container chatbot, không build lại image `ai-service`. Thư mục `ai-service-flask` được bind-mount vào `skinsyntax-ai` và gunicorn chạy `preload_app`, nên module `live_syna_service` đã nằm trong bộ nhớ của tiến trình đang chạy; xóa file trên đĩa không làm hỏng nó. Endpoint cũ vẫn còn cho tới lần khởi động lại tự nhiên kế tiếp, nhưng không còn ai gọi tới. Gỡ khối đăng ký và xóa thư mục trong cùng một commit, để lần khởi động lại sau đó không còn tham chiếu nào (nếu lỡ còn, khối `try/except` hiện có cũng chỉ in cảnh báo).

### 4.5 Thứ tự chuyển đổi

0. Commit riêng bản sửa loại da (`skin_type`, đang nằm chưa commit trong 8 file: `LiveSynaResponder.php`, test của nó, `live_syna_service/prompt.py`, `routes.py`, hai file test Python, fixture E2E và TC41). Unit test và pytest đã qua; E2E chạy ở bước 4 trên service mới. Việc chuyển mã ở bước 1 lấy bản trong working tree, nên bản sửa này đi theo. Ở các file dùng chung còn thay đổi chưa commit của người khác (`LiveController.php`, `live-commerce.js`, `live.php`, `chatbot_flask.py`), chỉ đưa vào index đúng các hunk của việc này.
1. Dựng `live-syna-service`, chạy test, build image (sau khi bạn đồng ý), chạy container ở cổng 5004.
2. Đổi PHP sang địa chỉ và token mới; từ đây livestream gọi service mới.
3. Gỡ phần livestream khỏi chatbot (mục 4.4) và widget (mục 4.3).
4. Chạy lại toàn bộ kiểm thử (mục 7).

Mỗi bước để hệ thống chạy được; nếu bước 1 chưa xong thì bước 2 chưa làm.

## 5. Thay đổi hành vi

- Nút "Hỏi chatbot Syna" (sau câu "Tiếc quá, phiên live chưa có …") chỉ mở chatbot như nút "Chat với Syna"; khách tự gõ câu hỏi. Không còn thẻ sản phẩm, câu hỏi lại, nút gợi ý hay `livepick` trong chatbot. Các ca TC12, TC13 và phần handoff của E2E đổi kết quả mong đợi tương ứng.
- Thiếu `LIVE_SYNA_SERVICE_TOKEN` thì AI của livestream tắt (trả lời bằng luật), thay vì gọi được nhờ token của search.

## 6. Kiến trúc để đưa vào báo cáo

Kiểu kiến trúc: phân tầng (layered) ở phía PHP theo MVC, cộng một microservice AI riêng cho nghiệp vụ hỏi đáp livestream.

| Tầng | Thành phần | Vai trò |
|---|---|---|
| Trình bày | `live.php`, `live-commerce.js`, `live_studio.php` | Ô chat, thẻ hỏi đáp, trích dẫn, tab Hỏi đáp, vòng cứu câu hỏi của nhân viên |
| Điều khiển | `LiveController` (`apiLiveChat`, `apiLiveSyna`, `apiLiveChatHistory`, `apiLiveManage`) | Nhận request, kiểm tra quyền và CSRF, gọi tầng nghiệp vụ |
| Nghiệp vụ | `LiveSyna` (hàng đợi, giới hạn, khóa claim), `LiveSynaResponder` (luật → cache → AI → guard → dự phòng), `LiveSynaGuard` (kiểm câu AI), `LiveBuyIntent` (nhận ý mua), `LiveText` (chuẩn hóa chữ) | Quyết định trả lời gì |
| Truy cập dữ liệu và tích hợp | `PhienLive` (repository → MongoDB), Redis (hàng đợi, cache, cooldown), `LiveSynaAiClient` (adapter HTTP) | Lưu trạng thái, gọi service AI |
| Service AI | `live-syna-service`: `routes` (controller) → `service` (use case, không import LangChain) → `prompt` (prompt builder) → `llm` (gateway: nhà máy client, pool có cooldown, `complete()`, `is_rate_limited()`) → Groq / Gemini | Sinh câu trả lời có căn cứ từ dữ liệu sản phẩm |

Mẫu thiết kế dùng được để trình bày:
- **Adapter / Gateway:** `LiveSynaAiClient` che giao thức HTTP của service AI; `llm.py` che API của từng nhà cung cấp.
- **Chain of Responsibility:** `LiveSynaResponder` đi lần lượt luật, cache, AI, guard, dự phòng; mắt xích nào trả lời được thì dừng.
- **Repository:** `PhienLive` gom truy cập MongoDB.
- **Cache-aside:** câu trả lời AI lưu Redis theo khóa băm câu hỏi và dữ liệu sản phẩm.
- **Graceful degradation / Fallback:** Redis sập thì trả lời bằng luật; AI lỗi thì câu tư vấn chờ nhân viên.
- **Rate limiting và idempotent claim:** giới hạn theo người hỏi và theo phòng; mỗi câu chỉ được trả lời một lần.

Sơ đồ triển khai: trình duyệt → `skinsyntax-nginx` → `skinsyntax-php` (PHP-FPM) → MongoDB, Redis, và `skinsyntax-live-syna` (cổng 5004) → Groq/Gemini. `skinsyntax-ai` (chatbot) là một node riêng, không có đường nối nào tới `skinsyntax-live-syna`.

Sơ đồ tuần tự chính (khách hỏi một câu tư vấn): trình duyệt gửi `api_live_chat` → `LiveController` lưu câu hỏi `pending` → trình duyệt gọi `api_live_syna` → `LiveSyna` claim và xếp hàng → `LiveSynaResponder` kiểm luật, cache → `LiveSynaAiClient` gọi `live-syna-service` → service dựng prompt, gọi LLM, trả JSON → `LiveSynaGuard` kiểm → lưu câu trả lời, đặt câu hỏi `answered` → các người xem nhận qua lượt poll lịch sử.

## 7. Kiểm tra khi làm xong

- pytest của service mới chạy trong thư mục `live-syna-service` với biến môi trường đặt rỗng, không chạm mạng.
- Một test khẳng định không file nào trong `live-syna-service/` import `chatbot_service` hay `search_service`.
- Unit test PHP chạy từng file như trước, thêm test `LiveText`.
- `git diff 910c56f3^ -- frontend/views/components/ai_chat_widget.php` rỗng; trong `chatbot_flask.py` không còn chữ `live_syna`.
- Chatbot không bị khởi động lại trong suốt quá trình (đối chiếu thời điểm khởi động của container `skinsyntax-ai`).
- E2E đầy đủ (`e2e/live-syna-qa.e2e.cjs`) chạy với server fixture trỏ tới `http://127.0.0.1:5004`, gồm TC41 của bản sửa loại da; cập nhật các ca handoff theo mục 5. Kiểm trên trình duyệt nút "Hỏi chatbot Syna" chỉ mở chatbot.
- `detect-changes --scope staged` trước mỗi commit.

## 8. Quyết định đã chốt

- Cách B, service độc lập (13/12/2026).
- Nút "Hỏi chatbot Syna" chỉ mở chatbot, không truyền sản phẩm (13/12/2026).
- Livestream dùng khóa LLM riêng, không dùng chung hạn mức với chatbot (13/12/2026). Bạn có sẵn khóa riêng.

Quyết định của người viết tài liệu (bạn có thể sửa khi duyệt):
- Gỡ phần livestream khỏi chatbot mà không khởi động lại chatbot (mục 4.4).
- Service chỉ chạy qua compose; máy dev mở cổng 5004 ra host, prod không mở (mục 4.1).
- Commit bản sửa loại da trước khi chuyển mã (mục 4.5 bước 0).
- Các nơi khác gọi `openSynaChat()` giữ nguyên (mục 4.3).
- Thiếu khóa LLM thì service trả `llm_unavailable` thay vì không khởi động (mục 4.1).
- Thiếu `LIVE_SYNA_SERVICE_TOKEN` thì PHP tắt AI của livestream (mục 4.2).
- Production nằm ngoài phạm vi kế hoạch này (14/12/2026): `main` chưa có phần AI của livestream (`910c56f3` không nằm trên `main`) nên production chưa từng có nó. Chừng nào `LIVE_SYNA_SERVICE_TOKEN` chưa được đặt ở production thì `LiveSynaAiClient::fromEnv()` trả `null` và livestream trả lời bằng luật y như trước khi nâng cấp AI. Bật AI ở production cần thêm công việc pipeline image bất biến: dựng image trong `production-release.yml`, nhóm `LIVE_SYNA_IMAGE` trong `scripts/deploy.sh` (`image_services`, `required_image_keys`), `build: !reset null` cùng khóa image trong `docker-compose.images.prod.yml`, `APP_SERVICES` của bộ kiểm cùng biến môi trường CI, token và khóa trong `.env` production với checksum host-input được duyệt lại, và người vận hành duyệt thay đổi môi trường của `php-backend` mà bước `compare` của deploy sẽ báo.

## 9. Để người làm tự quyết

- Cổng 5004 (các cổng 5001, 5002, 5003, 5013 đã dùng).
- Số worker và thread gunicorn, miễn đủ cho nhiều câu hỏi song song trong một phiên.
- Cách tổ chức test trong `live-syna-service/tests`.
- Chi tiết thêm service vào từng file compose prod, theo cách `ai-service` đang được khai báo ở file đó.
