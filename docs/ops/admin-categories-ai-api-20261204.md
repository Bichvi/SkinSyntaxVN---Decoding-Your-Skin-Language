# Dynamic categories and AI notification API — 2026-12-04

Baseline: main `26770a647e0c84f1f23deec44b65424c1f4f4767`, verified running in production after the admin performance fixes. Work is isolated on `fix/admin-dynamic-categories-20261204`; the user's dev checkout is untouched. Publication/deployment is authorized in the ongoing chat.

## Category fix

The existing list is database-backed, but both the category form/model default and product-form auto-creation hardcoded parent #1001. A local Mongo regression reproduced failure to create a root when #1001 is absent. Further defects: adding a child did not change the parent's persisted leaf flag; menu rendering trusted that stale flag; a new standalone root could disappear alongside a nested tree; search filtered the form's parent choices; renaming/moving a branch did not update descendants or product paths.

The form now defaults to an unparented root and explains roots/children in Vietnamese. Parent choices come from the full current tree, independent of search; self/descendants and nodes with direct products are excluded. The existing three-level catalog/menu boundary is enforced before writes, including descendant height on moves. No category IDs/names are predefined or reset.

Save/delete update old/new parent leaf flags. Save derives the path from actual ancestors, refreshes descendant levels/paths, and updates category path/name fields on products referencing the affected IDs (both int/string forms). Existing product category IDs remain unchanged. A category containing children or products still cannot be deleted. Minimal edits preserve description and visibility. A newly typed category in the product form becomes an independent root instead of a child of #1001. Menu leaves are determined from real children, and standalone root leaves render alongside nested groups.

Decision: remove hardcoded placement, preserve the current leaf-only assignment and maximum-depth contracts. These are normal CRUD operations, not a schema migration or production seed. Multi-document updates follow the existing nontransactional database design; a database failure during a branch update can require reconciliation, so the user-facing operation reports failure instead of success. No production records are created/deleted by release verification.

### Category checks

- PASS: `docker exec skinsyntax-admin-category-web php tests/integration/AdminCategoryCrudTest.php` — 34 checks against a unique, disposable local Mongo database. The initial version failed on the expected hardcoded-root regression before the implementation. Covers dynamic roots/children, leaf flags, menus, cycle/depth guards, subtree paths/product labels, legacy string product references, safe deletion, visibility preservation and product auto-creation.
- PASS: `PLAYWRIGHT_MODULE=<installed module> node e2e/admin-categories.playwright.cjs` — actual category and product forms at 1440px/390px, persisted data, search independence, valid parent choices, viewport overflow/focus and guest/staff denial. Screenshots inspected at both widths. Fixture accounts/records are confined to `skinsyntax_admin_categories_fixture` on `admin-perf-mongo`.
- PASS: existing admin contracts 383/383; dashboard analytics 9/9; statistics 7/7. PHP/JS syntax and diff checks pass. Impeccable's detector returned `[]`; the established admin layout is retained.

## AI notification 502

Production's actual response was `Could not resolve host: ai-idol-service`. Read-only container inspection confirmed there is no AI Idol service on EC2. PHP's network/endpoint were correct; the target was never deployed. The bell's existing API/proxy and approval calculation are preserved.

Add a separate HTTP API image/Compose override, using the same Flask `app:app` and campaign read model. `requirements-api.txt` installs only Flask/Gunicorn/Mongo/Redis/Celery/requests dependencies needed to import and serve that API; media workers retain their full image/requirements. Import verification confirms the HTTP API does not import torch, sentence-transformers, Chroma, Groq, boto3, Piper, edge-tts or gTTS. This lets the production host reuse its verified Python image without downloading another model stack. A default slim Python base remains supported.

Deploy only `ai-idol-service` on the existing internal Docker network, with restart/health checks, the existing database configuration and a named storage volume. Publish no host ports. Existing PHP authentication remains the public boundary. Media workers/beat are not started and no queued jobs or schedules are consumed as a side effect of notification repair. This restores the actual campaign read API rather than returning a fabricated empty successful response when an upstream is missing. It does not claim end-to-end video generation readiness.

### AI checks

- PASS: build `Dockerfile.ai-idol-api` using the local AI-service base; actual `import app` with network disabled. No optional heavyweight libraries were imported.
- PASS: `node e2e/admin-ai-notification-recovery.playwright.cjs` on the isolated fixture: missing API reproduces 502; starting the new API restores 200; a persisted awaiting-approval campaign retains its ID/date and appears in the bell; guest/staff remain denied; no host port is bound. The database read, upstream service and PHP proxy are exercised end to end.
- PASS: existing AI Idol Studio proxy contracts 145/145.

Production verification must confirm the pinned PHP source, unchanged existing container IDs/env/mounts, healthy new API, real admin campaign response and rendered category defaults. Category CRUD remains tested on fixtures to avoid touching live catalog data. Rollback restores the prior PHP source mounts and removes only the newly added API container, retaining its storage volume.

## Impact review

GitNexus query/impact ran before edits and reindexing completed against the baseline. Some PHP symbol results were corrupted/overbroad (unrelated Python/mobile callers, missing target ID), returning CRITICAL. This was reported; source callers were inspected directly: admin categories/save/delete, admin/staff product creation, category validation, product menus and storefront filtering. The AI app file resolved LOW; its API behavior is unchanged. Full-index flow enumeration reports coverage limits, so graph output supplements real integration/browser checks and is not an all-clear. Final graph change analysis is run before commit.
