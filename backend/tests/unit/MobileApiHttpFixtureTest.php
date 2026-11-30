<?php
declare(strict_types=1);

// Run only inside the LOCAL PHP container with docker exec -e DB_MODE=local.
if (!is_file('/.dockerenv') || getenv('DB_MODE') !== 'local') {
    fwrite(STDERR, "Local Docker is required for the isolated MongoDB fixture.\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
$tag = bin2hex(random_bytes(8));
$dbName = 'skinsyntax_mobile_fixture_' . $tag;
$client = new MongoDB\Client('mongodb://mongodb:27017', ['serverSelectionTimeoutMS' => 3000]);
$db = $client->selectDatabase($dbName);
$server = null;
$socialSessionFile = null;
$status = 1;

function verify(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException($label);
    echo 'PASS ' . $label . PHP_EOL;
}

function api(string $base, string $action, string $method = 'GET', ?array $body = null, string $token = '', string $idempotencyKey = ''): array
{
    $headers = ['Accept: application/json'];
    if ($body !== null) $headers[] = 'Content-Type: application/json';
    if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;
    if ($idempotencyKey !== '') $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    $handle = curl_init($base . '/index.php?r=mobile_api&action=' . $action);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 8, CURLOPT_HEADER => true,
    ]);
    if ($body !== null) curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    $raw = curl_exec($handle);
    if ($raw === false) throw new RuntimeException('Fixture request failed: ' . $action);
    $code = curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $headerLength = curl_getinfo($handle, CURLINFO_HEADER_SIZE);
    $responseHeaders = substr($raw, 0, $headerLength);
    curl_close($handle);
    $body = json_decode(substr($raw, $headerLength), true, 512, JSON_THROW_ON_ERROR);
    if (!preg_match('/^Cache-Control: .*no-store/im', $responseHeaders)) {
        throw new RuntimeException('Missing no-store: ' . $action);
    }
    return [$code, $body];
}

function web(CurlHandle $handle, string $base, string $route, ?array $form = null): array
{
    curl_setopt_array($handle, [
        CURLOPT_URL => $base . '/index.php?r=' . $route,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 8,
    ]);
    if ($form !== null) {
        curl_setopt($handle, CURLOPT_POST, true);
        curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($form));
    } else {
        curl_setopt($handle, CURLOPT_HTTPGET, true);
    }
    $raw = curl_exec($handle);
    if ($raw === false) throw new RuntimeException('Web fixture request failed: ' . $route);
    return [curl_getinfo($handle, CURLINFO_HTTP_CODE), $raw];
}

try {
    $password = 'mobile-fixture-' . $tag;
    $a = 'a-' . $tag . '@example.test';
    $b = 'b-' . $tag . '@example.test';
    $staff = 'staff-' . $tag . '@example.test';
    $digest = password_hash($password, PASSWORD_DEFAULT);
    $db->nguoidung->insertMany([
        ['email' => $a, 'mat_khau' => $digest, 'ho_ten' => 'Demo A'],
        ['email' => $b, 'mat_khau' => $digest, 'ho_ten' => 'Demo B'],
        ['email' => $staff, 'mat_khau' => $digest],
    ]);
    $db->khach_hang->insertMany([
        ['ma_kh' => 101, 'email' => $a, 'ho_ten' => 'Demo A'],
        ['ma_kh' => 102, 'email' => $b, 'ho_ten' => 'Demo B'],
        ['ma_kh' => 103, 'email' => $staff, 'ho_ten' => 'Demo Staff'],
    ]);
    $db->nhan_vien->insertOne(['email' => $staff]);
    $db->san_pham->insertOne([
        'ma_san_pham' => '9001', 'ten_san_pham' => 'Fixture serum',
        'gia_ban' => 120000, 'trang_thai' => 'active', 'so_luong_ton_kho' => 4,
    ]);
    $listener = stream_socket_server('tcp://127.0.0.1:0');
    if (!is_resource($listener)) throw new RuntimeException('Fixture listener unavailable');
    $address = stream_socket_get_name($listener, false);
    fclose($listener);
    putenv('MONGO_DB_NAME=' . $dbName);
    putenv('CACHE_DRIVER=none');
    putenv('CACHE_PREFIX=' . $dbName . ':');
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', $root . '/public'], [
        0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w'],
    ], $pipes);
    if (!is_resource($server)) throw new RuntimeException('Fixture HTTP server unavailable');
    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $socket = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($socket !== false) {
            fclose($socket);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) throw new RuntimeException('Fixture HTTP server did not start');
    $base = 'http://' . $address;
    [$code, $product] = api($base, 'catalog.product&id=9001');
    verify($code === 200 && $product['ok'], 'public product uses live API JSON');
    verify(api($base, 'account.profile')[0] === 401, 'guest cannot read a profile');
    verify(api($base, 'auth.login', 'POST', ['email' => $staff, 'password' => $password])[0] === 401, 'staff cannot mint a customer token');
    [$codeA, $responseA] = api($base, 'auth.login', 'POST', ['email' => $a, 'password' => $password]);
    [$codeB, $responseB] = api($base, 'auth.login', 'POST', ['email' => $b, 'password' => $password]);
    $tokenA = (string)($responseA['token'] ?? '');
    $tokenB = (string)($responseB['token'] ?? '');
    verify($codeA === 200 && $codeB === 200 && $tokenA !== '' && $tokenB !== '' && $tokenA !== $tokenB,
        'two independent customer tokens');
    verify(api($base, 'auth.me', token: $tokenA)[1]['user']['ma_kh'] === 101
        && api($base, 'auth.me', token: $tokenB)[1]['user']['ma_kh'] === 102, 'token identity isolation');
    $add = ['product_id' => '9001', 'quantity' => 2];
    $operation = 'fixture-' . $tag;
    [$addCode, $added] = api($base, 'cart.add', 'POST', $add, $tokenA, $operation);
    verify($addCode === 200 && $added['cart']['item_count'] === 2 && $added['cart']['subtotal'] === 240000,
        'cart uses current server price');
    [$replayCode, $replay] = api($base, 'cart.add', 'POST', $add, $tokenA, $operation);
    verify($replayCode === 200 && $replay['duplicate'] && $replay['cart']['item_count'] === 2,
        'cart retries are idempotent');
    verify(api($base, 'cart.get', token: $tokenB)[1]['cart']['item_count'] === 0, 'cart does not leak between accounts');
    $webA = curl_init();
    curl_setopt($webA, CURLOPT_COOKIEFILE, '');
    verify(web($webA, $base, 'xulydangnhap', ['email' => $a, 'mat_khau' => $password])[0] === 302,
        'website accepts the matching fixture login');
    [$webCode, $webCart] = web($webA, $base, 'giohang');
    verify($webCode === 200 && preg_match('/data-product-id="9001"[^>]+data-qty="2"/s', $webCart) === 1,
        'website sees quantities added from mobile');
    web($webA, $base, 'them_gio_hang_ajax', ['product_id' => '9001', 'quantity' => 1]);
    verify(api($base, 'cart.get', token: $tokenA)[1]['cart']['item_count'] === 3,
        'mobile sees the website cart delta');
    verify(web($webA, $base, 'dangxuat')[0] === 302, 'website logout returns to the storefront');
    [$guestCode, $guestCart] = web($webA, $base, 'giohang');
    verify($guestCode === 200 && !str_contains($guestCart, 'data-product-id="9001"'),
        'account cart does not stay in the logged-out browser session');
    verify(web($webA, $base, 'xulydangnhap', ['email' => $b, 'mat_khau' => $password])[0] === 302
        && api($base, 'cart.get', token: $tokenB)[1]['cart']['item_count'] === 0,
        'switching accounts does not import the previous account cart');
    curl_close($webA);
    $db->san_pham->updateOne(['ma_san_pham' => '9001'], ['$set' => ['gia_ban' => 130000, 'so_luong_ton_kho' => 1]]);
    $adjusted = api($base, 'cart.get', token: $tokenA)[1]['cart'];
    verify($adjusted['item_count'] === 1 && $adjusted['subtotal'] === 130000,
        'cart is recalculated with changed stock and price');
    $favorite = ['product_id' => '9001', 'favorite' => true];
    verify(api($base, 'favorites.set', 'PUT', $favorite, $tokenA)[0] === 200, 'authenticated favorite write');
    verify(api($base, 'favorites.list', token: $tokenB)[1]['product_ids'] === [], 'favorites do not leak');
    verify(api($base, 'auth.logout', 'POST', [], $tokenA)[0] === 200
        && api($base, 'auth.me', token: $tokenA)[0] === 401
        && api($base, 'auth.me', token: $tokenB)[0] === 200, 'logout revokes only the submitted session');

    require_once $root . '/app/models/NguoiDung.php';
    $users = new NguoiDung($db);
    $existing = 'history-' . $tag . '@example.test';
    $db->khach_hang->insertOne(['ma_kh' => 180, 'email' => $existing, 'ho_ten' => 'Profile with history', 'profile_marker' => 'preserve']);
    $db->hoa_don->insertOne(['ma_hoa_don' => 181, 'ma_kh' => 180, 'email' => $existing]);
    $db->chi_tiet_hoa_don->insertOne(['ma_hoa_don' => 181, 'ma_san_pham' => '9001']);
    $newEmail = 'signup-' . $tag . '@example.test';
    verify($users->taoMoi('New registration', $newEmail, $password, ['terms_agree' => true])
        && $db->khach_hang->countDocuments(['email' => $newEmail]) === 1,
        'new email creates a login and customer profile');
    verify(!$users->taoMoi('Existing profile', $existing, $password)
        && $users->timTheoEmail($existing) === null, 'registration does not claim an existing profile');
    verify(!$users->taoMoi('Duplicate', strtoupper($newEmail), 'replacement-password')
        && !$users->taoMoi('Staff collision', $staff, $password), 'registration rejects duplicate and staff emails');
    $profile = $db->khach_hang->findOne(['email' => $existing]);
    verify(($profile['ma_kh'] ?? null) === 180 && ($profile['profile_marker'] ?? null) === 'preserve'
        && $db->hoa_don->countDocuments(['ma_hoa_don' => 181]) === 1
        && $db->chi_tiet_hoa_don->countDocuments(['ma_hoa_don' => 181]) === 1
        && password_verify($password, $users->timTheoEmail($newEmail)['mat_khau']),
        'original profile, order, order item and password remain intact');

    foreach (['google', 'facebook'] as $provider) {
        $socialEmail = $provider . '-' . $tag . '@example.test';
        $subject = 'first-' . $tag;
        $social = $users->createSocialCustomer($provider, $subject, $socialEmail, 'Social fixture');
        verify($social && $social['mat_khau'] === ''
            && (string)$users->findSocialCustomer($provider, $subject)['_id'] === (string)$social['_id']
            && $db->khach_hang->countDocuments(['email' => $socialEmail]) === 1,
            $provider . ' creates and binds a new customer without a password');
        $retry = $users->createSocialCustomer($provider, $subject, strtoupper($socialEmail), 'Repeated callback');
        verify($retry && (string)$retry['_id'] === (string)$social['_id']
            && $db->nguoidung->countDocuments(['email' => $socialEmail]) === 1
            && $db->khach_hang->countDocuments(['email' => $socialEmail]) === 1,
            $provider . ' same-identity retry does not create duplicates');
        verify($users->createSocialCustomer($provider, 'other-' . $tag, $socialEmail, 'Other identity') === null
            && $users->findSocialCustomer($provider, 'other-' . $tag) === null,
            $provider . ' matching email alone cannot claim a recently created social customer');
    }
    verify($users->createSocialCustomer('google', 'legacy-' . $tag, $a, 'New display name') === null
        && $users->createSocialCustomer('facebook', 'guest-' . $tag, $existing, 'New display name') === null
        && $users->createSocialCustomer('google', 'staff-' . $tag, $staff, 'New display name') === null
        && $users->timTheoEmail($a)['mat_khau'] === $digest
        && $db->khach_hang->findOne(['email' => $existing])['profile_marker'] === 'preserve',
        'OAuth creation cannot silently claim or modify existing customer, profile, or staff');
    $webGuest = curl_init();
    curl_setopt($webGuest, CURLOPT_COOKIEFILE, '');
    verify(web($webGuest, $base, 'auth_social', ['oauth_link_action' => 'verify_code', 'oauth_link_code' => '263517'])[0] === 302
        && web($webGuest, $base, 'hoso')[0] === 302, 'email link POST without an OAuth session cannot sign in');
    curl_close($webGuest);

    $socialSession = bin2hex(random_bytes(16));
    $socialSessionFile = (session_save_path() ?: sys_get_temp_dir()) . '/sess_' . $socialSession;
    $socialFormToken = bin2hex(random_bytes(32));
    $socialCode = '263517';
    $pendingLink = [
        'provider' => 'facebook',
        'subject' => 'confirmed-legacy-' . $tag,
        'email' => $a,
        'customer_id' => (string)$users->timTheoEmail($a)['_id'],
        'form_token' => $socialFormToken,
        'expires' => time() + 300,
        'email_challenge' => ['hash' => password_hash($socialCode, PASSWORD_BCRYPT), 'expires' => time() + 300],
    ];
    file_put_contents($socialSessionFile, 'oauth_pending_link|' . serialize($pendingLink));
    $webSocial = curl_init();
    curl_setopt($webSocial, CURLOPT_COOKIEFILE, '');
    curl_setopt($webSocial, CURLOPT_COOKIELIST, 'Set-Cookie: ' . session_name() . '=' . $socialSession . '; Domain=127.0.0.1; Path=/');
    [$statusCode, $page] = web($webSocial, $base, 'home&auth=login');
    verify($statusCode === 200 && str_contains($page, 'name="oauth_link_code"')
        && str_contains($page, 'value="verify_code"'), 'website renders email-code confirmation for an existing OAuth customer');
    $form = ['oauth_link_action' => 'verify_code', 'oauth_link_token' => $socialFormToken];
    verify(web($webSocial, $base, 'auth_social', $form + ['oauth_link_code' => '111111'])[0] === 302
        && $users->findSocialCustomer('facebook', $pendingLink['subject']) === null,
        'incorrect email code does not bind an existing customer');
    verify(web($webSocial, $base, 'auth_social', $form + ['oauth_link_code' => $socialCode])[0] === 302
        && web($webSocial, $base, 'hoso')[0] === 200
        && (string)$users->findSocialCustomer('facebook', $pendingLink['subject'])['_id'] === $pendingLink['customer_id']
        && $users->timTheoEmail($a)['mat_khau'] === $digest, 'valid email code links and signs in the original customer without changing the password');
    web($webSocial, $base, 'dangxuat');
    curl_close($webSocial);
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, 'Fixture FAIL: ' . $error->getMessage() . PHP_EOL);
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    if ($socialSessionFile && is_file($socialSessionFile)) unlink($socialSessionFile);
    // This is a random, newly created namespace, connected to Docker-local Mongo only.
    $client->dropDatabase($dbName);
}
exit($status);
