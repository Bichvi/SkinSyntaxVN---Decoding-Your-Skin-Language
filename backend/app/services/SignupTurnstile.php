<?php
declare(strict_types=1);

/** Turnstile protects OTP issuance; the resulting OTP stays bound to its session/email. */
final class SignupTurnstile
{
    public const ACTION = 'signup_otp';
    public const TEST_SITE_KEY = '1x00000000000000000000AA';
    private const TEST_SECRET = '1x0000000000000000000000000000000AA';
    private const ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    private ?Closure $transport;

    public function __construct(
        private string $siteKey,
        private string $secret,
        private array $hostnames,
        private bool $testing = false,
        ?callable $transport = null
    ) {
        $this->transport = $transport === null ? null : Closure::fromCallable($transport);
    }

    public static function fromEnv(): self
    {
        $env = static function (string $name, string $default = ''): string {
            if (function_exists('ss_env')) return ss_env($name, $default);
            $value = getenv($name);
            return $value === false || trim($value) === '' ? $default : trim($value);
        };
        $host = strtolower((string)parse_url($env('APP_URL'), PHP_URL_HOST));
        // Never infer test mode from HTTP_HOST or any other client-supplied header.
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true);
        $testing = $env('TURNSTILE_TEST_MODE', '0') === '1' && $local;
        if ($testing) return new self(self::TEST_SITE_KEY, self::TEST_SECRET, ['example.com'], true);

        $hosts = array_values(array_filter(array_map(
            static fn(string $value): string => strtolower(trim($value)),
            explode(',', $env('TURNSTILE_HOSTNAMES', $host))
        )));
        return new self($env('TURNSTILE_SITE_KEY'), $env('TURNSTILE_SECRET_KEY'), $hosts);
    }

    public function configured(): bool
    {
        $dummyKey = preg_match('/^[123]x0+/', $this->siteKey) === 1
            || preg_match('/^[123]x0+/', $this->secret) === 1;
        return $this->siteKey !== '' && $this->secret !== '' && $this->hostnames !== []
            && ($this->testing || !$dummyKey);
    }

    public function siteKey(): string { return $this->configured() ? $this->siteKey : ''; }
    public function testing(): bool { return $this->testing; }

    /** @return array{ok:bool,status:int,message:string} */
    public function verify(mixed $token): array
    {
        if (!$this->configured()) return $this->failure(503, 'Xác minh bảo mật chưa sẵn sàng. Vui lòng thử lại sau.');
        if (!is_string($token) || trim($token) === '' || strlen($token) > 2048) {
            return $this->failure(422, 'Vui lòng hoàn tất xác minh bảo mật trước khi nhận mã OTP.');
        }
        try {
            $response = $this->transport !== null
                ? ($this->transport)(self::ENDPOINT, ['secret' => $this->secret, 'response' => $token])
                : $this->request(['secret' => $this->secret, 'response' => $token]);
        } catch (Throwable $error) {
            return $this->failure(503, 'Chưa kết nối được dịch vụ xác minh. Vui lòng thử lại.');
        }
        if (($response['status'] ?? 0) !== 200) {
            return $this->failure(503, 'Chưa kết nối được dịch vụ xác minh. Vui lòng thử lại.');
        }
        $data = json_decode((string)($response['body'] ?? ''), true);
        if (!is_array($data)) return $this->failure(503, 'Dịch vụ xác minh đang gián đoạn. Vui lòng thử lại.');
        if (($data['success'] ?? false) !== true
            || !in_array(strtolower((string)($data['hostname'] ?? '')), $this->hostnames, true)
            || (!$this->testing && ($data['action'] ?? '') !== self::ACTION)) {
            return $this->failure(422, 'Xác minh bảo mật không hợp lệ hoặc đã hết hạn. Vui lòng xác minh lại.');
        }
        return ['ok' => true, 'status' => 200, 'message' => ''];
    }

    private function failure(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message];
    }

    private function request(array $data): array
    {
        $body = http_build_query($data);
        if (function_exists('curl_init')) {
            $handle = curl_init(self::ENDPOINT);
            curl_setopt_array($handle, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            // XAMPP may not have a system CA store. Preserve TLS verification.
            foreach (['D:/xampp/php/extras/ssl/cacert.pem', 'D:/xampp/apache/bin/curl-ca-bundle.crt'] as $ca) {
                if (is_file($ca)) { curl_setopt($handle, CURLOPT_CAINFO, $ca); break; }
            }
            $result = curl_exec($handle);
            $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
            curl_close($handle);
            return ['status' => $status, 'body' => $result === false ? '' : $result];
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body, 'timeout' => 8, 'ignore_errors' => true, 'follow_location' => 0,
        ]]);
        $result = @file_get_contents(self::ENDPOINT, false, $context);
        $status = 0;
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $matches)) $status = (int)$matches[1];
        }
        return ['status' => $status, 'body' => $result === false ? '' : $result];
    }
}
