<?php
declare(strict_types=1);

// Pure PHP test (no DB, no network): which authored support answers are forwarded to the agent as verified_support.
// Run: php backend/tests/unit/ChatVerifiedSupportGateTest.php
if (!function_exists('ss_env')) {
    function ss_env(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        return ($value === false || $value === null || trim((string)$value) === '') ? $default : trim((string)$value);
    }
}

require_once __DIR__ . '/../../app/controllers/ChatAgentController.php';
require_once __DIR__ . '/../../app/services/SupportKnowledge.php';

$fail = 0;
$pass = 0;
$check = function (string $name, bool $ok) use (&$fail, &$pass): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$support = new SupportKnowledge();
$policyFor = static fn(string $message): ?array => $support->answer($message, '');

$message = 'shop ở đâu vậy';
$policy = $policyFor($message);
$check('store article policy is matched', ($policy['support_topic'] ?? '') === 'he-thong-cua-hang');
$check('store question is forwarded as verified_support', ChatAgentController::forwardsVerifiedSupport($message, $policy) === true);

$message = 'hoàn tiền thế nào';
$policy = $policyFor($message);
$check('refund question still forwarded', ($policy['support_topic'] ?? '') === 'hoan-tien'
    && ChatAgentController::forwardsVerifiedSupport($message, $policy) === true);

$message = 'đơn hàng của tôi ở đâu';
$policy = $policyFor($message);
$check('order tracking question is not forwarded (stays in the order flow)', ($policy['support_topic'] ?? '') === 'theo-doi-don'
    && ChatAgentController::forwardsVerifiedSupport($message, $policy) === false);

$check('null policy is never forwarded', ChatAgentController::forwardsVerifiedSupport('shop ở đâu vậy', null) === false);

echo PHP_EOL . "$pass passed, $fail failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
