# Admin browser snapshots and background refresh

Baseline: deployed main `e5c9f2304f1bb5d747c0e9c1a47504bfcafb622b`.
The owner requests instant previous-session content, background updates and viewing
previous data offline. Redis remains the server cache; browser Cache Storage stores
only sanitized read-only views from pages already opened by this account/session.

## Decisions

- ADD FEATURE: an allowlist of admin display pages, bounded at 16 snapshots/12 MB,
  maximum age 24 hours. No actions, exports, detail records or API responses.
- KEEP CURRENT: server authentication, account/version guard, role/route checks,
  CSRF, mutation validation and existing public storefront cache behavior.
- ADD FEATURE: opaque browser partition based on session/account/role/auth version.
  Cookie is not a credential. Logout/login changes purge the old partition; tabs
  revoke their display on account changes. Cookie Store unavailable means ordinary
  network navigation, not unverified cache replay.
- ADD FEATURE: strip forms, inputs, tokens, scripts, inline handlers and action URLs
  before persistence. Charts may be captured as display images. Cached mode has a
  clear saved-data notice, refresh button and saved-page navigation.
- COMBINE: reuse the existing service worker/static asset cache. A cached navigation
  renders the saved view immediately. Its client fetches a fresh server page in the
  background and replaces the preview only after successful identity/HTML checks.
  Fresh errors keep the saved read-only view; auth denial clears it.

## Completion criteria

1. A previously visited page renders its old data while a five-second fresh request
   is held, then shows updated server data when released.
2. Offline reload/navigation between visited pages works, with readable styling.
3. Cached payload contains no scripts/forms/CSRF tokens and cannot submit mutations.
4. Logout, account switch and server authorization failure clear private previews.
5. Never-visited pages, exports, mutations and unknown query parameters bypass cache.
6. Browser checks at 1440/390 px, unit route/context guards, public SW regression,
   PHP contracts, syntax and graph change analysis are executed before publication.

Impact analysis of shared page-header/cache hooks reports CRITICAL/UNKNOWN; direct
entrypoints and consumers are inspected manually. No schema or catalog data change.
Deployment must include new frontend assets and all served SW copies before updating
the worker; mixed deployment must not leave existing storefront imports missing.

## Executed validation

- Chrome against fixture PHP/Mongo and the real service worker: PASS at 1440 and
  390 px. Saved navigation took 32/31 ms while fresh HTML was held for five seconds;
  these are local samples, not production latency guarantees. Fresh data replaces
  the preview and restores live forms when released.
- Offline reload and saved-page navigation, missing snapshots, 503 retention,
  logout/account isolation and server 403 revocation: PASS; no JavaScript errors.
  Content arriving asynchronously after the initial save is persisted after the
  ten-second write debounce, rather than being dropped.
  Artifacts: `output/admin-offline-preview/results.json` and screenshots (ignored).
- Worker unit checks: PASS for rejected active markup/mismatched URLs, identity
  isolation, 24-hour expiry, 16-entry eviction, slow asset warming, in-flight purge,
  mutation bypass and unavailable Cookie Store fallback.
- Route-contract and PHP context unit checks: PASS. Existing private prefetch/race/
  client tests: PASS. Admin route contracts 383/383; Studio proxy contracts 145/145.
- Existing demo browser checks: PASS at both widths for reviews, live creation,
  Studio/video shells and work dashboard; guest access guard PASS.
- Changed JavaScript/PHP syntax and staged diff whitespace: PASS.

Limits: only visited, allowlisted display pages have snapshots. Cached views cannot
submit changes. First visits and live editing still require the server. Browser
storage can be evicted by the browser; unsupported Cookie Store falls back to the
normal online flow. Offline views expire after 24 hours and logout clears them.
The existing Chart.js CDN is blocked in fixture tests, so chart-image capture is
not established by those screenshots.
