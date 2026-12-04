<?php
require_once __DIR__ . '/../../app/controllers/LabelScanController.php';
$before = getenv('SEARCH_FALLBACK_ENABLED');
putenv('SEARCH_FALLBACK_ENABLED=0');
putenv('SEARCH_RECOMMEND_ENDPOINT=http://label-test.invalid/api/search/recommend');
$method = new ReflectionMethod(LabelScanController::class, 'client');
$client = $method->invoke(new LabelScanController());
putenv($before === false ? 'SEARCH_FALLBACK_ENABLED' : 'SEARCH_FALLBACK_ENABLED=' . $before);
if (!$client instanceof SearchRecommendClient) {
    fwrite(STDERR, "FAIL: label client disabled by unrelated search flag\n");
    exit(1);
}
echo "PASS: label client independent of search fallback flag\n";
