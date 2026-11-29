# Hình 2.x: luồng xử lý một yêu cầu theo MVC trong phân hệ PHP
import sys
exec(open("bff.py", encoding="utf-8").read().split("# Trình duyệt")[0].replace("W, H = 2460, 1460", "W, H = 2460, 1080"))
PALE = "#7ACFF4"
def b(x, y, w, h, t, lines, fill="white"):
    box(x, y, w, h, t, lines, fill=fill, ts=30, ls=25)
b(30, 300, 300, 230, "Trình duyệt", ["Gửi yêu cầu", "index.php?r=giohang"])
drect(440, 40, 1870, 930)
d.text((465, 58), "Máy chủ PHP theo mô hình MVC", font=F(27, True), fill=BLACK)
b(480, 300, 320, 230, "Bộ định tuyến", ["public/index.php", "đọc tham số r,", "chọn Controller"])
b(890, 300, 360, 230, "Controller", ["Kiểm tra phiên", "và quyền, điều phối", "xử lý"], fill=PALE)
b(1380, 140, 400, 230, "Model", ["Truy vấn, cập nhật dữ liệu", "và quy tắc nghiệp vụ", "(SanPham, HoaDon...)"], fill=PALE)
b(1380, 640, 400, 230, "View", ["Tệp giao diện PHP", "trong frontend/views,", "sinh mã HTML"], fill=PALE)
b(2090, 140, 350, 230, "Dữ liệu, dịch vụ", ["MongoDB Atlas, Redis", "Dịch vụ AI (Flask)"])
cy = 415
path([(330, cy), (480, cy)]); label(340, cy - 44, "Yêu cầu")
path([(800, cy), (890, cy)]); label(815, cy - 44, "Gọi")
path([(1070, 300), (1070, 255), (1380, 255)]); label(1110, 210, "Lấy dữ liệu")
path([(1780, 255), (2090, 255)])
path([(1070, 530), (1070, 755), (1380, 755)]); label(1110, 765, "Truyền dữ liệu")
path([(1580, 870), (1580, 1010), (180, 1010), (180, 530)]); label(560, 970, "Trả trang HTML hoàn chỉnh về trình duyệt")
img.save(sys.argv[1], dpi=(220, 220)); print("ok")
