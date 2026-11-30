# Skincare Content CMS Implementation

Status: **CODE IMPLEMENTED, RUNTIME WRITE BLOCKED**

## Implemented

- Existing Admin Portal routes now expose article list/editor, preview, publish, archive, restore-draft, category save and cover upload.
- Public routes expose only published articles whose published_at is not in the future.
- Article, category and append-only revision models use content_articles, content_categories and content_article_revisions.
- Index definitions are available in scripts/migrate_content_cms_indexes.php. GET requests do not create collections or indexes. The script requires --apply and CONTENT_CMS_INDEX_MIGRATION_ENABLED=1.
- Writer and Editor mapping reuses existing session RBAC. Admin maps to admin. Staff defaults to writer. Explicit session cms_role/content_role values editor or writer are accepted. Admin-only category management and archived restoration are enforced.
- Article saves validate title, slug, category, SEO lengths and related product IDs against san_pham.
- Workflow guards enforce draft, pending_review, published and archived transitions.
- Revision records include actor, action, status transition, snapshot and hash.
- HTML sanitization uses an allowlist and removes active content, inline event handlers and unsafe URL schemes.
- Cover uploads validate detected MIME, decoded dimensions, 5 MiB size and random storage keys.
- Public detail includes canonical URL, Article JSON-LD, sanitized body, cover image and related catalog products.
- Existing support.json remains untouched.

## Runtime boundary

The index migration has only been dry-run. No CMS collection, index, article, category, revision or upload document has been created in Atlas. No article content has been seeded.

## Remaining operational steps

1. Review the candidate diff against the production baseline.
2. Run the index script with an approved read/write role and an explicit backup point.
3. Run isolated Mongo CRUD tests for article, category and revision writes.
4. Run Chrome Admin and public-page E2E against the isolated CMS database.
5. Verify upload volume permissions and backup/restore before publishing any article.
