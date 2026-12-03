<?php
// Disposable staff identity in the existing commerce-audit database only.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (getenv('DB_MODE') !== 'audit' || getenv('MONGO_DB_NAME') !== 'skinsyntax_commerce_audit'
    || parse_url((string)getenv('MONGO_URI'), PHP_URL_HOST) !== 'commerce-audit-mongo') {
    throw new RuntimeException('Isolated commerce fixture required');
}
require __DIR__ . '/../vendor/autoload.php';
$db=(new MongoDB\Client(getenv('MONGO_URI')))->selectDatabase('skinsyntax_commerce_audit');
$identity=['ma_nv'=>990082,'email'=>'prefetch.admin@audit.skinsyntax.test'];
$guard=$identity+['is_test_account'=>true,'acceptance_run'=>'session-prefetch-20261203'];
if (($argv[1]??'')==='--remove-admin') {
    $db->nhan_vien->deleteOne($guard);echo "PASS disposable prefetch staff removed\n";exit;
}
if (($argv[1]??'')!=='--create-admin') throw new RuntimeException('Explicit fixture action required');
$found=$db->nhan_vien->findOne(['$or'=>[['ma_nv'=>990082],['email'=>$identity['email']]]]);
if ($found && (($found['acceptance_run']??'')!==$guard['acceptance_run'] || ($found['is_test_account']??false)!==true)) {
    throw new RuntimeException('Refuse to replace an unrelated identity');
}
$db->nhan_vien->updateOne($guard,['$set'=>[
    'ma_vai_tro'=>1,'ho_ten'=>'Prefetch fixture staff','trang_thai'=>'active',
    'mat_khau'=>password_hash('AuditOnly#82fixture',PASSWORD_DEFAULT),
]],['upsert'=>true]);
echo "PASS disposable prefetch staff created in audit DB\n";
