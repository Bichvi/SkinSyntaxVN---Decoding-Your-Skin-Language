<?php
/**
 * Pure unit test (in-memory fakes, no database): Q&A state, rescue claim,
 * Q&A query with replies, and the LiveSyna reply helpers.
 * Run: php backend/tests/unit/LiveChatQaStateTest.php
 */
require_once __DIR__ . '/../../app/models/PhienLive.php';
require_once __DIR__ . '/../../app/services/LiveSyna.php';

final class QMatcher {
    public static function matches(array $doc, array $filter): bool {
        foreach ($filter as $key => $cond) {
            $has = array_key_exists($key, $doc);
            $value = $doc[$key] ?? null;
            if (is_array($cond) && $cond !== [] && is_string(array_key_first($cond)) && array_key_first($cond)[0] === '$') {
                foreach ($cond as $op => $arg) {
                    switch ($op) {
                        case '$ne': if ($has && $value === $arg) return false; break;
                        case '$in': if (!in_array($value, $arg, true)) return false; break;
                        case '$gt': if (!$has || !($value > $arg)) return false; break;
                        case '$gte': if (!$has || !($value >= $arg)) return false; break;
                        case '$lte': if (!$has || !($value <= $arg)) return false; break;
                        default: throw new RuntimeException("Unsupported operator $op");
                    }
                }
            } elseif ((!$has && $cond !== null) || $value !== $cond) return false;
        }
        return true;
    }
}
final class QResult {
    public function __construct(private int $n) {}
    public function getMatchedCount(): int { return $this->n; }
    public function getModifiedCount(): int { return $this->n; }
}
final class QCollection {
    public array $docs = [];
    private function apply(int $i, array $update): void {
        foreach (($update['$set'] ?? []) as $k => $v) $this->docs[$i][$k] = $v;
        foreach (($update['$unset'] ?? []) as $k => $v) unset($this->docs[$i][$k]);
    }
    public function findOne(array $f = [], array $o = []) {
        foreach ($this->docs as $d) if (QMatcher::matches($d, $f)) return $d;
        return null;
    }
    public function find(array $f = [], array $o = []) {
        $rows = array_values(array_filter($this->docs, fn($d) => QMatcher::matches($d, $f)));
        foreach (array_reverse($o['sort'] ?? []) as $field => $dir) {
            usort($rows, fn($a, $b) => $dir * (($a[$field] ?? 0) <=> ($b[$field] ?? 0)));
        }
        if (isset($o['limit'])) $rows = array_slice($rows, 0, (int)$o['limit']);
        return new ArrayIterator($rows);
    }
    public function findOneAndUpdate(array $f, array $update, array $o = []) {
        foreach ($this->docs as $i => $d) {
            if (!QMatcher::matches($d, $f)) continue;
            $this->apply($i, $update);
            return $d;
        }
        return null;
    }
    public function updateOne(array $f, array $update, array $o = []) {
        foreach ($this->docs as $i => $d) {
            if (!QMatcher::matches($d, $f)) continue;
            $this->apply($i, $update);
            return new QResult(1);
        }
        return new QResult(0);
    }
    public function updateMany(array $f, array $update, array $o = []) {
        $n = 0;
        foreach ($this->docs as $i => $d) {
            if (!QMatcher::matches($d, $f)) continue;
            $this->apply($i, $update);
            $n++;
        }
        return new QResult($n);
    }
}
final class QDb {
    public QCollection $phien_live_chats;
    public function __construct() { $this->phien_live_chats = new QCollection(); }
}

$failures = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . '  ' . $name . ($ok || $detail === '' ? '' : "  ($detail)") . "\n";
    if (!$ok) $failures++;
}
function nowMs(int $agoSeconds): int { return (time() - $agoSeconds) * 1000; }
function pending(string $id, string $owner, int $ago): array {
    return ['_id' => $id, 'room_id' => 'r', 'ai_pending' => true, 'ai_owner' => $owner, 'is_question' => true,
        'message' => '@syna gia', 'timestamp_ms' => nowMs($ago)];
}
function fresh(array $docs): array {
    $db = new QDb();
    $db->phien_live_chats->docs = $docs;
    return [new PhienLive($db), $db];
}

[$m, $db] = fresh([pending('a', 'o1', 2)]);
$job = $m->claimSyna('r', 'a', 'o1');
check('claim_owner_ok', is_array($job) && ($db->phien_live_chats->docs[0]['ai_state'] ?? '') === 'answering'
    && !isset($db->phien_live_chats->docs[0]['ai_pending']) && isset($db->phien_live_chats->docs[0]['ai_claimed_at']));
check('claim_twice_null (TC23)', $m->claimSyna('r', 'a', 'o1') === null && $m->claimSyna('r', 'a', 'o2', true) === null);

[$m] = fresh([pending('a', 'o1', 3)]);
check('rescue_too_fresh_null', $m->claimSyna('r', 'a', 'o2', true) === null);
[$m] = fresh([pending('a', 'o1', 10)]);
check('rescue_ok', is_array($m->claimSyna('r', 'a', 'o2', true)));
[$m] = fresh([pending('a', 'o1', 130)]);
check('rescue_too_old_null', $m->claimSyna('r', 'a', 'o2', true) === null);
[$m] = fresh([pending('a', 'o1', 70)]);
check('owner_window_60', $m->claimSyna('r', 'a', 'o1') === null);
[$m] = fresh([pending('a', 'o1', 10)]);
check('owner_mode_rejects_other_owner', $m->claimSyna('r', 'a', 'o2') === null);

[$m] = fresh([['answered' => true] + pending('a', 'o1', 10)]);
check('rescue_skips_staff_answered', $m->claimSyna('r', 'a', 'o2', true) === null);
[$m] = fresh([['answered' => true] + pending('a', 'o1', 10)]);
check('owner_claim_skips_staff_answered', $m->claimSyna('r', 'a', 'o1') === null);
[$m] = fresh([['answered' => false] + pending('a', 'o1', 10)]);
check('rescue_ok_when_answered_false', is_array($m->claimSyna('r', 'a', 'o2', true)));

[$m, $db] = fresh([pending('a', 'o1', 10)]);
check('set_state_failed (TC31/32)', $m->setAiState('r', 'a', 'failed') === true && $db->phien_live_chats->docs[0]['ai_state'] === 'failed');
[$m, $db] = fresh([pending('a', 'o1', 10)]);
check('mark_answered_by_syna', $m->markAnswered('r', 'a', true) === true
    && $db->phien_live_chats->docs[0]['answered'] === true && $db->phien_live_chats->docs[0]['ai_state'] === 'answered');
[$m, $db] = fresh([pending('a', 'o1', 10)]);
$m->markAnswered('r', 'a');
check('mark_answered_by_staff_keeps_state', $db->phien_live_chats->docs[0]['answered'] === true && !isset($db->phien_live_chats->docs[0]['ai_state']));

[$m] = fresh([
    ['_id' => 'q1', 'room_id' => 'r', 'message' => 'q1?', 'is_question' => true, 'timestamp_ms' => 1000],
    ['_id' => 'c1', 'room_id' => 'r', 'message' => 'chat', 'timestamp_ms' => 1500],
    ['_id' => 'r1', 'room_id' => 'r', 'message' => 'reply', 'reply_to' => 'q1', 'timestamp_ms' => 2000, 'ai_state' => 'answered', 'answered' => true],
    ['_id' => 'q2', 'room_id' => 'r', 'message' => 'q2?', 'is_question' => true, 'timestamp_ms' => 3000],
    ['_id' => 'h1', 'room_id' => 'r', 'message' => 'hidden', 'reply_to' => 'q2', 'hidden' => true, 'timestamp_ms' => 3500],
]);
$qa = $m->getLichSuChat('r', 100, 'qa');
check('qa_includes_replies (TC30)', array_column($qa, 'id') === ['q1', 'r1', 'q2'], json_encode(array_column($qa, 'id')));
check('reply fields exposed', $qa[1]['ai_state'] === 'answered' && $qa[1]['answered'] === true);

[$m] = fresh([['_id' => 'old', 'room_id' => 'r', 'message' => 'x', 'timestamp_ms' => 1]]);
$it = $m->getLichSuChat('r')[0] ?? [];
check('legacy_doc_defaults', ($it['ai_state'] ?? null) === '' && ($it['answered'] ?? null) === false
    && ($it['reply_to_message'] ?? null) === '' && array_key_exists('chatbot_handoff', $it) && $it['chatbot_handoff'] === null);

[$m, $db] = fresh([pending('a', 'o1', 5), pending('b', 'o1', 8)]);
$n = $m->failPendingSyna('r');
check('fail_pending_marks_failed', $n === 2 && array_reduce($db->phien_live_chats->docs,
    fn($ok, $d) => $ok && ($d['ai_state'] ?? '') === 'failed' && !isset($d['ai_pending']), true));
// M4: fail one message only while it is still ai_pending
[$m, $db] = fresh([pending('a', 'o1', 5), pending('b', 'o1', 8)]);
check('fail_one_pending_marks_only_it', method_exists($m, 'failPendingSynaOne') && $m->failPendingSynaOne('r', 'a') === true
    && ($db->phien_live_chats->docs[0]['ai_state'] ?? '') === 'failed' && !isset($db->phien_live_chats->docs[0]['ai_pending'])
    && ($db->phien_live_chats->docs[1]['ai_pending'] ?? false) === true);
[$m, $db] = fresh([['_id' => 'a', 'room_id' => 'r', 'ai_state' => 'answering', 'message' => 'x']]);
check('fail_one_skips_non_pending', method_exists($m, 'failPendingSynaOne') && $m->failPendingSynaOne('r', 'a') === false
    && $db->phien_live_chats->docs[0]['ai_state'] === 'answering');
[$m, $db] = fresh([['_id' => 'a', 'room_id' => 'r', 'ai_state' => 'answering', 'message' => 'x']]);
check('fail_pending_skips_answering', $m->failPendingSyna('r') === 0 && $db->phien_live_chats->docs[0]['ai_state'] === 'answering');
[$m, $db] = fresh([['room_id' => 'other'] + pending('a', 'o1', 5)]);
check('fail_pending_other_room_untouched', $m->failPendingSyna('r') === 0
    && ($db->phien_live_chats->docs[0]['ai_pending'] ?? false) === true && !isset($db->phien_live_chats->docs[0]['ai_state']));

$parent = ['is_question' => true, 'message' => str_repeat('a', 200)];
$f = LiveSyna::replyFlags($parent, 'employee', 'ok');
check('reply_flags_staff_marks (TC28)', $f['mark_answered'] === true && $f['is_question'] === false && mb_strlen($f['reply_to_message']) === 120);
check('reply_flags_customer_no_mark (TC29)', LiveSyna::replyFlags($parent, 'customer', 'ok')['mark_answered'] === false);
check('reply_flags_question_reply_not_question (TC40)', LiveSyna::replyFlags($parent, 'employee', 'Bạn dùng buổi tối nhé?')['is_question'] === false);
check('reply_flags_reply_to_syna_keeps_default', LiveSyna::replyFlags(['message' => 'hi'], 'customer', 'x?')['is_question'] === null);
check('reply_flags_no_parent', LiveSyna::replyFlags(null, 'employee', 'x')['reply_to_message'] === '');
check('can_rescue (TC24)', LiveSyna::canRescue(['moderate' => false, 'publish' => false]) === false
    && LiveSyna::canRescue(['moderate' => true]) === true && LiveSyna::canRescue(['publish' => true]) === true);

// Final-review fixes: static contract checks on the sources that carry the behaviour
$root = dirname(__DIR__, 3);
$src = static fn(string $rel): string => (string)file_get_contents($root . '/' . $rel);
$synaSrc = $src('backend/app/services/LiveSyna.php');
check('f7_sender_and_queue_ttl_60', str_contains($synaSrc, "'EX', 60)") && str_contains($synaSrc, 'now - 60 then') && !str_contains($synaSrc, "'EX', 45)") && !str_contains($synaSrc, 'now - 40 then'));
$commerceJs = $src('frontend/public/assets/js/live-commerce.js');
check('f9_handled_status_has_no_notice', (bool)preg_match("/handled:\\s*''/", $commerceJs));
check('f10_state_follows_ai_state_without_is_question', str_contains($commerceJs, "if (!message.is_question && !message.ai_state) return '';"));
check('f11_rescuer_viewer_id', str_contains($src('backend/app/controllers/LiveController.php'), 'publicLiveChat($savedReply, $callerViewerId)'));
check('f13_reply_quote_two_lines', (bool)preg_match('/\.ss-reply-quote span\{[^}]*-webkit-line-clamp:2/', $src('frontend/views/live.php')));
$studioSrc = $src('frontend/views/live_studio.php');
check('f1_studio_rescue_loop', str_contains($studioSrc, "rescue: '1'") && str_contains($studioSrc, 'synaPending') && str_contains($studioSrc, 'server_time_ms')
    && str_contains($studioSrc, 'now - ts < 6000') && str_contains($studioSrc, 'now - ts > 120000') && str_contains($studioSrc, 'synaRescueTried') && str_contains($studioSrc, 'synaRescueInFlight'));
check('qa_pill_labels', str_contains($commerceJs, "open: 'Chờ trả lời'") && str_contains($commerceJs, "waiting: 'Chờ nhân viên trả lời'"));
check('qa_skips_inner_state', str_contains($commerceJs, 'inQa') && (bool)preg_match('/function renderMessage\([^{]*options/', $commerceJs));
check('single_live_region', str_contains($commerceJs, 'ssSynaLive') && !str_contains($commerceJs, "typing.setAttribute('role', 'status')"));
$ctrlSrc = $src('backend/app/controllers/LiveController.php');
check('manage_syna_off_fails_pending', (bool)preg_match("/if \\(\\\$ok && \\(\\\$_POST\\['enabled'\\] \\?\\? ''\\) !== '1'\\) \\\$model->failPendingSyna\\(/", $ctrlSrc));
$apiHead = (string)substr($ctrlSrc, (int)strpos($ctrlSrc, 'function apiLiveSyna('), 1400);
$disabledAt = (int)strpos($apiHead, "'ai_status' => 'disabled'], 409");
check('syna_disabled_branch_fails_pending_message', $disabledAt > 0 && str_contains(substr($apiHead, 0, $disabledAt), 'failPendingSynaOne('));
check('qa_open_css', str_contains($src('frontend/views/live.php'), '.ss-qa-status--open'));

// Redis down: rules-only answer without the queue
$noQueue = static function (callable $fn): array {
    return method_exists('LiveSyna', 'runWithoutQueue') ? LiveSyna::runWithoutQueue($fn) : ['status' => 'missing'];
};
check('run_without_queue_answers', $noQueue(fn() => 'abc') === ['status' => 'answered', 'answer' => 'abc']);
check('run_without_queue_empty', ($noQueue(fn() => '')['status'] ?? '') === 'unavailable');
$apiBody = (string)substr($ctrlSrc, (int)strpos($ctrlSrc, 'function apiLiveSyna('), 9000);
check('syna_rules_only_without_redis', str_contains($apiBody, 'runWithoutQueue') && str_contains($apiBody, '$answerJob(false)') && str_contains($apiBody, '$answerJob(true)'));
check('syna_fallback_on_redis_down', str_contains($apiBody, "'redis_down'") && str_contains($apiBody, 'runWithoutQueue(fn() => $answerJob(false))'));
check('syna_advice_to_staff_state', str_contains($apiBody, '&$toStaff') && str_contains($apiBody, "'unavailable'") && str_contains($apiBody, "= 'staff'")
    && str_contains($apiBody, '$toStaff = true') && str_contains($apiBody, '!$allowAi && LiveSynaAiClient::fromEnv() !== null')
    && str_contains($apiBody, "advice question left for staff"));
RedisLite::setShared(new RedisLite('redis://127.0.0.1:1'));
$calls = 0;
$down = LiveSyna::run('r1', 's1', function () use (&$calls) { $calls++; return 'x'; });
RedisLite::setShared(null);
check('run_reports_redis_down', ($down['status'] ?? '') === 'redis_down' && $calls === 0);

echo $failures === 0 ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures === 0 ? 0 : 1);
