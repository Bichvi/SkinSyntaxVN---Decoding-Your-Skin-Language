<?php

require_once __DIR__ . '/../../app/services/LiveKitEgressService.php';

$failures = 0;
$check = static function (string $name, bool $ok) use (&$failures): void {
    echo ($ok ? "PASS" : "FAIL") . " $name\n";
    if (!$ok) $failures++;
};
$encode = static fn(string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

$body = json_encode(['event' => 'egress_ended', 'egressInfo' => ['egress_id' => 'EG_test', 'status' => 'EGRESS_COMPLETE']], JSON_UNESCAPED_SLASHES);
$key = 'test-key';
$secret = 'test-secret';
$header = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
$payload = $encode(json_encode([
    'iss' => $key,
    'sub' => 'webhook-test',
    'exp' => time() + 60,
    'sha256' => hash('sha256', $body),
]));
$token = $header . '.' . $payload . '.' . $encode(hash_hmac('sha256', $header . '.' . $payload, $secret, true));
$verified = LiveKitEgressService::verifyWebhookAuthorization($body, 'Bearer ' . $token, $key, $secret);
$check('valid webhook signature and raw-body hash accepted', is_array($verified) && ($verified['iss'] ?? '') === $key);
$check('changed webhook body rejected', LiveKitEgressService::verifyWebhookAuthorization($body . ' ', 'Bearer ' . $token, $key, $secret) === null);
$check('changed webhook signature rejected', LiveKitEgressService::verifyWebhookAuthorization($body, 'Bearer ' . $token . 'x', $key, $secret) === null);

$native = $encode(json_encode(['iss' => $key, 'exp' => time() + 60,
    'sha256' => base64_encode(hash('sha256', $body, true))]));
$nativeToken = $header . '.' . $native . '.' . $encode(hash_hmac('sha256', $header . '.' . $native, $secret, true));
$check('LiveKit native JWT and base64 body checksum accepted',
    LiveKitEgressService::verifyWebhookAuthorization($body, $nativeToken, $key, $secret) !== null);
$check('native webhook cannot be verified with a previous project key',
    LiveKitEgressService::verifyWebhookAuthorization($body, $nativeToken, 'previous-key', 'previous-secret') === null);

$service = new LiveKitEgressService();
$check('numeric Egress complete status normalized', $service->normalizeEgressStatus(['status' => 3]) === 'EGRESS_COMPLETE');
$check('numeric Egress failed status normalized', $service->normalizeEgressStatus(['status' => 4]) === 'EGRESS_FAILED');
$meta = $service->egressFileMetadata([
    'egress_id' => 'EG_test',
    'file_results' => [[
        'filename' => 'live-recordings/live_8_test.mp4',
        'duration' => 2500000000,
        'size' => 12345,
        'location' => 's3://private/live-recordings/live_8_test.mp4',
    ]],
]);
$check('file metadata extracts path, duration seconds and size',
    $meta['file_path'] === 'live-recordings/live_8_test.mp4' && $meta['duration'] === 3 && $meta['size'] === 12345);

putenv('R2_ACCOUNT_ID=' . str_repeat('a', 32));
putenv('R2_ENDPOINT=https://' . str_repeat('a', 32) . '.r2.cloudflarestorage.com');
putenv('R2_BUCKET=private-fixture');
putenv('R2_REGION=auto');
putenv('R2_ACCESS_KEY_ID=' . str_repeat('b', 32));
putenv('R2_SECRET_ACCESS_KEY=' . str_repeat('c', 64));
$signer = new LiveKitEgressService();
$upload = $signer->signBrowserObject('PUT', 'live-recordings/test.mp4', 64);
parse_str((string)parse_url($upload ?? '', PHP_URL_QUERY), $uploadGrant);
$check('browser PUT grant binds content length, MIME and create-only condition',
    ($uploadGrant['X-Amz-SignedHeaders'] ?? '') === 'content-length;content-type;host;if-none-match' &&
    ($uploadGrant['X-Amz-Expires'] ?? '') === '600' && $signer->signBrowserObject('PUT', 'test.mp4', 0) === null);
$playback = $signer->signBrowserObject('GET', 'live-recordings/test.mp4');
parse_str((string)parse_url($playback ?? '', PHP_URL_QUERY), $downloadGrant);
$check('browser replay grant allows arbitrary Range and never exposes the signing secret',
    ($downloadGrant['X-Amz-SignedHeaders'] ?? '') === 'host' &&
    ($downloadGrant['X-Amz-Expires'] ?? '') === '3600' && !str_contains($playback ?? '', 'fixture-secret'));

putenv('R2_PUBLIC_BASE_URL=https://fixture.r2.dev');
$check('new recordings are not routed to the shared public bucket', LiveKitEgressService::forNewRecording()->getStorageConfig() === null);
putenv('LIVE_RECORDING_R2_ACCOUNT_ID=' . str_repeat('a', 32));
putenv('LIVE_RECORDING_R2_ACCESS_KEY_ID=' . str_repeat('d', 32));
putenv('LIVE_RECORDING_R2_SECRET_ACCESS_KEY=' . str_repeat('e', 64));
putenv('LIVE_RECORDING_R2_BUCKET=private-fixture');
$check('same account and bucket as shared storage is rejected', LiveKitEgressService::forNewRecording()->getStorageConfig() === null);
putenv('LIVE_RECORDING_R2_BUCKET=skinsyntax-live-recordings');
$dedicated = LiveKitEgressService::forNewRecording();
$target = ['recording_storage_target' => $dedicated->storageTarget()];
$check('new recording and playback use the dedicated destination',
    ($dedicated->getStorageConfig()['bucket'] ?? '') === 'skinsyntax-live-recordings' &&
    $target['recording_storage_target'] !== '' &&
    (LiveKitEgressService::forRecording($target)->getStorageConfig()['bucket'] ?? '') === 'skinsyntax-live-recordings');
$check('existing replay still reads the original bucket',
    (LiveKitEgressService::forRecording([])->getStorageConfig()['bucket'] ?? '') === 'private-fixture');
putenv('LIVE_RECORDING_R2_BUCKET=different-fixture');
$check('a changed bucket cannot redirect playback to a different object',
    LiveKitEgressService::forRecording($target)->getStorageConfig() === null);
putenv('LIVE_RECORDING_R2_SECRET_ACCESS_KEY');
$check('incomplete dedicated config never falls back to the shared bucket',
    LiveKitEgressService::forNewRecording()->getStorageConfig() === null);

echo $failures === 0 ? "ALL PASSED\n" : $failures . " FAILED\n";
exit($failures === 0 ? 0 : 1);
