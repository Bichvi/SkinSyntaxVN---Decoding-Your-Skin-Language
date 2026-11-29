import sys
exec(open("bff.py", encoding="utf-8").read().split("# Trình duyệt")[0].replace("W, H = 2460, 1460", "W, H = 2400, 2080"))
BW = 760
def b(x, y, w, h, t, lines, fill="white"): box(x, y, w, h, t, lines, fill=fill, ts=34, ls=28)
# Dữ liệu sản phẩm
b(60, 200, 760, 190, "Dữ liệu sản phẩm", ["MongoDB: tên, thành phần, công dụng, giá"])
# Khung RAG
drect(1080, 60, 2340, 820); d.text((1110, 80), "RAG: lấy kiến thức bổ trợ", font=F(32, True), fill=BLACK)
b(1160, 200, 1100, 190, "Tạo câu truy vấn", ["Tên, thương hiệu, thành phần, loại da"])
b(1160, 520, 1100, 190, "Tìm trong ChromaDB", ["Đổi câu truy vấn thành vector, lấy 3 mô tả sản phẩm gần nhất"])
path([(820, 295), (1160, 295)])
path([(1710, 390), (1710, 520)])
# Câu lệnh
b(60, 960, 2280, 190, "Câu lệnh cho agent Biên kịch", ["Dữ liệu sản phẩm + kiến thức bổ trợ (3 tài liệu)"])
path([(440, 390), (440, 960)])
path([(1710, 710), (1710, 960)])
# Khung LLM
drect(30, 1290, 1540, 1730); d.text((60, 1665), "LLM: gpt-oss-20b qua Groq, điều phối bằng CrewAI", font=F(32, True), fill=BLACK)
b(80, 1380, 660, 260, "Agent Biên kịch", ["Nhiệt độ 0,65", "Viết bản nháp 7 phần"], fill="#7ACFF4")
b(830, 1380, 660, 260, "Agent Biên tập", ["Nhiệt độ 0,25", "Soát và sửa bản nháp"], fill="#7ACFF4")
b(1640, 1380, 700, 260, "Kiểm duyệt", ["Luật cố định, đối chiếu", "dữ liệu gốc"])
path([(410, 1150), (410, 1380)])
path([(740, 1510), (830, 1510)])
path([(1490, 1510), (1640, 1510)])
b(1640, 1820, 700, 210, "Giọng đọc và dựng video", ["Piper TTS, FFmpeg"])
path([(1990, 1640), (1990, 1820)])
img.save(sys.argv[1], dpi=(220, 220)); print("ok")
