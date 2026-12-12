<?php
// Client PHP -> Flask POST /api/live/syna/answer (Syna trả lời câu hỏi sản phẩm trong phiên live).
// Không retry, không circuit breaker; trả null khi lỗi để LiveSynaResponder dùng đường dự phòng.
// Không log câu hỏi hay token.

final class LiveSynaAiClient
{
    /** @var callable|null fn(string $url, string $body, array $headers, int $timeoutMs, int $connectMs): array{status:int, body:string, error?:string} */
    private $transport;

    public function __construct(
        private string $url,
        private string $token,
        private int $timeoutMs = 14000,
        private int $connectTimeoutMs = 1500,
        ?callable $transport = null
    ) {
        $this->transport = $transport;
    }

    /** null nếu LIVE_SYNA_AI_ENABLED tắt hoặc không xác định được URL. */
    public static function fromEnv(): ?self
    {
        $env = function (string $k, string $d = ''): string {
            if (function_exists('ss_env')) {
                return ss_env($k, $d);
            }
            $v = getenv($k);
            return ($v === false || trim((string)$v) === '') ? $d : trim((string)$v);
        };
        if (in_array(strtolower($env('LIVE_SYNA_AI_ENABLED', '1')), ['0', 'false', 'off', 'no'], true)) {
            return null;
        }
        $url = $env('LIVE_SYNA_AI_ENDPOINT');
        if ($url === '') {
            $chat = $env('AI_CHAT_ENDPOINT', 'http://127.0.0.1:5001/api/chat/auto');
            $p = parse_url($chat);
            if (!is_array($p) || empty($p['host'])) {
                return null;
            }
            $url = ($p['scheme'] ?? 'http') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . '/api/live/syna/answer';
        }
        return new self(
            $url,
            $env('SEARCH_INTERNAL_TOKEN'),
            max(1000, min(25000, (int)$env('LIVE_SYNA_AI_TIMEOUT_MS', '14000'))),
            max(100, (int)$env('LIVE_SYNA_AI_CONNECT_TIMEOUT_MS', '1500'))
        );
    }

    public function url(): string
    {
        return $this->url;
    }

    public function timeoutMs(): int
    {
        return $this->timeoutMs;
    }

    /** @return array{answer:string, product_ids:list<string>}|null */
    public function answer(string $question, array $products): ?array
    {
        $body = json_encode(['question' => $question, 'products' => array_values($products)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($body === false) {
            return null;
        }
        $headers = ['Accept: application/json', 'Content-Type: application/json'];
        if ($this->token !== '') {
            $headers[] = 'X-Internal-Token: ' . $this->token;
        }

        $started = microtime(true);
        $res = $this->transport
            ? ($this->transport)($this->url, $body, $headers, $this->timeoutMs, $this->connectTimeoutMs)
            : $this->curlPost($body, $headers);
        $status = (int)($res['status'] ?? 0);
        $data = null;
        if ($status >= 200 && $status < 300) {
            $decoded = json_decode((string)($res['body'] ?? ''), true);
            if (is_array($decoded) && ($decoded['ok'] ?? null) === true && isset($decoded['answer']) && is_string($decoded['answer'])) {
                $ids = [];
                foreach ((is_array($decoded['product_ids'] ?? null) ? $decoded['product_ids'] : []) as $id) {
                    if (is_string($id) || is_int($id)) {
                        $ids[] = (string)$id;
                    }
                }
                $data = ['answer' => $decoded['answer'], 'product_ids' => $ids];
            }
        }
        if ($data === null) {
            error_log(sprintf('[LIVE_SYNA_AI] failed status=%d took_ms=%d error=%s', $status, (int)round((microtime(true) - $started) * 1000), substr((string)(($res['error'] ?? '') ?: 'invalid response'), 0, 160)));
        }
        return $data;
    }

    private function curlPost(string $body, array $headers): array
    {
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'body' => '', 'error' => 'curl unavailable'];
        }
        $ch = curl_init($this->url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT_MS => $this->timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $this->connectTimeoutMs,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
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
