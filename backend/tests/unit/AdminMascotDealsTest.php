<?php
declare(strict_types=1);

// Admin "Deal livestream" endpoints (liveDeals / saveLiveDeal): fake store, campaign, products and jobs.
// No database or network. Guard scenarios run in child processes because the real guard exits.

if (($argv[1] ?? '') === '--child') {
    $scenario = (string)($argv[2] ?? 'guest');
    $fixtureRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'skinsyntax_mascot_deals_guard_' . getmypid();
    foreach (['admin/layouts'] as $dir) {
        @mkdir($fixtureRoot . DIRECTORY_SEPARATOR . $dir, 0777, true);
    }
    file_put_contents($fixtureRoot . '/admin/layouts/header.php', '');
    file_put_contents($fixtureRoot . '/admin/layouts/footer.php', '');
    file_put_contents($fixtureRoot . '/admin/403.php', '<?php echo "DENIED_VIEW";');
    define('BASE_URL', 'http://localhost');
    define('VIEW_DIR', $fixtureRoot);
    require_once __DIR__ . '/../../app/controllers/AdminAiIdolController.php';

    session_start();
    $_SERVER['REQUEST_METHOD'] = $scenario === 'get_customer' ? 'GET' : 'POST';
    $_SESSION['admin_ai_idol_csrf'] = 'valid-token';
    $_SESSION['user'] = match ($scenario) {
        'guest' => null,
        'customer', 'get_customer' => ['role' => 'khach_hang', 'ma_kh' => 3],
        default => ['role' => 'admin', 'ma_nv' => 'ad1'],
    };
    if ($_SESSION['user'] === null) unset($_SESSION['user']);

    $store = new class {
        public function forCampaign(string $id): array { return []; }
        public function counts(array $d, int $n): array { return ['sold' => 0, 'held' => 0, 'remaining' => 0]; }
        public function validateConfig(array $i, int $g, int $s, int $h, ?int $st = null): array {
            return ['ok' => true, 'errors' => [], 'warnings' => [], 'value' => $i];
        }
        public function saveConfig(string $c, string $p, array $v, string $a): bool { echo 'SAVED'; return true; }
    };
    $controller = new AdminAiIdolController(null);
    $controller->setLiveDealDeps([
        'deal' => $store, 'now' => fn() => 1000,
        'campaign' => fn($id) => ['id' => $id, 'name' => 'C', 'status' => 'LIVE', 'product_ids' => ['P1'], 'program' => []],
        'products' => fn($ids) => ['P1' => ['ten' => 'A', 'gia_ban' => 200000, 'ton_kho' => 10]],
        'spoken' => fn($id, $ids) => [],
        'input' => fn() => ['csrf' => $scenario === 'bad_csrf' ? 'wrong' : 'valid-token', 'campaign_id' => 'aaaaaaaaaaaaaaaaaaaaaaaa',
            'product_id' => 'P1', 'gia_live' => 100000, 'so_suat' => 5, 'so_phut_mo' => 30],
    ]);
    $_GET['campaign_id'] = 'aaaaaaaaaaaaaaaaaaaaaaaa';
    if ($scenario === 'get_customer') {
        $controller->liveDeals();
    } else {
        $controller->saveLiveDeal();
    }
    exit(0);
}

ob_start();
define('BASE_URL', 'http://localhost');
session_start();
require_once __DIR__ . '/../../app/controllers/AdminAiIdolController.php';
require_once __DIR__ . '/../../app/models/MascotDeal.php';

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail): void {
    fwrite(STDOUT, ($ok ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL);
    if (!$ok) $fail++;
};

$CID = 'aaaaaaaaaaaaaaaaaaaaaaaa';

/** Fake Mongo db: records updateOne calls on ai_live_deals. */
class FakeDealDb
{
    public array $updates = [];
    public function __get($name)
    {
        $self = $this;
        return new class($self) {
            public function __construct(private FakeDealDb $db) {}
            public function updateOne($filter, $update, $options = [])
            {
                $this->db->updates[] = [$filter, $update, $options];
                return new class { public function getMatchedCount() { return 1; } public function getUpsertedCount() { return 0; } };
            }
        };
    }
}

class FakeDealStore extends MascotDeal
{
    public array $deals = [];
    public array $saved = [];
    public function __construct() { parent::__construct(null); }
    public function forCampaign(string $campaignId): array { return $this->deals; }
    public function saveConfig(string $campaignId, string $productId, array $value, string $adminId): bool
    {
        $this->saved[] = [$campaignId, $productId, $value, $adminId];
        return true;
    }
}

$campaign = ['id' => $CID, 'name' => 'Live thu', 'status' => 'LIVE', 'product_ids' => ['P1', 'P2'],
    'program' => [['kind' => 'product', 'product_id' => 'P1', 'start' => 0, 'end' => 60]]];
$products = ['P1' => ['ten' => 'Serum A', 'gia_ban' => 200000, 'ton_kho' => 20], 'P2' => ['ten' => 'Kem B', 'gia_ban' => 300000, 'ton_kho' => null]];
$spoken = ['P1' => ['regular' => 200000, 'flash' => 150000]];
$NOW = 1000;
$deal1 = ['campaign_id' => $CID, 'product_id' => 'P1', 'gia_live' => 120000, 'so_suat' => 10, 'gioi_han_moi_khach' => 2,
    'so_phut_mo' => 30, 'active' => true, 'sold' => 2,
    'holds' => [['hold_id' => 'h1', 'owner' => '7', 'qty' => 3, 'expires_at' => 1500, 'order_id' => null],
                ['hold_id' => 'h2', 'owner' => '8', 'qty' => 1, 'expires_at' => 500, 'order_id' => null]]];

function makeCtl(FakeDealStore $store, array $campaign, array $products, array $spoken, ?array $input = null, bool $campaignOk = true): AdminAiIdolController
{
    global $NOW;
    $c = new AdminAiIdolController(null);
    $c->setLiveDealDeps([
        'deal' => $store, 'now' => fn() => $NOW,
        'campaign' => fn($id) => $campaignOk ? $campaign : null,
        'products' => fn($ids) => $products,
        'spoken' => fn($id, $ids) => $spoken,
        'input' => fn() => $input,
    ]);
    return $c;
}
function callIt(AdminAiIdolController $c, string $method): array
{
    ob_start();
    http_response_code(200);
    $c->$method();
    $out = ob_get_clean();
    return [http_response_code(), json_decode($out, true)];
}
function asAdmin(): void
{
    $_SESSION['user'] = ['role' => 'admin', 'ma_nv' => 'ad1'];
    $_SESSION['admin_ai_idol_csrf'] = 'tok';
    $_SERVER['REQUEST_METHOD'] = 'POST';
}

// ---- GET liveDeals
asAdmin();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['campaign_id' => $CID];
$store = new FakeDealStore();
$store->deals = ['P1' => $deal1];
[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken), 'liveDeals');
$check('GET ok 200', $code === 200 && ($body['ok'] ?? false) === true);
$check('GET campaign block', ($body['campaign'] ?? null) === ['id' => $CID, 'name' => 'Live thu', 'status' => 'LIVE', 'has_program' => true]);
$p1 = $body['products'][0] ?? [];
$p2 = $body['products'][1] ?? [];
$check('GET one row per product in campaign order', count($body['products'] ?? []) === 2 && ($p1['product_id'] ?? '') === 'P1' && ($p2['product_id'] ?? '') === 'P2');
$check('GET row fields', ($p1['ten'] ?? '') === 'Serum A' && $p1['gia_ban'] === 200000 && $p1['ton_kho'] === 20);
$check('GET spoken prices read-only', $p1['spoken_prices'] === ['regular' => 200000, 'flash' => 150000]);
$check('GET product without spoken data has empty object', $p2['spoken_prices'] === [] || $p2['spoken_prices'] === new stdClass() || (array)$p2['spoken_prices'] === []);
$check('GET deal config shape', ($p1['deal'] ?? null) === ['gia_live' => 120000, 'so_suat' => 10, 'gioi_han_moi_khach' => 2, 'so_phut_mo' => 30, 'active' => true]);
$check('GET sold and held from counts (expired hold ignored)', $p1['sold'] === 2 && $p1['held'] === 3);
$check('GET product without deal has null deal and zero counts', $p2['deal'] === null && $p2['sold'] === 0 && $p2['held'] === 0);

$noProgram = ['program' => []] + $campaign;
[$code, $body] = callIt(makeCtl($store, $noProgram, $products, $spoken), 'liveDeals');
$check('GET has_program false when program empty', ($body['campaign']['has_program'] ?? null) === false);
$badProgram = ['program' => 'oops'] + $campaign;
[$code, $body] = callIt(makeCtl($store, $badProgram, $products, $spoken), 'liveDeals');
$check('GET has_program false when program malformed', ($body['campaign']['has_program'] ?? null) === false);

[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken, null, false), 'liveDeals');
$check('GET unknown campaign 404', $code === 404 && ($body['ok'] ?? true) === false);
$_GET = ['campaign_id' => 'not-an-id'];
[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken), 'liveDeals');
$check('GET bad campaign id 400', $code === 400 && ($body['ok'] ?? true) === false);
$_GET = ['campaign_id' => $CID];

// spoken price extraction (bad data -> {})
$extract = new ReflectionMethod(AdminAiIdolController::class, 'spokenPricesFromSnapshot');
$extract->setAccessible(true);
$ctl = new AdminAiIdolController(null);
$check('spoken: regular and flash', $extract->invoke($ctl, ['pricing' => ['regular_price' => 100000, 'flash' => ['flash_price' => 90000]]]) === ['regular' => 100000, 'flash' => 90000]);
$check('spoken: regular only', $extract->invoke($ctl, ['pricing' => ['regular_price' => '100000']]) === ['regular' => 100000]);
$check('spoken: flash null ignored', $extract->invoke($ctl, ['pricing' => ['regular_price' => 5, 'flash' => null]]) === ['regular' => 5]);
$check('spoken: garbage gives empty', $extract->invoke($ctl, ['pricing' => 'x']) === [] && $extract->invoke($ctl, null) === []
    && $extract->invoke($ctl, ['pricing' => ['regular_price' => -4, 'flash' => ['flash_price' => 'abc']]]) === []);

// ---- POST saveLiveDeal
$valid = ['csrf' => 'tok', 'campaign_id' => $CID, 'product_id' => 'P1', 'gia_live' => 150000, 'so_suat' => 10,
    'gioi_han_moi_khach' => 2, 'so_phut_mo' => 30, 'active' => true];

asAdmin();
$store = new FakeDealStore();
$store->deals = ['P1' => $deal1];
[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken, $valid), 'saveLiveDeal');
$check('POST valid saves with admin id', $code === 200 && ($body['ok'] ?? false) === true && count($store->saved) === 1
    && $store->saved[0][0] === $CID && $store->saved[0][1] === 'P1' && $store->saved[0][3] === 'ad1'
    && $store->saved[0][2]['gia_live'] === 150000);

asAdmin();
$store = new FakeDealStore();
[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken, ['gia_live' => 200000] + $valid), 'saveLiveDeal');
$check('POST gia_live equal to gia_ban -> 422 Vietnamese error, not saved', $code === 422 && ($body['ok'] ?? true) === false
    && $store->saved === [] && is_array($body['errors'] ?? null) && ($body['errors'][0] ?? '') === 'Giá live phải thấp hơn giá bán hiện tại.');

asAdmin();
$store = new FakeDealStore();
$store->deals = ['P1' => $deal1];
[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken, ['so_suat' => 4] + $valid), 'saveLiveDeal');
$check('POST so_suat below sold+held rejected', $code === 422 && $store->saved === [] && str_contains(implode(' ', $body['errors'] ?? []), '5'));

asAdmin();
$store = new FakeDealStore();
[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken, ['so_suat' => 50] + $valid), 'saveLiveDeal');
$check('POST so_suat above stock saves with warning', $code === 200 && count($store->saved) === 1 && count($body['warnings'] ?? []) === 1);

asAdmin();
$store = new FakeDealStore();
[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken, ['product_id' => 'ZZ'] + $valid), 'saveLiveDeal');
$check('POST product not in campaign rejected', $code === 422 && $store->saved === []);

asAdmin();
$store = new FakeDealStore();
[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken, $valid, false), 'saveLiveDeal');
$check('POST unknown campaign 404', $code === 404 && $store->saved === []);

asAdmin();
$store = new FakeDealStore();
[$code, $body] = callIt(makeCtl($store, $campaign, $products, $spoken, null), 'saveLiveDeal');
$check('POST invalid body 400', $code === 400 && $store->saved === []);

// turning active off keeps holds and sold: real MascotDeal::saveConfig on a fake db
asAdmin();
$db = new FakeDealDb();
$real = new MascotDeal($db);
$ctl = new AdminAiIdolController(null);
$ctl->setLiveDealDeps([
    'deal' => new class($real, $deal1) {
        public function __construct(private MascotDeal $real, private array $deal) {}
        public function forCampaign(string $id): array { return ['P1' => $this->deal]; }
        public function counts(array $d, int $n): array { return $this->real->counts($d, $n); }
        public function validateConfig(array $i, int $g, int $s, int $h, ?int $st = null): array { return $this->real->validateConfig($i, $g, $s, $h, $st); }
        public function saveConfig(string $c, string $p, array $v, string $a): bool { return $this->real->saveConfig($c, $p, $v, $a); }
    },
    'now' => fn() => $NOW,
    'campaign' => fn($id) => $campaign,
    'products' => fn($ids) => $products,
    'spoken' => fn($id, $ids) => [],
    'input' => fn() => ['active' => false] + $valid,
]);
[$code, $body] = callIt($ctl, 'saveLiveDeal');
$set = $db->updates[0][1]['$set'] ?? [];
$check('POST active=false saves active false', $code === 200 && ($set['active'] ?? null) === false);
$touched = array_merge(array_keys($set), array_keys($db->updates[0][1]['$setOnInsert'] ?? []));
$check('POST active=false does not write holds/sold in $set', !in_array('holds', array_keys($set), true) && !in_array('sold', array_keys($set), true) && !in_array('sold_by', array_keys($set), true));
$check('POST only one update, no release call', count($db->updates) === 1 && $touched !== []);

// ---- guards (child processes)
function runChild(string $scenario): string
{
    $cmd = [PHP_BINARY, __FILE__, '--child', $scenario];
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($proc);
    return (string)$out;
}
$out = runChild('guest');
$check('guest POST blocked, nothing saved', !str_contains($out, 'SAVED'));
$out = runChild('customer');
$check('customer POST denied like other AI Idol routes', str_contains($out, 'DENIED_VIEW') && !str_contains($out, 'SAVED'));
$out = runChild('get_customer');
$check('customer GET denied', str_contains($out, 'DENIED_VIEW') && !str_contains($out, '"ok"'));
$out = runChild('bad_csrf');
$check('bad CSRF rejected, nothing saved', str_contains($out, 'CSRF') && !str_contains($out, 'SAVED'));
$out = runChild('admin');
$check('admin with valid CSRF saves', str_contains($out, 'SAVED'));

ob_end_flush();
exit($fail > 0 ? 1 : 0);
