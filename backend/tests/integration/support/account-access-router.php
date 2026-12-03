<?php
declare(strict_types=1);

// Test-only router. No external OAuth endpoints and no non-fixture DBs are allowed.
$name = (string)getenv('MONGO_DB_NAME');
if (!is_file('/.dockerenv') || getenv('DB_MODE') !== 'local'
    || !preg_match('/^skinsyntax_account_access_fixture_[a-f0-9]+$/D', $name)
    || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403); exit;
}
$root = dirname(__DIR__, 3);
$fixture = json_decode(file_get_contents((string)getenv('ACCOUNT_ACCESS_FIXTURE_FILE')), true, 512, JSON_THROW_ON_ERROR);
require $root . '/vendor/autoload.php';
require_once $root . '/app/services/AccountAccess.php';
require_once $root . '/app/controllers/AuthController.php';
require_once $root . '/app/services/ChatAgentToken.php';
require_once $root . '/app/services/ChatAgentAudit.php';
require_once $root . '/app/controllers/ChatAgentInternalController.php';
RateLimiter::setShared(new RateLimiter(null));
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/index.php') { header('X-Fixture-Route: ' . (string)($_GET['r'] ?? 'missing') . ':' . (string)($_SERVER['REQUEST_METHOD'] ?? 'missing')); require $root . '/public/index.php'; return; }

session_start();
define('BASE_URL', '.');
define('APP_URL', $fixture['base']);
define('SOCIAL_LOCAL_FALLBACK', '1');
foreach (['GOOGLE','FACEBOOK'] as $provider) {
    define($provider . '_OAUTH_CLIENT_ID', 'fixture-client');
    define($provider . '_OAUTH_CLIENT_SECRET', 'fixture-transport-only');
}
if (!function_exists('set_flash')) {
    function set_flash(string $type, string $message): void { $_SESSION['flash'][$type] = $message; }
    function current_user(): ?array { return $_SESSION['user'] ?? null; }
    function current_role(): string { return (string)($_SESSION['user']['role'] ?? 'guest'); }
}
$db = (new MongoDB\Client('mongodb://mongodb:27017', ['serverSelectionTimeoutMS' => 2000]))->selectDatabase($name);
$access = new AccountAccess($db);
if ($path === '/outage') {
    require_once $root . '/tests/unit/support/AccountAccessFake.php';
    $outage = new AccountAccessFakeDb();
    $outage->nguoidung->failReads = true;
    AccountAccess::enforceWebRequest($outage);
    echo '{"guest":true}'; return;
}
AccountAccess::enforceWebRequest($db);
header('Cache-Control: no-store');
header('Content-Type: application/json');
if ($path === '/who') {
    echo json_encode(['logged_in' => !empty($_SESSION['user']), 'role' => current_role(), 'auth_context' => $_SESSION['auth_context'] ?? null]); return;
}
if ($path === '/legacy') {
    $kind = (string)($_GET['kind'] ?? 'customer');
    $key = $kind === 'customer' ? 'customer' : $kind;
    $row = $fixture['users'][$key];
    $_SESSION['user'] = ['id' => $kind === 'customer' ? $row['_id'] : 'staff-' . $row['ma_nv'], 'email' => $row['email'], 'role' => $kind === 'customer' ? 'khach_hang' : ($kind === 'admin' ? 'admin' : 'nhanvien')];
    unset($_SESSION['auth_context']); echo '{"seeded":true}'; return;
}
if ($path === '/seed-pending') {
    $target = $fixture['users']['customer'];
    $code = (string)random_int(100000, 999999);
    $token = bin2hex(random_bytes(32));
    $_SESSION['oauth_pending_link'] = [
        'customer_id' => $target['_id'], 'email' => $target['email'], 'provider' => 'facebook',
        'subject' => 'pending-fixture', 'form_token' => $token, 'expires' => time()+300,
        'email_challenge' => ['hash' => password_hash($code, PASSWORD_BCRYPT), 'expires' => time()+300],
    ];
    echo json_encode(['oauth_link_action'=>'verify_code','oauth_link_token'=>$token,'oauth_link_code'=>$code]);
    return;
}
if ($path === '/delegated') {
    $claims = ['sub' => 'fixture-delegated', 'em' => (string)($_SESSION['user']['email'] ?? ''), 'auth_context' => $_SESSION['auth_context'] ?? null];
    echo json_encode(['token' => ChatAgentToken::issue($claims, $fixture['delegated_secret'])]); return;
}
if ($path === '/delegated-check') {
    $_SERVER['HTTP_X_INTERNAL_TOKEN'] = 'fixture-internal-only';
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . (string)($_POST['token'] ?? '');
    (new ChatAgentInternalController('fixture-internal-only', $fixture['delegated_secret'], $db))->handle('internal_agent_ping');
    return;
}
if ($path === '/oauth/begin' || $path === '/oauth/callback') {
    $provider = (string)($_GET['provider'] ?? '');
    if ($path === '/oauth/begin') $_SESSION['_fixture_target'] = (string)($_GET['target'] ?? 'customer');
    $target = $fixture['users'][$_SESSION['_fixture_target'] ?? 'customer'];
    $flow = $_SESSION['oauth_flow_' . $provider] ?? [];
    $mutated = false;
    $transport = static function (string $url, array $options) use ($fixture, $target, $flow, $provider, $access, $db, &$mutated): array {
        if (!$mutated && ($_GET['lock_during_exchange'] ?? '') === '1') {
            $row = $access->accountById('nguoidung', $target['_id']);
            $access->changeStatus('nguoidung', $target['_id'], 'locked', (string)$row['acceptance_run']);
            $mutated = true;
        }
        if ($url === 'https://www.googleapis.com/oauth2/v1/certs') return ['fixture-key' => $fixture['public_key']];
        if ($url === 'https://oauth2.googleapis.com/token') {
            $b = static fn($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $message = $b(json_encode(['alg' => 'RS256', 'kid' => 'fixture-key'])) . '.' . $b(json_encode([
                'iss' => 'https://accounts.google.com', 'aud' => 'fixture-client', 'sub' => $target['google_sub'],
                'nonce' => $flow['nonce'], 'iat' => time() - 1, 'exp' => time() + 60,
                'email' => $target['email'], 'email_verified' => true,
            ]));
            openssl_sign($message, $signature, $fixture['private_key'], OPENSSL_ALGO_SHA256);
            return ['id_token' => $message . '.' . $b($signature)];
        }
        if ($provider === 'facebook' && str_contains($url, '/debug_token?')) return ['data' => [
            'is_valid' => true, 'type' => 'USER', 'app_id' => 'fixture-client', 'user_id' => $target['facebook_sub'],
            'expires_at' => time() + 60, 'data_access_expires_at' => time() + 60,
        ]];
        if ($provider === 'facebook' && str_contains($url, '/me?')) return ['id' => $target['facebook_sub'], 'email' => $target['email']];
        if ($provider === 'facebook' && str_contains($url, '/oauth/access_token?')) return ['access_token' => 'fixture-access-only'];
        throw new RuntimeException('Unexpected OAuth transport URL; network is forbidden.');
    };
    $controller = new AuthController($db, $transport);
    if ($path === '/oauth/begin') $controller->authSocial();
    else $controller->authSocialCallback();
    return;
}
http_response_code(404); echo '{"error":"fixture route not found"}';
