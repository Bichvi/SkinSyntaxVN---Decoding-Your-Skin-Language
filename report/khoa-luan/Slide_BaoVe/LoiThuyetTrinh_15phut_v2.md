# Lời thuyết trình bảo vệ SkinSyntaxVN, bản 2 (15 phút)

## Thông điệp xuyên suốt

Cả bài chỉ cần hội đồng nhớ một câu: **"AI được quyền tư vấn, nhưng không được quyền nói sai và không được tự tiêu tiền của khách."** Câu này xuất hiện ba lần: ở bài toán, ở chatbot đặt hàng và ở KOC ảo. Mọi con số trong bài đều để chứng minh câu đó.

Ba điểm nhấn phải nói thật chậm và nhìn hội đồng: con số 94% chủ cửa hàng thiếu người, nguyên tắc "agent chỉ tạo đơn nháp", và bước nhảy từ 53,3% lên 93,3%.

Chia thời gian: nói 10 phút, demo 4 phút 10 giây, dự phòng 40 giây. Người thứ nhất nói slide 1 đến 10 và demo 1, 2; người thứ hai nói slide 11 đến 16 và demo 3. Slide 5 chỉ lướt, không quá 15 giây. Chữ in nghiêng trong ngoặc vuông là động tác, không đọc ra.

## Slide 1. Bìa (0:00 đến 0:40)

Kính chào quý thầy cô.

Thầy cô thử hình dung một bạn sinh viên da dầu, hay nổi mụn. Bạn ấy lên sàn mua một lọ serum BHA, thấy quảng cáo retinol thì mua luôn, tối đó dùng cả hai. Một tuần sau, da đỏ rát. Bạn ấy không làm gì sai cả, chỉ là không ai nói cho bạn ấy biết.

Nhóm em là Vũ Bích Vi và Lâm Nguyễn Mỹ Ngọc, giảng viên hướng dẫn là cô Phạm Thị Xuân Hiền. Đề tài của nhóm em, SkinSyntaxVN, ra đời để có người nói cho bạn ấy biết. Người đó là Syna, bạn mèo trên màn hình.

## Slide 2. Nội dung (0:40 đến 0:50)

Bài gồm tám phần, nhưng nhóm em xin dành nhiều thời gian nhất cho hai thứ: chatbot SYNA và KOC ảo Syna, và cho phần demo trên hệ thống đang chạy thật.

## Slide 3. Bài toán (0:50 đến 1:50)

Câu chuyện vừa rồi không phải cá biệt. Nhóm em khảo sát 141 người.

78% khách hàng không biết hoạt chất nào không được dùng chung. 89% muốn được cảnh báo ngay trong giỏ hàng. Khi hỏi tư vấn, 78% phải chờ lâu hoặc không nhận được câu trả lời chuyên môn.

Còn phía người bán thì sao? *[dừng một nhịp]* 94% chủ cửa hàng nói họ không đủ người để làm video đều đặn mỗi tuần. Và cũng 94% lo KOC nói sai về thành phần sản phẩm.

Như vậy bài toán có hai đầu: khách thiếu người tư vấn, cửa hàng thiếu người làm nội dung. AI giải được cả hai, với một điều kiện mà nhóm em đặt ra từ đầu: **AI được quyền tư vấn, nhưng không được quyền nói sai và không được tự tiêu tiền của khách.**

## Slide 4. Bốn trụ cột (1:50 đến 2:30)

Từ đó, hệ thống có bốn trụ cột. Gợi ý theo hồ sơ da và lớp an toàn thành phần là nền móng. Hai trụ cột ở giữa là phần nhóm em đầu tư nhiều nhất: SYNA tư vấn và đặt hàng ngay trong khung chat, và Syna tự viết kịch bản, tự dựng video.

Bên dưới là các tính năng nền: tìm kiếm hiểu tiếng Việt không dấu, đọc nhãn thành phần từ ảnh, livestream bán hàng, và cảnh báo xung đột trong giỏ chỉ mất 46 mili giây.

## Slide 5. Use case (2:30 đến 2:45)

Hệ thống phục vụ bốn nhóm người dùng với 82 use case. Ba use case quan trọng nhất là chat với SYNA, tạo video sản phẩm và kiểm tra xung đột trong giỏ. Phần còn lại hội đồng có thể xem trong báo cáo.

## Slide 6. Kiến trúc (2:45 đến 3:30)

Về kiến trúc, nhóm em chỉ xin hội đồng chú ý một đường đi. *[chỉ vào PHP Backend]*

Trình duyệt không bao giờ gọi thẳng vào AI. Mọi yêu cầu đều đi qua PHP. PHP giữ phiên đăng nhập, giữ giá, giữ tồn kho, giữ đơn hàng. Dịch vụ AI nằm phía sau, chỉ nói chuyện với PHP qua kênh nội bộ có mã xác thực riêng.

Nói cách khác, AI là người tư vấn đứng ở quầy, còn chìa khóa két tiền nằm trong tay PHP. Đây là quyết định thiết kế quan trọng nhất của cả hệ thống.

## Slide 7. Luồng trọng tâm (3:30 đến 4:40)

Đây là luồng nhóm em tự hào nhất: từ một câu hỏi đến một đơn hàng, không cần rời khung chat.

Khách hỏi. PHP xác thực và gắn quyền. SYNA đoán khách đang muốn gì trong 10 ý định, đúng 92,5%. Nếu là hỏi tư vấn, hệ thống dùng Hybrid Search, tìm theo cả từ khóa lẫn ngữ nghĩa, rồi LLM trả lời dựa trên đúng những sản phẩm tìm được, không bịa thêm.

Khi khách nói "mua cái này", điều thú vị bắt đầu. *[chỉ bước 12]* Agent không tạo đơn. Nó chỉ tạo đơn nháp. Khách phải xem lại, phải nhập OTP, rồi PHP kiểm tra giá, tồn kho một lần nữa mới tạo đơn thật.

Tại sao phải phức tạp như vậy? Vì LLM có thể nhầm sản phẩm thứ hai với thứ ba. Một câu trả lời sai thì khách bỏ qua được, nhưng một đơn hàng sai thì khách mất tiền.

## Slide 8. SYNA xử lý một tin nhắn (4:40 đến 5:20)

Đây là đường đi của một tin nhắn. *[chỉ ô câu hỏi]* Khách hỏi: serum cho da dầu mụn dưới 400k, dùng chung với retinol được không?

Nút route dùng luật và LLM chọn một trong 10 ý định, đúng 92,5%. Hỏi sản phẩm, mua bán thì đi nhánh agent; hỏi kiến thức, chính sách thì đi nhánh RAG. Ở câu này agent gọi search_products để lọc da dầu, dưới 400k, rồi check_conflicts để đối chiếu retinol theo bộ luật, không để LLM tự đoán.

*[chỉ dải dưới]* Agent có 11 công cụ, nhưng không phải lúc nào cũng được dùng hết. Mỗi nhóm cần một quyền riêng do PHP cấp: chưa đăng nhập thì chỉ được tư vấn, đụng tới giỏ hàng cần cart:write, lập đơn cần draft:create, và đó cũng chỉ là đơn nháp. Khi Neo4j chậm hay LLM hết hạn mức, SYNA chuyển phương án dự phòng: khách thấy chậm hơn, không thấy lỗi.

## Slide 9. RAG của SYNA (5:20 đến 6:00)

Còn nhánh RAG trả lời có căn cứ qua 5 bước. *[chỉ lần lượt]* Một, viết lại câu hỏi theo lịch sử chat, để chữ “nó” thành đúng tên sản phẩm vừa nhắc. Hai, Hybrid Search: chạy song song BM25 bắt đúng tên và hoạt chất, vector trong ChromaDB hiểu câu nói tự nhiên. Ba, hợp nhất bằng RRF, chỉ dựa vào thứ hạng nên không phải cân hai thang điểm khác nhau. Bốn, chỉ đưa các đoạn tốt nhất vào lời nhắc, kèm luật chỉ được trả lời theo ngữ cảnh. Năm, LLM sinh câu trả lời và trả dần về qua SSE.

*[chỉ thẻ giữa]* So với chỉ dùng vector, RRF tăng mọi chỉ số, Hit@5 từ 0,667 lên 0,700, mà chỉ chậm thêm 0,06 giây. Nhóm em có thử thêm rerank bằng cross-encoder: chính xác hơn nhưng mất 5,28 giây, nên không bật mặc định.

## Slide 10. Đặt hàng an toàn (6:00 đến 6:25)

Slide này tóm lại nguyên tắc vừa nói bằng sáu bước. Nếu hội đồng chỉ nhớ một dòng thì xin nhớ dòng cuối: LLM không tự tạo đơn. Đó là lần thứ hai nhóm em nhắc lại: **AI được tư vấn, nhưng không được tự tiêu tiền của khách.**

*[chuyển người nói]* Bạn Ngọc sẽ trình bày bài toán thứ hai: cửa hàng thiếu người làm nội dung.

## Slide 11. Syna - KOC ảo (6:25 đến 7:05)

Một video giới thiệu sản phẩm bình thường cần người viết kịch bản, người quay, người dựng. Với Syna, quản trị viên chỉ gõ một câu: "làm video cho 5 kem chống nắng bán chạy".

Syna tự đi qua 9 bước, từ lấy dữ liệu sản phẩm, viết kịch bản, tạo giọng, dựng hình nhân vật, đến gắn video lên trang sản phẩm. Hệ thống ghi lại từng bước nên máy có khởi động lại vẫn chạy tiếp. Còn đăng lên mạng xã hội thì bị khóa mặc định, vì nhóm em không muốn AI tự nói thay cửa hàng ở nơi công khai.

## Slide 12. Hai agent (7:05 đến 7:35)

Nhưng còn nỗi lo của 94% chủ cửa hàng: KOC nói sai. Nhóm em giải bằng cách cho hai agent kiểm tra lẫn nhau. Agent Biên kịch viết cho hay. Agent Biên tập soát cho đúng. Sau đó kịch bản được đối chiếu với dữ liệu gốc của cửa hàng, sai thì tự sửa, tối đa ba lần, vẫn sai thì dừng lại chờ người duyệt. AI viết, AI soát, nhưng trọng tài cuối cùng luôn là dữ liệu thật.

## Slide 13. Chatbot có đáng tin không? (7:35 đến 8:15)

Nói hay thì dễ, nhóm em xin đưa số liệu. SYNA đoán đúng ý định 37 trên 40 câu. Công cụ đồ thị chọn đúng cả 32 trên 32 câu. Và con số nhóm em coi trọng nhất là con số 0: không một sản phẩm nào trả về sai điều kiện của khách.

Nhóm em cũng nói thật điểm yếu: khi khách nói rất ngắn kiểu "lấy cái đó", SYNA đôi khi chưa hiểu là khách muốn mua. Và độ chính xác tìm kiếm còn khiêm tốn, đây là việc cần làm tiếp.

## Slide 14. Bước nhảy của Syna (8:15 đến 8:55)

Đây là kết quả nhóm em tâm đắc nhất. *[dừng một nhịp, chỉ vào thanh 93,3%]*

Cùng 30 sản phẩm. Nếu chỉ gọi LLM một lần, 53,3% kịch bản không có lỗi. Với hai agent và vòng kiểm duyệt, con số đó là 93,3%. Khác biệt có ý nghĩa thống kê. Lỗi bịa ra kiểu "sắp hết hàng, mua ngay" giảm từ 10 trường hợp xuống 0.

Cái giá phải trả: kịch bản kém tự nhiên hơn một chút và chậm hơn 8 giây. Với nội dung bán hàng, nhóm em chọn đúng trước, hay sau. Đây là lần thứ ba của câu nói hôm nay: **AI được viết, nhưng không được nói sai.**

## Slide 15. Kiểm thử và triển khai (8:55 đến 9:25)

Hệ thống không chỉ chạy trên máy nhóm em. Hơn 1.500 kiểm thử tự động đều đạt. Với 490 testcase theo use case chạy bằng Playwright trên môi trường tách khỏi dữ liệu thật, 488 ca đạt. Nhóm em nói thẳng 2 ca không đạt: xóa đánh giá mới chỉ xóa mềm, và một luồng lỗi trong đặc tả mà hệ thống chưa có; cả hai đã rõ nguyên nhân. Mỗi lần cập nhật mã nguồn đều qua GitHub Actions, rồi triển khai trên AWS. Hội đồng có thể vào skinsyntaxvn.app ngay bây giờ.

## Slide 16. Kết luận (9:25 đến 10:00)

Quay lại bạn sinh viên ở đầu bài. Nếu bạn ấy dùng SkinSyntaxVN, bạn ấy sẽ được cảnh báo ngay khi bỏ BHA và retinol vào cùng một giỏ, được SYNA giải thích lý do, và có thể mua sản phẩm phù hợp ngay trong khung chat. Còn cửa hàng bán cho bạn ấy có một KOC không biết mệt và không nói sai.

Nhóm em cũng biết hệ thống còn giới hạn: bộ dữ liệu đánh giá còn nhỏ, còn phụ thuộc hạn mức miễn phí của LLM, và bộ luật xung đột cần chuyên gia da liễu duyệt lại. Đó chính là ba việc tiếp theo.

Và bây giờ, thay vì nói thêm, nhóm em xin cho hội đồng xem hệ thống chạy thật.

## Slide 17. Demo 1: gợi ý theo hồ sơ da (10:00 đến 11:00)

*[0:00, bấm phát video Demo 1, dài 24 giây, giọng Syna thuyết minh]* Đây là một khách da dầu, hay mụn, làm khảo sát da bốn bước.

*[sau video]* Hội đồng vừa thấy trang gợi ý đổi theo làn da, mỗi sản phẩm đều có lý do vì sao phù hợp. Gợi ý có lý do thì khách mới tin. Và khi retinol vào giỏ cùng sữa rửa mặt chứa BHA, giỏ hàng tự cảnh báo và gợi ý dùng xen kẽ.

## Slide 18. Demo 2: chatbot SYNA (11:00 đến 12:30)

*[0:00, bấm phát video Demo 2, dài 30 giây]* Phần này quay trên hệ thống thật, cùng tài khoản khách ở demo trước.

*[sau video]* Câu "Serum cho da dầu mụn dưới 400k" đi nhánh agent, dùng Hybrid Search và lọc theo hồ sơ da. Câu hỏi về retinol là câu của bạn sinh viên ở đầu bài: SYNA biết trong giỏ đang có retinol và trả lời bằng bộ luật xung đột, không để mô hình tự đoán. Khách chỉ cần nói "Thêm serum Klairs vào giỏ" rồi "Đặt toàn bộ giỏ hàng". Khoảnh khắc nhóm em muốn hội đồng thấy: SYNA dừng lại ở đơn nháp, chờ khách xác nhận. Chỉ sau OTP gửi qua email, PHP mới kiểm lại giá, tồn kho và tạo đơn, đơn #502336 hiện ngay trong lịch sử đơn hàng.

## Slide 19. Demo 3: Syna - KOC ảo (12:30 đến 14:10)

*[0:00, bấm phát video Demo 3, dài 32 giây]* Còn đây là phía cửa hàng. Quản trị viên chỉ cần gõ một câu: "Làm video cho 3 kem chống nắng bán chạy".

*[sau video]* Syna tự chọn sản phẩm theo số liệu bán hàng; hai agent viết kịch bản bảy phần, vòng kiểm duyệt bắt lỗi và tự sửa. Quản trị viên duyệt kịch bản, Syna tạo giọng, dựng hình rồi gắn video lên trang sản phẩm. Đoạn cuối là thành phẩm thật: không cần quay, không cần dựng, và không nói sai thông tin.

## Slide 20. Q&A (14:10 đến 14:30)

SkinSyntaxVN không cố làm một AI biết tuốt. Nhóm em làm một AI biết giới hạn của mình: được tư vấn, được viết, nhưng không được nói sai và không được tự tiêu tiền của khách.

Nhóm em xin cảm ơn quý thầy cô đã lắng nghe, và rất mong nhận được câu hỏi của hội đồng.

## Chuẩn bị trước buổi bảo vệ

Đăng nhập sẵn hai tab: tài khoản khách đã làm khảo sát da dầu, mụn, và tài khoản quản trị mở sẵn AI Studio. Chuẩn bị sẵn một công việc tạo video đã xong, có lịch sử tự sửa, và một trang sản phẩm có video Syna. Mỗi câu trả lời của chatbot mất khoảng 5 đến 17 giây, nên lúc chờ hãy nói phần giải thích, đừng im lặng. Giao việc trong AI Studio và đặt đơn trên skinsyntaxvn.app đều tạo dữ liệu thật: để chế độ duyệt thủ công và hủy công việc, hủy đơn sau buổi bảo vệ. Quay sẵn video dự phòng cho cả ba demo; nếu mạng chậm thì nói "nhóm em xin chiếu bản ghi trên hệ thống thật" rồi chuyển ngay. Tập bấm giờ hai lượt, mục tiêu xong slide 16 trước phút thứ 10.

## Câu hỏi hội đồng hay hỏi

Vì sao không để LLM tự tạo đơn? Vì LLM có thể nhầm sản phẩm hoặc giá. Agent chỉ tạo đơn nháp; PHP kiểm tra giá, tồn kho, quyền và OTP rồi mới tạo đơn.

RRF chỉ hơn vector một chút, có đáng không? Chênh lệch tương ứng một câu trên ba mươi, nhóm em không nói quá. Nhưng không chỉ số nào giảm và độ trễ chỉ thêm 0,06 giây, nên chọn làm mặc định và ghi rõ là hạn chế.

Làm sao biết kịch bản video nói đúng? Kịch bản được đối chiếu với dữ liệu gốc, lọc từ cấm, tự sửa tối đa 3 lần, vẫn lỗi thì chuyển người duyệt. Kết quả 93,3% không có lỗi tự động, so với 53,3% khi gọi một lần.

Bộ luật xung đột có đáng tin không? 11 luật, 55 cặp hoạt chất, chạy tất định, không phụ thuộc mô hình. Nhóm em ghi nhận cần chuyên gia da liễu duyệt lại.

LLM hết hạn mức thì sao? Chatbot chuyển nhà cung cấp dự phòng Groq, Gemini, OpenAI. Tạo video thì giữ công việc ở trạng thái chờ và báo thử lại sau.
