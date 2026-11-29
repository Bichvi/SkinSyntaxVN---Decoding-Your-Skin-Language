# -*- coding: utf-8 -*-
"""Hình 2.x: luồng quét nhãn thành phần bằng mô hình thị giác - ngôn ngữ (label_service)."""
import sys
from diagram import Diagram, ACT

d = Diagram(13, 14.2)
kh, ht, vl = d.lanes(["Khách hàng", "Dịch vụ quét nhãn", "Mô hình thị giác - ngôn ngữ"], bottom=0.3)
d.start("s", kh, 12.9)
d.act("k1", kh, 12.0, "Chụp hoặc tải lên\nảnh nhãn sản phẩm")
d.act("h1", ht, 12.0, "Kiểm tra định dạng\nvà dung lượng ảnh")
d.act("v1", vl, 12.0, "Đọc ảnh bằng Groq;\nlỗi thì chuyển Gemini\n(tối đa 12 giây mỗi lần)", h=0.95)
d.act("v2", vl, 10.6, "Trả về tên sản phẩm\nvà đoạn thành phần")
d.dec("d1", ht, 10.6, "Đúng là\nảnh nhãn?", style=ACT)
d.act("k2", kh, 10.6, "Báo ảnh không đọc được,\nchụp lại")
d.act("h2", ht, 9.2, "Tách và chuẩn hóa tên\nthành phần theo từ điển")
d.act("h3", ht, 7.9, "Khớp với sản phẩm\ncó trong danh mục")
d.act("h4", ht, 6.6, "Lấy thành phần của các\nsản phẩm trong giỏ hàng")
d.act("h5", ht, 5.3, "Đối chiếu bộ luật xung đột\nvà hồ sơ da của khách")
d.act("h6", ht, 4.0, "Xếp lịch dùng sáng / tối,\ngợi ý sản phẩm thay thế")
d.act("k3", kh, 4.0, "Xem kết quả phân tích")
d.act("k4", kh, 2.6, "Sửa danh sách thành phần\nnếu đọc sai (tùy chọn)")
d.end("e", kh, 1.2)
d.edge("s", "k1"); d.edge("k1", "h1"); d.edge("h1", "v1"); d.edge("v1", "v2")
d.edge("v2", "d1"); d.edge("d1", "k2", "Không"); d.edge("d1", "h2", "Có")
d.edge("h2", "h3"); d.edge("h3", "h4"); d.edge("h4", "h5"); d.edge("h5", "h6"); d.edge("h6", "k3")
d.edge("k3", "k4"); d.edge("k4", "h2", via=[(ht - 1.8, 2.6), (ht - 1.8, 9.2)], dashed=True)
d.edge("k2", "k1")
d.edge("k3", "e", via=[(kh - 1.75, 4.0), (kh - 1.75, 1.2)])
d.save(sys.argv[1])
