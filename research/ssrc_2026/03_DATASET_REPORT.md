# Dữ liệu nghiên cứu

Dùng `database/data_clean_final.csv`, 6.377 dòng danh mục, SHA-256 `6e1c55d2f0f7871df235f0eab966bc9aa31374899dbf38bed9dec5c9986300ea`. `spiders/skinSyntaxVN/cao_hasaki_final.py` ghi dữ liệu cào Hasaki vào `data_hasaki_v9_complete.csv`. `step1_cleaning.py` đọc đầu vào đó và ghi tên tệp `data_clean_final.csv`. Đây là chuỗi nguồn gốc suy ra từ mã. Ngày thu thập và nguồn cấp từng dòng chưa được kiểm tra. Giữ cả nhóm ngoài chăm sóc da làm tài liệu nhiễu tự nhiên.

Repo còn có CSV thương mại 1.387 SKU, mapping 1.387 dòng, CSV 21 nhóm và index SQLite lịch sử 6.377 embedding. Danh mục Atlas đang dùng có khoảng 2.000 sản phẩm theo tác giả. Không xuất dữ liệu Atlas, khách hàng, đơn hàng hoặc hồ sơ da.

- Mỗi dòng tạo một document/chunk, ID `product_<ma_san_pham>`. Nội dung ghép 10 trường theo `database/import_chromadb.py`, không chia cửa sổ hay chồng đoạn. Metadata mô tả và thành phần chính giới hạn 1.000 ký tự. Thành phần đầy đủ vẫn có trong nội dung. Giữ nguyên placeholder và xuống dòng INCI.
- Chiều dài tài liệu 324–18.544 ký tự, trung vị 3.947. Có 125 giá trị nhóm và 432 giá trị hãng, kể cả placeholder. Dò trùng theo ID, nội dung nguyên văn và tên sau casefold/gộp khoảng trắng đều cho 0 trùng. Các biến thể kích cỡ/cùng công thức vẫn có thể gần trùng.
- Theo quy tắc trống/placeholder, loại da thiếu 3.184, thành phần chính thiếu 3.093, thành phần đầy đủ thiếu 885, nơi sản xuất thiếu 1.254, dung tích thiếu 314, xuất xứ thương hiệu thiếu 54 và hãng thiếu 2. Tên, nhóm và mô tả có số đếm thiếu bằng 0. Sự hiện diện của chuỗi chưa bảo đảm đúng. Q022 đưa vào một trường hợp tên và metadata loại da khác nhau. [Thống kê máy sinh](results/raw/main-20261115/corpus.json)
- Embedding static MRL đa ngôn ngữ ở revision `b68f4122911bcffcd6e1f695f2d99cd6788972d8`. CrossEncoder mMARCO mMiniLMv2 ở revision `1427fd652930e4ba29e8149678df786c240d8825`. Văn bản dài có thể bị cắt ở bước mã hóa cặp. [Model embedding](https://huggingface.co/sentence-transformers/static-similarity-mrl-multilingual-v1) · [Model reranker](https://huggingface.co/cross-encoder/mmarco-mMiniLMv2-L12-H384-v1)

50 câu ứng viên gồm thành phần, thuộc tính/loại da, cách diễn đạt khác, so sánh và nhiều tài liệu. Q001–Q030 có 34 nhãn đề xuất cấp SKU. Giá trị bằng chứng lấy từ trường CSV, thuật ngữ INCI đối chiếu tự động. Q031–Q045 là câu hỏi mở, Q046–Q050 dự kiến thiếu nguồn, dùng trong bài đo latency và chờ thẩm định. Có 0 câu được người đánh giá xác nhận. Các câu đóng được biên soạn khi biết tên sản phẩm và một số SKU được dùng lại ở câu so sánh.

[Câu hỏi](evaluation_questions.csv) · [Nhãn ứng viên](relevance_judgments.csv) · [Pool gán nhãn gồm 729 cặp câu–SKU](results/metrics/annotation_pool.csv) · [Hướng dẫn thẩm định](annotation_guidelines.md)
