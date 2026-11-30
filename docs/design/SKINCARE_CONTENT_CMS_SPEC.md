# SkinSyntaxVN – Skincare Content CMS Specification

Status: contract proposal. No migration or collection has been created.
Repository baseline: branch dev, commit 7350169.

## 1. Existing-system decision

The audit found no article route, article model, CMS controller, publication workflow, content collection, or Admin content module. backend/app/content/support.json is static support knowledge consumed by support/chat services. It is not an editorial CMS and must not be mutated by the CMS.

The implementation may add one canonical content aggregate in MongoDB only after this contract is accepted. It must not create a second Admin Portal, second editor, or second public content route family.

## 2. Entities and relationships

An Article is the canonical editorial document. It belongs to one editorial Category, has zero or more tags, references zero or more catalog product IDs, and has an append-only Revision history. A Media reference stores validated upload metadata.

## 3. Canonical article schema

Proposed collection name: content_articles. This name is reserved for implementation after approval.

Fields:
- _id ObjectId
- slug unique lowercase URL-safe string
- title 1..180 characters
- excerpt 0..500 characters
- body_html sanitized HTML
- toc array of heading IDs/text/levels
- category_slug
- tags array
- cover_media with storage_key, MIME, byte size, dimensions, SHA-256
- related_product_ids using existing san_pham ma_san_pham values
- related_article_ids
- author user_id/display_name
- references array of label and approved URL/source identifier
- seo title and description
- status draft, pending_review, published, archived
- featured boolean
- created_at, updated_at, published_at
- published_by user_id/display_name

Required indexes are unique slug, public status plus published_at, category/status, updated_at, and a bounded search index if Mongo text search is used. Product IDs must be validated against san_pham at write time.

## 4. Category schema

Proposed collection name: content_categories.

Fields:
- _id ObjectId
- slug unique string
- name 1..100 characters
- description 0..500 characters
- sort_order integer
- is_active boolean
- created_at and updated_at

Editorial categories are separate from product danh_muc because ownership and filtering semantics differ. Initial slugs are skin-knowledge, ingredients, skin-care, routine, and product-selection.

## 5. Roles and authorization

Use the current session identity and Admin Portal RBAC. No new authentication system or role collection is introduced.

Writer can create articles, edit own drafts, submit own drafts for review, and preview. Editor can review, request changes, publish, archive, and edit metadata. Admin can perform all actions, manage categories/media, correct ownership, and inspect audit history. Staff without CMS permission has no CMS access.

Backend authorization is mandatory on every controller action. Hiding sidebar links is only presentation. Writer ownership checks apply to draft edits. Editor/Admin checks apply to review, publication, and archive actions.

## 6. Workflow

draft -> pending_review -> published -> archived
pending_review can return to draft with a reason. Published can be archived. Writer cannot transition to published or archived. Editor can approve pending_review or return it to draft. Admin can perform every transition. Public queries require status published and published_at <= now. Draft, pending, and archived documents never appear on public routes.

## 7. Slug and SEO

Slug is normalized from Vietnamese text into lowercase ASCII URL-safe text with hyphens. A requested duplicate slug returns a validation error. Automatic suffixes are not silent.

Public route proposal is cam_nang for the index and cam_nang_bai_viet&slug=... for detail. Existing routes remain untouched. Canonical links, meta title, meta description, Open Graph metadata, and Article JSON-LD are generated only for published articles.

## 8. Image management

Reuse the existing upload boundary and storage policy. Validate extension, detected MIME, byte size, dimensions, and image decoding before persistence. Initial limits are JPEG, PNG, or WebP only, 5 MiB maximum, 4000px maximum dimension. Store outside executable PHP paths, use a random storage key, and never trust the client filename.

If the existing upload boundary cannot satisfy these constraints, implementation must stop at BLOCKED instead of introducing a second upload system.

## 9. Revision history

Each write stores an append-only revision with article ID, actor ID, action, previous status, next status, changed field names, sanitized snapshot hash, and timestamp. Revision history is readable by Editor/Admin. Normal UI actions never delete revisions.

## 10. Controller and API contract

Capability is integrated into QuanTriController and the existing canonical router.

Admin GET routes:
- admin_content_articles
- admin_content_article_edit
- admin_content_article_preview
- admin_content_categories

Admin POST routes:
- admin_content_article_save
- admin_content_article_submit
- admin_content_article_publish
- admin_content_article_archive
- admin_content_article_restore_draft
- admin_content_category_save

Every POST requires the existing session CSRF pattern and returns a safe redirect or JSON error according to current Admin conventions.

Public GET routes:
- cam_nang
- cam_nang_bai_viet&slug=...

Public detail responses contain only published data and validated related catalog products.

## 11. Security rules

- CSRF on every state-changing Admin action.
- Server-side RBAC and Writer ownership checks.
- Escape all plain text output.
- Sanitize HTML with an allowlist of headings, paragraphs, lists, links, and emphasis. Remove scripts, inline event handlers, forms, iframes, and unsafe URL schemes.
- Validate related product IDs against san_pham.
- Validate and normalize slug server-side.
- Validate upload MIME by file signature and decode dimensions.
- Bound editor request body size.
- Never expose draft metadata, revision snapshots, private storage keys, or author email on public routes.
- Record status transitions and actor identity in revision history.

## 12. Acceptance criteria before implementation

Implementation may begin only after confirming schema names, workflow transitions, role mapping, upload limits, and public route names. Before creating collections or migrations, add unit tests for slug collision, sanitization, status guards, Writer publish denial, CSRF denial, and public draft exclusion.

Floating Contact remains separate. Until official Zalo and Messenger URLs exist, it may expose only the verified hotline and existing chat openers, or remain unimplemented. No placeholder URL is permitted.
