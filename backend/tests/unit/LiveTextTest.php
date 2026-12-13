<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/services/SupportKnowledge.php';
require_once __DIR__ . '/../../app/services/LiveText.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$sentences = [
    'Kem chống nắng ĐƯỢC không?',
    'Giá 259.000₫ nhé',
    'Serum B5 cho da dầu/mụn 😊',
    '  nhiều   khoảng   trắng  ',
    'Cosrx Low pH Good Morning',
    'Đường đi',
    '',
];
foreach ($sentences as $i => $s) {
    $check('fold_matches_support_knowledge_' . $i, LiveText::fold($s) === SupportKnowledge::fold($s));
}
$check('fold_known_value', LiveText::fold('Đường đi') === 'duong di');

$items = [
    'string' => 'Niacinamide, Glycerin',
    'empty_string' => '',
    'string_list' => ['a', 'b'],
    'keyed_text' => ['text' => 'Thành phần', 'details' => ['x']],
    'keyed_non_string_text' => ['text' => 5],
    'keyed_without_text' => ['name' => 'x'],
    'empty_array' => [],
    'null' => null,
    'int' => 42,
    'float' => 1.5,
    'bool' => true,
    'object' => new stdClass(),
];
foreach ($items as $name => $item) {
    $check('item_text_matches_support_knowledge_' . $name, LiveText::itemText($item) === SupportKnowledge::itemText($item));
}

echo ($fail === 0 ? 'ALL PASS ' : 'FAILURES ') . "$pass/" . ($pass + $fail) . PHP_EOL;
exit($fail === 0 ? 0 : 1);
