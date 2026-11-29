# Chạy và nghiệm thu Livestream

## Cấu hình ứng dụng

1. Cài PHP và Composer theo lockfile. PHP cần extension MongoDB, cURL, fileinfo, mbstring và OpenSSL. Kiểm tra rằng PHP và Nginx map đến cùng source, tài nguyên tĩnh và kho session.
2. Dùng MongoDB và LiveKit dành cho môi trường muốn kiểm tra. Chọn đúng `DB_MODE`, `MONGO_URI` và `MONGO_DB_NAME` theo [.env.example](../../../.env.example). `DB_MODE=local` dùng host MongoDB của Docker hoặc cổng 27018 khi PHP chạy bên ngoài Docker.
3. Cấu hình `LIVEKIT_URL` cho trình duyệt, kèm `LIVEKIT_API_KEY` và `LIVEKIT_API_SECRET` của đúng dự án. Địa chỉ browser phải truy cập được từ máy khách. Dùng HTTPS/WSS khi chạy ngoài loopback. Kiểm tra mạng qua WebRTC và TURN nếu kết nối media thất bại sau khi đã nhận token.
4. Giữ nhóm `R2_*` đang dùng cho video sản phẩm và phát lại bản ghi cũ. Dùng nhóm `LIVE_RECORDING_R2_*` cho bucket riêng của bản ghi mới. Egress ghi dưới prefix `live-recordings/`.
5. Bật ghi hình khi tạo phiên. Dùng webhook HTTPS của môi trường triển khai tại `index.php?r=api_live_egress_webhook`. Nếu dùng webhook theo phiên, cấu hình `LIVEKIT_EGRESS_WEBHOOK_URL` và khóa ký tương ứng. Có thể để localhost kiểm tra object sau khi kết thúc.
6. Trước khi thử trên máy khác, kiểm tra HTTP trả 200, key thuộc dự án LiveKit đang mở và cả Studio lẫn khách nhìn thấy cùng phiên. Trên staging kiểm tra thêm CORS, giờ hệ thống, cookie HTTPS, session store và thông tin chuyển tiếp qua proxy. CORS R2 không cần cho browser khi phát qua proxy PHP.

Tham chiếu [LiveKit Egress outputs](https://docs.livekit.io/transport/media/ingress-egress/egress/outputs/), [Cloudflare R2 S3](https://developers.cloudflare.com/r2/get-started/s3/) và [hạn mức LiveKit](https://docs.livekit.io/deploy/admin/quotas-and-limits/). Giới hạn và phí phụ thuộc gói/môi trường. Giữ phiên thử ngắn và dùng media giả lập cho tự động hóa.

## Kiểm tra và đổi dự án LiveKit Cloud

Chạy `php scripts/livekit-project.php --check` từ root repo. Script kiểm tra RoomService và ListEgress bằng cặp khóa hiện tại. Kết quả này xác nhận quyền truy cập API. Hạn mức phát, hạn mức ghi và webhook cần được xác minh theo từng mục bên dưới.

1. Tạo một file cấu hình riêng ngoài repo, ngoài thư mục web công khai và chỉ cấp quyền đọc cho tài khoản vận hành. Điền các giá trị lấy từ cùng một dự án LiveKit Cloud.

   ```dotenv
   LIVEKIT_URL=wss://your-project.livekit.cloud
   LIVEKIT_API_KEY=
   LIVEKIT_API_SECRET=
   LIVEKIT_INTERNAL_URL=
   ```

   Để trống `LIVEKIT_INTERNAL_URL` khi PHP truy cập trực tiếp LiveKit Cloud. Nếu có địa chỉ nội bộ, nó phải trỏ tới RoomService của cùng dự án. Khai báo URL webhook HTTPS riêng của môi trường thử ở `LIVEKIT_EGRESS_WEBHOOK_URL` nếu dùng webhook theo lần ghi. Thông thường webhook dùng cặp khóa chính. Nếu chọn khóa ký riêng, điền cả `LIVEKIT_EGRESS_WEBHOOK_SIGNING_KEY` và `LIVEKIT_EGRESS_WEBHOOK_SIGNING_SECRET` của đúng dự án.

2. Chạy `php scripts/livekit-project.php --check-candidate "<đường dẫn file riêng>"`. Sau khi kết thúc các phiên đang phát, chờ Egress hoàn tất và kiểm tra video cũ phát được, chạy `php scripts/livekit-project.php --switch "<đường dẫn file riêng>"`. Script cập nhật file `.env` ở root repo. Nếu biến LiveKit được cấp bởi môi trường chạy, đổi biến tại nơi quản lý môi trường đó sau khi kiểm tra cùng quy trình. Giữ `LIVE_RECORDING_PLAYBACK_SECRET` ổn định khi đổi dự án và giữ nguyên cấu hình R2.
3. Nạp lại PHP chạy ứng dụng. Trên Docker cục bộ, sau khi Docker Engine sẵn sàng, chạy `docker compose -f docker-compose.local.yml up -d --no-deps --force-recreate php-backend` để nạp lại biến. Trên XAMPP, khởi động lại Apache nếu biến được cấp cho tiến trình. Giữ token, cặp khóa và nội dung file `.env` ngoài Git, tài liệu và ảnh chụp. Với Apache, trỏ DocumentRoot tới `frontend/public`.
4. Nếu dùng webhook theo project, cấu hình lại endpoint `index.php?r=api_live_egress_webhook` bằng khóa ký của dự án mới. Dùng **Send a test event** trong LiveKit Cloud để kiểm tra giao sự kiện và xác thực chữ ký. Một bản ghi thử đã được cho phép mới xác minh được quá trình đối soát `egress_ended` với R2. Trên localhost, đối soát R2 có thể xác nhận hoàn tất khi webhook HTTPS chưa đến được. [LiveKit Webhooks](https://docs.livekit.io/intro/basics/rooms-participants-tracks/webhooks-events/)
5. Mở Studio của một phiên thử. Xác nhận kiểm tra kết nối thành công, kiểm tra video và tiếng từ hai tài khoản khách khác nhau. Thử đổi ghim, bình luận, nhận voucher và thêm giỏ. Mở một replay cũ, tua tới vị trí khác và kiểm tra HTTP 206 cùng `Content-Type: video/mp4` trên yêu cầu Range.

Khi Studio báo 429, mở Usage và Quotas của đúng dự án rồi kiểm tra số phiên hoặc bản ghi đang chạy và thời điểm hạn mức được đặt lại. Nếu nguồn phát chưa kết nối, kiểm tra tình trạng dịch vụ, mạng, DNS/TLS và thử lại. Nếu chỉ Egress bị giới hạn, phát live vẫn có thể tiếp tục. Dùng replay đã xác minh nếu cần trình diễn khi LiveKit Cloud không khả dụng. [RoomService](https://docs.livekit.io/reference/other/roomservice-api/) · [LiveKit Cloud quotas](https://docs.livekit.io/deploy/admin/quotas-and-limits/)

## Ghi hình dự phòng bằng Studio

Trong [Cloudflare Dashboard](https://dash.cloudflare.com/), chọn tài khoản có R2, mở **Storage & databases → R2 Object Storage → Overview → Create bucket**. Đặt tên `skinsyntax-live-recordings`, chọn **Standard**, giữ **Public Development URL** ở trạng thái tắt và để trống **Custom Domains**. Từ **Overview → Account Details → API Tokens → Manage**, tạo khóa R2 với quyền **Object Read & Write** và giới hạn vào bucket mới. Sao chép **Access Key ID** và **Secret Access Key** trực tiếp vào `.env`. Cloudflare chỉ hiển thị Secret Access Key một lần. Lấy Account ID và endpoint S3 trong **Account Details**. [Tạo bucket và lấy khóa S3](https://developers.cloudflare.com/r2/get-started/s3/)

Trong `.env` ở root repo, thêm các giá trị của bucket ghi hình riêng. Với cùng tài khoản Cloudflare, Account ID có thể giống nhóm `R2_*`. Cấp quyền `Object Read & Write` cho khóa ứng dụng trên riêng bucket mới.

```dotenv
LIVE_RECORDING_R2_ACCOUNT_ID=
LIVE_RECORDING_R2_BUCKET=skinsyntax-live-recordings
LIVE_RECORDING_R2_ACCESS_KEY_ID=
LIVE_RECORDING_R2_SECRET_ACCESS_KEY=
# Tùy chọn. Đặt endpoint S3 nếu dùng địa chỉ khác endpoint suy ra từ Account ID.
LIVE_RECORDING_R2_ENDPOINT=
LIVE_RECORDING_R2_REGION=auto
```

Phiên mới dùng bucket riêng cho cả Egress và MediaRecorder khi cấu hình đầy đủ. Bản ghi cũ dùng bucket đã lưu trước đó. Có thể thay khóa của bucket ghi hình mà giữ hostname và tên bucket. Ứng dụng cần được nạp lại để nhận biến mới.

Mặc định dùng `LIVE_RECORDING_MODE=egress` và `LIVE_BROWSER_RECORDING_ENABLED=0`. Bật `LIVE_BROWSER_RECORDING_ENABLED=1` sau khi cài CORS R2. Chế độ `egress` cho phép dự phòng khi Egress xác nhận HTTP 429 `resource_exhausted`. Dùng `LIVE_RECORDING_MODE=browser` để chủ động ghi từ Studio cho các phiên bật ghi hình.

Trong **bucket → Settings → CORS Policy → Add CORS policy → JSON**, thêm hoặc hợp nhất quy tắc dưới đây và bấm **Save**. Địa chỉ phải khớp origin thực tế của Studio, gồm scheme và cổng.

```json
[
  {
    "AllowedOrigins": ["http://localhost:8080"],
    "AllowedMethods": ["PUT"],
    "AllowedHeaders": ["Content-Type", "If-None-Match"],
    "MaxAgeSeconds": 3600
  }
]
```

Dùng Chrome hoặc Edge có hỗ trợ MediaRecorder MP4. Giữ tab Studio mở từ lúc bắt đầu tới khi báo đã lưu. MediaRecorder sử dụng video đang phát và âm thanh thật nếu có, giữ tối đa 256 MiB trong trình duyệt và tải trực tiếp vào bucket riêng tư. Nếu mất mạng lúc tải, giữ tab mở và bấm lưu lại. Việc tải lại hoặc đóng tab trước khi tải xong có thể làm mất bản ghi dự phòng.

Trong Dashboard R2, kiểm tra cả **Public Development URL** và **Custom Domains** của bucket ghi hình. CORS cho phép trình duyệt gửi PUT có chữ ký; trạng thái truy cập công khai được điều khiển riêng. Nếu bucket hiện tại phục vụ video sản phẩm qua `r2.dev`, xác minh luồng video sản phẩm trước khi thay quyền truy cập.

Sau bài thử, kiểm tra metadata và kích thước R2, thử tua video, rồi xác nhận link replay cũ vẫn hoạt động. Yêu cầu Range của replay dự phòng công khai đi trực tiếp tới R2 qua URL có hạn. Với phiên riêng tư, ứng dụng kiểm tra quyền rồi chuyển dữ liệu video theo Range. [R2 CORS](https://developers.cloudflare.com/r2/buckets/cors/) · [R2 presigned URLs](https://developers.cloudflare.com/r2/api/s3/presigned-urls/)

## Khi đưa Livestream lên web

- Trong CORS của bucket mà web sử dụng, cho phép đúng origin của Studio, ví dụ `https://skinsyntaxvn.app`. Nếu dùng cùng bucket cho máy phát triển và web, thêm cả hai origin vào `AllowedOrigins`. Nếu dùng bucket riêng cho web, thêm origin web vào bucket đó. Giữ bucket riêng tư và chạy Studio qua HTTPS để trình duyệt cấp quyền camera và mic.
- Đặt nhóm biến `LIVE_RECORDING_R2_*`, `LIVE_BROWSER_RECORDING_ENABLED` và `LIVE_RECORDING_MODE` trong môi trường chạy PHP trên máy chủ. Sau khi triển khai bản mã hỗ trợ các biến này, nạp lại tiến trình PHP. Giữ nhóm `R2_*` cho sản phẩm và bản ghi cũ, giữ `LIVE_RECORDING_PLAYBACK_SECRET` ổn định và kiểm tra URL webhook HTTPS của đúng môi trường nếu dùng Egress.
- Thử một đoạn ngắn trên web sau khi có phê duyệt. Kiểm tra trạng thái bản ghi, phát lại và tua, rồi thử mở link bản ghi riêng tư từ tài khoản ngoài phiên.

## Kiểm tra Apache và Docker trên máy Windows

- Nếu Studio báo PHP thiếu cURL trong khi `php -m` ở terminal đã có, kiểm tra `PHPINIDir` và `extension_dir` của Apache. Trên XAMPP thử nghiệm, thêm thư mục PHP vào PATH của Apache và nạp `LoadFile "D:/xampp/php/libssh2.dll"` trước `LoadModule php_module` giải quyết lỗi. Dùng đường dẫn và DLL từ đúng bản PHP trên máy, chạy `httpd -t` rồi nạp lại Apache.
- Để áp dụng quyền xem cho video cục bộ cũ, thêm khối sau trong VirtualHost Apache có DocumentRoot là `frontend/public`. API replay vẫn đọc file và thực hiện kiểm tra quyền.

  ```apache
  <LocationMatch "(?i)/uploads/live_recordings(?:/|$)">
      Require all denied
  </LocationMatch>
  ```

- Kiểm tra Docker theo thứ tự `docker version`, `docker compose -f docker-compose.local.yml config --quiet`, `docker compose -f docker-compose.local.yml ps` và HTTP ở cổng 8080. Nếu Engine chưa trả lời và Docker báo `DockerDesktop/Wsl/CommandTimedOut`, cần khôi phục WSL trước. Nếu sau khi Engine chạy lại Nginx trả `502` và `php-backend` đang dừng, chạy `docker compose -f docker-compose.local.yml start php-backend`, kiểm tra Nginx với `docker compose -f docker-compose.local.yml exec -T nginx nginx -t`, rồi nạp lại bằng `docker compose -f docker-compose.local.yml exec -T nginx nginx -s reload`.

## E2E trên Windows với MongoDB cục bộ

Cần MongoDB thật tại 127.0.0.1 cổng 27017, Chrome và thư viện Node `playwright`. Chạy từ root repo. Chọn hậu tố database mới mỗi lần seed. Fixture không xóa dữ liệu lịch sử, tự tạo tài khoản và sản phẩm mẫu trong database riêng.

```powershell
$env:MONGO_DB_NAME = 'skinsyntax_live_test_<suffix>'
$env:E2E_LIVE_ENABLE_CLOUD = '0'
php e2e/live-acceptance-fixture.php
$fixture = (Resolve-Path e2e/live-acceptance-fixture.php).Path
$env:APP_URL = 'http://127.0.0.1:18081'
php -d "auto_prepend_file=$fixture" -S 127.0.0.1:18081 -t frontend/public
```

Trong terminal thứ hai:

```powershell
$env:E2E_LIVE_FIXTURE = '1'
$env:E2E_BASE_URL = 'http://127.0.0.1:18081'
$env:E2E_LIVE_ENABLE_CLOUD = '0'
node e2e/live-acceptance.e2e.cjs
```

Chế độ `0` thử tài khoản, phân công và preview. Để thử kết nối cloud thật, đặt `E2E_LIVE_ENABLE_CLOUD=1` ở cả hai terminal và dùng cấu hình LiveKit/R2 dành cho thử nghiệm. Fixture chỉ đọc các biến LiveKit/R2 cần thiết. Bài chạy ghi MP4 vào bucket đó và giữ artifact cho đối chiếu.

Đặt thêm `E2E_LIVE_RECORDING=0` trong terminal chạy Playwright để thử media và mua hàng khi Egress đang không khả dụng. Nếu LiveKit báo HTTP 429 `resource_exhausted`, kiểm tra mục usage, quota và số recording đang chạy trong đúng project trước khi thử ghi lại.

Để chạy một phiên ghi dự phòng ngắn, đặt `E2E_LIVE_RECORDING=browser` ở cả terminal chạy máy chủ fixture lẫn terminal Playwright. Thêm tạm `http://127.0.0.1:18081` vào CORS nếu chạy máy chủ fixture theo lệnh trên. Bài thử ghi khoảng 6 giây, xác nhận một lượt PUT trực tiếp tới R2, từ chối truy cập unsigned ở S3, kiểm tra Range trả HTTP 206 và tua tới giữa video trong Chrome. Kiểm tra trạng thái truy cập công khai của bucket trước bài chạy. Sau khi thử, có thể bỏ origin riêng của fixture khỏi CORS.

Để thêm bài SYNA trả lời danh mục, cung cấp Redis hoặc Valkey thử nghiệm qua `REDIS_URL` cho tiến trình PHP và đặt `E2E_LIVE_TEST_SYNA_CATALOG=1` ở terminal Playwright. Bài mặc định kiểm tra lời chào `@syna`, tin nhắn thường và cách ly lịch sử chat giữa các phiên.

## Bài thử webcam thật

Admin tạo phiên và chọn người phụ trách. Nhân viên mở Studio bằng tài khoản riêng, cấp quyền camera và microphone, rồi bắt đầu phát. Hai khách đăng nhập riêng và mở trang Live. Xác nhận họ cùng xem một phiên và nghe được nguồn microphone. Gửi bình luận, đổi sản phẩm ghim, tải lại một trang khách, rồi kết thúc phiên. Đợi trạng thái bản ghi và thử tua lại video.
