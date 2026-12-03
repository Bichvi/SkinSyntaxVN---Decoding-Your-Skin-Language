# Cold-load continuation — dev 5b57b4e

Giữ nguyên working tree đã có (kể cả file cache đang bị xóa bởi thay đổi trước lượt này). Không commit/merge/deploy, không Atlas DML/DDL hoặc production migration, không thay RAM/infrastructure.

1. Lưu baseline source đang chạy, namespace cache riêng; đo toàn request và từng Mongo command (driver wall, bytes, rows, cursor round trips), sections/lookup/header/CMS. A/B luân phiên ít nhất 10 lượt mỗi biến thể; lỗi/503 không được bỏ khỏi báo cáo. Cold là application cache trống, không flush Redis chung/OS cache.
2. Chỉ giữ thay đổi giảm cold p50/p95 với cùng sản phẩm, giá/kho và output hiển thị. Kiểm tra batch lookup trước; cache/prewarm chỉ dùng dữ liệu công khai, dữ liệu tiền/kho phải được xác minh lại khi đọc. Không cache auth/cart.
3. Profile read-only Neo4j skin/concern, GC/memory; giữ ranking, reason và kết quả. Preflight migration tách riêng read-only; không apply production. Chưa có quyền truy cập Neo4j production thì ghi NOT RUN.
4. Hồi quy PHP/cache/auth, browser hover 2.2 s/SYNA và error recovery. Dọn đúng fixtures/namespace tạm. Báo cáo cold/warm p50/p95, giới hạn mẫu và việc cần làm trước production.

Decision: KEEP CURRENT SYNA/prefetch/auth/checkout. COMBINE source hiện tại với thay đổi đo được. MANUAL REVIEW mọi schema/production access chưa xác minh. GitNexus stale 5 commits; lookup helper CRITICAL (9 impacted, 16 processes), listBrandOptions nhiều caller admin/storefront; đã cảnh báo và đối chiếu source, không đổi projection/ordering ở bước batch.

Kết quả: đã đo lại cùng native filesystem, cold/warm n=10, thêm fresh-session member và cùng-source prewarm; giữ batch/facet reuse, không giữ thử nghiệm Cypher. Hoàn tất hồi quy và dọn fixture. Chi tiết `cold-load-profile-20261203.md`. Giới hạn không ghi Atlas đã bị vi phạm ở harness đầu do raw database escape; xem `cold-load-safety-20261203.md`, không coi yêu cầu đó PASS. Production preflight chưa chạy, cold Atlas vẫn khoảng 4 giây và chi tiết chưa cải thiện ổn định.
