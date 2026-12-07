<?php
// Giá live mascot ở giỏ/thanh toán/tạo đơn. Chỉ dùng kho suất giả trong bộ nhớ, không DB, không mạng.
require_once __DIR__ . '/../../app/services/LiveOffer.php';
require_once __DIR__ . '/../../app/models/HoaDon.php';

const MSG_PRICE_CHANGED = 'Giá sản phẩm trong phiên live vừa thay đổi. Vui lòng kiểm tra lại giỏ hàng.';
const MSG_QTY_LOCK = 'Giá live chỉ áp dụng cho số suất bạn đang giữ.';

/** Kho suất giả theo đúng hợp đồng của MascotDeal (hold của owner, còn hạn, chưa gắn đơn). */
final class FakeMascotStore
{
    public array $holds = [];
    public int $sold = 0;
    public array $calls = [];
    public function addHold(string $id, string $owner, string $pid, int $qty, int $price, int $expires): void
    {
        $this->holds[$id] = ['hold_id' => $id, 'owner' => $owner, 'product_id' => $pid, 'qty' => $qty,
            'gia_live' => $price, 'expires_at' => $expires, 'order_id' => null, 'released' => false];
    }
    public function activeHoldForOwner(string $owner, string $productId, int $now): ?array
    {
        foreach ($this->holds as $h) {
            if ($h['owner'] === $owner && $h['product_id'] === $productId && $h['order_id'] === null
                && !$h['released'] && $h['expires_at'] > $now) return $h;
        }
        return null;
    }
    public function changeHoldQty(string $holdId, string $owner, int $qty, int $now): bool
    {
        $this->calls[] = ['change', $holdId, $qty];
        $h = $this->holds[$holdId] ?? null;
        if (!$h || $h['owner'] !== $owner || $h['order_id'] !== null || $h['expires_at'] <= $now || $qty > $h['qty']) return false;
        if ($qty === 0) $this->holds[$holdId]['released'] = true; else $this->holds[$holdId]['qty'] = $qty;
        return true;
    }
    public function commitHold(string $holdId, string $owner, int $qty, int $orderId, ?int $payBy, int $now): bool
    {
        $this->calls[] = ['commit', $holdId, $qty, $orderId, $payBy];
        $h = $this->holds[$holdId] ?? null;
        if (!$h || $h['owner'] !== $owner || $h['order_id'] !== null || $h['released'] || $h['expires_at'] <= $now || $qty > $h['qty']) return false;
        $this->holds[$holdId]['order_id'] = $orderId;
        $this->holds[$holdId]['pay_by'] = $payBy;
        $this->sold += $qty;
        return true;
    }
}

$now = 1_800_000_000;
$regular = ['effective_price' => 200000];
$store = new FakeMascotStore();
$store->addHold('h1', '7', 'serum', 2, 150000, $now + 300);
$store->addHold('hx', '8', 'cream', 1, 90000, $now + 300);
$store->addHold('hold-expired', '7', 'toner', 1, 50000, $now - 1);

$cases = [];
$live = LiveOffer::mascotPricing(null, 'serum', 2, $regular, '7', $now, $store);
$cases['own hold gives live price'] = $live['effective_price'] === 150000 && !empty($live['is_mascot_live']) && $live['mascot_hold_id'] === 'h1';
$cases['qty below hold keeps live price'] = LiveOffer::mascotPricing(null, 'serum', 1, $regular, '7', $now, $store)['effective_price'] === 150000;
$cases['qty above hold gets regular price'] = LiveOffer::mascotPricing(null, 'serum', 3, $regular, '7', $now, $store) === $regular;
$cases['other customer hold gives no live price'] = LiveOffer::mascotPricing(null, 'cream', 1, $regular, '7', $now, $store) === $regular;
$cases['anonymous owner gives no live price'] = LiveOffer::mascotPricing(null, 'serum', 1, $regular, '', $now, $store) === $regular;
$cases['expired hold gives regular price'] = LiveOffer::mascotPricing(null, 'toner', 1, $regular, '7', $now, $store) === $regular;
$cases['hold already turned into order gives no price'] = (function () use ($regular, $now) {
    $s = new FakeMascotStore();
    $s->addHold('h', '7', 'serum', 1, 150000, $now + 60);
    $s->holds['h']['order_id'] = 99;
    return LiveOffer::mascotPricing(null, 'serum', 1, $regular, '7', $now, $s) === $regular;
})();
$cases['lower flash price is kept'] = LiveOffer::mascotPricing(null, 'serum', 1, ['effective_price' => 120000], '7', $now, $store) === ['effective_price' => 120000];

// Giá lấy từ hold: sửa giá "trong deal" sau đó không ảnh hưởng vì store chỉ biết hold.
$store->holds['h1']['gia_live'] = 150000;
$cases['price comes from hold snapshot'] = LiveOffer::cartPricing(null, 'serum', 2, $regular, '7', $now, $store)['effective_price'] === 150000;

// Phiên mất live_cart_offers (AccountCartBridge) vẫn ra giá live.
$_SESSION['live_cart_offers'] = [];
$cases['wiped live_cart_offers still gives live price'] = LiveOffer::cartPricing(null, 'serum', 2, $regular, '7', $now, $store)['effective_price'] === 150000;
// Dấu phiên kind=mascot không tự cho giá (không có hold thì giá thường, không lỗi).
$_SESSION['live_cart_offers']['serum'] = ['kind' => 'mascot', 'campaign' => 'c', 'hold_id' => 'zzz', 'quantity' => 2];
$cases['mascot session marker alone gives no price'] = LiveOffer::cartPricing(null, 'serum', 2, $regular, '99', $now, $store) === $regular;
$cases['mascot session marker without owner gives no price'] = LiveOffer::cartPricing(null, 'serum', 2, $regular) === $regular;
unset($_SESSION['live_cart_offers']);

// Khóa số lượng dòng giỏ.
$s2 = new FakeMascotStore();
$s2->addHold('h', '7', 'serum', 2, 150000, $now + 300);
$up = LiveOffer::mascotCartChange(null, '7', 'serum', 3, $now, $s2);
$cases['increase above hold is refused with exact message'] = $up['allowed'] === false && $up['message'] === MSG_QTY_LOCK && $s2->calls === [];
$same = LiveOffer::mascotCartChange(null, '7', 'serum', 2, $now, $s2);
$cases['same qty allowed without store write'] = $same['allowed'] === true && $s2->calls === [];
$down = LiveOffer::mascotCartChange(null, '7', 'serum', 1, $now, $s2);
$cases['decrease calls changeHoldQty'] = $down['allowed'] === true && $s2->calls === [['change', 'h', 1]] && $s2->holds['h']['qty'] === 1;
$s2->calls = [];
$rm = LiveOffer::mascotCartChange(null, '7', 'serum', 0, $now, $s2);
$cases['removing the line releases the hold'] = $rm['allowed'] === true && $s2->calls === [['change', 'h', 0]] && $s2->holds['h']['released'] === true;
$s3 = new FakeMascotStore();
$none = LiveOffer::mascotCartChange(null, '7', 'serum', 5, $now, $s3);
$cases['line without hold is unrestricted'] = $none['allowed'] === true && $s3->calls === [];

// Thanh toán: VNPay bị ẩn/chặn khi có dòng mascot.
$cases['checkout with live line is flagged'] = LiveOffer::hasMascotLine(null, '7', ['serum' => 2], $now, $store) === true;
$cases['checkout over hold qty is not flagged'] = LiveOffer::hasMascotLine(null, '7', ['serum' => 5], $now, $store) === false;
$cases['regular checkout is not flagged'] = LiveOffer::hasMascotLine(null, '7', ['toner' => 1, 'cream' => 1], $now, $store) === false;

// Tạo đơn: commitHold từng dòng.
$hoaDon = (new ReflectionClass(HoaDon::class))->newInstanceWithoutConstructor();
$commit = new ReflectionMethod(HoaDon::class, 'commitMascotLines');
$commit->setAccessible(true);
$run = function (string $method, FakeMascotStore $st, array $lines) use ($hoaDon, $commit, $now) {
    try {
        $commit->invoke($hoaDon, $lines, '7', 501, $method, $now, $st);
        return '';
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
};
$s4 = new FakeMascotStore();
$s4->addHold('a', '7', 'serum', 2, 150000, $now + 60);
$err = $run('bank_transfer_qr', $s4, [['hold_id' => 'a', 'qty' => 2]]);
$cases['SePay order commits with pay_by now+900'] = $err === '' && $s4->calls[0] === ['commit', 'a', 2, 501, $now + 900] && $s4->sold === 2;
$s5 = new FakeMascotStore();
$s5->addHold('a', '7', 'serum', 2, 150000, $now + 60);
$err = $run('cod', $s5, [['hold_id' => 'a', 'qty' => 2]]);
$cases['COD order commits with null pay_by'] = $err === '' && $s5->calls[0] === ['commit', 'a', 2, 501, null];
$s6 = new FakeMascotStore();
$s6->addHold('a', '7', 'serum', 2, 150000, $now - 1);
$err = $run('cod', $s6, [['hold_id' => 'a', 'qty' => 2]]);
$cases['expired hold at order time is rejected with exact message'] = $err === MSG_PRICE_CHANGED;
$cases['expired hold does not add to sold'] = $s6->sold === 0;
$s7 = new FakeMascotStore();
$s7->addHold('a', '7', 'serum', 2, 150000, $now + 60);
$err = $run('cod', $s7, [['hold_id' => 'a', 'qty' => 3]]);
$cases['qty above hold at order time is rejected'] = $err === MSG_PRICE_CHANGED && $s7->sold === 0;
$cases['empty mascot lines never touch the store'] = $run('cod', $s7, []) === '' && count($s7->calls) === 1;

// Đường cũ không đổi: không hold, không cờ mascot.
$sEmpty = new FakeMascotStore();
foreach ([['serum', 2], ['toner', 1]] as [$pid, $qty]) {
    $cases["no hold keeps old pricing for $pid"] =
        LiveOffer::cartPricing(null, $pid, $qty, $regular, '7', $now, $sEmpty) === LiveOffer::cartPricing(null, $pid, $qty, $regular);
}
$cases['cartPricing without owner keeps exact old result'] = LiveOffer::cartPricing(null, 'face-wash', 1, ['effective_price' => 140000]) === ['effective_price' => 140000];

// ChatAgentController không đặt cờ mascot; HoaDon chỉ áp mascot khi cờ có.
$chat = file_get_contents(__DIR__ . '/../../app/controllers/ChatAgentController.php');
$hoa = file_get_contents(__DIR__ . '/../../app/models/HoaDon.php');
$cases['ChatAgent payload never sets apply_mascot_live'] = !str_contains($chat, 'apply_mascot_live');
$cases['HoaDon applies mascot only behind payload flag'] = str_contains($hoa, "!empty(\$payload['apply_mascot_live'])")
    && str_contains($hoa, "\$mascotOwner = !empty(\$payload['apply_mascot_live'])");

foreach ($cases as $name => $valid) {
    echo ($valid ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
}
exit(in_array(false, $cases, true) ? 1 : 0);
