<?php
require_once __DIR__ . '/../../app/services/SocialOAuth.php';
require_once __DIR__ . '/../../app/models/NguoiDung.php';
require_once __DIR__ . '/../../app/controllers/AuthController.php';

define('APP_URL', 'https://fixture.example.test');
function set_flash(string $type, string $message): void {}

function checkOAuth(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo 'PASS ' . $name . PHP_EOL;
}

$flow = SocialOAuth::begin('https://example.test/oauth');
$session = ['oauth_flow_google' => $flow];
checkOAuth(SocialOAuth::consume($session, 'facebook', $flow['state']) === null, 'state belongs to its provider');
checkOAuth(SocialOAuth::consume($session, 'google', 'unknown') === null, 'unrelated state rejected');
checkOAuth(SocialOAuth::consume($session, 'google', $flow['state']) === $flow, 'state accepted only once');
checkOAuth(SocialOAuth::consume($session, 'google', $flow['state']) === null, 'consumed state rejected');
$session = ['oauth_flow_google' => array_replace($flow, ['expires' => time() - 1])];
checkOAuth(SocialOAuth::consume($session, 'google', $flow['state']) === null, 'expired state rejected');
checkOAuth(strlen(SocialOAuth::challenge($flow['verifier'])) === 43, 'PKCE S256 challenge');

$privateKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$publicKey = openssl_pkey_get_details($privateKey)['key'];
$fetchKeys = static fn(): array => ['fixture' => $publicKey];
$b64 = static fn(string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
$claims = [
    'iss' => 'https://accounts.google.com', 'aud' => 'fixture-client', 'sub' => 'google-subject',
    'nonce' => $flow['nonce'], 'iat' => time() - 2, 'exp' => time() + 60,
    'email' => 'Demo@example.test', 'email_verified' => true,
];
$sign = static function(array $claims) use ($b64, $privateKey): string {
    $message = $b64(json_encode(['alg' => 'RS256', 'kid' => 'fixture'])) . '.' . $b64(json_encode($claims));
    openssl_sign($message, $signature, $privateKey, OPENSSL_ALGO_SHA256);
    return $message . '.' . $b64($signature);
};
$valid = $sign($claims);
$verify = static fn(string $value): ?array => SocialOAuth::googleIdentity($value, 'fixture-client', $flow['nonce'], $fetchKeys);
checkOAuth($verify($valid) === ['subject' => 'google-subject', 'email' => 'demo@example.test'], 'Google signed identity');
foreach (['aud' => 'other', 'iss' => 'https://example.test', 'nonce' => 'other', 'exp' => time() - 1,
    'email_verified' => false, 'sub' => ''] as $key => $value) {
    checkOAuth($verify($sign(array_replace($claims, [$key => $value]))) === null, 'Google rejects ' . $key);
}
checkOAuth(SocialOAuth::googleIdentity($valid, 'fixture-client', $flow['nonce'], static fn() => []) === null, 'Google rejects missing key');

$meta = ['is_valid' => true, 'type' => 'USER', 'app_id' => '123', 'user_id' => '456', 'expires_at' => time() + 60];
$profile = ['id' => '456', 'email' => 'demo@example.test'];
checkOAuth(SocialOAuth::facebookIdentity($meta, $profile, '123') === ['subject' => '456', 'email' => 'demo@example.test'], 'Facebook valid app and subject');
checkOAuth(SocialOAuth::facebookIdentity($meta, $profile, 'other') === null, 'Facebook wrong app rejected');
checkOAuth(SocialOAuth::facebookIdentity($meta, ['id' => '457'], '123') === null, 'Facebook mismatched subject rejected');
checkOAuth(SocialOAuth::facebookIdentity(array_replace($meta, ['expires_at' => time() - 1]), $profile, '123') === null, 'Facebook expired token rejected');
checkOAuth(SocialOAuth::facebookIdentity(array_replace($meta, ['is_valid' => false]), $profile, '123') === null, 'Facebook invalid token rejected');

$links = new class {
    private array $records = [];
    public function updateOne(array $filter, array $change, array $options): void {
        $this->records[$filter['_id']] ??= $change['$setOnInsert'];
    }
    public function findOne(array $filter): ?array {
        return $this->records[$filter['_id']] ?? null;
    }
    public function find(array $filter, array $options = []): array {
        return array_values(array_filter($this->records, static function (array $record) use ($filter): bool {
            return (string)($record['customer_id'] ?? '') === (string)($filter['customer_id'] ?? '')
                && in_array((string)($record['provider'] ?? ''), (array)($filter['provider']['$in'] ?? []), true);
        }));
    }
};
$accounts = new class {
    public function findOne(array $filter): array { return ['_id' => $filter['_id'], 'email' => 'verified@example.test']; }
};
$model = new NguoiDung((object)['customer_social_identities' => $links, 'nguoidung' => $accounts]);
checkOAuth($model->findSocialCustomer('google', 'same') === null, 'unlinked identity is not looked up by email');
checkOAuth($model->linkSocialCustomer('google', 'same', 'id-1'), 'bind first identity');
checkOAuth($model->linkSocialCustomer('google', 'same', 'id-1'), 'repeat bind is idempotent');
checkOAuth(!$model->linkSocialCustomer('google', 'same', 'id-2'), 'subject cannot be reassigned');
checkOAuth($model->linkSocialCustomer('facebook', 'same', 'id-2'), 'subject namespace is provider-specific');
checkOAuth($model->findSocialCustomer('google', 'same')['_id'] === 'id-1', 'linked identity uses stored account ID');
checkOAuth($model->socialProvidersForCustomer('id-1') === ['google' => true, 'facebook' => false], 'lists linked providers for account settings');

$controller = new AuthController((object)['customer_social_identities' => $links, 'nguoidung' => $accounts]);
$confirmLink = new ReflectionMethod(AuthController::class, 'linkPendingSocialLogin');
$pending = ['provider' => 'google', 'subject' => 'pending', 'email' => 'verified@example.test', 'expires' => time() + 60, 'form_token' => bin2hex(random_bytes(32))];
$signedIn = ['_id' => 'id-1', 'email' => 'verified@example.test'];
$_SESSION = ['oauth_pending_link' => $pending];
$_POST = ['oauth_link_token' => $pending['form_token']];
$_SERVER['HTTP_ORIGIN'] = 'https://wrong.example.test';
$confirmLink->invoke($controller, $signedIn);
checkOAuth($model->findSocialCustomer('google', 'pending') === null, 'cross-origin password POST cannot confirm a link');
$_SESSION = ['oauth_pending_link' => $pending];
$_SERVER['HTTP_ORIGIN'] = APP_URL;
$confirmLink->invoke($controller, array_replace($signedIn, ['email' => 'other@example.test']));
checkOAuth($model->findSocialCustomer('google', 'pending') === null, 'different account email cannot confirm a link');
$_SESSION = ['oauth_pending_link' => $pending];
$_POST = [];
$confirmLink->invoke($controller, $signedIn);
checkOAuth($model->findSocialCustomer('google', 'pending') === null, 'password POST also needs the pending form token');
$_SESSION = ['oauth_pending_link' => $pending];
$_POST = ['oauth_link_token' => $pending['form_token']];
unset($_SERVER['HTTP_ORIGIN']);
$confirmLink->invoke($controller, $signedIn);
checkOAuth($model->findSocialCustomer('google', 'pending')['_id'] === 'id-1'
    && !isset($_SESSION['oauth_pending_link']), 'password confirmation with a valid form token binds the verified subject once without Origin');

$code = '263517';
$challenge = ['hash' => password_hash($code, PASSWORD_BCRYPT), 'expires' => time() + 300, 'failed_attempts' => 0];
$pendingCode = ['email_challenge' => $challenge];
checkOAuth(!SocialOAuth::consumeLinkCode($pendingCode, '111111')
    && $pendingCode['email_challenge']['failed_attempts'] === 1, 'incorrect link code counts an attempt');
checkOAuth(SocialOAuth::consumeLinkCode($pendingCode, $code)
    && !SocialOAuth::consumeLinkCode($pendingCode, $code), 'correct email link code can only be consumed once');
$pendingCode = ['email_challenge' => array_replace($challenge, ['expires' => time() - 1])];
checkOAuth(!SocialOAuth::consumeLinkCode($pendingCode, $code)
    && !isset($pendingCode['email_challenge']), 'expired link code is discarded');
$pendingCode = ['email_challenge' => array_replace($challenge, ['failed_attempts' => 4])];
checkOAuth(!SocialOAuth::consumeLinkCode($pendingCode, '111111')
    && !SocialOAuth::consumeLinkCode($pendingCode, $code), 'fifth failed link attempt locks the code');

$resetRows = new class {
    public array $rows = [];
    public int $writes = 0;
    public function findOneAndUpdate(array $filter, array $update): ?array {
        $row = $this->rows[$filter['token_hash']] ?? null;
        if (!$row || $row['expires_at'] < $filter['expires_at']['$gte'] || $row['used_at'] !== $filter['used_at']) return null;
        $this->rows[$filter['token_hash']] = array_replace($row, $update['$set']);
        $this->writes++;
        return $row;
    }
};
$current = str_repeat('a', 64);
$expired = str_repeat('b', 64);
$resetRows->rows = [
    hash('sha256', $current) => ['email' => 'demo@example.test', 'expires_at' => new \MongoDB\BSON\UTCDateTime((time() + 60) * 1000), 'used_at' => null],
    hash('sha256', $expired) => ['email' => 'demo@example.test', 'expires_at' => new \MongoDB\BSON\UTCDateTime((time() - 60) * 1000), 'used_at' => null],
];
$resetModel = new NguoiDung((object)['password_reset_tokens' => $resetRows]);
checkOAuth($resetModel->consumePasswordResetToken($expired) === null, 'expired reset token rejected');
checkOAuth($resetModel->consumePasswordResetToken(str_repeat('c', 64)) === null, 'unknown reset token rejected');
checkOAuth($resetModel->consumePasswordResetToken($current)['email'] === 'demo@example.test', 'reset token claimed by matching email');
checkOAuth($resetModel->consumePasswordResetToken($current) === null && $resetRows->writes === 1, 'reset token cannot be claimed twice');
