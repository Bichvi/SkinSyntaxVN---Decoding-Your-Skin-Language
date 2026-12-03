# Tối ưu toàn diện dev — tiến độ 03/12/2026

Phạm vi: dev f81acd7, giữ working tree; không deploy/main, không thêm chi phí. Yêu cầu hiện tại khôi phục loader toàn màn hình, thay quyết định loader góc của đợt trước. Không bỏ prefetch/cache/SWR.

Các giai đoạn đang thực hiện:
1. Đo cùng điều kiện các route công khai/tài khoản/giỏ/routine; audit explain/index, PHP/Flask/Redis, tài nguyên và endpoint production công khai.
2. Sửa bottleneck lớn nhất theo số liệu; bảo toàn API, cá nhân hóa và checkout xác minh nguồn chính. Index cần được kiểm tra local trước; không áp dụng schema vào Atlas dùng chung/production.
3. Khôi phục SYNA toàn màn hình và skeleton theo route, animation nhẹ, không delay fetch hoặc giữ loader khi có dữ liệu.
4. Kiểm chứng cache/invalidation và các luồng ở 390/820/1440; benchmark cùng cấu hình; ghi cả FAIL/BLOCKED và phần AWS chưa có quyền quan sát.

Tiêu chí hoàn thành: source sửa thật, số đo trước/sau không trộn môi trường, request không chờ loader/AI phụ, không duplicate navigation/prefetch; auth/cart/checkout và cache privacy giữ nguyên; không tự gắn PASS cho thao tác chưa chạy.

Đã chốt đợt triển khai và kiểm chứng: [báo cáo kết quả](comprehensive-performance-20261203.md). Bảng đo cuối là after-complete.json; không dùng các lượt chạy đồng thời trước đó để kết luận. Tối ưu warm cache/auth, batch reads, defer gợi ý/popup và fullscreen SYNA đã kiểm thử. Cold home/Routine chưa đạt mục tiêu; EC2 metrics/image/region chưa có bằng chứng truy cập. Không deploy hoặc sửa dữ liệu Atlas.
