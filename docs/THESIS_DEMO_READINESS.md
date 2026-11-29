# Kiểm tra trước buổi bảo vệ SkinSyntaxVN

**Trạng thái ngày 27/11 sau gói ảnh SYNA.** Đã xác minh mở widget trên hai viewport và SKU 3879 qua Mobile API. Chủ dự án xác nhận đăng nhập Google/Facebook thành công. Chuẩn bị riêng tài khoản Customer và inbox demo cho các ca ghi. Phòng LiveKit production còn dùng host mẫu. PHP thiếu cấu hình ghi R2 riêng. Đường ghi MP4 và tua đã chạy ở local. AI Idol chưa chạy campaign đầu-cuối trên VPS. Trang chủ lần đầu vẫn vượt mục tiêu LCP 2,5 giây ở cả hai kích thước đã đo.

## Chốt môi trường trước buổi demo

- Dùng `https://skinsyntaxvn.app` trên Chrome, thử desktop và một viewport điện thoại. Dùng profile trình duyệt riêng cho Customer, Staff và Admin. Tắt ghi màn hình khi nhập mật khẩu hoặc OTP.
- Xác nhận hộp thư demo có thể nhận mã. Đăng xuất mỗi vai trò sau khi kiểm tra. Chỉ dùng tài khoản và sản phẩm được duyệt, không mở hồ sơ khách thật.
- Kiểm tra DNS và HTTPS từ cùng mạng dùng ở buổi demo. Sau đó SSH bằng IP/khóa đã cấu hình. Kiểm tra rule nguồn SSH nếu IP đầu ra thay đổi.

```powershell
Resolve-DnsName skinsyntaxvn.app -Type A
curl.exe -fsS -o NUL -w 'HTTP %{http_code} TTFB %{time_starttransfer}s' https://skinsyntaxvn.app/
```

## SSH và sức khỏe trên VPS

Chạy kiểm tra tự động từ máy đang quản trị VPS bằng `ssh ubuntu@3.25.6.79 'bash -s' < scripts/thesis-demo-preflight.sh` trong Git Bash với khóa SSH đã cấu hình. Script chỉ đọc trạng thái và truy cập các route mẫu. Các bước kiểm thử nghiệp vụ ở bảng bên dưới vẫn bắt buộc.

```bash
cd /home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language
git log -1 --oneline
df -h /
free -h
uptime
docker ps --format '{{.Names}} {{.Status}}'
docker stats --no-stream --format '{{.Name}} {{.MemUsage}} {{.CPUPerc}}'
docker exec skinsyntax-redis redis-cli ping
docker exec skinsyntax-ai python -c 'import json,urllib.request; h=json.load(urllib.request.urlopen("http://127.0.0.1:5001/api/health",timeout=10)); assert h.get("ok") and h["documents"]>0; print("RAG",h["documents"])'
docker exec skinsyntax-voice curl -fsS -o /dev/null http://127.0.0.1:5002/api/health
```

- Caddy, Nginx, PHP, Redis và các kho dữ liệu cần thiết, Flask AI và Search Worker là nhóm chạy liên tục. Voice đang chạy với giới hạn tài nguyên riêng. Không bật Catalog Worker tùy tiện vì các job có thể ghi lại chỉ mục và đồng bộ catalog.
- Xác minh Atlas gián tiếp bằng một sản phẩm public có dữ liệu thật và kết quả đơn hàng của đúng tài khoản demo. Xác minh Chroma bằng số tài liệu và kết quả semantic; xác minh Neo4j bằng query nghiệp vụ và cờ degraded thực tế. Health đơn thuần không đủ.
- Nếu phiên bản dùng Redis overlay, giữ nguyên cấu hình đã ghi ở `MASTER_EXECUTION_STATE.md` khi recreate PHP. Trước khi deploy đối chiếu checksum RAG/Recommendation/Auth và xác định rollback của riêng service.
- VPS có 2 vCPU. Preflight sau phát hành ngày 27/11 đo 2,2 GiB RAM khả dụng và 6,0 GiB đĩa trống. Build cache có khoảng 429 MB reclaimable. Giữ nguyên các image/volume đang dùng và triển khai từng thành phần.

## Làm nóng và tiêu chí sẵn sàng

| Luồng | Thao tác thử trước buổi demo | Điều kiện để báo sẵn sàng |
| --- | --- | --- |
| Trang và cache | Mở trang chủ, danh mục, một SKU và Semantic Search. Mở lại mỗi trang sau một lượt online. | Có dữ liệu đúng SKU. Đánh dấu riêng lần mở có cache, lần cập nhật và trạng thái offline. |
| Auth và OTP | Đăng ký hoặc quên mật khẩu bằng email demo đã duyệt. Google/Facebook dùng tài khoản test đã cài trong dashboard. | Mail đến inbox và OTP được chấp nhận. OAuth quay lại đúng domain và đăng nhập đúng định danh. |
| RAG và Recommendation | Gửi một câu hỏi da dầu và một yêu cầu gợi ý theo hồ sơ. | Câu trả lời có nội dung, sản phẩm còn hiển thị và khớp nhãn. Kiểm provider thực sự sinh kết quả. |
| Agent SSE | Gửi một câu hỏi buộc tra cứu catalog/đồ thị, sau đó hỏi tiếp. | Có tool result thật, token và đúng một sự kiện cuối `done`. Production đang bật tư vấn, khóa mua qua Agent. |
| Voice | Thử phát một câu tiếng Việt và một lượt streaming. | Nghe được câu đầy đủ; health 200 riêng lẻ không đủ. |
| Livestream | Host mở Studio, vào phòng bằng Customer desktop và mobile, thử tương tác thật. | Hai máy nhận luồng; kiểm tra quyền, chat và mã sản phẩm demo. Khởi động trước thay vì đợi trong buổi bảo vệ. |
| AI Idol | Chuẩn bị campaign demo và kiểm tra API, worker queue, bước render và publish được duyệt. | Có video phát được và dấu vết job. Nếu dùng on-demand, phải đo thời gian sẵn sàng sau khởi động thật. |
| Commerce và khảo sát | Dùng giỏ, voucher demo, nhà cung cấp thanh toán sandbox và câu trả lời khảo sát demo. | Không chạm đơn hoặc tiền thật. Kiểm mã đơn, trạng thái và CSV đúng tài khoản. |

AI Idol, avatar và LiveKit chỉ chuyển sang nhóm on-demand sau khi có lần khởi động được đo, đủ tài nguyên và có cách hoàn thành luồng đầu-cuối. Tham chiếu `PRODUCTION_FEATURE_MATRIX.md` và `production-final-acceptance.md` để biết mục còn thiếu.

### Điều kiện mở nhóm AI Idol

Image local của AI Idol và Agent báo 3,89 GB và 1,45 GB. Không dùng tổng này làm dự toán chính xác cho VPS vì các layer có thể dùng chung. VPS còn 7,6 GiB trước đợt phát hành, nên cần đo kích thước nén và phần layer mới, cộng thêm chỗ cài trình duyệt, FFmpeg và file render tạm. Giữ ít nhất một bộ image rollback. Build cache báo khoảng 429 MB có thể thu hồi, chưa đủ để giải quyết chỗ trống bằng cách dọn cache đơn thuần.

Renderer SYNA dùng Node, Chromium và FFmpeg. Bản Linux cô lập trên VPS sẵn sàng sau 678 ms và render clip 8 giây trong 96,3 giây trên 1 CPU. RAM đỉnh khoảng 537 MiB, image inspect 439.549.058 byte và đĩa VPS còn 6,0 GiB sau build. Cùng thời lượng, đường VPS → SSH loopback → renderer Windows tạo MP4 trong 20,6 giây. Tunnel chỉ mở khi đo. SadTalker có runtime NVIDIA/CUDA riêng.

Trước khi bật API và Agent, đo thêm phần layer chung và dung lượng giải nén. Dùng media worker concurrency 1 khi đã nối được renderer và chuẩn bị campaign demo. Thử queue, publish và phát trên web trước khi thêm worker khác hoặc đặt lịch prewarm.

## Checklist thao tác cần người quản trị

1. Dùng một inbox demo nhận mail, rồi nhập OTP trên Chrome để chạy đăng ký và reset. Staff/Admin đã qua Playwright. Mật khẩu demo được mã hóa cục bộ bằng Windows DPAPI.
2. Callback và credential của Google/Facebook đã cấu hình trên production. Trong Chrome, chọn tài khoản Google được phép thử trên dự án External/Testing và hoàn thành prompt Facebook bằng tài khoản có quyền trên app khi cần. Thử một email mới để xác nhận vào thẳng. Với tài khoản cũ, bấm gửi mã và nhập trực tiếp trong tab Chrome. Sau đó đăng xuất và đăng nhập lại để kiểm tra liên kết đã lưu. Kiểm tra quyền của tài khoản thử tại [Google Cloud OAuth Audience](https://console.cloud.google.com/auth/audience) và [Meta for Developers](https://developers.facebook.com/apps/).
3. Từ [LiveKit Cloud](https://cloud.livekit.io/), đặt bộ URL/API key/API secret đúng dự án trên VPS hoặc xác nhận rõ quyền chuyển bộ credential đã hoạt động từ local. Duyệt tự động đã chặn lần chuyển trước. Chuẩn bị thêm một thiết bị cho ca phát/nhận thật.
4. Cấp cấu hình merchant VNPAY sandbox và xác nhận dữ liệu đơn, voucher, tồn kho và báo cáo demo cô lập. Thử QR/COD trên dữ liệu fixture nếu không có sandbox tương ứng.
5. Nếu cần Agent tiếp tục hoạt động khi Groq giới hạn, xác nhận provider dự phòng miễn phí đã có. Thiết lập credential trực tiếp trong môi trường bảo mật.
