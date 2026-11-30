<?php
// Bootstrap chỉ đọc cho harness đánh giá "Dành cho bạn".
// Dùng cấu hình ứng dụng (ss_env) nhưng tự tạo MongoDB\Client với timeout dài vì Atlas có độ trễ cao.
// Không in và không ghi chuỗi kết nối. Chỉ gọi các hàm đọc (find/aggregate/countDocuments).
ini_set('display_errors', 'stderr');
ini_set('memory_limit', '1024M');
@set_time_limit(0);

$backendRoot = is_dir('/var/www/html/app') ? '/var/www/html' : realpath(__DIR__ . '/../../backend');
require_once $backendRoot . '/app/config/config.php';
require_once $backendRoot . '/vendor/autoload.php';

$__uri  = ss_env('MONGO_URI', '');
$__name = ss_env('MONGO_DB_NAME', ss_env('MONGO_DB', 'skinsyntax'));
$__client = new MongoDB\Client($__uri, [
    'serverSelectionTimeoutMS' => 60000,
    'connectTimeoutMS' => 30000,
    'socketTimeoutMS' => 300000,
    'readPreference' => 'secondaryPreferred',
]);
unset($__uri);
$db = $__client->selectDatabase($__name);

require_once $backendRoot . '/app/models/GoiYContentBased.php';
require_once $backendRoot . '/app/services/SkincareProductClassifier.php';
require_once $backendRoot . '/app/services/RecommendationExplainer.php';

function ge_call_private(object $obj, string $method, array $args = []) {
    $r = new ReflectionMethod($obj, $method);
    $r->setAccessible(true);
    return $r->invokeArgs($obj, $args);
}
