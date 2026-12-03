# Bàn giao bản tối ưu storefront trên dev — 04/12/2026

## Phạm vi bản bàn giao

Nhánh nguồn: `dev` của `Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language`.
Lấy SHA chính xác từ commit `perf(storefront): preserve prefetch and move runtime schema to guarded CLI`; không dùng từ “latest” để xác định bản triển khai. Không push thẳng main. Push dev chỉ chạy CI theo workflow đang có. Main có Production Release và có thể triển khai nếu environment đã bật opt-in, vì vậy chỉ merge sau review/gate.

Đọc `docs/ops/storefront-performance-readiness-20261203.md` trước khi triển khai. Có cải thiện font/primary payload và cache thật; chưa có kết luận toàn website nhanh hoặc sẵn sàng production. Benchmark và PASS trước đó là local. Không coi thông số local là thông số EC2/Atlas.

Điểm còn lại: p95 có mẫu hơn 6 giây khi tải đồng thời; Routine local thiếu `loai_da_keys`; một ảnh ngoài 404; image AI Idol cũ thiếu boto3; transaction native checkout/claim trên replica set chưa chạy. Không backfill dữ liệu, xóa index hoặc nới điều kiện nghiệp vụ để làm gate xanh.

## Chủ website cần cung cấp cho người vận hành

### Trường hợp AWS của chủ website, GitHub Settings do người bạn quản lý

Quyền GitHub và AWS độc lập. Sở hữu AWS không tự cấp quyền vào Settings repository. Với repository tài khoản cá nhân, cấu hình Environment cần repository owner; với repository organization cần quyền admin. Nếu người bạn cũng thiếu quyền này thì owner repository phải thực hiện hoặc cấp quyền phù hợp theo mô hình repository, không chia sẻ tài khoản đăng nhập.

Tài liệu chính thức: [GitHub Environments](https://docs.github.com/en/actions/how-tos/deploy/configure-and-manage-deployments/manage-environments), [GitHub OIDC với AWS](https://docs.github.com/en/actions/how-tos/secure-your-work/security-harden-deployments/oidc-in-aws).

Prompt riêng để gửi người có quyền Settings:

```text
Nhờ bạn chuẩn bị cấu hình CI/CD trong Settings repository SkinSyntaxVN.
AWS/EC2 thuộc tài khoản của mình; bạn quản lý phần GitHub bằng tài khoản của bạn.
Đợt này chỉ cấu hình và kiểm tra build-only, chưa bật deploy, chưa merge main.

1. Xác minh bạn có quyền cấu hình Environment: owner nếu repo cá nhân,
   admin nếu repo organization. Không có quyền thì báo owner thực hiện.
2. Đọc workflow production-release.yml và docs/ops/production-cicd.md.
3. Vào Settings -> Environments -> production; tạo nếu chưa có.
   Giữ lại cấu hình hiện có hợp lệ, chỉ cho branch main deploy và đặt reviewer.
4. Trong Environment variables của production, kiểm tra/điền:
   PRODUCTION_DEPLOY_ENABLED=false
   AWS_REGION=[region EC2 do mình cung cấp]
   AWS_ROLE_ARN=[role OIDC được mình phê duyệt]
   EC2_INSTANCE_ID=[EC2 hiện có của mình]
   PRODUCTION_URL=https://skinsyntaxvn.app
   PRODUCTION_APP_DIR=[đường dẫn project thật trên EC2]
   GHCR_VISIBILITY=[public/private theo package hiện có]
   Không đặt biến deploy-enabled=true ở repository/organization scope.
5. Trong Settings -> Rules/Branches, kiểm tra main yêu cầu PR, CI check
   "Validate source and deployment config" và review; không bypass để merge.
   Kiểm tra Actions/package permissions đủ cho workflow build/push GHCR,
   không cấp quyền rộng toàn bộ workflow nếu không cần.
6. Phần AWS: mình hoặc người được mình cấp quyền sẽ kiểm tra OIDC provider,
   IAM role trust đúng repository + environment production và SSM cho đúng EC2.
   Dùng templates ops/aws/github-oidc-trust.json và github-ssm-deploy-policy.json
   sau review; thay placeholder và kiểm tra định dạng sub thực tế.
   Không copy trust policy mù quáng: một số repository dùng immutable subject IDs.
   Không dùng AWS root login, AWS_ACCESS_KEY_ID hoặc AWS_SECRET_ACCESS_KEY
   để thay OIDC; không cần gửi file .env qua GitHub/chat.
7. Giữ .env production hiện có trên server; chưa di chuyển secret sang nơi khác.
   Nếu GHCR private cần pull token riêng thì báo lại trước, dùng quyền read:packages
   và lưu qua cơ chế bảo mật hiện có, không nhét token vào Environment variables.
8. Xác nhận CI của dev đã pass. Build-only Production Release phải dùng ref main
   đã được review; deploy=false. Nếu chưa có quyền/phê duyệt release main thì
   dừng ở cấu hình, không tự merge hoặc chạy deploy để kiểm tra quyền.
9. Gửi lại danh sách tên biến đã cấu hình (không giá trị secret), branch protection,
   reviewer, kết quả build-only và bước AWS/host còn thiếu. Không ghi nhận Settings
   hoàn thành đồng nghĩa production sẵn sàng: còn schema, source parity, host bootstrap,
   transaction test và rollback gates trong báo cáo.
```

Thông tin chủ AWS cần gửi để chuẩn bị: region, instance ID, role ARN sau khi role được phê duyệt, domain, đường dẫn project và cách truy cập quản trị đã cấp quyền. Những ID/ARN này không thay thế credential đăng nhập; không cần gửi mật khẩu AWS root, private key hoặc `.env` localhost. Nếu chưa có role, gửi template để chủ AWS review/tạo qua tài khoản riêng hoặc phiên IAM được cấp quyền.

Không có thay đổi Settings, IAM, secret, Environment hoặc triển khai production nào được thực hiện chỉ bằng việc thêm prompt này.

1. Link repository, quyền collaborator phù hợp, nhánh `dev`, SHA đã review và báo cáo trên. Dùng tài khoản GitHub của người vận hành; không chia sẻ mật khẩu/PAT của chủ website.
2. Domain `skinsyntaxvn.app`, cách truy cập host được cấp quyền (ưu tiên phiên SSM/IAM hiện có; SSH chỉ khi host đang dùng), AWS region và instance ID, đường dẫn checkout/release, Compose project name và danh sách overlay thực tế theo đúng thứ tự. Không cần tăng EC2 hoặc tạo dịch vụ.
3. SHA/image digest đang chạy, phương thức deploy hiện tại, dịch vụ nào đang chạy/on-demand, dirty changes trên host, vị trí named volumes/bind mounts và cách rollback/backup đang có. Giữ uploads, PHP sessions, Redis/Mongo/Neo4j volumes, media và dữ liệu khách.
4. **Vị trí cấu hình production hiện có**, ví dụ tên/path SSM Parameter Store hoặc đường dẫn `.env` trên server; không gửi nội dung qua chat/issue/repository. Người vận hành dùng quyền tối thiểu để đọc trực tiếp qua kênh đã được cấp. `.env.example` trong repo chỉ là template, không phải production config.
5. Tài khoản test được phép dùng, phạm vi smoke test, cửa sổ triển khai/rollback và người quyết định duyệt release/schema. Không tạo đơn hàng, thanh toán, gửi OTP/email hay gọi AI trả phí để thử khi chưa được phép.

Nếu server đã có `.env` production đúng, giữ nó và chỉ đối chiếu tên biến cần thiết. Không chép `.env` localhost lên server, không đổi Mongo URI sang local, không thay secret JWT/session/internal-token/OAuth/payment tùy tiện. Chỉ gửi file secret khi thật sự thiếu cấu hình và qua cơ chế chia sẻ bí mật được tổ chức cho phép; không đưa vào Git.

Các nhóm biến cần **kiểm tra sự hiện diện và tính nhất quán, không in giá trị**: APP_URL/domain, Mongo URI/database đúng môi trường, Redis URL/prefix đúng service đang có, Neo4j URI/auth, internal service endpoints/tokens, auth/session/OAuth, SMTP, payment, AI/voice/media nếu tính năng đó được bật. PHP và Flask phải dùng đúng Redis/database/generation contract; không dùng cache cá nhân chung. Đối chiếu `.env.example` và Compose/source thực tế, không mặc định danh sách này yêu cầu secret mới.

## Prompt gửi người phụ trách deploy

```text
Bạn phụ trách review và triển khai SkinSyntaxVN lên skinsyntaxvn.app bằng hạ tầng hiện có.
Repository: https://github.com/Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language
Nguồn bàn giao: nhánh dev, commit SHA: [ĐIỀN SHA ĐÃ GỬI KÈM].

Đầu tiên đọc:
- docs/ops/deployment-handoff-20261204.md
- docs/ops/storefront-performance-readiness-20261203.md
- docs/ops/production-cicd.md
- docs/ops/cicd-readiness-20261202.md
- .github/workflows/ci.yml và production-release.yml
- scripts/deploy.sh và các overlay production thực tế.

Đây chưa phải bản đã được xác nhận production-ready. Không triển khai ngay bằng pull/restart toàn bộ.

1. Xác minh CI của đúng SHA, code/config đang chạy trên host, dirty changes và cơ chế deploy thực tế. Bảo toàn mọi bản sửa production chưa có trong Git. Không reset/clean/stash tự động hoặc dùng docker compose down/down -v/prune.
2. Kiểm tra .env/SSM production tại chỗ qua quyền đã cấp; giữ nguyên bí mật và không in/export chúng vào log/chat/artifact. Không copy .env localhost. Xác định đúng Compose project, file overlay, image digest và named volumes. Không khởi động service on-demand vốn đang tắt.
3. Kiểm tra độc lập schema production bằng credential READ-ONLY đã xác minh, chỉ khi chủ website cấp quyền cho việc đó. So sánh đầy đủ key/options với backend/schema/mongodb-indexes.json và Neo4j schema; kiểm tra legacy customer-voucher constraint/claim_seq, duplicate, TTL có khả năng xóa dữ liệu, index state và schema conflict. Nếu chưa có quyền read-only đúng môi trường, ghi BLOCKED và dừng bước schema/deploy. Không dùng credential có quyền ghi để thay thế kiểm tra này.
4. Phiên bản mới đã bỏ DDL/backfill khỏi constructor/HTTP/startup. Không rollout khi thiếu unique/TTL/schema nghiệp vụ cần thiết. CLI provision-mongodb.php chủ động chỉ cho local/test; không bỏ guard hay sửa URI để ép chạy production. Không tự chạy create/drop index, migration, updateMany/backfill hoặc Neo4j migration. Nếu cần schema/data change, gửi plan + dry-run/inventory + rollback và xin phạm vi phê duyệt riêng trước.
5. Kiểm tra local/staging với đúng phiên bản build, dependency AI Idol (boto3), PHP+Web assets và packaged Neo4j migrations; không chỉ pull source mà để container dùng image cũ. Không thay ranking/giá/kho hoặc trả sản phẩm giả để lấp Routine thiếu dữ liệu. Chạy transaction checkout/claim/concurrency trên replica set dev phù hợp trước khi nhận nghiệp vụ PASS.
6. Khi các gate đạt, tạo PR dev -> main theo branch protection. Merge/publish release chỉ cho SHA đã được review. Kiểm tra opt-in PRODUCTION_DEPLOY_ENABLED và quy trình SSM/GHCR sẵn có; không đổi secret, IAM hoặc workflow để vượt gate. Dùng image digest bất biến, giữ previous release/volume/config để rollback. Không build nặng trên EC2, không thêm dịch vụ/chi phí hoặc tăng RAM.
7. Sau rollout hợp lệ, kiểm tra image/commit thực chạy và health từng service; smoke-test home/list/search/detail, guest/member/admin, auth, cart và checkout preview bằng tài khoản được phép. Kiểm tra hover 2,2 giây, không request trùng, private cache isolation, SWR/invalidation, giá/kho authoritative, SYNA chỉ hiện khi cần và biến mất ngay. Kiểm tra 390/820/1440px, nhanh/Slow4G và retry lỗi.
8. Theo dõi TTFB, first-product render, p50/p95, 503, cache HIT/MISS và CPU/RAM/GC. Không flush Redis toàn bộ hoặc xóa cache/session người dùng để benchmark. Không tự nhận production cải thiện từ số đo local.

Nếu gate thất bại, dừng rollout và báo cụ thể; không bỏ tính năng hoặc tự sửa production data. Nếu đã rollout và gặp regression, rollback bằng quy trình release hiện có, bảo toàn dữ liệu.

Bàn giao: SHA/image digest trước/sau, CI và test PASS/FAIL/NOT RUN, schema gate, cấu hình chỉ tên biến, benchmark, health/503, vấn đề còn lại và kết quả rollback nếu có. Không đưa secret vào báo cáo.
```

## Ghi chú đóng gói lượt push

Phần hiệu năng được tách khỏi thay đổi chatbot/label-scan đang có trong worktree. Không đưa `.env`, secret, uploads, runtime cache bị xóa, pyc, file khóa luận/research hoặc output benchmark thô vào commit. Bản báo cáo tổng hợp được commit để người vận hành đọc được; đường dẫn `output/` trong báo cáo là bằng chứng local, không mặc định có trong clone GitHub. Nếu cần audit raw benchmark, bàn giao riêng bản đã kiểm tra không chứa bí mật.

Đã sửa một lỗi thụt lề mount `migrations/neo4j` trong Compose phát hiện khi chuẩn bị bàn giao. Đây chỉ là sửa YAML/đóng gói, không chạy migration hoặc thay service đang phục vụ.

## Kiểm tra đúng nội dung chuẩn bị push

Đã xuất nội dung Git index ra thư mục kiểm tra riêng, không đưa thay đổi chatbot/label-scan chưa chọn vào test:

- PASS: 75 file PHP unit phù hợp, guard 13 constructor/2 read helper và 12 schema checks; một mobile HTTP fixture NOT RUN vì cần môi trường riêng.
- PASS: 55 Flask graph/home/cache tests; AI Idol 1.270 tests + 220 subtests trong runner không mạng, FakeDb và dependency test overlay, không sửa image phục vụ.
- PASS: 2 Node prefetch test files; syntax 483 Python source files trong export; PHP syntax trên app/public/tests/bin/views.
- PASS: Compose base+production, base+local và chuỗi immutable production overlays, chỉ interpolation bằng biến CI giả; validator xác nhận 14 immutable application services và log rotation 18 services. Không chạy `up`, không kết nối database.
- PASS: 5 release-policy tests; bộ scripts/tests 18 tests, 8 skipped được giữ rõ, không coi skipped là PASS.
- PASS: diff whitespace; không stage `.env`, private key/token, uploads, output, research/report, pyc hoặc xóa runtime cache. Pattern scan bổ sung không phải cam kết đã audit toàn bộ bí mật lịch sử repository.
- GitNexus staged change analysis chạy đủ payload, `partial=false`, `truncated=false`: 153 file, 519 symbols, 58 process, risk critical. Graph cũ chậm 5 commit; đã review thủ công phạm vi và chạy test, không xem graph là chứng nhận an toàn production.

Playwright/benchmark chi tiết nằm trong báo cáo hiệu năng trước đó; không chạy lại trên production để bàn giao. CI GitHub của commit mới phải được người vận hành kiểm tra sau push; local PASS không thay GitHub CI hoặc production preflight.

CI ở commit hiệu năng đầu tiên phát hiện một lỗi có sẵn trong `LiveRecordingOfflineTest.php`: khai báo mock cURL vô điều kiện gây `Cannot redeclare curl_init()` ngay khi lint với extension cURL. Bản sửa tiếp theo chỉ bọc khai báo mock bằng điều kiện, vẫn yêu cầu transport offline khi chạy. Đã kiểm tra lint với cURL native và chạy toàn bộ test này trong runner không mạng, tắt native cURL functions theo hướng dẫn test: `FAILURES=0`. Không sửa logic livestream hoặc cấu hình CI để bỏ qua test. Bản triển khai phải gồm cả commit sửa CI mới nhất, không chỉ commit hiệu năng đầu tiên.
