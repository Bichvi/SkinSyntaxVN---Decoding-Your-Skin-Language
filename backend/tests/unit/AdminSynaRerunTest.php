<?php
declare(strict_types=1);

// Admin Syna rerun endpoints (reruns / startRerun / stopRerun): fake store, campaign lookup and clock.
// No database or network. Guard scenarios run in child processes because the real guard exits.

const RERUN_CID = 'aaaaaaaaaaaaaaaaaaaaaaaa';
const RERUN_ID = 'bbbbbbbbbbbbbbbbbbbbbbbb';

function rerunFakeStore(): object
{
    return new class {
        public array $started = [];
        public array $stopped = [];
        public ?array $active = null;
        public function active(int $now, string $campaignId = ''): ?array { return $this->active; }
        public function start(array $campaign, string $adminId, int $now): array
        {
            $this->started[] = [$campaign, $adminId, $now];
            return ['id' => RERUN_ID, 'campaign_id' => (string)$campaign['id'], 'video_url' => 'v.mp4',
                'duration_seconds' => 10, 'started_at_ts' => $now, 'ends_at_ts' => $now + 100];
        }
        public function stop(string $rerunId, string $adminId, int $now): bool
        {
            $this->stopped[] = [$rerunId, $adminId, $now];
            return true;
        }
        public function ensureIndexes(): void {}
    };
}

if (($argv[1] ?? '') === '--child') {
    $scenario = (string)($argv[2] ?? 'guest');
    $fixtureRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'skinsyntax_syna_rerun_guard_' . getmypid();
    @mkdir($fixtureRoot . '/admin/layouts', 0777, true);
    file_put_contents($fixtureRoot . '/admin/layouts/header.php', '');
    file_put_contents($fixtureRoot . '/admin/layouts/footer.php', '');
    file_put_contents($fixtureRoot . '/admin/403.php', '<?php echo "DENIED_VIEW";');
    define('BASE_URL', 'http://localhost');
    define('VIEW_DIR', $fixtureRoot);
    require_once __DIR__ . '/../../app/controllers/AdminAiIdolController.php';

    session_start();
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SESSION['admin_ai_idol_csrf'] = 'valid-token';
    $_SESSION['user'] = match ($scenario) {
        'guest' => null,
        'customer' => ['role' => 'khach_hang', 'ma_kh' => 3],
        default => ['role' => 'admin', 'ma_nv' => 'ad1'],
    };
    if ($_SESSION['user'] === null) unset($_SESSION['user']);

    $store = new class {
        public function active(int $now, string $campaignId = ''): ?array { return null; }
        public function start(array $campaign, string $adminId, int $now): array { echo 'STARTED'; return ['id' => 'x']; }
        public function stop(string $rerunId, string $adminId, int $now): bool { return true; }
        public function ensureIndexes(): void {}
    };
    $controller = new AdminAiIdolController(null);
    $controller->setRerunDeps([
        'store' => $store, 'now' => fn() => 1000,
        'campaign' => fn($id) => ['name' => 'C', 'status' => 'COMPLETED', 'platforms' => ['internal'], 'replay' => ['video_url' => 'v.mp4']],
        'liveExists' => fn() => false,
        'eligible' => fn() => [],
        'input' => fn() => ['csrf' => $scenario === 'bad_csrf' ? 'wrong' : 'valid-token', 'campaign_id' => RERUN_CID],
    ]);
    $controller->startRerun();
    exit(0);
}

ob_start();
define('BASE_URL', 'http://localhost');
session_start();
require_once __DIR__ . '/../../app/controllers/AdminAiIdolController.php';

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail): void {
    fwrite(STDOUT, ($ok ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL);
    if (!$ok) $fail++;
};

$NOW = 5000;
$goodCampaign = ['name' => 'Live thu', 'status' => 'COMPLETED', 'platforms' => ['internal'],
    'replay' => ['video_url' => 'v.mp4'], 'started_at_ts' => 100, 'ends_at_ts' => 400, 'duration_seconds' => 300];

function rerunCtl(object $store, ?array $campaign, ?array $input, bool $liveExists = false, array $eligible = []): AdminAiIdolController
{
    global $NOW;
    $c = new AdminAiIdolController(null);
    $c->setRerunDeps([
        'store' => $store, 'now' => fn() => $NOW,
        'campaign' => fn($id) => $campaign,
        'liveExists' => fn() => $liveExists,
        'eligible' => fn() => $eligible,
        'input' => fn() => $input,
    ]);
    return $c;
}
function rerunCall(AdminAiIdolController $c, string $method): array
{
    ob_start();
    http_response_code(200);
    $c->$method();
    $out = ob_get_clean();
    return [http_response_code(), json_decode($out, true)];
}
function rerunAsAdmin(): void
{
    $_SESSION['user'] = ['role' => 'admin', 'ma_nv' => 'ad1'];
    $_SESSION['admin_ai_idol_csrf'] = 'tok';
    $_SERVER['REQUEST_METHOD'] = 'POST';
}

$valid = ['csrf' => 'tok', 'campaign_id' => RERUN_CID];

// ---- start
rerunAsAdmin();
$store = rerunFakeStore();
[$code, $body] = rerunCall(rerunCtl($store, $goodCampaign, $valid), 'startRerun');
$check('start ok 200 and calls store->start once with admin id', $code === 200 && ($body['ok'] ?? false) === true
    && count($store->started) === 1 && $store->started[0][1] === 'ad1' && $store->started[0][2] === $NOW
    && $store->started[0][0]['id'] === RERUN_CID);
$check('start returns rerun block', ($body['rerun']['id'] ?? '') === RERUN_ID && ($body['rerun']['campaign_id'] ?? '') === RERUN_CID);

rerunAsAdmin();
$store = rerunFakeStore();
[$code, $body] = rerunCall(rerunCtl($store, $goodCampaign, $valid, true), 'startRerun');
$check('start 409 when a real live exists', $code === 409 && $store->started === []
    && ($body['message'] ?? '') === 'Đang có phiên Syna phát trên kênh nội bộ. Hãy kết thúc phiên đó trước.');

rerunAsAdmin();
$store = rerunFakeStore();
$store->active = ['id' => RERUN_ID, 'campaign_id' => RERUN_CID, 'ends_at_ts' => 9000];
[$code, $body] = rerunCall(rerunCtl($store, $goodCampaign, $valid), 'startRerun');
$check('start 409 when a rerun is already active', $code === 409 && $store->started === []
    && str_contains((string)($body['message'] ?? ''), 'Đang có phiên Syna'));

rerunAsAdmin();
$store = rerunFakeStore();
[$code] = rerunCall(rerunCtl($store, ['status' => 'LIVE'] + $goodCampaign, $valid), 'startRerun');
$check('start 422 when campaign is LIVE', $code === 422 && $store->started === []);

rerunAsAdmin();
$store = rerunFakeStore();
[$code] = rerunCall(rerunCtl($store, ['replay' => []] + $goodCampaign, $valid), 'startRerun');
$check('start 422 when video_url missing', $code === 422 && $store->started === []);

rerunAsAdmin();
$store = rerunFakeStore();
[$code] = rerunCall(rerunCtl($store, null, $valid), 'startRerun');
$check('start 404 when campaign missing', $code === 404 && $store->started === []);

rerunAsAdmin();
$store = rerunFakeStore();
[$code] = rerunCall(rerunCtl($store, $goodCampaign, ['campaign_id' => 'abc'] + $valid), 'startRerun');
$check('start 400 on bad campaign id', $code === 400 && $store->started === []);

rerunAsAdmin();
$store = rerunFakeStore();
[$code] = rerunCall(rerunCtl($store, $goodCampaign, null), 'startRerun');
$check('start 400 on invalid body', $code === 400 && $store->started === []);

// ---- stop
rerunAsAdmin();
$store = rerunFakeStore();
[$code, $body] = rerunCall(rerunCtl($store, null, ['csrf' => 'tok', 'rerun_id' => RERUN_ID]), 'stopRerun');
$check('stop ok 200 and calls store->stop', $code === 200 && ($body['ok'] ?? false) === true
    && count($store->stopped) === 1 && $store->stopped[0][0] === RERUN_ID && $store->stopped[0][1] === 'ad1');

[$code] = rerunCall(rerunCtl($store, null, ['csrf' => 'tok', 'rerun_id' => RERUN_ID]), 'stopRerun');
$check('stop twice both 200', $code === 200 && count($store->stopped) === 2);

rerunAsAdmin();
$store = rerunFakeStore();
[$code] = rerunCall(rerunCtl($store, null, ['csrf' => 'tok', 'rerun_id' => 'x']), 'stopRerun');
$check('stop 400 on malformed id, store untouched', $code === 400 && $store->stopped === []);

// ---- GET reruns
rerunAsAdmin();
$_SERVER['REQUEST_METHOD'] = 'GET';
$store = rerunFakeStore();
$store->active = ['id' => RERUN_ID, 'campaign_id' => RERUN_CID, 'video_url' => 'v.mp4', 'duration_seconds' => 10,
    'started_at_ts' => 4900, 'ends_at_ts' => 5100];
$eligible = [['id' => RERUN_CID, 'name' => 'Live thu', 'completed_at_ts' => 300]];
[$code, $body] = rerunCall(rerunCtl($store, $goodCampaign, null, false, $eligible), 'reruns');
$check('GET ok with now, active, campaigns', $code === 200 && ($body['ok'] ?? false) === true && ($body['now'] ?? 0) === $NOW
    && ($body['active']['rerun_id'] ?? '') === RERUN_ID && ($body['active']['campaign_id'] ?? '') === RERUN_CID
    && ($body['active']['name'] ?? '') === 'Live thu' && ($body['active']['ends_at_ts'] ?? 0) === 5100
    && ($body['campaigns'] ?? null) === $eligible);

$store = rerunFakeStore();
[$code, $body] = rerunCall(rerunCtl($store, $goodCampaign, null, false, []), 'reruns');
$check('GET with no active gives null', $code === 200 && array_key_exists('active', $body) && $body['active'] === null && $body['campaigns'] === []);

// ---- guards (child processes)
function runRerunChild(string $scenario): string
{
    $proc = proc_open([PHP_BINARY, __FILE__, '--child', $scenario], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($proc);
    return (string)$out;
}
$out = runRerunChild('guest');
$check('guest POST blocked, start not called', !str_contains($out, 'STARTED'));
$out = runRerunChild('customer');
$check('customer sees DENIED_VIEW, start not called', str_contains($out, 'DENIED_VIEW') && !str_contains($out, 'STARTED'));
$out = runRerunChild('bad_csrf');
$check('bad CSRF rejected, start not called', str_contains($out, 'CSRF') && !str_contains($out, 'STARTED'));
$out = runRerunChild('admin');
$check('admin with valid CSRF starts', str_contains($out, 'STARTED'));

ob_end_flush();
exit($fail > 0 ? 1 : 0);
