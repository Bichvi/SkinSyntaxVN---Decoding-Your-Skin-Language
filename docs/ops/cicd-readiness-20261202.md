# Cập nhật CI/CD lúc 21:35 ngày 02/12/2026 (+07)

**Kết luận: PASS cho kiểm thử source CI/CD; BLOCKED / NO-GO cho production cutover.**
Không đổi Environment/variables, IAM, .env, source hay dữ liệu production.
Chưa cài pull-agent, restart/recreate EC2, pull layer vào EC2 hoặc deploy.

Bản sửa được tách trên branch ci/production-pull-20261202 tại
D:/xampp/htdocs/fe/SkinSyntaxVN-cicd-20261202, dựa origin/dev
bb12010ea2c2f12c6b2122a429ec4ef8d0c6a1c4. Không trộn code ứng dụng đang sửa
trong workspace gốc. HEAD dev hiện có cùng cây source với main c731711;
chưa commit/push, mở PR hoặc chạy GitHub Actions cho bản sửa mới.

## 1. Config hash và cấu hình hiện hành — PASS điều tra / BLOCKED cài baseline

Đã đối chiếu đúng Compose labels và Docker inspect, sau đó dùng thứ tự hợp nhất
9 Compose file cùng hai file interpolation SMTP/Agent gốc.

- PHP không lệch runtime environment. Compose 2.40.3 config --hash sử dụng
  WithoutEnvironmentResolution, bỏ nạp service env_file. Hash từ model đã resolve
  đầy đủ khớp container. Bootstrap đã sửa pipe model canonical vào config --hash;
  không sửa expected hash hoặc labels.
- AI/search-worker lệch thật 18 tên biến mỗi service. Sáu LIVE_RECORDING_R2_*
  chưa có khi hai container được tạo; 12 tên còn lại khác giá trị hiện tại.
  Danh sách chỉ tên ở evidence/cicd-20261202/resolved-config-hashes.json.
- Mount, process và các field ngoài environment không khác giữa thứ tự Compose
  riêng từng container và thứ tự hợp nhất đã duyệt. SMTP dùng đúng nguồn gốc.
- Đã chạy chính helper workspace trong bộ nhớ trên EC2: env_file !reset [] và
  environment !override giữ biến hiện hành, loại biến mới tự nạp từ env_file,
  không ghi đè image default. Model kết quả khớp hash 10/10 service.
  Không lưu snapshot hay thay cấu hình EC2. Các thử nghiệm null/override thiếu
  reset không khớp đã bị loại bỏ, không được dùng làm baseline.
- Helper mặc định chỉ báo tên biến. --write là thao tác riêng cần phê duyệt,
  tạo file mới root:root 0600 trong thư mục 0700, không ghi đè .env/backup.

Bằng chứng: [preservation-proof](../../../SkinSyntaxVN-cicd-20261202/docs/ops/evidence/cicd-20261202/preservation-proof.json).
Nguồn nguyên nhân hash: [Compose 2.40.3](https://github.com/docker/compose/blob/v2.40.3/cmd/compose/config.go#L378).

## 2. Đối chiếu đủ 155 đường dẫn — PASS phân loại / BLOCKED parity chức năng

So sánh ba phía EC2 HEAD 490e7c7, working file và release c731711:
119 history-only, 16 đã trùng release, 20 khác cả hai phía theo SHA byte.
Kiểm tra chuẩn hóa CRLF/BOM và token PHP bằng PHP production 8.2.36 phát hiện
ChatAgentController.php chỉ khác line ending so với release, không cần backport.
**Còn 19 file khác nội dung/token cần ghép có kiểm chứng**, tập trung OAuth/auth,
cache/catalog, LiveKit/recording, routing, layout/service worker và Nginx.

Đã đọc source COPY layers của PHP/Web GHCR bằng HTTPS ẩn danh tại local,
kiểm tra digest index/config/layer và revision label. 190 phép so sánh image/path:
161 byte-hash match, 29 loại trừ build đúng .dockerignore trên 28 file test.
Hai Dockerfile là build input, không được copy vào filesystem runtime.
Không có khác biệt image/Git chưa giải thích; điều đó không chứng minh image
tương đương source production.

[Ledger đủ 155 path và scope xung đột](../../../SkinSyntaxVN-cicd-20261202/docs/ops/evidence/cicd-20261202/SOURCE_PARITY.md).
Hunk overlap chỉ là bằng chứng cấu trúc, không phải phép merge an toàn.
Giữ nguyên 28 tracked / 20 untracked trên EC2; không chọn file mới hơn làm chuẩn.

## 3. Bootstrap, deploy, healthcheck và rollback — PASS local / NOT RUN production

Đã bổ sung khóa checksum file interpolation, snapshot service/image/config,
bảo toàn FPM user/group/process/security/resource/mount/volume, disk gate tính
missing compressed + unpacked layer chain + 2048 MiB reserve, không xóa cache/image.

Đã tái hiện lỗi SIGPIPE exit 141 khi docker ps output chia nhiều lần ghi và head
đóng pipe sớm dưới pipefail. Đã thay bằng bộ đọc drain hết output, thêm regression.
Contract kiểm tra recreate/HTTP failure, gián đoạn giao dịch, disk thiếu,
interpolation/overlay drift, rollback và stopped service. Lặp ba lần PASS.

Lần đầu chuyển legacy source sang image phải có SKINSYNTAX_INITIAL_RELEASE_SHA
khớp commit đã được nghiệm thu source parity; CI/build PASS không tự cấp quyền này.
Hiện chưa cấp approval SHA, chưa khởi tạo deploy.conf/current.env/required-services.

Docker lab thật trên local desktop-linux: đổi image service fixture, phát hiện
health failure rồi phục hồi image/env/read-only bind/named volume; dữ liệu fixture
giữ nguyên và container đối chứng không đổi ID. Lab dùng production apply_services
với wait hook ngắn; full transaction driver được mock riêng. Compose local 5.7.0,
Compose EC2 2.40.3. Không gọi đây là rollback production.

Disk budget và pull đầy đủ của release được phê duyệt trên EC2: NOT RUN.
Không dùng số disk cũ để tự cấp PASS hoặc xóa image rollback để giải phóng dung lượng.

## 4. EC2 pull-agent — PASS source/mock / BLOCKED nghiệm thu thật

Đã implement trong workflow Production Release hiện có: CI/build/measurement và
production approval → request bundle giới hạn 12 file + manifest digest → GitHub
attestation → public GitHub Release. Host kiểm tra provenance đúng repo/workflow/
main SHA/hosted runner, run/jobs thành công, hạn 24 giờ, current main và chống replay,
rồi chỉ gọi driver cố định đã được operator review. Không chạy mã PR tùy ý.

Không cần AWS OIDC, IAM access key, self-hosted runner hoặc AWS service mới.
SSM vẫn dùng quản trị/khôi phục. Timer source-only khoảng 5 phút + jitter.
Public GitHub Releases/run/jobs/main API từ EC2 đều HTTP 200; systemd có sẵn,
nhưng gh chưa cài. Chưa cài tool/unit, chưa tạo marker enable.

Source mặc định PRODUCTION_DEPLOY_TRANSPORT=pull, optional ssm giữ đường cũ.
Không cần tạo lại Environment/variables; các biến AWS hiện có được giữ nguyên.
Reviewer ngoc-gif vẫn giữ, nên merge không bỏ qua bước duyệt Environment.

Chữ ký thật trên request do workflow mới phát hành: NOT RUN; tests hiện mock
verifier và API. Không được coi mock là crypto acceptance.
Job publish xanh chỉ xác nhận request được phát hành, không phải host đã deploy;
kết quả host nằm ở journal/pull-request-state.json, chưa có callback lên GitHub.

Không tạo dịch vụ AWS mới. EC2/EBS hiện hữu, tài nguyên máy, internet transfer
và GitHub quota vẫn áp dụng; không cam kết tổng hóa đơn tăng đúng 0.
[Trust flags](https://cli.github.com/manual/gh_attestation_verify) ·
[API limit](https://docs.github.com/en/rest/using-the-rest-api/rate-limits-for-the-rest-api).

## 5. Kiểm thử đã chạy

| Kiểm tra | Kết quả |
|---|---|
| PHP syntax bằng PHP 8.2.36 local container | PASS |
| Python source parse bằng 3.11 | PASS |
| Linux unittest CI/CD | PASS 36/36, gồm truth table 486 trường hợp |
| Deploy/rollback full-driver contract (Docker mock) | PASS, lặp 3 lần |
| Local Docker rollout/rollback + env snapshot integration | PASS 5 điều kiện |
| Compose matrix prod / full immutable / local / Atlas | PASS 4/4 |
| Immutable image/mount/logging contract | PASS 14 app service, 18 logging service |
| actionlint 1.7.7 / ShellCheck 0.10 / Bash syntax / destructive guard | PASS |
| Production config reconstruction (read-only) | PASS 10/10 hash |
| Image source comparison | PASS, 0 unexplained mismatch |
| GitHub CI của candidate / real signed request / production rollback | NOT RUN |

Lệnh và stdout/stderr fixture: [local-ci-results](../../../SkinSyntaxVN-cicd-20261202/docs/ops/evidence/cicd-20261202/local-ci-results.json).
[Docker lab](../../../SkinSyntaxVN-cicd-20261202/docs/ops/evidence/cicd-20261202/docker-rollout-lab.json).
Không chạy lại CI/build 8 image của Release #1 đã PASS. Không kiểm thử chức năng
ứng dụng bằng dữ liệu production, vì không sửa app trong gói này.

## 6. PR và điều kiện merge kích hoạt deploy

Đã chuẩn bị [nội dung PR](../../../SkinSyntaxVN-cicd-20261202/docs/ops/cicd-pr-20261202.md), patch/payload cùng SHA256 trong
gói review CI/CD riêng. Chưa tạo PR remote: dev/main hiện chưa chứa các sửa local;
không tuyên bố đã có GitHub CI hoặc PR PASS cho candidate chưa publish.
Có thể review/đưa source CI/CD vào dev trong khi deployment vẫn giữ chặn.

Để merge main thực sự dẫn đến deploy an toàn còn phải: ghép và kiểm thử 19 file
production riêng trong một phạm vi app được duyệt; build đúng commit đó; khóa
baseline nguồn/config; đo disk trên inventory lúc triển khai; cài gh/tool/agent
sau phê duyệt; xác minh attestation thật không execute; nghiệm thu lần đầu
cutover/rollback có kiểm soát. Production approval/reviewer tiếp tục áp dụng.

**Một phê duyệt tiếp theo thực sự cần:** cho phép chuẩn bị backport có chọn lọc
19 file production riêng trong worktree riêng, giữ hành vi hiện hành, chỉ source/test,
chưa deploy. Chưa nên cho phép cài agent hoặc bật auto-execution khi source parity
vẫn chưa đạt. Không yêu cầu người dùng chạy từng lệnh hoặc cấu hình lại Environment.

---

## Nhật ký audit trước cập nhật này

Các mục dưới giữ lại để truy vết; các kết luận cũ về ba hash lệch, 20 nội dung cần
backport, thiếu variables hoặc pull-agent chưa implement được thay bằng kết quả ở trên.


# CI/CD SkinSyntaxVN · audit 02/12/2026

Kiểm tra lúc 18:03 +07:00 bằng Chrome đăng nhập GitHub ngoc-gif, AWS Console và SSM. **BLOCKED cho tự động deploy production.** Source CI/CD local đã kiểm thử. Production chưa được triển khai trong lượt này.

## Trạng thái thực tế

| Đường đi | Kết quả | Bằng chứng |
|---|---|---|
| Push dev chạy CI | PASS | CI #6 trên bb12010, thành công 53 giây |
| PR vào main chạy CI | PASS | PR #10 đã PASS CI trước khi merge |
| PR dev → main bắt buộc check | BLOCKED | main protected=true nhưng API branch trả contexts=[] và checks=[], API rules/branches/main trả []. Cần administrator kiểm tra cấu hình đầy đủ và gắn check chính xác |
| Main build/push GHCR | PASS | Production Release #1 tại c731711, 8 Build jobs success |
| EC2 pull GHCR không cần token | PASS tại máy audit | Cả 8 tag c731711 trả manifest HTTP 200 anonymous. Chưa thử từ EC2 trong lượt này |
| Deploy qua SSM từ GitHub | BLOCKED | Job Deploy production through SSM của release #1 là skipped |
| SSM vào EC2 | PASS | i-05329b8a83f884236, sudo được, snap.amazon-ssm-agent.amazon-ssm-agent.service active |
| Healthcheck/rollback | PASS với mock | Test mô phỏng recreate lỗi, HTTP lỗi, gián đoạn giao dịch và rollback. Chưa nghiệm thu deploy/rollback thật |

GitHub main hiện ở c731711629a8184e7aee0db18734d632b21ea740, dev ở bb12010ea2c2f12c6b2122a429ec4ef8d0c6a1c4. Không có PR mở. Chỉ có ci.yml và production-release.yml. Local branch chore/production-cicd tại f81acd7 có nhiều thay đổi đang có từ công việc khác. Chỉ sửa các file CI/CD liệt kê bên dưới trong lượt này.

[Release đã kiểm tra](https://github.com/Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language/actions/runs/46662001068)

## GitHub Secrets và Variables

Repository Secrets và Repository Variables đều trống trên trang Settings hiện tại. GITHUB_TOKEN được GitHub cấp tự động, build đã dùng thành công. Với public GHCR hiện tại không cần thêm GHCR_PAT, GHCR_PASSWORD, AWS_ACCESS_KEY_ID hoặc AWS_SECRET_ACCESS_KEY.

Settings Environments và Branches trả 404 cho phiên ngoc-gif trong khi Settings secrets/variables truy cập được. Vì thiếu quyền quản trị, chưa xác minh được Environment production có tồn tại hay các biến bên trong. Không kết luận biến Environment bị thiếu chỉ từ Repository Variables trống.

| Variable tại Environment production | Giá trị cần thiết | Hiện trạng |
|---|---|---|
| PRODUCTION_DEPLOY_ENABLED | false trong lúc chuẩn bị, true sau nghiệm thu | Chưa đọc được Environment. Release đã skip deploy |
| AWS_REGION | ap-southeast-2 | Chưa xác minh giá trị đã lưu |
| AWS_ROLE_ARN | Role GitHub OIDC được giới hạn production | Chưa có role phù hợp trong danh sách IAM 13 role đã đọc |
| EC2_INSTANCE_ID | i-05329b8a83f884236 | Chưa xác minh giá trị đã lưu |
| PRODUCTION_URL | https://skinsyntaxvn.app | Chưa xác minh giá trị đã lưu |
| PRODUCTION_APP_DIR | /home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language | Chưa xác minh giá trị đã lưu |
| GHCR_VISIBILITY | public với 8 package hiện tại | Chưa xác minh giá trị đã lưu |

Merge main tự khởi chạy workflow sau nghiệm thu. Required reviewer hiện có được giữ nên workflow có thể chờ approval ở Environment. Workflow vẫn yêu cầu CI, build, phép bật deploy, preflight và rollback hợp lệ. Trong giai đoạn chuẩn bị giữ flag false.

## AWS và EC2

- IAM có SkinSyntaxVN-EC2-SSM-Role gắn AmazonSSMManagedInstanceCore. Role này dành cho EC2, chưa thay thế được role GitHub OIDC.
- Danh sách 13 role không thấy trust GitHub/federated. Identity Providers hiển thị “Fonctionnalité indisponible” và yêu cầu bật advanced features. Chưa xác minh được provider token.actions.githubusercontent.com. Không thay đổi tính năng tài khoản AWS.
- Chưa nghiệm thu trust OIDC repo/environment, SendCommand trên đúng instance/document và GetCommandInvocation. Các template ops/aws/github-oidc-trust.json và github-ssm-deploy-policy.json có phạm vi phù hợp để administrator rà soát.
- /etc/skinsyntax/deploy.conf, /var/lib/skinsyntax-deploy/current.env và required-services đều chưa tồn tại. Deploy script chủ động chặn khi chưa bootstrap.
- EC2 còn ở 490e7c7ebfdf78784c76c6b2365e7cd965ee31c7 với 28 tracked và 20 untracked entries. Bản release image chưa được đối chiếu đầy đủ với source đang bind-mount. Cần bảo toàn và hợp nhất có bằng chứng trước chuyển sang image.
- Filesystem 28,691 MiB, còn 5,533 MiB. Chưa đo ngân sách layer cho bản release mới trên inventory EC2. Không thể bảo đảm đủ disk chỉ bằng con số free hiện tại. Giữ image rollback hiện có và áp dụng disk gate trước pull.
- Không tạo hoặc sửa .env, dữ liệu MongoDB, volume, cấu hình chạy thật hay các file bootstrap trên EC2 trong lượt này.

## Code và kiểm thử

Sửa trên workflow và script hiện có.

| File | Thay đổi trong lượt này |
|---|---|
| .github/workflows/ci.yml | Bổ sung php -l index.php ở root |
| .github/workflows/production-release.yml | Tắt upload .dockerbuild qua DOCKER_BUILD_RECORD_UPLOAD=false để giảm Actions artifact storage |
| scripts/configure-main-protection.sh | Kiểm tra quyền admin trước PUT, đọc lại và xác minh strict required CI, PR review và bảo vệ branch trước khi báo thành công |
| scripts/tests/test_main_protection.py | 3 test với gh mock, non-admin không ghi, policy không được lưu phải fail, policy được đọc lại phải pass |
| docs/ops/production-cicd.md | Dẫn tới audit hiện tại |
| docs/ops/cicd-readiness-20261202.md | Báo cáo này |

Các cải tiến disk gate, digest pinning, recovery qua systemd, ShellCheck/actionlint trong working tree có trước lượt này được giữ nguyên và kiểm thử cùng bản sửa. GitNexus báo UNKNOWN cho shell setup/workflow, đã đối chiếu caller ở workflow và runbook. Chưa commit/push hay mở PR từ working tree lẫn nhiều tính năng.

Đã thực thi trên Docker local.

- PASS 16/16 unittest Linux với python:3.11-slim. Bao gồm 486 tổ hợp release gate, chính sách admin, bootstrap, đo disk và SSM payload.
- PASS bash scripts/tests/test_deploy_contract.sh. Docker/curl/AWS được mock, có kiểm tra lỗi healthcheck tự khôi phục manifest cũ, không xóa data/volume/image.
- PASS actionlint 1.7.7 trên hai workflow.
- PASS ShellCheck 0.10.0 trên deploy, bootstrap, configure protection, sync env, send release và deployment contract.
- PASS PHP 8.2.36 lint index.php và git diff --check cho phạm vi CI/CD.
- Chưa chạy toàn workflow Compose matrix trên GitHub cho bản sửa mới. Chưa build/push image mới hoặc gửi Run Command deploy.

Các lệnh xác minh chính là python -m unittest discover -s scripts/tests -v, bash scripts/tests/test_deploy_contract.sh, actionlint và shellcheck trong container, source workspace mount read-only. Mock không gọi AWS hoặc production.

## Chi phí

Có thể dùng GitHub-hosted Linux runner chuẩn của repository public, GHCR và SSM Run Command trên EC2 hiện có mà không thêm dịch vụ trả phí cho ba thành phần này. GitHub xác nhận runner public miễn phí, GHCR image storage/bandwidth hiện miễn phí, AWS xác nhận Run Command trên EC2 không thu thêm phí. Cache Actions vượt quota, lưu artifact, log tùy chọn, EC2/EBS và lưu lượng mạng vẫn cần theo dõi. Chưa bật advanced features AWS nên chưa thể xác nhận điều kiện tài khoản để sử dụng OIDC mà không thay đổi chi phí.

[Nguồn GitHub Actions](https://docs.github.com/en/actions/concepts/billing-and-usage) · [Nguồn GHCR](https://docs.github.com/en/billing/concepts/product-billing/github-packages) · [Nguồn AWS](https://docs.aws.amazon.com/systems-manager/latest/userguide/run-command.html)

## Một thao tác tiếp theo của chủ repository

**Đăng nhập Chrome hiện tại bằng GitHub Bichvi hoặc tài khoản có quyền Admin trên repository.**

Đây là bước để đọc và hoàn thiện branch protection cùng Environment production. Sau khi có quyền, agent tiếp tục các cấu hình và kiểm tra còn lại theo scope đã duyệt. Riêng hạn chế AWS advanced features và việc bảo toàn baseline EC2 vẫn phải được giải quyết trước khi bật deploy. Đăng nhập GitHub không tự làm các blocker đó biến mất.

## Bổ sung audit cấu hình và EC2 lúc 18:22 ngày 02/12

Environment production đã tồn tại từ 01/12 lúc 20:19:19 +07:00, ID 29158276812. API xác nhận custom branch policy chỉ có main, reviewer ngoc-gif, prevent_self_review=false và can_admins_bypass=true. Các cấu hình này được giữ nguyên. Phiên ngoc-gif vẫn nhận HTTP 404 khi mở trang chỉnh Environment, API variables/secrets trả 401 khi không có API authentication. Vì vậy chưa đọc hoặc sửa được các biến Environment hiện tại.

Workflow local yêu cầu đủ bảy Environment variables sau. Với các package public hiện tại, không cần bổ sung secret GHCR hoặc AWS access key.

| Tên biến | Giá trị cần xác minh |
|---|---|
| PRODUCTION_DEPLOY_ENABLED | Chưa bật true. Run #1 resolve rỗng và xuất enabled=false |
| AWS_REGION | ap-southeast-2 |
| AWS_ROLE_ARN | ARN của role GitHub OIDC có trust đúng production Environment |
| EC2_INSTANCE_ID | i-05329b8a83f884236 |
| PRODUCTION_URL | https://skinsyntaxvn.app |
| PRODUCTION_APP_DIR | /home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language |
| GHCR_VISIBILITY | public |

Giữ required reviewer có nghĩa merge tự khởi chạy workflow nhưng job gắn Environment có thể chờ approval. Hai job authorize và deploy đều dùng Environment nên có thể cần phê duyệt ở cả hai giai đoạn. Không tuyên bố triển khai hoàn toàn không cần người duyệt trong khi vẫn giữ rule này.

### AWS đã đọc trực tiếp

Trust policy của SkinSyntaxVN-EC2-SSM-Role chỉ cho Service ec2.amazonaws.com với sts:AssumeRole. Đây là instance role hiện có, không dùng được cho GitHub OIDC. Policy gắn kèm đã đọc là AmazonSSMManagedInstanceCore. Danh sách 13 role chưa có role GitHub/federated phù hợp. Trang Identity Providers chặn bởi advanced features nên chưa xác minh được provider và chưa thiết lập trust/SSM cho deploy role. Không bật advanced features, không tạo credentials hay dịch vụ.

### Preflight EC2 chỉ đọc

- Agent SSM snap đang active. Có 10 container Compose project skinsyntax đang running, các container có healthcheck đều healthy. Renderer riêng đang chạy ngoài Compose.
- Website / và /index.php trả HTTP 200 từ EC2.
- EC2 đọc manifest GHCR PHP và Web tag c731711 bằng anonymous, HTTP 200. Chưa tải image layer để kiểm tra pull đầy đủ.
- Tất cả image ID của 10 container hiện có đều inspect được local. Đây là điều kiện cần cho rollback, chưa phải nghiệm thu rollback thật.
- Còn 5,529 MiB disk. Chưa tính ngân sách layer bản release mới trên inventory này nên disk gate chưa đạt nghiệm thu đầy đủ.
- deploy.conf, current.env và required-services của bootstrap còn thiếu.

### Lỗi bootstrap đã sửa trong workspace

Lệnh docker compose config --hash yêu cầu đối số service. Đã sửa scripts/bootstrap-production-cicd.sh thành config --hash '*' và sửa mock trong scripts/tests/test_bootstrap_contract.py để test thất bại nếu thiếu đối số. GitNexus không resolve caller shell, đã đối chiếu workflow CI, test và runbook.

Sau sửa, PASS 16/16 unittest Linux, ShellCheck và git diff --check. Audit tương đương trên EC2 với --hash '*' gặp lỗi required interpolation của SMTP_PASS. Chỉ xuất tên biến, không xuất giá trị hoặc stderr có thể chứa bí mật. Chưa kết luận runtime SMTP thiếu credential. Cần xác định nguồn interpolation đúng trong quy trình dựng Compose trước khi cài bootstrap. Không sửa .env hoặc nhập placeholder để vượt gate.

Chưa khởi tạo snapshot, pull layer, recreate, deploy hoặc chạy rollback thật. Bản sửa bootstrap và các thay đổi workflow hiện chỉ ở workspace.

### Bước cần quyền Admin

Đăng nhập Chrome bằng Bichvi hoặc tài khoản có Admin trên repository để agent đọc và hoàn thiện các biến trong Environment production hiện có. Không tạo lại Environment. Phần AWS advanced features và nguồn interpolation Compose vẫn là blocker độc lập trước khi bật deploy.

## Tiến độ xử lý blocker sau audit

### SMTP interpolation đã truy vết và xử lý trong source CI/CD

Lỗi đến từ service php-backend trong /home/ubuntu/.skinsyntax-auth-smtp-20261126/stage/docker-compose.auth.prod.yml. Dòng 8 và 10 yêu cầu SMTP_USER, dòng 9 yêu cầu SMTP_PASS. .env tại source root có hai biến rỗng, trong khi container PHP có cả hai ở trạng thái SET.

Nguồn gốc đã xác minh là /home/ubuntu/.skinsyntax-auth-smtp-20261126/smtp.env, mode 0600, owner UID 1000. So sánh trong bộ nhớ cho thấy SMTP_USER và SMTP_PASS khớp container đang chạy. Không ghi giá trị ra terminal hoặc báo cáo. File /home/ubuntu/.skinsyntax-agent-2b-20261126/agent.env, cũng mode 0600, cấp các biến required của Agent. Thêm cả hai file vào chuỗi --env-file sau .env làm Compose resolve thành công với config --hash '*'. Không thay .env, sửa overlay, tạo placeholder hoặc restart container.

Bản sửa bootstrap/deploy trong workspace bổ sung SKINSYNTAX_INTERPOLATION_ENV_FILES và SKINSYNTAX_INTERPOLATION_ENV_SHA256. File đầu vào phải là đường dẫn tuyệt đối, không symlink, mode 600/640 và khớp checksum đã duyệt. Compose đọc các file này trực tiếp, không source chúng như shell. Bootstrap khóa cả checksum vào host-inputs.sha256 để deploy/rollback phát hiện thay đổi.

PASS 18/18 unittest Linux sau sửa, gồm test file interpolation được truyền và khóa checksum, và test checksum drift dừng trước Compose. Deployment/rollback contract PASS cả lỗi recreate, HTTP, gián đoạn, thiếu disk và interpolation drift. ShellCheck PASS cho ba shell file bị ảnh hưởng.

### Bootstrap còn bị chặn bởi lệch cấu hình chạy thật

Đánh giá Compose bằng đúng chín file trong labels, hai file interpolation gốc và project skinsyntax cho kết quả resolve thành công. Bảy service khớp config hash, ba service không khớp là php-backend, ai-service và search-worker. Biến môi trường hiệu lực của AI/search sẽ thay đổi một số tên LIVEKIT_*, LIVE_RECORDING_* và R2_* nếu recreate theo .env hiện tại. PHP không có khác biệt ở các environment key mà Compose khai báo, nhưng config hash vẫn khác. Chưa kết luận phần nào khác trong config PHP, do đó chưa thể khởi tạo baseline như đã nghiệm thu.

Đã tạo candidate metadata trong ops/artifacts/cicd-bootstrap-20261202/ với đầy đủ chín path Compose, bảy checksum overlay ngoài repo, hai checksum interpolation, tám image ref hiện có và mười service. Các image group đang dừng được đánh dấu skinsyntax-absent:legacy theo cơ chế bootstrap hiện hữu.

- deploy.conf.candidate chứa paths, checksum và inventory 28 tracked / 20 untracked trên HEAD 490e7c7.
- current.env.candidate ghi image ID đọc từ Docker, không chứa runtime credentials.
- required-services.candidate ghi mười service đang chạy.
- source-inventory.json ghi metadata an toàn và bootstrap_approved=false.

Chưa cài các candidate vào /etc hoặc /var/lib. Không có current.env/required-services được đánh dấu đã nghiệm thu trên EC2. Cần giải quyết lệch config trước khi chạy bootstrap chính thức, thay vì thay hash để vượt gate.

### Đối chiếu source và điều kiện rollback

Git object c731711629a8184e7aee0db18734d632b21ea740 có trên EC2 và trùng revision của release GHCR đã công bố. Git diff giữa commit này với working tree EC2 trả 155 đường dẫn tracked khác nhau trong backend, frontend, nginx, Dockerfile.php và Dockerfile.web. Con số gồm khác biệt lịch sử giữa hai commit và sửa đổi hiện tại. Đây không phải 155 file uncommitted. Chưa đọc ngữ nghĩa mọi khác biệt hoặc tuyên bố release có cùng hành vi.

Vì baseline cấu hình chưa khớp và source release chưa tương đương, chưa pull layer lên EC2 hoặc thực hiện deploy/rollback thật. Image rollback hiện có được giữ. Các healthcheck đã PASS không được lặp lại trong lượt xử lý này.

### OIDC và phương án thay thế không tạo dịch vụ AWS mới

Trang IAM Identity Providers hiện chặn bởi “advanced features”. Tài liệu AWS xác nhận đây là đặc điểm của new AWS experience. Chưa có bằng chứng từ billing để kết luận chính xác plan của tài khoản. AWS yêu cầu nâng cấp trước khi kích hoạt advanced features, việc kích hoạt không đảo ngược và có thể loại bỏ spend limit. Không thực hiện nâng cấp hoặc kích hoạt trong nhiệm vụ này.

[Giới hạn new AWS experience](https://docs.aws.amazon.com/accounts/latest/reference/sign-up-for-aws.html) · [Ảnh hưởng của advanced features](https://docs.aws.amazon.com/accounts/latest/reference/activate-advanced-features.html)

| Phương án | Khả thi trong giới hạn hiện tại |
|---|---|
| GitHub-hosted → OIDC → SSM | Giữ làm phương án ưu tiên. Cần provider, deploy role/trust và quyền SendCommand được xác minh. Chưa có đường OIDC đã nghiệm thu |
| Dùng instance role hiện tại cho SSM | Policy AmazonSSMManagedInstanceCore không cấp SendCommand. Dùng role này trên EC2 không tự giải quyết quyền gửi lệnh. Không thêm quyền IAM |
| IAM access key lâu dài hoặc copy browser session vào GitHub | Không triển khai. Không có credential phù hợp đã được xác minh và phương án này cần quản trị credential mới |
| Self-hosted runner trên EC2 production | Có thể tận dụng máy hiện có nhưng public repository tạo rủi ro chạy mã PR trên production. Chưa đăng ký hoặc cài runner |
| EC2 pull-agent qua HTTPS | Phương án đề xuất nếu OIDC không được phép. Có thể polling release đã được CI/build/Environment authorize rồi dùng deploy script cố định với digest và checksum, không cần AWS caller credentials hoặc dịch vụ mới. Đây là thay đổi transport và thêm daemon trên host, cần thiết kế xác minh release, chống replay và xác nhận ảnh hưởng production trước khi cài. SSM giữ vai trò quản trị. Chưa implement hay tuyên bố production-ready |

[Quyền thực tế của InstanceCore](https://docs.aws.amazon.com/aws-managed-policy/latest/reference/AmazonSSMManagedInstanceCore.html) · [Rủi ro runner public](https://docs.github.com/en/actions/how-tos/manage-runners/self-hosted-runners/manage-access)

Workflow hiện vẫn push main → CI → build theo nhóm thay đổi → GHCR → authorization → SSM. Merge không cần bấm workflow_dispatch. Mục tiêu build đủ tám image đã được kiểm thử ở release đầu, các lần sau chỉ build nhóm ảnh hưởng trừ khi không có deployed baseline hoặc force rebuild. Required reviewer ngoc-gif vẫn được giữ. Chưa bật PRODUCTION_DEPLOY_ENABLED=true.

### Quyền cần để tiếp tục

Phiên GitHub vẫn là ngoc-gif, trang Environment production trả HTTP 404. Cần đăng nhập Bichvi hoặc tài khoản Admin repository để đọc và hoàn thiện variables trong Environment hiện có. Đây là bước quyền Admin đang chặn thao tác GitHub. Việc đó không tự giải quyết giới hạn AWS hoặc lệch baseline EC2.

Kết luận hiện tại vẫn BLOCKED cho production. Các phần đã hoàn tất trong lượt này là truy vết interpolation, bản sửa hỗ trợ nguồn thật đã kiểm thử, candidate bootstrap metadata và xác định chính xác ba service lệch baseline.


