<?php
declare(strict_types=1);
if (getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') {
    throw new RuntimeException('Dedicated local fixture required.');
}
// This slow local endpoint replaces the optional AI service in the concurrency test.
if (PHP_SAPI === 'cli-server') {
    file_put_contents('/tmp/admin-notice-upstream-started', '1');
    usleep(2000000);
    header('Content-Type: application/json');
    echo '{"campaigns":[]}';
    return;
}
if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI only.');
$version = $argv[1] ?? 'verify';
$action = $argv[2] ?? 'probe';
$sessionPath = '/tmp/skinsyntax-admin-notice-session-test';
if (!is_dir($sessionPath)) mkdir($sessionPath, 0770, true);
session_save_path($sessionPath);
session_id('admin-notice-fixture-' . $version);
$started = microtime(true);
session_start();
if ($action === 'prepare') {
    $_SESSION = ['user' => ['id' => 'staff-1', 'ma_nv' => 1, 'role' => 'admin'], 'saved' => 'fixture'];
    session_write_close();
    @unlink('/tmp/admin-notice-upstream-started');
    echo "PASS prepared isolated fixture session\n";
    exit;
}
if ($action === 'probe') {
    $metrics = ['sessionWaitMs' => round((microtime(true) - $started) * 1000, 2),
        'role' => $_SESSION['user']['role'] ?? '', 'saved' => $_SESSION['saved'] ?? ''];
    $_SESSION['probe_written'] = true;
    session_write_close();
    echo json_encode($metrics);
    exit;
}
if ($action === 'poll' || $action === 'anonymous') {
    if ($action === 'anonymous') {
        $_SESSION = [];
        register_shutdown_function(static function (): void {
            fwrite(STDOUT, json_encode(['status' => http_response_code()]));
        });
    }
    require_once __DIR__ . '/../../vendor/autoload.php';
    define('BASE_URL', '.');
    $controller = $version === 'baseline'
        ? '/var/www/output/admin-performance/baseline-source/backend/app/controllers/AdminAiIdolController.php'
        : __DIR__ . '/../../app/controllers/AdminAiIdolController.php';
    require_once $controller;
    putenv('AI_IDOL_ENDPOINT=http://127.0.0.1:8001');
    $db = (new MongoDB\Client(getenv('MONGO_URI')))->selectDatabase(getenv('MONGO_DB_NAME'));
    (new AdminAiIdolController($db))->listCampaigns();
    exit;
}
throw new RuntimeException('Unknown action.');
