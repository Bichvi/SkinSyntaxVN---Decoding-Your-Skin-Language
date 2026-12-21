# -*- coding: utf-8 -*-
"""Sinh 7 sơ đồ activity quy trình (thư mục 02_SoDo_Activity_QuyTrinh) theo nguyên tắc UML như gen_activity.py.
Chạy: python gen_quytrinh.py <thư_mục_ra>"""
import os
import sys

import gen_activity as G
from gen_activity import Chart


def L(name, l, r, mx, bx=None):
    return dict(name=name, l=l, r=r, mx=mx, bx=bx if bx is not None else mx)


def seqs(C, ids):
    for a, b in zip(ids, ids[1:]):
        C.edge("seq", a, b, None, "below")


def dec(C, nid, lane, x=None):
    C.node(nid, "dec", lane, x=x)


def step(C, nid, lane, text, **kw):
    C.node(nid, "step", lane, text=text, **kw)


def box(C, nid, lane, text, x=None, **kw):
    C.node(nid, "box", lane, x=C.lanes[lane]["bx"] if x is None else x, text=text, **kw)


def merge(C, nid, lane):
    C.node(nid, "merge", lane)


GD = G.GAP_DEC


# ---------------------------------------------------------------- Hình 1.2
def f_1_2():
    C = Chart("", lanes=[L("Khách hàng", 0.2, 4.0, 2.1), L("Hệ thống", 4.0, 11.0, 5.9, 9.35), L("Nhân viên", 11.0, 14.2, 12.55)])
    C.node("s", "start", 0); C.row(["s"])
    for n, ln, t in [("k1", 0, "Khách hàng làm khảo sát loại da"), ("h1", 1, "Hệ thống lập hồ sơ da"),
                     ("h2", 1, "Hệ thống gợi ý sản phẩm kèm lý do phù hợp"),
                     ("k2", 0, "Khách hàng thêm sản phẩm vào giỏ hàng"), ("h3", 1, "Hệ thống kiểm tra xung đột hoạt chất")]:
        step(C, n, ln, t); C.row([n])
    dec(C, "d1", 1); box(C, "h4", 1, "Hệ thống hiển thị cảnh báo và lời khuyên"); C.row(["d1", "h4"], gap=GD)
    merge(C, "m1", 0); C.row(["m1"])
    step(C, "k3", 0, "Khách hàng đặt hàng trên web hoặc qua chatbot (OTP)"); C.row(["k3"])
    for n, ln, t in [("n1", 2, "Nhân viên xác nhận đơn hàng"), ("n2", 2, "Nhân viên giao hàng"), ("n3", 2, "Nhân viên cập nhật “Hoàn thành”")]:
        step(C, n, ln, t, w=2.8, wrapn=19); C.row([n])
    step(C, "k4", 0, "Khách hàng đánh giá sản phẩm"); C.row(["k4"])
    C.node("e", "end", 0); C.row(["e"], gap=0)
    seqs(C, ["s", "k1", "h1", "h2", "k2", "h3", "d1"])
    C.edge("side", "d1", "h4", "Có xung đột hoạt chất", "above", 13)
    C.edge("rail", "h4", "m1")
    C.edge("seq", "d1", "m1", "Không có xung đột", "below")
    seqs(C, ["m1", "k3", "n1", "n2", "n3", "k4", "e"])
    return C


# ---------------------------------------------------------------- Hình 3.12
def f_3_12():
    C = Chart("", lanes=[L("Khách hàng", 0.2, 4.0, 2.1), L("Hệ thống", 4.0, 10.8, 5.9, 9.3), L("Cổng đối soát", 10.8, 14.2, 12.3)])
    C.node("s", "start", 0); C.row(["s"])
    for n, ln, t in [("k1", 0, "Khách hàng bấm thanh toán từ giỏ hàng"), ("a2", 1, "Hệ thống hiển thị thông tin giao hàng có sẵn"),
                     ("a3", 0, "Khách hàng nhập voucher hoặc dùng điểm (nếu có)"), ("a3b", 1, "Hệ thống kiểm tra ưu đãi")]:
        step(C, n, ln, t); C.row([n])
    dec(C, "d1", 1); box(C, "b1", 1, "Hệ thống báo lý do và giữ nguyên giá"); C.row(["d1", "b1"], gap=GD)
    merge(C, "m1", 1); C.row(["m1"])
    for n, ln, t in [("a4", 1, "Hệ thống tính tạm tính, giảm giá, phí vận chuyển và tổng tiền"),
                     ("a5", 0, "Khách hàng chọn hình thức thanh toán và bấm đặt hàng"), ("a6", 1, "Hệ thống kiểm tra tồn kho")]:
        step(C, n, ln, t); C.row([n])
    dec(C, "d2", 1); box(C, "b2", 1, "Hệ thống báo hết hàng và đưa khách quay lại giỏ hàng"); C.row(["d2", "b2"], gap=GD)
    dec(C, "d3", 1); box(C, "a9", 1, "Hệ thống tạo đơn “Chờ thanh toán” và hiển thị mã QR"); C.row(["d3", "a9"], gap=GD)
    step(C, "a8", 1, "Hệ thống tạo đơn “Chờ xác nhận” và trừ tồn kho")
    box(C, "a10", 2, "Cổng đối soát gửi thông báo giao dịch", w=2.8, wrapn=19)
    C.row(["a8", "a10"])
    box(C, "a11", 1, "Hệ thống cập nhật trạng thái “Đã thanh toán”"); C.row(["a11"])
    merge(C, "m2", 1); C.row(["m2"])
    step(C, "a12", 1, "Hệ thống hiển thị trang cảm ơn và thông báo cho nhân viên"); C.row(["a12"])
    merge(C, "mE", 1); C.row(["mE"])
    C.node("e", "end", 1); C.row(["e"], gap=0)
    seqs(C, ["s", "k1", "a2", "a3", "a3b", "d1"])
    C.edge("side", "d1", "b1", "Ưu đãi không hợp lệ", "above", 13); C.edge("rail", "b1", "m1")
    C.edge("seq", "d1", "m1", "Ưu đãi hợp lệ hoặc không dùng", "below")
    seqs(C, ["m1", "a4", "a5", "a6", "d2"])
    C.edge("side", "d2", "b2", "Hết hàng", "above", 13); C.edge("rail", "b2", "mE")
    C.edge("seq", "d2", "d3", "Còn hàng", "below")
    C.edge("side", "d3", "a9", "Thanh toán bằng mã QR", "above", 13)
    C.edge("seq", "d3", "a8", "Thanh toán khi nhận hàng (COD)", "below")
    C.edge("seq", "a9", "a10", None, "below"); C.edge("seq", "a10", "a11", None, "below"); C.edge("seq", "a11", "m2", None, "below")
    C.edge("seq", "a8", "m2", None, "below")
    seqs(C, ["m2", "a12", "mE", "e"])
    return C


# ---------------------------------------------------------------- Hình 3.13
def f_3_13():
    C = Chart("", lanes=[L("Khách hàng", 0.2, 3.9, 2.05), L("Chatbot (LangGraph)", 3.9, 10.9, 5.8, 9.4), L("Hệ thống PHP", 10.9, 14.2, 12.3)])
    C.node("s", "start", 0); C.row(["s"])
    step(C, "k1", 0, "Khách hàng gửi tin nhắn", w=3.0, wrapn=19); C.row(["k1"])
    step(C, "c1", 1, "Chatbot phân loại ý định và tạo hàng đợi ý định"); C.row(["c1"])
    dec(C, "dA", 1); box(C, "bA", 1, "Chatbot gửi câu hỏi làm rõ cho khách"); C.row(["dA", "bA"], gap=GD)
    merge(C, "mL", 1); C.row(["mL"])
    step(C, "c2", 1, "Chatbot lấy ý định đầu hàng đợi"); C.row(["c2"])
    dec(C, "dB", 1); box(C, "cK", 1, "Chatbot trả lời bằng RAG"); C.row(["dB", "cK"], gap=GD)
    step(C, "cG", 1, "Chatbot (Agent) chọn và gọi công cụ")
    box(C, "p1", 2, "Hệ thống PHP đọc và cập nhật giỏ hàng, đơn hàng", x=12.3, w=2.4, wrapn=17)
    C.row(["cG", "p1"])
    dec(C, "dD", 1); box(C, "cH", 1, "Chatbot lập bản nháp đơn hàng"); C.row(["dD", "cH"], gap=GD)
    step(C, "k2", 0, "Khách hàng xác nhận đơn và nhập mã OTP", w=3.0, wrapn=19)
    box(C, "p2", 2, "Hệ thống PHP kiểm tra OTP và tạo đơn hàng", x=12.3, w=2.4, wrapn=17)
    C.row(["k2", "p2"])
    merge(C, "mC", 1); C.row(["mC"])
    dec(C, "dE", 1); C.row(["dE"], gap=GD)
    step(C, "cZ", 1, "Chatbot trả kết quả dạng luồng"); C.row(["cZ"])
    step(C, "k3", 0, "Khách hàng xem câu trả lời", w=3.0, wrapn=19); C.row(["k3"])
    merge(C, "mE", 0); C.row(["mE"])
    C.node("e", "end", 0); C.row(["e"], gap=0)
    seqs(C, ["s", "k1", "c1", "dA"])
    C.edge("side", "dA", "bA", "Cần làm rõ", "above", 13); C.edge("rail", "bA", "mE")
    C.edge("seq", "dA", "mL", "Không cần làm rõ", "below")
    seqs(C, ["mL", "c2", "dB"])
    C.edge("side", "dB", "cK", "Kiến thức hoặc hỗ trợ", "above", 13); C.edge("rail", "cK", "mC")
    C.edge("seq", "dB", "cG", "Tư vấn hoặc giao dịch", "below")
    C.edge("side", "cG", "p1", None, "above", 13)
    C.edge("seq", "p1", "dD", None, "below")
    C.edge("side", "dD", "cH", "Khách muốn mua hàng", "above", 13)
    C.edge("seq", "dD", "mC", "Không mua hàng", "below")
    C.edge("seq", "cH", "k2", None, "below"); C.edge("side", "k2", "p2", None, "above", 13); C.edge("seq", "p2", "mC", None, "below")
    C.edge("seq", "mC", "dE", None, "below")
    C.edge("rail", "dE", "mL", "Còn ý định trong hàng đợi", "above", G.GW_FAR)
    C.edge("seq", "dE", "cZ", "Hết ý định trong hàng đợi", "below")
    seqs(C, ["cZ", "k3", "mE", "e"])
    return C


# ---------------------------------------------------------------- Hình 3.14
def f_3_14():
    C = Chart("Khách hàng")

    def S(n, ln, t):
        step(C, n, ln, t); C.row([n])
    C.node("s", "start", 0); C.row(["s"])
    S("c1", 0, "Khách hàng mở trang giỏ hàng hoặc thay đổi giỏ hàng")
    S("a1", 1, "Hệ thống kiểm tra giỏ hàng")
    dec(C, "d1", 1); box(C, "x1", 1, "Hệ thống không phân tích giỏ hàng"); C.row(["d1", "x1"], gap=GD)
    S("a2", 1, "Hệ thống tạo khóa bộ đệm từ danh sách sản phẩm")
    S("a2b", 1, "Hệ thống tra cứu bộ đệm")
    dec(C, "d2", 1); C.row(["d2"], gap=GD)
    S("a3", 1, "Hệ thống truy vấn cặp xung đột trong Neo4j")
    dec(C, "d3", 1); box(C, "f1", 1, "Hệ thống tính lại bằng luật YAML dự phòng, không gợi ý và không lưu bộ đệm"); C.row(["d3", "f1"], gap=GD)
    for n, t in [("a4", "Hệ thống lọc theo thứ hạng thành phần"), ("a5", "Hệ thống gộp mức độ cao nhất cho mỗi cặp"),
                 ("a6", "Hệ thống xác định bước routine còn thiếu"), ("a7", "Hệ thống chọn sản phẩm bổ sung không xung đột"),
                 ("a8", "Hệ thống lưu kết quả vào bộ đệm")]:
        S(n, 1, t)
    merge(C, "mR", 1); C.row(["mR"])
    S("a9", 1, "Hệ thống trả khối cảnh báo và gợi ý routine")
    S("c2", 0, "Khách hàng xem cảnh báo xung đột và gợi ý bổ sung")
    merge(C, "mE", 0); C.row(["mE"])
    C.node("e", "end", 0); C.row(["e"], gap=0)
    seqs(C, ["s", "c1", "a1", "d1"])
    C.edge("side", "d1", "x1", "Giỏ hàng rỗng", "above", 13); C.edge("rail", "x1", "mE")
    C.edge("seq", "d1", "a2", "Giỏ hàng có sản phẩm", "below")
    seqs(C, ["a2", "a2b", "d2"])
    C.edge("rail", "d2", "mR", "Có trong bộ đệm", "above", G.GW_FAR)
    C.edge("seq", "d2", "a3", "Chưa có trong bộ đệm", "below")
    C.edge("seq", "a3", "d3", None, "below")
    C.edge("side", "d3", "f1", "Neo4j gặp lỗi", "above", 13); C.edge("rail", "f1", "mR")
    C.edge("seq", "d3", "a4", "Neo4j hoạt động bình thường", "below")
    seqs(C, ["a4", "a5", "a6", "a7", "a8", "mR", "a9", "c2", "mE", "e"])
    return C


# ---------------------------------------------------------------- Hình 3.15
def f_3_15():
    C = Chart("", lanes=[L("Quản trị viên", 0.2, 4.0, 2.1), L("Dịch vụ Syna - KOC ảo", 4.0, 8.0, 6.0), L("Worker xử lý nền (Celery)", 8.0, 14.2, 9.8)])

    def S(n, ln, t, **kw):
        step(C, n, ln, t, **kw); C.row([n])
    C.node("s", "start", 0); C.row(["s"])
    S("q1", 0, "Quản trị viên chọn sản phẩm và chế độ duyệt")
    S("s1", 1, "Dịch vụ tạo công việc và đưa vào hàng đợi")
    S("w1", 2, "Worker lấy dữ liệu sản phẩm và giá")
    S("w2", 2, "Worker truy xuất kiến thức bổ trợ (RAG)")
    merge(C, "mW", 2); C.row(["mW"])
    S("w3", 2, "Worker sinh kịch bản (biên kịch rồi biên tập)")
    S("w4", 2, "Worker kiểm tra với dữ liệu gốc và tự sửa lỗi")
    dec(C, "d1", 1); C.row(["d1"], gap=GD)
    S("s2", 1, "Dịch vụ chuyển trạng thái “Chờ duyệt”")
    S("q2", 0, "Quản trị viên xem kịch bản")
    dec(C, "d2a", 0); C.row(["d2a"], gap=GD)
    dec(C, "d2b", 0); C.row(["d2b"], gap=GD)
    merge(C, "mP", 2); C.row(["mP"])
    S("w5", 2, "Worker tạo giọng đọc (TTS)")
    S("w6", 2, "Worker dựng video nhân vật Syna")
    S("w7", 2, "Worker trộn nhạc nền và chuẩn hóa âm lượng")
    S("w8", 2, "Worker kiểm tra cuối")
    S("w9", 2, "Worker tải video lên kho lưu trữ R2")
    S("s3", 1, "Dịch vụ gắn video vào trang sản phẩm")
    merge(C, "mE", 1); C.row(["mE"])
    C.node("e", "end", 1); C.row(["e"], gap=0)
    seqs(C, ["s", "q1", "s1", "w1", "w2", "mW", "w3", "w4", "d1"])
    C.edge("rail", "d1", "mP", "Chế độ duyệt tự động", "above", G.GW_FAR)
    C.edge("seq", "d1", "s2", "Chế độ duyệt thủ công", "below")
    seqs(C, ["s2", "q2", "d2a"])
    C.edge("rail", "d2a", "mW", "Quản trị viên chọn viết lại", "above", G.GW_FAR)
    C.edge("seq", "d2a", "d2b", "Ngược lại", "below")
    C.edge("rail", "d2b", "mE", "Quản trị viên chọn hủy", "above", G.GW_FAR)
    C.edge("exit", "d2b", "mP", "Quản trị viên chọn duyệt")
    seqs(C, ["mP", "w5", "w6", "w7", "w8", "w9", "s3", "mE", "e"])
    return C


# ---------------------------------------------------------------- Hình 5.4
def f_5_4():
    C = Chart("", lanes=[L("Khách hàng", 0.2, 4.4, 2.3), L("Dịch vụ quét nhãn", 4.4, 11.2, 6.3, 9.7), L("Mô hình thị giác - ngôn ngữ", 11.2, 14.2, 12.3)])
    C.node("s", "start", 0); C.row(["s"])
    merge(C, "mK", 0); C.row(["mK"])
    step(C, "k1", 0, "Khách hàng chụp hoặc tải lên ảnh nhãn sản phẩm", w=3.4, wrapn=23); C.row(["k1"])
    step(C, "h1", 1, "Dịch vụ kiểm tra định dạng và dung lượng ảnh")
    step(C, "v1", 2, "Mô hình đọc ảnh bằng Groq; lỗi thì chuyển sang Gemini (tối đa 12 giây mỗi lần)", w=2.5, wrapn=17)
    C.row(["h1", "v1"])
    step(C, "v2", 2, "Mô hình trả về tên sản phẩm và đoạn thành phần", w=2.5, wrapn=17); C.row(["v2"])
    dec(C, "d1", 1); box(C, "k2", 1, "Dịch vụ báo ảnh không đọc được và yêu cầu chụp lại"); C.row(["d1", "k2"], gap=GD)
    merge(C, "mH", 1); C.row(["mH"])
    for n, t in [("h2", "Dịch vụ tách và chuẩn hóa tên thành phần theo từ điển"), ("h3", "Dịch vụ khớp với sản phẩm có trong danh mục"),
                 ("h4", "Dịch vụ lấy thành phần của các sản phẩm trong giỏ hàng"), ("h5", "Dịch vụ đối chiếu bộ luật xung đột và hồ sơ da của khách"),
                 ("h6", "Dịch vụ xếp lịch dùng sáng, tối và gợi ý sản phẩm thay thế")]:
        step(C, n, 1, t); C.row([n])
    step(C, "k3", 0, "Khách hàng xem kết quả phân tích", w=3.4, wrapn=23); C.row(["k3"])
    dec(C, "d2", 0); C.row(["d2"], gap=GD)
    C.node("e", "end", 0); C.row(["e"], gap=0)
    seqs(C, ["s", "mK", "k1", "h1"])
    C.edge("side", "h1", "v1", None, "above", 13)
    C.edge("seq", "v1", "v2", None, "below"); C.edge("seq", "v2", "d1", None, "below")
    C.edge("side", "d1", "k2", "Ảnh không phải nhãn", "above", 13); C.edge("rail", "k2", "mK")
    C.edge("seq", "d1", "mH", "Đúng là ảnh nhãn", "below")
    seqs(C, ["mH", "h2", "h3", "h4", "h5", "h6", "k3", "d2"])
    C.edge("rail", "d2", "mH", "Khách sửa danh sách thành phần nếu đọc sai", "above", G.GW_FAR)
    C.edge("seq", "d2", "e", "Khách không sửa", "below")
    return C


# ---------------------------------------------------------------- Hình 6.10
def f_6_10():
    C = Chart("", lanes=[L("Lập trình viên", 0.2, 3.8, 2.0), L("GitHub Actions", 3.8, 10.6, 5.7, 9.1), L("Máy chủ ảo (VPS) trên AWS", 10.6, 14.2, 12.3)])
    C.node("s", "start", 0); C.row(["s"])
    merge(C, "mP", 0); C.row(["mP"])
    step(C, "p", 0, "Lập trình viên đẩy mã (push, pull request) hoặc bấm Run workflow trên nhánh main, nhập SHA-256", w=3.2, wrapn=22); C.row(["p"])
    step(C, "c", 1, "GitHub Actions chạy job Kiểm tra: php -l, compileall, docker compose config, bash -n deploy.sh"); C.row(["c"])
    dec(C, "d1", 1); box(C, "b1", 1, "GitHub Actions báo lỗi để lập trình viên sửa mã"); C.row(["d1", "b1"], gap=GD)
    dec(C, "d2", 1); box(C, "b2", 1, "GitHub Actions báo CI thành công, không triển khai"); C.row(["d2", "b2"], gap=GD)
    step(C, "pk", 1, "GitHub Actions lấy tệp gợi ý từ commit, tính checksum, gửi qua SCP"); C.row(["pk"])
    step(C, "v1", 2, "Máy chủ kiểm tra checksum và ai-service đang khỏe", w=2.4, wrapn=17); C.row(["v1"])
    step(C, "v2", 2, "Máy chủ sao lưu tệp cũ, thay tệp mới, restart ai-service", w=2.4, wrapn=17); C.row(["v2"])
    step(C, "v3", 2, "Máy chủ kiểm tra sức khỏe, gọi thử API gợi ý, mở trang chủ", w=2.4, wrapn=17); C.row(["v3"])
    dec(C, "d3", 1); step(C, "rb", 2, "Máy chủ rollback: khôi phục tệp cũ, restart, kiểm tra lại", w=2.4, wrapn=17); C.row(["d3", "rb"], gap=GD)
    step(C, "done", 1, "GitHub Actions báo triển khai thành công")
    box(C, "fail", 1, "GitHub Actions báo triển khai thất bại")
    C.row(["done", "fail"])
    merge(C, "mE", 1); C.row(["mE"])
    C.node("e", "end", 1); C.row(["e"], gap=0)
    seqs(C, ["s", "mP", "p", "c", "d1"])
    C.edge("side", "d1", "b1", "Kiểm tra không đạt", "above", 13); C.edge("rail", "b1", "mP")
    C.edge("seq", "d1", "d2", "Kiểm tra đạt", "below")
    C.edge("side", "d2", "b2", "Không chạy tay trên nhánh main", "above", 13); C.edge("rail", "b2", "mE")
    C.edge("seq", "d2", "pk", "Chạy tay trên nhánh main", "below")
    C.edge("seq", "pk", "v1", None, "below"); C.edge("seq", "v1", "v2", None, "below"); C.edge("seq", "v2", "v3", None, "below"); C.edge("seq", "v3", "d3", None, "below")
    C.edge("side", "d3", "rb", "Kiểm tra sau triển khai không đạt", "above", G.GW_FAR)
    C.edge("seq", "d3", "done", "Kiểm tra sau triển khai đạt", "below")
    C.edge("seq", "rb", "fail", None, "below")
    C.edge("seq", "done", "mE", None, "below"); C.edge("rail", "fail", "mE")
    C.edge("seq", "mE", "e", None, "below")
    return C


FIGS = [("Hinh_1.2_Quy_trinh_mua_hang_co_tu_van_tren_SkinSyntaxVN", f_1_2),
        ("Hinh_3.12_So_do_activity_dat_hang_va_thanh_toan", f_3_12),
        ("Hinh_3.13_So_do_activity_tu_van_va_dat_hang_qua_chatbot", f_3_13),
        ("Hinh_3.14_So_do_activity_phan_tich_gio_hang", f_3_14),
        ("Hinh_3.15_So_do_activity_tao_video_Syna_KOC_ao", f_3_15),
        ("Hinh_5.4_Luong_quet_nhan_thanh_phan_bang_mo_hinh_thi_giac_ngon_ngu", f_5_4),
        ("Hinh_6.10_Quy_trinh_tich_hop_va_trien_khai_lien_tuc", f_6_10)]

if __name__ == "__main__":
    out = sys.argv[1]
    os.makedirs(out, exist_ok=True)
    for name, fn in FIGS:
        C = fn()
        st = G.render(C, os.path.join(out, name), False)
        ns = sum(n["kind"] == "start" for n in C.nodes.values())
        ne = sum(n["kind"] == "end" for n in C.nodes.values())
        print(name[:24], round(st["total"], 1), ns, ne, "phan", st["n"], "ty_le", st["parts"][0][3], "canh_bao", st["warnings"], "trung", st["overlaps"], flush=True)
