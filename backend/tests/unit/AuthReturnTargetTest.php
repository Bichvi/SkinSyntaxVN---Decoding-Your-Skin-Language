<?php
// Pure PHP test for AuthController::safeReturnTarget. Run: php backend/tests/unit/AuthReturnTargetTest.php
require_once __DIR__ . '/../../app/controllers/AuthController.php';

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) { $fail++; }
};

$check('accepts index.php live with id', AuthController::safeReturnTarget('index.php?r=live&id=abc') === 'index.php?r=live&id=abc');
$check('accepts bare ?r=live', AuthController::safeReturnTarget('?r=live') === 'index.php?r=live');
$check('accepts index.php?r=live', AuthController::safeReturnTarget('index.php?r=live') === 'index.php?r=live');
foreach ([
    'absolute url' => 'https://evil.com',
    'protocol relative' => '//evil.com',
    'slash backslash' => '/\evil.com',
    'javascript scheme' => 'javascript:alert(1)',
    'admin route' => 'index.php?r=admin',
    'empty' => '',
    'newline injection' => "index.php?r=live\r\nLocation: https://evil.com",
    'backslash in query' => 'index.php?r=live&x=\evil',
    'embedded scheme' => 'index.php?r=live&u=//evil.com',
    'no r' => 'index.php?id=abc',
    'other path' => 'admin.php?r=live',
] as $name => $raw) {
    $check("rejects $name", AuthController::safeReturnTarget($raw) === null);
}
$check('rejects null', AuthController::safeReturnTarget(null) === null);

echo $fail === 0 ? "ALL PASSED\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
