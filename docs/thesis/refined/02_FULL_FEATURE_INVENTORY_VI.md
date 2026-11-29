# Danh mục chức năng đầy đủ

## Ma trận chức năng

| Nhóm | Chức năng có bằng chứng | Trạng thái | Source/endpoint chính |
|---|---|---|---|
| Tài khoản | đăng ký/đăng nhập, session, hồ sơ khách, phân quyền admin/nhân viên/khách | `VERIFIED-CODE` | `backend/app/controllers/AuthController.php`; `TaiKhoanController.php`; `backend/public/index.php` |
| Catalog | sản phẩm, danh mục, thương hiệu, tìm kiếm/lọc, chi tiết, yêu thích, đánh giá/Q&A | `VERIFIED-CODE` | `SanPhamController.php`; `FavoriteController.php`; `QuanTriController.php` |
| Giao dịch | giỏ hàng, checkout, COD/chuyển khoản/VNPay, đơn hàng, trạng thái/hủy, tồn kho | `VERIFIED-CODE`; E2E toàn bộ chưa đủ | `backend/public/index.php`; `HoaDon.php`; `CheckoutCore.php`; `VnpayService.php` |
| Khuyến mại | voucher, flash sale, voucher trong live | `VERIFIED-CODE` | `Voucher.php`; `FlashSaleCampaign.php`; `LiveController.php:2548-2824` |
| Video voucher | phiên xem, trạng thái, claim reward, ví voucher | `VERIFIED-CODE` | `backend/public/index.php:263-289`; `VideoWatchController.php`; `VideoRewardCampaign.php` |
| Rewards | tổng quan, lịch sử, điểm danh, milestone | `VERIFIED-CODE` | `backend/public/index.php:294-314`; `RewardController.php`; `RewardService.php` |
| Smart Search | intent/accent normalization, lexical/semantic/graph/popularity/personal ranking | `VERIFIED-CODE` | `search_service/routes.py:74-169`; `search_service/ranker.py:102-123` |
| Home recommendation | seen/skin/concern graph sections | `VERIFIED-CODE` | `home_service/routes.py:20`; `home_service/service.py:48-86` |
| Similar products | graph similarity, leaf/popularity/skin bonus, brand cap | `VERIFIED-CODE` | `search_service/similar.py:90-124`; `search_service/config.py:79-88` |
| Smart cart | xung đột, thiếu bước routine, benefit/sold/skin score | `VERIFIED-CODE` | `search_service/cart_analyze.py:227-243`; route `routes.py:169` |
| Routine Hybrid V1 | lexical/semantic retrieval, RRF, safety/routine planning, explanation | `PARTIALLY VERIFIED` | `recommendation_service/rcm_flask.py:76-81`; `hybrid_search.py:122-195` |
| Deal/personalization | TF-IDF/cosine, hành vi mua có time decay, IMDb weighted rating | `VERIFIED-CODE` | `ContentBasedRecommender.php:637-677,920-1012`; `PersonalizedDealRanker.php:23-43,201` |
| SYNA Legacy | chat auto, SSE, 4 tools | `VERIFIED-CODE` | `chatbot_flask.py:3412-3413`; `chatbot_service/agent.py:148-330` |
| Agent v2 | 10 intent, LangGraph, tối đa 11 commerce tool, draft/OTP/order status | `VERIFIED-CODE` | `agent_graph/router.py:21`; `graph.py:728-841`; `tools.py:26,779-780` |
| Vision AI | upload ảnh/text nhãn, MIME/size validation, OCR/vision, catalog match | `VERIFIED-CODE`, có artifact M7 | `LabelScanController.php:317-440`; `label_service/routes.py:43`; `label_service/vision.py:1` |
| Voice | TTS endpoint và LiveKit voice-agent co-host | `PARTIALLY VERIFIED`/prototype | `voice-service/app.py:51-75`; `livekit-voice-agent/agent.py:107-146`; `docker-compose.yml:423-506` |
| Interactive Live | host/viewer, token, media, chat/reaction, pin/deal/cart, voucher, recording/replay | `VERIFIED-CODE`; runtime tổng thể chưa tái chạy | `LiveController.php:617-2824`; routes `backend/public/index.php:608-709` |
| AI Idol | agent, campaign/script, approval, TTS/avatar/FFmpeg, schedule/broadcast/RTMP | `VERIFIED-CODE`; phụ thuộc cấu hình/runtime | `ai-idol-service/app.py:53-501`; `core/pipeline.py:33-230`; `broadcast_engine.py:30-204` |
| Mobile | client TypeScript tồn tại trong repository | `PARTIALLY VERIFIED` | cần chốt entrypoint/build/runtime trước khi đưa vào demo; xem `mobile/` nếu dùng |
| Mascot | tài nguyên và Syna renderer/avatar phục vụ media | `PARTIALLY VERIFIED` | `ai-idol-service/engines/syna_engine.py:106-165`; `storage/avatars/` |

## Phạm vi nên thể hiện trong khóa luận

Năm phân hệ chính nên cùng xuất hiện trong sơ đồ tổng thể. E-Commerce là lõi nghiệp vụ; Recommendation và SYNA là lớp hỗ trợ quyết định/tương tác; LiveKit Live Commerce là kênh bán hàng realtime; AI Idol là chuỗi sản xuất–phát nội dung tự động. Vision, rewards, voucher, mobile, mascot và voice nên đặt trong nhóm mở rộng, nhưng vẫn ghi đúng mức xác minh.

## Những điều không suy ra từ việc “có file”

Sự tồn tại của controller/model không chứng minh quyền truy cập đúng ở mọi route, transaction nguyên tử, khả năng chịu tải hoặc deployment production. Các feature `PARTIALLY VERIFIED` chỉ được demo sau khi hoàn tất checklist tại `08_BUSINESS_TEST_PLAN_VI.md` và `10_SCREENSHOT_AND_VIDEO_CHECKLIST.md`.
