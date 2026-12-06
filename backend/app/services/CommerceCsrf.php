<?php
declare(strict_types=1);

final class CommerceCsrf
{
    public static function token(): string
    {
        if (empty($_SESSION['commerce_csrf'])) $_SESSION['commerce_csrf']=bin2hex(random_bytes(32));
        return (string)$_SESSION['commerce_csrf'];
    }

    public static function valid(mixed $token): bool
    {
        return is_string($token) && isset($_SESSION['commerce_csrf']) && hash_equals((string)$_SESSION['commerce_csrf'],$token);
    }
}
