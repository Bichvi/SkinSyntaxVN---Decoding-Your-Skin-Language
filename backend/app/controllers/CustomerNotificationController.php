<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/CustomerNotificationCsrf.php';
require_once __DIR__ . '/../services/CustomerNotificationService.php';
require_once __DIR__ . '/../services/RewardService.php';

final class CustomerNotificationController
{
    private CustomerNotificationService $notifications;
    private RewardService $rewards;
    /** @var callable */
    private $identity;

    public function __construct($db, ?CustomerNotificationService $notifications = null, ?RewardService $rewards = null, ?callable $identity = null)
    {
        $this->notifications = $notifications ?? new CustomerNotificationService($db);
        $this->rewards = $rewards ?? new RewardService($db);
        $this->identity = $identity ?? static function (): array {
            $user = function_exists('current_user') ? (array)(current_user() ?? []) : (array)($_SESSION['user'] ?? []);
            return [
                'customer_id' => (string)($user['id'] ?? $user['ma_kh'] ?? $user['email'] ?? ''),
                'customer_email' => (string)($user['email'] ?? ''),
                'role' => function_exists('current_role') ? current_role() : (string)($user['role'] ?? ''),
            ];
        };
    }

    public function listResult(): array
    {
        $context = $this->customerContext();
        if (isset($context['error'])) {
            return $context['error'];
        }
        $data = $this->notifications->listForCustomer($context['account_id'], $context['ma_kh'], $context['can_checkin']);
        return ['status' => 200, 'body' => array_merge(['ok' => true, 'csrf' => CustomerNotificationCsrf::token()], $data)];
    }

    public function markReadResult(string $method, ?string $csrf, array $input): array
    {
        if (strtoupper($method) !== 'POST') {
            return $this->fail(405, 'METHOD_NOT_ALLOWED', 'Phương thức không được hỗ trợ.');
        }
        if (!CustomerNotificationCsrf::valid($csrf)) {
            return $this->fail(403, 'CSRF_INVALID', 'Phiên làm việc không hợp lệ, vui lòng tải lại trang.');
        }
        $context = $this->customerContext();
        if (isset($context['error'])) {
            return $context['error'];
        }

        $current = $this->notifications->listForCustomer($context['account_id'], $context['ma_kh'], $context['can_checkin']);
        $allowed = array_fill_keys(array_column($current['items'], 'id'), true);
        $requested = !empty($input['all'])
            ? array_keys($allowed)
            : (is_array($input['ids'] ?? null) ? $input['ids'] : []);
        $ids = array_values(array_filter(
            array_map(static fn($id): string => is_scalar($id) ? trim((string)$id) : '', $requested),
            static fn(string $id): bool => isset($allowed[$id])
        ));
        $marked = $this->notifications->markRead($context['account_id'], $ids);
        $fresh = $this->notifications->listForCustomer($context['account_id'], $context['ma_kh'], $context['can_checkin']);
        return ['status' => 200, 'body' => [
            'ok' => true,
            'marked' => $marked,
            'unread_count' => $fresh['unread_count'],
            'csrf' => CustomerNotificationCsrf::token(),
        ]];
    }

    public function list(): void
    {
        $this->emit($this->listResult());
    }

    public function markRead(): void
    {
        $input = $_POST;
        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $input = array_merge($input, $decoded);
            }
        }
        $this->emit($this->markReadResult(
            (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null,
            is_array($input) ? $input : []
        ));
    }

    private function customerContext(): array
    {
        $identity = ($this->identity)();
        if (!is_array($identity) || trim((string)($identity['customer_id'] ?? '')) === '') {
            return ['error' => $this->fail(401, 'LOGIN_REQUIRED', 'Vui lòng đăng nhập để xem thông báo.')];
        }
        $role = trim((string)($identity['role'] ?? ''));
        if ($role !== '' && $role !== 'khach_hang') {
            return ['error' => $this->fail(403, 'FORBIDDEN', 'Tài khoản không có quyền xem trung tâm thông báo khách hàng.')];
        }
        $customer = $this->rewards->customerFromIdentity($identity);
        if ($customer === null) {
            return ['error' => $this->fail(404, 'NO_CUSTOMER_PROFILE', 'Không tìm thấy hồ sơ khách hàng.')];
        }
        $summary = $this->rewards->summary($identity);
        return [
            'account_id' => (string)$customer['customer_id'],
            'ma_kh' => (int)$customer['ma_kh'],
            'can_checkin' => !empty($summary['checkin']['can_checkin']),
        ];
    }

    private function fail(int $status, string $code, string $message): array
    {
        return ['status' => $status, 'body' => ['ok' => false, 'code' => $code, 'message' => $message]];
    }

    private function emit(array $response): void
    {
        http_response_code((int)$response['status']);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        echo json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
