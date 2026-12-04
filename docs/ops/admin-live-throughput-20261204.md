# Admin database throughput follow-up — 2026-12-04

## Scope and verified baseline

The first admin performance patch, PR #16, was merged as `1204e584e17ae58b6f7075db3647dabcbc6a18ac`. Its production rollout receipt and active service mounts were verified through the user-authorized AWS Session Manager session. The receipt reports completed deployment, unchanged image IDs/runtime environment, and unchanged unrelated containers. This supersedes the pre-deployment limitation in `admin-login-performance-20261204.md`.

An existing authorized admin browser session exposed a remaining server bottleneck. Single production navigation samples (not medians):

| Route | HTML TTFB | Video requests | Image requests |
| --- | ---: | ---: | ---: |
| admin_dashboard | 17,123ms | 0 | 6 |
| admin_orders | 28,096ms | 0 | 0 |
| admin_sp | 4,448ms | 0 | 20 |
| admin_categories | 2,367ms | 0 | 0 |

Cached product images completed in roughly 10ms in these samples. Image/video transfer does not explain the measured wait for HTML, especially the order page with no media requests.

A read-only production CLI profile printed aggregate command timing/response sizes only, without documents or configuration values. History analytics transferred 2,364 order records in about 8 seconds; product status transferred 2,853 products in about 3.5 seconds; the low-stock fallback transferred 232KB in about 2.8 seconds. Recent products fetched 74KB for five rendered rows. This establishes expensive database reads; it does not establish an Atlas tier limit or its underlying network cause. Negotiated compression was investigated read-only and did not improve timings, so no runtime configuration change is included.

## Changes and compatibility

- Unfiltered admin/staff order pages apply skip/limit in MongoDB before customer/line hydration. Totals and pending counts come from grouped raw statuses using the existing PHP normalizer. The export method still returns all records. Keyword/status filtering retains its previous full-list behavior to preserve legacy cross-customer matching.
- Product status groups identical raw status/stock tuples on MongoDB, then uses the existing PHP priority/casting rules with weighted counts. This avoids transferring thousands of repeated records without rewriting legacy business rules in MongoDB expressions.
- Low-stock/recent-product projections select only fields consumed by their existing renderers. Low-stock fields remain intersected with the original projection to preserve its legacy behavior.
- History analytics use short transfer keys and restore the original field names, values, types and missing fields before the existing payment/revenue/date logic runs. There is no shared cross-request cache or stale-data window.
- The browser regression now navigates the real product route `admin_sp`; the former `admin_products` URL was a fallback route and did not prove the product page check.

Decision: KEEP CURRENT business/auth/payment rules; optimize the read boundary. No schema, index, data, environment or media changes.

## Executed checks

- PASS: PHP syntax for changed application/test files; JavaScript syntax; `git diff --check`.
- PASS: existing PHP checks: 9 analytics, 7 statistics/test-account, 57 AccountAccess assertions, 24 throttle, 6 last-used-method and 383 admin contracts. AccountAccess emits its existing array-to-string warning in an invalid-type negative case.
- PASS: `docker exec skinsyntax-admin-throughput-web php tests/integration/AdminThroughputTest.php`: 36 comparisons against the mounted previous release, on a unique disposable local MongoDB database. Covers legacy status/stock values and field precedence, revenue/monthly totals, recent/low-stock products, exact export parity, 25 page/filter/empty/out-of-range cases, typed/missing/orphan customer IDs, and a monitored Mongo find with skip=50/limit=50. Test cleanup drops only its newly created database on the guarded local fixture server.
- PASS: existing real-Mongo dashboard/chat/notification parity and edge cases, plus full authenticated dashboard rendering. Commands remain 20 versus 40 on the original pre-PR16 page; this follow-up targets transfer volume rather than claiming another command-count reduction.
- PASS: `ADMIN_PERF_BASE=http://127.0.0.1:18121 ADMIN_PERF_BEFORE_BASE=http://127.0.0.1:18119 node e2e/admin-login-performance.playwright.cjs` with the installed Playwright module: 15 browser/HTTP checks at 1440px/390px, including real login, charts, local fonts, actual product route, cart merge and role denial. Warm local dashboard medians were 25.47ms before /32.52ms after (7 samples); this local environment does not reproduce the production transfer bottleneck and is not evidence of a production speedup.
- PASS: targeted Chrome checks of both admin/staff order routes at 390px cover real authenticated rendering, status/keyword filters and page clamping.

GitNexus impact was run before application edits. Some targets returned CRITICAL through broad/dynamic shared flows; this was reported and consumers were inspected directly (admin/staff dashboard, reports, orders, exports and notifications). UNKNOWN targets were followed with exact source searches. Reindexing this worktree succeeded (32,544 nodes); final staged detect-changes reports CRITICAL shared-flow impact (7 files/27 symbols/22 flows, exit 0). Full-index flow enumeration has documented coverage limits, and pager removal shifted indexed controller lines; graph output complements the exact before/after integration checks, not proof of every dynamic path. The removed private controller pager had no remaining references after both callers moved to the model.

## Delivery limits

Broad order searches/exports still fetch all matching legacy data. Reports without a date range still read historical orders. Production POST login timing was not measured using a real account password; local browser login is verified, and production navigation to the redirect destination is measured separately.

## Dashboard aggregation follow-up

PR #17 was merged as `a8e6d9f8e8e0188e0a175510675fa1a2ef698360` and deployed to PHP only, with unchanged images/env/data mounts and other services. The active three PHP file hashes match main. Unfiltered order TTFB improved from the earlier 28,096ms sample to 3,529/3,811/3,229ms. Dashboard samples were still 9,321/10,589ms. A read-only profile identified summary history at 5,190ms and low-stock cards at 2,655ms; product-status grouping now took 121ms. These are sequential samples, not a controlled benchmark.

A further read-only production experiment grouped 2,364 historical orders into 34 raw states, transferring 25,123 bytes in 973ms. The next patch applies this approach to summary/operations: Mongo groups the original raw state fields and retains individual amounts; PHP still classifies states and casts/sums each amount. Only pending orders need their individual dates for overdue counts. This preserves the different legacy payment fallback rules used by revenue and operations.

Daily sales and top-product charts now prefilter unambiguous date values before transfer. The original PHP date parser and revenue checks remain final. BSON dates use the Vietnam timezone bounds; ordinary ISO dates on days 1-28 can be pruned by exact range. Days 29-31, malformed/ambiguous strings and other types pass through to PHP, preserving leap days, overflow dates, whitespace and field priority. Full-history report/export paths retain their original coverage.

Low-stock selection now reads inventory/IDs first, with exactly the old filter/sort/limits/field coverage. It fetches labels/images only for selected cards by Mongo `_id`, preserving selection order and duplicate product-ID behavior. The main request's state remains local; no cross-request cache was added.

Executed Mongo comparisons increased to 52: additional date-boundary/timezone/leap/invalid/overflow/max-year cases, weighted operations at 1/24/168 hours, and a low-stock fallback with absent inventory and large image fields. All pass against the previous release. Summary response bytes fell 46,308 -> 6,793 in that fixture; low-stock fallback response bytes fell 2,323,868 -> 4,958 with identical returned cards. The existing real-page harness renders the authenticated dashboard (23 commands vs 40 before PR16); extra bounded queries replace bulk transfer. All 486 existing PHP checks/assertions pass again. All 15 browser/HTTP checks and both admin/staff order browser checks pass again at their documented viewports. Reindexing succeeded (32,560 nodes); impact resolves the summary/operations/chart callers in admin/staff dashboards, reports and exports. Final detect-changes reports CRITICAL with overbroad property arcs into unrelated flows; it is not an all-clear, and the existing graph coverage caveats still apply. Production timing is measured only after rollout.

The optional AI campaign notification poll returned HTTP 502 in production. A direct read-only probe completed in 705ms, so it did not explain the measured 9-10s dashboard wait. Its backend availability is separate from this read-throughput change. The first patch already releases its PHP session lock before the upstream request.
