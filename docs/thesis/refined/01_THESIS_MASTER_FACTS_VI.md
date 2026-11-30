# Hồ sơ sự thật nền tảng cho khóa luận

> Snapshot kiểm toán: `main@490e7c7ebfdf78784c76c6b2365e7cd965ee31c7`. Tài liệu này không đặt tên đề tài chính thức và không phân công đóng góp thành viên.

## 1. Quy ước mức bằng chứng

| Mức | Ý nghĩa sử dụng trong báo cáo/slide |
|---|---|
| `VERIFIED-CODE` | Có triển khai tại snapshot, đã xác định file, symbol hoặc endpoint. |
| `VERIFIED-ARTIFACT` | Có báo cáo/test artifact lưu trong repository; không đồng nghĩa đã chạy lại ở HEAD. |
| `PARTIALLY VERIFIED` | Có một phần mã hoặc artifact, nhưng thiếu kiểm chứng tích hợp/runtime. |
| `UNVERIFIED` | Chưa tìm được bằng chứng gốc đủ tin cậy. Không được trình bày như kết quả. |
| `CONFLICTING` | Các nguồn đo khác phạm vi, cấu hình hoặc kết quả; phải nêu điều kiện thay vì chọn số thuận lợi. |

## 2. Phạm vi hệ thống đã xác minh

SkinSyntaxVN là hệ thống thương mại điện tử mỹ phẩm có năm phân hệ kỹ thuật đáng trình bày độc lập: nền tảng E-Commerce; Recommendation System; SYNA Chatbot; AI Idol/Syna Studio; Interactive Live Commerce dùng LiveKit. Các năng lực hỗ trợ gồm Vision AI đọc nhãn, voucher/flash sale/video voucher, rewards, mobile app, mascot và voice prototype. Điểm vào web chính là `backend/public/index.php`; các dịch vụ AI chạy tách biệt qua Flask/Python và giao tiếp HTTP.

| Phân hệ | Trạng thái | Bằng chứng đại diện |
|---|---|---|
| E-Commerce | `VERIFIED-CODE`, chưa chứng minh toàn bộ E2E | `backend/public/index.php`; `backend/app/controllers/`; `backend/app/models/` |
| Recommendation | `VERIFIED-CODE`; số liệu chất lượng có giới hạn | `ai-service-flask/search_service/routes.py:74`; `recommendation_service/rcm_flask.py:76-81`; `backend/app/services/ContentBasedRecommender.php:920-1012` |
| SYNA Legacy | `VERIFIED-CODE` | `ai-service-flask/chatbot_service/chatbot_flask.py:3412-3413`; `chatbot_service/agent.py:148-330` |
| Commerce Agent v2 | `VERIFIED-CODE`, có artifact test | `agent_graph/routes.py:390,478-479`; `agent_graph/router.py:21`; `agent_graph/tools.py:26,779-780` |
| Interactive Live Commerce | `VERIFIED-CODE`, có ảnh E2E nhưng không có log tổng kết lưu kèm | `backend/app/controllers/LiveController.php:617-2824`; `e2e/live-full.e2e.cjs:2-15`; `report/live-full-e2e/` |
| AI Idol/Syna Studio | `VERIFIED-CODE`, có prompt-evaluation artifact | `ai-idol-service/app.py:53-501`; `core/pipeline.py:33-230`; `report/ai-idol-testcases/prompt-test-100-ketqua.md:19-20` |

## 3. Các ranh giới kiến trúc phải nói đúng

- Commerce Agent chỉ chuẩn bị đơn nháp. Prompt cấm tuyên bố đã tạo đơn tại `agent_graph/prompts.py:100,145`; xác nhận và OTP được PHP xử lý tại `backend/app/controllers/ChatAgentController.php:273-410`.
- Legacy Chatbot có bốn tool (`chatbot_service/agent.py:148,191,227,273,330`); Agent v2 có tối đa 11 tool theo scope (`agent_graph/tools.py:26,779-780`). Không cộng hoặc tráo hai con số.
- AI Idol tạo media dựng sẵn và có thể phát theo lịch/RTMP (`ai-idol-service/engines/broadcast_engine.py:66-101`). Interactive Live Commerce truyền audio/video thời gian thực qua LiveKit (`LiveController.php:617-800`). Hai phân hệ không đồng nhất.
- Prompt engineering là thiết kế chỉ dẫn/structured output/guardrail, không phải fine-tuning trọng số mô hình.
- MongoDB là dữ liệu nghiệp vụ; Neo4j/Chroma/Redis là các kho phục vụ graph/vector/cache/realtime và có thể suy giảm hoặc tái dựng. Không mô tả chúng là cùng một nguồn dữ liệu chuẩn.

## 4. Các số liệu được phép sử dụng

- RAGAS: 30 truy vấn × 3 cấu hình; chỉ 43/90 mẫu có judge score. Faithfulness lần lượt 0,192/0,324/0,323; latency trung bình 0,07/0,15/8,55 giây (`ai-service-flask/report/ragas-benchmark/run-20261116-full/summary.md:6,19-20`).
- Vision M7 llama: 44/50 hoạt chất trên 5 ảnh nhãn trong tổng 8 đầu vào; not-label 3/3; p50 6032 ms, p95 17343 ms (`report/label-scan-e2e/results.md:27-30`). Qwen đối chiếu sau đó: 42/50; nếu giới hạn 30 thành phần đầu thì 42/44 (`report/label-scan-e2e/ac2-qwen-2026-11-12.md:14`).
- AI Idol 100 prompt: chế độ thường 27 đạt/15 một phần/58 không đạt; tự động 50/32/18 (`report/ai-idol-testcases/prompt-test-100-ketqua.md:19-20`). Đây là artifact theo snapshot thử nghiệm, không phải tỷ lệ chính xác tổng quát.
- OTP order flow: artifact ghi `chat-agent-order` 15/15 và đơn thử đã hủy (`update_chatbot_otp_dathang.md:88`).

## 5. Các tuyên bố chưa được phép dùng như kết quả

- Router accuracy 52,5% → 92,5%: `UNVERIFIED`, chưa thấy bộ 40 mẫu và report canonical.
- “Độ chính xác recommendation toàn hệ thống”: `UNVERIFIED`; Hit@5/RAGAS chỉ đại diện dataset và cấu hình đã ghi.
- Trạng thái production/deployment hiện tại, tải đồng thời thực tế, SLA và conversion uplift: `UNVERIFIED`.
- Thông số video lấy từ Claude Artifact không thay cho việc probe file media runtime.

## 6. Đóng góp kỹ thuật có thể bảo vệ

Đóng góp nên được trình bày theo kiến trúc và cơ chế, không theo lời quảng bá: (1) tích hợp e-commerce với nhiều pipeline gợi ý có fallback; (2) agent hội thoại có tool scope, HMAC, ownership, draft–OTP–confirmation boundary; (3) livestream tương tác có media realtime, chat, pin/buy/voucher và replay; (4) pipeline AI Idol có classification, resolver, human/auto approval, media generation, scheduling và RTMP; (5) thực nghiệm có lưu artifact và công khai giới hạn.
