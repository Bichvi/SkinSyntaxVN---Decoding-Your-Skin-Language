<?php
declare(strict_types=1);

final class CustomerNotificationCsrf
{
    private static function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && !headers_sent()) {
            session_start();
        }
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
    }

    public static function token(): string
    {
        self::ensureSession();
        $token = $_SESSION['customer_notification_csrf'] ?? '';
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['customer_notification_csrf'] = $token;
        }
        return $token;
    }

    public static function valid(?string $given): bool
    {
        if ($given === null || $given === '') {
            return false;
        }
        self::ensureSession();
        $expected = $_SESSION['customer_notification_csrf'] ?? '';
        return is_string($expected) && $expected !== '' && hash_equals($expected, $given);
    }
}
