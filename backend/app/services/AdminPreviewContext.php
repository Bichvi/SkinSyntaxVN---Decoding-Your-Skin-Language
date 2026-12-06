<?php
declare(strict_types=1);

/** An opaque partition for explicitly read-only browser snapshots, never an auth credential. */
final class AdminPreviewContext
{
    public static function context(): string
    {
        $user = $_SESSION['user'] ?? null;
        $role = function_exists('current_role') ? current_role() : (string)($user['role'] ?? '');
        if (!is_array($user) || session_id() === '' || !in_array($role, ['admin','nhanvien'], true)) return '';
        return hash('sha256', "admin-preview-v1\0" . session_id() . "\0" . json_encode([
            $user['id'] ?? $user['ma_nv'] ?? $user['ma_kh'] ?? $user['email'] ?? '',
            $role, $user['auth_version'] ?? 0,
        ]));
    }

    /** Called after AccountAccess. Auth changes revoke the previous browser partition. */
    public static function prepare(): void
    {
        if (headers_sent()) return;
        $route = (string)($_GET['r'] ?? '');
        $authChange = in_array($route, ['dangxuat','logout','xulydangnhap','dangnhap','auth_callback'], true)
            || isset($_GET['auth']);
        if ($route === 'xulydangnhap' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') $authChange = false;
        $context = $authChange ? '' : self::context();
        if (($_COOKIE['ss_admin_context'] ?? '') !== $context) {
            setcookie('ss_admin_context', $context, [
                'expires' => $context === '' ? time()-3600 : 0,
                'path' => '/',
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => false, 'samesite' => 'Lax',
            ]);
        }
    }
}
