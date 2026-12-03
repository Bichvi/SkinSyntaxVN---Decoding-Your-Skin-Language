<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/services/SignupTurnstile.php';

$count = 0;
function checkTurnstile(bool $ok, string $label): void {
    global $count;
    if (!$ok) throw new RuntimeException($label);
    $count++;
    echo 'PASS ' . $label . PHP_EOL;
}
$calls = 0;
$payload = ['success' => true, 'hostname' => 'skinsyntaxvn.app', 'action' => 'signup_otp'];
$status = 200;
$malformed = false;
$transport = static function (string $url, array $data) use (&$calls, &$payload, &$status, &$malformed): array {
    $calls++;
    checkTurnstile($url === 'https://challenges.cloudflare.com/turnstile/v0/siteverify', 'uses fixed Siteverify endpoint');
    checkTurnstile($data === ['secret' => 'fixture-secret', 'response' => 'fixture-token'], 'sends secret and token only to verifier');
    return ['status' => $status, 'body' => $malformed ? '<html>error</html>' : json_encode($payload)];
};
$service = new SignupTurnstile('fixture-sitekey', 'fixture-secret', ['skinsyntaxvn.app'], false, $transport);
foreach ([null, '', [], ['token'], 12, str_repeat('x', 2049)] as $token) {
    checkTurnstile(!$service->verify($token)['ok'], 'rejects absent or malformed token');
}
checkTurnstile($calls === 0, 'malformed input never calls network');
checkTurnstile($service->verify('fixture-token')['ok'], 'accepts valid hostname and action');
foreach ([['success' => false], ['success' => 'true'], ['hostname' => 'attacker.test'], ['action' => 'login']] as $change) {
    $payload = array_replace(['success' => true, 'hostname' => 'skinsyntaxvn.app', 'action' => 'signup_otp'], $change);
    checkTurnstile(!$service->verify('fixture-token')['ok'], 'rejects unsuccessful or mismatched verification');
}
$payload = ['success' => false, 'error-codes' => ['timeout-or-duplicate']];
checkTurnstile($service->verify('fixture-token')['status'] === 422, 'expired or reused tokens require retry');
$status = 503;
checkTurnstile($service->verify('fixture-token')['status'] === 503, 'upstream failure fails closed');
$status = 200; $malformed = true;
checkTurnstile($service->verify('fixture-token')['status'] === 503, 'invalid JSON fails closed');
$throwing = new SignupTurnstile('fixture-sitekey', 'fixture-secret', ['skinsyntaxvn.app'], false,
    static function () { throw new RuntimeException('network timeout'); });
checkTurnstile($throwing->verify('fixture-token')['status'] === 503, 'network exception fails closed');
checkTurnstile(!(new SignupTurnstile('public', '', ['skinsyntaxvn.app']))->configured(), 'missing secret disables verification');
checkTurnstile(!(new SignupTurnstile(SignupTurnstile::TEST_SITE_KEY, 'fixture', ['skinsyntaxvn.app']))->configured(), 'production rejects dummy keys');
putenv('APP_URL=http://localhost:18092'); putenv('TURNSTILE_TEST_MODE=1');
checkTurnstile(SignupTurnstile::fromEnv()->testing(), 'explicit local test mode available');
putenv('APP_URL=https://skinsyntaxvn.app');
checkTurnstile(!SignupTurnstile::fromEnv()->testing(), 'production APP_URL cannot enable test mode');
$_SERVER['HTTP_HOST'] = 'localhost';
checkTurnstile(!SignupTurnstile::fromEnv()->testing(), 'spoofed Host cannot enable test mode');
putenv('APP_URL'); putenv('TURNSTILE_TEST_MODE');
echo $count . ' checks passed; no network or database used.' . PHP_EOL;
