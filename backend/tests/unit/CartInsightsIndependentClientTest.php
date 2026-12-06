<?php
// Execute the real controller and client against a local HTTP fixture, without a database.
if (PHP_SAPI === 'cli-server') {
    header('Content-Type: application/json');
    echo json_encode([
        'conflicts' => [[
            'a' => '1624', 'b' => '299', 'severity' => 'high', 'timing' => 'same_routine',
            'ingredients' => ['Glycolic Acid', 'Retinol'], 'rule_id' => 'retinoid_aha',
            'advice_vi' => 'Dùng xen kẽ.',
        ]],
        'routine' => [], 'suggestions' => [], 'degraded' => true,
    ]);
    return;
}

require_once __DIR__ . '/../../app/controllers/SanPhamController.php';
require_once __DIR__ . '/../../app/services/RateLimiter.php';
define('BASE_URL', '');
define('VIEW_DIR', dirname(__DIR__, 3) . '/frontend/views');
$testEnv = ['SEARCH_FALLBACK_ENABLED' => '0', 'CART_INSIGHTS_ENABLED' => '1'];
function ss_env(string $key, string $default = ''): string {
    global $testEnv;
    return $testEnv[$key] ?? $default;
}
final class CartInsightsProductFixture extends SanPham {
    public function __construct() {}
    public function findVisibleByIds(array $ids): array {
        return [
            ['ma_san_pham' => '1624', 'ten_san_pham' => 'Paula AHA'],
            ['ma_san_pham' => '299', 'ten_san_pham' => 'Obagi Retinol'],
        ];
    }
}

$socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $error);
if (!$socket) throw new RuntimeException('Cannot allocate local fixture port');
$address = stream_socket_get_name($socket, false);
fclose($socket);
$process = proc_open([PHP_BINARY, '-S', $address, __FILE__], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
if (!is_resource($process)) throw new RuntimeException('Cannot start local fixture');
try {
    $ready = false;
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $probe = @stream_socket_client('tcp://' . $address, $errorCode, $error, .05);
        if ($probe) { fclose($probe); $ready = true; break; }
        usleep(20000);
    }
    if (!$ready) throw new RuntimeException('Local fixture did not start');
    $testEnv['SEARCH_RECOMMEND_ENDPOINT'] = 'http://' . $address . '/api/search/recommend';
    RateLimiter::setShared(new RateLimiter(null));
    $reflection = new ReflectionClass(SanPhamController::class);
    $controller = $reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('model')->setValue($controller, new CartInsightsProductFixture());
    $_SESSION = ['gio_hang' => ['1624' => 1, '299' => 1]];
    ob_start();
    $controller->cartInsights();
    $html = ob_get_clean();
    if (http_response_code() === 204 || !str_contains($html, 'cin-conflicts') || !str_contains($html, 'Obagi Retinol')) {
        throw new RuntimeException('Search flag disabled cart conflict detection');
    }
    $testEnv['CART_INSIGHTS_ENABLED'] = '0';
    ob_start();
    $controller->cartInsights();
    $disabled = ob_get_clean();
    if (http_response_code() !== 204 || $disabled !== '') throw new RuntimeException('Cart feature flag ignored');
    echo "PASS real cart controller detects conflicts with search disabled; own flag still disables it\n";
} finally {
    proc_terminate($process);
    foreach ($pipes as $pipe) fclose($pipe);
    proc_close($process);
}
