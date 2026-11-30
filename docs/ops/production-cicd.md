# Production CI/CD runbook

> Canonical target design for the 30 GB EC2 deployment. This runbook does not
> authorize a production deployment, database migration, volume deletion, or
> branch merge. Last repository audit: 2026-11-30, `dev` at `82c1592`.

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

The last successful resource evidence in the repository recorded a 29 GiB root
filesystem with about 6 GiB free, 2 vCPU, and no swap. On 2026-11-30 a fresh
external probe returned HTTPS 200 in about 7 seconds. SSH reached
`3.25.6.79` but rejected the available keys, so current Docker images, cache,
volumes, logs, and SSM managed-node status are **not verified**.

Do not enable automatic deployment until an operator runs these read-only checks
through the EC2 console or SSM:

```bash
date -Is
uname -m
df -h /
df -i /
docker system df -v
docker ps --format '{{.Names}}\t{{.Image}}\t{{.Status}}'
docker volume ls
docker inspect -f '{{.Name}} state={{.State.Status}} health={{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}} restarts={{.RestartCount}} oom={{.State.OOMKilled}}' $(docker ps -aq --filter label=com.docker.compose.project=skinsyntax)
```

For each running container, count recent fatal conditions without exporting raw
application logs or user content:

```bash
for id in $(docker ps -q --filter label=com.docker.compose.project=skinsyntax); do
  name=$(docker inspect -f '{{.Name}}' "$id")
  count=$(docker logs --since 10m "$id" 2>&1 | grep -Eic 'panic|fatal|out of memory|oom-kill|no space left|uncaught exception' || true)
  printf '%s fatal-patterns=%s\n' "$name" "$count"
done
```

Stop and investigate when a required container is unhealthy/restarting, an OOM
occurred, HTTP/HTTPS fails, the recent fatal count is non-zero, inode space is
low, or free bytes are below the release workflow's calculated threshold. Do not
use `docker system prune`, `docker volume prune`, or delete an unknown image to
make room. Identify exact unused build cache or an image not referenced by the
current/rollback manifests and obtain operator approval before removing it.
The workflow currently builds `linux/amd64`; confirm `uname -m` is `x86_64`
before the first build. Change and retest the platform explicitly if the existing
instance is ARM.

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
5. Store every production environment entry as a Standard-tier SecureString at
   `/skinsyntax/production/env/KEY`. Install AWS CLI on the existing host, then
   run `AWS_REGION=<region> scripts/sync-production-env-from-ssm.sh`. The script
   reads only that path, validates parameter names and required keys, writes
   `.env` atomically at mode 0600, and never prints values. Never pass secret
   values in Run Command text because command history is retained.
6. GHCR package visibility is separate from repository visibility: first
   publication defaults to private. For each of the eight packages, the owner
   must explicitly choose visibility after build-only publication. Public
   packages support anonymous pulls; making them public exposes image source
   and layers and is an owner decision, never done by this workflow.
7. For private packages, use a classic PAT with only `read:packages`, owned by
   an account granted Read access to every package (authorize organization SSO
   if required). Store it as a Standard SecureString outside `/env/`, e.g.
   `/skinsyntax/production/ghcr/read-token`. Retrieve it on EC2 with its instance
   role and pipe directly to `docker login ghcr.io --username <account>
   --password-stdin`; do not put the token in SSM command text, source, or logs.
   SSM executes as root: login/configure Docker for that same effective user,
   or explicitly configure the same protected `DOCKER_CONFIG` for deploy and
   rollback. Docker stores login credentials reversibly unless a credential
   helper is configured; restrict the config directory to 0700 and file to
   0600. Expired/revoked PATs require operator rotation and re-login.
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

Before enabling the `production` environment, copy the reviewed repository files
to the existing checkout and record the current image references without
restarting anything:

```bash
cd /home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language
chmod 700 scripts/bootstrap-production-cicd.sh scripts/deploy.sh
SKINSYNTAX_BOOTSTRAP_AI_IDOL_IMAGE=<reviewed-fallback-ref> \
SKINSYNTAX_BOOTSTRAP_AI_IDOL_AGENT_IMAGE=<reviewed-fallback-ref> \
SKINSYNTAX_BOOTSTRAP_LIVEKIT_IMAGE=<reviewed-fallback-ref> \
./scripts/bootstrap-production-cicd.sh
```

Fallback variables are needed only for services with no current container. Use
the corresponding first GHCR SHA tag after a build-only workflow. The script
creates `.deploy/current.env` and `.deploy/previous.env` at mode 0600 and refuses
to overwrite an existing manifest. Review both files; they contain image names,
not application secrets.

If production uses optional overlays, create root-owned mode 0644 or stricter
`/etc/skinsyntax/deploy.conf`, for example:

```bash
SKINSYNTAX_PRODUCTION_OVERLAYS="docker-compose.agent.prod.yml docker-compose.voice.prod.yml"
```

Add `docker-compose.auth.prod.yml` only after SMTP SecureStrings and delivery are
verified. Never add `docker-compose.local.yml`.

## 7. Normal release

### Build-only verification after approved workflow registration

Push `chore/production-cicd` runs standalone CI only. It does not register
Production Release for manual dispatch. Once an owner-approved change places
this guarded workflow on default branch `main`, leave the Environment opt-in
absent/`false` and run:

```bash
gh workflow run production-release.yml \
  --repo Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language \
  --ref main \
  -f force_rebuild_all=true -f deploy=false
```

First verify that GitHub permits dispatching this workflow. GitHub requires a
`workflow_dispatch` workflow to exist on the default branch. At preparation
time `main` only registered the legacy `deploy.yml`, so dispatch can be blocked
until an owner-approved registration mechanism is in place. Pushing this
branch does not authorize merging to `main`, dispatching the legacy workflow,
or enabling deploy. The registration/merge is a separate approved step; this
work does not modify `main`. With the new opt-in absent/`false`, that future
merge builds/pushes images but skips the deploy job. In Actions -> Production
Release -> Run workflow, select `main`, check `force_rebuild_all`, and leave
`deploy` unchecked. Verify eight Build jobs succeed and both `authorize` and
`deploy` are skipped for that manual run. Package visibility stays unchanged.
Never dispatch the currently registered legacy workflow as a substitute.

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
5. The release runs the same CI checks again on the exact `main` commit before
   any image build. The workflow then sums compressed image manifests and
   pulls the digest-pinned images on the runner to measure uncompressed size,
   reserves compressed plus uncompressed size and 2 GiB operating headroom,
   with a 4 GiB minimum before pull. After pull, only the fixed 2 GiB operating
   reserve is checked, not the pre-pull image budget a second time. The
   current and rollback images are already accounted for in the host's used
   space reported by `df`.
6. SSM downloads only the release script and image overlay from the exact commit
   SHA. The host script verifies current health, recent fatal patterns, HTTPS,
   disk, and the merged Compose config before pulling.
7. If the post-pull reserve is below 2 GiB, the transaction fails and restores
   the preceding release using local images. It pulls and recreates only changed services that were already running,
   waits for container health, then checks internal Nginx and public HTTPS.
8. Before mutation it journals the last committed image manifest, Compose
   bundle and running-service set. On failure it restores that snapshot and
   rechecks dependencies, logs and HTTPS. A 25-minute SSM execution timeout
   terminates a stuck command; if the host loses power or connectivity before
   the trap can run, the next deploy/rollback first restores the journaled
   release and then clears the in-progress marker.

The before-pull gate is `ceil((compressed + uncompressed) / MiB) + 2048`,
with the workflow's 4096 MiB minimum. The after-pull gate is exactly 2048 MiB.
For example, an 8192 MiB before-pull budget followed by 3000 MiB free after
pull is valid; 2000 MiB after pull fails and invokes rollback. Automatic
rollback does not rerun the image-download disk budget; it uses retained local
images. Manual rollback requires only the 2048 MiB operating reserve. If disk
exhaustion prevents even recovery metadata/container creation, the journal is
retained and operator intervention is required. Rollback cannot guarantee
recovery on a completely full or unavailable filesystem.

Verification uses `scripts/tests/test_deploy_contract.sh`: sufficient budget
before pull, below-budget rejection before pull without container changes,
remaining space below the original budget but above 2 GiB after pull, and
post-pull space below 2 GiB triggering rollback, plus recreate and HTTPS
failure recovery. The tests use fake Docker and
disk readings; they do not demonstrate EC2 capacity or live registry access.

After interruption recovery, current/previous both point to the recovered
release to avoid mixed metadata from a partially committed transaction. Older
rollback history requires operator review. A timeout/disconnected command is
an unknown outcome until its SSM status and host journal have been inspected;
do not rerun blindly. A hard power loss cannot run a shell trap: recovery occurs
on the next explicit deploy/rollback invocation, not automatically on boot.

Production deployment concurrency is one and never cancels an in-progress
release. CI runs on `dev` never obtains AWS credentials.

## 8. Manual rollback

From an approved SSM session or Run Command:

```bash
cd /home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language
sudo ./scripts/deploy.sh --rollback \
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

Keep runtime `.env`, approved overlay selection in `/etc/skinsyntax/deploy.conf`,
and legacy source/config bind files unchanged during a release and rollback
drill. Those host-managed inputs are not a versioned secret/config snapshot.
The initial legacy rollback also needs the original local image tags and
reviewed source checkout; bootstrap alone does not freeze that checkout.

After rollback, open an incident PR. Do not force-push `main`. Either revert the
bad commit through a PR or fix forward through a new reviewed PR.

## 9. Image and log retention

- EC2 keeps current and previous image manifests. After a successful release,
  the deploy script removes only exact `ghcr.io/*/skinsyntax-*` tags that appear
  in neither manifest and are referenced by no container. It never calls a
  Docker prune command and Docker refuses removal of an in-use image.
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
- AWS admin supplies region, instance ID, OIDC role, instance profile, and an
  online SSM managed node.
- Operator provides the fresh disk/image/cache/volume/container/log audit.
- Build-only run creates all eight first GHCR images and package visibility is
  chosen.
- Host bootstrap manifests are reviewed and a manual rollback drill passes.
- GitHub `production` environment variables and reviewer are configured.
- Current production failures are resolved; do not deploy while a gate fails.
