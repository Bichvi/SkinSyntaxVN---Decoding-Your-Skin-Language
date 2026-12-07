# Kiểm tra cuối deal livestream mascot Syna (Task 9)

Ngày chạy: 07/12/2026. Môi trường: server fixture `php -S 127.0.0.1:18081` với `e2e/live-acceptance-fixture.php`, MongoDB cục bộ 127.0.0.1:27017, database `skinsyntax_live_test_deal9a`. Không chạm Atlas. Seed thêm khách 3 và một chiến dịch Syna `LIVE` (program 2 sản phẩm 901, 902).

Cách chạy: luồng nhiều khách gửi HTTP thật tới server fixture bằng `curl`, mỗi tài khoản một cookie jar riêng. Giao diện xem bằng trình duyệt trong app. Playwright chưa được cài trên máy nên không chạy `e2e/mascot-live-deals.e2e.cjs` (kịch bản đã viết sẵn để chạy khi có Playwright).

## Kết quả

| Bước | Kết quả |
|---|---|
| Admin lưu deal 901: giá 89.000, 3 suất, giới hạn 2, mở 120 phút | PASS |
| Màn hình admin đọc lại deal, đã bán, đang giữ | PASS |
| Khách 1 thấy deal mở, còn 3 suất, sản phẩm đang giới thiệu là 901 | PASS |
| Khách 1 giữ 2 suất, thông báo "Đã giữ suất, còn 10:00 để thanh toán" | PASS |
| Giỏ khách 1 hiện giá live 89.000 và đồng hồ suất | PASS |
| Trang thanh toán ẩn VNPay, còn COD và chuyển khoản QR | PASS |
| Gửi thẳng `hinh_thuc_thanh_toan=vnpay` bị server từ chối với câu "Sản phẩm giá live chỉ thanh toán bằng COD hoặc chuyển khoản QR." | PASS |
| Khách 2 thấy còn 1 suất, giữ 1 suất | PASS |
| Khách 3 giữ suất: lúc đầu nhận `closed` "Deal này đã đóng hoặc chưa mở." | FAIL, đã sửa (commit `0e19c315`), chạy lại nhận `sold_out` "Deal đã hết suất." |
| Giao diện khách hiện "Hết suất" | FAIL lúc đầu (API báo `open=false` nên giao diện về nút giá thường), đã sửa bằng trường `sold_out`, chạy lại PASS |
| Thẻ ghim "Đang giới thiệu" trên video | FAIL lúc đầu (thẻ tự ẩn ở nhịp vẽ thứ hai vì tìm nhầm nút trong chính thẻ ghim), đã sửa, chạy lại PASS: "Đã bán 1/3 · Hết suất", "Bạn đang giữ 2 suất, còn 05:24" |
| Khách chưa đăng nhập giữ suất: 401 "Vui lòng đăng nhập để giữ suất." | PASS |
| Admin giữ suất: 403 | PASS |
| Đăng nhập từ `r=dangnhap&return=index.php?r=live&view=syna` quay về trang live | PASS |
| Đăng nhập với `return=https://evil.com` về trang chủ, không chuyển ra ngoài | PASS |

## Chưa chạy được

- Đặt đơn COD thật: bước tạo đơn của shop dùng transaction MongoDB, mà MongoDB cục bộ chạy đơn lẻ (không phải replica set) nên báo "Transaction numbers are only allowed on a replica set member or mongos". Chốt suất thành đơn đã được test logic (`MascotCheckoutTest`, 31 ca) và test tích hợp nguyên tử (`mascot_deal_concurrency_test.php`), nhưng chưa chạy qua luồng đặt hàng thật.
- Hủy đơn SePay quá hạn và trả suất: cũng dùng transaction nên lỗi cùng lý do trên server thử (log "Mascot live expiry failed ... CommandException", đơn vẫn pending, suất không bị trả nhầm). Phần logic đã có `MascotDealReleaseTest`. Cần chạy lại trên Atlas staging hoặc MongoDB replica set.
- Video Syna không phát trên server thử (đường dẫn video seed không có thật); không ảnh hưởng deal vì đồng hồ tính phía server.

## Việc nên làm tiếp

Chạy lại hai bước trên với MongoDB replica set cục bộ (`mongod --replSet`) hoặc môi trường staging, rồi chạy `e2e/mascot-live-deals.e2e.cjs` khi máy có Playwright.
