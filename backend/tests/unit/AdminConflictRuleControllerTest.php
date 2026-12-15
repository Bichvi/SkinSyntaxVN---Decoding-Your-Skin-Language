<?php
declare(strict_types=1);
// Test thuần PHP (client giả, không DB, không mạng) cho AdminConflictRuleController::handleApi và ConflictRuleClient.
// Chạy: php backend/tests/unit/AdminConflictRuleControllerTest.php

define('BASE_URL', 'http://localhost');
function is_logged_in(): bool { return !empty($_SESSION['user']); }
function current_user() { return $_SESSION['user'] ?? null; }
function current_role(): string { return (string)($_SESSION['user']['role'] ?? 'guest'); }
function set_flash($k, $m): void {}
function redirect($u): void {}
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

session_start();
require_once __DIR__ . '/../../app/controllers/AdminConflictRuleController.php';

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) $fail++;
};

class FakeRuleClient
{
    public array $calls = [];
    public array $reply = ['status' => 201, 'body' => ['rule' => [], 'pairs' => 2, 'apply' => ['synced' => true]]];
    public function list(): array { $this->calls[] = ['list']; return $this->reply; }
    public function create(array $r, string $actor): array { $this->calls[] = ['create', $r, $actor]; return $this->reply; }
    public function update(string $id, array $r, string $actor): array { $this->calls[] = ['update', $id, $r, $actor]; return $this->reply; }
    public function delete(string $id, string $actor): array { $this->calls[] = ['delete', $id, $actor]; return $this->reply; }
}

$token = TagCuration::csrfToken($_SESSION);
function ctl(FakeRuleClient $c, array $input): AdminConflictRuleController
{
    return new AdminConflictRuleController(null, $c, fn() => $input);
}
function asRole(?string $role): void
{
    unset($_SESSION['user']);
    if ($role !== null) $_SESSION['user'] = ['role' => $role, 'email' => 'admin@example.test'];
    $_SERVER['REQUEST_METHOD'] = 'POST';
}
$good = ['op' => 'create', 'csrf' => $token, 'rule_id' => 'custom_x', 'a' => ['retinol'], 'b' => ['aha'], 'severity' => 'high', 'enabled' => true, 'junk' => 'z'];

// quyền
$f = new FakeRuleClient();
asRole(null);
$check('khách chưa đăng nhập -> 403', ctl($f, $good)->handleApi()['status'] === 403);
asRole('khach_hang');
$check('khách hàng -> 403', ctl($f, $good)->handleApi()['status'] === 403);
$check('không gọi client khi bị từ chối', $f->calls === []);

// CSRF
asRole('admin');
$r = ctl($f, ['csrf' => 'sai'] + $good)->handleApi();
$check('CSRF sai -> 403', $r['status'] === 403 && $f->calls === []);
$bad = $good; unset($bad['csrf']);
$check('thiếu CSRF -> 403', ctl($f, $bad)->handleApi()['status'] === 403);
$_SERVER['REQUEST_METHOD'] = 'GET';
$check('không phải POST -> 403', ctl($f, $good)->handleApi()['status'] === 403);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
$noBody = $good; unset($noBody['csrf']);
$check('CSRF qua header X-CSRF-Token hợp lệ', ctl($f, $noBody)->handleApi()['status'] === 201);
unset($_SERVER['HTTP_X_CSRF_TOKEN']);
$f->calls = [];

// op
$check('op lạ -> 400', ctl($f, ['op' => 'drop'] + $good)->handleApi()['status'] === 400);
$check('thiếu op -> 400', ctl($f, array_diff_key($good, ['op' => 1]))->handleApi()['status'] === 400);
$check('op lạ không gọi client', $f->calls === []);

// create/update/delete
$r = ctl($f, $good)->handleApi();
$check('create chuyển nguyên status + body', $r['status'] === 201 && $r['body']['pairs'] === 2);
$check('create chỉ gửi trường luật + actor là email admin', $f->calls[0][0] === 'create' && !isset($f->calls[0][1]['junk'])
    && !isset($f->calls[0][1]['csrf']) && !isset($f->calls[0][1]['op']) && $f->calls[0][1]['a'] === ['retinol'] && $f->calls[0][2] === 'admin@example.test');
$f->reply = ['status' => 200, 'body' => ['rule' => [], 'pairs' => 1, 'apply' => ['synced' => false, 'warning' => 'x']]];
$r = ctl($f, ['op' => 'update', 'csrf' => $token, 'rule_id' => 'custom_x', 'enabled' => false])->handleApi();
$check('update gọi client với id + trường', $r['status'] === 200 && $f->calls[1][0] === 'update' && $f->calls[1][1] === 'custom_x' && $f->calls[1][2]['enabled'] === false);
$f->reply = ['status' => 200, 'body' => ['deleted' => 'custom_x', 'apply' => []]];
$r = ctl($f, ['op' => 'delete', 'csrf' => $token, 'rule_id' => 'custom_x'])->handleApi();
$check('delete gọi client', $r['status'] === 200 && $f->calls[2][0] === 'delete' && $f->calls[2][1] === 'custom_x');
$n = count($f->calls);
$check('update/delete với id không bắt đầu custom_ -> 400', ctl($f, ['op' => 'delete', 'csrf' => $token, 'rule_id' => 'base_1'])->handleApi()['status'] === 400
    && ctl($f, ['op' => 'update', 'csrf' => $token])->handleApi()['status'] === 400 && count($f->calls) === $n);

// chuyển nguyên lỗi từ AI
foreach ([[422, ['errors' => ['a' => 'bad']]], [409, ['errors' => ['rule_id' => 'dup']]], [404, ['error' => 'not_found']], [503, ['error' => 'database_unavailable']]] as [$st, $body]) {
    $f->reply = ['status' => $st, 'body' => $body];
    $r = ctl($f, $good)->handleApi();
    $check("chuyển nguyên $st", $r['status'] === $st && $r['body'] === $body);
}

// ConflictRuleClient với transport giả
$log = [];
$client = new ConflictRuleClient('http://ai:5001/', 'tok-secret', 15000, function ($m, $u, $b, $hd, $t) use (&$log) {
    $log[] = [$m, $u, $b, $hd, $t];
    return ['status' => 201, 'body' => '{"pairs":3}', 'error' => ''];
});
$res = $client->create(['rule_id' => 'custom_x', 'a' => ['retinol']], 'me@example.test');
$check('client POST đúng URL, token, actor, timeout 15s', $log[0][0] === 'POST' && $log[0][1] === 'http://ai:5001/api/internal/conflict-rules'
    && in_array('X-Internal-Token: tok-secret', $log[0][3], true) && str_contains((string)$log[0][2], '"actor":"me@example.test"') && $log[0][4] === 15000
    && $res === ['status' => 201, 'body' => ['pairs' => 3]]);
$client->update('custom_x', ['rule_id' => 'custom_x', 'enabled' => false], 'me@example.test');
$check('client PUT bỏ rule_id khỏi body', $log[1][0] === 'PUT' && str_ends_with($log[1][1], '/custom_x') && !str_contains((string)$log[1][2], 'rule_id'));
$client->delete('custom_x', 'me@example.test');
$check('client DELETE', $log[2][0] === 'DELETE' && str_contains($log[2][1], '/custom_x'));
$dead = new ConflictRuleClient('http://ai:5001', '', 15000, fn() => ['status' => 0, 'body' => '', 'error' => 'timeout']);
$check('client lỗi mạng -> status 0', $dead->list()['status'] === 0);

$seen = [];
$def = new ConflictRuleClient('http://ai:5001', 'tok', 30000, function ($m, $u, $b, $hd, $t) use (&$seen) {
    $seen[$m] = $t;
    return ['status' => 200, 'body' => '{}', 'error' => ''];
});
$def->list();
$def->create(['rule_id' => 'custom_x'], 'a');
$def->update('custom_x', ['enabled' => false], 'a');
$def->delete('custom_x', 'a');
$check('client timeout: list 5s, ghi 30s', $seen['GET'] === 5000 && $seen['POST'] === 30000 && $seen['PUT'] === 30000 && $seen['DELETE'] === 30000);
$byDefault = new ConflictRuleClient('http://ai:5001', 't', transport: function ($m, $u, $b, $hd, $t) use (&$seen) {
    $seen['d' . $m] = $t;
    return ['status' => 200, 'body' => '{}', 'error' => ''];
});
$byDefault->list();
$byDefault->create(['rule_id' => 'custom_x'], 'a');
$check('client mặc định: list 5s, ghi 30s', $seen['dGET'] === 5000 && $seen['dPOST'] === 30000);

echo $fail === 0 ? "OK\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
