<?php
declare(strict_types=1);

// Run in the local Docker PHP service. Uses its own randomly named test database.
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/app/controllers/TaiKhoanController.php';
require_once dirname(__DIR__, 2) . '/app/controllers/MobileApiController.php';

const TEST_EMAIL = 'birthday@example.test';
const TEST_MONGO = 'mongodb://skinsyntax-mongo:27017/?serverSelectionTimeoutMS=3000';

function current_user(): ?array {
    return isset($_SERVER['HTTP_X_TEST_LOGIN']) ? ['email' => TEST_EMAIL, 'id' => 1] : null;
}
function is_logged_in(): bool { return current_user() !== null; }
function current_role(): string { return 'fixture'; }
function account_avatar_url(array $user): string { return ''; }
function get_flash(string $name): ?string { return null; }
function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

if (PHP_SAPI === 'cli-server') {
    $database = getenv('BIRTHDAY_TEST_DB') ?: '';
    if (!preg_match('/^skinsyntax_birthday_test_[0-9a-f]{16}$/D', $database) || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
        http_response_code(403);
        exit;
    }
    $db = (new MongoDB\Client(TEST_MONGO))->selectDatabase($database);
    define('BASE_URL', '');
    $_SESSION['account_security_csrf'] = getenv('BIRTHDAY_TEST_CSRF');
    if (isset($_GET['action'])) (new MobileApiController($db))->dispatch();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') (new TaiKhoanController($db))->capNhatThongTin();
    $khachHang = (new TaiKhoan($db))->getKhachHangByEmail(TEST_EMAIL) ?? [];
    $account = ['email' => TEST_EMAIL];
    $accountSecurityToken = $_SESSION['account_security_csrf'];
    require dirname(__DIR__, 3) . '/frontend/views/hoso.php';
    return;
}

if (PHP_SAPI !== 'cli') exit(2);

function check(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS {$label}\n";
}

function request(string $url, string $method, array $headers = [], string $body = ''): array {
    $options = ['method' => $method, 'header' => implode("\r\n", $headers), 'ignore_errors' => true, 'timeout' => 5];
    if ($method !== 'GET') $options['content'] = $body;
    $response = file_get_contents($url, false, stream_context_create(['http' => $options]));
    return [(int)explode(' ', $http_response_header[0] ?? '0 0')[1], $response ?: ''];
}

$dbName = 'skinsyntax_birthday_test_' . bin2hex(random_bytes(8));
$db = (new MongoDB\Client(TEST_MONGO))->selectDatabase($dbName);
$csrf = bin2hex(random_bytes(32));
$server = null;
try {
    $db->khach_hang->insertOne(['ma_kh' => 1, 'email' => TEST_EMAIL, 'ho_ten' => 'Test', 'nam_sinh' => 2003]);
    $db->nguoidung->insertOne(['email' => TEST_EMAIL, 'ho_ten' => 'Test']);
    $token = (new MobileSessionStore($db))->issue(1)['token'];
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$socket) throw new RuntimeException('Cannot reserve test port: ' . $error);
    $listen = stream_socket_get_name($socket, false);
    fclose($socket);
    $server = proc_open([PHP_BINARY, '-S', $listen, __FILE__], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $pipes, null, [
        'BIRTHDAY_TEST_DB' => $dbName, 'BIRTHDAY_TEST_CSRF' => $csrf,
    ]);
    if (!is_resource($server)) throw new RuntimeException('Cannot start test server');
    for ($i = 0; $i < 40; $i++) {
        $ready = @stream_socket_client('tcp://' . $listen, $errno, $error, 0.1);
        if ($ready) { fclose($ready); break; }
        usleep(50000);
    }

    $base = 'http://' . $listen . '/index.php';
    $web = static fn(array $data, bool $login = true): array => request($base, 'POST', array_merge(
        ['Content-Type: application/x-www-form-urlencoded', 'X-Requested-With: XMLHttpRequest'],
        $login ? ['X-Test-Login: 1'] : []
    ), http_build_query($data + ['ho_ten' => 'Test']));
    $mobile = static fn(string $method, array $data = []): array => request($base . '?action=account.profile', $method,
        ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
        json_encode($data + ['ho_ten' => 'Test'], JSON_THROW_ON_ERROR));
    $read = static fn(): array => (array)$db->khach_hang->findOne(['ma_kh' => 1]);
    $profile = static fn(array $response): array => json_decode($response[1], true, 512, JSON_THROW_ON_ERROR)['profile'] ?? [];

    [$status, $html] = request($base, 'GET');
    check($status === 200 && str_contains($html, 'Năm sinh đã lưu: 2003') && preg_match('/id="profileBirthday"[^>]*value=""/', $html) === 1, 'Legacy year, blank date on initial render');
    check($profile($mobile('GET'))['nam_sinh'] === 2003 && $profile($mobile('GET'))['ngay_sinh'] === null, 'Legacy year-only mobile GET');
    check($web([])[0] === 200 && $read()['nam_sinh'] === 2003 && !isset($read()['ngay_sinh']), 'Unrelated web edit preserves the legacy year');
    check($web(['ngay_sinh' => '2004-02-29'], false)[0] === 401, 'Web rejects unauthenticated save');
    check($web(['ngay_sinh' => '2004-02-29'])[0] === 403, 'Web rejects missing CSRF');
    foreach (['2003-02-29', '2004-2-09', '1899-12-31', '9999-01-01', ['2004-02-29']] as $invalid) {
        check($web(['ngay_sinh' => $invalid, 'security_token' => $csrf])[0] === 422, 'Web rejects invalid birthday ' . json_encode($invalid));
    }
    check($read()['nam_sinh'] === 2003 && !isset($read()['ngay_sinh']), 'Rejected requests leave MongoDB data intact');
    $saved = $web(['ngay_sinh' => '2004-02-29', 'security_token' => $csrf, 'nam_sinh' => '1999']);
    check($saved[0] === 200 && $profile($saved) === ['ngay_sinh' => '2004-02-29', 'nam_sinh' => 2004]
        && $read()['ngay_sinh'] === '2004-02-29' && $read()['nam_sinh'] === 2004, 'Web saves canonical date and derived year in MongoDB');
    [$status, $html] = request($base, 'GET');
    check($status === 200 && preg_match('/id="profileBirthday"[^>]*value="2004-02-29"/', $html) === 1, 'Fresh GET renders the saved date');
    check($profile($mobile('GET'))['ngay_sinh'] === '2004-02-29', 'Mobile GET reads the same date');
    check($mobile('PATCH', ['ngay_sinh' => '2020-04-31'])[0] === 422 && $read()['ngay_sinh'] === '2004-02-29', 'Mobile validation leaves stored date intact');
    check($mobile('PATCH', ['nam_sinh' => 1999])[0] === 200 && $read()['nam_sinh'] === 2004, 'Legacy client preserves authoritative full date');
    check($profile($mobile('PATCH', ['ngay_sinh' => '2000-12-31']))['ngay_sinh'] === '2000-12-31' && $read()['nam_sinh'] === 2000, 'Mobile PATCH persists date and derived year');
    check($web(['ngay_sinh' => '', 'security_token' => $csrf])[0] === 200 && $read()['ngay_sinh'] === null && $read()['nam_sinh'] === null, 'Explicit clearing removes the full date and year');
    check($mobile('PATCH', ['nam_sinh' => 2002])[0] === 200 && $read()['nam_sinh'] === 2002 && $read()['ngay_sinh'] === null, 'Legacy client can still save a year-only profile');
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $db->drop();
}
