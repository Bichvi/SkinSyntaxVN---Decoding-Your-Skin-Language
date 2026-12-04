# Production CI/CD runbook

> 04/12/2026: chọn HTTPS pull để giữ AWS Free Plan, không dùng AWS OIDC.
> [Bản tích hợp và điều kiện bật tự động](free-plan-autodeploy-20261204.md).
> Đường SSM bên dưới được giữ làm tùy chọn; chưa bật deploy hoặc cài agent trên EC2.

> Audit trực tiếp ngày 02/12/2026 ghi nhận CI và 8 image GHCR đã PASS,
> deploy SSM còn BLOCKED bởi quyền GitHub, OIDC và bootstrap host.
> [Kết quả hiện tại, kiểm thử và bước tiếp theo](cicd-readiness-20261202.md).

> Canonical target design for the 30 GB EC2 deployment. This runbook does not
> authorize a production deployment, database migration, volume deletion, or
> branch merge. Repository and reported host inventory updated December 1, 2026.

## 1. Release policy

- `dev` is the integration branch for the two developers. Pushes run CI only.
  No workflow deploys from `dev`.
- `main` accepts changes through a pull request. The required check is
  `Validate source and deployment config`, the branch must be current, one
  approval is required, stale approval is dismissed, conversations must be
  resolved, and force-push/deletion are disabled.
- A merge to `main` starts `Production Release`. It builds only affected image
  groups and pushes `sha-<40 hex>` tags. Production deploy is OFF by default.
  Only an explicit `PRODUCTION_DEPLOY_ENABLED=true` opt-in in Environment
  `production` permits the SSM deploy job, which pins immutable image digests.
- Production never runs `docker build`, `docker compose down`, `down -v`, a
  database migration, or a broad Docker prune as part of a release.
- Only services that were already running are eligible for replacement. A
  release cannot accidentally start AI Idol, Catalog Worker, LiveKit, or another
  stopped/on-demand service.

## 2. Verified repository baseline

Production configuration is composed from more than one file. The audit found:

| File | Purpose |
| --- | --- |
| `docker-compose.yml` | Full service graph, local builds, local ports, named volumes |
| `docker-compose.prod.yml` | Closes internal ports and adds Caddy/TLS |
| `docker-compose.web.prod.yml` | Production PHP-FPM/session settings |
| `docker-compose.cache.prod.yml` | Redis/Valkey cache endpoint |
| `docker-compose.auth.prod.yml` | Real SMTP overlay; opt-in |
| `docker-compose.agent.prod.yml` | Agent V2 secrets/features; opt-in |
| `docker-compose.voice.prod.yml` | Voice CPU/RAM cap; opt-in |
| `docker-compose.local.yml` | Complete local/offline replacement; never use in production |
| `docker-compose.images.prod.yml` | GHCR images and source bind-mount removal |
| `docker-compose.logging.prod.yml` | Per-container 10 MB x 3 JSON log rotation |

The application image groups are:

| Image | Consumers | Rebuild paths |
| --- | --- | --- |
| `skinsyntax-edge` | `caddy` | Caddyfile, `Dockerfile.caddy` |
| `skinsyntax-php` | `php-backend` | backend, frontend, PHP runtime config |
| `skinsyntax-web` | `nginx` | `frontend/public`, Nginx, `Dockerfile.web` |
| `skinsyntax-ai` | Flask AI, Search Worker, Catalog Worker | AI source, `Dockerfile.ai` |
| `skinsyntax-ai-idol` | API, three workers, beat | AI Idol service |
| `skinsyntax-ai-idol-agent` | Script council service | AI Idol agent service |
| `skinsyntax-voice` | Voice service | voice service |
| `skinsyntax-livekit-agent` | optional LiveKit agent | LiveKit agent |

Persistent state remains in the existing named volumes: MongoDB, ChromaDB,
Redis, Neo4j data/logs, uploads, PHP sessions, voice model cache, AI Idol media,
and Caddy data/config. The immutable overlay changes neither the volume names nor
database schemas. `database/` remains a read-only data bind for AI jobs; Catalog
Worker's dictionary/report output binds remain explicit.

PHP copies the complete frontend tree, so changes in `frontend/public` rebuild
both PHP and Web images. Root and service-context `.dockerignore` files exclude
environment/key/credential files and caches. Database files/backups are excluded
from the image context entirely; existing host data binds are unchanged.

The old workflow copied one Python file over SSH into a source bind mount. It
did not build GHCR images or roll back the complete release, so it was removed;
Git history retains it for audit.

## 3. Current production gate

The operator's December 1 inventory records Ubuntu 24.04, Compose project
`skinsyntax`, 11 active Compose containers and the independent
`skinsyntax-syna-renderer`. The 29 GB filesystem has about 5.6 GB free.
Docker reports about 17.98 GB of images, 7.984 GB of build cache and 1.352 GB
of volumes. The instance is SSM Online under `SkinSyntaxVN-EC2-SSM-Role`.
The production checkout is on `main` at `490e7c7`, with 24 tracked changes
and 15 untracked entries. Four services are known to bind application source.
The seven external override files remain on the host. Their contents and
credential values are outside this repository.

Before the first immutable release, review the actual files in the running
source binds and reconcile every intended production-only code change into
the release PR. A Git commit and a dirty checkout are different inputs even
when their base commits match. Preserve that checkout and the legacy bind
paths throughout the rollback window. Review Caddyfile and Nginx/proxy
configuration against the image sources as well. Keep deployment disabled if
any production behavior is unaccounted for.

## 4. One-time GitHub setup

### Branch and environment protection

1. Push this work through a PR; do not merge `dev` locally.
2. Let `CI` run once so GitHub records the check name.
3. As a repository administrator, review and run:

   ```bash
   bash scripts/configure-main-protection.sh Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language
   ```

4. Confirm `main` requires PRs, the exact CI check, one approval, last-push
   approval, resolved conversations, linear history, and blocks force-push and
   deletion.
5. Create the GitHub Environment `production`. Restrict it to `main` and add a
   required reviewer for the first release. After production has passed a full
   release and rollback drill, the reviewer gate may be removed if fully
   automatic deployment is desired.

The repository has no authenticated GitHub CLI in the audited workstation, so
branch protection was prepared but not applied.

### GitHub production variables

Set these as Environment variables, not secrets; none contains credentials:

| Variable | Example/meaning |
| --- | --- |
| `PRODUCTION_DEPLOY_ENABLED` | Default: absent or `false`. Only exact lowercase `true` permits deployment. |
| `AWS_REGION` | Region containing the existing EC2 instance |
| `AWS_ROLE_ARN` | GitHub OIDC role allowed to run one SSM document on one instance |
| `EC2_INSTANCE_ID` | Existing production instance only |
| `PRODUCTION_URL` | `https://skinsyntaxvn.app` |
| `PRODUCTION_APP_DIR` | `/home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language` |
| `GHCR_VISIBILITY` | `public` for anonymous pulls. Use `private` to authenticate when any selected package requires it. Match the host setting. |

No AWS access key is stored in GitHub. The workflow requests a short-lived token
through OIDC. `GITHUB_TOKEN` pushes GHCR images for the same repository.

### Deployment opt-in (default OFF)

After separate owner approval, go to Settings -> Environments -> production ->
Environment variables and create `PRODUCTION_DEPLOY_ENABLED` with value
`false`. Do not define this name at repository/organization scope: the `vars`
context also contains inherited values, and an inherited `true` would be an
opt-in. This change prepares the workflow; it does not create/change GitHub
settings or enable deployment automatically.

Environment variables become available only once a job enters its Environment,
so `authorize` reads the flag on a runner in `production`, without OIDC/AWS
permissions. It emits canonical `enabled=true` only for exact lowercase `true`.
The `deploy` job's `if` requires that output and repeats the main/event/CI/build
checks. Its first step checks the flag again before requesting AWS credentials;
if it changed to OFF after authorization, the job fails without deploying.
An Environment with required reviewers can pause `authorize` even while the
flag is OFF; this is an authorization check, not an EC2 deployment. Review
requirements may also apply to `deploy`. Never bypass them to test a release.
`workflow_dispatch` with `deploy=false` skips both jobs and needs no production
Environment/AWS variables or approvals for build-only.

| Event/ref | Deploy input | Flag | Deploy job |
| --- | --- | --- | --- |
| Push/merge `main` | n/a | absent, `false`, any other value | SKIPPED after opt-in check |
| Push/merge `main` | n/a | `true` | Eligible after CI/build and Environment protection |
| Dispatch `main` | `false` (default) | any | SKIPPED |
| Dispatch `main` | `true` | absent or not exact `true` | SKIPPED |
| Dispatch `main` | `true` | `true` | Eligible after CI/build and Environment protection |
| Other branch/tag/event | any | any | SKIPPED |

Failed/cancelled CI, plan, build or authorization never enables deployment.
An empty release also skips deployment. Eligible deployments still require all
existing AWS variables, public preflight, host health, disk gate and rollback
prerequisites. Setting the flag OFF does not cancel an already running SSM
command; monitor that command and its journal before starting another release.
Enable exact `true` only after acceptance and approval; set it back to `false`
to block subsequent automatic/manual deployment requests. Do not use the legacy
`deploy.yml` workflow on the current default branch for any build-only test.

`python scripts/tests/test_release_policy.py` tests the real workflow conditions
over 486 event/ref/input/status combinations, default-closed/exact shell opt-in,
cancelled runs, empty releases, build-only skipping the Environment, and the
second flag check before AWS credentials. CI runs this contract on every PR
and push to the CI/CD branch. It is not a live production deployment test.

## 5. One-time AWS/SSM setup

This uses only the current EC2 instance. Do not create another EC2 instance,
load balancer, NAT gateway, S3 bucket, CodeBuild project, or paid deployment
service.

1. Verify SSM Agent is online and the instance appears under Systems Manager
   managed nodes.
2. Attach an instance profile with `AmazonSSMManagedInstanceCore`. If runtime
   secrets are moved to Parameter Store, also attach a reviewed copy of
   `ops/aws/ec2-parameter-read-policy.json` limited to
   `/skinsyntax/production/*`.
3. Create GitHub's OIDC provider if the account does not have it. Create a role
   with the trust policy in `ops/aws/github-oidc-trust.json`. The `sub` is locked
   to this repository's `production` environment.
4. Attach the policy in `ops/aws/github-ssm-deploy-policy.json` after replacing
   the account, region, and one instance ID placeholders. It permits only
   `AWS-RunShellScript` on that instance plus reading the command result.
5. Keep the existing production `.env` for this cutover. A subsequent
   migration to Parameter Store is a separate operation. Never place secret
   values in Run Command text because AWS retains the command history.
6. GHCR package visibility is separate from repository visibility: first
   publication defaults to private. For each of the eight packages, the owner
   must explicitly choose visibility after build-only publication. Public
   packages support anonymous pulls; making them public exposes image source
   and layers and is an owner decision, never done by this workflow.
7. For private packages, use a classic PAT with only `read:packages`, owned by
   an account granted Read access to every package (authorize organization SSO
   if required). Store it as a Standard SecureString outside `/env/`, e.g.
   `/skinsyntax/production/ghcr/read-token`. Grant the existing role
   `ssm:GetParameter` for that exact ARN. Put only the parameter name, region
   and username in deploy.conf. EC2 pipes the decrypted value to Docker's
   standard input and uses a temporary protected configuration. Rotate an
   expired or revoked token in Parameter Store.
8. Runner login with `GITHUB_TOKEN` does not log EC2 in, and AWS IAM/OIDC does
   not authenticate to GHCR. Existing packages must grant this repository
   Actions access; build needs Write and deploy needs Read. Verify each exact
   release reference with `sudo docker manifest inspect <tag@sha256:digest>
   >/dev/null` on EC2 before go-live; inspect alone does not download layers.
   To test public access, use a new empty Docker config directory rather than
   existing credentials. Actual EC2 access remains unverified until these
   checks run. All rollback images must remain locally available.

The JSON files are templates, not CloudFormation. Applying IAM changes requires
the project owner's AWS administrator and is intentionally not automatic.

## 6. One-time host bootstrap

Stage the reviewed scripts outside the legacy checkout, for example in
`/opt/skinsyntax-release-tools`. Include `bootstrap-production-cicd.sh`,
`deploy.sh`, `validate_production_compose.py` and `release_disk.py`.
Use the checked-out files from the reviewed release commit.

Fill `ops/production/deploy.conf.example` on the host. Use `git rev-parse HEAD`
as the checkout owner, `sha256sum` for the seven listed external overrides,
and the ordered paths from the running containers' Compose metadata:

```bash
docker ps --filter label=com.docker.compose.project=skinsyntax \
  --format '{{.ID}} {{.Names}} {{.Label "com.docker.compose.project.config_files"}}'
```

The effective legacy stack must reproduce each active container's Compose
configuration hash. With several rolling updates, paths may appear on
different containers. Bootstrap checks that every configured path appears
and that its ordering agrees with the labels where paths are shared. Use the
full active stack and stop for reconciliation if any service hash differs.
The template uses the operator's reported overlay order and must be checked
before installation.

```bash
sudo install -d -m 0755 /etc/skinsyntax
sudo install -o root -g root -m 0600 /tmp/reviewed-deploy.conf /etc/skinsyntax/deploy.conf
sudo bash /opt/skinsyntax-release-tools/bootstrap-production-cicd.sh --audit-only
```

Audit-only checks the checkout, the active project and its images, exact
override checksums, and the independent renderer. It reports disk, containers,
mounts and volumes without exposing environment values. After review, run
the same command without `--audit-only`. It writes the verified state under
`/var/lib/skinsyntax-deploy`, including the original image IDs, a frozen
repository Compose list and checksums for the approved config and `.env`.
Bootstrap leaves all running containers, named volumes and the checkout
untouched. Do not use `sync-production-env-from-ssm.sh` to change the
production `.env` during this cutover. A checksum mismatch blocks deployment
and rollback until the approved files are restored.

## 7. Normal release

### Build-only verification

The production workflow is registered on `main`. Publish the reviewed
CI/CD changes through the normal PR process when authorized. Leave
`PRODUCTION_DEPLOY_ENABLED` absent or `false`, then run:

```bash
gh workflow run production-release.yml \
  --repo Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language \
  --ref main \
  -f force_rebuild_all=true -f deploy=false
```

Check the run's commit SHA, eight successful Build jobs, the image
measurements in the Actions summary, and skipped `authorize` and `deploy`
jobs. On December 1, a prior push run built eight images with deploy skipped.
That run used the prior source revision and executed `authorize`.
[Prior run](https://github.com/Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language/actions/runs/46662001068)

The amd64 registry manifests for this prior run account for the following
compressed bytes before cross-image deduplication. The figures come from
manifest metadata and include no EC2-specific reuse estimate.

| Image | Compressed MiB at `c731711` |
| --- | ---: |
| edge | 17.7 |
| php | 136.9 |
| web | 74.3 |
| ai | 1,369.5 |
| ai-idol | 1,152.4 |
| ai-idol-agent | 321.8 |
| voice | 511.8 |
| livekit-agent | 246.4 |

Repeat the build-only measurement for the new PR. Once the owner authorizes
an EC2 inspection, use the measured manifest against the existing Docker
image inventory to determine the exact selection and the conservative
additional-space estimate before any pull.

### Production release after acceptance

1. Developers push and test on `dev`.
2. Open `dev` -> `main` PR. CI validates PHP/Python syntax, shell safety,
   all Compose variants, and the immutable-image contract.
3. Reviewer performs acceptance and approves. Merge the PR on GitHub only after
   the separate registration/merge approval. By default this is build-only;
   do not set the deployment opt-in until production acceptance is complete.
4. `Production Release` computes the diff from the previous `main` SHA. Only
   affected images are built. BuildKit cache remains in GitHub Actions; EC2 does
   not build. Release manifests pin each commit tag to the registry's
   `sha256` digest, so rebuilding the same commit cannot silently change a
   deployed or rollback image.
   Diff optimization requires a successful deploy job for the previous commit;
   otherwise all image groups are rebuilt so a failed/build-only release cannot
   cause later commits to skip changes absent from production. Manual host
   rollbacks must be followed by `force_rebuild_all=true` on the next release.
5. The measurement job publishes eight per-image sizes for a full rebuild.
   It pins the digest that EC2 will receive and records the registry sizes and
   actual unpacked layer tar sizes. The host budgets only images used by
   affected running services. Existing local layer chains are reused, including
   layers in the rollback images. Shared compressed blobs and unpacked chains
   are counted once. The gate requires the estimated missing bytes plus
   2048 MiB. The existing rollback images already occupy space in `df`;
   the post-pull check still requires 2048 MiB before any recreation.
6. SSM downloads the release code and Compose bundle by full commit SHA,
   checks them against the runner's SHA-256 manifest, and starts a transient
   systemd unit on the existing host. Journald carries the host result. Use
   the SSM command ID and unit name printed in Actions to inspect an uncertain
   outcome with `journalctl -u <unit>`. Loss of the runner or SSM connection
   leaves the host unit responsible for completion or rollback.
7. The candidate uses the same project and external override order. The
   candidate image and mount overlays remove application source binds. The
   comparison blocks drift in running service environment, network and named
   volume mappings, and unknown mounts. It preserves reviewed runtime and
   data binds. An active Catalog Worker that still writes its dictionary into
   the legacy checkout blocks release pending an approved output-path change.
8. After recreation the host verifies container health, Nginx/PHP, AI,
   Search Worker heartbeat, Voice, Redis, local MongoDB, ChromaDB, Neo4j,
   public and local-edge HTTPS, and the independent renderer's presence.
   A failed check or recreate restores the prior configuration and images.
   systemd also attempts recovery if the main deploy process terminates
   before completing it. Power loss leaves the journal for explicit recovery
   after the host returns.

## 8. Manual rollback

From an approved SSM session or Run Command:

```bash
sudo bash /opt/skinsyntax-release-tools/deploy.sh --rollback \
  --app-dir /home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language \
  --production-url https://skinsyntaxvn.app
```

Rollback restores the previous application image references and previous
Compose release bundle. It does not restore or alter MongoDB, Neo4j, Redis,
Chroma, uploads, media, sessions, or Caddy volumes. Schema changes are outside
this pipeline; a release requiring an incompatible schema change must use a
separately approved migration/rollback plan.

Every Compose `up` uses `--pull never --no-build`: deploy and rollback cannot
silently fetch missing images outside the explicit pull step and disk budget.
Verify the preceding release's images exist locally before enabling releases.
If recovery fails, keep the in-progress journal and investigate; do not delete
it or claim rollback succeeded merely because the SSM command has ended.

Keep the checksummed runtime `.env`, external overlays and deploy.conf
available throughout the rollback window. The first rollback uses the exact
legacy local image IDs and the original source bind paths. Restore any
changed host-managed files from your approved backup before retrying.
A failed restore retains the journal. Use the same tool with
`--recover-only` to recover an interrupted transaction before proceeding.

After rollback, open an incident PR. Do not force-push `main`. Either revert the
bad commit through a PR or fix forward through a new reviewed PR.

## 9. Image and log retention

- EC2 keeps current and previous image manifests. An insufficient disk budget
  blocks release. Image, cache or volume removal requires a separate operator
  decision and lies outside the release pipeline.
- Automatic GHCR deletion is deliberately not enabled yet. A generic "keep two
  newest" policy can delete the actual production/rollback image after a
  build-only or failed release. GHCR currently charges neither container
  storage nor bandwidth; add exact manifest-aware remote cleanup only after SSM
  can read the production manifests and a deletion dry-run has been reviewed.
- Production Compose caps each container's JSON logs at 3 x 10 MB. Application
  logs stored inside persistent media/data volumes remain governed by their
  owning service and must be measured separately.
- Build cache stays in GitHub Actions (`type=gha`) rather than EC2.

## 10. Cost guardrails (verified 2026-11-30)

- Standard GitHub-hosted runners are free for public repositories. Private
  repositories use plan allowances and can be billed beyond them.
- GitHub currently states Container Registry storage and bandwidth are free;
  public container packages can be pulled anonymously. This policy may change,
  so keep the two-version retention and enable a zero/low GitHub budget alert.
- Systems Manager Run Command has no additional charge for EC2 managed nodes.
  Standard Parameter Store parameters and standard-throughput API calls have no
  additional charge; Advanced parameters and higher throughput are billable.
- Normal EC2 internet data transfer and the existing EC2/EBS charges still
  apply. This design adds no EBS capacity and no new AWS compute/service.

Official references:

- <https://docs.github.com/en/actions/concepts/billing-and-usage>
- <https://docs.github.com/en/billing/concepts/product-billing/github-packages>
- <https://docs.github.com/en/actions/how-tos/secure-your-work/security-harden-deployments/oidc-in-aws>
- <https://docs.aws.amazon.com/systems-manager/latest/userguide/run-command.html>
- <https://docs.aws.amazon.com/systems-manager/latest/userguide/systems-manager-parameter-store.html>
- <https://aws.amazon.com/systems-manager/pricing/>

## 11. Go-live blockers

Automatic production deployment remains disabled in practice until all items are
complete:

- Repository admin applies and verifies `main` protection.
- AWS admin verifies region, instance ID and the deploy role's OIDC trust
  and SSM permissions. The instance profile and SSM Online status were
  reported in the December 1 production inventory.
- Operator provides the fresh disk/image/cache/volume/container/log audit.
- Build-only run creates all eight first GHCR images and package visibility is
  chosen.
- Host bootstrap manifests are reviewed and a manual rollback drill passes.
- GitHub `production` environment variables and reviewer are configured.
- Current production failures are resolved; do not deploy while a gate fails.
