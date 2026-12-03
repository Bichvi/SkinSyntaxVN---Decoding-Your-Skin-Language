<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/controllers/AuthController.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$controller = new AuthController((object)[]);
$recordMethod = new ReflectionMethod(AuthController::class, 'recordSuccessfulLoginMethod');

foreach (['google', 'facebook', 'email'] as $method) {
    $_SESSION = [];
    $recordMethod->invoke($controller, $method);
    $check("ghi nhận phương thức {$method}", ($_SESSION['successful_login_method'] ?? null) === $method);
}

$_SESSION = ['successful_login_method' => 'email'];
$recordMethod->invoke($controller, 'password');
$check('không ghi nhận phương thức ngoài danh sách cho phép', $_SESSION['successful_login_method'] === 'email');

$source = (string)file_get_contents(__DIR__ . '/../../app/controllers/AuthController.php');
$clientSource = (string)file_get_contents(__DIR__ . '/../../../frontend/public/assets/js/last-used-login.js');
$check('chỉ bốn nhánh xác thực thành công phát tín hiệu', substr_count($source, 'recordSuccessfulLoginMethod(') === 5);
$check('đăng xuất không xóa lịch sử trình duyệt', !str_contains($clientSource, 'localStorage.removeItem'));

echo PHP_EOL . "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
