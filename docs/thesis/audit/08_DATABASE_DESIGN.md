# Database design

MongoDB is the operational document store. Verified collections referenced in code include catalog (`san_pham`, `danh_muc`, `thuong_hieu`, `loai_da`), identity/profile (`nguoidung`, `khach_hang`, `skin_profiles`), commerce (`gio_hang`, `hoa_don`, `chi_tiet_hoa_don`, `voucher`, `customer_vouchers`), engagement (`danh_gia`, Q&A/notifications/interactions), agent (`chat_order_drafts`, `chat_agent_audit`) and AI Idol/live/video/reward collections. Exact complete collection inventory still needs a safe schema scan; do not infer schema solely from filenames.

Neo4j is derived: Product, Brand, Category, Ingredient, SkinType, Concern, Benefit, optional Origin; relations OF_BRAND, IN_CATEGORY/CHILD_OF, CONTAINS, SUITABLE_FOR, TARGETS, HAS_BENEFIT, MADE_IN, HELPS, CONFLICTS_WITH, SIMILAR_TO and CO_PURCHASED. Seven unique constraints and product/fulltext indexes are documented in `docs/neo4j/schema.md` and migration files.

ChromaDB stores vector-derived catalog/retrieval data; Redis is cache, rate-limit, Streams, locks, counters and Celery broker/result storage. Neither is the authoritative commerce database. Synchronization is via catalog events, catalog worker, incremental graph/vector updates and cache generation invalidation.
