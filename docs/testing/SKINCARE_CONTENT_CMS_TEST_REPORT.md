# Skincare Content CMS Test Report

Date: 30/11/2026

## PASS

- PHP lint passed for CMS models, service, controllers, routers, views, migration script and security test.
- ContentCmsDomainTest passed 19/19.
- ContentCmsSecurityTest passed 10/10.
- Admin contract test passed 383/383.
- Broken routes wiring test passed 87 assertions.
- SupportContentTest passed 38/38.
- AdminDashboardAnalyticsTest passed 9/9.
- ProductReviewReadModelTest passed 21/21.
- Migration command ran in dry-run mode and made no database changes.
- Git diff check passed.
- Local HTTP smoke returned 200 for cam_nang and rendered the empty published state.
- Local HTTP smoke returned 302 to dangnhap for admin_content_articles as a guest.

## BLOCKED

- MongoDB article/category/revision CRUD integration. No isolated write database was provisioned for this CMS turn.
- Index creation and migration. The guarded script was not run with --apply.
- Chrome E2E for Admin editor, upload, preview, workflow transitions and public SEO pages.
- Production upload volume, RBAC role records and backup/restore.

## Security checks covered

- CSRF is required on save, transition, category and upload POST routes.
- Writer ownership is checked before update, preview and transitions.
- Writer cannot publish, archive or restore.
- Editor can review, publish and archive when mapped through session content_role/cms_role.
- Public queries require published status and published_at <= now.
- Drafts, pending_review and archived articles are excluded from public pages.
- HTML allowlist removes scripts, iframes, forms, inline handlers and unsafe URL schemes.
- Uploads use detected MIME, decoded dimensions, 5 MiB limit and random names.

No CMS data was created in Atlas during this turn.
