# -*- coding: utf-8 -*-
# Phần đầu sách: Tóm tắt, Abstract, Lời cảm ơn, Lời cam đoan, Nhận xét, Danh mục viết tắt (không có mục lục).

# ---------------- TÓM TẮT ----------------
H1("TÓM TẮT")
P("Mua mỹ phẩm trực tuyến ngày càng phổ biến, nhưng người mua vẫn phải tự đoán sản phẩm nào hợp với làn da của mình và khó nhận ra các hoạt chất kỵ nhau trong giỏ hàng. "
  "Về phía cửa hàng, video giới thiệu sản phẩm tốn nhiều chi phí, còn nhân viên phải trả lời lặp đi lặp lại những câu hỏi giống nhau. "
  "Khảo sát 141 người gồm khách hàng, nhân viên và chủ cửa hàng cho thấy đây là những khó khăn có thật: 89% khách hàng muốn được cảnh báo khi sản phẩm trong giỏ có thành phần xung đột.")
P("Để giải quyết bài toán này, nhóm xây dựng SkinSyntaxVN, một website bán mỹ phẩm tích hợp trợ lý AI đóng vai chuyên viên tư vấn da. "
  "Hệ thống gồm năm thành phần chính. Thứ nhất, hệ thống gợi ý lai kết hợp hồ sơ da, nội dung sản phẩm, hành vi người dùng và đồ thị tri thức, mỗi gợi ý đều kèm lý do phù hợp. "
  "Thứ hai, đồ thị tri thức trên Neo4j mô hình hóa sản phẩm, thành phần, loại da, vấn đề da và 55 cặp hoạt chất xung đột. "
  "Thứ ba, chatbot RAG kết hợp tìm kiếm BM25 và vector bằng RRF, được điều phối bằng LangGraph và cho phép đặt hàng ngay trong khung chat với xác nhận bằng mã OTP. "
  "Thứ tư, chức năng cảnh báo xung đột hoạt chất kiểm tra giỏ hàng và ảnh nhãn thành phần bằng bộ luật có nguồn, không phụ thuộc vào mô hình ngôn ngữ. "
  "Thứ năm, Syna AutoStudio để nhân vật ảo Syna tự sinh kịch bản, giọng nói và video giới thiệu sản phẩm, đồng thời phát livestream trên website.")
P("Về kiến trúc, máy chủ PHP theo mô hình MVC đóng vai trò cổng duy nhất cho trình duyệt, các dịch vụ AI viết bằng Python chạy tách riêng trong mạng nội bộ, dữ liệu lưu ở MongoDB Atlas, Neo4j, ChromaDB và Redis, toàn bộ được đóng gói bằng Docker Compose.")
P("Kết quả đo được như sau. Bộ định tuyến ý định đạt độ chính xác 92,5% trên 40 câu hỏi. Công cụ đồ thị định tuyến đúng 32/32 câu và không trả về sản phẩm nào sai điều kiện. "
  "Với truy xuất RAG, cấu hình kết hợp BM25 và vector đạt Hit@5 từ 0,200 đến 0,233, cao hơn hẳn tìm kiếm thuần vector, nhưng chất lượng còn thấp và là hạn chế chính của hệ thống. "
  "Phân tích giỏ hàng có độ trễ phân vị 95 là 46 ms. Hơn 1.500 kiểm thử tự động đạt ở các lượt chạy gần nhất.")
P("**Từ khóa:** thương mại điện tử, mỹ phẩm, hệ thống gợi ý lai, đồ thị tri thức, Neo4j, RAG, LangGraph, chatbot, xung đột hoạt chất, nhân vật ảo.")
PB()

# ---------------- ABSTRACT ----------------
H1("ABSTRACT")
P("Buying cosmetics online has become common, yet shoppers still have to guess which products suit their skin, and they rarely notice incompatible active ingredients in the same cart. "
  "For shops, product videos are expensive and staff keep answering the same questions. "
  "A survey of 141 respondents, including customers, shop staff and shop owners, confirmed these problems: 89% of customers want a warning when items in their cart contain conflicting ingredients.")
P("To address this, we built SkinSyntaxVN, a cosmetics web store with an AI assistant that acts as a skin-care advisor. "
  "The system has five main parts. First, a hybrid recommender combines skin profile, product content, user behaviour and a knowledge graph, and every recommendation comes with a reason. "
  "Second, a Neo4j knowledge graph models products, ingredients, skin types, skin concerns and 55 pairs of conflicting actives. "
  "Third, a RAG chatbot fuses BM25 and vector search with Reciprocal Rank Fusion (RRF), is orchestrated by LangGraph, and lets users place orders inside the chat with one-time password (OTP) confirmation. "
  "Fourth, an ingredient-conflict checker inspects the cart and ingredient-label photos with a sourced rule set that does not rely on the language model. "
  "Fifth, Syna AutoStudio lets a virtual character, Syna, generate scripts, speech and videos for products and run livestreams on the website.")
P("Architecturally, a PHP MVC server acts as the single gateway for browsers, while Python AI services run separately on an internal network. "
  "Data is stored in MongoDB Atlas, Neo4j, ChromaDB and Redis, and everything is packaged with Docker Compose.")
P("Measured results are as follows. The intent router reaches 92.5% accuracy on 40 labelled questions. The graph tool routes 32 of 32 questions correctly and returns no product that violates the stated constraints. "
  "For retrieval, combining BM25 with vectors reaches Hit@5 between 0.200 and 0.233, far above pure vector search, although retrieval quality remains low and is the main limitation. "
  "Cart analysis has a 95th-percentile latency of 46 ms, and more than 1,500 automated tests passed in the latest runs.")
P("**Keywords:** e-commerce, cosmetics, hybrid recommender system, knowledge graph, Neo4j, RAG, LangGraph, chatbot, ingredient conflict, virtual character.")
PB()

# ---------------- LỜI CẢM ƠN ----------------
H1("LỜI CẢM ƠN")
P("Trước hết, nhóm xin gửi lời cảm ơn chân thành đến Ban Giám hiệu Trường Đại học Công nghiệp Thành phố Hồ Chí Minh và Quý thầy cô Khoa Công nghệ thông tin đã tạo điều kiện học tập và truyền đạt cho nhóm những kiến thức nền tảng trong suốt thời gian qua.")
P("Nhóm xin bày tỏ lòng biết ơn sâu sắc đến ThS. Phạm Thị Xuân Hiền, giảng viên hướng dẫn. Cô đã định hướng đề tài, góp ý thẳng thắn ở từng giai đoạn và nhắc nhóm luôn đo đạc, kiểm chứng trước khi đưa ra kết luận. Nhờ đó khóa luận được hoàn thiện đúng hướng.")
P("Nhóm cũng xin cảm ơn gia đình, bạn bè đã động viên và hỗ trợ nhóm trong những lúc khó khăn. "
  "Xin cảm ơn các bạn khách hàng, nhân viên và chủ cửa hàng đã dành thời gian trả lời phiếu khảo sát và dùng thử hệ thống, giúp nhóm có số liệu thực tế để đánh giá.")
P("Do thời gian và kinh nghiệm còn hạn chế, khóa luận khó tránh khỏi thiếu sót. Nhóm rất mong nhận được ý kiến đóng góp của Quý thầy cô để hoàn thiện hơn.")
P("Nhóm xin chân thành cảm ơn.")
P("TP. Hồ Chí Minh, tháng 11 năm 2026")
P("\t\t\t\t\t\tNhóm sinh viên thực hiện")
PB()

# ---------------- LỜI CAM ĐOAN ----------------
H1("LỜI CAM ĐOAN")
P("Nhóm xin cam đoan khóa luận \"Thương mại điện tử mỹ phẩm tích hợp AI hỗ trợ tư vấn và bán hàng\" là công trình do nhóm thực hiện dưới sự hướng dẫn của ThS. Phạm Thị Xuân Hiền.")
P("Các số liệu, kết quả kiểm thử và đánh giá trong khóa luận là kết quả đo thực tế trên hệ thống do nhóm xây dựng, được nêu rõ điều kiện đo và hạn chế. Những nội dung tham khảo từ công trình của người khác đều được trích dẫn đầy đủ trong phần Tài liệu tham khảo.")
P("Nhóm xin chịu hoàn toàn trách nhiệm về nội dung của khóa luận này.")
P("TP. Hồ Chí Minh, ngày ...... tháng ...... năm 2026")
P("\t\tSinh viên thực hiện")
P("\t\t(Ký và ghi rõ họ tên)")
P("")
P("")
P("\tVũ Bích Vi\t\t\t\t\tLâm Nguyễn Mỹ Ngọc")
PB()

# ---------------- NHẬN XÉT ----------------
DOTS = "·" * 96
def NHAN_XET(title, role):
    H1(title)
    for _ in range(14):
        P(DOTS)
    P("TP. Hồ Chí Minh, ngày ...... tháng ...... năm 2026")
    P("\t\t\t\t" + role)
    P("\t\t\t\t(Ký và ghi rõ họ tên)")
    PB()

NHAN_XET("NHẬN XÉT CỦA GIẢNG VIÊN HƯỚNG DẪN", "Giảng viên hướng dẫn")
NHAN_XET("NHẬN XÉT CỦA GIẢNG VIÊN PHẢN BIỆN 1", "Giảng viên phản biện 1")
NHAN_XET("NHẬN XÉT CỦA GIẢNG VIÊN PHẢN BIỆN 2", "Giảng viên phản biện 2")

# ---------------- DANH MỤC VIẾT TẮT ----------------
H1("DANH MỤC CÁC THUẬT NGỮ VIẾT TẮT")
T("", ["Viết tắt", "Tiếng Anh", "Ý nghĩa"],
  [["AI", "Artificial Intelligence", "Trí tuệ nhân tạo"],
   ["API", "Application Programming Interface", "Giao diện lập trình ứng dụng"],
   ["BFF", "Backend for Frontend", "Lớp máy chủ phục vụ riêng cho giao diện, đóng vai cổng duy nhất của trình duyệt"],
   ["BM25", "Best Matching 25", "Hàm xếp hạng tìm kiếm theo từ khóa"],
   ["BPR", "Bayesian Personalized Ranking", "Thuật toán gợi ý học theo thứ hạng"],
   ["CI/CD", "Continuous Integration / Continuous Delivery", "Tích hợp và triển khai liên tục"],
   ["COD", "Cash On Delivery", "Thanh toán khi nhận hàng"],
   ["CPU", "Central Processing Unit", "Bộ xử lý trung tâm"],
   ["HMAC", "Hash-based Message Authentication Code", "Mã xác thực thông điệp dựa trên hàm băm"],
   ["HTTP/HTTPS", "HyperText Transfer Protocol (Secure)", "Giao thức truyền siêu văn bản (có mã hóa)"],
   ["IDF", "Inverse Document Frequency", "Nghịch đảo tần suất tài liệu"],
   ["KOL", "Key Opinion Leader", "Người có sức ảnh hưởng, thường dẫn video giới thiệu sản phẩm"],
   ["LLM", "Large Language Model", "Mô hình ngôn ngữ lớn"],
   ["MAE", "Mean Absolute Error", "Sai số tuyệt đối trung bình"],
   ["MRR", "Mean Reciprocal Rank", "Thứ hạng nghịch đảo trung bình"],
   ["MVC", "Model – View – Controller", "Mô hình kiến trúc tách dữ liệu, giao diện và điều khiển"],
   ["nDCG", "normalized Discounted Cumulative Gain", "Độ lợi tích lũy có chiết khấu đã chuẩn hóa"],
   ["OAuth", "Open Authorization", "Chuẩn ủy quyền dùng cho đăng nhập bằng tài khoản mạng xã hội"],
   ["OTP", "One-Time Password", "Mật khẩu dùng một lần"],
   ["QR", "Quick Response", "Mã phản hồi nhanh, dùng cho chuyển khoản"],
   ["RAG", "Retrieval-Augmented Generation", "Sinh câu trả lời dựa trên dữ liệu truy xuất"],
   ["RAGAS", "Retrieval Augmented Generation Assessment", "Bộ độ đo đánh giá hệ thống RAG"],
   ["RMSE", "Root Mean Square Error", "Căn bậc hai sai số bình phương trung bình"],
   ["RRF", "Reciprocal Rank Fusion", "Hợp nhất xếp hạng theo thứ hạng nghịch đảo"],
   ["SVD", "Singular Value Decomposition", "Phân rã giá trị suy biến"],
   ["TF", "Term Frequency", "Tần suất xuất hiện của từ"],
   ["TMĐT", "", "Thương mại điện tử"],
   ["TTS", "Text-to-Speech", "Chuyển văn bản thành giọng nói"],
   ["UC", "Use Case", "Ca sử dụng"]],
  [2.6, 5.6, 7.3], size=11)
PB()
