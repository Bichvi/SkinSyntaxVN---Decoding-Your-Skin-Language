# Fresh data latency, 2026-12-05

Scope: reduce first-visit and fresh HTML/data latency across the deployed PHP site, keeping authorization, product visibility, inventory, ranking and transaction validation unchanged. Existing offline previews are not evidence of fresh-data performance.

Baseline: main `0bc596874fa3adffb6195ab4e9dc54af7e2e9273`, isolated branch `perf/fresh-data-latency-20261205`; production source matches the previous release receipt. Persistent user authorization covers main integration and deployment.

## Plan and completion criteria

1. Measure clean Chrome contexts with service workers blocked and profile the actual public entry point. Log timings, query counts and field names only. No credentials, query identities or document contents.
2. Remove measured redundant queries and cache fragmentation; optimize expensive cold reads when equivalent behavior can be verified. Shared display caches must invalidate on writes and degrade to authoritative reads if cache is unavailable.
3. Run syntax, relevant existing regression and negative/cache-boundary checks; compare production before/after with the same browser conditions. Check wide/narrow layouts if assets change.
4. Review graph changes and diff, publish PR, verify CI, merge main and deploy through the pinned-source rollback-capable operator. Verify public routes, authenticated admin and fresh-data measurements after deployment.

Success requires a measured reduction, passing affected contracts and a verified live release. Zero latency is not a realistic network guarantee.

## Initial measurements

Clean Chrome, guest, 1440x950, service workers blocked, separate context per route, same host/network; single samples, not percentiles:

| Route | TTFB ms | DOM content loaded ms |
| --- | ---: | ---: |
| home | 633 | 2025 |
| tatca | 2375 | 3596 |
| chitiet, product 506 | 2463 | 3616 |
| goiy | 3549 | 4807 |

Artifact outside git: `D:/xampp/htdocs/fe/.tmp/fresh-network-before.json`.

Actual CLI entry point with an isolated Redis namespace and read-only Mongo facade: cold tatca 3951 ms, 10 Mongo commands / 3209 ms; repeat 712 ms, one Mongo command / 100 ms. CLI includes a new driver connection and is not equivalent to persistent FPM timing. The remaining warm query is CMS navigation; empty published results are read every request. Cold facets run twice because listing's empty plural controls differ from header `[]` in the cache key. A second cold sample: 3914 ms, product batch 24 rows / 128037 encoded reply bytes / 1540 ms, mostly image URL fields. Further explain evidence is required before choosing a query optimization.

## Impact and verification constraints

GitNexus index is three commits behind and has ambiguous/corrupt candidate paths. ContentArticle reports CRITICAL, publicTopics and catalogFacets UNKNOWN; explicit user warning was issued before edits. Manual callers include shared header, HomeController public CMS routes and QuanTriController CMS writes. SanPham pagination callers include customer listing/search and admin, so public-only changes must preserve admin full documents. Reindex/detect is required before commit; unresolved graph output must be recorded honestly.

Local Docker and existing local PHP fixture servers time out. PHP fixtures without external services can run through the existing vendor library. The production MongoDB library is 2.4 with strict signatures; the old read-only profiler cannot load under it. Repairing this test-only facade is necessary for reproducible protected profiling; mutation/driver escapes must stay blocked.

## Results

Implemented a dedicated card projection for catalog pages, applied after ranking/limit for keyword search; all legacy stock aliases and image candidates remain. Admin/detail/recommendation projections are unchanged. Normalized empty plural facet controls so listing and header share one producer. CMS menu presence/topics (including empty/false) now use Redis with 30 s freshness and 120 s background refresh window; model save, transition and category edits invalidate immediately, including in-flight leases. Article bodies and authorization are never cached by this change. Out-of-band/scheduled CMS changes can take the bounded refresh window to reach menu labels, while article routes retain live publication checks.

Local PASS: 121 assertions across navigation caching, card projection, read-only driver boundary, facet cache key, SearchRankingTest, ContentCmsDomainTest and ContentCmsSecurityTest. Regression for plural controls failed before the fix and passed after. PHP syntax checks passed on changed tracked files; new files are also executed by the suites. ProductQueryCache U1–U9 passed; its Mongo integration is BLOCKED because localhost MongoDB is unavailable. No test uses production mutations.

Explain evidence: latest/popular product reads examine 24 index keys / 24 documents and report 0 ms execution, while remote request elapsed is 130–140 ms even with ID-only projection. Network/payload latency is significant. A wire-compression A/B (zlib) did not improve the 24-product batch and was not adopted. Direct card projection reduced reply from about 128 KB to 105 KB and repeated batch read from about 1540 ms to 1316 ms in diagnostic samples; full-page comparison remains pending. Keep all image candidates to preserve image quality and fallbacks.

Additional authenticated fresh HTML measurements revealed a material remaining hotspot: staff_dashboard 5244 ms, admin_reports 13843 ms, staff_reviews 3333 ms (same authenticated browser, cache disabled, X-SS-Revalidate: 1). Read-only model timing isolated reports: dashboard summary 1235 ms, revenue/month 4322 ms, top-products 5879 ms. This justifies extending the same performance work to reports before release.

Reports now hydrate names only after choosing the requested top 8/30 products and transfer order-line values with compact aliases. Per-line PHP quantity/amount casts and sorting remain unchanged. Staff/report snapshots retain their per-account/role/filter keys and fresh TTLs, with a 120 s bounded refresh window for ordinary navigation. Explicit browser X-SS-Revalidate: 1 requests compute updated data when stale; saved-view speed must not be reported as fresh-data speed. Exports continue bypassing snapshots.

Additional PASS: seven private snapshot boundary/background/explicit-refresh checks, four top-product projection/casting/export checks, nine existing dashboard analytics assertions. GitNexus retry with one parser worker completed successfully at 98937b7; full structured review of subsequent changes returned 11 symbols / 10 processes / HIGH, with no partial/truncated result. Manual review covers read snapshots after guards, exports and report callers.

The 45 s refresh lease also persisted after a successful refresh, blocking subsequent 15/30 s refreshes. Added token-checked lease release in `finally`, preserving the replacement worker's lease. HomeCacheRefreshTest reproduced the completed-owner lock leak before the fix; all nine cases pass afterward, including invalidation and replacement-owner protection. Added an opt-in Redis integration check using synthetic rows and an isolated `ssperf-operational:` namespace; it never loads DB configuration, mutates application files or calls model invalidation. Its execution awaits the deployed runtime.

Read-only production A/B of staged models (before cutover) confirmed identical summary, monthly revenue, top-products and catalog values. Top-product phase improved from 5858 to 1845 ms. The unchanged monthly scan remained about 4.3 s, so a further conservative prefilter now reuses observed raw completed states from the existing summary grouping and keeps the original PHP payment/date/casting checks. Month and product reports share the resulting request snapshot; valid date ranges keep their existing conservative Mongo prefilter. Five dedicated fixtures cover legacy state spellings, unpaid QR, amount casts, invalid dates, bounds and memoization. Browser fresh URL markers are also honored, since the saved-preview client uses URL parameters rather than a header.

Production cutover and clean-browser after measurements pending.
