# Mô tả kèm các hình kiến trúc live-syna-service

Phần chữ viết theo văn phong báo cáo: văn xuôi, nhãn in đậm trong đoạn, không chấm tròn, không gạch dài. Số bước khớp với số trong vòng tròn đen ở hình A. Tên file hình chưa có số hình; khi đặt vào báo cáo, bạn tự đánh số và sửa lại các câu nhắc tới hình.

Hình A, B, C ở thư mục này. Hình D, E ở `04_SoDo_Sequence/LiveSyna_moi`. Mã vẽ ở `99_MaNguon_VeHinh/gen_kientruc_live_syna.py` (A, B, C) và `99_MaNguon_VeHinh/gen_seq_live_syna.py` (D, E). Chạy bằng Python 3.12 có matplotlib; `.venv` của repo không có matplotlib.

## Hình A. Kiến trúc phân tầng luồng hỏi @Syna trong livestream

Trợ lý Syna trong livestream được tách thành một service riêng là live-syna-service, chạy độc lập với chatbot Syna. Backend PHP giữ vai trò BFF: kiểm tra phiên, lưu bình luận, xếp hàng câu hỏi và kiểm duyệt câu trả lời. Live-syna-service chỉ làm một việc là gọi LLM để trả lời câu hỏi tư vấn dựa trên dữ liệu sản phẩm trong phiên.

**Bước 1.** Customer gửi bình luận có @Syna. LiveController kiểm tra session, giới hạn 5 tin trong 20 giây, lưu bình luận vào MongoDB với trạng thái chờ trả lời và báo cho trang live biết câu hỏi đang chờ.

**Bước 2.** Trang live gọi api_live_syna với mã bình luận. LiveController nhận câu hỏi (claim) để không có hai request cùng trả lời một câu, đọc các sản phẩm đang bán trong phiên, rồi đưa câu hỏi vào hàng đợi Syna của phòng trong Redis. Mỗi phòng chỉ xử lý một câu tại một thời điểm và có hạn mức số câu mỗi phút.

**Bước 3.** Câu muốn mua được LiveBuyIntent nhận ra trước và Syna tạo sẵn đơn với giá live. Các câu còn lại chuyển cho LiveSynaResponder phân loại: câu hỏi dữ kiện (giá, tồn kho, ưu đãi) và câu hỏi về sản phẩm không có trong phiên được trả lời theo luật, không cần gọi LLM.

**Bước 4.** Với câu hỏi tư vấn, Responder tra cache câu trả lời trong Redis. Nếu chưa có, LiveSynaAiClient gửi câu hỏi kèm tối đa 15 sản phẩm của phiên tới live-syna-service qua HTTP, xác thực bằng header X-Internal-Token.

**Bước 5.** Live-syna-service kiểm tra token và dữ liệu vào; LiveSynaService dựng prompt và đặt hạn 12 giây cho cả lượt trả lời. LLM gateway lấy các client chưa bị cooldown và gọi lần lượt, Groq trước, Gemini sau. Client nào báo 429 hoặc hết quota thì nghỉ 300 giây, lượt gọi chuyển sang client kế tiếp.

**Bước 6.** Câu trả lời dạng JSON gồm answer và product_ids được trả về Backend PHP. LiveSynaGuard kiểm tra lại giá, thương hiệu và nội dung y khoa trong câu trả lời; câu hợp lệ được lưu vào cache 600 giây. Nếu LLM lỗi, quá hạn hoặc câu trả lời không qua kiểm duyệt, câu hỏi tư vấn được để lại cho nhân viên trả lời.

**Bước 7.** LiveController lưu tin trả lời của SYNA vào MongoDB, đánh dấu bình luận đã được trả lời và trả syna_chat cho trang live. Trang live hiển thị câu trả lời và báo qua LiveKit để người xem khác tải lại khung chat.

## Hình B. Kiến trúc bên trong live-syna-service

Live-syna-service được tổ chức theo kiến trúc phân tầng. **Presentation layer** là Flask Blueprint trong routes.py, nhận request, xác thực token bằng phép so sánh hằng thời gian và kiểm tra dữ liệu vào (câu hỏi tối đa 500 ký tự, từ 1 đến 15 sản phẩm). **Application layer** là LiveSynaService, giữ chính sách xử lý một câu hỏi: hạn thời gian, thứ tự thử client và đọc kết quả JSON. **Domain layer** là prompt.py, chứa 8 luật trả lời của Syna, trong đó luật quan trọng nhất là chỉ dùng dữ liệu sản phẩm trong phiên. **Infrastructure layer** là llm.py, đóng vai trò LLM gateway: tạo client cho từng nhà cung cấp, quản lý cooldown và che toàn bộ chi tiết riêng của LangChain, Groq, Gemini khỏi các tầng trên.

**Composition root.** app.py đọc cấu hình từ config.py rồi ghép các thành phần lại với nhau, nên không tầng nào tự khởi tạo phụ thuộc của mình. Nhờ đó khi kiểm thử có thể thay LLM thật bằng client giả mà không sửa code nghiệp vụ.

## Hình C. Sơ đồ triển khai live-syna-service

Live-syna-service chạy trong container riêng skinsyntax-live-syna, cùng mạng skinsyntax-net với Backend PHP, phục vụ bằng gunicorn 2 worker, mỗi worker 8 thread. Container chỉ nhận 4 biến môi trường LIVE_SYNA_* nên không thấy khóa LLM hay chuỗi kết nối database của chatbot, chạy bằng user không có quyền root và chỉ mở cổng 5004 cho chính máy chủ. Giữa chatbot Syna và live-syna-service không có kết nối nào, nên lỗi hay quá tải ở một bên không ảnh hưởng bên còn lại.

## Hình D. Sơ đồ sequence hỏi @Syna trong livestream

Sơ đồ theo quy ước sequence của báo cáo nên không cần đoạn chữ riêng. Nếu cần một câu dẫn: câu muốn mua tạo sẵn đơn với giá live, câu dữ kiện trả lời theo luật, sản phẩm ngoài phiên được mời hỏi chatbot Syna, chỉ câu tư vấn mới gọi live-syna-service.

## Hình E. Sơ đồ sequence xử lý câu hỏi trong live-syna-service

Như hình D. Nếu viết thêm: vòng lặp thử client dừng ngay khi một client trả về văn bản hoặc khi hết 12 giây; client báo 429 được đánh dấu cooldown để các request sau bỏ qua nó.
