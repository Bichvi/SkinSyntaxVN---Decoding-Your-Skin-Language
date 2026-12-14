<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/services/LiveSynaAiClient.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$calls = [];
$make = static function (array $res) use (&$calls): LiveSynaAiClient {
    return new LiveSynaAiClient('http://x/api/live/syna/answer', 'T', 14000, 1500,
        function (string $url, string $body, array $headers, int $t, int $c) use ($res, &$calls): array {
            $calls[] = compact('url', 'body', 'headers', 't', 'c');
            return $res;
        });
};
$prods = [['id' => '103', 'name' => 'Klairs']];

$make(['status' => 200, 'body' => '{"ok":true,"answer":"A","product_ids":["103"]}'])->answer('q', $prods);
$check('sends_token_and_url', in_array('X-Internal-Token: T', $calls[0]['headers'], true) && $calls[0]['url'] === 'http://x/api/live/syna/answer');
$check('sends_body', json_decode($calls[0]['body'], true)['question'] === 'q');
$check('returns_answer', $make(['status' => 200, 'body' => '{"ok":true,"answer":"A","product_ids":["103"]}'])->answer('q', $prods) === ['answer' => 'A', 'product_ids' => ['103']]);
$check('null_on_500', $make(['status' => 500, 'body' => '{"ok":true,"answer":"A","product_ids":[]}'])->answer('q', $prods) === null);
$check('null_on_ok_false', $make(['status' => 200, 'body' => '{"ok":false,"reason":"x"}'])->answer('q', $prods) === null);
$check('null_on_bad_json', $make(['status' => 200, 'body' => 'nope'])->answer('q', $prods) === null);
$check('null_on_transport_error', $make(['status' => 0, 'body' => '', 'error' => 'timeout'])->answer('q', $prods) === null);

putenv('LIVE_SYNA_AI_ENABLED=1');
putenv('LIVE_SYNA_AI_ENDPOINT=');
putenv('LIVE_SYNA_SERVICE_TOKEN=t');
putenv('AI_CHAT_ENDPOINT=http://example:5001/api/chat/auto');
$c = LiveSynaAiClient::fromEnv();
$check('from_env_default_url', $c !== null && $c->url() === 'http://127.0.0.1:5004/api/live/syna/answer');
putenv('LIVE_SYNA_AI_ENDPOINT=http://live-syna-service:5004/api/live/syna/answer');
$c = LiveSynaAiClient::fromEnv();
$check('from_env_uses_endpoint', $c !== null && $c->url() === 'http://live-syna-service:5004/api/live/syna/answer');
putenv('LIVE_SYNA_AI_ENDPOINT=');
putenv('LIVE_SYNA_SERVICE_TOKEN=');
putenv('SEARCH_INTERNAL_TOKEN=s');
$check('from_env_null_without_token', LiveSynaAiClient::fromEnv() === null);
putenv('LIVE_SYNA_SERVICE_TOKEN=t');
putenv('SEARCH_INTERNAL_TOKEN');
putenv('LIVE_SYNA_AI_ENABLED=0');
$check('from_env_disabled', LiveSynaAiClient::fromEnv() === null);

// F8: timeout is clamped to [1000, 25000]
foreach ([['99999', 25000], ['10', 1000], ['', 14000], ['8000', 8000]] as [$raw, $want]) {
    putenv('LIVE_SYNA_AI_ENABLED=1');
    putenv('LIVE_SYNA_AI_TIMEOUT_MS=' . $raw);
    $c = LiveSynaAiClient::fromEnv();
    $check('f8_timeout_' . ($raw === '' ? 'default' : $raw), $c !== null && $c->timeoutMs() === $want);
}
putenv('LIVE_SYNA_AI_TIMEOUT_MS');

// F13: one invalid UTF-8 byte in a catalog string must not disable the AI
$before = count($calls);
$out = $make(['status' => 200, 'body' => '{"ok":true,"answer":"A","product_ids":[]}'])->answer('q', [['id' => '1', 'name' => "Bad\xB1name"]]);
$check('f13_invalid_utf8_still_calls', count($calls) === $before + 1 && $out !== null && json_decode($calls[$before]['body'], true) !== null);

echo PHP_EOL . "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail ? 1 : 0);
