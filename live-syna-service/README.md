# live-syna-service

Service Flask độc lập trả lời câu hỏi @Syna trong livestream. Service nhận câu hỏi cùng danh sách sản phẩm của phiên live, gọi LLM (Groq rồi Gemini) và trả về câu trả lời kèm các mã sản phẩm được nhắc tới. Service không phụ thuộc `ai-service-flask`.

## API

- `GET /health`: trả `200 {"ok": true}`, không cần token, không gọi LLM.
- `POST /api/live/syna/answer`: header `X-Internal-Token`, body `{"question": str, "products": [..]}` (câu hỏi tối đa 500 ký tự, 1 đến 15 sản phẩm).
  - Thành công: `{"ok": true, "answer", "product_ids", "took_ms"}`.
  - Không có LLM dùng được hoặc kết quả không hợp lệ: `{"ok": false, "reason": "llm_unavailable" | "invalid_output"}`.
  - Sai hoặc thiếu token: 401 `{"error": "unauthorized"}`. Body hỏng: 400 `{"error": "invalid_request", "field": ...}`.

## Biến môi trường

- `LIVE_SYNA_SERVICE_TOKEN`: token nội bộ; để trống thì mọi yêu cầu bị từ chối 401.
- `LIVE_SYNA_GROQ_API_KEY`: một hoặc nhiều khóa Groq, cách nhau bằng dấu phẩy.
- `LIVE_SYNA_GOOGLE_API_KEYS`: các khóa Gemini, phân cách bằng dấu phẩy.
- `LIVE_SYNA_LLM_BUDGET_S`: ngân sách thời gian gọi LLM cho mỗi câu, mặc định 12 giây.

Service không đọc `GROQ_API_KEY`, `GOOGLE_API_KEY` hay `SEARCH_INTERNAL_TOKEN`.

## Chạy bằng compose

Service `live-syna-service` (container `skinsyntax-live-syna`, cổng 5004). Chỉ dựng riêng service này:

```
docker compose up -d --no-deps live-syna-service
```

Chạy trực tiếp trong container hoặc Linux: `gunicorn -b 0.0.0.0:5004 app:app`. `gunicorn` chỉ chạy trên Linux (container); trên Windows hãy chạy từ thư mục này bằng `../.venv/Scripts/python.exe -m flask --app app run --port 5004` (đặt thêm `LIVE_SYNA_SERVICE_TOKEN` và các khóa LLM nếu cần; nếu container `skinsyntax-live-syna` đang chiếm cổng 5004 thì dùng cổng khác). Compose chỉ mở cổng này ở `127.0.0.1:5004` trên máy chủ.

## Test

Chạy trong thư mục này, với biến môi trường đặt rỗng:

```
LIVE_SYNA_SERVICE_TOKEN= LIVE_SYNA_GROQ_API_KEY= LIVE_SYNA_GOOGLE_API_KEYS= LIVE_SYNA_LLM_BUDGET_S= GROQ_API_KEY= GOOGLE_API_KEY= GOOGLE_API_KEYS= python -m pytest tests -q -p no:cacheprovider
```
