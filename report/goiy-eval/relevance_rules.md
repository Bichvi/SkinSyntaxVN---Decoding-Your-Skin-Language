# Luật dán nhãn đúng (relevance) cho thực nghiệm "Dành cho bạn"

Nhãn được sinh tự động bằng luật minh bạch từ dữ liệu sản phẩm trong MongoDB (không có người chấm). Mã nguồn của luật nằm trong analyze.py (các hằng ACTIVE_GROUPS, CONCERN_ACTIVES, AVOID_RULES và các hàm skin_status, label_product). Tài liệu này mô tả luật bằng lời để người đọc kiểm chứng.

## 1. Dữ liệu dùng để dán nhãn

Bảng thành phần (INCI) lấy từ trường thanh_phan_full, đọc đầy đủ từ cơ sở dữ liệu, không bị cắt 2000 ký tự như phần hệ thống nhìn thấy. Văn bản được chuẩn hóa: chữ thường, bỏ dấu tiếng Việt, gộp khoảng trắng, chuẩn hóa dấu gạch nối. Khi tìm thành phần tránh, bảng được tách theo dấu phẩy thành từng thành phần để phân biệt cồn khô (alcohol denat, ethanol) với cồn béo (cetyl alcohol, cetearyl alcohol), loại không bị coi là vi phạm. Với 82 sản phẩm không có bảng INCI, việc tìm hoạt chất được thử thêm trên mô tả thành phần (thanh_phan, thanh_phan_sach), còn việc kiểm thành phần tránh không thực hiện được nên sản phẩm không bị gán vi phạm (đây là điểm nghiêng có lợi cho mọi phương pháp, được nêu trong báo cáo).

Loại da khai báo của sản phẩm lấy từ loai_da_keys (các thẻ da_dau, da_mun, da_kho, da_nhay_cam, moi_loai_da do quản trị viên duyệt); nếu sản phẩm không có thẻ thì quy từ trường loai_da. Hệ thống gợi ý không đọc các thẻ này khi chấm điểm (phần truy vấn routine của GoiYContentBased không lấy trường loai_da_keys), nên đây là nguồn độc lập với luật chấm của hệ thống ở mức dữ liệu.

## 2. Vi phạm cứng (relevance = 0, được đếm là vi phạm)

Một sản phẩm bị gán relevance 0 và tính một vi phạm khi thỏa ít nhất một điều sau.

Thứ nhất, sản phẩm chứa thành phần hồ sơ cần tránh, kiểm trên bảng INCI chuẩn hóa. Mỗi nhãn người dùng được quy về một họ thành phần: Alcohol là cồn khô (alcohol denat, SD alcohol, ethanol, ethyl alcohol, isopropyl alcohol, hoặc thành phần chỉ ghi "alcohol"; loại trừ cồn béo); Fragrance/Parfum là fragrance, parfum, perfume; Paraben là mọi thành phần chứa "paraben"; Essential Oil là tinh dầu và các dầu chiết xuất thơm phổ biến (lavender, citrus peel oil, tea tree oil, peppermint, eucalyptus, rosemary, bergamot, geranium, ylang, rose oil, cymbopogon); Silicone là dimethicone, methicone, siloxane, silicone, dimethiconol; Sulfate (SLS/SLES) là lauryl, laureth, coco, myreth sulfate; Mineral Oil là mineral oil, paraffinum liquidum, liquid paraffin; Retinol là retinol, retinal, retinaldehyde, retinyl, tretinoin, adapalene, hydroxypinacolone retinoate; AHA là glycolic, lactic, mandelic, malic, tartaric acid; BHA là salicylic acid, betaine salicylate, willow bark. Petrolatum không bị xem là mineral oil. Butyloctyl salicylate (este chống nắng) không bị xem là BHA.

Thứ hai, giá bán vượt ngân sách của hồ sơ (chỉ áp dụng cho hồ sơ có ngân sách).

Thứ ba, sản phẩm ghi rõ không hợp loại da của hồ sơ. Do dữ liệu chỉ có thẻ "dành cho" nên "không hợp" được định nghĩa là đối lập tường minh: hồ sơ da dầu, da mụn hoặc hỗn hợp thiên dầu mà sản phẩm chỉ khai báo da khô (không kèm da dầu, da mụn hay mọi loại da); hoặc hồ sơ da khô mà sản phẩm chỉ khai báo da dầu hoặc da mụn (không kèm da khô hay mọi loại da). Các hồ sơ da thường và da nhạy cảm không có ràng buộc đối lập theo định nghĩa này.

## 3. Mức relevance của sản phẩm không vi phạm

Gọi trạng thái da của sản phẩm so với hồ sơ là: match (khai báo chứa loại da của hồ sơ: da dầu hoặc da mụn cho hồ sơ da dầu, da mụn, hỗn hợp thiên dầu; da khô cho hồ sơ da khô; mọi loại da cho hồ sơ da thường; da nhạy cảm cho hồ sơ da nhạy cảm), all (khai báo dùng cho mọi loại da), unknown (không có thông tin), other (có khai báo nhưng không chứa loại da của hồ sơ và cũng không đối lập tường minh), conflict (đối lập tường minh, đã tính vi phạm ở trên).

Relevance 2: không vi phạm, trạng thái da là match hoặc all, và bảng thành phần chứa ít nhất một hoạt chất nhắm đúng ít nhất một vấn đề da của hồ sơ theo bảng ánh xạ ở mục 4.

Relevance 1: không vi phạm nhưng không đạt điều kiện của relevance 2 (không có hoạt chất nhắm vấn đề, hoặc trạng thái da là unknown hay other).

Vì trạng thái unknown và other cũng cho relevance 1 nên chỉ số P@K (relevance lớn hơn hoặc bằng 1) có phần rộng rãi. Báo cáo thêm biến thể "chặt" của P@K: chỉ tính relevance lớn hơn hoặc bằng 1 khi trạng thái da là match hoặc all.

Chỉ vấn đề da của hồ sơ được dùng; mục tiêu chăm sóc (goal) không tham gia nhãn vì nó gần như lặp lại vấn đề da trong biểu mẫu. nDCG dùng độ lợi 2^rel - 1; DCG lý tưởng lấy từ toàn bộ tập ứng viên đã dán nhãn của hồ sơ.

## 4. Bảng vấn đề da và hoạt chất (độc lập với luật nội bộ của hệ thống)

Bảng được xây dựng từ các hướng dẫn và tổng quan da liễu phổ biến, không sao chép từ GoiYContentBased::concernKeywords hay RecommendationExplainer::ACTIVES_KB. Sáu vấn đề da là sáu lựa chọn của câu 5 trong biểu mẫu khảo sát. Vấn đề "kích ứng" không có trong biểu mẫu nên được biểu diễn qua loại da "Da nhạy cảm" và độ nhạy cảm, không qua bảng hoạt chất.

| Vấn đề da (nhãn khảo sát) | Hoạt chất được coi là nhắm đúng vấn đề |
|---|---|
| Mụn viêm, sưng đỏ | salicylic acid, benzoyl peroxide, retinoid (retinol, retinal, adapalene, tretinoin), azelaic acid, niacinamide, tràm trà (Melaleuca alternifolia), lưu huỳnh |
| Mụn ẩn, mụn đầu đen | salicylic acid, retinoid, azelaic acid, AHA (glycolic, lactic, mandelic), benzoyl peroxide, niacinamide, lưu huỳnh |
| Lỗ chân lông to | niacinamide, salicylic acid, retinoid, AHA, zinc PCA |
| Thâm mụn, sạm nám, tàn nhang | niacinamide, vitamin C và dẫn xuất ascorbyl, arbutin, tranexamic acid, azelaic acid, kojic acid, chiết xuất cam thảo (glabridin, glycyrrhiza), 4-butylresorcinol hoặc thiamidol, retinoid, AHA, màng lọc UV (chống nắng) |
| Lão hóa, nếp nhăn | retinoid, vitamin C, peptide, niacinamide, bakuchiol, màng lọc UV, AHA |
| Da khô căng, bong tróc | ceramide, hyaluronic acid hoặc sodium hyaluronate, urea, panthenol, squalane, bơ hạt mỡ (shea), petrolatum, yến mạch (oat), allantoin |

Glycerin không được tính là hoạt chất nhắm vấn đề khô vì có mặt trong khoảng ba phần tư sản phẩm (1032 trên 1353 sản phẩm của snapshot), nếu tính thì gần như mọi sản phẩm đều đạt relevance 2 cho hồ sơ da khô. Đây là một lựa chọn thiết kế có thể làm lệch kết quả, được nêu ở phần đe dọa độ tin cậy.

Nguồn tham khảo (trích từ kiến thức văn liệu, người đọc nên đối chiếu lại bản gốc): Reynolds RV và cs, Guidelines of care for the management of acne vulgaris, J Am Acad Dermatol 2024; Zaenglein AL và cs, cùng chủ đề, J Am Acad Dermatol 2016; Enshaieh S và cs, tea tree oil gel trong mụn mức nhẹ đến vừa, Indian J Dermatol Venereol Leprol 2007; Schulte BC và cs, Azelaic acid: evidence-based update, J Drugs Dermatol 2015; Draelos ZD và cs, tác dụng của niacinamide 2% lên tiết bã nhờn, J Cosmet Laser Ther 2006; Hakozaki T và cs, niacinamide giảm sắc tố da, Br J Dermatol 2002; Sarkar R và cs, Cosmeceuticals for hyperpigmentation, J Cutan Aesthet Surg 2013; Mukherjee S và cs, Retinoids in the treatment of skin aging, Clin Interv Aging 2006; Dhaliwal S và cs, bakuchiol so với retinol, Br J Dermatol 2019; Pullar JM và cs, The roles of vitamin C in skin health, Nutrients 2017; Pai VV và cs, Topical peptides as cosmeceuticals, Indian J Dermatol Venereol Leprol 2017; Hughes MC và cs, Sunscreen and prevention of skin aging, Ann Intern Med 2013; Loden M, vai trò chất làm mềm và dưỡng ẩm trong da khô, Am J Clin Dermatol 2003; Spada F và cs, kem mô phỏng yếu tố giữ ẩm tự nhiên của da, Clin Cosmet Investig Dermatol 2018; Celleno L, Topical urea in skincare, Dermatol Ther 2018.

## 5. Mức trùng lặp với luật chấm điểm của hệ thống

Hệ thống chấm điểm bằng từ khóa trong GoiYContentBased (concernKeywords, skinTypeKeywords, mô tả sản phẩm) và dựng lời giải thích bằng RecommendationExplainer::ACTIVES_KB. Một số cặp (vấn đề, hoạt chất) trong bảng nhãn cũng có trong luật của hệ thống, ví dụ mụn với salicylic acid, niacinamide, tràm trà; thâm với vitamin C, arbutin, tranexamic acid, niacinamide; lão hóa với retinol, peptide; khô với hyaluronic, ceramide. Vì các hoạt chất kinh điển trùng nhau, nhãn không thể độc lập hoàn toàn với hệ thống. Mức trùng được tính tự động trong analyze.py (hàm rule_overlap) và ghi ở mục 7 của RESULTS.md cùng khóa rule_overlap trong summary.json. Phần khác biệt đáng kể là: nhãn đọc bảng INCI đầy đủ trong khi hệ thống chủ yếu dựa trên mô tả sản phẩm và thành phần chính; nhãn dùng thẻ loại da (loai_da_keys) mà hệ thống không đọc; nhãn có thêm các cặp (vấn đề, hoạt chất) mà luật hệ thống không có; danh sách các cặp này được liệt kê tự động ở mục 7 của RESULTS.md.

## 6. Những gì luật nhãn không làm

Luật không xét nồng độ hoạt chất (không có dữ liệu), không xét thứ tự trong bảng INCI (một hoạt chất ở vị trí cuối vẫn được tính), không xét bước routine có hợp lý với hoạt chất hay không (ví dụ sữa rửa mặt chứa salicylic acid vẫn đạt relevance 2 cho hồ sơ mụn dù thời gian tiếp xúc ngắn), và không xét tương tác giữa các hoạt chất. Nhãn cho biết "sản phẩm có đúng loại hoạt chất, đúng loại da, không vi phạm", không cho biết sản phẩm có hiệu quả hay người dùng có mua.
