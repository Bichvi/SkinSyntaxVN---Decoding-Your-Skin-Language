<?php
declare(strict_types=1);

// SynaRerun: pure logic plus store calls against a recording fake collection. No database or network.

require_once __DIR__ . '/../../app/services/SynaRerun.php';

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail): void {
    fwrite(STDOUT, ($ok ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL);
    if (!$ok) $fail++;
};

// rerunLength
$check('rerunLength 1000..2800 = 1800', SynaRerun::rerunLength(1000, 2800) === 1800);
$check('rerunLength 0,0 falls back to 1800', SynaRerun::rerunLength(0, 0) === 1800);
$check('rerunLength short clamps to 60', SynaRerun::rerunLength(1000, 1010) === 60);
$check('rerunLength long clamps to 43200', SynaRerun::rerunLength(0, 100000) === 43200);
$check('rerunLength reversed falls back to 1800', SynaRerun::rerunLength(2000, 1000) === 1800);

// isEligible
$ok = ['platforms' => ['internal'], 'status' => 'COMPLETED', 'replay' => ['video_url' => 'https://x/a.mp4']];
$check('isEligible COMPLETED', SynaRerun::isEligible($ok) === true);
$check('isEligible PARTIAL_FAILURE', SynaRerun::isEligible(['status' => 'PARTIAL_FAILURE'] + $ok) === true);
$check('isEligible without internal', SynaRerun::isEligible(['platforms' => ['facebook']] + $ok) === false);
$check('isEligible LIVE status', SynaRerun::isEligible(['status' => 'LIVE'] + $ok) === false);
$check('isEligible empty video_url', SynaRerun::isEligible(['replay' => ['video_url' => '']] + $ok) === false);
$check('isEligible missing replay', SynaRerun::isEligible(['platforms' => ['internal'], 'status' => 'COMPLETED']) === false);

// isActive
$r = ['started_at_ts' => 100, 'ends_at_ts' => 200];
$check('isActive now == start', SynaRerun::isActive($r, 100) === true);
$check('isActive now == end-1', SynaRerun::isActive($r, 199) === true);
$check('isActive now == end', SynaRerun::isActive($r, 200) === false);
$check('isActive before start', SynaRerun::isActive($r, 99) === false);

// liveView
$base = ['id' => 'c1', 'name' => 'Deal', 'product_ids' => ['P1'], 'numbers' => ['a' => 1], 'program' => ['x' => 1],
    'status' => 'COMPLETED', 'started_at_ts' => 1, 'ends_at_ts' => 2, 'duration_seconds' => 1];
$rerun = ['id' => 'r1', 'video_url' => 'https://x/a.mp4', 'started_at_ts' => 5000, 'ends_at_ts' => 6800, 'duration_seconds' => 1800];
$view = SynaRerun::liveView($rerun, $base);
$check('liveView keeps base fields', $view['id'] === 'c1' && $view['name'] === 'Deal' && $view['product_ids'] === ['P1']
    && $view['numbers'] === ['a' => 1] && $view['program'] === ['x' => 1]);
$check('liveView overrides timing', $view['started_at_ts'] === 5000 && $view['ends_at_ts'] === 6800 && $view['duration_seconds'] === 1800.0);
$check('liveView status LIVE', $view['status'] === 'LIVE');
$check('liveView video_url and rerun_id', $view['video_url'] === 'https://x/a.mp4' && $view['rerun_id'] === 'r1');
$check('liveView does not mutate base', $base['status'] === 'COMPLETED');

// Fake store
$calls = [];
$findResult = null;
$coll = new class($calls, $findResult) {
    public array $calls;
    public $findResult;
    public function __construct(&$calls, &$find) { $this->calls = &$calls; $this->findResult = &$find; }
    public function insertOne($doc, $opts = []) {
        $this->calls[] = ['insertOne', $doc];
        return new class { public function getInsertedId() { return new MongoDB\BSON\ObjectId('bbbbbbbbbbbbbbbbbbbbbbbb'); } };
    }
    public function updateOne($f, $u, $opts = []) {
        $this->calls[] = ['updateOne', $f, $u];
        return new class { public function getModifiedCount() { return 1; } };
    }
    public function findOne($f, $opts = []) { $this->calls[] = ['findOne', $f, $opts]; return $this->findResult; }
    public function createIndex($k, $o = []) { $this->calls[] = ['createIndex', $k, $o]; return 'x'; }
};
$db = new class($coll) {
    public $ai_live_reruns;
    public function __construct($c) { $this->ai_live_reruns = $c; }
};
$svc = new SynaRerun($db);
$ms = fn($v) => (int)$v->toDateTime()->format('U');

$campaign = ['id' => 'aaaaaaaaaaaaaaaaaaaaaaaa', 'started_at_ts' => 1000, 'ends_at_ts' => 2800, 'duration_seconds' => 1800,
    'replay' => ['video_url' => 'https://x/a.mp4', 'duration' => 1234]];
$out = $svc->start($campaign, 'ad1', 5000);
$ins = $calls[0][1] ?? [];
$check('start inserts campaign_id/video_url/created_by',
    ($ins['campaign_id'] ?? '') === 'aaaaaaaaaaaaaaaaaaaaaaaa' && ($ins['video_url'] ?? '') === 'https://x/a.mp4' && ($ins['created_by'] ?? '') === 'ad1');
$check('start ends-started equals rerunLength',
    $ms($ins['ends_at']) - $ms($ins['started_at']) === SynaRerun::rerunLength(1000, 2800) && $ms($ins['started_at']) === 5000);
$check('start duration_seconds from replay.duration', ($ins['duration_seconds'] ?? 0) === 1234.0);
$check('start returns active shape', $out === ['id' => 'bbbbbbbbbbbbbbbbbbbbbbbb', 'campaign_id' => 'aaaaaaaaaaaaaaaaaaaaaaaa',
    'video_url' => 'https://x/a.mp4', 'duration_seconds' => 1234.0, 'started_at_ts' => 5000, 'ends_at_ts' => 6800]);

$calls = [];
$campaign['replay'] = ['video_url' => 'https://x/a.mp4', 'duration' => 187.6];
$fracOut = $svc->start($campaign, 'ad1', 5000);
$check('start keeps fractional replay.duration', ($calls[0][1]['duration_seconds'] ?? 0) === 187.6 && $fracOut['duration_seconds'] === 187.6);

$calls = [];
$campaign['replay'] = ['video_url' => 'https://x/a.mp4'];
$svc->start($campaign, 'ad1', 5000);
$check('start duration falls back to campaign duration_seconds', ($calls[0][1]['duration_seconds'] ?? 0) === 1800.0);

$calls = [];
$check('stop returns true', $svc->stop('bbbbbbbbbbbbbbbbbbbbbbbb', 'ad1', 7000) === true);
$f = $calls[0][1] ?? []; $set = $calls[0][2]['$set'] ?? [];
$check('stop filter has ends_at > now', isset($f['ends_at']['$gt']) && $ms($f['ends_at']['$gt']) === 7000);
$check('stop sets ended_at/ended_by/ends_at', isset($set['ended_at'], $set['ended_by'], $set['ends_at']) && $set['ended_by'] === 'ad1' && $ms($set['ends_at']) === 7000);

$calls = [];
$findResult = null;
$check('active null when none', $svc->active(7000) === null);
$f = $calls[0][1] ?? []; $o = $calls[0][2] ?? [];
$check('active filter started_at<=now and ends_at>now', $ms($f['started_at']['$lte']) === 7000 && $ms($f['ends_at']['$gt']) === 7000 && !isset($f['campaign_id']));
$check('active sorts started_at -1', ($o['sort']['started_at'] ?? 0) === -1);

$calls = [];
$findResult = ['_id' => new MongoDB\BSON\ObjectId('bbbbbbbbbbbbbbbbbbbbbbbb'), 'campaign_id' => 'aaaaaaaaaaaaaaaaaaaaaaaa',
    'video_url' => 'https://x/a.mp4', 'duration_seconds' => 1800,
    'started_at' => new MongoDB\BSON\UTCDateTime(5000 * 1000), 'ends_at' => new MongoDB\BSON\UTCDateTime(6800 * 1000)];
$got = $svc->active(5100, 'aaaaaaaaaaaaaaaaaaaaaaaa');
$check('active adds campaign_id filter', ($calls[0][1]['campaign_id'] ?? '') === 'aaaaaaaaaaaaaaaaaaaaaaaa');
$check('active returns whole seconds shape', $got === ['id' => 'bbbbbbbbbbbbbbbbbbbbbbbb', 'campaign_id' => 'aaaaaaaaaaaaaaaaaaaaaaaa',
    'video_url' => 'https://x/a.mp4', 'duration_seconds' => 1800.0, 'started_at_ts' => 5000, 'ends_at_ts' => 6800]);

$calls = [];
$findResult['duration_seconds'] = 187.6;
$check('active keeps fractional duration_seconds', ($svc->active(5100)['duration_seconds'] ?? 0) === 187.6);

$calls = [];
$svc->ensureIndexes();
$check('ensureIndexes ends_at -1', ($calls[0][1] ?? null) === ['ends_at' => -1]);

exit($fail > 0 ? 1 : 0);
