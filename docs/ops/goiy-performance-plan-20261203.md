# /goiy và hiệu năng toàn site — phạm vi đo 03/12/2026

Dev 5b57b4e, working tree được giữ nguyên từ lượt trước, gồm thay đổi chatbot/thesis riêng. Không deploy/main, không dữ liệu Atlas hoặc dịch vụ/resource mới. Đọc yêu cầu trong attachment bb8854f8 và yêu cầu trực tiếp; ưu tiên /goiy 503 trước.

1. Tái hiện HTTP/server vs service-worker 503; đọc router và cấu hình thực (chỉ flag không bí mật), trace PHP/Flask/DB/cache và tài nguyên theo thời gian. Guest/member tổng hợp, không tài khoản thật.
2. Profile command Mongo và Cypher read-only bằng EXPLAIN/PROFILE có giới hạn; kiểm tra job nền đang chạy, connection/session locks, N+1 và cache. Không mặc định Neo4j CPU là thủ phạm.
3. Sửa chỉ bottleneck đã đo; giữ ranking, auth, giá/kho, cache scope/invalidation, SYNA full-screen và hover 2.2 s. Chạy impact trước edit symbol.
4. Đo lại từng trang và p50/p95; load 10/25/50 chỉ vào dữ liệu local/fixture, tuyệt đối không stress Atlas/production. Ghi rõ khác biệt FPM/CLI/proxy nếu có. Dừng tăng tải nếu có dấu hiệu mất ổn định, không tắt service để tạo kết quả.
5. Test hồi quy thực, fallback/error/recovery và cách ly user; ghi rõ NOT RUN nếu thiếu bằng chứng. Bàn giao source, timings, Docker CPU/RAM và giới hạn. Dọn fixture/namespace do nhiệm vụ tạo.

Ban đầu: FPM cấu hình 20 children (không tăng), AI gunicorn gthread, Neo4j và catalog-worker limit 1.5 GiB. Snapshot idle Neo4j 1.28%/1.224 GiB, catalog worker 975 MiB. PHP flags AI_GOIY_SYNC_AI=0, HOME_GRAPH_ENABLED=0. Đây chưa phải số đo peak hay kết luận nguyên nhân. GitNexus index chậm 5 commits; mọi trace được đối chiếu code/router hiện tại.

Kết quả và giới hạn đã được ghi tại `goiy-performance-profile-20261203.md`, artifacts `output/playwright/goiy-performance/summary.json`. COMBINE: hydrate catalog sau deduplication nhưng giữ toàn bộ ranking/record cũ; raw graph cache dùng lại ResponseCache SWR/single-flight. KEEP CURRENT: SYNA, hover 2.2 s, private tab scope, account guard, checkout nguồn chính xác. ADD FEATURE: schema bootstrap ngoài HTTP và chẩn đoán/breaker cho DNS constructor failure. MANUAL REVIEW: 503 lịch sử không có exception, DNS authoritative ngoài ứng dụng, index detail Atlas, cấu hình/quota production không truy cập được. Không nhận cold local guest /goiy hoặc mọi trang đều nhanh hơn; các thử nghiệm facet/compression/defer không đủ lợi ích đã không giữ.
