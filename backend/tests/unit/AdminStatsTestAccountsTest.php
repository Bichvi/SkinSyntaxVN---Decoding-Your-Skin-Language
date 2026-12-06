<?php
// U13: số liệu thống kê admin không tính tài khoản E2E (is_test_account:true). Mongo giả, không chạm DB thật.
// Chạy: php backend/tests/unit/AdminStatsTestAccountsTest.php
require_once __DIR__ . '/../../app/models/QuanTri.php';
require_once __DIR__ . '/../../app/models/ThongKe.php';

$pass = 0; $fail = 0;
$check = function (string $name, bool $ok) use (&$pass, &$fail) { echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL; $ok ? $pass++ : $fail++; };

class RecColl {
    public static array $log = [];
    public function __construct(private string $name) {}
    public function countDocuments($filter = [], $opts = []) { self::$log[] = [$this->name, 'count', $filter]; return 7; }
    public function find($filter = [], $opts = []) { self::$log[] = [$this->name, 'find', $filter]; return new ArrayIterator([]); }
    public function findOne($filter = [], $opts = []) {
        return $this->name === 'nhan_vien' && ($filter['ma_nv'] ?? null) === 40
            ? ['_id' => 'fixture-staff-40', 'ma_nv' => 40, 'email' => 'demo@SkinSyntax.test'] : null;
    }
    public function insertOne($doc) { self::$log[] = [$this->name, 'insert', $doc]; }
    public function updateOne($filter, $update) {
        self::$log[] = [$this->name, 'update', $update];
        return new class { public function getMatchedCount(): int { return 1; } };
    }
    public function aggregate($p, $o = []) { self::$log[] = [$this->name, 'aggregate', $p]; return new class { public function toArray() { return []; } public function getIterator(): Iterator { return new ArrayIterator([]); } }; }
}
$db = new class { public function __get($n) { return new RecColl($n); } };

$isTestExcluded = function (array $filter): bool {
    return ($filter['is_test_account'] ?? null) === ['$ne' => true];
};
$entry = function (string $coll, string $op): ?array {
    foreach (RecColl::$log as $e) { if ($e[0] === $coll && $e[1] === $op) { return $e[2]; } }
    return null;
};

(new QuanTri($db))->getDashboardSummary();
$dashboardPipeline = $entry('san_pham', 'aggregate') ?? [];
$countFilter = static function (string $collection) use ($dashboardPipeline): array {
    foreach ($dashboardPipeline as $stage) {
        $union = $stage['$unionWith'] ?? [];
        if (($union['coll'] ?? '') === $collection) return $union['pipeline'][0]['$match'] ?? [];
    }
    return [];
};
$check('dashboard: tong_khach_hang lọc is_test_account != true', $isTestExcluded($countFilter('khach_hang')));
$nv = $countFilter('nhan_vien');
$check('dashboard: tong_nhan_vien lọc is_test_account != true, giữ điều kiện deleted_at', $isTestExcluded($nv) && isset($nv['$or']));

RecColl::$log = [];
$tk = new ThongKe($db);
$tk->getTongNguoiDung();
$f = $entry('nguoidung', 'count') ?? [];
$check('ThongKe::getTongNguoiDung lọc test + giữ vai_tro', $isTestExcluded($f) && ($f['vai_tro'] ?? '') === 'khach_hang');
$tk->getNguoiDungMoi(5);
$check('ThongKe::getNguoiDungMoi lọc test', $isTestExcluded($entry('nguoidung', 'find') ?? []));

$admin = new QuanTri($db);
$staff = ['ho_ten' => 'Test Staff', 'email' => 'demo@SkinSyntax.test', 'mat_khau' => 'fixture-only', 'ma_vai_tro' => 2];
RecColl::$log = [];
$created = $admin->saveStaff($staff);
$demoRecord = $entry('nhan_vien', 'insert') ?? [];
$check('thêm Staff domain demo có cờ thống kê và mật khẩu được hash', $created
    && ($demoRecord['is_test_account'] ?? null) === true
    && password_verify($staff['mat_khau'], $demoRecord['mat_khau'] ?? ''));
RecColl::$log = [];
$created = $admin->saveStaff(array_replace($staff, ['email' => 'someone@example.com']));
$check('thêm Staff thường giữ hành vi cũ', $created && !array_key_exists('is_test_account', $entry('nhan_vien', 'insert') ?? []));
RecColl::$log = [];
$saved = $admin->saveStaff($staff, 40);
$check('sửa Staff hiện có không thay cờ thống kê', $saved
    && !array_key_exists('is_test_account', ($entry('nhan_vien', 'update') ?? [])['$set'] ?? [])
    && (($entry('nhan_vien', 'update') ?? [])['$set']['auth_version'] ?? null) === 1);

echo PHP_EOL . "PASS: $pass, FAIL: $fail" . PHP_EOL;
exit($fail ? 1 : 0);
