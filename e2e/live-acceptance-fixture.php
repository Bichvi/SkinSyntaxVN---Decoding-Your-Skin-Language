<?php
declare(strict_types=1);

// Run directly to create a fresh fixture database. Use as auto_prepend_file
// for the loopback PHP server so the application uses the same database.
$database = getenv('MONGO_DB_NAME') ?: '';
if (!preg_match('/^skinsyntax_live_test_[a-z0-9]+$/D', $database)) {
    throw new RuntimeException('A dedicated livestream test database is required.');
}
putenv('DB_MODE=atlas');
putenv('MONGO_URI=mongodb://127.0.0.1:27017');
putenv('CACHE_DRIVER=none');

if (getenv('E2E_LIVE_RECORDING') === 'browser') {
    $_ENV['LIVE_RECORDING_MODE'] = 'browser';
    $_ENV['LIVE_BROWSER_RECORDING_ENABLED'] = '1';
    if (PHP_SAPI !== 'cli') header('X-SkinSyntax-Fixture-Recording: browser');
}

function ss_load_env(string $path): void {
    if (getenv('E2E_LIVE_ENABLE_CLOUD') !== '1' || !is_file($path)) return;
    $allowed = ['LIVEKIT_URL', 'LIVEKIT_API_KEY', 'LIVEKIT_API_SECRET', 'LIVEKIT_INTERNAL_URL', 'R2_ACCOUNT_ID', 'R2_ENDPOINT',
        'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY', 'R2_BUCKET', 'R2_REGION', 'R2_PUBLIC_BASE_URL',
        'LIVE_RECORDING_R2_ACCOUNT_ID', 'LIVE_RECORDING_R2_ENDPOINT', 'LIVE_RECORDING_R2_ACCESS_KEY_ID',
        'LIVE_RECORDING_R2_SECRET_ACCESS_KEY', 'LIVE_RECORDING_R2_BUCKET', 'LIVE_RECORDING_R2_REGION'];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
        $key = trim($key);
        if (in_array($key, $allowed, true)) {
            $resolved = getenv($key) ?: trim(trim($value), "\"'");
            $_ENV[$key] = $resolved;
            $_SERVER[$key] = $resolved;
        }
    }
}

if (PHP_SAPI !== 'cli') return;
require dirname(__DIR__) . '/vendor/autoload.php';
$db = (new MongoDB\Client('mongodb://127.0.0.1:27017'))->selectDatabase($database);
if (iterator_to_array($db->listCollectionNames())) throw new RuntimeException('Use a fresh database name.');

$password = password_hash('Live-fixture-only-27!', PASSWORD_DEFAULT);
foreach (['admin' => [1, 1], 'host' => [2, 2], 'assistant' => [3, 2], 'other' => [4, 2]] as $name => [$id, $role]) {
    $db->nhan_vien->insertOne(['ma_nv' => $id, 'ma_vai_tro' => $role, 'email' => $name . '@live.skinsyntax.test',
        'ho_ten' => ucfirst($name) . ' E2E', 'mat_khau' => $password, 'trang_thai' => 'active', 'is_test_account' => true]);
}
foreach (['customer1' => 11, 'customer2' => 12] as $name => $id) {
    $profile = ['email' => $name . '@live.skinsyntax.test', 'ho_ten' => ucfirst($name) . ' E2E', 'is_test_account' => true];
    $db->nguoidung->insertOne($profile + ['id' => $id, 'mat_khau' => $password]);
    $db->khach_hang->insertOne($profile + ['ma_kh' => $id]);
}
foreach ([901, 902] as $sku) {
    $db->san_pham->insertOne(['ma_san_pham' => $sku, 'ten_san_pham' => 'Sản phẩm thử nghiệm ' . $sku,
        'gia_ban' => 120000, 'so_luong_ton_kho' => 20, 'trang_thai' => 'active']);
}
// Keep names of rooms created by this test distinct from sequence IDs in the app.
$db->phien_live->insertOne(['ma_phong' => random_int(1000000000, 2000000000), 'trang_thai' => 'ended',
    'tieu_de' => 'Fixture room ID boundary']);
echo "Livestream fixtures ready\n";
