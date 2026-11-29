# -*- coding: utf-8 -*-
"""Sơ đồ activity mẫu UC12.1 theo đặc tả, 2 làn: Khách hàng | Hệ thống."""
import sys
from diagram import Diagram, ACT
WHITE = ("#ffffff", "#333333")
st = ACT if sys.argv[2] == "xanh" else WHITE

d = Diagram(12.5, 13.6)
kh, ht = d.lanes(["Khách hàng", "Hệ thống"], bottom=0.3)
d.start("s", kh, 12.4)
d.act("k1", kh, 11.4, "Chọn tab “Thông tin tài khoản”\ntrong trang Tài khoản của tôi", w=3.9, h=0.85, style=st)
d.act("h2", ht, 11.4, "Hiển thị thông tin hiện có: họ tên,\ngiới tính, năm sinh, số điện thoại,\nđịa chỉ", w=4.2, h=1.0, style=st)
d.act("k3", kh, 9.9, "Chỉnh sửa thông tin\ncần thay đổi", w=3.4, style=st)
d.act("k4", kh, 8.5, "Nhấn “Lưu thông tin”", w=3.4, style=st)
d.act("h5", ht, 8.5, "Kiểm tra họ tên không trống\nvà năm sinh hợp lệ", w=3.9, style=st)
d.dec("d1", ht, 7.1, "Hợp lệ?", style=st)
d.act("e1", kh, 7.1, "Thông báo “Họ tên không được\nđể trống.” hoặc “Năm sinh\nkhông hợp lệ.”", w=3.9, h=1.0, style=st)
d.act("h6", ht, 5.6, "Lưu thông tin vào\ncơ sở dữ liệu", w=3.4, style=st)
d.dec("d2", ht, 4.2, "Lưu thành\ncông?", w=1.7, h=1.0, style=st)
d.act("e2", kh, 4.2, "Thông báo “Không thể cập nhật\nthông tin tài khoản.”", w=3.9, style=st)
d.act("h7", ht, 2.7, "Thông báo “Đã cập nhật thông tin\ntài khoản.”, cập nhật giao diện", w=4.2, style=st)
d.end("e", ht, 1.3)
d.edge("s", "k1"); d.edge("k1", "h2"); d.edge("h2", "k3", via=[(ht, 9.9)])
d.edge("k3", "k4"); d.edge("k4", "h5"); d.edge("h5", "d1")
d.edge("d1", "e1", "Không hợp lệ"); d.edge("e1", "k3", via=[(kh - 2.25, 7.1), (kh - 2.25, 9.9)])
d.edge("d1", "h6", "Hợp lệ"); d.edge("h6", "d2")
d.edge("d2", "e2", "Không"); d.edge("e2", "k4", via=[(kh + 2.25, 4.2), (kh + 2.25, 8.5)] if False else [(kh - 2.4, 4.2), (kh - 2.4, 8.5)])
d.edge("d2", "h7", "Có"); d.edge("h7", "e")
d.save(sys.argv[1])
