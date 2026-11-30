<?php
declare(strict_types=1);

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$controller = (string)file_get_contents(__DIR__ . '/../../app/controllers/AuthController.php');
$model = (string)file_get_contents(__DIR__ . '/../../app/models/NguoiDung.php');
$header = (string)file_get_contents(__DIR__ . '/../../../frontend/views/layouts/header.php');

foreach ([
    'SkinSyntax - Đặt lại mật khẩu',
    'Bạn vừa yêu cầu đặt lại mật khẩu cho tài khoản SkinSyntax.',
    'Liên kết có hiệu lực trong 30 phút.',
    'SkinSyntax - Mã OTP đăng ký',
    'Xác thực đăng ký tài khoản',
    'Mã có hiệu lực trong 10 phút.',
] as $copy) {
    $check('auth copy có dấu: ' . $copy, str_contains($controller, $copy));
}

foreach ([
    'Dat lai mat khau',
    'Ban vua yeu cau dat lai mat khau',
    'Ma OTP dang ky',
    'Xac thuc dang ky tai khoan',
] as $legacyCopy) {
    $check('đã bỏ nội dung không dấu: ' . $legacyCopy, !str_contains($controller, $legacyCopy));
}

$check('model trả thông báo đặt lại mật khẩu có dấu',
    str_contains($model, 'Đặt lại mật khẩu thành công.')
    && str_contains($model, 'Không thể cập nhật mật khẩu.'));
$check('đăng nhập tạo thông báo thành công có dấu',
    substr_count($controller, "set_flash('success', 'Đăng nhập thành công.');") >= 2);
$check('thông báo thành công hiển thị rõ và có thể đóng',
    str_contains($header, 'role="status" aria-live="polite"')
    && str_contains($header, 'aria-label="Đóng thông báo"'));

echo PHP_EOL . "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
