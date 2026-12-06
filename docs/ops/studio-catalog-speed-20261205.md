# Studio and media management reads

Baseline main/deployed: `79015afdeb5d82301c576d03ff8fc1bd419e7c00`.
Production measurements: Studio page TTFB 31,294 ms; catalog metadata alone 17,885 ms;
Live product picker 8,532 ms; manageable video list 11,248 ms. These are single
read-only samples, not percentiles. Worker/API/renderer/council now report overall
health `ok`, with three workers and control/media/broadcast queues registered.

Changes preserve data and permissions:

- Remove an unused full 100-product preload from the Studio shell. The shell's
  actual product selection uses its existing JSON APIs. Keep only rendered fields
  in the product-video page's seed product query.
- Reuse the conservative analytics date prefilter for Studio 7/30-day sales counts;
  retain its own PHP status/payment/date rules. A read-only model accessor exposes
  analytics rows internally; no HTTP route or authorization changes are involved.
- Cache the existing Live picker output for 60 seconds through ProductQueryCache.
  Database and limit are part of its key; existing product/catalog invalidation
  clears it immediately. No hidden-product list is exposed to a new HTTP consumer.
- Load only consumed publication fields for video management and trim gallery
  strings to their first image on MongoDB, matching the card's existing image rule.

Checks: PHP admin contracts 383/383; Studio proxy contracts 145/145; real Mongo
AdminThroughput comparison passes; video-list exact parity includes a 130 KB unused
gallery suffix; StudioCatalogReadTest compares four date ranges against the prior
controller and proves picker cache reuse plus invalidation. PHP syntax and diff
checks pass. Browser checks cover 1440/390 px with local fixture accounts.

GitNexus impact attempted before edits: dynamic methods largely UNKNOWN; index
ambiguous with CRITICAL candidates. Manual callers and view field use were checked.
detect-changes ran and reports critical impact (612 flows); index coverage is partial.
Production timing and smoke checks remain required after this release.

Existing AI job totals: 264 READY, 140 FAILED, 23 AUTO_REPAIR_EXHAUSTED, one
AWAITING_APPROVAL at the observed time. Workers are enabled; cancelled/failed/manual
approval states are not silently rewritten or manufactured as successful jobs.
