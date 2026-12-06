<?php
require_once __DIR__ . '/../../app/services/ShippingPolicy.php';

$cases = [-1 => 0, 0 => 0, 1 => 30000, 699999 => 30000, 700000 => 0, 700001 => 0, 2224000 => 0];
foreach ($cases as $subtotal => $expected) {
    if (ShippingPolicy::fee($subtotal) !== $expected) {
        throw new RuntimeException('Wrong shipping for subtotal ' . $subtotal);
    }
}
echo "PASS shipping: empty, below, exactly at and above 700,000 VND\n";
