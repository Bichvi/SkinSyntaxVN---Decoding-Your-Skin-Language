# Đồng bộ source localhost và release — 04/12/2026

## Nguồn và phạm vi

Source làm việc chính là `SkinSyntaxVN---Decoding-Your-Skin-Language-1`, nhánh
`dev`, bắt đầu ở `4441938`. `origin/main` ban đầu là `bb552f8`. Hai nhánh có
cùng cây source ở thời điểm đối chiếu nhưng lịch sử khác do squash merge.

Các thư mục `SkinSyntaxVN-autodeploy-20261204`, `SkinSyntaxVN-cart-main-20261204`,
`SkinSyntaxVN-cicd-20261202` và `SkinSyntaxVN-live-cover-release-20261204` là
linked Git worktree: dùng chung lịch sử Git, có thư mục làm việc/index/branch
riêng. Thay file ở một worktree không tự cập nhật worktree khác hoặc server.
Không xóa worktree, thư mục nghiên cứu hoặc thay đổi chưa liên quan.

Tích hợp trong worktree `live-cover-release` còn sạch, đổi sang nhánh
`release/sync-local-dev-main-20261204`, giữ nguyên tên thư mục để tránh thêm bản
checkout. Có recovery branch cho dev/main và bundle, bản sao file/hash riêng
ngoài repository trước tích hợp. Không force-push/reset/clean/stash.

## Quyết định tích hợp

| Nguồn | Quyết định |
| --- | --- |
| Source chính trên dev | COMBINE: giữ toàn bộ thay đổi ứng dụng chưa commit ở chatbot/label scan/profile/UI, tests và tài liệu liên quan |
| Cart commit `4441938` / main `bb552f8` | KEEP CURRENT: cả hai đã có cùng sửa phí và cart insights, không tạo lại chính sách khác |
| Autodeploy worktree | COMBINE: giữ công cụ pull release có chữ ký/guard, runtime env preservation, Turnstile setup, service/timer và regression tests. Chưa bật updater |
| Hotfix đang phục vụ web | COMBINE: `home_hero.php` được đưa vào Git, dùng bản sửa đường dẫn filemtime đúng vị trí; `LiveController` gán room ID trước khi dựng ảnh |
| CICD candidate cũ | KEEP CURRENT cho phần đã được bản mới thay thế; bổ sung hai CLI audit/check còn riêng. Không chép đè bản bootstrap/workflow mới bằng file cũ |
| `.env`, credentials, uploads, runtime cache/search dictionary, output/research/thesis artifacts | Giữ tại máy hiện tại; không đóng gói hoặc đẩy dữ liệu môi trường lên Git |

## Vì sao ảnh localhost khác web

Giỏ localhost đang dùng source dev có commit sửa giỏ; production còn chạy
source release `807f2c2` cộng hotfix hero/live. Push/merge GitHub không tự đổi
bind source đang chạy trên EC2. Cart fix đã có ở main nhưng chưa có nghĩa host
đã dùng nó. Ngoài ra ảnh local là guest, ảnh web đã đăng nhập, nên nút tài
khoản/hỗ trợ có khác biệt theo phiên. Không sao chép session hoặc giỏ thật
giữa hai môi trường để làm hình giống nhau.

Chính sách đã có và được giữ: miễn phí vận chuyển từ 700.000đ theo tổng sản
phẩm được chọn trước voucher/điểm, dưới ngưỡng là 30.000đ; dùng chung ở cart,
checkout và đơn qua SYNA. Không sửa đơn đã lưu hoặc giá/tồn kho Atlas.

## Kiểm chứng lượt tích hợp

- PASS: 354 Python agent/profile cases và 240 label cases; dotenv và kết nối
  mạng thật bị chặn trong runner. Không dùng database production.
- PASS: 59 JavaScript stream/label tests; 3 prefetch suites (13 hành vi).
- PASS: 16 PHP suites: stream, label, catalog context, client độc lập, cart
  insights, shipping, web checkout, draft/confirm, support, hero/live và account.
  AccountAccess có warning từ ID array sai kiểu đã có sẵn; vẫn từ chối identity.
- PASS: Playwright HTTP localhost, 8 product-fit scenarios ở 390/1440px;
  cart loading/retry/AJAX/stale response/reduced motion ở 390/1440px cùng kiểm
  tra ngưỡng phí PHP/JS; 4 auth-overlay scenarios ở 390/768/1366/1920px.
  Stream model được mock trong product-fit; cart dùng guest session thử riêng,
  không tạo đơn hoặc sửa tài khoản/catalog. Browser chạy app ở thư mục chính,
  đối chiếu hash source với bản tích hợp; không gọi đó là production E2E.
- PASS: PHP/Python syntax, Linux CI unittest, deploy/rollback contract,
  ShellCheck/actionlint, 4 Compose matrices và validator 14 app / 18 log services.
  Linux CI unittest chạy đủ 44 test; bộ tổng hợp có 14 nhóm kiểm tra exit 0.
  Lượt GitHub CI đầu phát hiện fixture root-only chạy dưới tài khoản thường.
  Đã tách kiểm tra từ chối non-root và chạy positive permission/no-clobber
  trong container root cô lập, không mạng; không nới guard deploy thật.
  Sau sửa: 45/45 test Linux root đạt; suite snapshot dưới UID 1000 đạt 4 test,
  skip đúng 1 ca yêu cầu root thật và ca đó được chạy lại thành công dưới root.
- Đã sửa lỗi công cụ check CI: tạo thư mục evidence trước khi ghi fixture.
- Lượt Chrome đầu BLOCKED vì ổ C: local thiếu dung lượng; rerun dùng TEMP/TMP
  riêng ở D: đạt. Không xóa dữ liệu người dùng hoặc đổi tài nguyên AWS.
- Lượt Docker AI đầu BLOCKED do image không có pytest; dùng Python local có
  dependency sẵn, tắt dotenv/network, chạy source của worktree tích hợp đạt.

GitNexus pre-commit đã chạy cho đúng worktree (explicit `worktree` trong backend
của CLI), không cắt danh sách: 30 symbol / 675 process bị ảnh hưởng, critical;
đã kiểm tra thủ công các router động và chạy hồi quy ở trên. Index cũ chậm một
commit, có bản sao symbol trong artifacts; không dùng cạnh rỗng để nhận LOW.
Merge lịch sử với main có 18 conflict; đối chiếu blob/tree chứng minh incoming
main `bb552f8` có source giống hệt ancestor dev `4441938` đã nằm trong bản tích
hợp. Giải quyết giữ đúng bản tích hợp đã test, write-tree không đổi. Commit
main tiếp theo `b0e7137` cũng không thay source; không bỏ qua thay đổi code nào.

Đã push `dev` tại `4d0861f`, PR sang main:
[PR #15](https://github.com/Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language/pull/15).
Trạng thái merge/checks cần xem trên GitHub; không diễn giải push dev thành đã
merge main hoặc đã deploy. Các file cache runtime còn thay đổi ở source chính
được giữ nguyên, không ép working tree sạch bằng reset hoặc commit dữ liệu đó.

Đây là đồng bộ Git/source. Chưa cấp PASS đăng ký OTP/CAPTCHA, checkout thật
hoặc mọi nghiệp vụ trên production. Không deploy/restart host, ghi Atlas/Neo4j
hoặc bật `PRODUCTION_DEPLOY_ENABLED` trong công việc đồng bộ này. Giá trị
production opt-in đã kiểm tra là `false`; giữ approval GitHub hiện hành.

Trước lần đưa lên host tiếp theo, dùng đúng SHA đã được merge/kiểm thử, bảo
toàn `.env` và volume, đối chiếu dependency/runtime rồi chạy HTTP/browser smoke
và rollback guard. Không `git pull` mù vào checkout production cũ có sửa riêng.
