import json,os
J={"lan_dau":{"dat":395,"khong_dat":68,"chua_chay":27},
"du_lieu_moi":{
"TC-UC03-04":"Từ khóa: ceravee",
"TC-UC04-02":"Chọn bộ sưu tập Bán chạy",
"TC-UC21-07":"Gửi liên tiếp 7 bình luận trong vài giây",
"TC-UC22-02":"Nhận mốc xem 5 phút sau khi xem 400 giây",
"TC-UC22-03":"Nhận mốc xem 15 phút khi mới xem 70 giây",
"TC-UC42.1-07":"Mở biểu mẫu khi video đã xuất bản, sau đó video chuyển về nháp hoặc đang kết xuất rồi mới bấm lưu",
"TC-UC42.2-03":"Mở cấu hình rồi bỏ mã chiến dịch khỏi trang trước khi bấm Kích hoạt",
"TC-UC42.2-04":"Mở cấu hình khi video đã xuất bản, sau đó video chuyển về nháp rồi mới bấm Kích hoạt",
"TC-UC43.4-03":"Mở chi tiết khi chương trình chưa phát, sau đó chương trình bắt đầu phát rồi mới bấm Hủy",
"TC-UC43.4-04":"Mở chi tiết khi chương trình chưa phát, sau đó chương trình hoàn tất rồi mới bấm Hủy"},
"ly_do_chua_chay":"Có 13 ca chưa chạy vì cần dịch vụ ngoài hoặc tình huống không dựng được trong môi trường test. Bốn ca cần camera, LiveKit hoặc bản ghi thật (TC-UC08-01, TC-UC08-03, TC-UC41.4-01, TC-UC41.4-05). Năm ca cần gửi SMS thật (TC-UC12.1-02, 04, 05, 06, 09). Một ca cần tài khoản Google hoặc Facebook thật (TC-UC10-03). Hai ca cần LLM sửa kịch bản thất bại ba lần hoặc hết hạn mức (TC-UC43.2-07, TC-UC43.2-08). Một ca ở trang tĩnh nên không có nguồn dữ liệu để làm hỏng (TC-UC09-05).",
"ly_do_khong_dat":"Ca không đạt là TC-UC40.3-01. Hệ thống ẩn đánh giá và đánh dấu đã xóa nhưng vẫn giữ bản ghi trong CSDL để khách không đánh giá lại cùng một lần mua và không nhận Xu lần hai. Xóa hẳn bản ghi cần đổi cả phần thưởng và lời mời đánh giá nên được đưa vào việc cần làm tiếp.",
"bang":[
["PER-01","Máy chủ AWS: byte đầu tiên 5,6 đến 6,4 giây, lượt đầu 19,2 giây. Môi trường test cùng máy với CSDL: 0,8 đến 1,4 giây","Không đạt"],
["PER-02","Phân vị 95 là 133 ms với 4 yêu cầu đồng thời","Đạt"],
["PER-03","5 lượt hỏi có trả lời sau 5,0 đến 16,6 giây, trung vị 8,0 giây","Đạt"],
["SEC-01","Mật khẩu do hệ thống tạo đều là chuỗi bcrypt","Đạt"],
["SEC-02","10 lần sai báo lỗi đăng nhập; lần 11 bị từ chối, kể cả khi nhập đúng mật khẩu","Đạt"],
["SEC-03","Khách vãng lai bị chuyển tới đăng nhập; khách hàng và nhân viên nhận thông báo không có quyền","Đạt"],
["SEC-04","20/20 kiểm thử đơn vị đạt: mã 6 số, hết hạn 5 phút, khóa sau 5 lần sai, gửi lại sau 60 giây","Đạt"],
["SEC-05","Gọi /api/ trên máy chủ AWS trả mã 404","Đạt"],
["SEC-06","Câu hỏi chứa thẻ script và img onerror hiện dạng chữ, không có hộp thoại nào","Đạt"],
["REL-01","Dừng dịch vụ AI: xem sản phẩm, thêm giỏ và đặt hàng COD thành công; chatbot báo đang bận sau 5,1 giây","Đạt"],
["USA-01","7 trang ở bề rộng 375 px, không trang nào cuộn ngang","Đạt"],
["COM-01","Chrome 158 và Edge 158: mở trang chủ, đăng nhập, mở hồ sơ, không lỗi JavaScript","Đạt"],
["DEP-01","17 container đang chạy, 10 container ở trạng thái healthy, 7 container chưa khai báo healthcheck","Đạt một phần"]],
"nhan_xet":"Có 11 yêu cầu đạt, một yêu cầu đạt một phần và một yêu cầu không đạt. PER-01 không đạt trên máy chủ AWS. Cùng mã nguồn chạy cạnh CSDL chỉ cần khoảng 1 giây, nên nguyên nhân nhiều khả năng là các lượt đọc MongoDB Atlas qua mạng."}
p=os.path.join(os.path.dirname(os.path.abspath(__file__)),'nfr_final.json')
json.dump(J,open(p,'w',encoding='utf-8'),ensure_ascii=False,indent=1)
assert len(J["bang"])==13
