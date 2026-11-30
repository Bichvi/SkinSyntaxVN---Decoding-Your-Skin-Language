<?php
declare(strict_types=1);

final class ProductReviewCsrf
{
    public static function token(): string
    {
        return $_SESSION['product_review_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function valid(mixed $candidate): bool
    {
        $expected = $_SESSION['product_review_csrf'] ?? '';
        return is_string($candidate) && $expected !== '' && hash_equals($expected, $candidate);
    }
}
