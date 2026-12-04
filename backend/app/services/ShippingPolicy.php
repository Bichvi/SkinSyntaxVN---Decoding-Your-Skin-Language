<?php
declare(strict_types=1);

final class ShippingPolicy
{
    public const FREE_SHIPPING_THRESHOLD = 700000;
    public const STANDARD_FEE = 30000;

    /** Threshold uses the selected products' subtotal, before vouchers and points. */
    public static function fee(int $subtotal): int
    {
        return $subtotal <= 0 || $subtotal >= self::FREE_SHIPPING_THRESHOLD ? 0 : self::STANDARD_FEE;
    }
}
