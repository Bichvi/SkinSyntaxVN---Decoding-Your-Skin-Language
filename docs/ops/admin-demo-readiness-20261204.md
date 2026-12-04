# Production admin and Syna recovery

Baseline: `d67863e24c69282dec0f2fdef451b695905b66f4`, isolated branch
`fix/production-demo-readiness-20261204`. Deployment and processing saved AI jobs
were explicitly authorized by the owner. No catalog migration or deletion is needed.

## Verified causes and decisions

- KEEP CURRENT: authentication, authorization, review ordering/filtering, exports,
  product-page purpose eligibility, existing live creation form.
- COMBINE: batch review customer/product/staff/order hydration. A fixture comparison
  preserves modern/legacy deduplication including missing, null, numeric/string,
  fractional migration IDs. Mongo commands fall from 675 to 8 for that fixture.
- ADD FEATURE: Redis snapshots for authenticated staff work (15 seconds) and
  reports (30 seconds), isolated by database, role, user and filters. Exports bypass
  snapshots. Redis already runs on the production host; reinstalling it is unnecessary.
- COMBINE: release the PHP session lock after authorization on read-only Syna health
  and video-list APIs. Limit fields transferred for video management and report lines.
- KEEP CURRENT: remove the repeated live banner action; header action and creation
  tab still open the existing form. Fix shrinking/wrapping of review list content
  so long product titles cannot push the reply badge outside its row.
- ADD FEATURE: renderer listen-host setting (local default remains loopback),
  server-appropriate connection error, and a worker image with media dependencies.

Production read-only observations before this change: staff work TTFB 37,225 ms,
reports 17,963 ms; these are individual samples, not a benchmark distribution.
API was running without workers. Renderer was healthy on its loopback but attached
to Docker's `none` network; API had no renderer URL. The source staging filter also
excluded the tracked Three.js vendor directory, explaining the reported static 404.

## Checks executed before release

- `php backend/tests/admin_usecase_contract_test.php`: 383/383.
- `php backend/tests/ai_idol_studio_proxy_test.php`: 145/145.
- `php backend/tests/unit/AdminDashboardAnalyticsTest.php`: 9/9 (earlier focused run).
- Dedicated local Mongo fixture: `AdminThroughputTest.php`: 52 checks;
  `AdminReviewBatchTest.php`: 8 output parity cases and query reduction;
  `AdminVideoListTest.php`: exact management-list parity, publications and backfill.
- Dedicated local Redis: `AdminReadCacheTest.php`: cross-request hit, BSON roundtrip,
  user/role/filter isolation, TTL and disabled-cache database fallback.
  Fixture image lacks Predis; the installed local Predis and PSR interfaces were
  copied only into that disposable container for this check.
- `python -m unittest tests.test_broadcast_lifecycle` in the existing local AI image,
  current source mounted read-only, network disabled and Mongo URI blocked: 40 tests.
- `node e2e/admin-demo-readiness.playwright.cjs`: actual local login, review badge
  bounds at 1440 and 390 px, live form navigation, staff dashboard and guest guard.
  Screenshots inspected under ignored `output/admin-demo/`.
- Changed PHP syntax, renderer `node --check`, `git diff --check`: pass.
- Impeccable changed-file detector: no findings.

GitNexus was reindexed successfully. Upstream impact reports CRITICAL and broad
cross-language edges; the user was informed. Manual caller inspection and executed
contract comparisons supplement this graph. `detect-changes --scope all --repo .`
ran successfully and reports critical impact (612 flows); its process index reports
truncation during indexing, so this is not proof of exhaustive graph coverage.

## Deployment verification still required

Pin the merged main SHA, stage a verified source archive including tracked Three.js
assets, retain private baseline Compose models and roll back on readiness/HTML
failures. Preserve production environment values and all data volumes. Reconnect
renderer only on the internal network; no new public service ports are required.
Build and import-check workers before consuming saved tasks, use separate control
and media queues with low concurrency/CPU limits, then check queue registration,
dependency health and real authenticated page/API timings. Check all public smoke
routes after deployment. A healthy worker is not evidence that every historical
video job has completed successfully; inspect aggregate task states separately.
