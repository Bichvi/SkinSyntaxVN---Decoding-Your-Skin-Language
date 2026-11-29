# -*- coding: utf-8 -*-
# Ba mục bổ sung cho chương 2 (số tạm "2.x"); trích dẫn mới dạng [N1]..[N10], danh sách ở NEW_REFS cuối file.

# ================= 2.x  KIẾN TRÚC PHẦN MỀM =================
H2("2.x  Kiến trúc phần mềm")
P("Kiến trúc phần mềm quyết định hệ thống được chia thành những khối nào và các khối giao tiếp với nhau ra sao. "
  "Với một hệ thống có cả phần bán hàng lẫn nhiều dịch vụ AI, lựa chọn này ảnh hưởng trực tiếp đến khả năng mở rộng, độ ổn định và công sức vận hành. "
  "Mục này trình bày các kiểu kiến trúc phổ biến rồi giải thích lựa chọn của nhóm.")
H3("2.x.1  Kiến trúc nguyên khối")
P("Trong kiến trúc nguyên khối (monolithic), toàn bộ giao diện, nghiệp vụ và truy cập dữ liệu nằm trong một ứng dụng duy nhất, được xây dựng và triển khai như một khối. "
  "Ưu điểm là đơn giản: một mã nguồn, một lần triển khai, gọi hàm trực tiếp nên nhanh và dễ gỡ lỗi. "
  "Nhược điểm xuất hiện khi hệ thống lớn dần. Mọi thay đổi đều phải triển khai lại cả khối, một lỗi nghiêm trọng có thể làm sập toàn bộ, và các phần có nhu cầu tài nguyên khác nhau không thể mở rộng riêng. "
  "Mô hình MVC [10] giúp tổ chức mã bên trong một khối gọn gàng hơn, nhưng không giải quyết các nhược điểm về triển khai.")
H3("2.x.2  Kiến trúc hướng dịch vụ và microservices")
P("Kiến trúc microservices chia hệ thống thành nhiều dịch vụ nhỏ, mỗi dịch vụ phụ trách một khả năng nghiệp vụ, tự quản lý dữ liệu của mình, chạy trong tiến trình riêng và giao tiếp qua mạng bằng giao thức nhẹ như HTTP [N1]. "
  "Mỗi dịch vụ có thể dùng công nghệ phù hợp nhất, được triển khai và mở rộng độc lập với các dịch vụ còn lại.")
P("Để vận hành được nhiều dịch vụ như vậy, một hệ thống microservices đầy đủ thường cần thêm các thành phần hạ tầng đi kèm. "
  "Cổng API (API gateway) là điểm vào duy nhất, định tuyến yêu cầu tới đúng dịch vụ và xử lý chung các việc như xác thực, giới hạn tần suất. "
  "Bộ cân bằng tải (load balancer) chia yêu cầu cho nhiều bản sao của cùng một dịch vụ để tăng khả năng chịu tải và chịu lỗi. "
  "Cơ chế khám phá dịch vụ (service discovery) giúp các dịch vụ tìm thấy nhau khi số bản sao thay đổi, và mỗi dịch vụ thường có cơ sở dữ liệu riêng để không phụ thuộc lẫn nhau.")
P("Đổi lại, hệ thống phức tạp hơn nhiều: phải xử lý độ trễ và lỗi mạng, theo dõi nhiều thành phần, đảm bảo nhất quán dữ liệu giữa các dịch vụ và quản lý xác thực giữa chúng. "
  "Container như Docker [14], [21] giảm đáng kể chi phí đóng gói và triển khai nhiều dịch vụ, nhưng phần hạ tầng nói trên vẫn tốn nhiều công sức vận hành, "
  "nên microservices đầy đủ thường chỉ đáng giá khi hệ thống và đội ngũ phát triển đủ lớn.")
H3("2.x.3  Mô hình Backend for Frontend")
P("Backend for Frontend (BFF) là mẫu thiết kế trong đó mỗi loại giao diện (web, ứng dụng di động...) có một lớp máy chủ riêng đứng giữa giao diện và các dịch vụ phía sau [N1]. "
  "Lớp này gom dữ liệu từ nhiều dịch vụ thành đúng dạng giao diện cần, xử lý phiên đăng nhập và phân quyền, rồi che giấu cấu trúc nội bộ khỏi trình duyệt. "
  "Nhờ vậy, trình duyệt chỉ làm việc với một địa chỉ duy nhất, còn các dịch vụ phía sau không cần mở ra Internet.")
F("Hình 2.x Mô hình Backend for Frontend",
  "Vẽ: Trình duyệt → BFF (PHP, phiên đăng nhập, phân quyền) → các dịch vụ phía sau (AI, dữ liệu). Mũi tên một chiều từ trình duyệt vào BFF; không có mũi tên trực tiếp từ trình duyệt tới dịch vụ phía sau.")
H3("2.x.4  Tiêu chí lựa chọn kiến trúc")
P("Không có kiến trúc tốt cho mọi trường hợp. Nhóm cân nhắc theo các tiêu chí trong Bảng 2.x.")
T("Bảng 2.x So sánh các kiểu kiến trúc theo tiêu chí lựa chọn",
  ["Tiêu chí", "Nguyên khối", "Microservices", "PHP làm BFF + dịch vụ AI tách riêng"],
  [["Độ phức tạp vận hành", "Thấp", "Cao", "Vừa: chỉ tách phần cần thiết"],
   ["Công nghệ cho từng phần", "Một ngôn ngữ chung", "Tự do", "PHP cho bán hàng, Python cho AI"],
   ["Mở rộng riêng từng phần", "Không", "Có", "Có đối với các dịch vụ AI"],
   ["Cách ly lỗi", "Kém", "Tốt", "Tốt: dịch vụ AI lỗi thì chức năng hạ cấp, giỏ hàng vẫn chạy"],
   ["Phù hợp quy mô nhóm", "Nhóm nhỏ", "Nhóm lớn", "Nhóm nhỏ"]],
  [3.6, 3.2, 3.2, 5.5], size=10.5)
H3("2.x.5  Lựa chọn của SkinSyntaxVN")
P("SkinSyntaxVN không chọn nguyên khối thuần vì phần AI cần thư viện Python (LangChain, LangGraph, sentence-transformers) và có nhu cầu tài nguyên rất khác phần bán hàng. "
  "Nhóm cũng không tách thành microservices đầy đủ vì nhóm chỉ có hai thành viên, tách quá nhỏ sẽ tăng chi phí vận hành mà không đem lại lợi ích tương ứng. "
  "Nhóm chọn phương án trung gian: máy chủ PHP theo mô hình MVC [28] giữ toàn bộ nghiệp vụ bán hàng và đóng vai BFF, còn các dịch vụ AI viết bằng Python chạy tách riêng.")
P("Tệp docker-compose của dự án mô tả đúng cách chia này. "
  "Máy chủ PHP (php-backend) đứng sau Nginx, còn dịch vụ AI (ai-service), các tiến trình nền tìm kiếm và danh mục, dịch vụ Syna AutoStudio và dịch vụ giọng nói là các container riêng cùng nằm trong một mạng Docker. "
  "Dữ liệu được đặt ở các container MongoDB, Neo4j, ChromaDB và Redis. "
  "PHP gọi dịch vụ AI qua HTTP nội bộ kèm mã xác thực, nên trình duyệt không bao giờ gọi trực tiếp vào dịch vụ AI. "
  "Lưu ý rằng cấu hình phát triển có mở một số cổng ra máy chủ để tiện gỡ lỗi, còn cấu hình triển khai thật đóng các cổng nội bộ như đã nêu ở chương 4.")
P("Như vậy, hệ thống theo tinh thần hướng dịch vụ nhưng chưa phải microservices đầy đủ. "
  "Hệ thống chưa có cổng API chuyên dụng: Caddy và Nginx chỉ làm proxy ngược, còn máy chủ PHP đóng vai BFF là điểm vào duy nhất. "
  "Hệ thống cũng chưa có bộ cân bằng tải vì mỗi dịch vụ chỉ chạy một bản trên một máy chủ, các dịch vụ tìm nhau qua tên container trong mạng Docker, và các dịch vụ dùng chung cơ sở dữ liệu MongoDB. "
  "Với quy mô hiện tại, cách làm này đủ đáp ứng và dễ vận hành. "
  "Khi lượng truy cập tăng, có thể bổ sung cổng API, chạy nhiều bản sao sau bộ cân bằng tải và tách dữ liệu theo từng dịch vụ.")

# ================= 2.y  BẢO MẬT VÀ XÁC THỰC =================
H2("2.y  Bảo mật và xác thực")
P("Hệ thống bán hàng lưu thông tin cá nhân, địa chỉ và đơn hàng, lại còn cho phép chatbot đặt hàng thay khách, nên bảo mật là yêu cầu bắt buộc. "
  "Mục này tóm tắt các kỹ thuật mà nhóm đã áp dụng, mỗi kỹ thuật đều có trong mã nguồn của hệ thống.")
H3("2.y.1  Phiên đăng nhập và băm mật khẩu")
P("Sau khi đăng nhập, máy chủ tạo phiên (session) lưu trên máy chủ và gửi cho trình duyệt một mã phiên, nên mật khẩu không phải gửi lại ở các yêu cầu sau. "
  "Để chống đánh cắp phiên, mã phiên nên được đổi mới ngay khi đăng nhập. "
  "Mật khẩu không bao giờ được lưu dạng thô mà phải băm bằng hàm băm chậm có muối. Bcrypt [N2] là lựa chọn phổ biến vì chi phí tính toán có thể tăng theo sức mạnh phần cứng.")
P("Trong SkinSyntaxVN, mật khẩu được băm bằng password_hash với thuật toán bcrypt và kiểm tra bằng password_verify. "
  "Luồng đăng nhập có gọi session_regenerate_id để đổi mã phiên. "
  "Số lần đăng nhập, quên mật khẩu và gửi OTP đăng ký được giới hạn theo email, địa chỉ IP và phiên, với bộ đếm lưu trong Redis.")
H3("2.y.2  Mã OTP qua email")
P("OTP (One-Time Password) là mã dùng một lần, có hạn ngắn, dùng để xác nhận người thao tác đang kiểm soát một địa chỉ email. "
  "Một cài đặt tốt cần mã sinh ngẫu nhiên an toàn, không lưu mã thô, có thời hạn, giới hạn số lần nhập sai và giới hạn tần suất gửi.")
P("Hệ thống dùng OTP ở hai nơi. Khi đăng ký, mã 6 số sinh bằng random_int, chỉ lưu giá trị băm SHA-256, hết hạn sau 10 phút, giãn cách 60 giây giữa hai lần gửi và khóa sau 5 lần nhập sai. "
  "Khi đặt hàng trong khung chat, mã xác nhận có hạn 5 phút, kèm kiểm tra CSRF và giới hạn số lần gửi, số lần xác nhận. Nhờ vậy chatbot không thể tự đặt đơn khi chưa có xác nhận của khách.")
H3("2.y.3  Chữ ký HMAC cho lời gọi nội bộ PHP tới Flask")
P("HMAC (Hash-based Message Authentication Code) là mã xác thực tính từ nội dung thông điệp và một khóa bí mật chung, theo chuẩn RFC 2104 [N3]. "
  "Bên nhận tính lại mã và so sánh bằng phép so sánh thời gian không đổi; nếu khớp thì nội dung đúng là do bên giữ khóa tạo ra và chưa bị sửa.")
P("Khi khách trò chuyện với chatbot, máy chủ PHP phát một mã thông báo ngắn hạn gồm danh tính khách, phạm vi quyền, thời điểm hết hạn và mã định danh duy nhất, ký bằng HMAC-SHA256. "
  "Dịch vụ Flask kiểm tra chữ ký, thời hạn và phạm vi trước khi xử lý. "
  "Ngoài ra, các lời gọi nội bộ giữa hai dịch vụ còn mang tiêu đề X-Internal-Token là khóa bí mật chung. Khóa này đọc từ biến môi trường, không ghi trong mã nguồn.")
H3("2.y.4  Captcha chống đăng ký tự động")
P("Captcha là phép thử nhỏ nhằm phân biệt người thật với chương trình tự động, giúp giảm tình trạng đăng ký hàng loạt. "
  "Nhóm cài đặt một captcha đơn giản tự xây dựng: máy chủ sinh chuỗi 4 ký tự ngẫu nhiên, lưu trong phiên và so sánh với giá trị người dùng nhập khi đăng ký. "
  "Nhóm không dùng dịch vụ bên thứ ba như reCAPTCHA hay Turnstile, vì trong mã nguồn không có tích hợp này. "
  "Captcha tự xây dựng chỉ ngăn được chương trình tự động đơn giản, và được bổ sung bằng OTP email cùng giới hạn tần suất.")
H3("2.y.5  Đăng nhập bằng tài khoản mạng xã hội")
P("Đăng nhập bằng tài khoản mạng xã hội dựa trên chuẩn OAuth 2.0 [N4]. "
  "Người dùng được chuyển sang nhà cung cấp, đồng ý chia sẻ thông tin, rồi nhà cung cấp trả về một mã để máy chủ đổi lấy mã truy cập và đọc hồ sơ. "
  "Tham số state ngẫu nhiên được gắn vào yêu cầu và kiểm tra lại khi nhận kết quả để chống giả mạo yêu cầu.")
P("SkinSyntaxVN hỗ trợ đăng nhập bằng Google và Facebook theo luồng này, có kiểm tra tham số state lưu trong phiên. "
  "Khi chưa cấu hình khóa OAuth, hệ thống dùng chế độ giả lập cục bộ để phát triển và kiểm thử.")
H3("2.y.6  Chống prompt injection cho LLM")
P("Prompt injection là kiểu tấn công đưa chỉ dẫn độc hại vào văn bản mà mô hình ngôn ngữ đọc, khiến mô hình bỏ qua quy tắc ban đầu. "
  "Biến thể gián tiếp đáng lo hơn: chỉ dẫn nằm trong dữ liệu mô hình truy xuất, như trang web hoặc mô tả sản phẩm, chứ không do người dùng gõ trực tiếp [N5]. "
  "Với chatbot RAG, đây là rủi ro thật vì nội dung truy xuất được đưa vào câu lệnh gửi cho mô hình.")
P("Nhóm áp dụng nhiều lớp phòng vệ. Thứ nhất, câu lệnh hệ thống của chatbot hỗ trợ cửa hàng yêu cầu bỏ qua mọi chỉ dẫn trong câu hỏi hoặc lịch sử nhằm đổi quy tắc, không nhắc lại OTP, mật khẩu hay số thẻ và chỉ chép số liệu từ nguồn. "
  "Thứ hai, những việc có hậu quả như đặt hàng không phụ thuộc vào quyết định của mô hình mà do mã nguồn kiểm soát và cần OTP của khách. "
  "Thứ ba, cảnh báo xung đột hoạt chất dùng bộ luật có nguồn thay vì để mô hình tự phán đoán. "
  "Cần lưu ý rằng câu lệnh hệ thống chỉ giảm chứ không loại bỏ được rủi ro, nên các lớp kiểm soát bằng mã nguồn là phần quan trọng hơn.")

# ================= 2.z  CÁC NGHIÊN CỨU LIÊN QUAN =================
H2("2.z  Các nghiên cứu liên quan và định hướng vận dụng")
P("Mục này điểm lại một số nghiên cứu có liên quan trực tiếp đến các thành phần của hệ thống và nêu rõ nhóm vận dụng điều gì từ mỗi nghiên cứu.")
H3("2.z.1  Gợi ý mỹ phẩm theo thành phần")
P("Kyaw (2024) xây dựng hệ gợi ý mỹ phẩm dựa trên hồ sơ thành phần và đặc điểm da của người dùng, so khớp bằng độ tương đồng cosine và Jaccard trên dữ liệu thành phần có cấu trúc [N6]. "
  "Tác giả báo cáo độ chính xác khoảng 80% cho nhóm chăm sóc da. Đây là luận văn thạc sĩ nên chưa qua bình duyệt như bài báo hội nghị, và dữ liệu đánh giá khác với dữ liệu của nhóm. "
  "Nhóm vận dụng ý tưởng so khớp theo thành phần, nhưng đưa thêm vào đồ thị tri thức để giải thích được lý do và phát hiện xung đột hoạt chất, điều mà cách tính độ tương đồng thuần túy không làm được.")
H3("2.z.2  Đồ thị tri thức trong hệ thống gợi ý")
P("Wang và cộng sự (2019) đề xuất KGAT, mô hình gộp tương tác người dùng với đồ thị tri thức thành một đồ thị chung và dùng cơ chế chú ý để khai thác các quan hệ nhiều bước [N7]. "
  "Kết quả trên ba bộ dữ liệu công khai cho thấy đồ thị tri thức giúp tăng độ chính xác và làm gợi ý dễ giải thích hơn. "
  "Tổng quan của Hogan và cộng sự [7] cung cấp nền tảng lý thuyết về đồ thị tri thức. "
  "Nhóm không huấn luyện mô hình học sâu như KGAT vì dữ liệu hành vi thật còn ít, mà truy vấn trực tiếp đồ thị Neo4j giữa sản phẩm, thành phần, loại da và vấn đề da để lọc và giải thích gợi ý.")
H3("2.z.3  RAG và các hướng cải tiến")
P("Lewis và cộng sự (2020) giới thiệu RAG, kết hợp bộ truy xuất với mô hình sinh để câu trả lời dựa trên tài liệu bên ngoài [11]. "
  "Gao và cộng sự (2023) tổng hợp các biến thể từ RAG cơ bản đến RAG nâng cao, trong đó có tìm kiếm lai, sắp xếp lại kết quả và đánh giá hai khâu truy xuất, sinh [N8]. "
  "Nhóm vận dụng đúng các kỹ thuật này: kết hợp BM25 với vector bằng RRF [4], thử bước sắp xếp lại bằng cross-encoder và đánh giá bằng RAGAS [5]. "
  "Kết quả ở chương 4 cho thấy tìm kiếm lai cải thiện rõ so với chỉ dùng vector, nhưng bước sắp xếp lại chưa đáng giá về độ trễ.")
H3("2.z.4  Tác tử mua sắm dùng mô hình ngôn ngữ")
P("Yao và cộng sự (2022) xây dựng WebShop, môi trường mô phỏng trang thương mại điện tử với 1,18 triệu sản phẩm thật, trong đó tác tử phải tìm và mua đúng hàng theo yêu cầu bằng ngôn ngữ tự nhiên [N9]. "
  "Kết quả cho thấy các tác tử tốt nhất thời điểm đó đạt tỉ lệ thành công khoảng 29%, thấp hơn nhiều so với người thật. "
  "Cùng nhóm tác giả, ReAct (2023) đề xuất để mô hình xen kẽ giữa suy luận và gọi công cụ [N10]. "
  "Nhóm vận dụng tư duy này ở mức thận trọng hơn: chatbot LangGraph có các công cụ tra cứu rõ ràng, nhưng bước đặt hàng cuối cùng luôn phải được khách xác nhận bằng OTP, vì lỗi của tác tử có thể gây tổn thất thật.")
H3("2.z.5  Tổng hợp định hướng vận dụng")
T("Bảng 2.z Tổng hợp nghiên cứu liên quan và phần nhóm vận dụng",
  ["Nghiên cứu", "Nội dung chính", "Nhóm vận dụng"],
  [["Kyaw (2024) [N6]", "Gợi ý mỹ phẩm theo thành phần và đặc điểm da", "So khớp theo thành phần, bổ sung đồ thị tri thức và luật xung đột"],
   ["Wang và cộng sự (2019) [N7]", "KGAT: đồ thị tri thức cho gợi ý", "Dùng quan hệ trong đồ thị để lọc và giải thích gợi ý"],
   ["Lewis và cộng sự (2020) [11]; Gao và cộng sự (2023) [N8]", "RAG và các kỹ thuật RAG nâng cao", "Tìm kiếm lai BM25 và vector, RRF, sắp xếp lại, đánh giá bằng RAGAS"],
   ["Yao và cộng sự (2022) [N9]", "WebShop: tác tử mua sắm", "Nhận diện giới hạn của tác tử, bắt buộc xác nhận OTP khi đặt hàng"],
   ["Yao và cộng sự (2023) [N10]", "ReAct: suy luận kết hợp gọi công cụ", "Chatbot LangGraph gọi công cụ có kiểm soát"]],
  [4.5, 5, 6], size=10.5)

# Tài liệu tham khảo mới (theo định dạng content_refs.py); [N1].. sẽ được đánh số lại khi hợp nhất.
NEW_REFS = [
 "[N1]. S. Newman (2021), __Building Microservices: Designing Fine-Grained Systems__, 2nd ed., O'Reilly Media, Sebastopol, USA.",
 "[N2]. N. Provos, D. Mazières (1999), \"A future-adaptable password scheme\", __Proceedings of the USENIX Annual Technical Conference__, pp. 81-92.",
 "[N3]. H. Krawczyk, M. Bellare, R. Canetti (1997), \"HMAC: Keyed-hashing for message authentication\", __RFC 2104__, Internet Engineering Task Force.",
 "[N4]. D. Hardt (Ed.) (2012), \"The OAuth 2.0 authorization framework\", __RFC 6749__, Internet Engineering Task Force.",
 "[N5]. K. Greshake, S. Abdelnabi, S. Mishra, C. Endres, T. Holz, M. Fritz (2023), \"Not what you've signed up for: Compromising real-world LLM-integrated applications with indirect prompt injection\", __Proceedings of the 16th ACM Workshop on Artificial Intelligence and Security (AISec)__, pp. 79-90.",
 "[N6]. T. Z. L. Kyaw (2024), \"Leveraging cosmetic ingredient profiles and skin-related features for cosmetic products recommendation\", __M.Sc. thesis__, Mae Fah Luang University, Thailand.",
 "[N7]. X. Wang, X. He, Y. Cao, M. Liu, T.-S. Chua (2019), \"KGAT: Knowledge graph attention network for recommendation\", __Proceedings of the 25th ACM SIGKDD Conference on Knowledge Discovery and Data Mining__, pp. 950-958.",
 "[N8]. Y. Gao et al. (2023), \"Retrieval-augmented generation for large language models: A survey\", __arXiv preprint arXiv:2312.10997__.",
 "[N9]. S. Yao, H. Chen, J. Yang, K. Narasimhan (2022), \"WebShop: Towards scalable real-world web interaction with grounded language agents\", __Advances in Neural Information Processing Systems__ 35.",
 "[N10]. S. Yao, J. Zhao, D. Yu, N. Du, I. Shafran, K. Narasimhan, Y. Cao (2023), \"ReAct: Synergizing reasoning and acting in language models\", __International Conference on Learning Representations (ICLR) 2023__.",
]
