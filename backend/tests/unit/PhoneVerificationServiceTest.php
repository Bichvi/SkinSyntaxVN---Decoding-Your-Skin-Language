<?php
require_once __DIR__ . '/../../app/services/PhoneVerificationService.php';

function checkPhoneVerification(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo 'PASS ' . $name . PHP_EOL;
}

checkPhoneVerification(PhoneVerificationService::normalizeVietnamPhone('0876 927 794') === '+84876927794', 'normalizes local Vietnam phone');
checkPhoneVerification(PhoneVerificationService::normalizeVietnamPhone('(+84) 876-927-794') === '+84876927794', 'normalizes E.164 Vietnam phone');
checkPhoneVerification(PhoneVerificationService::normalizeVietnamPhone('0123456789') === null, 'rejects invalid Vietnam prefix');
checkPhoneVerification(PhoneVerificationService::mask('+84876927794') === '0876***794', 'masks phone for the UI');

$config = [
    'api_key' => 'SK' . str_repeat('a', 32),
    'api_secret' => 'fixture-secret',
    'service_sid' => 'VA' . str_repeat('b', 32),
];
$calls = [];
$service = new PhoneVerificationService($config, static function (string $url, array $fields) use (&$calls): array {
    $calls[] = [$url, $fields];
    return str_ends_with($url, '/Verifications')
        ? ['status' => 201, 'body' => ['status' => 'pending']]
        : ['status' => 200, 'body' => ['status' => $fields['Code'] === '263517' ? 'approved' : 'pending']];
});

checkPhoneVerification($service->isConfigured(), 'accepts scoped Verify credentials');
checkPhoneVerification($service->send('+84876927794')['ok'], 'starts SMS verification');
checkPhoneVerification($calls[0][1] === ['To' => '+84876927794', 'Channel' => 'sms', 'Locale' => 'vi'], 'sends only required verification fields');
checkPhoneVerification(!$service->check('+84876927794', '111111')['ok'], 'rejects unapproved code');
checkPhoneVerification($service->check('+84876927794', '263517')['ok'], 'accepts provider-approved code');
checkPhoneVerification(!$service->check('+84876927794', 'abc')['ok'] && count($calls) === 3, 'rejects malformed code before provider call');

$missing = new PhoneVerificationService(['api_key' => '', 'api_secret' => '', 'service_sid' => '']);
checkPhoneVerification(!$missing->send('+84876927794')['ok'], 'fails closed when SMS is not configured');
