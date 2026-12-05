# Chat interaction and storefront recovery fixes — 2026-12-05

Baseline: `origin/main` at `042afc3b540c5205eab4d3ac5e27a2cbd76e7021`.
Work is isolated in branch `fix/chat-new-conversation-20261205`; original user checkout is preserved.

## Scope and acceptance

1. New conversation clears old rendered history, draft cards and unsent input; an earlier request cannot overwrite the new conversation.
2. Explicit catalog brands constrain both recommendation text and cards; insufficient matches are reported rather than filled from other brands.
3. Normal online session recovery has no full-page technical message. Offline/failure recovery stays actionable and old account content is removed immediately.
4. Hover/focus over routine layers highlights a step without scrolling the page. Click, Enter and Space retain explicit navigation.
5. Stored `Thuong`/`Thường` and `Kim Cuong`/`Kim Cương` render consistent Vietnamese labels and badge styles. Eligibility, points and stored data are unchanged.

## Evidence and decisions

- Live new-chat reproduction: the button was clickable and cleared the active ID, but all 24 old rendered messages remained. `renderMessages()` returned early for an empty list without clearing its DOM. The greeting's once-per-session guard prevented a later render.
- Live routine reproduction: a `mouseenter` on a layer called `activateStep(..., true)` and moved the window from 0 to approximately 605 px without a click. Highlight and navigation now take separate explicit booleans.
- Brand regression tests initially returned Cocoon/Simple together with Naruko and Neogen. The deterministic recommendation path had category, budget and ingredient filters but no brand constraint. PHP now resolves brands from the registry and filters candidates before its limit; Python enforces the same constraint and reports the available count. No new model call is needed.
- Session recovery's old body is still removed before asynchronous work. Only offline state, repeated recovery failure or an 8-second navigation stall exposes retry controls. Reload-loop and account-isolation checks remain intact.
- Admin rows printed raw `loaikh`. Display normalization preserves unknown values, rather than modifying customer records or tier rules.
- Decision: **KEEP CURRENT** auth, checkout/OTP, history ownership, tier eligibility, product visibility and stock checks; **COMBINE** existing guards with legacy response generation checks; **ADD FEATURE** explicit brand constraint; **USE CURRENT** design and interaction components.

## Impact review

GitNexus was rebuilt at the baseline in this D: checkout. Scoped upstream results: routine `activateLayer` LOW, preview `revoke` MEDIUM, catalog `load`/`isRecommendation` LOW, grounding `_recommend` LOW. Dynamic PHP includes, inline widget JavaScript and service-worker imports were also inspected manually where the index returned UNKNOWN. `load` has unresolved receiver boundaries. The whole index caps entry-point/dispatch exploration; missing flows are not evidence of no impact.

Asset URLs are versioned consistently across normal HTML, saved snapshots and all three service-worker entry points. Static cache version advances to v25; sanitized account snapshots are not globally purged.

## Verification

- `python -m pytest tests/agent_graph -q -p no:cacheprovider`: **393 passed**, three existing deprecation warnings. Includes five brand regression cases that failed before the fix.
- `php backend/tests/unit/ChatCatalogContextTest.php`: **17 contracts passed**, including exact brand names and numeric/string IDs in pre-limit query filters.
- `php backend/tests/admin_user_tier_render_test.php`: **6 stored variants passed** through the actual admin view.
- `node e2e/chat-history-recovery.playwright.cjs`: **14 desktop/mobile scenarios passed**, including stale history, late legacy replies, fresh conversation IDs and draft-card removal. No OTP/order confirmation calls allowed by the fixture.
- `node e2e/goiy-scroll-intent.playwright.cjs`: **1440/390 px passed** with actual recommendation JavaScript; hover failed before the fix (896 px unwanted scroll). Click, Enter and Space remain functional.
- `node e2e/preview-session-recovery.playwright.cjs`: desktop/mobile online recovery, delayed notifications, offline revoke/reconnect, login navigation, blocked storage and reload-loop guard **passed**. Pending online navigation is held to verify that private old content and interstitial controls are absent.
- Node tests selected by `*preview*.test.cjs` and `*chat*.test.cjs`: **12 runner results passed**, no failures.
- `node e2e/site-saved-preview.playwright.cjs`: **passed** at 1440/390 px, 21 display routes, held updates, offline access, sanitization, account isolation and admin profile. Saved response measurements in this local fixture: 38/36 ms (not production timings).
- `node e2e/preview-refresh-priority.playwright.cjs`: **passed** at both widths, including quiet first paint and no layout shift.
- `node e2e/admin-offline-preview.playwright.cjs`: **BLOCKED** at login: its required local upstream `127.0.0.1:18121` was unavailable; proxy returned 502 instead of 302. No production credentials were substituted. Shared admin worker behavior is covered by the isolated fixture above.
- Changed PHP files: syntax checks **passed**. `git diff --check`: **passed**.
- Precommit GitNexus `detect_changes(scope=all, limit=1000)`: 20 changed files, 31 symbols, LOW, no partial/truncated response. Zero affected processes is limited by the index boundaries described above.

Browser fixtures use actual project clients, synthetic accounts and controlled HTTP responses; they do not prove a production deployment. Deployment and live verification must be recorded separately after completion. No production order or OTP confirmation is performed.
