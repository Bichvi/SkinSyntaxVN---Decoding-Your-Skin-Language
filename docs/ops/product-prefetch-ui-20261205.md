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

Production deployment and actual hover-prefetch checks are performed after the reviewed commit reaches main. Synthetic delayed navigation measures the visibility bug, not production latency or a claim of zero network delay.
