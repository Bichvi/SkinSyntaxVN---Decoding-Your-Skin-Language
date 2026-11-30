# Đặc tả kỹ thuật SYNA Chatbot

## 1. Các pipeline tách biệt

| Pipeline | Entry point | Router/tools | Vai trò |
|---|---|---|---|
| Legacy Chatbot | `POST /api/chat`, `/api/chat/auto` tại `chatbot_service/chatbot_flask.py:3412-3413` | 4 tools khai báo tại `chatbot_service/agent.py:148,191,227,273,330` | Tư vấn sản phẩm, RAG/streaming legacy |
| Commerce Agent v2 | `POST /api/agent/chat`; SSE tại `agent_graph/routes.py:390,478-479` | 10 intent; tối đa 11 scoped tools | Hội thoại thương mại, cart/draft/reorder/order status |
| Vision | PHP `chat_label_scan` → Flask `/api/label/analyze` | vision provider + catalog matching | Đọc nhãn, phân tích thành phần; không phải commerce tool |
| Voice | `/api/voices`, `/api/tts`, stream và LiveKit agent | TTS/co-host loop | `PARTIALLY VERIFIED`, không được mô tả là voice production đã đo |

## 2. Commerce Agent v2

### Intent router

Mười nhãn tại `agent_graph/router.py:21`: `ADVISE`, `PRODUCT_INFO`, `KNOWLEDGE`, `BUY`, `CART`, `ORDER_STATUS`, `STORE_SUPPORT`, `SKIN_SURVEY`, `SMALLTALK`, `OUT_OF_SCOPE`. `fast_route` ở `router.py:82` xử lý dấu hiệu rõ; trường hợp còn lại dùng structured routing. Con số 52,5% → 92,5% chưa có report canonical nên không dùng.

### LangGraph pipeline

`agent_graph/graph.py:832-841` dựng nodes/edges; route node tại `:728`. Luồng khái quát: nhận message/context → route intent → lấy context/catalog/cart/profile khi cần → bind tool theo scope → model/tool loop → guardrail → response/SSE. StateGraph được import tại `graph.py:18`.

### Tối đa 11 commerce tools

`search_products`, `get_product`, `compare_products`, `check_conflicts`, `view_cart`, `add_to_cart`, `remove_from_cart`, `get_checkout_defaults`, `prepare_order_draft`, `reorder_from_order`, `get_order_status`. `TOOL_SCOPES` ở `tools.py:26`; danh sách thực tế chỉ được build theo quyền tại `tools.py:779-780`. “Tối đa” quan trọng hơn “luôn có 11”.

### Retrieval và generation

Tool search/recommend truy cập catalog và các dịch vụ recommendation; knowledge path có thể dùng BM25/vector/graph. LLM tạo câu trả lời và tool call, nhưng dữ liệu sản phẩm/giỏ/đơn phải đến từ tool. Provider fallback nằm ở `agent_graph/llm.py:174,181`. RAG giảm rủi ro nhưng không bảo đảm không hallucination.

### Guardrail và biên giao dịch

- Guard phát hiện tuyên bố sai về draft/order tại `agent_graph/graph.py:88,511`; prompt nêu rõ agent không tạo đơn thật tại `prompts.py:100,145`.
- Tool gọi PHP internal API bằng token có HMAC; signature được so sánh constant-time tại `agent_graph/auth.py:50-57`.
- PHP chỉ mở scope cart/draft/reorder/orders tại `ChatAgentInternalController.php:102-131`; ownership vẫn phải được kiểm tra phía PHP.
- Người dùng xác nhận draft tại `ChatAgentController.php:273`; limiter/OTP/consume ở `:303-317`; phát OTP/cooldown/TTL ở `:347-411`. Agent không được vượt biên này.

### Prompt engineering

Prompt định nghĩa vai trò, giới hạn dữ liệu, schema/tool policy, quy tắc không bịa và biên draft. Đây là inference-time control, không có bằng chứng fine-tuning trọng số.

## 3. Vision và Voice

Vision PHP chỉ nhận MIME cho phép và kiểm tra bytes/MIME (`LabelScanController.php:427-440`), gửi `/api/label/analyze` (`:317-318`). Flask route tại `label_service/routes.py:43`; service có validation và chủ trương không log ảnh/ingredient/email (`label_service/service.py:5,92-114,277`). Voice service có API ở `voice-service/app.py:51-75`; `livekit-voice-agent/agent.py:107-146` gọi TTS và publish track, nhưng chưa có artifact tải/độ trễ production.

## 4. Bằng chứng kiểm thử được phép nêu

- Suite chatbot 100 tình huống là composite: 83 live API + 15 fixtures + 2 PHP sessions theo artifact Phase 01; không gọi là 100 yêu cầu homogeneous.
- Artifact order ghi `chat-agent-order` 15/15 (`update_chatbot_otp_dathang.md:88`) và `chat-agent-changes` 27/27 (`:87`); các đơn test đã hủy.
- SMTP có giai đoạn chưa cấu hình và chỉ mới kiểm tra AUTH 235, chưa gửi mã thật (`update_chatbot_otp_dathang.md:46-56`). Vì vậy không tuyên bố email production đã xác minh.
