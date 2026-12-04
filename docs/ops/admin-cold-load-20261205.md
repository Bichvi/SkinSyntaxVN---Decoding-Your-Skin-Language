# Remove the cold work-dashboard order-history scan

Baseline: main `463dc996a7466d59ff5b5f5aa0c9b64eba8787e5`, already deployed.
Production read-only timing identified `listOrders('', 'pending')` taking 23,622 ms
to return nine pending orders, although the dashboard only renders five.

The model now groups raw order statuses, applies the existing PHP normalization to
those distinct values, filters matching orders in MongoDB, and limits the dashboard
preview to five before customer/line hydration. Full exports and order pages retain
their output contracts, including legacy spellings and BSON identifier types.
No schema, index, data, authentication, or environment change is required.

Worker import validation also exposed an inherited full Chroma distribution sharing
the same Python directory as chromadb-client. The worker build now uninstalls both
before installing the service's declared HTTP-client dependencies. This prevents
stale embedding-function modules from breaking the RAG import. The production import
guard stopped before any queues consumed tasks; rebuild/import verification remains
required before starting workers.

Verified locally: `AdminThroughputTest.php` passes 54 parity/edge checks, including
the first five pending orders matching the prior output and a driver monitor proving
the order query carries limit=5. Admin contract tests pass 383/383. Changed PHP
syntax and diff checks pass. Real browser checks at 1440/390 px cover authenticated
staff dashboard, live creation, review badges and guest denial.

GitNexus upstream analysis was attempted for listOrdersWithOptions/getOrderPage
(UNKNOWN); callers were manually checked. staffDashboard impact reports CRITICAL
with lower-bound coverage, consistent with the earlier user-facing warning about
shared controller/model impact. detect-changes ran with exit 0 and reports three
files, three symbols, critical impact; it is not proof of exhaustive coverage.

Production cold/warm timings must be remeasured after deployment; Redis caching alone
does not solve the initial history transfer. Syna operational recovery is separate
and owner-authorized; source/Compose rollback artifacts remain private on the host.
