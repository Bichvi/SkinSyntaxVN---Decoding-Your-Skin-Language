# Sửa luồng hỏi độ phù hợp của sản phẩm — 03/12/2026

Phạm vi: nút `✦ Hỏi AI độ phù hợp →` tại `index.php?r=chitiet&id=191`, ngữ cảnh chatbot v2 và hiển thị câu hỏi bổ sung. Môi trường xác minh là Docker local trên cổng 8080. Working tree ban đầu là nhánh `dev`, commit `f81acd7`, đã có nhiều thay đổi của các công việc khác; các thay đổi đó được giữ nguyên. Không commit, push hoặc thay đổi schema/dữ liệu tài khoản.

## Nguyên nhân và thay đổi

- `frontend/views/components/ai_chat_widget.php` và `frontend/public/assets/js/chat-agent-stream.js`: luồng v2 trước đây chỉ gửi câu hỏi/mã hội thoại, trong khi luồng cũ đã gửi `current_product_id`. Nay cả hai luồng đều gửi mã sản phẩm đang xem, bao gồm khi trả lời câu hỏi bổ sung.
- `backend/app/controllers/ChatAgentController.php`: chuyển tiếp mã sản phẩm dạng chuỗi hợp lệ, tối đa 64 ký tự chữ/số/gạch dưới/gạch ngang. Hồ sơ da tiếp tục được lấy ở server từ tài khoản và hồ sơ đã chọn; không chấp nhận hồ sơ tự khai từ client.
- `ai-service-flask/agent_graph/{routes,tools,router,graph,prompts}.py`: truyền mã sản phẩm qua ngữ cảnh lượt chat, cung cấp hồ sơ da cho bộ phân loại và yêu cầu trợ lý tra `get_product` trước khi đánh giá. Khi mã sản phẩm đã rõ và chỉ có ý định tư vấn/thông tin sản phẩm, việc hỏi thêm thông tin da do trợ lý tư vấn xử lý, tránh bộ phân loại chặn trước khi đọc hồ sơ.
- Giao diện trước đây tạo thêm một tin nhắn rỗng cho sự kiện `ui`, đặt phần `ui` sau thẻ đóng bong bóng; server còn gửi cùng câu hỏi bằng sự kiện `token`. Nay dùng một tin nhắn cho nội dung và UI, đặt UI trong bong bóng, chỉ hiển thị câu hỏi một lần và giữ các lựa chọn trả lời. Dạng tin nhắn cũ có cùng câu hỏi ở hai mục liền nhau được gộp khi render; mục rỗng không có nội dung/thẻ được bỏ qua. Thêm giới hạn co giãn và ngắt chuỗi dài trong bong bóng.

Quyết định: `COMBINE` cách truyền mã sản phẩm của luồng cũ với streaming v2; `KEEP CURRENT` nguồn hồ sơ server và quyền truy cập hiện có. Các trường mới đều là tùy chọn, không đổi hợp đồng đặt hàng/thanh toán.

## Kiểm chứng

| Lệnh / phép kiểm tra | Kết quả |
| --- | --- |
| `python -m pytest tests/agent_graph -q --disable-warnings` trong `ai-service-flask` | PASS: 332 test, 1 warning. Bao gồm kiểm tra hồ sơ vào router, mã sản phẩm vào Flask/graph, dữ liệu sai kiểu và gọi tool đúng mã 191 dù router muốn hỏi lại loại da. |
| `node --test frontend/public/assets/js/tests/chat-agent-stream.test.js` | PASS: 24 test, gồm gửi mã sản phẩm và giữ lựa chọn mà không lặp câu hỏi. |
| `docker exec skinsyntax-php php /var/www/html/tests/unit/ChatAgentStreamTest.php` | PASS: 41 kiểm tra, gồm nguồn hồ sơ server, mã sản phẩm hợp lệ/sai và các ràng buộc session/origin. |
| `node e2e/product-fit-chat.playwright.cjs` | PASS: 4 ca trên trang PHP thật ở 1440px/390px, hai thứ tự sự kiện token/UI, chế độ phóng to, không tràn ngang và nút trả lời tiếp tục gửi mã 191. Stream được giả lập có kiểm soát để kiểm chứng DOM, không dùng kết quả này để đánh giá chất lượng mô hình. |
| `php -l` hai file PHP liên quan, `node --check` script chat và E2E, `git diff --check` các file liên quan | PASS. |
| Luồng AI thật qua dịch vụ local, hồ sơ mẫu da dầu/dễ kích ứng/thâm mụn, sản phẩm 191 | Trả thông tin serum Klairs, giá 296.000đ và xét hồ sơ mẫu thay vì hỏi lại loại da. Không dùng hoặc chỉnh tài khoản thật. |
| Trình duyệt gọi AI thật khi chưa đăng nhập | Nêu đúng sản phẩm 191 rồi hỏi loại da/vấn đề còn thiếu; phần UI nằm trong bong bóng. |

Các test mới phía JavaScript, PHP và browser đã thất bại với mã trước khi sửa, sau đó đạt với bản sửa. Test graph dùng mô hình/tool giả lập; kiểm tra AI thật là kiểm tra riêng và không khẳng định mọi câu sinh trong tương lai đều chính xác.

Ảnh tại `output/playwright/product-fit-chat/`: các bản 390px/1440px với stream kiểm soát và ảnh `1440-live.png` của phản hồi AI thật. Đã xem ảnh desktop/mobile sau khi render. Dịch vụ `skinsyntax-ai` local đã được khởi động lại để nạp mã Python mới.

GitNexus: `buildOutboundBody`, `classify`, `build_graph`, `_agent_messages`, `ToolContext`, `renderUi` cho mức LOW ở các cạnh phân giải được. View PHP và đăng ký route động có kết quả UNKNOWN; đã đối chiếu nơi gọi bằng source và các test thực thi. Không coi cạnh rỗng là không ảnh hưởng. Chỉ mục cùng commit nhưng chưa phản ánh toàn bộ thay đổi chưa commit trong working tree.

Detector giao diện báo một cảnh báo có sẵn về `border-left: 4px solid #e0a100` ở style thẻ cũ, ngoài phần sửa; không đổi nhận diện của component đó trong công việc này. Chưa kiểm tra bằng tài khoản thật của người dùng; nguồn hồ sơ đã chọn được kiểm tra qua resolver phía PHP và hồ sơ mẫu trong luồng AI.
