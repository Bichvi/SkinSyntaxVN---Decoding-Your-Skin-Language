<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') {
    throw new RuntimeException('Dedicated local fixture required.');
}
$mode = $argv[1] ?? 'verify';
$entrypoint = $argv[2] ?? 'frontend';
$entry = match ($entrypoint) {
    'frontend' => '/var/www/frontend/public/index.php',
    'backend' => '/var/www/html/public/index.php',
    'root' => '/var/www/html/index.php',
    default => throw new InvalidArgumentException('Unknown entrypoint.'),
};
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['DOCUMENT_ROOT'] = '/var/www/frontend/public';
$_GET = ['r' => 'xulydangnhap'];
$_POST = ['email' => 'admin@admin-perf.test', 'mat_khau' => 'AdminPerfOnly#2026'];
$started = microtime(true);
register_shutdown_function(static function () use ($mode, $entrypoint, $started): void {
    if (($_SESSION['user']['role'] ?? '') !== 'admin' || !isset($_SESSION['auth_context'])) {
        throw new RuntimeException('Canonical admin login failed.');
    }
    $metrics = ['includedFiles' => count(get_included_files()), 'elapsedMs' => round((microtime(true) - $started) * 1000, 2),
        'homeControllerLoaded' => class_exists('HomeController', false)];
    $path = '/var/www/output/admin-performance/login-' . $entrypoint . '-before.json';
    if ($mode === 'baseline') {
        file_put_contents($path, json_encode($metrics));
    } else {
        $before = json_decode(file_get_contents($path), true);
        if ($metrics['homeControllerLoaded'] || $metrics['includedFiles'] >= $before['includedFiles']) {
            throw new RuntimeException('Login still loads unrelated controllers.');
        }
        echo 'BEFORE ' . json_encode($before) . "\n";
        file_put_contents('/var/www/output/admin-performance/login-' . $entrypoint . '-after.json', json_encode($metrics));
    }
    echo strtoupper($mode) . ' ' . json_encode($metrics) . "\n";
});
require $entry;
