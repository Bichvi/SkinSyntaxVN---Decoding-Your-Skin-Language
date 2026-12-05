# Saved-page session recovery

## Cause and decision

The shared admin/site preview client replaced the entire document with a session-change warning on cookie mismatch or a worker revocation, then stopped. Worker sync also captured an old context before asynchronous cache work/client enumeration and could broadcast that context after the cookie had already changed. Both issues reproduce in new regressions: a current matching page disappears on a delayed notification, and stale worker sync notifies the newer session.

KEEP CURRENT: authentication, cookie partition derivation, cache allowlists, old-account removal, private prefetch session validation, and cache invalidation. FIX: recheck worker epoch/context during queued cleanup and before broadcasting; ignore a nonempty old-context notification when the document still matches its cookie. For real revocation, remove the old display synchronously, navigate through the existing fresh-page bypass when online, and offer retry/home/reconnect recovery offline. Bound automatic retries for repeated cookie failures, including blocked sessionStorage.

Cookie changes during an already-started login/logout navigation must hide the outgoing display without redirecting it back. Track native and browser-initiated navigation; reset on pageshow. A late background refresh also checks disposal/navigation before writing or redirecting. Site/admin clients become v4, imported worker v4, static cache v23 in all three entry files.

## Checks

- New `preview-sync-race.test.cjs`: both profiles fail on the old worker and pass with the context recheck.
- New real-Chrome `preview-session-recovery.playwright.cjs`: delayed notification, automatic online recovery, offline removal/reconnect, and login redirect at widths 1440/390; retry loop guard with working and blocked storage all pass.
- Existing real-service-worker `site-saved-preview.playwright.cjs`: 21 display routes at both widths; slow refresh, offline product/cart/account/history, stripped actions/secrets, filter/account isolation, login/logout, denial and admin profile pass with no JS errors. Temporary fixture-only redirect logging used to diagnose the navigation collision was removed afterward.
- Thirteen Node test cases cover saved-page contracts/workers, the sync race, product dispatch and private replay; PHP footer and JS syntax checks pass.
- Pre-edit GitNexus: shared revoke ambiguous MEDIUM/LOW, notifyClear LOW with six upstream nodes. Manual consumers: both footers, factory-generated saved documents and all three SW entry files. Post-edit detect_changes LOW, no partial/truncated output; index is four commits behind, so graph results supplement direct dispatch review.

## Release

Start from main 79ff5b2 in an isolated clean branch. Deploy only after checks pass and main merge; verify the served v23 worker, client v4 and repeated production home navigation in a separate unsigned browser context. Do not alter the user's active account or session.
