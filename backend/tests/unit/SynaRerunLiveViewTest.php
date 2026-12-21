<?php
declare(strict_types=1);

// LiveController::resolveAiIdolLive and SynaRerun::liveView: pure logic, no database or network.

require_once dirname(__DIR__, 2) . '/app/controllers/LiveController.php';
require_once dirname(__DIR__, 2) . '/app/services/SynaRerun.php';

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail): void {
    fwrite(STDOUT, ($ok ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL);
    if (!$ok) $fail++;
};

$real = ['id' => 'real1', 'name' => 'Real', 'status' => 'LIVE', 'started_at_ts' => 10, 'ends_at_ts' => 20, 'duration_seconds' => 10.0];
$base = ['id' => 'camp1', 'name' => 'Base', 'status' => 'COMPLETED', 'started_at_ts' => 1, 'ends_at_ts' => 2, 'duration_seconds' => 1.0, 'product_ids' => ['p1']];
$rerun = ['id' => 'rr1', 'campaign_id' => 'camp1', 'video_url' => 'https://r2.example/v.mp4', 'duration_seconds' => 1800, 'started_at_ts' => 1000, 'ends_at_ts' => 2800];

$check('real live wins', LiveController::resolveAiIdolLive($real, $rerun, $base) === $real);

$view = LiveController::resolveAiIdolLive(null, $rerun, $base);
$check('rerun view equals liveView', $view === SynaRerun::liveView($rerun, $base));
$check('rerun view is LIVE with video_url', ($view['status'] ?? '') === 'LIVE' && ($view['video_url'] ?? '') === 'https://r2.example/v.mp4');
$check('rerun view keeps campaign id and rerun id', ($view['id'] ?? '') === 'camp1' && ($view['rerun_id'] ?? '') === 'rr1');
$check('rerun view uses rerun window', ($view['started_at_ts'] ?? 0) === 1000 && ($view['ends_at_ts'] ?? 0) === 2800);
$check('missing base campaign gives null', LiveController::resolveAiIdolLive(null, $rerun, null) === null);
$check('nothing gives null', LiveController::resolveAiIdolLive(null, null, null) === null);
$check('real live without rerun', LiveController::resolveAiIdolLive($real, null, null) === $real);

$check('liveView keeps fractional duration', SynaRerun::liveView(['duration_seconds' => 187.6] + $rerun, $base)['duration_seconds'] === 187.6);

// Another real campaign is LIVE (anyRealLive) -> rerun must not be served.
$check('rerun suppressed when a real live exists elsewhere', LiveController::resolveAiIdolLive(null, $rerun, $base, true) === null);
$check('rerun served when no real live exists', LiveController::resolveAiIdolLive(null, $rerun, $base, false) === SynaRerun::liveView($rerun, $base));
$check('real live still wins with anyRealLive', LiveController::resolveAiIdolLive($real, $rerun, $base, true) === $real);

$partial = SynaRerun::liveView(['id' => 'x'], $base);
$check('liveView tolerates missing numeric keys', $partial['started_at_ts'] === 0 && $partial['ends_at_ts'] === 0 && $partial['duration_seconds'] === 0.0);

exit($fail > 0 ? 1 : 0);
