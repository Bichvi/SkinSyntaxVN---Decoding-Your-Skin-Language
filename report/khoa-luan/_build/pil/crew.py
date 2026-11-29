# Hình 2.8: quy trình hai agent viết kịch bản và vòng kiểm duyệt, tự sửa (bố cục theo bản người dùng gửi)
import sys
exec(open("bff.py", encoding="utf-8").read().split("# Trình duyệt")[0].replace("W, H = 2460, 1460", "W, H = 2460, 1000"))
PALE = "#7ACFF4"


def b(x, y, w, h, t, lines, fill="white", ts=31, ls=26):
    box(x, y, w, h, t, lines, fill=fill, ts=ts, ls=ls)


# hàng trên
b(40, 190, 360, 240, "Đầu vào", ["Dữ liệu sản phẩm", "Tri thức hoạt chất (RAG)", "Mục đích video"])
drect(480, 60, 1410, 500)
d.text((505, 78), "CrewAI: quy trình tuần tự (Process.sequential)", font=F(27, True), fill=BLACK)
b(520, 170, 370, 280, "Agent 1: Biên kịch", ["Viết bản nháp", "kịch bản 7 phần", "", "Nhiệt độ 0,65"], fill=PALE)
b(1000, 170, 370, 280, "Agent 2: Biên tập", ["Soát dữ kiện, từ cấm,", "khan hiếm chưa xác thực", "", "Nhiệt độ 0,25"], fill=PALE)
b(1500, 170, 410, 280, "Kiểm tra tự động", ["Luật cố định", "Kiểm duyệt bằng LLM", "Đối chiếu dữ liệu gốc"], fill=PALE)
b(2030, 170, 400, 280, "Duyệt và sản xuất", ["Duyệt thủ công / tự động", "Tạo giọng đọc", "Dựng video"])
cy = 310
path([(400, cy), (520, cy)])
path([(890, cy), (1000, cy)]); label(918, cy - 80, "Bản"); label(910, cy - 46, "nháp")
path([(1370, cy), (1500, cy)]); label(1428, cy - 80, "Bản"); label(1425, cy - 46, "cuối")
path([(1910, cy), (2030, cy)]); label(1945, cy - 44, "Đạt")

# vòng sửa và tạm dừng
b(1500, 690, 410, 220, "Sửa tự động", ["Sửa theo lỗi kiểm duyệt", "Tối đa 3 lần"], fill=PALE)
path([(1610, 450), (1610, 690)]); label(1395, 545, "Không đạt,"); label(1395, 580, "còn lượt sửa")
path([(1800, 690), (1800, 450)]); label(1815, 560, "Kiểm tra lại")
b(2030, 690, 400, 220, "Tạm dừng tự động", ["Chuyển nhân viên xử lý"])
path([(1910, 400), (1980, 400), (1980, 800), (2030, 800)]); label(1995, 520, "Vẫn không đạt"); label(1995, 555, "sau 3 lần sửa")

# nhãn LLM ở góc phải trên của các ô gọi mô hình ngôn ngữ
def tag(x, y, w, text="LLM"):
    tw = d.textlength(text, font=F(20, True))
    x1 = x + w - 12; x0 = x1 - tw - 20
    d.rectangle([x0, y + 10, x1, y + 42], fill="white", outline=BLACK, width=2)
    d.text((x0 + 10, y + 13), text, font=F(20, True), fill=BLACK)


tag(520, 170, 370); tag(1000, 170, 370); tag(1500, 170, 410); tag(1500, 690, 410)

# ghi chú, không đóng khung
d.text((40, 700), "Ghi chú", font=F(27, True), fill=BLACK)
for i, ln in enumerate(["Ô có nhãn LLM là bước gọi mô hình ngôn ngữ (openai/gpt-oss-20b qua Groq).",
                        "Kiểm tra tự động chạy luật cố định trước, chỉ gọi LLM khi luật không thấy lỗi.",
                        "Agent Biên tập nhận toàn bộ bản nháp làm ngữ cảnh.",
                        "Hai agent chạy một lượt, không ủy quyền lẫn nhau."]):
    d.text((40, 745 + 40 * i), ln, font=F(25), fill=BLACK)

img.save(sys.argv[1], dpi=(220, 220)); print("ok")
