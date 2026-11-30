# Hình 5.x: luồng RAG của chatbot (nhánh legacy)
import sys
exec(open("bff.py", encoding="utf-8").read().split("# Trình duyệt")[0].replace("W, H = 2460, 1460", "W, H = 2460, 1000"))
PALE = "#7ACFF4"
def b(x, y, w, h, t, lines, fill="white"):
    box(x, y, w, h, t, lines, fill=fill, ts=29, ls=24)
# hàng trên: truy xuất
b(30, 330, 320, 200, "Câu hỏi", ["của khách hàng", "kèm điều kiện lọc", "(loại da, giá...)"])
b(480, 90, 400, 200, "Tìm theo từ khóa", ["BM25 trên mô tả", "sản phẩm, lấy 2N kết quả"], fill=PALE)
b(480, 570, 400, 200, "Tìm theo ngữ nghĩa", ["Vector trong ChromaDB,", "lọc theo điều kiện,", "lấy 2N kết quả"], fill=PALE)
b(1010, 330, 420, 200, "Hợp nhất RRF", ["k = 60, α = 0,5", "giữ N đoạn tốt nhất"], fill=PALE)
b(1560, 330, 380, 200, "Lời nhắc", ["Quy tắc trả lời", "+ N đoạn ngữ cảnh", "+ câu hỏi"])
b(2070, 330, 360, 200, "LLM", ["Groq gpt-oss-120b", "→ Gemini 2.5 Flash", "→ OpenAI (dự phòng)"], fill=PALE)
# đường nối vuông góc
d.line([(350, 430), (415, 430)], fill=BLACK, width=3)
path([(415, 430), (415, 190), (480, 190)])
path([(415, 430), (415, 670), (480, 670)])
path([(880, 190), (945, 190), (945, 430), (1010, 430)])
d.line([(880, 670), (945, 670), (945, 430)], fill=BLACK, width=3, joint="curve")
path([(1430, 430), (1560, 430)])
path([(1940, 430), (2070, 430)])
b(2070, 690, 360, 190, "Trả lời dạng luồng", ["Chữ hiện dần", "trên trình duyệt"])
path([(2250, 530), (2250, 690)])
label(2265, 590, "Sinh câu trả lời")
d.text((30, 830), "Ghi chú", font=F(26, True), fill=BLACK)
for i, ln in enumerate(["N là số sản phẩm cần gợi ý (3 đến 10); mỗi nhánh lấy 2N kết quả, ít nhất 6.","RRF(d) = α / (k + hạng vector + 1) + (1 − α) / (k + hạng BM25 + 1), xem công thức (2.14).",
                        "Với α = 0,5, thứ tự kết quả trùng với RRF gốc. Nhà cung cấp LLM lỗi hoặc hết hạn mức thì tạm ngưng 5 phút."]):
    d.text((30, 872 + 38 * i), ln, font=F(24), fill=BLACK)
img.save(sys.argv[1], dpi=(220, 220)); print("ok")
