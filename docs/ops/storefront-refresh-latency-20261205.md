# Storefront refresh latency and notice

Baseline: main b5a8e2a, isolated branch perf/storefront-refresh-notice-20261205. Persistent user authorization covers main integration and rollout. No provider migration, instance resize, data/schema change or real-account mutation is included.

## Notice and fresh-data scheduling

Saved-page refresh previously awaited service-worker registration, sync acknowledgement (up to 15 s) and saved-history enumeration (another acknowledgement) before fetching fresh HTML. A cached navigation also waited for the entire background-write queue. The new browser regression reproduces a missing fresh request when registration/acknowledgements never finish; the new worker regression reproduces navigation blocked behind a delayed save.

Start fresh fetch immediately from a context-validated saved view; worker update/sync remains in the background, history enumeration occurs only when options open. Existing complete cache entries can be read during a background save, with epoch/purge/current-context checks after all async reads. Concurrent invalidation still wins. The latter race also failed on the old implementation and now has a negative regression.

Replace the full-width sticky banner with a fixed compact notice that does not move content. Ordinary refresh is quiet for 1200 ms; offline/error status remains visible. Retry, saved history, timestamp and cache removal remain in options. Old stored stylesheet links are upgraded at render time; client/worker v5, notice CSS v3, static cache v24. Wide/narrow browser screenshots and no-layout-shift checks pass.

## Server and application checks

Short production samples: 2 vCPUs, 7776 MiB RAM, 1788 MiB available, 1.8 GiB disk free (94% used), load average 0.63. CPU idle 70–86% across vmstat samples; Neo4j separately spikes to 178.67% in a container sample. This is capacity evidence, not a sustained-utilization conclusion. Warm HTTP from the host through the real TLS edge: home first byte 48–62 ms, complete 91–116 ms; a static JS file 58 ms.

Native-network Chrome, unsigned, SW blocked, fresh context per route, no per-resource routing interception: home first TTFB 1512 ms including 832 ms DNS and 477 ms connection; repeat TTFB 221 ms / DOM ready 792 ms. Catalog repeat TTFB 196 ms / DOM ready 511 ms; public goiy repeat 233 / 672 ms. Initial instrumented-routing measurements were slower and are not used as native latency estimates. These are samples, not percentiles or signed-in latency guarantees.

Read-only CLI profiling with an isolated Redis namespace: public goiy 3534 ms, 2866 ms in four Mongo commands, zero blocked Mongo mutations. Home cold roughly 4.5 s; repeat 78 ms / zero Mongo commands. Rendering/chatbot work is much smaller than cold data reads in these samples.

One existing user's goiy navigation exposed 44.7 s TTFB (timing metadata only). A synthetic catalog-only routine benchmark, using no account identity, reproduces 48.27 s then 46.55 s: 1348 candidates, 28 results; candidate loading 47.91/46.18 s, scoring 356/365 ms, zero Mongo mutations. Mode is Atlas. This isolates the slow cold candidate frame and proves that repeating the same model call was not reusing it.

The catalog producer lease expired after 15 s, so the token-checked commit correctly refused to persist a 48 s producer. Background refresh had the same issue with its 45 s lease. Set both bounded safety leases to 120 s, retain compare-and-set/invalidation/new-owner protection and immediate release after completion. Data freshness/TTL and the maximum waiter budget are unchanged. Five fake-clock regressions cover 48 s producer reuse, 60 s refresh, release, invalidation and replacement ownership; the producer reuse failed before this fix. Nine existing lease checks pass. A crashed producer can leave its lease until the longer bound, but waiters retain their existing bounded fallback to authoritative reads.

## Local machine check

Observed Windows host: i7-12700H, 20 logical processors, 15.7 GiB usable RAM / 3.3 GiB free; instantaneous CPU load 0%. C: has 2.76 GiB free and D: 21.1 GiB. This does not establish that the machine is the bottleneck. No HTTP listener was found at 80/443/8000/8080/8081/9000, so an actual localhost versus production comparison is NOT RUN. No user files/processes or global DNS settings were changed.

## Verification and release

GitNexus narrow impacts for preview/start/read/render/Redis lease methods return LOW, with stale-index/lower-bound limitations; manual review covers both profiles, all three workers, public catalog callers and private replay boundaries. Run detect_changes and diff checks before commit. Dedicated new regressions fail before fixes and pass after; retain account/offline/race regression coverage before rollout. Verify actual Redis candidate reuse against staged/pinned CacheService before claiming the long producer is fixed on production. First computation still has its cold Atlas cost; caching does not eliminate it.
