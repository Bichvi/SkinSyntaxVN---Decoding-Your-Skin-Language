<?php
declare(strict_types=1);

// Pure PHP test (no DB, no network): the verified store answer must say when a requested visit time is closed.
// Run: php backend/tests/unit/SupportVisitTimeTest.php
if (!function_exists('ss_env')) {
    function ss_env(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        return ($value === false || $value === null || trim((string)$value) === '') ? $default : trim((string)$value);
    }
}
require_once __DIR__ . '/../../app/controllers/ChatAgentController.php';
require_once __DIR__ . '/../../app/services/SupportKnowledge.php';

$fail = 0;
$pass = 0;
$check = function (string $name, bool $ok) use (&$fail, &$pass): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$hours = 'Bộ phận hỗ trợ làm việc 8:00 - 20:00 hằng ngày. Ngoài khung giờ này bạn vẫn có thể gửi yêu cầu qua email.';
$note = static fn(string $message): ?string => SupportKnowledge::visitTimeNote($message, $hours);
$closed = static fn(string $time): string => "Lúc $time cửa hàng đã đóng cửa. Cửa hàng mở 8:00 - 20:00 hằng ngày, bạn ghé trong khung giờ này nhé.";
$open = static fn(string $time): string => "Lúc $time cửa hàng vẫn mở cửa (mở 8:00 - 20:00 hằng ngày).";

$check('21h tối is closed', $note('Tối nay 21h mình ghé cửa hàng được không?') === $closed('21:00'));
$check('10h sáng is open', $note('10h sáng mai ghé được không') === $open('10:00'));
$check('7h tối is 19:00 and open', $note('7h tối mình ghé được không') === $open('19:00'));
$check('6h sáng is closed', $note('6h sáng ghé được không') === $closed('06:00'));
$check('20h is closed (close is exclusive)', $note('20h mình ghé được không') === $closed('20:00'));
$check('8h sáng is open (open is inclusive)', $note('8h sáng shop mở cửa chưa') === $open('08:00'));
$check('21:30 colon format', $note('21:30 tôi qua cửa hàng được không') === $closed('21:30'));
$check('21h30 format', $note('21h30 mình đến được không') === $closed('21:30'));
$check('9 giờ tối is closed', $note('9 giờ tối mình ghé shop được không') === $closed('21:00'));
$check('9pm is closed', $note('can I visit at 9pm') === $closed('21:00'));
$check('midnight 0h is closed', $note('0h mình ghé được không') === $closed('00:00'));
$check('bare 9h is ambiguous', $note('9h ghé được không') === null);
$check('no time at all', $note('mấy giờ mở cửa') === null);
$check('no visit word', $note('mình nhắn tin lúc 21h được không') === null);
$check('hours text without a range', SupportKnowledge::visitTimeNote('21h ghé được không', 'Làm việc cả ngày') === null);
$check('hours come from the argument, not a constant',
    SupportKnowledge::visitTimeNote('10h sáng ghé được không', 'Mở cửa 11:00 - 18:30 hằng ngày.') === 'Lúc 10:00 cửa hàng đã đóng cửa. Cửa hàng mở 11:00 - 18:30 hằng ngày, bạn ghé trong khung giờ này nhé.');

$support = new SupportKnowledge();
$message = 'Tối nay 21h mình ghé cửa hàng được không?';
$policy = $support->answer($message, '');
$check('store article is the matched topic', ($policy['support_topic'] ?? '') === 'he-thong-cua-hang');
$live = ChatAgentController::visitTimeNoteFor($message, $policy);
$check('controller builds the note from the real contact hours', is_string($live) && str_contains($live, '21:00') && str_contains($live, 'đã đóng cửa'));
$check('other topics get no note', ChatAgentController::visitTimeNoteFor($message, ['support_topic' => 'hoan-tien']) === null);
$check('lien-he topic gets the note', is_string(ChatAgentController::visitTimeNoteFor($message, ['support_topic' => 'lien-he'])));
$check('null policy gets no note', ChatAgentController::visitTimeNoteFor($message, null) === null);

echo PHP_EOL . "$pass passed, $fail failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
