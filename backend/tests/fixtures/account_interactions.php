<?php
// Local synthetic browser fixture. No connections, emails, OTPs or real orders.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {http_response_code(404); exit;}
$root = dirname(__DIR__, 3);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/assets/')) {
    $asset = realpath($root . '/frontend/public' . $path);
    if (!$asset || !str_starts_with($asset, realpath($root . '/frontend/public/assets') . DIRECTORY_SEPARATOR)) {http_response_code(404); exit;}
    header('Content-Type: ' . (str_ends_with($asset, '.js') ? 'application/javascript' : (str_ends_with($asset, '.css') ? 'text/css' : 'image/png')));
    readfile($asset); exit;
}
session_start();
define('BASE_URL', '');
require_once $root . '/frontend/views/helpers.php';
require_once $root . '/backend/tests/unit/support/AccountAccessFake.php';
require_once $root . '/backend/app/controllers/AuthController.php';
RateLimiter::setShared(new RateLimiter(null));
$db = new AccountAccessFakeDb();
$row = ['_id'=>'fixture-staff', 'ma_nv'=>7, 'email'=>'staff@example.test', 'ho_ten'=>'Nhân viên mẫu', 'so_dien_thoai'=>'0900000000',
    'ma_vai_tro'=>2, 'mat_khau'=>password_hash('fixture-password', PASSWORD_BCRYPT)];
$db->nhan_vien->rows = [$row];
if (($_GET['r'] ?? '') === 'xulydangnhap') (new AuthController($db))->xulydangnhap();
echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/assets/css/bootstrap.min.css"><link rel="stylesheet" href="/assets/css/style.css"><link rel="stylesheet" href="/assets/css/account-menu.css"><link rel="stylesheet" href="/assets/css/fontawesome.min.css"></head><body>';
switch ($_GET['r'] ?? '') {
    case 'staff_account':
        $_SESSION['user'] = ['id'=>'staff-7', 'ma_nv'=>7, 'email'=>$row['email'], 'role'=>'nhanvien', 'ho_ten'=>$row['ho_ten']];
        $_SESSION['staff_password_csrf'] = 'fixture-csrf'; $staffAccount = $row;
        require $root . '/frontend/views/staff_account.php'; break;
    case 'admin_users':
        $customers = array_fill(0, 20, ['ma_kh'=>1, 'ho_ten'=>'Khách hàng mẫu', 'email'=>'customer@example.test']);
        $staffMembers = [$row];
        require $root . '/frontend/views/admin/users.php'; break;
    case 'staff_dashboard': echo '<h1 id="destination">Trang làm việc</h1>'; break;
    default:
        unset($_SESSION['user']);
        require $root . '/frontend/views/auth/dangnhap.php';
        echo '<script src="/assets/js/auth-login.js?v=1" defer></script>';
}
echo '</body></html>';
