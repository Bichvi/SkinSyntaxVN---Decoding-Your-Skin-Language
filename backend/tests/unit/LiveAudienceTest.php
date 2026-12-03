<?php
declare(strict_types=1);

// Pure authorization regression tests: synthetic identities, no database or network.
$role = 'guest';
$user = [];
function current_role(): string { return $GLOBALS['role']; }
function current_user(): array { return $GLOBALS['user']; }
require_once __DIR__ . '/../../app/controllers/LiveController.php';
$audience = new ReflectionMethod(LiveController::class, 'liveAudience');
$canView = new ReflectionMethod(LiveController::class, 'canViewLive');
$controller = new LiveController(null);
$room = ['publisher_staff_id' => 'fixture-host', 'live_staff' => [
    'fixture-mod' => ['moderate' => true],
    'fixture-assistant' => ['pin' => true, 'voucher' => true],
]];
$cases = [
    ['guest', [], false, false, false, false],
    ['khachhang', ['ma_kh' => 'fixture-customer'], false, false, false, false],
    ['nhanvien', ['ma_nv' => 'fixture-other'], false, false, false, false],
    ['nhanvien', ['ma_nv' => 'fixture-host'], true, true, true, false],
    ['nhanvien', ['ma_nv' => 'fixture-mod'], false, true, false, false],
    ['nhanvien', ['ma_nv' => 'fixture-assistant'], false, false, true, true],
    ['admin', ['id' => 'fixture-admin'], true, true, true, true],
];
$fail = 0;
foreach ($cases as [$role, $user, $publish, $moderate, $pin, $voucher]) {
    $actual = $audience->invoke($controller, $room);
    $ok = $actual['publish'] === $publish && $actual['moderate'] === $moderate &&
        $actual['pin'] === $pin && $actual['voucher'] === $voucher;
    echo ($ok ? 'PASS' : 'FAIL') . ' role=' . $role . ' publication, moderation, product and voucher boundaries' . PHP_EOL;
    if (!$ok) $fail++;
    $allowed = $publish || $moderate || $pin || $voucher;
    $ok = $canView->invoke($controller, $room + ['quyen_xem' => 'private']) === $allowed &&
        $canView->invoke($controller, $room + ['quyen_xem' => 'public']) === true;
    echo ($ok ? 'PASS' : 'FAIL') . ' private replay audience for ' . $role . PHP_EOL;
    if (!$ok) $fail++;
}

$validPlayback = new ReflectionMethod(LiveController::class, 'validRecordingPlaybackSignature');
putenv('LIVE_RECORDING_PLAYBACK_SECRET=fixture-playback-key');
putenv('LIVEKIT_API_SECRET=fixture-first-project');
$expires = time() + 120;
$_GET = ['exp' => (string)$expires, 'sig' => hash_hmac('sha256', 'recorded-room|' . $expires, 'fixture-playback-key')];
$firstProject = $validPlayback->invoke($controller, 'recorded-room');
putenv('LIVEKIT_API_SECRET=fixture-second-project');
$ok = $firstProject && $validPlayback->invoke($controller, 'recorded-room') &&
    !$validPlayback->invoke($controller, 'another-room');
echo ($ok ? 'PASS' : 'FAIL') . ' replay signature survives a LiveKit project change and stays room scoped' . PHP_EOL;
if (!$ok) $fail++;
exit($fail ? 1 : 0);
