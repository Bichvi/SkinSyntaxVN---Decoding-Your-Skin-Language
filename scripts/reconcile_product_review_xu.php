<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', ['apply-to:', 'limit:']);
$scope = ['review_source' => 'customer_order', 'xu_reward_status' => 'pending'];
$limit = max(1, min(100, (int)($options['limit'] ?? 25)));

try {
    require_once __DIR__ . '/../backend/app/config/config.php';
    require_once __DIR__ . '/../backend/app/config/db.php';
    require_once __DIR__ . '/../backend/app/models/DanhGia.php';

    if (!array_key_exists('apply-to', $options)) {
        printf("Pending review rewards: %d\n", $pdo->danh_gia_san_pham->countDocuments($scope));
        exit;
    }
    if (!ProductReviewReward::enabled() || $options['apply-to'] !== MONGO_DB_NAME || ss_env('PRODUCT_REVIEW_REWARD_RECONCILIATION_ENABLED') !== '1') {
        fwrite(STDERR, "Explicit database and reconciliation flag are required.\n");
        exit(2);
    }
    $service = new ProductReviewReward($pdo);
    $settled = $failed = 0;
    foreach ($pdo->danh_gia_san_pham->find($scope, [
        'projection' => ['ma_khach_hang' => 1], 'sort' => ['_id' => 1], 'limit' => $limit,
    ]) as $review) {
        try {
            $service->settle((string)$review['_id'], (int)$review['ma_khach_hang']);
            $settled++;
        } catch (Throwable $error) {
            $failed++;
        }
    }
    printf("Processed: %d; failed: %d\n", $settled, $failed);
    exit($failed > 0 ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, 'Review reward reconciliation unavailable: ' . get_class($error) . PHP_EOL);
    exit(1);
}
