<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/services/StaffAccount.php';
require_once __DIR__ . '/support/AccountAccessFake.php';
define('BASE_URL', '');
$db = new AccountAccessFakeDb();
$row = ['_id'=>'staff-a', 'ma_nv'=>7, 'email'=>'staff@example.test', 'mat_khau'=>password_hash('fixture-old-password', PASSWORD_BCRYPT),
    'ma_vai_tro'=>2, 'trang_thai'=>'active', 'avatar_key'=>'unchanged'];
$db->nhan_vien->rows = [$row];
$service = new StaffAccount($db);
$user = ['ma_nv'=>7, 'email'=>'staff@example.test'];
$count = 0;
$check = static function($ok, $label) use (&$count) {if (!$ok) throw new RuntimeException($label); $count++;};
$check($service->current($user) === $row, 'Own staff account');
$check($service->current(['ma_nv'=>7, 'email'=>'other@example.test']) === null, 'Cannot select another identity');
$check(!$service->changePassword($user, 'wrong', 'fixture-new-password')['ok'], 'Current password required');
$check(!$service->changePassword($user, 'fixture-old-password', 'short')['ok'], 'New password minimum');
$check($service->changePassword($user, 'fixture-old-password', 'fixture-new-password')['ok'], 'Own password changes');
$saved = $db->nhan_vien->rows[0];
$check(password_verify('fixture-new-password', $saved['mat_khau']) && $saved['auth_version'] === 1, 'Hash and session invalidation');
$check($saved['ma_vai_tro'] === 2 && $saved['trang_thai'] === 'active' && $saved['avatar_key'] === 'unchanged', 'Roles/status/avatar preserved');
$oldSession = ['user'=>['ma_nv'=>7, 'id'=>'staff-7', 'email'=>$user['email'], 'role'=>'nhanvien'],
    'auth_context'=>['account_collection'=>'nhan_vien', 'account_id'=>'staff-a', 'account_id_type'=>'string', 'auth_version'=>0]];
$check(!(new AccountAccess($db))->validateWebSession($oldSession), 'Old session cannot authenticate');
$token = ['account_collection'=>'nhan_vien', 'account_id'=>'staff-a', 'email'=>$user['email'], 'auth_version'=>1];
$check($service->resetPassword($token, 'fixture-reset-password')['ok'], 'Bound staff recovery');
$check(!$service->resetPassword($token, 'fixture-reset-again')['ok'], 'Old version cannot replay recovery');
$db->nhan_vien->rows[0]['trang_thai'] = 'locked';
$token['auth_version'] = 2;
$check(!$service->resetPassword($token, 'fixture-reset-password')['ok'], 'Recovery cannot unlock staff');
$db->nhan_vien->rows[0] = $row;
$db->nhan_vien->beforeUpdate = static function($collection) {$collection->rows[0]['auth_version'] = 1; $collection->rows[0]['trang_thai'] = 'locked';};
$check(!$service->changePassword($user, 'fixture-old-password', 'fixture-new-password')['ok'], 'Concurrent manager lock wins');
$tokens = new class {
    public array $rows = [];
    public function deleteMany($filter): void {$this->rows = [];}
    public function findOne($filter, $options): ?array {return null;}
    public function insertOne($row): object {$this->rows[] = $row; return new class {public function getInsertedCount(): int {return 1;}};}
};
$resetDb = new class($tokens) {public function __construct(public $password_reset_tokens) {}};
$tokenValue = (new StaffAccount($resetDb))->createResetToken($row);
$check(preg_match('/^[a-f0-9]{64}$/D', $tokenValue) === 1 && $tokens->rows[0]['token_hash'] === hash('sha256', $tokenValue), 'Reset stores only token hash');
$check($tokens->rows[0]['account_id'] === $row['_id'] && $tokens->rows[0]['account_collection'] === 'nhan_vien', 'Reset bound to canonical staff identity');
$check($tokens->rows[0]['expires_at']->toDateTime()->getTimestamp() >= time() + 1790, 'Staff recovery expires after thirty minutes');
echo "PASS $count staff own-account and password recovery contracts\n";
