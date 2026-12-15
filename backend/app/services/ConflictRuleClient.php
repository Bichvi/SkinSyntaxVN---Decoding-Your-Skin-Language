<?php
// Client PHP -> Flask /api/internal/conflict-rules (quản trị luật xung đột thành phần).
// Mỗi hàm trả ['status' => int, 'body' => array]; status 0 = không gọi được dịch vụ. Không log token/nội dung luật.

final class ConflictRuleClient
{
    private const PATH = '/api/internal/conflict-rules';

    /** @var callable|null fn(string $method, string $url, ?string $body, array $headers, int $timeoutMs): array{status:int, body:string, error:string} */
    private $transport;

    public function __construct(
        private string $origin,
        private string $internalToken,
        private int $timeoutMs = 30000,
        ?callable $transport = null,
        private int $listTimeoutMs = 5000
    ) {
        $this->origin = rtrim($origin, '/');
        $this->transport = $transport;
    }

    public static function fromEnv(): ?self
    {
        $env = static function (string $k, string $d = ''): string {
            if (function_exists('ss_env')) {
                return ss_env($k, $d);
            }
            $v = getenv($k);
            return ($v === false || trim((string)$v) === '') ? $d : trim((string)$v);
        };
        $url = $env('SEARCH_RECOMMEND_ENDPOINT');
        if ($url === '') {
            $url = $env('AI_CHAT_ENDPOINT', 'http://127.0.0.1:5001/api/chat/auto');
        }
        $p = parse_url($url);
        if (!is_array($p) || empty($p['host'])) {
            return null;
        }
        $origin = ($p['scheme'] ?? 'http') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        return new self($origin, $env('SEARCH_INTERNAL_TOKEN'));
    }

    public function list(): array
    {
        return $this->call('GET', self::PATH, null, $this->listTimeoutMs);
    }

    public function create(array $rule, string $actor): array
    {
        return $this->call('POST', self::PATH, $rule + ['actor' => $actor]);
    }

    public function update(string $id, array $rule, string $actor): array
    {
        unset($rule['rule_id']);
        return $this->call('PUT', self::PATH . '/' . rawurlencode($id), $rule + ['actor' => $actor]);
    }

    public function delete(string $id, string $actor): array
    {
        return $this->call('DELETE', self::PATH . '/' . rawurlencode($id) . '?actor=' . rawurlencode($actor), null);
    }

    private function call(string $method, string $path, ?array $payload, ?int $timeoutMs = null): array
    {
        $timeoutMs ??= $this->timeoutMs;
        $headers = ['Accept: application/json'];
        $body = null;
        if ($payload !== null) {
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($body === false) {
                return ['status' => 0, 'body' => ['error' => 'encode_failed']];
            }
            $headers[] = 'Content-Type: application/json';
        }
        if ($this->internalToken !== '') {
            $headers[] = 'X-Internal-Token: ' . $this->internalToken;
        }
        $url = $this->origin . $path;
        $res = $this->transport
            ? ($this->transport)($method, $url, $body, $headers, $timeoutMs)
            : $this->curl($method, $url, $body, $headers, $timeoutMs);
        $status = (int)($res['status'] ?? 0);
        $decoded = json_decode((string)($res['body'] ?? ''), true);
        if (!is_array($decoded)) {
            if ($status === 0) {
                error_log('[CONFLICT_RULES] request failed: ' . substr((string)($res['error'] ?? ''), 0, 120));
            }
            $decoded = ['error' => $status === 0 ? 'service_unavailable' : 'invalid_response'];
        }
        return ['status' => $status, 'body' => $decoded];
    }

    private function curl(string $method, string $url, ?string $body, array $headers, int $timeoutMs): array
    {
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'body' => '', 'error' => 'curl unavailable'];
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => 1500,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        if (defined('CURL_IPRESOLVE_V4')) {
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }
        $resp = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        return ['status' => $status, 'body' => is_string($resp) ? $resp : '', 'error' => $error];
    }
}
