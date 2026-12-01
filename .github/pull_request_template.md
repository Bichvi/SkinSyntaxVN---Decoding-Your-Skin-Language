## Vấn đề

<!-- Mô tả lỗi/tính năng và bằng chứng hiện trạng. -->

## Giải pháp

<!-- Nêu phạm vi, hợp đồng được giữ nguyên và file/service bị ảnh hưởng. -->

## Đã kiểm tra

- [ ] CI `Validate source and deployment config` đạt
- [ ] Test mục tiêu đã chạy và ghi lệnh/kết quả
- [ ] Không commit secret, `.env`, dữ liệu production hoặc media sinh ra
- [ ] Không thay schema/migration ngoài phạm vi đã duyệt
- [ ] Đã nghiệm thu luồng bị ảnh hưởng trên môi trường phù hợp

## Production

- [ ] PR này không deploy từ `dev`
- [ ] Nếu merge vào `main`, đã xác định image/service sẽ thay đổi
- [ ] Có health/smoke check và rollback tương ứng
- [ ] Không xóa volume, reset database hoặc dùng Docker prune diện rộng

## Ghi chú/rủi ro còn lại

<!-- Ghi rõ BLOCKED, NOT RUN và thao tác cần reviewer/operator thực hiện. -->
