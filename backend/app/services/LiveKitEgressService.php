<?php
require_once __DIR__ . '/LiveKitConfig.php';

/**
 * LiveKit Egress + S3-compatible storage client.
 *
 * A playback URL is deliberately not created while an egress is starting.
 * Replay becomes publishable only after a HEAD request proves that the output
 * exists and is a non-empty video/mp4 object.
 */
class LiveKitEgressService {
    private const DEDICATED_PREFIX = 'LIVE_RECORDING_R2_';
    private string $host = '';
    private string $apiKey = '';
    private string $apiSecret = '';
    private ?array $s3Config = null;
    private string $storageTarget = '';
    private string $webhookApiKey = '';
    private string $webhookApiSecret = '';

    public function __construct() {
        $env = [LiveKitConfig::class, 'env'];
        $this->host = LiveKitConfig::httpUrl(LiveKitConfig::publicUrl());
        $this->apiKey = trim($env('LIVEKIT_API_KEY'));
        $this->apiSecret = trim($env('LIVEKIT_API_SECRET'));
        $this->webhookApiKey = trim($env('LIVEKIT_EGRESS_WEBHOOK_SIGNING_KEY')) ?: (trim($env('LIVEKIT_WEBHOOK_API_KEY')) ?: $this->apiKey);
        $this->webhookApiSecret = trim($env('LIVEKIT_EGRESS_WEBHOOK_SIGNING_SECRET')) ?: (trim($env('LIVEKIT_WEBHOOK_API_SECRET')) ?: $this->apiSecret);

        $this->s3Config = self::readStorage('R2_', 'skinsyntax-videos');
    }

    private static function readStorage(string $prefix, string $defaultBucket = '', bool $requireCredentials = true): ?array {
        $r2Account = LiveKitConfig::env($prefix . 'ACCOUNT_ID');
        $r2Key = LiveKitConfig::env($prefix . 'ACCESS_KEY_ID');
        $r2Secret = LiveKitConfig::env($prefix . 'SECRET_ACCESS_KEY');
        $r2Bucket = LiveKitConfig::env($prefix . 'BUCKET') ?: $defaultBucket;
        $r2Endpoint = rtrim(LiveKitConfig::env($prefix . 'ENDPOINT'), '/');
        if ($r2Endpoint === '' && $r2Account !== '') $r2Endpoint = "https://{$r2Account}.r2.cloudflarestorage.com";

        $endpointValid = preg_match('~^https://([a-f0-9]{32})(?:\.(?:eu|fedramp))?\.r2\.cloudflarestorage\.com$~D', $r2Endpoint, $match);
        $accountValid = $r2Account === '' || (preg_match('/^[a-f0-9]{32}$/D', $r2Account) &&
            $endpointValid && hash_equals($r2Account, $match[1]));
        $credentialsValid = preg_match('/^[a-f0-9]{32}$/D', $r2Key) && preg_match('/^[a-f0-9]{64}$/D', $r2Secret);
        if ($endpointValid && $accountValid &&
            preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/D', $r2Bucket) &&
            (!$requireCredentials || $credentialsValid) &&
            in_array(LiveKitConfig::env($prefix . 'REGION'), ['', 'auto'], true)) {
            return [
                'access_key' => $r2Key,
                'secret' => $r2Secret,
                'region' => LiveKitConfig::env($prefix . 'REGION') ?: 'auto',
                'endpoint' => $r2Endpoint,
                'bucket' => $r2Bucket,
                'force_path_style' => true,
            ];
        }
        return null;
    }

    private static function bucketIdentity(array $config): string {
        return strtolower((string)parse_url($config['endpoint'], PHP_URL_HOST)) . '/' . $config['bucket'];
    }

    public static function dedicatedRecordingStorage(): self {
        $service = new self();
        $legacy = self::readStorage('R2_', 'skinsyntax-videos', false);
        $dedicated = self::readStorage(self::DEDICATED_PREFIX);
        $service->s3Config = null;
        if ($dedicated === null || LiveKitConfig::env(self::DEDICATED_PREFIX . 'ACCOUNT_ID') === '' ||
            $dedicated['bucket'] !== 'skinsyntax-live-recordings' ||
            ($legacy !== null && self::bucketIdentity($legacy) === self::bucketIdentity($dedicated))) {
            return $service;
        }
        $service->s3Config = $dedicated;
        $service->storageTarget = hash('sha256', self::bucketIdentity($dedicated));
        return $service;
    }

    public static function forNewRecording(): self {
        return self::dedicatedRecordingStorage();
    }

    public static function forRecording(array $live): self {
        $target = (string)($live['recording_storage_target'] ?? '');
        if ($target === '') return new self();
        $service = self::dedicatedRecordingStorage();
        if (!hash_equals($target, $service->storageTarget)) $service->s3Config = null;
        return $service;
    }

    public function storageTarget(): string { return $this->storageTarget; }

    public function isStorageConfigured(): bool {
        // Structural readiness only. checkRecordingReadiness verifies credentials before StartEgress.
        return $this->s3Config !== null && LiveKitConfig::valid() &&
            ($this->storageTarget === '' || ($this->validRecordingWebhook() &&
                LiveKitConfig::env('LIVE_RECORDING_PLAYBACK_SECRET') !== ''));
    }

    private function validRecordingWebhook(): bool {
        $url = LiveKitConfig::env('LIVEKIT_EGRESS_WEBHOOK_URL');
        $parts = parse_url($url);
        return filter_var($url, FILTER_VALIDATE_URL) !== false && is_array($parts) && ($parts['scheme'] ?? '') === 'https' &&
            !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) &&
            !isset($parts['fragment']) && !preg_match('/[\s\x00-\x1f]/', $url) &&
            $this->webhookApiKey === $this->apiKey && $this->webhookApiSecret === $this->apiSecret;
    }

    /** Read-only checks. Never starts an Egress or writes an object. */
    public function checkRecordingReadiness(): array {
        if (!$this->isStorageConfigured() || $this->storageTarget === '' ||
            !$this->validRecordingWebhook() || LiveKitConfig::env('LIVE_RECORDING_PLAYBACK_SECRET') === '') {
            return ['ok' => false, 'code' => 'recording_configuration'];
        }
        $head = $this->headObject('');
        if (empty($head['ok'])) return ['ok' => false, 'code' => 'recording_storage', 'http' => (int)($head['status'] ?? 0)];
        $response = $this->postTwirp('livekit.RoomService/ListRooms', []);
        return LiveKitConfig::diagnosis($response['status']) + ['http' => $response['status']];
    }

    public function getStorageConfig(): ?array { return $this->s3Config; }

    public function browserRecordingEnabled(): bool {
        return $this->s3Config !== null && LiveKitConfig::env('LIVE_BROWSER_RECORDING_ENABLED') === '1';
    }

    public function allowsBrowserUpload(string $origin): bool {
        if (!preg_match('~^https?://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$~D', $origin) || !function_exists('curl_init')) return false;
        $url = $this->signBrowserObject('PUT', 'live-recordings/preflight.mp4', 16);
        if ($url === null) return false;
        $headers = [];
        $request = curl_init($url);
        curl_setopt_array($request, [
            CURLOPT_CUSTOMREQUEST => 'OPTIONS', CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 4,
            CURLOPT_HTTPHEADER => [
                'Origin: ' . $origin,
                'Access-Control-Request-Method: PUT',
                'Access-Control-Request-Headers: content-type,if-none-match',
            ],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$key, $value] = explode(':', $line, 2);
                    $headers[strtolower($key)] = trim($value);
                }
                return strlen($line);
            },
        ]);
        curl_exec($request);
        $status = curl_getinfo($request, CURLINFO_HTTP_CODE);
        curl_close($request);
        $methods = preg_split('/\s*,\s*/', strtoupper($headers['access-control-allow-methods'] ?? ''));
        $allowed = preg_split('/\s*,\s*/', strtolower($headers['access-control-allow-headers'] ?? ''));
        return $status >= 200 && $status < 300 &&
            in_array($headers['access-control-allow-origin'] ?? '', [$origin, '*'], true) &&
            in_array('PUT', $methods, true) &&
            (in_array('*', $allowed, true) || !array_diff(['content-type', 'if-none-match'], $allowed));
    }

    public function signBrowserObject(string $method, string $key, int $size = 0): ?string {
        if (!$this->s3Config || !in_array($method, ['PUT', 'GET'], true)) return null;
        $config = $this->s3Config;
        $host = (string)parse_url($config['endpoint'], PHP_URL_HOST);
        if (!preg_match('/^[a-z0-9.-]+\.r2\.cloudflarestorage\.com$/iD', $host) ||
            rtrim($config['endpoint'], '/') !== 'https://' . $host) return null;
        $path = '/' . rawurlencode($config['bucket']) . '/' . self::encodePath($key);
        $timestamp = gmdate('Ymd\THis\Z');
        $day = substr($timestamp, 0, 8);
        $scope = "$day/{$config['region']}/s3/aws4_request";
        $headers = ['host' => $host];
        if ($method === 'PUT') {
            if ($size < 1 || $size > 256 * 1024 * 1024) return null;
            $headers = ['content-length' => (string)$size, 'content-type' => 'video/mp4',
                'host' => $host, 'if-none-match' => '*'];
        }
        $names = implode(';', array_keys($headers));
        $query = [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => $config['access_key'] . '/' . $scope,
            'X-Amz-Date' => $timestamp,
            'X-Amz-Expires' => $method === 'PUT' ? '600' : '3600',
            'X-Amz-SignedHeaders' => $names,
        ];
        ksort($query);
        $encoded = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $canonicalHeaders = '';
        foreach ($headers as $name => $value) $canonicalHeaders .= $name . ':' . $value . "\n";
        $canonical = "$method\n$path\n$encoded\n$canonicalHeaders\n$names\nUNSIGNED-PAYLOAD";
        $stringToSign = "AWS4-HMAC-SHA256\n$timestamp\n$scope\n" . hash('sha256', $canonical);
        $dateKey = hash_hmac('sha256', $day, 'AWS4' . $config['secret'], true);
        $regionKey = hash_hmac('sha256', $config['region'], $dateKey, true);
        $serviceKey = hash_hmac('sha256', 's3', $regionKey, true);
        $signingKey = hash_hmac('sha256', 'aws4_request', $serviceKey, true);
        return 'https://' . $host . $path . '?' . $encoded . '&X-Amz-Signature=' . hash_hmac('sha256', $stringToSign, $signingKey);
    }

    private static function base64UrlDecode(string $value): ?string {
        $value = strtr($value, '-_', '+/');
        $value .= str_repeat('=', (4 - strlen($value) % 4) % 4);
        $decoded = base64_decode($value, true);
        return $decoded === false ? null : $decoded;
    }

    private static function base64UrlEncode(string $value): string {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function generateEgressToken(int $ttlSeconds = 120): string {
        $header = self::base64UrlEncode((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $now = time();
        $payload = self::base64UrlEncode((string)json_encode([
            'iss' => $this->apiKey,
            'sub' => 'egress-service-' . bin2hex(random_bytes(6)),
            'nbf' => $now - 5,
            'exp' => $now + $ttlSeconds,
            'video' => ['roomRecord' => true, 'roomAdmin' => true, 'roomList' => true],
        ]));
        return $header . '.' . $payload . '.' . self::base64UrlEncode(hash_hmac('sha256', $header . '.' . $payload, $this->apiSecret, true));
    }

    private function postTwirp(string $endpoint, array $payload, ?string $host = null): array {
        $host ??= $this->host;
        if ($host === '' || $this->apiKey === '' || $this->apiSecret === '' || !function_exists('curl_init')) {
            return ['status' => 0, 'data' => null, 'error' => 'LiveKit Egress chưa được cấu hình.', 'raw' => ''];
        }
        $ch = curl_init(rtrim($host, '/') . '/twirp/' . ltrim($endpoint, '/'));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => str_starts_with($endpoint, 'livekit.RoomService/') ? 5 : 15,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $this->generateEgressToken()],
            CURLOPT_POSTFIELDS => json_encode((object)$payload, JSON_UNESCAPED_SLASHES),
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $json = is_string($body) ? json_decode($body, true) : null;
        return ['status' => $status, 'data' => is_array($json) ? $json : null, 'error' => $err, 'raw' => is_string($body) ? $body : ''];
    }

    public function checkRooms(?string $room = null, bool $internal = false): array {
        if (!LiveKitConfig::valid()) {
            return ['ok' => false, 'code' => 'configuration', 'message' => 'Hãy cấu hình URL và cặp khóa LiveKit Cloud trên máy chủ.', 'http' => 0];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 'php_curl', 'message' => 'PHP đang phục vụ trang chưa bật cURL. Bật extension cURL và khởi động lại Apache hoặc PHP-FPM.', 'http' => 0];
        }
        $response = $this->postTwirp('livekit.RoomService/ListRooms',
            $room === null ? [] : ['names' => [$room]],
            $internal ? LiveKitConfig::roomServiceUrl() : null);
        return LiveKitConfig::diagnosis($response['status']) + [
            'http' => $response['status'],
            'rooms' => array_column($response['data']['rooms'] ?? [], 'name'),
        ];
    }

    private static function safeLiveId(string $liveId): string {
        $safe = preg_replace('/[^A-Za-z0-9_-]+/', '_', trim($liveId));
        return trim((string)$safe, '_') ?: 'unknown';
    }

    public function startRoomRecording(string $roomName, string $liveId): array {
        if (!$this->isStorageConfigured()) return ['ok' => false, 'code' => 'egress_not_configured', 'message' => 'Cấu hình LiveKit/R2 chưa đầy đủ.'];
        $ready = $this->checkRecordingReadiness();
        if (empty($ready['ok'])) {
            return ['ok' => false, 'code' => $ready['code'], 'status_code' => $ready['http'] ?? 0,
                'message' => 'Chưa xác minh được cấu hình recording, R2 hoặc LiveKit.'];
        }

        $filePath = 'live-recordings/live_' . self::safeLiveId($liveId) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.mp4';
        $payload = [
            'room_name' => $roomName,
            'template' => ['layout' => 'speaker'],
            'outputs' => [['file' => ['file_type' => 'MP4', 'filepath' => $filePath]]],
            'storage' => ['s3' => $this->s3Config],
        ];

        $webhookUrl = LiveKitConfig::env('LIVEKIT_EGRESS_WEBHOOK_URL');
        if ($webhookUrl !== '' && preg_match('~^https://~i', $webhookUrl)) {
            $payload['webhooks'] = [['url' => $webhookUrl, 'signing_key' => $this->webhookApiKey]];
        }

        // StartEgress is the current API. The old source-specific composite
        // call is deliberately not used because it is deprecated upstream.
        $resp = $this->postTwirp('livekit.Egress/StartEgress', $payload);
        if ($resp['status'] === 200 && !empty($resp['data']['egress_id'])) {
            return [
                'ok' => true,
                'egress_id' => (string)$resp['data']['egress_id'],
                'file_path' => $filePath,
                'status' => $resp['data']['status'] ?? 'EGRESS_STARTING',
                'started_at' => time(),
            ];
        }
        $data = is_array($resp['data']) ? $resp['data'] : [];
        return [
            'ok' => false,
            'code' => $data['code'] ?? 'egress_failed',
            'message' => $data['msg'] ?? $data['message'] ?? $resp['error'] ?? 'Lỗi không xác định khi gọi LiveKit Egress.',
            'status_code' => $resp['status'],
        ];
    }

    public function stopRecording(string $egressId): array {
        if (trim($egressId) === '') return ['ok' => false, 'message' => 'Thiếu mã Egress.'];
        $resp = $this->postTwirp('livekit.Egress/StopEgress', ['egress_id' => trim($egressId)]);
        if ($resp['status'] === 200) return ['ok' => true, 'data' => $resp['data']];
        $data = is_array($resp['data']) ? $resp['data'] : [];
        return ['ok' => false, 'message' => $data['msg'] ?? $data['message'] ?? $resp['error'] ?? 'Không thể dừng LiveKit Egress.'];
    }

    /** ListEgress is diagnostics only: LiveKit documents it as active-only. */
    public function listEgress(string $roomName = ''): array {
        $resp = $this->postTwirp('livekit.Egress/ListEgress', ['room_name' => $roomName]);
        if ($resp['status'] === 200) return ['ok' => true, 'items' => $resp['data']['items'] ?? []];
        return ['ok' => false, 'items' => [], 'error' => is_array($resp['data']) ? ($resp['data']['msg'] ?? '') : ($resp['error'] ?? '')];
    }

    public static function verifyWebhookAuthorization(string $rawBody, string $authorization, string $apiKey, string $apiSecret): ?array {
        if ($apiKey === '' || $apiSecret === '' ||
            !preg_match('/^(?:Bearer\s+)?([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/iD', trim($authorization), $m)) return null;
        $parts = explode('.', trim($m[1]));
        if (count($parts) !== 3) return null;
        $headerRaw = self::base64UrlDecode($parts[0]);
        $payloadRaw = self::base64UrlDecode($parts[1]);
        $header = $headerRaw === null ? null : json_decode($headerRaw, true);
        $payload = $payloadRaw === null ? null : json_decode($payloadRaw, true);
        if (!is_array($header) || !is_array($payload) || ($header['alg'] ?? '') !== 'HS256') return null;
        $expected = self::base64UrlEncode(hash_hmac('sha256', $parts[0] . '.' . $parts[1], $apiSecret, true));
        if (($payload['iss'] ?? '') !== $apiKey || !hash_equals($expected, $parts[2])) return null;
        if (!is_int($payload['exp'] ?? null) || $payload['exp'] < time()) return null;
        if (isset($payload['nbf']) && (int)$payload['nbf'] > time() + 30) return null;
        $checksum = $payload['sha256'] ?? '';
        if (!is_string($checksum) || (!hash_equals(base64_encode(hash('sha256', $rawBody, true)), $checksum) &&
            !hash_equals(hash('sha256', $rawBody), $checksum))) return null;
        return $payload;
    }

    public function verifyWebhook(string $rawBody, string $authorization): ?array {
        return self::verifyWebhookAuthorization($rawBody, $authorization, $this->webhookApiKey, $this->webhookApiSecret);
    }

    public function extractWebhookEgressInfo(array $event): array {
        $info = $event['egressInfo'] ?? $event['egress_info'] ?? $event['egress'] ?? [];
        return is_array($info) ? $info : [];
    }

    public function normalizeEgressStatus(array $info): string {
        $status = $info['status'] ?? '';
        if (is_int($status) || ctype_digit((string)$status)) {
            return match ((int)$status) {
                3 => 'EGRESS_COMPLETE', 4 => 'EGRESS_FAILED', 5 => 'EGRESS_ABORTED', 6 => 'EGRESS_LIMIT_REACHED',
                2 => 'EGRESS_ENDING', 1 => 'EGRESS_ACTIVE', default => 'EGRESS_STARTING',
            };
        }
        return strtoupper(trim((string)$status));
    }

    public function egressFileMetadata(array $info): array {
        $files = $info['file_results'] ?? $info['fileResults'] ?? [];
        if (!is_array($files)) $files = [];
        $file = $files[0] ?? [];
        if (!is_array($file)) $file = [];
        $duration = (int)($file['duration'] ?? $info['duration'] ?? 0);
        if ($duration > 1000000) $duration = (int)round($duration / 1000000000);
        return [
            'file_path' => trim((string)($file['filename'] ?? $file['location'] ?? $info['file_location'] ?? '')),
            'location' => trim((string)($file['location'] ?? '')),
            'duration' => max(0, $duration),
            'size' => max(0, (int)($file['size'] ?? $info['size'] ?? 0)),
            'mime' => trim((string)($file['mime_type'] ?? $file['mimeType'] ?? '')),
            'started_at' => self::egressTimestamp($file['started_at'] ?? $file['startedAt'] ?? $info['started_at'] ?? $info['startedAt'] ?? 0),
            'ended_at' => self::egressTimestamp($file['ended_at'] ?? $file['endedAt'] ?? $info['ended_at'] ?? $info['endedAt'] ?? 0),
            'error' => trim((string)($info['error'] ?? $file['error'] ?? '')),
        ];
    }

    private static function egressTimestamp($value): int {
        $value = max(0, (int)$value);
        return $value > 1000000000000 ? intdiv($value, 1000000000) : $value;
    }

    private static function encodePath(string $path): string {
        return implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
    }

    private function s3Request(string $method, string $key, ?string $range = null): array {
        if ($this->s3Config === null || !function_exists('curl_init')) return ['ok' => false, 'status' => 0, 'headers' => [], 'error' => 'R2 chưa được cấu hình.'];
        $endpoint = rtrim((string)$this->s3Config['endpoint'], '/');
        $bucket = (string)$this->s3Config['bucket'];
        $uri = '/' . rawurlencode($bucket) . '/' . self::encodePath($key);
        $url = $endpoint . $uri;
        $host = (string)parse_url($endpoint, PHP_URL_HOST);
        $now = gmdate('Ymd\THis\Z');
        $date = substr($now, 0, 8);
        $payloadHash = hash('sha256', '');
        $headers = ['host' => $host, 'x-amz-content-sha256' => $payloadHash, 'x-amz-date' => $now];
        if ($range !== null && $range !== '') $headers['range'] = $range;
        ksort($headers);
        $canonicalHeaders = '';
        foreach ($headers as $name => $value) $canonicalHeaders .= $name . ':' . trim((string)$value) . "\n";
        $signedHeaders = implode(';', array_keys($headers));
        $canonicalRequest = $method . "\n" . $uri . "\n\n" . $canonicalHeaders . "\n" . $signedHeaders . "\n" . $payloadHash;
        $scope = $date . '/' . $this->s3Config['region'] . '/s3/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n" . $now . "\n" . $scope . "\n" . hash('sha256', $canonicalRequest);
        $kDate = hash_hmac('sha256', $date, 'AWS4' . $this->s3Config['secret'], true);
        $kRegion = hash_hmac('sha256', (string)$this->s3Config['region'], $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);
        $requestHeaders = ['Host: ' . $host, 'x-amz-content-sha256: ' . $payloadHash, 'x-amz-date: ' . $now, 'Authorization: AWS4-HMAC-SHA256 Credential=' . $this->s3Config['access_key'] . '/' . $scope . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature];
        if ($range !== null && $range !== '') $requestHeaders[] = 'Range: ' . $range;
        return ['ok' => true, 'url' => $url, 'headers' => $requestHeaders];
    }

    public function headObject(string $key): array {
        $request = $this->s3Request('HEAD', $key);
        if (empty($request['ok'])) return $request;
        $responseHeaders = [];
        $ch = curl_init($request['url']);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HTTPHEADER => $request['headers'],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                if (strpos($line, ':') !== false) { [$name, $value] = explode(':', $line, 2); $responseHeaders[strtolower(trim($name))] = trim($value); }
                return strlen($line);
            },
        ]);
        curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        return [
            'ok' => $status >= 200 && $status < 300, 'status' => $status, 'headers' => $responseHeaders,
            'size' => max(0, (int)($responseHeaders['content-length'] ?? 0)),
            'mime' => strtolower(trim((string)($responseHeaders['content-type'] ?? ''))),
            'etag' => trim((string)($responseHeaders['etag'] ?? '')),
            'last_modified' => trim((string)($responseHeaders['last-modified'] ?? '')),
            'error' => $error,
        ];
    }

    public function verifyObject(string $key): array {
        $head = $this->headObject($key);
        if (empty($head['ok'])) return ['ok' => false, 'status' => 'pending', 'message' => 'Bản ghi chưa xuất hiện trong R2.', 'head' => $head];
        $mime = strtolower((string)($head['mime'] ?? ''));
        $size = (int)($head['size'] ?? 0);
        if ($size < 1) return ['ok' => false, 'status' => 'invalid', 'message' => 'Bản ghi trong R2 có kích thước không hợp lệ.', 'head' => $head];
        if ($mime !== 'video/mp4') return ['ok' => false, 'status' => 'invalid', 'message' => 'Bản ghi trong R2 không có MIME video/mp4.', 'head' => $head];
        return ['ok' => true, 'status' => 'complete', 'size' => $size, 'mime' => $mime, 'etag' => $head['etag'] ?? '', 'last_modified' => $head['last_modified'] ?? '', 'head' => $head];
    }

    public function hasMp4Header(string $key): bool {
        $prefix = '';
        $status = 0;
        $this->streamObject($key, 'GET', 'bytes=0-31',
            static function (int $http) use (&$status): void { $status = $http; },
            static function (string $chunk) use (&$prefix): int {
                if (strlen($prefix) + strlen($chunk) > 32) return 0;
                $prefix .= $chunk;
                return strlen($chunk);
            }, 12);
        return $status === 206 && strlen($prefix) >= 16 && substr($prefix, 4, 4) === 'ftyp';
    }

    /** Stream a private R2 object while preserving Range/206 response headers. */
    public function streamObject(string $key, string $method, ?string $range, callable $onHeaders, callable $onChunk, int $timeout = 0): array {
        $request = $this->s3Request($method, $key, $range);
        if (empty($request['ok'])) return ['ok' => false, 'status' => 503, 'error' => $request['error'] ?? 'R2 unavailable'];
        $status = 0; $headers = []; $allowBody = false; $headersDispatched = false;
        $dispatchHeaders = static function () use (&$headersDispatched, &$status, &$headers, $onHeaders): void {
            if (!$headersDispatched && (($status >= 200 && $status < 300) || $status === 416)) {
                $headersDispatched = true;
                $onHeaders($status, $headers);
            }
        };
        $ch = curl_init($request['url']);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_NOBODY => $method === 'HEAD', CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => $request['headers'],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$status, &$headers, &$allowBody, $dispatchHeaders): int {
                $trimmed = trim($line);
                if (preg_match('/^HTTP\/\S+\s+(\d+)/i', $trimmed, $m)) {
                    $status = (int)$m[1]; $allowBody = $status >= 200 && $status < 300; $headers = [];
                } elseif (strpos($line, ':') !== false && (($status >= 200 && $status < 300) || $status === 416)) {
                    [$name, $value] = explode(':', $line, 2); $name = strtolower(trim($name));
                    if (in_array($name, ['content-type', 'content-length', 'content-range', 'accept-ranges', 'etag', 'last-modified', 'content-disposition'], true)) $headers[$name] = trim($value);
                } elseif ($trimmed === '') {
                    $dispatchHeaders();
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$allowBody, $dispatchHeaders, $onChunk): int {
                $dispatchHeaders();
                return $allowBody ? (int)$onChunk($chunk) : strlen($chunk);
            },
        ]);
        $result = curl_exec($ch); $error = curl_error($ch); $dispatchHeaders(); curl_close($ch);
        return ['ok' => $result !== false && (($status >= 200 && $status < 300) || $status === 416), 'status' => $status, 'headers' => $headers, 'error' => $error];
    }
}
