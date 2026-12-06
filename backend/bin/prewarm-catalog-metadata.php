<?php
// Explicit CLI operation only. Warms public labels, never products or identities.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$completed=false;
register_shutdown_function(static function() use (&$completed): void {
    // The shared HTTP database bootstrap may terminate with a 503 body.
    // A deployment operator must still receive a nonzero CLI status.
    if (!$completed) { fwrite(STDERR,"Metadata prewarm did not complete.\n"); exit(1); }
});
require __DIR__.'/../app/config/config.php';
require __DIR__.'/../app/config/db.php';
require __DIR__.'/../app/models/SanPham.php';
$cache=CacheService::getInstance();
if (!$cache->ping()) {
    fwrite(STDERR,"Existing Redis is unavailable; metadata prewarm skipped.\n");
    exit(1);
}
$started=microtime(true);
try {
    $counts=(new SanPham($pdo))->prewarmPublicLookupMetadata();
    echo json_encode(['scope'=>'public_lookup_labels_only','counts'=>$counts,'ms'=>round((microtime(true)-$started)*1000,2)]).PHP_EOL;
    $completed=true;
} catch (Throwable $error) {
    fwrite(STDERR,'Metadata prewarm failed: '.get_class($error).PHP_EOL);
    exit(1);
}
