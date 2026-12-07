<?php
declare(strict_types=1);

/**
 * Tích hợp MascotDeal trên MongoDB cục bộ (không chạm Atlas).
 *
 * Chạy:
 *   MONGO_URI=mongodb://127.0.0.1:27017 MONGO_DB_NAME=skinsyntax_live_test_<hậu tố> \
 *     php backend/tests/integration/mascot_deal_concurrency_test.php
 *
 * Từ chối chạy nếu host không phải 127.0.0.1/localhost hoặc tên database không bắt đầu
 * bằng skinsyntax_live_test_. Database bị xóa khi kết thúc.
 */
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/models/MascotDeal.php';

$uri = (string) getenv('MONGO_URI');
$dbName = (string) getenv('MONGO_DB_NAME');
$host = (string) (parse_url($uri, PHP_URL_HOST) ?? '');
if (!in_array($host, ['127.0.0.1', 'localhost'], true) || strpos($uri, 'mongodb+srv') === 0
    || strncmp($dbName, 'skinsyntax_live_test_', 21) !== 0 || strlen($dbName) <= 21) {
    fwrite(STDERR, "Refusing to run: need MONGO_URI on 127.0.0.1/localhost and MONGO_DB_NAME=skinsyntax_live_test_*\n");
    exit(2);
}

$client = new MongoDB\Client($uri, ['serverSelectionTimeoutMS' => 2000, 'connectTimeoutMS' => 2000]);
$db = $client->selectDatabase($dbName);

// ---- chế độ tiến trình con: chờ cờ rồi giữ suất ----
if (($argv[1] ?? '') === '--child') {
    $owner = (string) $argv[2];
    $goFile = (string) $argv[3];
    $campaign = (string) $argv[4];
    $deadline = microtime(true) + 20;
    while (!file_exists($goFile) && microtime(true) < $deadline) {
        usleep(500);
    }
    $r = (new MascotDeal($db))->hold($campaign, 'p1', $owner, 1, 5_000);
    echo json_encode($r);
    exit(0);
}

try {
    $db->command(['ping' => 1]);
} catch (Throwable $e) {
    fwrite(STDERR, "integration not run: no local MongoDB\n");
    exit(3);
}

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$exit = 1;
try {
    $deal = new MascotDeal($db);
    $deal->ensureIndexes();
    $cfg = static fn(int $suat, int $limit): array => [
        'gia_live' => 100000, 'so_suat' => $suat, 'gioi_han_moi_khach' => $limit, 'so_phut_mo' => 30, 'active' => true,
    ];
    $now = 5_000;

    // ---- 30 tiến trình song song cho 20 suất, giới hạn 1 ----
    $deal->saveConfig('camp', 'p1', $cfg(20, 1), 'admin');
    $goFile = tempnam(sys_get_temp_dir(), 'mascot_go_');
    @unlink($goFile);
    $procs = [];
    for ($i = 0; $i < 30; $i++) {
        $cmd = [PHP_BINARY, __FILE__, '--child', 'owner' . $i, $goFile, 'camp'];
        $pipes = [];
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null);
        $procs[] = [$p, $pipes];
    }
    usleep(1_500_000); // cho các tiến trình khởi động xong rồi mới thả cờ
    file_put_contents($goFile, '1');
    $ok = 0;
    $codes = [];
    foreach ($procs as [$p, $pipes]) {
        $out = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($p);
        $r = json_decode((string) $out, true);
        if (is_array($r) && !empty($r['ok'])) {
            $ok++;
        } else {
            $codes[] = is_array($r) ? ($r['code'] ?? '?') : 'noresult';
        }
    }
    @unlink($goFile);
    $docs = $deal->forCampaign('camp');
    $counts = $deal->counts($docs['p1'], $now);
    $check('concurrent_exactly_20_ok', $ok === 20);
    $check('concurrent_rest_sold_out', count($codes) === 10 && count(array_unique($codes)) === 1 && $codes[0] === 'sold_out');
    $check('concurrent_held_20', $counts['held'] === 20 && $counts['remaining'] === 0 && $counts['sold'] === 0);

    // ---- giữ lại khi đang giữ: đổi số lượng, không gia hạn ----
    $deal->saveConfig('c2', 'p', $cfg(5, 3), 'admin');
    $a = $deal->hold('c2', 'p', 'u1', 1, 1000);
    $b = $deal->hold('c2', 'p', 'u1', 2, 1300);
    $check('hold_first_ok', $a['ok'] === true && $a['expires_at'] === 1600 && $a['gia_live'] === 100000);
    $check('reclick_same_hold_no_extension', $b['ok'] === true && $b['hold_id'] === $a['hold_id'] && $b['qty'] === 2 && $b['expires_at'] === 1600);
    $c = $deal->counts($deal->forCampaign('c2')['p'], 1400);
    $check('reclick_counts_qty_2', $c['held'] === 2);
    $over = $deal->hold('c2', 'p', 'u1', 4, 1400);
    $check('reclick_over_limit', $over['ok'] === false && $over['code'] === 'limit');
    $check('active_hold_lookup', ($deal->activeHold('c2', 'p', 'u1', 1400)['hold_id'] ?? '') === $a['hold_id']
        && ($deal->activeHoldForOwner('u1', 'p', 1400)['campaign_id'] ?? '') === 'c2'
        && $deal->activeHold('c2', 'p', 'u1', 1600) === null);

    // ---- hết hạn trả suất; hạn mức 2 lần giữ ----
    $deal->saveConfig('c3', 'p', $cfg(1, 1), 'admin');
    $h1 = $deal->hold('c3', 'p', 'u1', 1, 1000);
    $other = $deal->hold('c3', 'p', 'u2', 1, 1100);
    $check('sold_out_while_held', $h1['ok'] === true && $other['ok'] === false && $other['code'] === 'sold_out');
    $h2 = $deal->hold('c3', 'p', 'u2', 1, 1700);
    $check('expired_hold_frees_slot', $h2['ok'] === true);
    $r1 = $deal->hold('c3', 'p', 'u1', 1, 2400);
    $check('retry_after_expiry_ok_second_hold', $r1['ok'] === true);
    $deal->changeHoldQty($r1['hold_id'], 'u1', 0, 2401);
    $r3 = $deal->hold('c3', 'p', 'u1', 1, 2402);
    $check('third_hold_quota', $r3['ok'] === false && $r3['code'] === 'hold_quota');
    $check('unknown_deal_not_found', $deal->hold('nope', 'p', 'u1', 1, 1000) === ['ok' => false, 'code' => 'not_found']);

    // ---- inactive chặn giữ mới ----
    $deal->saveConfig('c4', 'p', ['active' => false] + $cfg(3, 1), 'admin');
    $inactive = $deal->hold('c4', 'p', 'u1', 1, 1000);
    $check('inactive_blocks_hold', $inactive['ok'] === false && $inactive['code'] === 'inactive');

    // ---- đổi số lượng (chỉ giảm), trả suất ----
    $deal->saveConfig('c5', 'p', $cfg(5, 3), 'admin');
    $h = $deal->hold('c5', 'p', 'u1', 3, 1000);
    $check('change_qty_increase_rejected', $deal->changeHoldQty($h['hold_id'], 'u1', 4, 1100) === false);
    $check('change_qty_wrong_owner_rejected', $deal->changeHoldQty($h['hold_id'], 'u2', 1, 1100) === false);
    $check('change_qty_decrease_ok', $deal->changeHoldQty($h['hold_id'], 'u1', 1, 1100) === true
        && $deal->counts($deal->forCampaign('c5')['p'], 1100)['held'] === 1);
    $check('change_qty_zero_releases', $deal->changeHoldQty($h['hold_id'], 'u1', 0, 1200) === true
        && $deal->counts($deal->forCampaign('c5')['p'], 1200)['held'] === 0);

    // ---- chuyển thành đơn ----
    $deal->saveConfig('c6', 'p', $cfg(3, 2), 'admin');
    $h = $deal->hold('c6', 'p', 'u1', 2, 1000);
    $check('commit_wrong_owner_rejected', $deal->commitHold($h['hold_id'], 'u2', 1, 501, null, 1100) === false);
    $check('commit_over_qty_rejected', $deal->commitHold($h['hold_id'], 'u1', 3, 501, null, 1100) === false);
    $check('commit_expired_rejected', $deal->commitHold($h['hold_id'], 'u1', 2, 501, null, 1600) === false);
    $check('commit_ok', $deal->commitHold($h['hold_id'], 'u1', 2, 501, 1000 + 900, 1100) === true);
    $check('commit_twice_rejected', $deal->commitHold($h['hold_id'], 'u1', 2, 502, null, 1100) === false);
    $d6 = $deal->forCampaign('c6')['p'];
    $c = $deal->counts($d6, 1100);
    $check('commit_counts', $c['sold'] === 2 && $c['held'] === 0 && $c['remaining'] === 1 && (int) $d6['sold_by']['u1'] === 2);
    $lim = $deal->hold('c6', 'p', 'u1', 1, 1200);
    $check('limit_counts_purchased', $lim['ok'] === false && $lim['code'] === 'limit');
    $check('expired_unpaid_listed', $deal->expiredUnpaidOrders('c6', 1900) === [] && $deal->expiredUnpaidOrders('c6', 1901) === [501]
        && $deal->expiredUnpaidOrders(null, 1901) === [501] && $deal->expiredUnpaidOrders('other', 1901) === []);

    // ---- trả suất theo đơn: đúng một lần ----
    $back1 = $deal->releaseForOrder(501);
    $back2 = $deal->releaseForOrder(501);
    $d6 = $deal->forCampaign('c6')['p'];
    $check('release_first_returns_2', $back1 === 2);
    $check('release_second_returns_0', $back2 === 0);
    $check('release_state', (int) $d6['sold'] === 2 - 2 && (int) $d6['sold_by']['u1'] === 0 && $deal->counts($d6, 1100)['remaining'] === 3);
    $check('released_not_listed_unpaid', $deal->expiredUnpaidOrders('c6', 99999) === []);

    // ---- hai lệnh trả song song không trừ hai lần (tuần tự trên cùng deal, nhiều đơn) ----
    $deal->saveConfig('c7', 'p', $cfg(10, 5), 'admin');
    $x = $deal->hold('c7', 'p', 'u1', 2, 1000);
    $y = $deal->hold('c7', 'p', 'u2', 3, 1000);
    $deal->commitHold($x['hold_id'], 'u1', 2, 601, null, 1100);
    $deal->commitHold($y['hold_id'], 'u2', 3, 602, null, 1100);
    $deal->releaseForOrder(601);
    $d7 = $deal->forCampaign('c7')['p'];
    $check('release_one_order_keeps_other', (int) $d7['sold'] === 3 && (int) $d7['sold_by']['u1'] === 0 && (int) $d7['sold_by']['u2'] === 3);

    // ---- gỡ đơn khỏi hold (đơn ghi lỗi): hold vẫn còn, commit lại được ----
    $deal->saveConfig('c8', 'p', $cfg(5, 3), 'admin');
    $z = $deal->hold('c8', 'p', 'u1', 2, 1000);
    $deal->commitHold($z['hold_id'], 'u1', 2, 701, 1900, 1100);
    $u1 = $deal->unbindOrder(701);
    $u2 = $deal->unbindOrder(701);
    $d8 = $deal->forCampaign('c8')['p'];
    $h8 = (array) $d8['holds'][0];
    $check('unbind_first_returns_2', $u1 === 2);
    $check('unbind_second_returns_0', $u2 === 0);
    $check('unbind_state', (int) $d8['sold'] === 0 && (int) $d8['sold_by']['u1'] === 0
        && array_key_exists('order_id', $h8) && $h8['order_id'] === null && array_key_exists('pay_by', $h8) && $h8['pay_by'] === null && empty($h8['released'])
        && (int) $h8['expires_at'] === 1600 && (int) $h8['qty'] === 2 && count((array) $d8['holds_made']) === 1);
    $check('unbind_hold_still_active', ($deal->activeHold('c8', 'p', 'u1', 1200)['hold_id'] ?? '') === $z['hold_id']
        && $deal->counts($d8, 1200)['held'] === 2);
    $check('unbind_not_listed_unpaid', $deal->expiredUnpaidOrders('c8', 99999) === []);
    $check('unbind_recommit_ok', $deal->commitHold($z['hold_id'], 'u1', 2, 702, null, 1300) === true);
} catch (Throwable $e) {
    echo 'FAIL exception ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL;
    $fail++;
} finally {
    try {
        $client->dropDatabase($dbName);
    } catch (Throwable $e) {
        fwrite(STDERR, "cleanup failed\n");
    }
}

echo "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
