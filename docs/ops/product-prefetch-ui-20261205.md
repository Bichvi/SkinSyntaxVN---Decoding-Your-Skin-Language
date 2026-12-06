# Product navigation and chatbot first paint

## Scope and cause

Hover waits 2,200 ms before starting a document prefetch; this is not a guarantee that the document has finished downloading. Previously the shared navigation observer separately displayed a global SYNA mask after 250 ms. That covered the outgoing page even for product navigation served by prefetch. Product navigation now keeps the current document visible until the destination commits. Other routes and explicit API/loading feedback retain their existing behavior. Network failures still use the worker's recovery page.

The chatbot launcher markup preceded its CSS in a streamed response. Its image could paint at the intrinsic 144 px before shrinking to its final size. Existing launcher CSS, including mobile sizes, now precedes the markup; the image also declares dimensions. Chat, auth, purchase handlers and the panel are unchanged. Static cache version advances to v21 and the shared loader script to v9.

## Verification

- `e2e/product-navigation-flash.playwright.cjs`: before the fix, desktop image 144 to 32 px and both navigation observers displayed the mask; after the fix all 10 checks pass at widths 1440 and 390. Image content stays 32 px desktop / 34 px mobile throughout a deliberately delayed HTML stream. Product navigation never shows the mask; another route still does, with native Navigation API and click fallback.
- PHP syntax checks for widget and header; JavaScript syntax and `git diff --check` pass.
- Product prefetch client, private-context and race regression files all pass, including auth/tab isolation, invalidation and truncated document handling. Prefetch/worker data logic is unchanged.
- GitNexus pre-edit impact returned UNKNOWN for the shared loading/header/worker entry points and LOW for the widget/footer caller. Manual caller review covers storefront header, footer and all three served SW copies. Post-edit detect_changes reports LOW, four symbols, six implementation files, no affected processes; no partial/truncated flags. This is graph evidence plus manual review, not proof of full application coverage.

## Release verification

UI changes deployed from main `f41f3d6` (PR #30). Six public HTTP smoke routes returned complete HTML and status 200. Actual production desktop browser checks confirmed no global mask, no oversized chatbot paint, and the early launcher style. However, the prepared product did not receive `X-SS-From-Prefetch` at navigation.

Worker instrumentation in an isolated browser context showed the product prefetch GET handled successfully, but the subsequent navigation was consumed before reaching the product handler. The general site saved-page handler ran first. The correction places the product handler immediately before that saved-page navigation handler in all three SW entry files, preserving both invalidation hooks and the cold navigation fallback; cache version becomes v22. Six routing regression cases fail before this change and pass afterward. Private replay still performs its original live-session check. GitNexus SW impact is ambiguous/UNKNOWN (index three commits behind); direct manual dispatch and served-copy inspection resolves the ordering used here.

Synthetic delayed navigation measures the visibility bug, not production latency or a claim of zero network delay. Production hover validation will also verify the prefetch response header after the ordering correction.
