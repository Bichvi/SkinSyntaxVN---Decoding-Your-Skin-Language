# Live Recording repair and release procedure

## Scope and source decision

Prepared on 2026-12-02. Production was audited through AWS Session Manager.
The runtime uses PHP 8.2.36 and the files under /var/www/html/app.
The source checkout is /home/ubuntu/SkinSyntaxVN---Decoding-Your-Skin-Language.
Its .env is bind-mounted read-only at /var/www/.env.

EC2 main was 490e7c7ebfdf78784c76c6b2365e7cd965ee31c7 with 24 dirty tracked
entries and 19 untracked entries. GitHub main was c731711629a8184e7aee0db18734d632b21ea740,
308 commits ahead with no EC2-only commits. Container/host hashes agreed for
config.php, LiveKitEgressService.php and LiveController.php. This describes the
audited point in time, not a release baseline that may overwrite current work.

The development checkout is chore/production-cicd at f81acd7718f44b235f3784fd75afe89b4a544294.
Before this patch, its LiveKitConfig.php, LiveKitEgressService.php and LiveController.php
matched the files read from GitHub c7317116. KEEP CURRENT for these development
flows, ADD validation and read-only authentication gates. Retain existing legacy
replay lookup and storage_target identity checks. Never apply the 308-commit
range as part of this repair. The production baseline lacks dedicated storage
selection and newer controller/browser/model contracts.

GitNexus class analysis reported CRITICAL and partial enrichment. Narrow method
lookups were UNKNOWN. Manual call-site inspection found LiveController start,
reconcile, browser upload, status and playback paths and QuanTriController replay
checks. This graph result is incomplete evidence, not a clean impact PASS.

## Observed production blockers

All six LIVE_RECORDING_R2_* variables were EMPTY in the mounted file and ss_env.
LIVE_RECORDING_PLAYBACK_SECRET was SET. Legacy R2_* was SET but selected a different
bucket, and its endpoint failed the canonical/account match checks. An object
HEAD through the production service failed with malformed URL before HTTP.
LIVEKIT_API_KEY, LIVEKIT_API_SECRET and LIVEKIT_URL were SET, but ListEgress
returned HTTP 401. The Egress webhook URL and both dedicated signing overrides
were EMPTY. A SET value alone is insufficient to verify authentication.

## Environment contract

Configure these in a separately approved, secret-preserving operation.
Use existing valid credentials, without issuing replacement credentials automatically.

| Variable | Requirement |
| --- | --- |
| LIVE_RECORDING_R2_ACCOUNT_ID | Required, 32 lowercase hex account ID |
| LIVE_RECORDING_R2_ENDPOINT | Empty derives endpoint from account, otherwise https://ACCOUNT.r2.cloudflarestorage.com or its eu/fedramp jurisdiction equivalent |
| LIVE_RECORDING_R2_BUCKET | Exactly skinsyntax-live-recordings |
| LIVE_RECORDING_R2_ACCESS_KEY_ID | Existing bucket-scoped S3 access key, 32 lowercase hex |
| LIVE_RECORDING_R2_SECRET_ACCESS_KEY | Matching secret, 64 lowercase hex |
| LIVE_RECORDING_R2_REGION | auto, empty defaults to auto |
| LIVE_RECORDING_PLAYBACK_SECRET | Keep existing value stable |
| LIVEKIT_URL | wss URL from the selected LiveKit project |
| LIVEKIT_API_KEY / LIVEKIT_API_SECRET | Existing matching API pair from that project |
| LIVEKIT_INTERNAL_URL | Empty or backend URL for the same instance/project |
| LIVEKIT_EGRESS_WEBHOOK_URL | https://skinsyntaxvn.app/index.php?r=api_live_egress_webhook |
| LIVEKIT_EGRESS_WEBHOOK_SIGNING_KEY / SIGNING_SECRET | Both empty use the API pair, otherwise match that pair exactly |
| LIVEKIT_WEBHOOK_API_KEY / API_SECRET | Legacy aliases, must resolve to the same API pair if used |
| LIVE_RECORDING_MODE | egress for server recording, browser only by explicit choice |
| LIVE_BROWSER_RECORDING_ENABLED | 0 unless the browser fallback and CORS were approved |

Keep R2_* for old asset and replay locations. They are never a fallback for new
recordings. Preserve old recording_storage_target values and the playback secret.
Disable the dedicated bucket's r2.dev public URL and public custom domains.
Permissions must allow HeadBucket, PutObject, HeadObject and GetObject for the
intended bucket. Only the provider can validate that a well-formed key belongs
to that account/bucket. checkRecordingReadiness performs authenticated HeadBucket
and LiveKit ListRooms before StartEgress. isStorageConfigured validates structure
and required recording settings, without a network call.

Selecting the same webhook API pair is a deliberate restriction in this repair.
It prevents a partial signing-key override silently using an unrelated secret.
Matching local values does not prove provider ownership. A successful LiveKit
read-only API probe and provider project inspection are required for acceptance.
The HTTP 401 cause remains unresolved until the existing API pair is reconciled
with the project URL. No secret or account is inferred from its string format.

## Offline validation

Run from the development repository root.

    php backend/tests/unit/live_egress_test.php
    php backend/tests/unit/LiveAudienceTest.php
    php -n backend/tests/integration/LiveRecordingOfflineTest.php
    php backend/tests/unit/live_pin_queue_test.php
    php backend/tests/unit/live_logic_test.php
    php backend/tests/unit/LiveAdminPostGuardTest.php
    node --test frontend/public/assets/js/tests/live-commerce.test.js

The integration test requires php -n and defines an in-memory cURL transport.
It never loads .env or accesses a database/network. It exercises malformed/missing
config, rejected R2/LiveKit credentials, StartEgress payload, missing object,
metadata reconciliation, signed replay, private audience and 206/416 forwarding.
The unit webhook test covers modified body/signature and previous-project keys.
These tests do not certify production upload, webhook delivery, a playable MP4
or real MongoDB persistence.

Validation on 2026-12-02 used local PHP 8.4.27. All five PHP unit scripts above
exited 0, the offline integration suite passed 34 checks and the JavaScript
suite passed 4 tests. PHP syntax and scoped git diff --check passed. Compatibility
execution on production PHP 8.2 remains a pre-release requirement. Production
configuration and provider authentication have not been repaired by these tests.

## Deployment approval and preparation

Deployment has not been executed. Obtain approval for the exact release artifact,
targeted configuration changes, PHP reload/recreation if required by opcache or
image-based mounts, and a separate short Egress test with an agreed cost limit.

1. Re-audit EC2 HEAD, dirty tracked/untracked names, existing backup directories,
   mount sources, PHP image ID, opcache settings and current Compose overrides.
   Check active rooms/recordings read-only. Schedule a window without recording.
2. Create a uniquely named recovery directory outside the checkout, accessible
   only to the operator. Archive the exact affected source files with metadata,
   relevant tracked diff, untracked files and necessary configuration using
   restricted access. Record hashes and image/Compose identities. Preserve all
   prior backups. Never print or commit the .env archive.
3. Build an explicit file manifest and review the delta against the actual EC2
   files. Include the existing dedicated-storage consumers in LiveController,
   PhienLive, QuanTriController, config.php and Studio/browser assets only where
   verified dependencies require them. The two service files alone are insufficient
   for EC2 490e7c7. Do not copy a whole controller over production customizations.
4. Reconcile each overlapping production edit in a separate staging checkout.
   Run the offline tests there and add contract checks for any adaptation.
   Require a reviewed artifact/hash manifest and a completed dry-run on the
   production PHP version before authorizing deployment.
5. Apply only approved environment keys while preserving the existing playback
   secret and legacy storage. Verify SET/EMPTY and equality predicates only.
   Docker environment entries override file values, so check both ss_env and
   effective mount/runtime. An atomic host .env replacement may leave a bind
   mount pointing at its prior inode. Assess this before choosing reload steps.
6. Apply only the reviewed artifact using the approved deployment mechanism.
   Keep recovery artifacts and the entire production working tree intact.
   Reload/recreate only the affected PHP service if required and approved.
7. Run read-only readiness from /var/www/html/app in skinsyntax-php. Log only
   the readiness code and HTTP statuses, never returned storage configuration,
   JWTs, signed URLs, raw upstream errors or request headers.
8. Check unsigned webhook rejection, old replay compatibility and website health.
   After separate Egress cost approval, run a private synthetic short session.
   Verify StartEgress ID, signed completion webhook, MP4 upload, authenticated
   HEAD and range content, persisted size/etag/duration and unchanged storage
   target, then playback with an authorized identity. A second unauthorized
   identity must receive denial even with a valid app playback signature.
   Verify expired and tampered signatures fail, Range 206 and 416 work, and
   the private bucket remains inaccessible through public domains.
9. Treat readiness failure, lost legacy playback, missing metadata or failed
   authorization as a stop condition. Record actual observations separately
   from mock test results. Retain every recovery artifact.

## Rollback

Rollback requires the deployment window's approval and its exact manifest.
First assess active recordings and pending webhooks. Keep the stable playback
secret, recording metadata, storage target, R2 objects and all databases intact.
Restore only files changed by this release from its restricted recovery set,
checking pre-release hashes. Restore only environment entries changed by this
release, preserving unrelated later changes. If the current runtime includes
dedicated-bucket recordings that the old code cannot read, retain the compatible
read path or keep the patch while disabling new recording through the reviewed
per-session setting. Do not downgrade into an unreadable state.

Restore the recorded PHP image/configuration if deployment changed it and perform
only the approved PHP reload. Verify health, permissions and representative old
and new replay paths. Do not remove MongoDB metadata, Redis/Neo4j/ChromaDB data,
Docker volumes, R2 objects, images, cache or any existing backup.

## Provider references

- [R2 S3 compatibility and account endpoint](https://developers.cloudflare.com/r2/api/s3/api/)
- [LiveKit StartEgress API](https://docs.livekit.io/reference/other/egress/api/)
- [LiveKit webhook signature and raw body verification](https://docs.livekit.io/intro/basics/rooms-participants-tracks/webhooks-events/)
