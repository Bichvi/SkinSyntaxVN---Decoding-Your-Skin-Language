<?php
declare(strict_types=1);

// SynaRerun against a local MongoDB. Runs only for 127.0.0.1 and a skinsyntax_live_test_* database.
// MONGO_URI=mongodb://127.0.0.1:27017 MONGO_DB_NAME=skinsyntax_live_test_rerun php backend/tests/integration/syna_rerun_store_test.php

$uri = (string)getenv('MONGO_URI');
$dbName = (string)getenv('MONGO_DB_NAME');
if (strpos($uri, '127.0.0.1') === false || strpos($dbName, 'skinsyntax_live_test_') !== 0) {
    fwrite(STDOUT, "SKIP: needs MONGO_URI on 127.0.0.1 and MONGO_DB_NAME starting with skinsyntax_live_test_" . PHP_EOL);
    exit(0);
}

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/app/services/SynaRerun.php';

$client = new MongoDB\Client($uri);
$db = $client->selectDatabase($dbName);

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail): void {
    fwrite(STDOUT, ($ok ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL);
    if (!$ok) $fail++;
};

try {
    $svc = new SynaRerun($db);
    $svc->ensureIndexes();
    $now = 1000000;
    $cid = 'aaaaaaaaaaaaaaaaaaaaaaaa';

    $check('no active before start', $svc->active($now) === null);

    $started = $svc->start([
        'id' => $cid, 'started_at_ts' => 1000, 'ends_at_ts' => 2800, 'duration_seconds' => 1800,
        'replay' => ['video_url' => 'https://x/a.mp4', 'duration' => 1700],
    ], 'ad1', $now);
    $seen = $svc->active($now + 10);
    $check('active sees started rerun', $seen !== null && $seen['id'] === $started['id'] && $seen['ends_at_ts'] === $now + 1800);
    $check('active scoped to other campaign is null', $svc->active($now + 10, 'bbbbbbbbbbbbbbbbbbbbbbbb') === null);
    $check('active null after end time', $svc->active($now + 1800) === null);

    $check('stop returns true', $svc->stop($started['id'], 'ad1', $now + 20) === true);
    $check('active null after stop', $svc->active($now + 21) === null);
    $check('second stop still true', $svc->stop($started['id'], 'ad1', $now + 30) === true);
    $check('invalid id stop does not throw', $svc->stop('not-an-id', 'ad1', $now) === false);
} finally {
    $client->dropDatabase($dbName);
}

exit($fail > 0 ? 1 : 0);
