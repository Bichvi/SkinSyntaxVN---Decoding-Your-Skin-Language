# Chat checkout completion and account interactions — 2026-12-06

Baseline: `origin/main` at `03b8a7afdb7cd1eb8b03ee4c9d9c375d9885e44e`.
Isolated branch: `fix/chat-order-completion-20261205`; the original dirty user checkout is preserved.

## Behavior and root causes

- Chat confirmation removed session quantities but did not commit the account cart before returning. It now loads the account cart and commits the purchased quantity delta once before responding. Unordered quantities and concurrent additions remain.
- Expired/used draft storage was being treated as an expired order. Read-only receipts now use the existing committed checkout key or the earlier confirmation audit mapping, then check order ownership. No inferred date/item matches. Reopened chat replaces its draft message with the real order outcome and tracking link.
- COD confirmation updates the cart badge and redirects to the fresh account orders tab. Restoring history never redirects or submits another order. QR payment instructions and VNPay redirect validation remain.
- Failed email/password login previously redirected the entire document and revoked its saved-page partition. Both login forms now handle a bounded JSON POST and show errors in place. The traditional redirect path, throttle and social-login behavior remain. Inline failures do not broadcast snapshot revocation; actual account/session changes and logout still do.
- Saved-page recovery assets advance consistently to client/worker v7 and static cache v26. Worker upgrades fetch recovery code rather than copying it from a previous static cache. The online recovery path has no loading interstitial; genuine offline/failure controls and account isolation remain.
- Staff profiles were being looked up as customer records. A staff-only own-account page reuses the existing validated avatar upload, shows contacts read-only and allows password changes with current password, CSRF and throttle. Password updates use compare-and-swap and advance `auth_version`; management role/status/contact controls remain authoritative. Existing email recovery supports staff-bound hashed, expiring, single-use tokens and cannot unlock a locked account. Legacy customer recovery remains compatible.
- Support messages and review replies load public staff identity/avatar fields in a batch. No password/contact fields are returned by this identity adapter.
- Admin users has an anchor to the staff list; survey success says “Đánh giá của bạn đã được lưu.” Markdown lists no longer contain stray `<br>` elements or invalid paragraph/block nesting.

## Preserve deployed work

**COMBINE / KEEP CURRENT:** seven deployed survey changes were absent from main. They were audited against the pinned Git tree, recovered as reviewed diffs and retained here, including v4 templates/report selection, dashboard/export behavior and widget survey visibility. No survey responses are deleted or migrated. Historical templates/exports stay supported.

Reviewed live source: 2,100 files, no deletions; actual tree hash `64a5b1547315cbe17327b291077ab6aa3bdd6447da2298c1b0f8444ca2588b60`. Successful baseline receipt is `/var/lib/skinsyntax-interaction-retry-20261205-03b8a7a`; the similarly named earlier cutover was rolled back and is not the baseline. Deployment must revalidate that exact reviewed tree, not ignore arbitrary source drift.

## Impact and verification

Upstream GitNexus analysis: checkout receipt/confirmation/cart service LOW, stream rendering MEDIUM. Shared login redirect HIGH and login-context denial CRITICAL; caller review covers password and social login and was communicated before edits. Staff/customer route dispatch, inline scripts, PHP includes and worker imports have unresolved graph edges and were also reviewed manually. A missing edge is not an unused symbol.

Precommit `detect_changes(scope=all, limit=1000)` returned 54 files, 76 symbols and 49 affected processes, CRITICAL due to the shared authentication paths above; no partial/truncated result. This is an impact inventory, not proof of regression safety. Focused auth, reset, account-access and browser checks below cover those paths. Staff profile renders were inspected at both widths using the incumbent storefront CSS.

Executed checks:

- Python agent graph: **394 passed**, three existing deprecation warnings.
- PHP checkout confirmation **68**, internal controller **15**, private receipt **10**, staff account/password/recovery **15**, account access **57** contracts passed. Account-cart quantity/concurrency/reload and public staff identity batch checks passed.
- SurveyService (current v4 plus historical v2/v3 and first-response report), social OAuth/reset, account password recovery, preview contexts and product review read model (**26**) passed. Windows OAuth verification requires `OPENSSL_CONF=D:/xampp/apache/conf/openssl.cnf`.
- Real browser fixtures at **1440/390 px**: chat history **16 scenarios**; checkout recovery, mocked OTP confirmation, cart badge, orders-tab redirect and success after reload; wrong-login form persistence, valid staff login, staff profile and staff-list jump; account-session recovery including offline/reconnect and reload-loop guard. These fixtures use project clients/controllers and synthetic data, never real orders, emails or OTPs.
- Preview worker account partition, mutation/logout races, storage budgets, CDN restrictions and navigation priority passed. Markdown browser checks assert three intact list items, no extra breaks and text after the list.
- All changed/new PHP syntax and `git diff --check` passed. Impeccable changed-file detector returned `[]`.
- Dedicated Mongo `AdminReviewBatchTest` **NOT RUN**: its required isolated `admin-perf-mongo` fixture is not configured here; it refuses execution. Read-model tests run without production data.

No schema migration, new dependency or production test order is required. Release and live verification evidence is recorded after deployment; local fixture results alone are not a deployment claim.
