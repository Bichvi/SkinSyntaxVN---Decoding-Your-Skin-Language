# Admin and login performance — 2026-12-04

## Baseline and scope

- Source: `origin/main`, `7c7c1a5dcf4f97c9631dd4c5416e4b0f432be7c4`.
- Worktree: `SkinSyntaxVN-admin-perf-20261204`, branch `perf/admin-login-20261204`.
- Production: `https://skinsyntaxvn.app`. Public `admin.css` and `last-used-login.js` match main after newline normalization. No public release SHA was found; these checks do not prove the deployed backend commit.
- Anonymous admin navigation redirects to login. The existing login entry skips homepage catalog/recommendation work.
- The admin dashboard waits for summary, operations, charts, recent records, aftercare, and notification queries before rendering. Pending conversations are aggregated three times; each displayed conversation performs a customer lookup and a message count. Chart.js blocks HTML parsing on every admin page.

## Plan and acceptance criteria

1. Reproduce the existing dashboard/model workload on a dedicated local MongoDB fixture; save results and command counts.
2. Reuse pending chat results during a read request, batch customer lookups, and calculate unanswered message counts in the grouping query. Preserve filters, ordering, limits, identity types, and null/missing sender behavior; invalidate after chat writes.
3. Restrict analytics order reads to fields consumed by the reports. Keep revenue, payment-state, date fallback, and status normalization rules unchanged.
4. Load Chart.js with `defer` only for admin dashboard, staff dashboard, and reports; verify charts still initialize after the deferred dependency.
5. Dispatch password-login POSTs after canonical session validation but before unrelated controllers are loaded. Preserve the same AuthController and AccountCartBridge shutdown merge in all three entrypoints.
6. Compare fixture results and database command counts, run analytics/auth/RBAC regression checks, and exercise real fixture login/admin pages on desktop and mobile. Check slow chart delivery does not block rendering and pages without charts do not request Chart.js.
7. Follow-up: combine seven count commands and four notice commands with MongoDB `$unionWith`, preserving each filter/limit and explicitly sorting notice results after the union. Use the existing local Quicksand files instead of blocking on a Google Fonts stylesheet.
8. Follow-up: release the PHP session lock after the admin guard on the read-only AI bell poll, before its potentially 30-second upstream request. Reproduce lock contention with concurrent processes and a slow local upstream.

## Decisions

- KEEP CURRENT: password verification, canonical account validation, lock/version revocation, rate limiting, roles, payment rules, and private-page cache policy.
- COMBINE: existing batch customer lookup with chat grouping. Use instance memory only during reads; no Redis TTL or cross-request authentication cache.
- No schema/index migration, production writes, deployment, or unrelated frontend redesign is part of this patch.

## Verification

### Source and production checks

PASS: fetched `origin/main` and created a separate worktree from the exact SHA above. Read-only HTTPS checks confirmed the anonymous admin redirect and public asset parity. No production credentials or database connections were used. No push or deployment was performed.

### Admin data workload

PASS: `docker exec skinsyntax-admin-perf-before php tests/integration/AdminPerformanceTest.php baseline`, then `docker exec skinsyntax-admin-perf-web php tests/integration/AdminPerformanceTest.php verify`.

The baseline container mounts the original main versions of QuanTri, the public entrypoint, and the admin header; both containers use the same dedicated local fixture database and dependencies. The seed command is `php tests/integration/AdminPerformanceTest.php seed` inside the fixture container, on a fresh MongoDB container only. The script refuses other MongoDB URIs/database names and never loads `.env`.

| Workload | Before | After |
| --- | ---: | ---: |
| Dashboard data queries, excluding controller role checks and aftercare | 33 | 13 |
| Dashboard BSON reply bytes | 1,415,910 | 711,642 |
| Dashboard plus repeated pending/all conversation lists | 73 queries | 16 queries |
| Combined BSON reply bytes | 1,424,357 | 715,004 |

The first iteration reduced dashboard data commands to 22; the follow-up reduced them to 13. A full authenticated page render, including canonical session validation, role checks, low stock and aftercare, was measured separately with `AdminPagePerformanceTest.php`: 40 commands before, 20 after. This is a command-count reduction, not a claim of 50% lower production page latency.

The workload includes all existing summary/revenue/status/date logic, recent records, top products, notifications, and pending/all conversation lists. Before/after results matched exactly through canonical Extended JSON. Fixtures cover paid/unpaid QR behavior, legacy completion dates and statuses, orphaned customers, string/numeric customer IDs, and missing senders. Empty conversation lists and snapshot invalidation after both staff and customer messages passed. The baseline emits existing missing-sender warnings; the optimized code preserves the intended pending state without those warnings.

Additional real MongoDB cases passed for test-account exclusion (boolean versus string flags), missing/null/empty deletion fields, answered/deleted reviews, Q&A reply fields, mixed notification types, read/null/missing flags, per-menu ordering/limits, and a fresh unread count after marking notices read. These cases run in a uniquely named temporary database on the guarded local MongoDB server and remove that test database afterward. The existing account-statistics unit test now checks the recorded aggregate filters instead of assuming one countDocuments call per collection.

To distinguish server work from network waits, the CLI data test also supports `ADMIN_PERF_RTT_MS=25`, adding a controlled 25ms client-side wait per MongoDB command. With that **simulated** latency, the dashboard data workload measured 996.58ms before and 460.59ms after. This demonstrates the effect of reducing serial round trips; it does not measure Atlas or predict the production RTT. Corresponding artifacts use the `-rtt-25` suffix.

### Password login and authorization

PASS: `php tests/integration/LoginBootstrapTest.php baseline <entrypoint>` in the before container, then `verify <entrypoint>` in the after container, for `frontend`, `backend`, and `root`.

| Entry point | PHP files before | PHP files after |
| --- | ---: | ---: |
| frontend/public/index.php | 139 | 61 |
| backend/public/index.php | 140 | 64 |
| index.php | 133 | 61 |

Every entrypoint still produces the canonical admin session and authentication context. The auth handler, password verification, role resolution, throttling, and session regeneration are unchanged. Customer password login with a real anonymous cart also passed the browser/HTTP check: the cart survives the login shutdown merge.

PASS: existing local runners, all without production access:

- `php backend/tests/unit/AdminDashboardAnalyticsTest.php`: 9 passed.
- `php backend/tests/unit/AdminStatsTestAccountsTest.php`: 7 passed.
- `php backend/tests/unit/AccountAccessTest.php`: 57 assertions passed.
- `php backend/tests/unit/AuthThrottleTest.php`: 24 passed.
- `php backend/tests/unit/LastUsedLoginMethodTest.php`: 6 passed.
- `php backend/tests/admin_usecase_contract_test.php`: 383 passed.

### Browser and HTTP checks

PASS: `node e2e/admin-login-performance.playwright.cjs`, using the installed Playwright module via `PLAYWRIGHT_MODULE`.

15 browser/HTTP checks passed: actual admin form login on 1440px and 390px screens; content rendering while the Chart.js response is held; both charts initializing after release; local Vietnamese Quicksand loading without a Google Fonts stylesheet; no Chart.js on products; the legacy `admin` route and reports; customer login/cart merge; guest, wrong-password, locked-account and staff denial. Staff dashboard charts also initialized successfully. No JS exceptions occurred in the tested admin navigation. Desktop/mobile screenshots were inspected after the font change.

Seven measured HTTP samples per version, after one warm-up, on the local isolated fixture:

| Local HTTP median | Before | After |
| --- | ---: | ---: |
| Password login POST | 81.01 ms | 85.35 ms |
| Authenticated dashboard HTML | 64.12 ms | 72.00 ms |

These latest local samples supersede the first iteration's 89.56/68.85ms login and 74.30/41.97ms dashboard samples. Across runs, the warm localhost medians varied and did **not** establish a reliable end-to-end improvement; the fixture has very little database RTT, while union planning, password verification, host load and PHP/filesystem caches affect these small timings. Do not report the earlier sample as a guaranteed speedup. Browser third-party traffic is blocked except the existing exact-version Chart.js dependency; real login and admin requests reach the application and MongoDB.

### Concurrent session requests and slow AI polling

The admin bell calls `admin_ai_idol_campaigns` immediately on page load. `AdminAiIdolController::listCampaigns()` previously held PHP's session lock through `callFlaskAPI()`, whose timeout is 30 seconds. A slow optional AI service can therefore serialize unrelated requests from the same user. The fix closes the session immediately **after** `checkAdmin()`; the read-only proxy and response contract stay unchanged.

PASS: `node e2e/admin-notification-session.test.cjs`. The test invokes the original main controller and the patched controller with an isolated session and a deliberately two-second local upstream. A concurrent session reader waited 1,471.72ms on the original controller and 0.06ms with the patch. Session role and saved fields survived, upstream JSON stayed identical, and an anonymous caller still redirected before the upstream call. The pre-fix test failed on the expected blocking assertion before the three-line fix was applied. These are local concurrency measurements; a production AI outage was not simulated.

The test's upstream server runs only inside the dedicated fixture container and is stopped afterward. Its fixture files and fixed session names are scoped to `/tmp/skinsyntax-admin-notice-session-test` and `/tmp/admin-notice-upstream-started`.

Artifacts are local and ignored by Git: `output/admin-performance/{before,after,browser-results,http-timings}.json`, `login-*-{before,after}.json`, and desktop/mobile screenshots.

### Syntax, diff, and impact checks

PASS: `php -l` on the changed PHP application and test files; `node --check` on both new browser/concurrency scripts; `git diff --check`.

GitNexus initially returned UNKNOWN from the old index and a worker startup failure. Reindexing this exact worktree with two workers and a longer readiness timeout succeeded. Impact was then resolved: conversation lists have three direct callers and 27 upstream symbols across admin/staff notification flows (CRITICAL); the order analytics helper has six direct callers and 15 upstream symbols (MEDIUM). Password login has three indexed direct callers, with additional dynamically typed sites outside the graph's resolved coverage. All three actual entrypoints were therefore checked directly. `detect-changes --scope all --repo .` found 11 changed symbols in the application model and affected shared admin flows; it is not an all-clear for unrelated services. Full-index process enumeration also reports coverage limits, so graph output was supplemented by source inspection and the executed checks above.

Follow-up impact: summary has three resolved direct callers (LOW); notification center has eight resolved direct callers and 50 upstream symbols (CRITICAL, with dynamic-call coverage gaps). The AI controller's listCampaigns target returned UNKNOWN because the route invokes a handler through the route table. Manual inspection confirmed the GET mapping in `backend/app/routes/ai_idol.php`, the caller in `admin-ai-idol-alerts.js`, and the absence of session writes after its admin guard. No AccountAccess validation logic was changed. The index predates some follow-up line shifts, so later detect-changes output is supporting evidence rather than an exact final symbol census.

## Remaining limits and handoff

- Publication was explicitly authorized in chat on 2026-12-04: commit/push, PR, merge into main and deploy. This report records pre-deployment evidence; PR/rollout results are tracked in the delivery response.
- Authenticated production timings after deployment remain NOT RUN. Public asset parity is not proof of the backend deployment SHA.
- No index migration or cross-request cache was added. Very large order/chat histories can still require further database-side aggregation, pagination, or indexing after production query measurements.
- No changes were made to the existing dev/cart/CI worktrees. Temporary test containers use only the `skinsyntax-admin-perf` network and disposable fixture data.
- The three test containers were stopped after verification. To inspect/re-run the retained fixture: `docker start skinsyntax-admin-perf-mongo skinsyntax-admin-perf-web skinsyntax-admin-perf-before`. The network, baseline source artifacts, and fixture database are local only.

### Media investigation

Source inspection: admin product listings already paginate at 20 products. The dashboard and ordinary product list do not embed autoplay product videos; the product-video management grid uses lazy thumbnail images and populates modal posters on demand. Some ordinary product thumbnails are eager and can add transfer/decode work after HTML arrives. There is no authenticated production waterfall proving image/video payloads are the dominant delay, so this patch makes no such claim and deletes no media. The reproduced session-lock contention and the full-page query counts are stronger evidence for the login/navigation bottlenecks addressed here.
