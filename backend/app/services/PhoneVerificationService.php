<?php

final class PhoneVerificationService
{
    private string $apiKey;
    private string $apiSecret;
    private string $serviceSid;
    /** @var null|callable(string,array<string,string>):array{status:int,body:array} */
    private $transport;

    public function __construct(array $config = [], ?callable $transport = null)
    {
        $env = static fn(string $key): string => trim((string)(function_exists('ss_env')
            ? ss_env($key, '')
            : (getenv($key) ?: '')));
        $this->apiKey = trim((string)($config['api_key'] ?? $env('TWILIO_VERIFY_API_KEY')));
        $this->apiSecret = trim((string)($config['api_secret'] ?? $env('TWILIO_VERIFY_API_SECRET')));
        $this->serviceSid = trim((string)($config['service_sid'] ?? $env('TWILIO_VERIFY_SERVICE_SID')));
        $this->transport = $transport;
    }

    public function isConfigured(): bool
    {
        return preg_match('/^SK[0-9a-f]{32}$/i', $this->apiKey) === 1
            && $this->apiSecret !== ''
            && preg_match('/^VA[0-9a-f]{32}$/i', $this->serviceSid) === 1;
    }

    public static function normalizeVietnamPhone(string $phone): ?string
    {
        $compact = preg_replace('/[^0-9+]/', '', trim($phone)) ?? '';
        if (str_starts_with($compact, '0084')) {
            $compact = '+' . substr($compact, 2);
        } elseif (str_starts_with($compact, '84')) {
            $compact = '+' . $compact;
        } elseif (str_starts_with($compact, '0')) {
            $compact = '+84' . substr($compact, 1);
        }

        return preg_match('/^\+84[35789][0-9]{8}$/D', $compact) === 1 ? $compact : null;
    }

    public static function localVietnamPhone(string $e164): string
    {
        return preg_match('/^\+84([0-9]{9})$/D', $e164, $matches) === 1
            ? '0' . $matches[1]
            : $e164;
    }

    public static function mask(string $phone): string
    {
        $local = self::localVietnamPhone($phone);
        if (strlen($local) < 7) return $local;
        return substr($local, 0, 4) . '***' . substr($local, -3);
    }

    /** @return array{ok:bool,status:string,message:string} */
    public function send(string $e164): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'status' => 'not_configured', 'message' => 'Kênh SMS chưa được cấu hình. Vui lòng liên hệ bộ phận hỗ trợ.'];
        }
        if (self::normalizeVietnamPhone($e164) !== $e164) {
            return ['ok' => false, 'status' => 'invalid_phone', 'message' => 'Số điện thoại Việt Nam không hợp lệ.'];
        }

        $response = $this->request('Verifications', ['To' => $e164, 'Channel' => 'sms', 'Locale' => 'vi']);
        $status = (string)($response['body']['status'] ?? '');
        if ($response['status'] >= 200 && $response['status'] < 300 && $status === 'pending') {
            return ['ok' => true, 'status' => $status, 'message' => 'Mã OTP đã được gửi qua SMS.'];
        }
        return ['ok' => false, 'status' => $status !== '' ? $status : 'delivery_failed', 'message' => 'Chưa thể gửi SMS đến số này. Vui lòng kiểm tra số điện thoại hoặc thử lại sau.'];
    }

    /** @return array{ok:bool,status:string,message:string} */
    public function check(string $e164, string $code): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'status' => 'not_configured', 'message' => 'Kênh SMS chưa được cấu hình.'];
        }
        if (self::normalizeVietnamPhone($e164) !== $e164 || preg_match('/^[0-9]{4,10}$/D', $code) !== 1) {
            return ['ok' => false, 'status' => 'invalid_code', 'message' => 'Mã OTP không hợp lệ.'];
        }

        $response = $this->request('VerificationCheck', ['To' => $e164, 'Code' => $code]);
        $status = (string)($response['body']['status'] ?? '');
        if ($response['status'] >= 200 && $response['status'] < 300 && $status === 'approved') {
            return ['ok' => true, 'status' => $status, 'message' => 'Số điện thoại đã được xác minh.'];
        }
        if (in_array($status, ['expired', 'max_attempts_reached', 'canceled'], true) || $response['status'] === 404) {
            return ['ok' => false, 'status' => $status !== '' ? $status : 'expired', 'message' => 'Mã OTP đã hết hạn. Vui lòng yêu cầu mã mới.'];
        }
        return ['ok' => false, 'status' => $status !== '' ? $status : 'rejected', 'message' => 'Mã OTP chưa đúng. Vui lòng kiểm tra và thử lại.'];
    }

    /** @return array{status:int,body:array} */
    private function request(string $resource, array $fields): array
    {
        $url = 'https://verify.twilio.com/v2/Services/' . rawurlencode($this->serviceSid) . '/' . $resource;
        if (is_callable($this->transport)) {
            return ($this->transport)($url, $fields);
        }
        if (!function_exists('curl_init')) return ['status' => 0, 'body' => []];

        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => $this->apiKey . ':' . $this->apiSecret,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
        ]);
        $raw = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        $body = is_string($raw) ? json_decode($raw, true) : null;
        return ['status' => $status, 'body' => is_array($body) ? $body : []];
    }
}
