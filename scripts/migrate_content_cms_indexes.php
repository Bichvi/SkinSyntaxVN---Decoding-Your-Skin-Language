<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$apply = in_array('--apply', $argv, true);
require_once __DIR__ . '/../backend/app/config/config.php';
require_once __DIR__ . '/../backend/app/config/db.php';
require_once __DIR__ . '/../backend/app/models/ContentArticle.php';
require_once __DIR__ . '/../backend/app/models/ContentCategory.php';
require_once __DIR__ . '/../backend/app/models/ContentRevision.php';

if (MONGO_DB_NAME !== 'skinsyntax') {
    fwrite(STDERR, "Expected database skinsyntax.\n");
    exit(2);
}

if (!$apply) {
    echo "DRY-RUN: CMS indexes only.\n";
    exit(0);
}

if (ss_env('CONTENT_CMS_INDEX_MIGRATION_ENABLED') !== '1') {
    fwrite(STDERR, "Explicit CONTENT_CMS_INDEX_MIGRATION_ENABLED=1 is required.\n");
    exit(2);
}

(new ContentArticle($pdo))->ensureIndexes();
(new ContentCategory($pdo))->ensureIndexes();
(new ContentRevision($pdo))->ensureIndexes();
echo "Applied CMS indexes to " . MONGO_DB_NAME . ".\n";
