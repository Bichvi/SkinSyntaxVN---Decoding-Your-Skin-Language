<?php
// Trang admin quản lý luật xung đột thành phần (cảnh báo giỏ hàng).
//   admin_conflict_rules      GET   Trang danh sách + form
//   admin_conflict_rules_api  POST  JSON {op: create|update|delete, ...}; chuyển nguyên status + body từ AI service
// Chỉ admin; POST bắt buộc CSRF (TagCuration). Token nội bộ chỉ nằm ở server (ConflictRuleClient).

require_once __DIR__ . '/../models/QuanTri.php';
require_once __DIR__ . '/../services/ConflictRuleClient.php';
require_once __DIR__ . '/../services/TagCuration.php';

class AdminConflictRuleController
{
    public const OPS = ['create', 'update', 'delete'];
    private const RULE_FIELDS = ['rule_id', 'a', 'b', 'severity', 'timing', 'evidence', 'advice_vi', 'source', 'enabled'];

    private $pdo;
    private $client;
    /** @var callable|null */
    private $inputReader;

    public function __construct($pdo = null, $client = null, ?callable $inputReader = null)
    {
        global $db;
        $this->pdo = $db ?? (is_object($pdo) && method_exists($pdo, 'raw') ? $pdo->raw() : $pdo);
        $this->client = $client;
        $this->inputReader = $inputReader;
    }

    private function client()
    {
        return $this->client ?? ($this->client = ConflictRuleClient::fromEnv());
    }

    private function requireAdmin(): void
    {
        if (!is_logged_in()) {
            set_flash('error', 'Vui lòng đăng nhập để truy cập khu vực quản trị.');
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }
        if (current_role() !== 'admin') {
            http_response_code(403);
            $this->render('403', ['pageTitle' => 'Không có quyền truy cập']);
            exit;
        }
    }

    private function render(string $view, array $data = []): void
    {
        try {
            $data['notificationCenter'] = $data['notificationCenter'] ?? (new QuanTri($this->pdo))->getNotificationCenterData();
        } catch (Throwable $e) {
            $data['notificationCenter'] = [];
        }
        extract($data);
        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        require $viewDir . '/admin/layouts/header.php';
        require $viewDir . '/admin/' . $view . '.php';
        require $viewDir . '/admin/layouts/footer.php';
    }

    public function index(): void
    {
        $this->requireAdmin();
        $client = $this->client();
        $res = $client ? $client->list() : ['status' => 0, 'body' => []];
        $data = ($res['status'] === 200 && is_array($res['body'])) ? $res['body'] : null;
        $this->render('conflict_rules', [
            'pageTitle' => 'Xung đột thành phần',
            'rulesData' => $data,
            'csrfToken' => TagCuration::csrfToken($_SESSION),
        ]);
    }

    /** Điểm vào HTTP của route admin_conflict_rules_api. */
    public function api(): void
    {
        $res = $this->handleApi();
        http_response_code($res['status']);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($res['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Logic thuần (không echo/exit) để test. @return array{status:int, body:array} */
    public function handleApi(): array
    {
        if (!is_logged_in() || current_role() !== 'admin') {
            return ['status' => 403, 'body' => ['error' => 'forbidden']];
        }
        if (!$this->csrfOk()) {
            return ['status' => 403, 'body' => ['error' => 'csrf']];
        }
        $in = $this->readInput();
        $op = is_string($in['op'] ?? null) ? $in['op'] : '';
        if (!in_array($op, self::OPS, true)) {
            return ['status' => 400, 'body' => ['error' => 'bad_op']];
        }
        $client = $this->client();
        if (!$client) {
            return ['status' => 503, 'body' => ['error' => 'service_unavailable']];
        }
        $actor = $this->actor();
        $rule = array_intersect_key($in, array_flip(self::RULE_FIELDS));
        $id = is_string($in['rule_id'] ?? null) ? trim($in['rule_id']) : '';
        if ($op === 'create') {
            return $client->create($rule, $actor);
        }
        if ($id === '' || strpos($id, 'custom_') !== 0) {
            return ['status' => 400, 'body' => ['error' => 'bad_rule_id']];
        }
        return $op === 'update' ? $client->update($id, $rule, $actor) : $client->delete($id, $actor);
    }

    private function csrfOk(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return false;
        }
        $in = $this->readInput();
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($in['csrf'] ?? ($_POST['csrf'] ?? ''));
        return TagCuration::csrfValid($_SESSION ?? [], $token);
    }

    private function readInput(): array
    {
        $raw = $this->inputReader ? ($this->inputReader)() : json_decode((string)file_get_contents('php://input'), true);
        return is_array($raw) ? $raw : [];
    }

    private function actor(): string
    {
        $user = current_user() ?? [];
        return mb_substr((string)($user['email'] ?? $user['ma_nv'] ?? $user['id'] ?? 'admin'), 0, 120, 'UTF-8');
    }
}
