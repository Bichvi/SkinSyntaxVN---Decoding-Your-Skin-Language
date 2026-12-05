<?php
declare(strict_types=1);
require_once __DIR__ . '/AccountAccess.php';

/** Own-account settings only. This service never writes roles, contacts or status. */
final class StaffAccount
{
    public function __construct(private $db) {}

    public function current(array $user): ?array
    {
        $id = (int)($user['ma_nv'] ?? 0);
        if ($id <= 0) return null;
        $row = $this->db->nhan_vien->findOne(['ma_nv' => $id]);
        $row = $row ? (array)$row : null;
        return $row && AccountAccess::allowed($row)
            && strcasecmp((string)($row['email'] ?? ''), (string)($user['email'] ?? '')) === 0 ? $row : null;
    }

    public function changePassword(array $user, string $current, string $next): array
    {
        $row = $this->current($user);
        if (!$row || !password_verify($current, (string)($row['mat_khau'] ?? ''))) {
            return ['ok' => false, 'message' => 'Mật khẩu hiện tại không đúng.'];
        }
        return $this->savePassword($row, $next);
    }

    public static function validPassword(string $password): bool
    {
        return strlen($password) >= 10 && strlen($password) <= 72;
    }

    private function savePassword(array $row, string $next): array
    {
        if (!self::validPassword($next)) return ['ok' => false, 'message' => 'Mật khẩu mới cần từ 10 đến 72 ký tự.'];
        $version = AccountAccess::version($row);
        if (!AccountAccess::allowed($row) || $version >= PHP_INT_MAX) return ['ok' => false, 'message' => 'Tài khoản không khả dụng.'];
        $filter = ['_id' => $row['_id'], 'mat_khau' => $row['mat_khau'],
            'auth_version' => $row['auth_version'] ?? ['$exists' => false]];
        $result = $this->db->nhan_vien->updateOne($filter, ['$set' => [
            'mat_khau' => password_hash($next, PASSWORD_BCRYPT), 'auth_version' => $version + 1,
            'auth_changed_at' => new \MongoDB\BSON\UTCDateTime(),
        ]]);
        return $result->getMatchedCount() === 1
            ? ['ok' => true, 'message' => 'Đã đổi mật khẩu. Vui lòng đăng nhập lại.', 'redirect' => BASE_URL . '/index.php?auth=login']
            : ['ok' => false, 'message' => 'Thông tin tài khoản vừa thay đổi. Vui lòng thử lại.'];
    }

    public function createResetToken(array $row): ?string
    {
        if (!AccountAccess::allowed($row) || !isset($row['_id'])) return null;
        $token = bin2hex(random_bytes(32));
        $email = (string)$row['email'];
        $this->db->password_reset_tokens->deleteMany(['email' => new \MongoDB\BSON\Regex('^' . preg_quote($email, '/') . '$', 'i')]);
        $last = $this->db->password_reset_tokens->findOne([], ['sort' => ['id' => -1]]);
        $result = $this->db->password_reset_tokens->insertOne([
            'id' => (int)($last['id'] ?? 0) + 1, 'email' => $email, 'account_collection' => 'nhan_vien',
            'account_id' => $row['_id'], 'auth_version' => AccountAccess::version($row),
            'token_hash' => hash('sha256', $token), 'used_at' => null,
            'expires_at' => new \MongoDB\BSON\UTCDateTime((time() + 1800) * 1000),
            'created_at' => new \MongoDB\BSON\UTCDateTime(),
        ]);
        return $result->getInsertedCount() === 1 ? $token : null;
    }

    /** Token is atomically consumed by NguoiDung before this method is called. */
    public function resetPassword(array $token, string $next): array
    {
        $row = ($token['account_collection'] ?? '') === 'nhan_vien' && isset($token['account_id'])
            ? $this->db->nhan_vien->findOne(['_id' => $token['account_id']]) : null;
        if (!$row || !AccountAccess::allowed((array)$row)
            || AccountAccess::version((array)$row) !== ($token['auth_version'] ?? -1)
            || strcasecmp((string)$row['email'], (string)($token['email'] ?? '')) !== 0) {
            return ['ok' => false, 'message' => 'Liên kết không còn hợp lệ. Vui lòng yêu cầu lại hoặc liên hệ quản lý.'];
        }
        return $this->savePassword((array)$row, $next);
    }
}
