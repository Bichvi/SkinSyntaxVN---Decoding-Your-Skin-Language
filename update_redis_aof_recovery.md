# Xử lý sự cố Redis không khởi động vì file AOF hỏng (12/12/2026)

## Sự cố

Ngày 12/12/2026, container `skinsyntax-redis` (image `redis:7-alpine`, chạy với `--appendonly yes --appendfsync everysec`, volume `skinsyntax-redis-data` mount vào `/data`) tự khởi động lại liên tục, tổng cộng 73 lần kể từ 14:48. Docker vừa khởi động lại lúc 14:44, và có khả năng Redis đang ghi file AOF thì bị ngắt đột ngột. Log của container báo `Bad file format reading the append only file appendonly.aof.35.incr.aof`.

Hậu quả: mọi cache dùng Redis tắt, @Syna báo chưa sẵn sàng, và Flask (`skinsyntax-ai`) nhớ mãi lỗi Redis lúc khởi động nên không tự dùng lại cache khi Redis sống lại.

## Dấu hiệu nhận biết

Lệnh `docker ps -a` cho thấy `skinsyntax-redis` ở trạng thái `Restarting (1)`. Lệnh `docker logs skinsyntax-redis --tail 50` có dòng "Bad file format reading the append only file".

## Các bước xử lý

Dừng container để nó không tự khởi động lại và ghi thêm vào volume.

```powershell
docker stop skinsyntax-redis
```

Sao lưu toàn bộ volume ra ngoài trước khi sửa bất cứ thứ gì, dùng một container tạm và mount volume ở chế độ chỉ đọc.

```powershell
New-Item -ItemType Directory -Force C:\Users\GIGABYTE\backups\redis
docker run --rm -v skinsyntax-redis-data:/data:ro -v C:\Users\GIGABYTE\backups\redis:/backup redis:7-alpine tar czf /backup/skinsyntax-redis-data-20261212-before-aof-fix.tar.gz -C /data .
```

Xem mức độ hỏng bằng `redis-check-aof`, chạy trong thư mục `appendonlydir` của volume. Lệnh này chỉ đọc, chưa sửa gì.

```powershell
docker run --rm -v skinsyntax-redis-data:/data -w /data/appendonlydir redis:7-alpine redis-check-aof appendonly.aof.manifest
```

Sửa file bằng `--fix`. Lệnh sẽ cắt phần cuối bị hỏng và hỏi xác nhận nên cần trả lời `y`.

```powershell
docker run --rm -v skinsyntax-redis-data:/data -w /data/appendonlydir redis:7-alpine sh -c "echo y | redis-check-aof --fix appendonly.aof.manifest"
```

Kiểm tra lại file đã hợp lệ, rồi khởi động Redis và thử PING.

```powershell
docker run --rm -v skinsyntax-redis-data:/data -w /data/appendonlydir redis:7-alpine redis-check-aof appendonly.aof.manifest
docker start skinsyntax-redis
docker exec skinsyntax-redis redis-cli PING
```

Kết quả mong đợi của lệnh cuối là `PONG`. Các worker Celery của AI Idol tự kết nối lại. Riêng Flask: nếu bản code chưa có cơ chế thử lại (xem phần dưới) hoặc muốn chắc chắn thì restart container.

```powershell
docker restart skinsyntax-ai
```

## Kết quả ngày 12/12/2026

Trong tổng 26 685 440 byte của file AOF, chỉ 3 961 byte cuối bị hỏng và đã bị cắt. Bản sao lưu nằm ở `C:\Users\GIGABYTE\backups\redis\skinsyntax-redis-data-20261212-before-aof-fix.tar.gz`. Sau khi nạp lại, db0 có 36 key và db2 có 2 347 key, khớp với trạng thái trước sự cố; suy ra từ việc nhật ký có hơn 20 nghìn lệnh DEL rằng phần bị cắt không làm mất dữ liệu đáng kể (đây là suy luận, chưa đối chiếu trực tiếp với dữ liệu gốc). `redis-cli PING` trả `PONG`.

## Vá phía Flask

Trước đây `get_redis()` trong `ai-service-flask/chatbot_service/redis_store.py` chỉ kiểm tra Redis một lần ở lần dùng đầu tiên, nên Redis hỏng lúc Flask khởi động thì cache tắt cho tới khi restart Flask. Nay hàm này nhớ thời điểm lỗi (`_failed_at`, đo bằng `time.monotonic()`) và chỉ thử lại sau `RETRY_SECONDS = 30` giây. Trong 30 giây đó nó trả `None` ngay, không chặn request. Kết nối thành công được giữ lại như cũ. Test nằm ở `ai-service-flask/tests/test_redis_store_retry.py`.

Module `ai-service-flask/shared/redis_store.py` (dùng cho cache trang chủ, gợi ý và tìm kiếm) cũng đã được vá tương tự, nên cả hai helper đều thử kết nối lại sau 30 giây. Test của module này nằm ở `ai-service-flask/tests/test_shared_redis_store_retry.py`.
