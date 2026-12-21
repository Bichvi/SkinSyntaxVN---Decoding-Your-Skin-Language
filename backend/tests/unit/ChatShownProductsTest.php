<?php
declare(strict_types=1);

// Pure PHP test (fake db, no network): a guest's "recent_shown_product_ids" become verified shown_products.
// Run: php backend/tests/unit/ChatShownProductsTest.php
if (!function_exists('ss_env')) {
    function ss_env(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        return ($value === false || $value === null || trim((string)$value) === '') ? $default : trim((string)$value);
    }
}
require_once __DIR__ . '/../../app/controllers/ChatAgentController.php';
require_once __DIR__ . '/../../app/services/SupportKnowledge.php';
require_once __DIR__ . '/../../app/services/ChatCatalogContext.php';

$fail = 0;
$pass = 0;
$check = function (string $name, bool $ok) use (&$fail, &$pass): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$db = new stdClass();
$db->san_pham = new class {
    public function find($filter, $options)
    {
        $rows = [];
        foreach ([1 => 'Serum A', 2 => 'Serum B', 3 => 'Serum C', 4 => 'D', 5 => 'E', 6 => 'F', 7 => 'G'] as $id => $name) {
            $rows[] = ['ma_san_pham' => $id, 'ten_san_pham' => $name, 'gia_ban' => $id * 100000, 'so_luong_ton_kho' => 5];
        }
        return array_values(array_filter($rows, static fn($row) => $row['ma_san_pham'] !== 3));
    }
};

$shown = ChatCatalogContext::shownProducts($db, ['2', '1']);
$check('valid ids resolved in the given order with db name and price',
    $shown === [['idx' => 1, 'id' => '2', 'name' => 'Serum B', 'price' => 200000], ['idx' => 2, 'id' => '1', 'name' => 'Serum A', 'price' => 100000]]);
$shown = ChatCatalogContext::shownProducts($db, ['1', '3', '999', '<x>', '2']);
$check('hidden, unknown and malformed ids are dropped and idx stays contiguous',
    array_column($shown, 'id') === ['1', '2'] && array_column($shown, 'idx') === [1, 2]);
$check('integer ids are accepted', array_column(ChatCatalogContext::shownProducts($db, [2, 1]), 'id') === ['2', '1']);
$check('duplicates collapse', array_column(ChatCatalogContext::shownProducts($db, ['1', '1', 2]), 'id') === ['1', '2']);
$check('at most 6 products', count(ChatCatalogContext::shownProducts($db, ['1', '2', '4', '5', '6', '7', '8', '9'])) <= 6);
$check('no db means nothing', ChatCatalogContext::shownProducts(null, ['1']) === []);

$ids = ChatAgentController::guestShownProductIds(['recent_shown_product_ids' => ['1', 2, ' 3', 'a b', '', ['x'], null, 1.5, str_repeat('a', 65), 'ok_id-9', '1']], false);
$check('guest ids keep only safe, deduped scalars', $ids === ['1', '2', 'ok_id-9']);
$many = ChatAgentController::guestShownProductIds(['recent_shown_product_ids' => range(1, 20)], false);
$check('guest ids are capped at 6', $many === ['1', '2', '3', '4', '5', '6']);
$check('logged-in users never forward', ChatAgentController::guestShownProductIds(['recent_shown_product_ids' => ['1']], true) === []);
$check('non-array input is ignored', ChatAgentController::guestShownProductIds(['recent_shown_product_ids' => '1'], false) === []);
$check('missing key is ignored', ChatAgentController::guestShownProductIds([], false) === []);

$list = ChatAgentController::recentUserList(['recent_user_messages' => ['a', 5, 'b', str_repeat('x', 500), 'd']]);
$check('recent user list keeps the last 3 strings cut to 400 chars', count($list) === 3 && $list[0] === 'b' && mb_strlen($list[1]) === 400 && $list[2] === 'd');
$check('recent user list tolerates junk', ChatAgentController::recentUserList(['recent_user_messages' => 'x']) === []);

echo PHP_EOL . "$pass passed, $fail failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
