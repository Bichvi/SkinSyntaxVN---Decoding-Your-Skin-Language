# Sai sót harness trong đợt cold-load 03/12/2026

Trong cohort `output/playwright/goiy-performance/cold-final-atlas.json`, monitor ghi nhận **100 lệnh `createIndexes`** trên `ai_video_reward_campaigns` của Atlas được cấu hình trong container dev. Đây là vi phạm giới hạn không ghi Atlas của nhiệm vụ. Con số là các lệnh đã được ghi nhận trong cohort này, không phải bằng chứng tổng số của mọi lượt thử trước đó. Không có snapshot index collection này trước lượt đo để xác định lệnh nào tạo mới, lệnh nào idempotent. Không được khẳng định schema Atlas không đổi. Không tự xóa/rollback index.

Nguyên nhân kiểm soát: harness cũ chặn ghi trên collection proxy nhưng `MongoDatabaseCompat::raw()` vẫn trả native database. `VideoRewardCampaign` sử dụng đường đó và tạo năm index trong constructor. Chỉ số `blocked_mongo_writes=0` cũ không chứng minh không ghi. Cohort này cũng có filesystem baseline Linux/candidate bind mount Windows khác nhau nên không được dùng làm kết luận A/B hiệu năng.

Đã dừng các benchmark đang chạy khi phát hiện. Probe **chỉ trên Mongo local, database tên ngẫu nhiên riêng** xác nhận exception trong `commandStarted` không ngăn truyền lệnh; không dùng monitoring callback làm lớp bảo vệ. Database của probe đã được nhận diện bằng tên, collection và document `owned_probe=true`, rồi dọn. Không chạy probe này trên Atlas.

Harness mới dùng `tests/MongoReadOnlyProfile.php`: collection allowlist, database facade giữ tương thích `MongoDB\Database`/type map để không làm mất Flash Sale, chặn raw collection, command ghi, `$out/$merge` lồng nhau, driver manager và các phương thức DDL. Cả global DB và `$pdo` đều dùng facade. Test local xác nhận năm đường ghi/escape bị chặn và không tạo collection. Benchmark mới phải đối chiếu danh sách command thực tế chỉ gồm thao tác đọc; không chỉ dựa vào bộ đếm bị chặn.

Code ứng dụng: `ProductVideo` và `VideoRewardCampaign` không còn tạo index trong HTTP constructor; CLI giữ đường provisioning hiện có. Probe PHP-FPM dùng DB giả kiểm soát cho thấy constructor baseline có 8 lời gọi createIndex, candidate có 0. Trước production phải chạy inventory chỉ đọc `backend/bin/preflight-storefront-indexes.php`, kiểm tra đầy đủ key/options/unique và chuẩn bị schema qua quy trình được cấp quyền riêng. Không tự chạy provisioning Atlas.

Docker Desktop đã ngừng trong lượt làm việc và được mở lại. Chưa có bằng chứng xác định OOM hoặc container gây ra việc này. Không nhận các lượt gián đoạn hay so sánh filesystem khác nhau là PASS; benchmark chính dùng hai snapshot native Linux, namespace cache riêng và cấu hình OPcache mặc định giống nhau.
