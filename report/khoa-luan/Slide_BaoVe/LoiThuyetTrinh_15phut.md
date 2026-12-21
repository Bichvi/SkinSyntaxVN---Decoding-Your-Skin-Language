# Lời thuyết trình bảo vệ SkinSyntaxVN (15 phút)

Tổng thời lượng dự kiến: phần trình bày 11 phút, phần demo 3 phút 40 giây, chừa khoảng 20 giây dự phòng. Gợi ý chia vai: người thứ nhất nói từ slide 1 đến slide 10 và dẫn demo 1 (gợi ý và chatbot), người thứ hai nói từ slide 11 đến slide 17 và dẫn demo 2 (Syna - KOC ảo). Hai bạn có thể đổi vai tùy phần mình làm chính.

Nguyên tắc xuyên suốt: mỗi slide chỉ chốt một ý, nói con số trước rồi mới giải thích. Không đọc chữ trên slide, hội đồng tự đọc được. Nếu trễ giờ, lướt nhanh slide 5 và slide 13.

## Slide 1. Bìa (0:00 đến 0:20)

Kính chào quý thầy cô trong hội đồng. Nhóm em gồm Vũ Bích Vi và Lâm Nguyễn Mỹ Ngọc, dưới sự hướng dẫn của cô Phạm Thị Xuân Hiền. Đề tài của nhóm là SkinSyntaxVN, website thương mại điện tử mỹ phẩm tích hợp gợi ý cá nhân hóa, chatbot LLM-RAG và tạo video nhân vật ảo. Bạn mèo trên màn hình là Syna, cũng chính là nhân vật sẽ tư vấn và làm video trong phần demo hôm nay.

## Slide 2. Nội dung trình bày (0:20 đến 0:40)

Bài trình bày đi theo tám phần, từ bài toán đến demo. Hai phần nhóm em muốn hội đồng chú ý nhất là phần hiện thực, gồm chatbot SYNA và Syna - KOC ảo, và phần demo trên hệ thống đang chạy thật.

## Slide 3. Bài toán (0:40 đến 1:40)

Nhóm em bắt đầu từ một câu hỏi rất đời thường: mua mỹ phẩm online thì ai tư vấn cho mình? Khảo sát 141 người, gồm khách hàng, nhân viên và chủ cửa hàng, cho ba con số đáng chú ý.

Ở phía khách hàng, 78% không biết những hoạt chất nào không nên dùng chung, và 89% muốn được cảnh báo ngay khi giỏ hàng có thành phần xung đột. Ở khâu tư vấn, 78% phải chờ lâu hoặc không nhận được câu trả lời chuyên môn, trong khi 90% sẵn sàng hỏi một trợ lý AI trực 24/7. Ở phía chủ cửa hàng, 94% không đủ người để ra video đều đặn mỗi tuần.

Tóm lại, khách thiếu tư vấn, còn cửa hàng thiếu người. SkinSyntaxVN giải cả hai đầu: gợi ý theo làn da, chatbot tư vấn trên chính dữ liệu cửa hàng, và một KOC ảo tự làm video.

## Slide 4. Mục tiêu và 4 trụ cột (1:40 đến 2:25)

Hệ thống có bốn trụ cột. Thứ nhất là gợi ý cá nhân hóa theo hồ sơ da, mỗi gợi ý đều có lý do vì sao phù hợp. Thứ hai là chatbot SYNA, không chỉ trả lời mà còn đặt hàng được ngay trong khung chat. Thứ ba là Syna - KOC ảo tự viết kịch bản và dựng video. Thứ tư là lớp an toàn thành phần với 11 luật và 55 cặp hoạt chất xung đột. Hai trụ cột ở giữa là phần nổi bật nhất và là trọng tâm của bài hôm nay.

## Slide 5. Tác nhân và use case (2:25 đến 2:55)

Hệ thống phục vụ bốn nhóm người dùng: khách vãng lai, khách hàng, nhân viên và quản trị viên, với 82 use case và use case con đã đặc tả. Ba use case trọng tâm là UC25 chat với SYNA, UC43 quản lý tạo video sản phẩm và UC16.4 kiểm tra xung đột trong giỏ hàng.

## Slide 6. Kiến trúc tổng thể (2:55 đến 3:45)

Về kiến trúc, hệ thống chạy bằng Docker Compose, chia ba tầng. Trình duyệt đi qua Caddy cấp HTTPS, rồi Nginx, vào PHP Backend. PHP vừa làm website, vừa làm lớp BFF đứng trước các dịch vụ AI.

Điểm thiết kế quan trọng nhất là người dùng không bao giờ gọi thẳng dịch vụ AI. PHP gọi AI Service và dịch vụ Syna qua HTTP nội bộ có mã xác thực riêng. Nhờ vậy mọi quyền hạn, giá tiền và đơn hàng luôn do PHP kiểm soát. Dữ liệu chia cho đúng việc: MongoDB Atlas cho nghiệp vụ, Redis cho cache và hàng đợi, ChromaDB cho vector, Neo4j cho đồ thị tri thức sản phẩm.

## Slide 7. Sequence của use case trọng tâm (3:45 đến 4:55)

Đây là luồng quan trọng nhất: khách chat với SYNA rồi mua hàng ngay trong khung chat. Khách gửi câu hỏi, PHP xác thực phiên và gắn phạm vi quyền. AI Service định tuyến câu hỏi vào một trong 10 ý định. Nếu là câu hỏi tư vấn, hệ thống tìm kiếm lai BM25 cộng vector, hợp nhất bằng RRF, rồi đưa ngữ cảnh cho LLM sinh câu trả lời, trả về dạng luồng kèm thẻ sản phẩm.

Khi khách nói "mua sản phẩm này", agent chỉ được tạo đơn nháp. Khách xem lại đơn, nhập OTP, và chỉ khi đó PHP mới kiểm tra giá, tồn kho rồi tạo đơn thật. Ba con số bên dưới cho thấy luồng này chạy đúng: định tuyến đúng 92,5%, công cụ đồ thị định tuyến đúng 32 trên 32 câu, và một lượt tìm kiếm mất từ 153 đến 784 mili giây.

## Slide 8. Chatbot SYNA với LangGraph (4:55 đến 5:35)

Bên trong, SYNA là một đồ thị trạng thái LangGraph bốn nút. Nút route phân loại ý định, kể cả câu có nhiều ý định thì xếp hàng xử lý lần lượt. Câu hỏi kiến thức đi nhánh RAG. Câu hỏi mua bán đi nhánh agent có 11 công cụ: tìm, so sánh, kiểm tra xung đột, giỏ hàng, đơn nháp, tra cứu đơn.

Điểm nhóm em tâm đắc là chịu lỗi từng phần: nếu Neo4j quá hạn hay LLM hết hạn mức, hệ thống chuyển sang phương án dự phòng chứ không báo lỗi cho khách.

## Slide 9. Truy xuất lai RRF (5:35 đến 6:15)

Vì sao chọn RRF? Nhóm em so ba cấu hình trên 30 câu hỏi. RRF tăng Hit@5 từ 0,667 lên 0,700 và Faithfulness từ 0,648 lên 0,681 so với chỉ dùng vector, trong khi độ trễ chỉ tăng 0,06 giây. Rerank cho điểm cao hơn một chút nhưng mất hơn 5 giây, nên nhóm em chỉ rerank 10 sản phẩm đầu trong giới hạn 400 mili giây. Câu hỏi nhiều điều kiện như loại da, giá, thành phần cần tránh thì đi Neo4j, quá 600 mili giây thì tự chuyển về RAG.

## Slide 10. Mua hàng trong khung chat (6:15 đến 6:45)

Nguyên tắc ở đây rất rõ: LLM không bao giờ tự tạo đơn. Agent chỉ thêm giỏ hoặc chuẩn bị đơn nháp. PHP kiểm tra quyền, giá, tồn kho và xung đột thành phần, khách xác nhận bằng OTP, rồi PHP mới ghi đơn vào MongoDB. Nhờ vậy, kể cả khi mô hình trả lời sai, giao dịch vẫn an toàn.

Câu chuyển: Đó là phần tư vấn. Phần tiếp theo giải bài toán thứ hai, cửa hàng thiếu người làm nội dung.

## Slide 11. Syna - KOC ảo, 9 bước (6:45 đến 7:30)

Quản trị viên chỉ cần giao một câu, ví dụ "làm video cho 5 kem chống nắng bán chạy". Syna tự đi qua 9 bước: lấy dữ liệu sản phẩm và giá, truy xuất kiến thức hoạt chất, viết kịch bản, kiểm tra và tự sửa, duyệt, tạo giọng đọc, dựng hình nhân vật, hậu kỳ, rồi xuất bản lên trang sản phẩm.

Có hai chế độ duyệt: thủ công thì dừng chờ quản trị viên, tự động thì đạt kiểm tra mới đăng. Các bước được Celery lưu lại nên máy khởi động lại vẫn chạy tiếp, và việc đăng lên nền tảng bên ngoài bị khóa mặc định.

## Slide 12. Hai agent viết kịch bản (7:30 đến 8:05)

Kịch bản do hai agent CrewAI viết nối tiếp. Agent Biên kịch có nhiệt độ cao hơn để viết tự nhiên. Agent Biên tập có nhiệt độ thấp, soát 5 tiêu chí và sửa trực tiếp. Sau đó vòng kiểm duyệt đối chiếu với dữ liệu gốc và tự sửa tối đa 3 lần, vẫn lỗi thì chuyển cho người duyệt. Nói ngắn gọn: AI viết, AI soát, nhưng dữ liệu gốc của cửa hàng luôn là trọng tài.

## Slide 13. Tính năng nền (8:05 đến 8:30)

Ngoài hai phần trọng tâm, hệ thống có các tính năng nền giúp khách chọn đúng sản phẩm: gợi ý theo hồ sơ da, tìm kiếm hiểu không dấu và viết tắt, đồ thị tri thức Neo4j, cảnh báo xung đột trong giỏ chỉ mất 46 mili giây ở phân vị 95, đọc nhãn thành phần từ ảnh và livestream bán hàng.

## Slide 14. Thực nghiệm chatbot (8:30 đến 9:15)

Về đánh giá chatbot, nhóm em nói thẳng cả điểm mạnh và điểm yếu. Bộ định tuyến đúng 37 trên 40 câu, tức 92,5%, điểm yếu là ý định mua hàng khi khách nói ngắn và gián tiếp. Công cụ đồ thị định tuyến đúng cả 32 câu và đạt toàn bộ ràng buộc ở 31 câu, câu còn lại quá hạn nên chuyển sang RAG. Quan trọng nhất là không có sản phẩm nào trả về sai điều kiện của khách. Ở phần truy xuất, RRF tốt hơn chỉ dùng vector, nhưng chênh lệch tương ứng một câu trên ba mươi nên nhóm em không nói quá mức.

## Slide 15. Thực nghiệm nhóm agent (9:15 đến 9:55)

Với kịch bản video, nhóm em so ba cách trên 30 sản phẩm. Một lần gọi LLM chỉ cho 53,3% kịch bản không có lỗi tự động. Cách hai agent đạt 93,3%, khác biệt có ý nghĩa thống kê theo kiểm định McNemar. Lỗi tạo cảm giác khan hiếm chưa xác thực giảm từ 10 xuống 0. Đánh đổi là kịch bản kém tự nhiên hơn một chút theo giám khảo và mất thêm khoảng 8 giây mỗi kịch bản. Với nội dung bán hàng, nhóm em chọn đúng trước, hay sau.

## Slide 16. Kiểm thử và triển khai (9:55 đến 10:25)

Về kiểm thử, nhóm em chạy kiểm thử theo use case bằng Playwright trên môi trường thử tách khỏi dữ liệu thật, cùng hơn 1.500 kiểm thử tự động: 633 ca của AI Service và 890 ca của dịch vụ Syna, tất cả đều đạt. Mã nguồn đi qua GitHub Actions để kiểm thử và build, rồi triển khai bằng Docker Compose trên AWS tại skinsyntaxvn.app.

(Câu về số testcase theo use case sẽ cập nhật theo kết quả chạy lại các ca còn lại.)

## Slide 17. Kết luận (10:25 đến 11:05)

Tóm lại, nhóm em đã hoàn thành ba phân hệ cho bốn nhóm người dùng và đưa lên chạy thật. Hệ thống còn hạn chế: độ chính xác truy xuất còn khiêm tốn, bộ đánh giá còn nhỏ, phụ thuộc hạn mức miễn phí của nhà cung cấp LLM, và trang chủ trên AWS còn chậm ở lần tải đầu. Hướng tiếp theo là dùng embedding đa ngôn ngữ, mời chuyên gia da liễu duyệt bộ luật xung đột, đánh giá gợi ý trên dữ liệu thật và phát livestream Syna lên YouTube, Facebook.

Câu chuyển: Sau đây nhóm em xin demo trực tiếp trên hệ thống.

## Slide 18. Demo 1: gợi ý cá nhân hóa và chatbot SYNA (11:05 đến 13:20)

Thao tác và lời dẫn:

1. (0:00) Mở tài khoản demo đã đăng nhập sẵn. "Đây là một khách da dầu, hay bị mụn, vừa làm khảo sát da." Mở trang hồ sơ da để hội đồng thấy kết quả khảo sát.
2. (0:20) Về trang chủ, chỉ vào khối gợi ý. "Các sản phẩm này được chọn theo hồ sơ da." Mở một sản phẩm, chỉ ô Vì sao gợi ý: "Hệ thống giải thích rõ: khớp loại da dầu, có Niacinamide và BHA, hỗ trợ mụn."
3. (0:50) Mở khung chat, gõ: "Serum cho da dầu mụn dưới 400k". Trong lúc chờ trả lời: "Câu này đi nhánh agent, tìm kiếm lai rồi lọc theo hồ sơ da." Chỉ vào thẻ sản phẩm và lý do.
4. (1:20) Gõ tiếp: "Dùng chung với retinol được không?" "SYNA kiểm tra bằng bộ luật xung đột, không để mô hình tự đoán."
5. (1:45) Gõ: "Thêm cái thứ 2 vào giỏ", rồi "Đặt hàng giúp mình". "Agent chỉ tạo đơn nháp. Khách xem lại, nhập OTP, PHP mới tạo đơn." Nhập OTP, mở trang đơn hàng cho thấy đơn vừa tạo.

## Slide 19. Demo 2: Syna - KOC ảo (13:20 đến 14:40)

1. (0:00) Mở AI Studio bằng tài khoản quản trị. Gõ câu giao việc "Làm video cho 5 kem chống nắng bán chạy" để hội đồng thấy Syna hiểu yêu cầu và chọn sản phẩm.
2. (0:25) "Tạo video thật mất vài phút, nên nhóm em mở một công việc đã chạy trước đó." Mở công việc đã chuẩn bị, chỉ kịch bản 7 phần và lịch sử kiểm duyệt tự sửa.
3. (0:50) Mở trang sản phẩm có video Syna đã xuất bản, cho phát khoảng 15 giây.

## Slide 20. Q&A (14:40 đến 15:00)

Đó là toàn bộ phần trình bày và demo của nhóm em. Nhóm em cảm ơn quý thầy cô đã lắng nghe và rất mong nhận được câu hỏi, góp ý của hội đồng.

## Chuẩn bị trước buổi bảo vệ

Đăng nhập sẵn hai tab: một tài khoản khách đã làm khảo sát da (da dầu, mụn), một tài khoản quản trị mở sẵn AI Studio. Lưu ý giao việc trong AI Studio trên skinsyntaxvn.app sẽ tạo công việc thật: để chế độ duyệt thủ công và hủy công việc ngay sau buổi bảo vệ. Đơn đặt trong demo 1 cũng là đơn thật, nhớ hủy sau buổi bảo vệ. Chuẩn bị sẵn một công việc tạo video đã hoàn tất và trang sản phẩm có video Syna. Mỗi câu trả lời của chatbot mất khoảng 5 đến 17 giây, nên trong lúc chờ hãy nói phần giải thích như kịch bản trên thay vì im lặng. Quay sẵn một video dự phòng cho cả hai demo; nếu mạng hoặc nhà cung cấp LLM chậm, chuyển sang video ngay và nói "do giới hạn mạng tại phòng, nhóm em xin chiếu bản ghi đã quay trên hệ thống thật". Tập bấm giờ ít nhất hai lượt, mục tiêu là xong slide 17 trước phút thứ 11.

## Câu hỏi hội đồng hay hỏi và ý trả lời

Vì sao không để LLM tự tạo đơn? Vì LLM có thể sai giá hoặc sai sản phẩm. Agent chỉ tạo đơn nháp, PHP kiểm tra giá, tồn kho, quyền và xác nhận OTP.

RRF chỉ hơn vector 0,033 Hit@5, có đáng không? Chênh lệch nhỏ, tương ứng một câu trên ba mươi, nhưng không chỉ số nào giảm và độ trễ chỉ tăng 0,06 giây, nên nhóm em chọn làm mặc định và ghi rõ đây là hạn chế.

Làm sao biết kịch bản video nói đúng? Kịch bản được đối chiếu với dữ liệu gốc của cửa hàng, lọc từ cấm, tự sửa tối đa 3 lần, vẫn lỗi thì chuyển người duyệt. Kết quả 93,3% kịch bản không có lỗi tự động, so với 53,3% khi chỉ gọi một lần.

Bộ luật xung đột lấy từ đâu, có đáng tin không? Bộ luật gồm 11 luật và 55 cặp hoạt chất, chạy tất định không phụ thuộc mô hình. Nhóm em ghi nhận cần chuyên gia da liễu duyệt lại, đây là hướng phát triển đã nêu.

Nếu nhà cung cấp LLM hết hạn mức thì sao? Hệ thống có dự phòng Groq, Gemini rồi OpenAI. Với chatbot thì chuyển phương án dự phòng, với tạo video thì giữ công việc ở trạng thái chờ và báo thử lại sau.
