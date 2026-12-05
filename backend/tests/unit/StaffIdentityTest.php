<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/services/StaffIdentity.php';
require_once __DIR__ . '/../fixtures/ChatOrderMemoryDb.php';
function account_avatar_url($row): string {return '/avatar/' . ($row['avatar_version'] ?? '');}
$db = new ChatOrderMemoryDb();
$db->nhan_vien->docs = [['ma_nv'=>7, 'ho_ten'=>'Fixture staff', 'avatar_key'=>str_repeat('a', 40), 'avatar_version'=>'v1', 'email'=>'PRIVATE', 'mat_khau'=>'PRIVATE']];
$one = StaffIdentity::load($db, [7,7,0,8]);
if ($one[7] !== ['name'=>'Fixture staff','avatar_url'=>'/avatar/v1'] || count($db->nhan_vien->queries) !== 1 || str_contains(json_encode($one), 'PRIVATE')) throw new RuntimeException('Public identity batch failed');
$db->nhan_vien->docs[0]['avatar_version'] = 'v2';
if (StaffIdentity::load($db,[7])[7]['avatar_url'] !== '/avatar/v2') throw new RuntimeException('Changed avatar must be visible on the next read');
echo "PASS batched public staff identities, no contact/password fields, updated avatar on next read\n";
