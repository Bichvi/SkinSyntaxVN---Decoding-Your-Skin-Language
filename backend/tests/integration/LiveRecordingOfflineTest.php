<?php
declare(strict_types=1);

// Run with php -n. This transport has no network implementation and loads no .env.
if (extension_loaded('curl') && !str_contains((string)ini_get('disable_functions'), 'curl_init')) {
    fwrite(STDERR, "Run with php -n and disable native curl functions when statically compiled.\n");
    exit(2);
}
foreach (['CURLOPT_POST','CURLOPT_RETURNTRANSFER','CURLOPT_TIMEOUT','CURLOPT_CONNECTTIMEOUT',
    'CURLOPT_HTTPHEADER','CURLOPT_POSTFIELDS','CURLOPT_NOBODY','CURLOPT_FOLLOWLOCATION',
    'CURLOPT_HEADERFUNCTION','CURLOPT_CUSTOMREQUEST','CURLOPT_WRITEFUNCTION','CURLINFO_HTTP_CODE'] as $i => $name) {
    if (!defined($name)) define($name, $i + 100);
}
$requests = [];
$objectExists = false;
$r2Status = 200;
$livekitStatus = 200;
$rangeStatus = 206;
$lastPayload = [];
// Conditional declarations let CI lint this file with native curl loaded.
// The runtime guard above still requires the offline transport when executing it.
if (!function_exists('curl_init')) {
function curl_init(string $url): object { return (object)['url' => $url, 'options' => [], 'status' => 0]; }
function curl_setopt_array(object $curl, array $options): bool { $curl->options = $options; return true; }
function curl_getinfo(object $curl, int $option): int { return $curl->status; }
function curl_error(object $curl): string { return ''; }
function curl_close(object $curl): void {}
function curl_exec(object $curl) {
    global $requests, $objectExists, $r2Status, $livekitStatus, $lastPayload, $rangeStatus;
    $path = parse_url($curl->url, PHP_URL_PATH);
    $requests[] = $path;
    if (str_starts_with($path, '/twirp/')) {
        $curl->status = $livekitStatus;
        $lastPayload = json_decode($curl->options[CURLOPT_POSTFIELDS], true);
        if ($livekitStatus !== 200) return '{"code":"unauthenticated"}';
        return str_ends_with($path, '/StartEgress') ? '{"egress_id":"EG_fixture","status":"EGRESS_STARTING"}' : '{"rooms":[]}';
    }
    $isObject = str_contains($path, '/live-recordings/');
    $curl->status = $r2Status !== 200 ? $r2Status : ($isObject && !$objectExists ? 404 : 200);
    if (isset($curl->options[CURLOPT_WRITEFUNCTION]) && $curl->status === 200) $curl->status = $rangeStatus;
    if (isset($curl->options[CURLOPT_HEADERFUNCTION])) {
        $header = $curl->options[CURLOPT_HEADERFUNCTION];
        $header($curl, "HTTP/1.1 {$curl->status} Result\r\n");
        $header($curl, "Content-Type: video/mp4\r\n");
        $header($curl, "Content-Length: 64\r\n");
        $header($curl, "ETag: fixture-etag\r\n");
        $header($curl, $curl->status === 416 ? "Content-Range: bytes */64\r\n" : "Content-Range: bytes 0-15/64\r\n");
        $header($curl, "\r\n");
    }
    if (isset($curl->options[CURLOPT_WRITEFUNCTION])) $curl->options[CURLOPT_WRITEFUNCTION]($curl, 'fixture-content!');
    return true;
}
}
function current_role(): string { return $GLOBALS['role'] ?? 'guest'; }
function current_user(): array { return []; }
if (!function_exists('mb_substr')) {
    function mb_substr(string $value, int $start, int $length): string { return substr($value, $start, $length); }
}
define('BASE_URL', 'https://fixture.example');
require __DIR__ . '/../../app/controllers/LiveController.php';
require __DIR__ . '/../unit/support/FakeMongo.php';
$fail = 0;
$check = static function (string $label, bool $ok) use (&$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$ok) $fail++;
};
$env = [
    'LIVE_RECORDING_R2_ACCOUNT_ID' => str_repeat('a', 32),
    'LIVE_RECORDING_R2_ENDPOINT' => 'https://' . str_repeat('a', 32) . '.r2.cloudflarestorage.com',
    'LIVE_RECORDING_R2_BUCKET' => 'skinsyntax-live-recordings',
    'LIVE_RECORDING_R2_REGION' => 'auto',
    'LIVE_RECORDING_R2_ACCESS_KEY_ID' => str_repeat('b', 32),
    'LIVE_RECORDING_R2_SECRET_ACCESS_KEY' => str_repeat('c', 64),
    'LIVE_RECORDING_PLAYBACK_SECRET' => 'fixture-playback',
    'LIVEKIT_URL' => 'wss://fixture.livekit.cloud',
    'LIVEKIT_API_KEY' => 'fixture-key',
    'LIVEKIT_API_SECRET' => 'fixture-secret',
    'LIVEKIT_EGRESS_WEBHOOK_URL' => 'https://fixture.example/index.php?r=api_live_egress_webhook',
    'LIVEKIT_EGRESS_WEBHOOK_SIGNING_KEY' => 'fixture-key',
    'LIVEKIT_EGRESS_WEBHOOK_SIGNING_SECRET' => 'fixture-secret',
];
foreach ($env as $key => $value) putenv("$key=$value");
foreach (['R2_ACCOUNT_ID','R2_ENDPOINT','R2_BUCKET','R2_ACCESS_KEY_ID','R2_SECRET_ACCESS_KEY',
    'LIVEKIT_INTERNAL_URL','LIVEKIT_WEBHOOK_API_KEY','LIVEKIT_WEBHOOK_API_SECRET'] as $key) putenv($key);
$check('valid dedicated config passes authenticated read-only probes', LiveKitEgressService::forNewRecording()->checkRecordingReadiness()['ok']);
foreach (['LIVE_RECORDING_R2_ACCOUNT_ID','LIVE_RECORDING_R2_BUCKET','LIVE_RECORDING_R2_ACCESS_KEY_ID',
    'LIVE_RECORDING_R2_SECRET_ACCESS_KEY','LIVEKIT_URL','LIVEKIT_API_KEY','LIVEKIT_API_SECRET',
    'LIVEKIT_EGRESS_WEBHOOK_URL','LIVE_RECORDING_PLAYBACK_SECRET'] as $key) {
    putenv("$key=");
    $before = count($requests);
    $result = LiveKitEgressService::forNewRecording()->startRoomRecording('fixture-room', '42');
    $check("missing $key blocks start before network", !$result['ok'] && count($requests) === $before);
    putenv("$key={$env[$key]}");
}
foreach ([
    ['LIVE_RECORDING_R2_ENDPOINT', 'https://' . str_repeat('d', 32) . '.r2.cloudflarestorage.com'],
    ['LIVE_RECORDING_R2_ENDPOINT', $env['LIVE_RECORDING_R2_ENDPOINT'] . '/bad'],
    ['LIVE_RECORDING_R2_ENDPOINT', $env['LIVE_RECORDING_R2_ENDPOINT'] . '?bad=1'],
    ['LIVE_RECORDING_R2_BUCKET', 'shared-public-bucket'],
    ['LIVE_RECORDING_R2_ACCESS_KEY_ID', 'placeholder-key'],
    ['LIVE_RECORDING_R2_SECRET_ACCESS_KEY', 'placeholder-secret'],
    ['LIVE_RECORDING_R2_REGION', 'invalid-region'],
    ['LIVEKIT_URL', 'wss://user@fixture.livekit.cloud'],
    ['LIVEKIT_API_KEY', 'key with spaces'],
    ['LIVEKIT_EGRESS_WEBHOOK_SIGNING_KEY', 'other-project'],
    ['LIVEKIT_EGRESS_WEBHOOK_SIGNING_SECRET', 'other-secret'],
    ['LIVEKIT_EGRESS_WEBHOOK_URL', 'http://fixture.example/webhook'],
] as [$key, $value]) {
    putenv("$key=$value");
    $before = count($requests);
    $result = LiveKitEgressService::forNewRecording()->startRoomRecording('fixture-room', '42');
    $check("invalid $key fails closed", !$result['ok'] && count($requests) === $before);
    putenv("$key={$env[$key]}");
}
$r2Status = 403;
$before = count($requests);
$check('well-formed but rejected R2 credentials block StartEgress',
    !LiveKitEgressService::forNewRecording()->startRoomRecording('fixture-room', '42')['ok'] &&
    !in_array('/twirp/livekit.Egress/StartEgress', array_slice($requests, $before), true));
$r2Status = 200;
$livekitStatus = 401;
$before = count($requests);
$check('credentials from wrong LiveKit project block StartEgress',
    !LiveKitEgressService::forNewRecording()->startRoomRecording('fixture-room', '42')['ok'] &&
    !in_array('/twirp/livekit.Egress/StartEgress', array_slice($requests, $before), true));
$livekitStatus = 200;
$service = LiveKitEgressService::forNewRecording();
$start = $service->startRoomRecording('fixture-room', '42');
$check('StartEgress uses dedicated MP4 output and consistent webhook key', $start['ok'] &&
    $lastPayload['storage']['s3']['bucket'] === 'skinsyntax-live-recordings' &&
    $lastPayload['outputs'][0]['file']['file_type'] === 'MP4' &&
    $lastPayload['webhooks'][0]['signing_key'] === $env['LIVEKIT_API_KEY']);
$db = new FakeDb();
$db->phien_live->docs[] = ['ma_phong' => '42', 'trang_thai' => 'ended', 'recording_status' => 'processing',
    'recording_storage' => 'r2', 'recording_storage_target' => $service->storageTarget(),
    'recording_file_path' => $start['file_path'], 'egress_id' => $start['egress_id']];
$model = new PhienLive($db);
$controller = new LiveController($db);
$sync = new ReflectionMethod(LiveController::class, 'syncLiveRecording');
$event = ['egress_id' => 'EG_fixture', 'status' => 'EGRESS_COMPLETE',
    'file_results' => [['duration' => '3000000000', 'startedAt' => '1700000000000000000', 'endedAt' => '1700000003000000000']]];
$raw = json_encode(['event' => 'egress_ended', 'egressInfo' => $event]);
$encode = static fn(string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
$header = $encode('{"alg":"HS256"}');
$payload = $encode(json_encode(['iss' => $env['LIVEKIT_API_KEY'], 'exp' => time() + 60,
    'sha256' => base64_encode(hash('sha256', $raw, true))]));
$jwt = $header . '.' . $payload . '.' . $encode(hash_hmac('sha256', $header . '.' . $payload, $env['LIVEKIT_API_SECRET'], true));
$check('completion webhook verifies with effective project pair', $service->verifyWebhook($raw, $jwt) !== null);
$check('tampered completion webhook is rejected before metadata processing', $service->verifyWebhook($raw . ' ', $jwt) === null);
$check('missing R2 object cannot become replay_ready', !$sync->invoke($controller, $model, $model->findById('42'), $event)['available']);
$objectExists = true;
$result = $sync->invoke($controller, $model, $model->findById('42'), $event);
$live = $model->findById('42');
$check('completed event and authenticated object persist replay metadata', $result['available'] &&
    $live['recording_duration'] === 3 && $live['recording_started_at'] === 1700000000 &&
    $live['recording_ended_at'] === 1700000003 && $live['recording_size'] === 64 &&
    $live['recording_storage_target'] === $service->storageTarget());
$url = new ReflectionMethod(LiveController::class, 'recordingPlaybackUrl');
parse_str(parse_url($url->invoke($controller, '42'), PHP_URL_QUERY), $_GET);
$sig = new ReflectionMethod(LiveController::class, 'validRecordingPlaybackSignature');
$check('published playback signature is room scoped', $sig->invoke($controller, '42') && !$sig->invoke($controller, '43'));
$_GET['exp'] = time() - 1;
$check('expired playback is denied', !$sig->invoke($controller, '42'));
$view = new ReflectionMethod(LiveController::class, 'canViewLive');
$check('unauthorized guest cannot view a private replay', !$view->invoke($controller, $live + ['quyen_xem' => 'private']));
foreach ([206, 416] as $rangeStatus) {
    $http = 0; $headers = []; $body = '';
    $stream = $service->streamObject($start['file_path'], 'GET', 'bytes=0-15',
        static function (int $status, array $h) use (&$http, &$headers): void { $http = $status; $headers = $h; },
        static function (string $chunk) use (&$body): int { $body .= $chunk; return strlen($chunk); });
    $check("Range preserves HTTP $rangeStatus and Content-Range", $stream['ok'] && $http === $rangeStatus &&
        isset($headers['content-range']) && ($rangeStatus === 206 || $body === ''));
}
echo "FAILURES=$fail\n";
exit($fail ? 1 : 0);
