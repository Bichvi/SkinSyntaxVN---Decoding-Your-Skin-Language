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

## Bổ sung: độ phù hợp theo nhóm sản phẩm, không mặc định da mặt

Yêu cầu tiếp theo: kem ủ tóc Ellips Keratin 18g, mã 1400, vẫn bị hỏi có hợp da mặt vì câu hỏi được tạo ở nút bấm chứa sẵn “có phù hợp với da của tôi không?”. Lần sửa này bắt đầu tại `5b57b4e` trên nhánh `dev`; bốn file mục tiêu chưa có thay đổi chưa commit, các file đang sửa của công việc khác được giữ nguyên.

- `frontend/views/components/ai_chat_widget.php`: câu hỏi đổi thành “có phù hợp với tôi không?”, yêu cầu xét đúng loại sản phẩm và thông tin cá nhân liên quan.
- `frontend/views/chitiet.php`: nhãn truy cập của nút cũng dùng cách hỏi trung lập, bỏ mặc định “với da”.
- `ai-service-flask/agent_graph/prompts.py`: nhận diện tư vấn cho da/tóc/cơ thể; tra sản phẩm trước, hỏi tình trạng tóc cho sản phẩm tóc, dùng hồ sơ da khi có liên quan. Không tự nhắc hồ sơ da mặt hoặc chuyển sang gợi ý da mặt khi khách hỏi kem ủ tóc. Không đổi các suy luận từ thành phần thành công dụng đã được xác nhận cho vùng sử dụng khác.
- `e2e/product-fit-chat.playwright.cjs`: mở rộng từ 191 sang cả 1400; kiểm tra câu hỏi trung lập, mã sản phẩm, nhãn truy cập, câu trả lời bổ sung và bố cục.

Đối chiếu tool thật: mã 1400 có danh mục `Mặt Nạ / Kem Ủ Tóc`. Kết quả còn có Lactic Acid và các lợi ích/vấn đề `source=inferred` như “Tẩy da chết hóa học”/“Da xỉn màu”. Đây là suy luận từ thành phần, không đủ chứng minh kem ủ tóc có công dụng đó cho da đầu. Hướng dẫn AI đã yêu cầu bỏ qua suy luận sai nhóm/vùng sử dụng; không sửa dữ liệu danh mục hoặc đồ thị trong công việc này.

### Kiểm tra Ellips 1400

- Test trình duyệt mới thất bại trước khi sửa, ghi nhận nguyên câu hỏi sai “có phù hợp với da của tôi không?”. Sau sửa, 4/4 ca cho 1400 đạt: 1440px/390px × token/UI đến trước, không lặp/tràn nội dung, lựa chọn tình trạng tóc tiếp tục gửi đúng mã 1400.
- AI thật qua dịch vụ local với hồ sơ mẫu da dầu/mụn ẩn/mụn đầu đen đã trả lời về phục hồi tóc và hỏi tình trạng tóc hiện tại; không nhắc da mặt, da dầu/mụn mặt hoặc khẳng định kem ủ tóc tẩy tế bào chết da đầu. Hồ sơ mẫu không chứa tình trạng tóc nên không có kết luận cá nhân chắc chắn.

### Kiểm tra Klairs 191 và hồi quy

- 4/4 ca trình duyệt cho 191 đạt với cùng cơ chế câu hỏi trung lập. Tổng cộng browser PASS 8/8. Stream có kiểm soát dùng để kiểm tra DOM; kiểm tra chất lượng AI thật là phép kiểm riêng.
- AI thật với hồ sơ mẫu da dầu/dễ kích ứng/thâm mụn vẫn nhận đúng serum Klairs, xét hồ sơ da và hỏi thêm routine đang dùng.
- Bộ `tests/agent_graph` đạt 332 test, 1 warning sau thay đổi chính. Sau tinh chỉnh cuối về suy luận công dụng, chạy lại `tests/agent_graph/test_prompts_llm.py`: 15 test đạt.
- PHP lint hai view, `node --check e2e/product-fit-chat.playwright.cjs`, `git diff --check` các file thay đổi đều đạt. Đã xem ảnh mobile tại `output/playwright/product-fit-chat/1400-390-ui-first.png`; các ảnh khác có tiền tố mã sản phẩm/kích thước trong cùng thư mục. Dịch vụ AI local đã được khởi động lại để nạp hướng dẫn mới. Không dùng hoặc chỉnh tài khoản thật.
- Detector ghi nhận hai cảnh báo có sẵn: thẻ ảnh rỗng trong template chi tiết và viền màu bên trái của thẻ cũ trong chatbot; cả hai ở ngoài các dòng chỉnh sửa.

GitNexus: đã gọi impact trước sửa; cạnh phân giải được của `_agent_messages`/`classify` ở mức LOW, hàm inline trong view PHP không phân giải được. Chỉ mục chậm 5 commit so với HEAD. Lệnh làm mới `node .gitnexus/run.cjs analyze --index-only` thất bại do native worker không khởi động được; không coi kết quả chỉ mục cũ là bằng chứng đầy đủ. Đã đối chiếu trực tiếp handler, prompt, các nơi dùng và luồng browser/AI nêu trên. Không sửa công cụ hoặc cài package toàn hệ thống để xử lý sự cố chỉ mục.
