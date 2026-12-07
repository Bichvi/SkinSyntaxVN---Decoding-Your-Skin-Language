<?php
declare(strict_types=1);

// Mascot live API tests: fake store/campaign/product, no database or network.
ob_start();
session_start();
define('BASE_URL', 'http://localhost');
function is_logged_in(): bool { return !empty($_SESSION['user']); }
function current_user() { return $_SESSION['user'] ?? null; }
function current_role(): string {
    $u = $_SESSION['user'] ?? null;
    return $u ? (string)($u['role'] ?? 'khachhang') : 'guest';
}
require_once __DIR__ . '/../../app/controllers/LiveController.php';

class FakeMascotDeal
{
    public array $deals = [];
    public array $holdsOut = [];
    public int $holdCalls = 0;
    public function counts(array $deal, int $now): array { return (new MascotDeal(null))->counts($deal, $now); }
    public function forCampaign(string $campaignId): array { return $this->deals; }
    public function hold(string $campaignId, string $productId, string $owner, int $qty, int $now): array {
        $this->holdCalls++;
        return ['ok' => true, 'hold_id' => 'h' . $this->holdCalls, 'qty' => $qty, 'gia_live' => 100000, 'expires_at' => $now + 600];
    }
    public function activeHold(string $campaignId, string $productId, string $owner, int $now): ?array {
        return $this->holdsOut[$owner][$productId] ?? null;
    }
}

$NOW = 1000;
$campaign = ['id' => 'c1', 'status' => 'LIVE', 'started_at_ts' => 900, 'ends_at_ts' => 5000, 'duration_seconds' => 1000.0,
    'program' => [['kind' => 'product', 'product_id' => 'P1', 'start' => 0, 'end' => 200]]];
$deal = ['product_id' => 'P1', 'campaign_id' => 'c1', 'gia_live' => 100000, 'so_suat' => 10, 'gioi_han_moi_khach' => 2,
    'so_phut_mo' => 30, 'active' => true, 'sold' => 1, 'holds' => []];

function make(array $campaign, array $deals, bool $campaignOk = true): array {
    global $NOW;
    $store = new FakeMascotDeal();
    $store->deals = $deals;
    $c = new LiveController(null);
    $c->setMascotLiveDeps([
        'deal' => $store, 'now' => fn() => $NOW,
        'campaign' => fn($id) => $campaignOk ? $campaign : null,
        'product' => fn($id) => ['price' => 200000, 'stock' => 50],
    ]);
    return [$c, $store];
}
function call(LiveController $c, string $method): array {
    ob_start();
    http_response_code(200);
    $c->$method();
    $out = ob_get_clean();
    return [http_response_code(), json_decode($out, true)];
}
function post(array $p): void {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SESSION['live_csrf'] = 'tok';
    $_POST = $p + ['csrf' => 'tok', 'campaign_id' => 'c1', 'product_id' => 'P1', 'qty' => '2', 'mode' => 'cart'];
}

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail): void {
    fwrite(STDOUT, ($ok ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL);
    if (!$ok) $fail++;
};

// guest -> 401
unset($_SESSION['user']);
[$c, $s] = make($campaign, ['P1' => $deal]);
post([]);
[$code, $body] = call($c, 'apiMascotLiveHold');
$check('guest gets 401 unauthorized', $code === 401 && ($body['code'] ?? '') === 'unauthorized' && $s->holdCalls === 0);

// nhanvien -> 403
$_SESSION['user'] = ['role' => 'nhanvien', 'ma_nv' => 'nv1'];
[$c, $s] = make($campaign, ['P1' => $deal]);
post([]);
[$code, $body] = call($c, 'apiMascotLiveHold');
$check('nhanvien gets 403 forbidden', $code === 403 && ($body['code'] ?? '') === 'forbidden' && $s->holdCalls === 0);

// deal not open -> 409 closed (window closed: so_phut_mo 1 => closes at 960 < now)
$_SESSION['user'] = ['role' => 'khachhang', 'ma_kh' => 7];
[$c, $s] = make($campaign, ['P1' => ['so_phut_mo' => 1] + $deal]);
post([]);
[$code, $body] = call($c, 'apiMascotLiveHold');
$check('closed deal gets 409 closed without calling hold', $code === 409 && ($body['code'] ?? '') === 'closed' && $s->holdCalls === 0);

// success writes session keys
$_SESSION['gio_hang'] = [];
unset($_SESSION['live_cart_offers']);
[$c, $s] = make($campaign, ['P1' => $deal]);
post(['qty' => '2']);
[$code, $body] = call($c, 'apiMascotLiveHold');
$check('success returns ok with hold_id and expires_in 600', $code === 200 && !empty($body['ok']) && $body['hold_id'] === 'h1' && $body['expires_in'] === 600 && $body['checkout_url'] === null);
$check('success sets gio_hang and live_cart_offers', ($_SESSION['gio_hang']['P1'] ?? null) === 2
    && ($_SESSION['live_cart_offers']['P1'] ?? null) === ['kind' => 'mascot', 'campaign' => 'c1', 'hold_id' => 'h1', 'quantity' => 2]);
$check('owner id passed is ma_kh and cart_count reported', ($body['cart_count'] ?? 0) === 2);

// mode=cart replaces old qty
$_SESSION['gio_hang'] = ['P1' => 5, 'P2' => 1];
[$c, $s] = make($campaign, ['P1' => $deal]);
post(['qty' => '1']);
[$code, $body] = call($c, 'apiMascotLiveHold');
$check('mode=cart replaces previous quantity and keeps other lines', ($_SESSION['gio_hang']['P1'] ?? 0) === 1 && ($_SESSION['gio_hang']['P2'] ?? 0) === 1 && ($body['cart_count'] ?? 0) === 2);

// buy_now prepares checkout
[$c, $s] = make($campaign, ['P1' => $deal]);
post(['qty' => '2', 'mode' => 'buy_now']);
[$code, $body] = call($c, 'apiMascotLiveHold');
$check('buy_now sets checkout_items and url', ($_SESSION['checkout_items'] ?? null) === ['P1' => 2] && str_contains((string)($body['checkout_url'] ?? ''), 'r=thanhtoan'));

// state JSON includes my_holds
$_GET = ['campaign_id' => 'c1'];
[$c, $s] = make($campaign, ['P1' => $deal]);
$s->holdsOut['7']['P1'] = ['qty' => 2, 'expires_at' => $NOW + 300];
[$code, $body] = call($c, 'apiMascotLiveState');
$d = $body['deals'][0] ?? [];
$check('state lists deal fields', $code === 200 && ($d['product_id'] ?? '') === 'P1' && ($d['gia_goc'] ?? 0) === 200000
    && ($d['sold'] ?? -1) === 1 && ($d['remaining'] ?? -1) === 9 && ($d['open'] ?? null) === true && ($d['closes_in'] ?? 0) > 0);
$check('state includes my_holds and current_product', ($body['my_holds'] ?? null) === [['product_id' => 'P1', 'qty' => 2, 'expires_in' => 300]] && ($body['current_product'] ?? null) === 'P1');

exit($fail ? 1 : 0);
