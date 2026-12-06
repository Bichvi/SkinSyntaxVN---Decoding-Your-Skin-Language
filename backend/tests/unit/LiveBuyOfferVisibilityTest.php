<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/models/SanPham.php';
require_once dirname(__DIR__, 2) . '/app/services/LiveKitConfig.php';
require_once dirname(__DIR__, 2) . '/app/controllers/LiveController.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$method = new ReflectionMethod(LiveController::class, 'viewerBuyOffer');
$method->setAccessible(true);
$offer = [
    'owner' => 'customer:KH1', 'room' => 'room-1', 'product_id' => '901', 'deal_id' => 'd1',
    'name' => 'Serum Live 901', 'price' => 99000.0, 'quantity' => 2,
];

$own = $method->invoke(null, $offer, 'customer:KH1');
$check('owner_sees_offer', is_array($own) && $own['product_id'] === '901' && $own['quantity'] === 2);
$check('owner_key_stripped', is_array($own) && !array_key_exists('owner', $own));
$check('other_viewer_gets_null', $method->invoke(null, $offer, 'customer:KH2') === null);
$check('empty_viewer_gets_null', $method->invoke(null, $offer, '') === null);
$check('null_offer_gets_null', $method->invoke(null, null, 'customer:KH1') === null);
$check('empty_offer_gets_null', $method->invoke(null, [], 'customer:KH1') === null);

echo PHP_EOL . "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail ? 1 : 0);
