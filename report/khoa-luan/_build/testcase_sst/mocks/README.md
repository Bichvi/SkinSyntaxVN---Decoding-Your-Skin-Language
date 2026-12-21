# Dịch vụ ngoài giả lập cục bộ (chạy lại testcase)

Tất cả chạy trong mạng docker `sstest-net`; mã nguồn dự án không bị sửa. Khởi động: `docker compose -p sstest -f docker-compose.yml -f docker-compose.retest.yml up -d sst-mongo sst-redis sst-php sst-nginx sst-idol sst-mock sst-llm sst-livekit`.

## sst-mock (mock_services.py), HTTPS 443 + quản trị HTTP 9000
Alias mạng: verify.twilio.com, accounts.google.com, oauth2.googleapis.com, www.googleapis.com. Chứng chỉ do CA riêng (certs/ca.crt) cấp; sst-php tin CA này nhờ bundle `certs/bundle.crt` (ca-certificates của image + CA riêng) và `mocks/zz-sst-ca.ini` (curl.cainfo, openssl.cafile).
- Twilio Verify: POST /v2/Services/{SID}/Verifications trả 201 {"status":"pending"} và sinh mã 6 số theo số điện thoại; POST .../VerificationCheck: đúng mã 200 approved; sai mã 200 pending; sai quá 5 lần 429 {"code":60202,"message":"Max check attempts reached"}; hết hạn hoặc chưa có yêu cầu 404 {"code":20404}; chế độ ngừng hoạt động: Verifications trả 503. Quản trị: /sms/last?to=, /sms/expire?to=, /sms/mode?value=down|normal, /sms/log, /reset.
- Google OAuth: /o/oauth2/v2/auth chuyển 302 về redirect_uri kèm code và state (kiểm tra client_id); /token kiểm tra client_secret, redirect_uri và PKCE (code_verifier), trả access_token và id_token RS256 (khóa certs/jwt.key, iss accounts.google.com, aud=client id, nonce nhận từ yêu cầu ủy quyền, email_verified); /oauth2/v1/certs trả chứng chỉ X.509 theo kid. Email của tài khoản Google chọn qua /google/email?value=.
Trình duyệt: `--host-resolver-rules=MAP accounts.google.com 127.0.0.1:8443`, `ignoreHTTPSErrors`.
Biến môi trường sst-php (docker-compose.retest.yml): TWILIO_VERIFY_* giá trị giả đúng định dạng; GOOGLE_OAUTH_* giả, redirect về http://localhost:8090/index.php?r=auth_social_callback&provider=google; các biến Facebook, R2 và webhook LiveKit để trống.

## sst-llm (mock_llm.py), HTTP 8000 + quản trị 9001
Tương thích Groq: POST /openai/v1/chat/completions; sst-idol trỏ tới đây bằng GROQ_BASE_URL (SDK groq), khóa giả. Chế độ đổi qua /mode?value=: ratelimit (429 kiểu Groq: code rate_limit_exceeded, "tokens per day", "try again in 7m5.08s", header retry-after 425), wrong (kiểm duyệt phát hiện thông tin sai; bước tự sửa luôn trả lại kịch bản sai), normal. /log trả nhật ký lời gọi theo loại audit/repair.

## sst-livekit
Image livekit/livekit-server (server thật). Không dùng --dev vì LiveKitConfig::valid() của hệ thống từ chối khóa devkey/secret; dùng khóa tự đặt qua LIVEKIT_KEYS và mocks/livekit.yaml (node-ip 127.0.0.1, cổng 7880/7881 tcp, 7882 udp). Trình duyệt: `--host-resolver-rules=MAP sst-livekit 127.0.0.1`, camera/micro giả của Chrome (`--use-fake-device-for-media-stream --use-fake-ui-for-media-stream`).

## Khác
- TC-UC09-05: docker-compose.uc09.yml che backend/app/content/support.json (trong container) bằng mocks/support_broken.json; đã khôi phục sau khi chạy.
- TC-UC08-03: tệp mp4 6 giây do ffmpeg (image skinsyntax-ai-idol:local) tạo trong volume sstest_uploads tại live_recordings/rt_replay_971003.mp4.
- Dữ liệu: replica set rs0, nạp từ volume sst-dump (base.gz) bằng mongorestore; tài khoản nhóm rt do seed_rt.js tạo.
