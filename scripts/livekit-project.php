<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Use from a local terminal with PHP/cURL. Never pass credentials as arguments.
require_once dirname(__DIR__) . '/backend/app/services/LiveKitEgressService.php';

$root = dirname(__DIR__);
$settings = $root . '/.env';
$connectionKeys = ['LIVEKIT_URL', 'LIVEKIT_API_KEY', 'LIVEKIT_API_SECRET', 'LIVEKIT_INTERNAL_URL'];
$hookKeys = ['LIVEKIT_EGRESS_WEBHOOK_URL', 'LIVEKIT_EGRESS_WEBHOOK_SIGNING_KEY', 'LIVEKIT_EGRESS_WEBHOOK_SIGNING_SECRET',
    'LIVEKIT_WEBHOOK_API_KEY', 'LIVEKIT_WEBHOOK_API_SECRET'];
$projectKeys = array_merge($connectionKeys, $hookKeys);

function readSettings(string $path): array {
    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) throw new RuntimeException('Không đọc được file cấu hình yêu cầu.');
    $values = [];
    foreach ($lines as $line) {
        if (!preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=(.*)$/D', $line, $match)) continue;
        $value = trim($match[2]);
        if (strlen($value) >= 2 && in_array($value[0], ["'", '"'], true) && $value[-1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        $values[$match[1]] = $value;
    }
    return [$lines, $values];
}

function installEnvironment(array $values, array $keys): void {
    foreach ($keys as $key) putenv($key . '=' . ($values[$key] ?? ''));
}

function probe(): array {
    $service = new LiveKitEgressService();
    $public = $service->checkRooms();
    $internal = LiveKitConfig::env('LIVEKIT_INTERNAL_URL') !== '' ? $service->checkRooms(null, true) : $public;
    $egress = $public['ok'] ? $service->listEgress() : ['ok' => false];
    $webhook = LiveKitConfig::env('LIVEKIT_EGRESS_WEBHOOK_URL');
    echo 'RoomService public ' . $public['code'] . ' (HTTP ' . $public['http'] . ')' . PHP_EOL;
    echo 'RoomService internal ' . $internal['code'] . ' (HTTP ' . $internal['http'] . ')' . PHP_EOL;
    echo 'Egress ListEgress ' . (!empty($egress['ok']) ? 'PASS' : 'BLOCKED') . ' · chưa xác nhận hạn mức ghi' . PHP_EOL;
    $webhookValid = $webhook === '' || (filter_var($webhook, FILTER_VALIDATE_URL) &&
        str_starts_with($webhook, 'https://') && parse_url($webhook, PHP_URL_USER) === null &&
        parse_url($webhook, PHP_URL_FRAGMENT) === null);
    $webhookKey = LiveKitConfig::env('LIVEKIT_EGRESS_WEBHOOK_SIGNING_KEY') ?: LiveKitConfig::env('LIVEKIT_WEBHOOK_API_KEY');
    $webhookSecret = LiveKitConfig::env('LIVEKIT_EGRESS_WEBHOOK_SIGNING_SECRET') ?: LiveKitConfig::env('LIVEKIT_WEBHOOK_API_SECRET');
    if ($webhookKey !== '' && $webhookKey !== LiveKitConfig::env('LIVEKIT_API_KEY') && $webhookSecret === '') $webhookValid = false;
    echo 'Webhook ' . (!$webhookValid ? 'kiểm tra URL HTTPS và cặp khóa ký' :
        ($webhook === '' ? 'dùng cấu hình project hoặc đối soát R2' : 'URL HTTPS đã có · chưa thử giao sự kiện')) . PHP_EOL;
    echo 'R2 bản ghi mới ' . (LiveKitEgressService::forNewRecording()->getStorageConfig() ? 'đã khai báo cấu hình' : 'chưa có cấu hình') . PHP_EOL;
    return [$public, $internal, $egress, $webhookValid];
}

try {
    $mode = $argv[1] ?? '--check';
    if (!in_array($mode, ['--check', '--check-candidate', '--switch'], true)) {
        throw new RuntimeException('Dùng --check hoặc --check-candidate/--switch <file ứng viên riêng>.');
    }
    $initialHash = $mode === '--switch' ? @hash_file('sha256', $settings) : null;
    [$lines, $current] = readSettings($settings);
    $storageKeys = ['R2_ACCOUNT_ID', 'R2_ENDPOINT', 'R2_BUCKET', 'R2_REGION', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY', 'R2_PUBLIC_BASE_URL',
        'LIVE_RECORDING_R2_ACCOUNT_ID', 'LIVE_RECORDING_R2_ENDPOINT', 'LIVE_RECORDING_R2_BUCKET', 'LIVE_RECORDING_R2_REGION',
        'LIVE_RECORDING_R2_ACCESS_KEY_ID', 'LIVE_RECORDING_R2_SECRET_ACCESS_KEY'];
    foreach (array_merge($projectKeys, $storageKeys) as $key) {
        $override = getenv($key);
        if ($override !== false && $override !== '') {
            if ($mode === '--switch' && in_array($key, $projectKeys, true)) {
                throw new RuntimeException('Biến môi trường đang ghi đè file .env. Hãy đổi tại môi trường quản lý biến đó.');
            }
            $current[$key] = $override;
        }
    }
    installEnvironment($current, array_merge($projectKeys, $storageKeys));

    if ($mode === '--check') {
        [$public, $internal, $egress, $webhookValid] = probe();
        exit($public['ok'] && $internal['ok'] && !empty($egress['ok']) && $webhookValid ? 0 : 2);
    }
    $candidatePath = realpath($argv[2] ?? '');
    if (!$candidatePath || str_starts_with(strtolower(str_replace('\\', '/', $candidatePath)), strtolower(str_replace('\\', '/', $root)) . '/')) {
        throw new RuntimeException('Đặt file ứng viên ngoài repository.');
    }
    [, $candidate] = readSettings($candidatePath);
    $candidate = array_intersect_key($candidate, array_flip($projectKeys));
    foreach ($projectKeys as $key) {
        $candidate[$key] ??= '';
        if (preg_match('/[\r\n"\$#]/', $candidate[$key])) throw new RuntimeException('Giá trị cấu hình chứa ký tự không được hỗ trợ.');
    }

    if ($mode === '--switch' && LiveKitConfig::valid()) {
        [$oldPublic, , $oldEgress] = probe();
        if (!$oldPublic['ok'] || empty($oldEgress['ok'])) {
            throw new RuntimeException('Không xác minh được dự án cũ đã dừng phát và dừng ghi.');
        }
        $rooms = array_merge($oldPublic['rooms'], array_map(
            static fn(array $item): string => (string)($item['room_name'] ?? $item['roomName'] ?? ''),
            array_filter($oldEgress['items'] ?? [], static fn(array $item): bool =>
                in_array($item['status'] ?? '', [0, 1, 2, 'EGRESS_STARTING', 'EGRESS_ACTIVE', 'EGRESS_ENDING'], true))
        ));
        foreach ($rooms as $room) {
            if (str_starts_with($room, 'skinsyntax_room_')) throw new RuntimeException('Dừng phiên live và đợi Egress hoàn tất trước khi đổi dự án.');
        }
    }
    installEnvironment($candidate, $projectKeys);
    [$public, $internal, $egress, $webhookValid] = probe();
    if (!$public['ok'] || !$internal['ok'] || empty($egress['ok']) || !$webhookValid) exit(2);
    if ($mode !== '--switch') exit(0);

    // Preserve the old signer if this installation previously used LiveKit's
    // secret for replay links. R2 settings and existing recording rows stay put.
    if (empty($current['LIVE_RECORDING_PLAYBACK_SECRET'])) {
        $candidate['LIVE_RECORDING_PLAYBACK_SECRET'] = ($current['LIVEKIT_API_SECRET'] ?? '') ?: bin2hex(random_bytes(32));
    }
    $output = array_values(array_filter($lines, static function (string $line) use ($candidate): bool {
        return !preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=/', $line, $m) || !array_key_exists($m[1], $candidate);
    }));
    foreach ($candidate as $key => $value) {
        if (preg_match('/[\r\n"]/', $value)) throw new RuntimeException('Khóa phát lại cũ không thể tự động sao chép.');
        $output[] = $key . '="' . $value . '"';
    }
    $tmp = $settings . '.livekit-' . bin2hex(random_bytes(8));
    $previousMask = umask(0077);
    try {
        if ($initialHash === false || @hash_file('sha256', $settings) !== $initialHash) {
            throw new RuntimeException('File .env đã thay đổi trong lúc kiểm tra. Hãy chạy lại lệnh đổi dự án.');
        }
        if (@file_put_contents($tmp, implode(PHP_EOL, $output) . PHP_EOL, LOCK_EX) === false || !@rename($tmp, $settings)) {
            throw new RuntimeException('Không thay được .env. Kiểm tra quyền ghi và các tiến trình đang giữ file.');
        }
    } finally {
        umask($previousMask);
        if (is_file($tmp)) @unlink($tmp);
    }
    echo 'Đã lưu .env. Nạp lại tiến trình chạy ứng dụng rồi thử Studio và hai tài khoản xem.' . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof RuntimeException ? $error->getMessage() : 'Không kiểm tra được cấu hình LiveKit.') . PHP_EOL);
    exit(1);
}
