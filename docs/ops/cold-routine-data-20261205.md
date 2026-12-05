# Cold routine catalogue reads

Baseline main f2a0f424ddf4c2e4b9ed836daf91a1fed5584b4b; isolated branch perf/cold-routine-data-20261205. Existing user authorization covers source fixes, main integration and production rollout. No provider change, paid capacity increase or authoritative catalogue mutation is planned.

## Diagnosis and acceptance

Read-only synthetic profile, 1348 scored candidates and 28 results, separate empty Redis namespace per run: baseline 48415.08 ms, repeat with another empty namespace 48397.11 ms. Explicit zlib connection 48658.31 ms, identical full result hash. These are model timings, not browser page-load measurements. No real account is loaded; zero blocked Mongo writes. Explain of the exact model pipeline: 54 ms server execution, 2853 documents examined, 1353 returned; wall 224.94 ms. Most latency is receiving 4206373 BSON bytes in seven batches, not ranking (~0.4 s) or server execution. Host/container qdiscs show no explicit rate limiter; receiver autotuning is enabled. Atlas tier/quota throttling is not yet verified.

Acceptance: materially reduce a genuinely empty-namespace model run, preserve full eligible pool, original data/order, budget semantics, ranking and ingredient safety, and verify fresh PHP-process Redis reuse. Do not report warming alone as cold-read improvement.

## Stages and alternatives

1. Measure exact pipeline, payload and connection behavior using opt-in read-only probes.
2. Compare minimal transport/data-query changes; reject anything changing scores or safety. Field deduplication alone has limited potential: description unique 924102/1371469 bytes, full ingredients 596791/1095451, key ingredients 128413/281480, instructions 263519/425089. Do not drop these scoring inputs.
3. Add focused equivalence and regression coverage, inspect graph changes, run meaningful tests.
4. Merge and deploy pinned source with existing rollback helper; measure actual cold path and new-process warm reuse before completion claims.

GitNexus index refreshed at f2a0f42 (2656 files). Upstream fetchCandidateProducts impact HIGH: direct fetchRoutineCandidateProducts/recommendFromPost; affected HomeController recommendation, chatbot and recommendation form flows. Warning given before edits. Preserve those contracts. Graph process discovery has truncation limits, so manual caller checks supplement it.

## Decision and measured candidate

COMBINE: keep the complete scoring corpus, scoring rules, public-data cache and all primary commerce paths; route only the large routine catalogue aggregate through a causally fenced secondary-preferred read. A tiny primary/local ID read captures the latest applied operation time, including recent w:1 edits; the same causal session's majority aggregate sends afterClusterTime. This is a lower freshness bound, not permission to use a 90-second-old snapshot: maxStalenessSeconds is only an additional server-selection constraint. Bound replica server work/wait to 2000 ms; on replica failure discard any partial cursor and retry the complete original aggregate on primary. Missing timestamps and standalone Mongo retain primary reads. Primary anchor errors propagate. Materialize the cursor before closing its session. No transaction or new collection/index is introduced.

The test-only read guard gains a session factory but still refuses manager escape and every existing write/DDL/nested pipeline operation. Its broad class impact is CRITICAL in the graph; warning given before this narrow additive test change. Production db.php, authentication, payment and stock-write routing are unchanged. Lookup/leaf method impacts LOW; reduce metadata projection to the four fields actually consumed and batch round-trips without changing the candidate filter or row limit.

Controlled same-catalog observations, no catalogue generation change (0 -> 0), exact full result SHA-256 7d76284256ede50e9298fc5ffeacd19a40ce5c290504582665b9d84091ac7273 throughout:

- primary baseline 48415.08 / 48397.11 ms; zlib 48658.31, snappy/zstd/zlib negotiation 48343.65 (reject compression as the fix).
- unfenced diagnostic secondary 3234.31 ms (diagnosis only, not shipped).
- fenced 200-row candidate 3691.47 ms; final 500-row candidate 3437.61 ms, all four public cache misses, 1348 scored / 28 returned, zero Mongo writes.
- final candidate monitoring confirms actual aggregate contains session, majority and afterClusterTime. Primary's large-data path is slow in these samples; Atlas tier/quota/physical-network cause remains unverified. Do not infer an AWS or client-device bottleneck.
- Separate PHP process reused the 200-row candidate frame in 1187.34 ms, two Redis hits / zero misses or writes. Final-version warm and deployed results still need recording.

Final isolated 500-row cold trials: 3437.61, 3212.58, 3274.44 ms, each four misses / four writes / zero hits. All retain the same digest, generation and counts; every aggregate sends the majority causal fence. A new PHP process reuses the final frame in 1137.92 ms, two hits / zero misses or writes. This is roughly a 93% reduction of this measured cold model path, not a whole-site browser percentile.

## Regression evidence

The real-model routing regression fails against the extracted f2a0f42 model (expected exit 255 at the fenced-path assertion), then passes against the candidate. Fourteen read-routing/model checks cover primary timestamp anchor, majority/session ordering, bounded lag wait, partial-cursor rejection, missing timestamp, primary failure propagation, standalone fallback, unchanged budget/facial filter/cap and cache reuse. Existing 22 read-only boundary checks still pass; no manager/writable collection is exposed by the new test-session factory.

Six changed PHP files pass php -l. Twelve focused PHP suites pass: routing/model 14, read boundary 22, routine fingerprint 10 inputs, producer lease 5, refresh 9, explanation 24, step-card rendering 37, conflict safety 15, routine taxonomy 10, catalogue filter 35, chatbot catalogue 9, catalogue invalidation events 19. git diff --check passes. Refreshed graph detection after staging all seven files reports 36 changed symbols / three affected processes, medium risk, with no partial/truncated result. Index-wide process-discovery limits above still apply. CI, rollout and deployed browser verification remain release gates.

## Replica connection failure check

PR34 merged as abc9531 after successful CI and deployed from /opt/skinsyntax-source-releases/abc9531f9688d76be9ac71f962b97e17f4638692-20261204; six HTTP completion checks returned 200, unchanged images/environment/unrelated services. An additional negative check then exposed a connection-error edge: the normal collection guard could trip the global primary breaker for a replica timeout and thereby block primary fallback. This new test fails against abc9531. Select only the replica aggregate's collection directly from the underlying database, while retaining the normal application guard on the primary anchor and fallback. The diagnostic database still supplies a read-only guarded collection. No global breaker reset or primary-failure suppression is added.

Narrow helper impact lookup returns UNKNOWN/not-found; manual review confirms one production caller, the routine aggregate already covered above, plus the new tests. This is unresolved graph coverage, not an unused symbol. Re-run staged change detection and the 15 routing/model checks including replica timeout isolation before the follow-up release.
