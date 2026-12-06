<?php
declare(strict_types=1);

$root = realpath(__DIR__ . '/../../..');
require_once $root . '/backend/vendor/autoload.php';
require_once __DIR__ . '/support/FakeMongo.php';
require_once $root . '/backend/app/services/CustomerNotificationService.php';
require_once $root . '/backend/app/services/CustomerNotificationCsrf.php';
require_once $root . '/backend/app/services/RewardService.php';
require_once $root . '/backend/app/controllers/CustomerNotificationController.php';

use MongoDB\BSON\UTCDateTime;

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$now = strtotime('2026-12-02 12:00:00 UTC');
$date = static fn(int $timestamp): UTCDateTime => new UTCDateTime($timestamp * 1000);
$db = new FakeDb();

$db->hoa_don->docs = [
    ['ma_hoa_don' => 101, 'ma_kh' => 7, 'trang_thai_normalized' => 'confirmed', 'status_thanh_toan' => 'Đã thanh toán', 'updated_at' => $date($now - 3600)],
    ['ma_hoa_don' => 102, 'ma_kh' => 7, 'trang_thai_normalized' => 'completed', 'updated_at' => $date($now - 31 * 86400)],
    ['ma_hoa_don' => 103, 'ma_kh' => 8, 'trang_thai_normalized' => 'shipping', 'updated_at' => $date($now - 600)],
];
$db->review_invitations->docs = [[
    '_id' => 'review-key-1', 'customer_id' => 7, 'order_id' => '101', 'product_id' => 'SP01',
    'account_sent_at' => $date($now - 1800), 'dismissed_at' => null, 'reviewed_at' => null,
]];
$db->danh_gia_san_pham->docs = [[
    '_id' => 'review-1', 'ma_khach_hang' => 7, 'ma_san_pham' => 'SP02',
    'trang_thai' => 'hien_thi', 'updated_at' => $date($now - 900),
]];

$service = new CustomerNotificationService($db, static fn(): int => $now);
$result = $service->listForCustomer('account-7', 7, true);
$ids = array_column($result['items'], 'id');

$check('tổng hợp đơn của đúng khách hàng', in_array('order:101:confirmed:paid', $ids, true));
$check('loại đơn quá 30 ngày', !array_filter($ids, static fn(string $id): bool => str_starts_with($id, 'order:102:')));
$check('không lộ đơn của khách hàng khác', !array_filter($ids, static fn(string $id): bool => str_starts_with($id, 'order:103:')));
$check('có lời mời đánh giá', in_array('review-invite:review-key-1', $ids, true));
$check('có trạng thái duyệt đánh giá', in_array('review:review-1:hien_thi', $ids, true));
$check('có nhắc điểm danh khi đủ điều kiện', (bool)array_filter($ids, static fn(string $id): bool => str_starts_with($id, 'reward:checkin:')));
$check('mặc định tất cả chưa đọc', $result['unread_count'] === count($result['items']));

$marked = $service->markRead('account-7', ['order:101:confirmed:paid']);
$afterRead = $service->listForCustomer('account-7', 7, true);
$order = array_values(array_filter($afterRead['items'], static fn(array $item): bool => $item['id'] === 'order:101:confirmed:paid'))[0] ?? [];
$check('đánh dấu đọc lưu phía server', $marked === 1 && ($order['read'] ?? false) === true);
$check('đánh dấu đọc giảm badge', $afterRead['unread_count'] === $result['unread_count'] - 1);

class FakeCustomerNotificationRewardService extends RewardService
{
    public function __construct() {}
    public function customerFromIdentity(array $identity): ?array
    {
        return ['customer_id' => (string)$identity['customer_id'], 'ma_kh' => 7];
    }
    public function summary(array $identity): array
    {
        return ['code' => 'OK', 'checkin' => ['can_checkin' => false]];
    }
}

$_SESSION = [];
$identity = static fn(): array => ['customer_id' => 'account-7', 'customer_email' => 'customer@example.test', 'role' => 'khach_hang'];
$controller = new CustomerNotificationController($db, $service, new FakeCustomerNotificationRewardService(), $identity);
$list = $controller->listResult();
$check('API danh sách trả hợp đồng 200 và CSRF', $list['status'] === 200 && is_array($list['body']['items']) && preg_match('/^[a-f0-9]{64}$/', $list['body']['csrf']) === 1);
$check('API đọc từ chối GET', $controller->markReadResult('GET', CustomerNotificationCsrf::token(), [])['status'] === 405);
$check('API đọc từ chối CSRF sai', $controller->markReadResult('POST', 'sai', ['ids' => []])['status'] === 403);
$markResult = $controller->markReadResult('POST', CustomerNotificationCsrf::token(), ['ids' => ['review-invite:review-key-1', ['invalid']]]);
$check('API chỉ lưu ID hợp lệ thuộc khách hàng', $markResult['status'] === 200 && $markResult['body']['marked'] === 1);
$guest = new CustomerNotificationController($db, $service, new FakeCustomerNotificationRewardService(), static fn(): array => []);
$check('API danh sách từ chối khách chưa đăng nhập', $guest->listResult()['status'] === 401);

$routes = file_get_contents($root . '/backend/public/index.php');
$check('hai route thông báo đã nối', str_contains($routes, "case 'customer_notifications':") && str_contains($routes, "case 'customer_notifications_read':"));

echo "$pass passed, $fail failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
