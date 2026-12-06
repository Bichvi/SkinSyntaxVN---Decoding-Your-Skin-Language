# Site-wide saved views

Baseline deployed main: `7d0ff5b5c9ec8101bbf1e9d7c4056cd4f1739ec3`.
The owner requests the same instant previous view/background update/offline read
behavior throughout the customer website, in addition to admin.

## Decisions and scope

- COMBINE: reuse the tested sanitized admin snapshot engine with a separate site
  profile, contract, cookie, cache partition and message namespace. Keep the admin
  profile's behavior and existing public prefetch/error handling.
- ADD FEATURE: customer display routes: home/catalog/search/product/collections,
  flash sale, guides/articles/store directory, favorites/recommendations, cart,
  account/orders/rewards, surveys and support-chat history. Checkout is a read-only
  previous order-summary view until fresh server HTML arrives; payment callbacks,
  order placement, login/reset forms, APIs and actions always use the server.
- KEEP CURRENT: every action, price/stock confirmation, login, authorization, CSRF,
  payment and live media connection uses current server state. No offline actions
  are queued. Cached forms/scripts/tokens are never stored or executable.
- ADD FEATURE: guest sessions and signed-in accounts get an opaque session/identity/
  role/auth-version partition. Login/logout/account changes revoke old previews.
  Search/filter URLs are hashed in storage keys. Data stays in this browser.
- ADD FEATURE: preserve saved product images from eligible public static assets,
  visible text and rendered charts. Strip modal widgets, active media and forms;
  saved-mode navigation only links to eligible display routes. Offline cannot
  play a live broadcast, submit checkout or perform account mutations.
- Bound site snapshots at 40 entries/20 MB for 24 hours. Unsupported Cookie Store
  uses normal network navigation. First visits need a connection.
- Public product CDN images (`media.hcdn.vn/catalog` and `/wysiwyg`) have a separate
  60-image/12 MB/24-hour cache with 1 MB per-image streaming limit. CORS fetches
  omit credentials; opaque, redirected or non-image responses are not persisted.
  Private account images and arbitrary external origins are not eligible.

## Verification and deployment gates

1. Slow server: previously visited customer pages show full saved content before
   the held response, then restore the fresh page and its real controls.
2. Offline: catalog, product, cart and support history reload with styling; routes
   with filters/search remain distinct; unvisited pages have a clear empty state.
3. Account switch/logout/auth failure purge; unsafe URLs/actions/active markup,
   stale writes after purge, expiry/bounds and payment callbacks cannot replay.
4. Existing admin offline tests and public prefetch/client/race contracts pass;
   PHP contracts/syntax and real browser checks run at 1440/390 px.
5. Review shared-hook/SW impact (CRITICAL/UNKNOWN graph results need manual caller
   inspection), CI, pinned-main source and asset rollout, public smoke, production
   saved-view/background/offline probes. Record measured samples and limits.

The common customer layout uses `Cache-Control: private, no-store` even for its
public-page prefetch marker. Opaque context metadata is not placed in shared public
HTML caches. Existing `ss_auth_tag` is an account label only, so it is not used as
the new session/role/auth-version partition.

## Executed pre-release checks

- Node worker/route units and PHP partition tests PASS for both profiles, including
  transaction/API bypass, account isolation, expiry/bounds and late-write purge.
- Real Chrome + actual production SW/client/CSS assets against isolated HTTP
  fixtures PASS at 1440/390 px over 21 display URLs. A saved main appeared in 30/26
  ms while the fresh response was held; fresh HTML restored forms after release.
  Offline product/cart/account/checkout-summary/support history, static image,
  filter isolation, 503 retention, account changes/logout/403 purge and the admin
  profile passed. No JavaScript errors. These are local fixture samples.
- Existing public prefetch private/race/client tests PASS; admin PHP contracts
  383/383 and Studio proxy contracts 145/145 PASS. Syntax and diff checks PASS.
- Full PHP/Mongo browser fixture rerun BLOCKED: local Docker daemon is unreachable
  after the workstation's C drive filled. Existing temporary Playwright artifacts
  were preserved on D, not deleted. Production is separate and remains available.
  Browser HTTP-fixture tests exercise the real worker but do not replace checking
  the actual PHP layout after deployment.
- Graph change detection executed: 19 files, 24 indexed symbols, CRITICAL shared
  hook/SW reach. Dynamic dispatch and new files are not fully indexed; direct
  consumers and server/worker/client contracts were inspected manually.
- A live product-page inspection confirmed the primary photo is on the public
  CDN and supports readable CORS responses. Worker unit checks PASS for replay,
  host restrictions and oversized chunked image rejection.

## Live-layout follow-up

The first release deployed as `69b6a5c`. Public six-route smoke passed, Syna remained
healthy with three workers, and the authenticated customer-layout home preview was
visible at 68 ms, fresh at 1850 ms. Cart and admin snapshots were also observed.
The clean guest Chrome audit found catalog saves rejected: `<noscript>` content is
text when scripting is enabled, while `<template>` has a separate document
fragment, so the ordinary selector removal left serialized controls. The worker
correctly refused the payload. The regression fixture reproduced the failure
(save timeout) before adding removal of both inert containers; both viewport
flows then passed. Client/SW versions are advanced to avoid existing HTTP caches.
The save target also follows the current URL after an AJAX filter changes history.
Chrome's WindowClient URL retained the document creation URL in the fixture, so
the worker allows filter changes within the same display route while keeping
product/article/order identity parameters fixed. Active catalog loading is not
captured. A runtime probe showed this bundled Playwright resolves async
waitForFunction predicates prematurely; cache waits use explicit evaluated polling
instead. Account/identity rejection continues to be checked by worker units.
Final fixture rerun PASS at both widths (31/28 ms saved navigation), including
actual polling of the AJAX filter snapshot; offline and account/admin regressions
remain PASS with no JavaScript errors.
