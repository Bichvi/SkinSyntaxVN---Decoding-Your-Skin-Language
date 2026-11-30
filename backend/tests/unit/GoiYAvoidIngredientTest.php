<?php
// Test thuần PHP (không chạm DB) cho việc dò thành phần cần tránh của GoiYContentBased.
// Chạy: php backend/tests/unit/GoiYAvoidIngredientTest.php
require_once __DIR__ . '/../../app/models/GoiYContentBased.php';

$fail = 0;
$pass = 0;
$check = function (string $name, bool $ok) use (&$fail, &$pass) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$ref = new ReflectionClass('GoiYContentBased');
$model = $ref->newInstanceWithoutConstructor();
$normalize = $ref->getMethod('normalizeText');
$normalize->setAccessible(true);
$contains = $ref->getMethod('containsAvoidIngredient');
$contains->setAccessible(true);

$cases = [
    // [bảng thành phần, nhãn trên phiếu khảo sát, kết quả mong muốn]
    ['Aqua, Glycerin, Fragrance, Citric Acid', 'Fragrance/Parfum', true],
    ['Aqua, Parfum (Fragrance)', 'Fragrance/Parfum', true],
    ['Water, Dimethicone, Glycerin', 'Silicone', true],
    ['Water, Salicylic Acid 2%', 'BHA / Salicylic Acid', true],
    ['Water, Cetyl Alcohol, Cetearyl Alcohol', 'Alcohol', false],
    ['Water, Alcohol Denat., Glycerin', 'Alcohol', true],
    ['Water, Methylparaben', 'Paraben', true],
    ['Water, CI 77891, Mica', 'Colorant', true],
    ['Water, Sodium Laureth Sulfate', 'Sulfate (SLS/SLES)', true],
    ['Water, Glycerin, Niacinamide', 'Fragrance/Parfum', false],
    ['Water, Lavandula Angustifolia Flower Oil', 'Essential Oil', true],
    ['Water, Glycerin', 'KhongCo', false],
    ['Water, Witch Hazel', 'witch hazel', true],
    ['Water, Alcohol, Glycerin', 'Alcohol', true],
    ['Water, Glycolic Acid', 'AHA', true],
    ['Water, Salicylic Acid', 'BHA', true],
    ['Water, Retinyl Palmitate', 'Retinol', true],
    ['Water, Butyloctyl Salicylate', 'BHA', false],
];

foreach ($cases as [$inci, $label, $want]) {
    $got = $contains->invoke($model, $normalize->invoke($model, $inci), $label);
    $check(sprintf('%s | %s => %s', $label, $inci, $want ? 'có' : 'không'), $got === $want);
}

echo PHP_EOL . "Đạt {$pass}, lỗi {$fail}" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
