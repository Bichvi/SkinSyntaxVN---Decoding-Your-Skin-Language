# SkinSyntaxVN production — Xác thực và hiệu năng

Ngày 27/11/2026, giờ Việt Nam. Các gói được phát hành riêng lên VPS hiện tại. Reload riêng PHP-FPM và Nginx cho nhóm cấu hình tương ứng. Các phép thử dùng dữ liệu demo hoặc trang công khai.

## Bản phát hành OAuth không cần mật khẩu SkinSyntax

- Email mới đủ điều kiện tạo một Customer và liên kết theo provider + subject trước khi lập phiên. Lượt lặp chỉ hoàn tất bản ghi của cùng danh tính đã khởi tạo. Email trùng hồ sơ chưa có tài khoản đăng nhập được hướng dẫn xác minh qua hỗ trợ. Staff/Admin giữ luồng riêng.
- Customer đã tồn tại có thể yêu cầu mã một lần gửi vào hộp thư của tài khoản đó. Mã được băm và gắn với phiên, tài khoản và OAuth đã xác minh. Mã có hiệu lực tối đa 5 phút, khóa sau 5 lần sai và có giới hạn gửi qua Redis. Mật khẩu hiện có và dữ liệu gốc được giữ.
- Local đã chạy 37 kiểm tra OAuth, 33 ca HTTP/MongoDB và Playwright trên cửa sổ mobile. Fixture POST thực kiểm mã sai và mã đúng. Đăng nhập bằng mã đúng trả HTTP 302, sau đó hồ sơ gốc trả HTTP 200.
- Production đã phát hành năm file PHP, reload cùng container PHP-FPM và kiểm checksum các bản vá đang chạy. VPS còn 6,0 GiB. Backup, checksum và `rollback.sh` ở `~/.skinsyntax-oauth-passwordless-20261127.4n78nyNx/`. Google/Facebook khởi tạo trả 302 đến đúng nhà cung cấp. Callback thiếu state, POST thiếu phiên và hồ sơ guest đều bị chuyển hướng.
- Chrome xác nhận Facebook tới bước mã email, sau đó đăng xuất và đăng nhập lại bằng Facebook. Trang chủ báo đăng nhập thành công, hồ sơ cùng email đã xác minh trả HTTP 200 trong 5.414 ms ở một mẫu. MongoDB thấy liên kết cho Customer cũ. Redis ghi nhận hai key giới hạn gửi mã. Ca Facebook mới hoàn toàn còn chờ.
- MongoDB ghi nhận một Customer mới có liên kết Google từ bản phát hành này. Tab Chrome thử Google đang chờ người dùng chọn tài khoản để xác minh phiên và hồ sơ. Google vẫn ở External/Testing.

## Google OAuth

- **Local PASS kiểm tra bảo mật.** Yêu cầu ủy quyền dùng state một lần có hạn 10 phút, PKCE S256 và nonce. Callback kiểm chữ ký RS256 bằng khóa công khai của Google, issuer, audience, thời hạn, nonce, email đã xác minh và subject. ID token và access token chỉ dùng trong request. [Google OpenID Connect](https://developers.google.com/identity/openid-connect/openid-connect)
- **Production PASS chuyển hướng và callback thật.** Đã thêm callback production vào `skinsyntax_google`, giữ callback localhost, và nạp Client ID/Secret bằng overlay PHP riêng. Google quay về đúng form liên kết Customer, HTTP 200, có token xác nhận và điền sẵn email đã xác minh. Hồ sơ từng trả HTTP 200 sau khi đăng nhập bằng mật khẩu của một tài khoản SkinSyntax khác. Nghiệm thu đăng nhập lại bằng Google **BLOCKED** ở bước nhập mật khẩu cho tài khoản có email đã điền sẵn.
- Redirect chuẩn `https://skinsyntaxvn.app/index.php?r=auth_social_callback&provider=google`.

## Facebook OAuth

- **Local PASS kiểm tra cấu trúc phản hồi.** Dùng Graph API v25.0, xác minh access token với `debug_token`, kiểm App ID, thời hạn và kiểu token, rồi đối chiếu user ID với profile của Meta. Mỗi request profile có appsecret proof. [Meta Token Debugging](https://developers.facebook.com/docs/graph-api/reference/debug_token) · [Lịch phiên bản Graph API](https://developers.facebook.com/docs/graph-api/changelog/versions/)
- **Production PASS chuyển hướng và callback thật.** Đã vào app `skinsyntax`, thêm callback chuẩn và xác nhận bằng công cụ kiểm tra URI của Meta. Client OAuth và Web OAuth đang bật. VPS đã nạp App ID/Secret bằng overlay PHP riêng. Sau khi người dùng đồng ý trên Facebook, Chrome quay về SkinSyntax và hiện form xác nhận liên kết có token cùng email đã điền sẵn. Một lần gửi mật khẩu nhận thông báo email hoặc mật khẩu sai và phiên vẫn là khách. Việc ghi liên kết và đăng nhập lại còn **BLOCKED** ở bước nhập đúng mật khẩu SkinSyntax.
- Redirect chuẩn `https://skinsyntaxvn.app/index.php?r=auth_social_callback&provider=facebook`.

Trước bản phát hành ở trên, hai nhà cung cấp cùng lưu liên kết theo provider + subject và ID của tài khoản Customer. Lần liên kết đầu dùng mật khẩu. Các ca dùng form mật khẩu bên dưới là bằng chứng của bản phát hành trước.

Đã triển khai xác nhận liên kết bằng token dùng một lần gắn với phiên OAuth. Form chỉ điền email đã xác minh và gửi `no-store` ở bước liên kết. 33 kiểm tra local qua `SocialOAuthTest.php` đã chạy thành công, gồm chặn form khác origin, email khác và thiếu token. PHP lint và checksum production đạt. Mỗi nhà cung cấp có ba mẫu khởi tạo HTTPS sau phát hành, đều HTTP 302, `no-store` và đúng callback. Google đo 330–1.138 ms, Facebook đo 321–1.007 ms từ máy Windows. Đây là thời gian nhận header khởi tạo, gồm độ trễ mạng đến VPS.

Hai tài khoản thử trên Chrome trả về hai email đã xác minh khác nhau. Ca cùng một định danh cần bộ tài khoản thử có chung email trên hai nhà cung cấp. Preflight sau phát hành ghi Redis `PONG`, RAG có 2.853 tài liệu, catalog Mobile API đọc được Atlas, SMTP demo tắt và Agent V2 vẫn bật cùng khóa mua.

## Gmail OTP, mật khẩu và phiên

| Ca | Kết quả |
| --- | --- |
| OTP hết hạn, sai, trạng thái đã dùng, sai lần thứ năm | 4 fixture gọi logic đăng ký local. Mã hết hạn hoặc bị khóa bị xóa khỏi phiên. Mã sai tăng bộ đếm. Phiên đã tiêu thụ mã yêu cầu lấy mã mới. |
| Throttle | 24 ca local gồm email, IP hoặc phiên, cửa sổ 600 giây cho OTP và 900 giây cho login/reset. Runtime đo 2 key throttle với TTL còn 868 giây sau đăng nhập demo. |
| Reset | Gói production đã đổi sang tiêu thụ token nguyên tử. Fixture kiểm mã lạ, hết hạn và lần dùng thứ hai. Nhận email reset và đổi mật khẩu thật vẫn chờ Customer demo. |
| Staff và Admin | Playwright qua hai hồ sơ Chrome riêng. POST login trả 302 và mất 871/885 ms. Đã kiểm giữ phiên, dashboard theo quyền, Staff bị chặn trang Admin và cả hai mất quyền sau logout. |
| Customer, Gmail và cùng một định danh | **BLOCKED** nhận OTP Gmail, đăng ký mới, reset thật, và đăng nhập cùng Customer qua Google/Facebook. Cần inbox và credential của nhà cung cấp. |

## Redis production

| Nhóm | Kết quả quan sát và hiện trạng |
| --- | --- |
| PHP session, OTP, giỏ | Phiên PHP lưu file trong volume. Hash OTP và bộ đếm nhập sai nằm trong phiên đó. Redis có bộ đếm throttle với định danh băm. Giỏ xác thực dùng luồng đồng bộ MongoDB/PHP hiện có. Không thêm dữ liệu tài khoản vào cache public. |
| Home, catalog, menu, sản phẩm | Redis có key hiện hành. TTL còn lại ở snapshot là 4–2.969 giây cho Home, 230–275 giây cho catalog, 1.585 giây cho menu và 982–2.781 giây cho dữ liệu phụ của chi tiết. Danh mục/thương hiệu đi qua menu, payload Home hoặc cache file tra cứu tên tùy đường gọi. Dữ liệu giá/tồn kho của chi tiết và giao dịch vẫn xác minh trực tiếp. |
| Search và semantic | Search Worker đang chạy. Hai lần gọi nội bộ trả 200, ba nhóm kết quả và `degraded=false`, lần đầu 196 ms, lần sau 2 ms. Key Redis `search:rec` tăng 0 → 1. TTL cấu hình mặc định 300 giây. Chưa đo tỉ lệ hit riêng dài hạn. |
| Recommendation và Chatbot | App Recommendation riêng có cache tiến trình và đường Redis tùy cấu hình, TTL mặc định 120 giây. Route `/api/recommend` của Flask production đi thẳng vào structured engine. Hai lượt cùng fixture trả 200, khoảng 11,12 và 10,95 giây và không tạo key `recommendation:v1`. Cache file ở PHP và Redis response cache ở Flask dùng version mới và TTL tối đa 900 giây, chỉ cho câu hỏi thành phần công khai ngoài tài khoản/giỏ/lịch sử/SKU và không có kết quả động. Cache trạng thái phiên RAG giữ cơ chế riêng. Agent SSE giữ luồng riêng. |
| Dashboard và jobs | Chưa xác nhận Redis cache riêng cho dashboard Staff/Admin. Có Redis Streams/Search Worker. Bộ đếm toàn instance từ baseline có 72.644 `XREADGROUP` và 7 `XADD`, gồm cả polling nền. |

Redis toàn instance đi từ khoảng 96,39% hit, 5,22 MB RAM sang 96,32%, 3,50 MB trong hai snapshot. Đây là số tích lũy của mọi dịch vụ và thời hạn trôi theo thời gian. Peak 10,79 MB, 0 eviction, `maxmemory=0/noeviction`, round trip Redis container bình quân 0,14 ms trong mẫu ngắn. Chưa có tỉ lệ phần trăm HTTP dùng Redis cho toàn site.

Catalog cache-aside giữ TTL 300 giây và cơ chế invalidation `catalog:*` trên đường cập nhật. Cache miss lấy lease trong chính Redis key tối đa 15 giây để giảm truy vấn trùng. Request chờ tối đa khoảng 150 ms rồi đọc MongoDB khi cần. Loader chỉ được ghi nếu lease vẫn còn thuộc nó. Bốn ca fixture bổ sung kiểm TTL, bỏ truy vấn khi hit, không khôi phục dữ liệu đã invalidate và không ghi đè kết quả của worker khác.

Probe production `tatca&page=3` trả 200 cả bốn lượt. Cold 1.317 ms, warm 32/34/32 ms. Số key catalog tăng 2 → 3, cửa sổ đo có thêm 9 GET, 1 SET và 1 EVAL. Đây là bằng chứng Redis thật cho nhóm catalog. Chưa ghi sản phẩm production để thử invalidation giá hoặc tồn kho vì chưa có SKU demo cô lập.

## Benchmark trước và sau

Một lượt Playwright Chrome mỗi phiên bản với Service Worker tắt trong profile thử nghiệm, chỉ cho gọi tài nguyên cùng origin, chặn cache HTTP qua routing. Mỗi dòng là một lần điều hướng. Đơn vị thời gian là ms. Hai dòng Admin/Staff đo redirect của khách, còn đăng nhập thật đo riêng phía trên.

| Trang | HTTP cuối | TTFB | DOMContentLoaded | Load | LCP | CLS |
| --- | --- | --- | --- | --- | --- | --- |
| Trang chủ | 200 | 2.322 → 1.691 | 6.341 → 4.409 | 9.200 → 5.546 | 5.016 → 3.164 | 0,0011 → 0,0011 |
| Đăng nhập | 200 | 1.507 → 2.339 | 4.603 → 3.921 | 5.940 → 4.276 | 3.280 → chưa thu được | 0,0011 → 0,0010 |
| Đăng ký | 200 | 1.500 → 1.225 | 5.340 → 3.036 | 8.526 → 3.747 | 3.224 → 2.008 | 0,0011 → 0,0011 |
| Danh mục | 200 | 1.501 → 353 | 4.171 → 1.178 | 4.543 → 1.468 | 4.520 → 1.220 | 0,0010 → 0,0010 |
| SKU 3879 | 200 | 1.774 → 1.567 | 4.728 → 2.705 | 4.796 → 2.760 | 4.148 → 2.152 | 0,0010 → 0,0010 |
| Search niacinamide | 200 | 2.214 → 1.083 | 5.032 → 2.166 | 5.109 → 2.209 | 5.080 → 2.184 | 0,0010 → 0,0010 |
| Giỏ khách | 200 | 1.732 → 1.088 | 4.257 → 2.153 | 5.414 → 2.177 | 4.024 → 1.548 | 0,0009 → 0,0009 |
| Admin guest | 302 → 200 login | 4.802 → 2.134 | 8.554 → 2.964 | 11.400 → 3.773 | 7.728 → 2.556 | 0,0011 → 0,0010 |
| Staff guest | 302 → 200 login | 4.286 → 2.560 | 8.150 → 4.005 | 9.548 → 4.657 | 7.568 → 3.324 | 0,0011 → 0,0010 |

Logo WebP 156 × 156 dùng chung giảm từ 1.548.517 xuống 32.406 byte, phục vụ HTTPS có checksum đúng. Logo gốc vẫn phục vụ các điểm dùng riêng. Tài nguyên cùng origin của trang đăng nhập giảm từ 3.246.792 xuống 1.770.125 byte trong hai mẫu, SKU giảm từ 2.288.162 xuống 772.051 byte. Số script giữ nguyên, và probe không thấy URL tài nguyên trùng trong hai lượt strict. Chưa đo INP.

Sau hai lượt benchmark trong bảng, gói ảnh chào mừng chuyển sáu banner từ 1,73–1,93 MB sang 134–176 KB mỗi ảnh. HTTPS trả đúng byte của cả sáu biến thể. Playwright local xác nhận thử WebP trước, dùng lại PNG gốc khi WebP lỗi và vẫn đóng được popup. Các số trong bảng chưa tính gói banner này.

Lượt Playwright sau cả gói banner đo Load lần lượt 7.162 ms ở Home, 5.418 ms ở login, 6.440 ms ở đăng ký, 4.553 ms ở danh mục, 6.165 ms ở SKU, 3.509 ms ở Search và 2.920 ms ở giỏ. So với baseline, phiếu đo cuối có SKU chậm hơn và danh mục gần như ngang. TTFB login cuối 1.627 ms, DOMContentLoaded 3.425 ms, LCP 2.496 ms. Transfer của Home cuối 1.928.409 byte so với 5.184.721 byte ban đầu. Transfer thấp hơn ổn định hơn biến động thời gian của từng lần đo.

Median TTFB từ VPS qua ba HTTP GET mỗi URL, trước → sau, đơn vị ms. Home 1.614 → 709, login 875 → 854, đăng ký 934 → 666, danh mục 34 → 36, SKU 1.271 → 1.197, search 410 → 600, giỏ 27 → 28. Mẫu nhỏ có chênh lệch warm/cold và tải nền. Chưa có kết luận TTFB đăng nhập hoặc Search cải thiện ổn định. Playwright thấy form đăng nhập và đăng ký render trong cả hai lượt. Hỏi đáp SKU giảm được lệnh đếm riêng khi chưa đủ 20 mục.

FPM dùng ondemand, tối đa 5 children và timeout idle 15 giây. Runtime chưa bật slowlog. MongoDB explain mẫu tìm email quét 177 Customer, 11 Staff và 184 hồ sơ, mỗi lần báo 0 ms thực thi phía Atlas. Mẫu đầu mất 636 ms cả round trip và các lượt sau 93–98 ms. Hỏi đáp dùng index trong mẫu và round trip 94 ms. Đo chưa chứng minh index email là nút thắt hiện tại. Chưa có Atlas slow-query log, p95 sản xuất hoặc đối chiếu số liệu dashboard.

Các mẫu API lấy từ VPS ngay trước và sau bản vá riêng tư. Legacy greeting HTTP 200, 140 → 65 ms, có nội dung. Agent guest HTTP 200, TTFB 29 → 30 ms và toàn stream 4.489 → 5.284 ms, cả hai có `meta,ui,token,done`. OTP body rỗng trả 422, 8 → 8 ms và không gửi mail. Đây là một ca mẫu mỗi lượt. Độ trễ thực tế của OTP Gmail, token exchange OAuth và các lượt hội thoại cá nhân còn mở.

Sau khi Flask khởi động lại, câu hỏi danh mục qua chatbot legacy trả HTTP 200 trong 1.742 ms, có câu trả lời và `fallback=false`. Ca Agent guest kế tiếp trả HTTP 200, TTFB 13 ms và kết thúc sau 3.299 ms bằng `meta,ui,error`. Phiếu đo cuối ghi **FAIL** cho lượt Agent này. Không suy ra nguyên nhân provider từ HTTP 200.

## Triển khai, bằng chứng và blocker

- Backup/checksum/rollback theo gói trong `~/.skinsyntax-perf-auth-20261127.3dRCF9pc/`, gồm `auth/`, `performance/`, `chat-privacy/`, `nginx-privacy/`, `welcome-webp/` và `ai-cache-privacy/`. VPS còn khoảng 6,0 GiB đĩa. Sau khi AI khởi động lại, còn 2,7 GiB RAM khả dụng. Các gói giữ nguyên ID container. Git VPS giữ `490e7c7`, local `12bb75b`.
- Gói Flask chỉ thay `chatbot_service/response_cache.py`. Fixture kiểm từ chối nội dung có định danh/phiên, sản phẩm động, fallback và giá trị từ namespace cũ. Lần phát hành đầu đã rollback. Lần chạy lại báo sẵn sàng sau 30 giây, Docker healthy và không OOM. Kiểm trong container xác nhận policy 900 giây và RAG 2.853 tài liệu. Checksum file pipeline, Recommendation và các overlay cũ tiếp tục khớp.
- Callback OAuth và reset trả `Cache-Control: no-store` cùng một `Referrer-Policy: no-referrer`. Hai dòng access log dùng marker thử xác nhận query và referrer nhạy cảm được lược bỏ. Nginx đã qua kiểm tra cú pháp trước và sau khi kích hoạt.
- Log trong `.runtime/` gồm `perf-auth-before-strict.log`, `perf-auth-after-strict.log`, `perf-auth-final-strict.log`, `perf-auth-http-before.txt`, `perf-auth-http-after.txt`, `perf-auth-role-after.log`, `perf-auth-redis-catalog-lease.log`, `perf-auth-ai-cache.log`, `perf-auth-mongo-query.log`, `perf-auth-nginx-privacy.log`, `perf-auth-welcome-production.log` và các log fixture. Hai ảnh xác minh form [desktop](../output/playwright/production-web/perf-auth-login-1440.png) và [mobile](../output/playwright/production-web/perf-auth-login-390.png) dùng trường trống. Playwright xác nhận HTTP 200, banner WebP giải mã được và không tràn ngang ở hai viewport.
- GitNexus không phân giải các phương thức PHP và callback JS chính đang sửa. Đã đối chiếu caller từ ba router, form HTML, model và code invalidation. Đường Nginx được kiểm trực tiếp bằng `nginx -t`.
- Google đang ở External/Testing trong dự án dùng chung. Meta chưa nghiệm thu phạm vi tài khoản ngoài tester. Ba bản backup có checksum và script rollback trên VPS dưới `~/.skinsyntax-oauth-console-20261127.n0omSlNa/` trong `google-release.JtoijhIc/`, `facebook-release.WYl4Ccec/` và `link-release.1vBdzum5/`. Bước còn lại và luồng inbox được ghi trong [THESIS_DEMO_READINESS.md](THESIS_DEMO_READINESS.md#checklist-thao-tác-cần-người-quản-trị).
