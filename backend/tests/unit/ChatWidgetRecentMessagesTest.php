<?php
declare(strict_types=1);

// Pure PHP test (no DB, no network, no rendering): the chat widget must send the previous user
// messages for every login state, so a logged-in customer's skin-type answer reaches the catalog follow-up.
// Run: php backend/tests/unit/ChatWidgetRecentMessagesTest.php
$view = (string)file_get_contents(__DIR__ . '/../../../frontend/views/components/ai_chat_widget.php');
$fail = 0;
$check = function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) {
        $fail++;
    }
};

$pos = strpos($view, 'recentUserMessages:');
$check('widget sends recentUserMessages', $pos !== false);
$option = $pos === false ? '' : substr($view, $pos, 400);
$check('recentUserMessages is not conditioned on userLoggedIn', !str_contains($option, 'userLoggedIn'));
$check('recentUserMessages keeps the last 3 previous messages cut to 400 chars',
    str_contains($option, '.slice(0, -1).slice(-3)') && str_contains($option, '.slice(0, 400)'));

$pos = strpos($view, 'recentShownProductIds:');
$check('widget sends recentShownProductIds', $pos !== false);
$option = $pos === false ? '' : substr($view, $pos, 700);
$check('recentShownProductIds is sent to guests only', str_contains($option, '!userLoggedIn'));
$check('recentShownProductIds reads the latest product list, max 6 ids',
    str_contains($option, '.products') && str_contains($option, '.slice(0, 6)') && str_contains($option, 'String('));

exit($fail === 0 ? 0 : 1);
