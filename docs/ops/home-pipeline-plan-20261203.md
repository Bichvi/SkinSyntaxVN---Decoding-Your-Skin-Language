# Homepage critical path — profiling và sửa 03/12/2026

Dev 5b57b4e, giữ working tree từ prefetch. Không deploy, không thay Atlas hay thêm Redis/dịch vụ trả phí.

1. Instrument component timings không ghi PII/query/secret; đo từng command Mongo và payload, Redis client, MVC/templates. Snapshot Redis cold/warm namespace riêng, không FLUSHDB. Ghi điều kiện cache RCM file riêng.
2. Browser waterfall trước sửa, guest + account test trên cùng snapshot local; Atlas guest read-only riêng. A/B RCM, graph eager/disabled, chatbot và static/network bằng test harness, không xóa chức năng.
3. Ưu tiên gỡ công việc tuần tự khỏi critical path và giữ nguyên giá/kho/auth. Đối chiếu payload/selection và mutation contracts trước khi đổi query. Phần phụ render bất đồng bộ, không chặn mua sắm.
4. Đo lại cùng máy/data/cache protocol, kiểm thử request/skeleton/error/auth/cart/checkout, 390/820/1440. Bảng timing, lệnh, artifacts, giới hạn và phần chưa xác minh.

GitNexus index cũ 5 commit: HomeController.index UNKNOWN, đã trace 3 router; latest HIGH (home flow), hydrateCampaignItems HIGH (flash/ranking/raw product). Đã báo tác động trước khi đổi; không đổi payload nghiệp vụ chỉ vì mới/nhỏ hơn.

Baseline Atlas Redis-cold đầu: 13.307,85 ms, 29 commands Mongo 11.395,84 ms. Public snapshot 10.150 ms; routine 1.752 ms; RCM 32,6 ms. Warm 1.647 ms, 2 commands. Đây là CLI elapsed, chưa phải DOM/TTFB HTTP.
