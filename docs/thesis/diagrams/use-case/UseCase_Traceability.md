# Truy vết Use Case tới mã nguồn

## Mốc tái lập

| Thuộc tính | Giá trị |
| --- | --- |
| Repository | `SkinSyntaxVN---Decoding-Your-Skin-Language-1` |
| Branch | `main` |
| Commit | `490e7c7ebfdf78784c76c6b2365e7cd965ee31c7` |
| Ngày khảo sát | 25/11/2026 (Asia/Bangkok) |
| Entrypoint web | `backend/public/index.php` qua Nginx/PHP-FPM |
| Nguồn quyền | `frontend/views/helpers.php`; guard trong controllers |

## Truy vết theo phân hệ

| Use Case | Route/endpoint | Handler/service/model | Bằng chứng và giới hạn |
| --- | --- | --- | --- |
| Xem/tìm kiếm sản phẩm | `tatca`, `danhsach`, `danhmuc`, `timkiem`, `live_search`, `api_smart_search` | `SanPhamController`, `HomeController`, `SearchRecommendClient` | Dispatch tại `backend/public/index.php:196-248,372-385`; tìm kiếm AI có fallback. |
| Xem chi tiết/tương tự/routine | `chitiet`, `similar_products`, `routine_recommendations` | `SanPhamController::chitiet/similarProducts/routineRecommendations` | `backend/public/index.php:230-242`; `backend/app/controllers/SanPhamController.php:709-1138`. |
| Đăng ký/xác thực | `xulydangky`, `dangnhap`, `xulydangnhap`, `auth_social*` | `AuthController`, `NguoiDung`, `AuthThrottle`, `Mailer` | `backend/public/index.php:491-539`; local login tại `AuthController.php:313-390`. |
| Quản lý hồ sơ | `hoso`, `capnhatthongtin`, `capnhathoso`, `tao_hoso_da`, `chon_hoso_da` | `TaiKhoanController`, `TaiKhoan` | `backend/public/index.php:470-482,543-568`; các write handler dùng `requireLogin()`. |
| Yêu thích | `favorite_toggle`, `favorite_list` | `FavoriteController`, `ProductFavorite` | `backend/public/index.php:175-183`. |
| Giỏ hàng | `them_gio_hang*`, `giohang`, `capnhat_sl_giohang`, `xoa_gio_hang` | `SanPhamController::addToCartAjax`, `HomeController::giohang/xoaGioHang` | `backend/public/index.php:318-349`; giỏ được giữ trong session. |
| Phân tích giỏ | `cart_analyze`; AI `/api/cart/analyze` | `SanPhamController::cartInsights`, `search_service/routes.py` | Web dispatch `backend/public/index.php:248-252`; AI endpoint `ai-service-flask/search_service/routes.py:169`. |
| Checkout/đặt hàng | `chuandaithanhtoan`, `thanhtoan`, `xulydathang` | `HomeController`, `CheckoutCore`, `HoaDon` | `HomeController.php:5542-5976`; đăng nhập bắt buộc tại `5589-5599` và `5803-5818`. |
| Voucher/điểm | `apdung_voucher`, `bo_voucher`, `apdung_diem`, `bo_diem` | `HomeController`, `Voucher`, reward services | `backend/public/index.php:592-607`; Customer-only trong route map cho voucher. |
| VNPAY | `vnpay_return`, `vnpay_ipn`, `vnpay_repay` | `HomeController`, `VnpayService` | `backend/public/index.php:358-369`; `HomeController.php:5977-6151`. |
| SePay/chuyển khoản | `payment_autocheck`, `admin_sepay_webhook`, `admin_sepay_manual_sync` | `HomeController` | `backend/public/index.php:354-365,963-969`; webhook tại `HomeController.php:6420-6498`. |
| Hủy đơn | `huydon`, `huydonhang` | `QuanTriController::customerOrderCancel` | Dispatch `backend/public/index.php:568-573`; guard `khach_hang` tại `QuanTriController.php:1755`. |
| Đánh giá/hỏi đáp | `guidanhgia`, `danhgia_sanpham`, `guicauhoi`, `hoidap_sanpham` | `QuanTriController::customerReviewSave/customerQuestionSave`, `DanhGia`, `HoiDap` | `backend/public/index.php:574-583`; guard Customer trong route map và handler. |
| Chat hỗ trợ | `lichsuchat`, `chat_send`, các route store assistance | `QuanTriController::customerChat/customerChatSend`, `ChatController` | `backend/public/index.php:584-591`; `QuanTriController.php:1663-1692`. |
| Chatbot AI | `ai_chat_api`, `ai_chat_assistant`, `ai_chat_stream` | `HomeController`; AI `/api/chat/auto`, `/api/agent/chat` | Web `backend/public/index.php:409-447`; AI `chatbot_flask.py:3412-3567`, `agent_graph/routes.py:390`. |
| Lịch sử chat AI | `ai_chat_get_conversations/messages/create/delete` | `HomeController`; AI conversation endpoints | Web `backend/public/index.php:414-429`; AI `chatbot_flask.py:3682-3800`. |
| Gợi ý sản phẩm | `goiy`, `goiy_api`, `routine_recommendations`, `similar_products` | `RecommendationClient`, `HomeRecommendClient`; AI recommendation/search routes | `backend/public/index.php:234-242,389-408`; AI `recommendation/routes.py:30-110`, `search_service/routes.py:74-168`. |
| Phân tích nhãn | `chat_label_scan`; AI `/api/label/analyze` | `LabelScanController`, `label_service` | Web `backend/public/index.php:253-258`; AI `label_service/routes.py:43`. |
| Staff dashboard/đơn | `staff_dashboard`, `staff_orders`, `staff_order_status` | `QuanTriController::staffDashboard/staffOrders/staffOrderStatus` | Dispatch `backend/public/index.php:971-983`; guard cả admin/nhanvien tại `QuanTriController.php:1034-1102`. |
| Staff sản phẩm | `staff_products`, `staff_product_create/edit/delete` | `QuanTriController` staff product handlers | Dispatch `backend/public/index.php:984-1002`; guard cả admin/nhanvien tại `QuanTriController.php:1103-1417`. |
| Staff review/chat | `staff_reviews`, `staff_review_reply`, `staff_chats/state/send` | `QuanTriController` | Dispatch `backend/public/index.php:1003-1020`; guards tại `QuanTriController.php:1467-1583`. |
| Quản lý live | `admin_lives`, `admin_live_*`, các API live | `QuanTriController`, `LiveController`, `PhienLive`, `LiveKitEgressService` | Web `backend/public/index.php:608-709,841-862`; `route_access_map()` cho admin/nhanvien ở các route đã liệt kê. |
| Admin sản phẩm/danh mục | `admin_sp*`, `admin_categories*`, inventory routes | `QuanTriController`, `AdminInventoryController`, `AdminTagController` | `backend/public/index.php:726-788,879-895`; controller chuyên biệt dùng `requireAdmin()`. |
| Admin voucher/flash sale | `admin_vouchers*`, `admin_flash_sale*` | `QuanTriController`, `Voucher`, `FlashSaleCampaign` | `backend/public/index.php:805-837,865-878`; admin-only. |
| Admin người dùng | `admin_users`, `admin_customer_*`, `admin_staff_*` | `QuanTriController`, `QuanTri`, `NguoiDung` | `backend/public/index.php:897-922`; admin-only. |
| Admin kiểm duyệt/báo cáo | `admin_reviews*`, `admin_questions*`, `admin_reports`, `admin_feature_feedback` | `QuanTriController`, `TaiKhoanController`, `ThongKe` | `backend/public/index.php:923-959`; admin và staff được phân biệt tại handler. |
| Admin AI Idol/video | `admin_ai_idol*`, `admin_ai_product_videos` | `backend/app/routes/ai_idol.php`, `AdminAiIdolController` | Route module được gọi tại `backend/public/index.php:137-153`; quyền admin được kiểm tra trong module/controller. |

## Luồng dữ liệu rút gọn

1. Trình duyệt gọi `backend/public/index.php?r=...` qua Nginx/PHP-FPM.
2. Entrypoint nạp helper phiên/vai trò và dispatch tới controller.
3. Controller áp dụng guard, gọi model/service MongoDB/Redis hoặc BFF nội bộ.
4. Với AI, PHP gọi Flask AI service; AI service truy vấn MongoDB/ChromaDB/Redis và có thể gọi nhà cung cấp LLM/Vision.
5. Với thanh toán, hệ thống chuyển hướng/gọi VNPAY hoặc hiển thị chuyển khoản QR; callback/IPN/webhook quay lại handler xác minh.

## Tuyên bố không được suy diễn

- Không khẳng định mọi route đã chạy E2E trên commit này; tài liệu chứng minh sự tồn tại và guard bằng phân tích tĩnh.
- Không coi script trong `tests/`, `experiments/` hay `scripts/` là chức năng production nếu không có dispatch từ entrypoint.
- Không mô hình hóa “quản lý thương hiệu”, “đơn vị vận chuyển” hoặc “hoàn tiền” vì chưa thấy interface nghiệp vụ độc lập đủ bằng chứng.
