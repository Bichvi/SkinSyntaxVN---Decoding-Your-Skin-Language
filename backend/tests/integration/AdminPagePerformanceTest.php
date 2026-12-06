<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') {
    throw new RuntimeException('Dedicated admin performance fixture required.');
}
require_once __DIR__ . '/../../vendor/autoload.php';
final class AdminPageCommands implements MongoDB\Driver\Monitoring\CommandSubscriber {
    public int $count = 0;
    public function __construct(private int $rttMs) {}
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event): void {
        $this->count++;
        if ($this->rttMs) usleep($this->rttMs * 1000);
    }
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event): void {}
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event): void {}
}
$mode = $argv[1] ?? 'verify';
$rttMs = (int)(getenv('ADMIN_PERF_RTT_MS') ?: 0);
if (!in_array($rttMs, [0, 10, 25], true)) throw new RuntimeException('Unsupported fixture latency.');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['DOCUMENT_ROOT'] = '/var/www/frontend/public';
$_GET = ['r' => 'admin_dashboard'];
session_start();
$_SESSION = ['user' => ['id' => 'staff-1', 'ma_nv' => 1, 'email' => 'admin@admin-perf.test', 'role' => 'admin'],
    'auth_context' => ['account_collection' => 'nhan_vien', 'account_id' => 'admin', 'account_id_type' => 'string', 'auth_version' => 0]];
ob_start(static fn(string $html): string => '');
$monitor = new AdminPageCommands($rttMs);
MongoDB\Driver\Monitoring\addSubscriber($monitor);
$started = microtime(true);
register_shutdown_function(static function () use ($monitor, $mode, $rttMs, $started): void {
    if (strpos((string)ob_get_contents(), 'id="adminSalesChart"') === false || http_response_code() >= 400) {
        throw new RuntimeException('Real authenticated dashboard did not render.');
    }
    $metrics = ['commands' => $monitor->count, 'elapsedMs' => round((microtime(true) - $started) * 1000, 2), 'simulatedRttMs' => $rttMs];
    $suffix = $rttMs ? '-rtt-' . $rttMs : '';
    $beforePath = '/var/www/output/admin-performance/page-before' . $suffix . '.json';
    if ($mode === 'baseline') file_put_contents($beforePath, json_encode($metrics));
    else {
        $before = json_decode(file_get_contents($beforePath), true);
        if ($metrics['commands'] >= $before['commands']) throw new RuntimeException('Full-page query count did not improve.');
        file_put_contents('/var/www/output/admin-performance/page-after' . $suffix . '.json', json_encode($metrics));
        fwrite(STDOUT, 'BEFORE ' . json_encode($before) . "\n");
    }
    fwrite(STDOUT, strtoupper($mode) . ' ' . json_encode($metrics) . "\n");
});
require '/var/www/frontend/public/index.php';
