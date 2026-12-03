<?php
declare(strict_types=1);

final class AccountAccessDenied extends DomainException
{
    public function __construct() { parent::__construct('Account authentication is no longer valid.', 401); }
}

/** Canonical login identities live in nguoidung/nhan_vien, never khach_hang. */
final class AccountAccess
{
    private const COLLECTIONS = ['nguoidung', 'nhan_vien'];
    private const BLOCKED = ['disabled', 'locked', 'inactive', 'deleted', 'tam_khoa'];

    public function __construct(private $db) {}

    public static function allowed(array $account): bool
    {
        return empty($account['deleted_at']) && !in_array(
            strtolower(trim((string)($account['trang_thai'] ?? 'active'))), self::BLOCKED, true
        ) && self::version($account) >= 0;
    }

    public static function version(array $account): int
    {
        $value = array_key_exists('auth_version', $account) ? $account['auth_version'] : 0;
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) return -1;
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false ? -1 : (int)$value;
    }

    public function accountByEmail(string $collection, string $email): ?array
    {
        $this->checkCollection($collection);
        $email = trim($email);
        if ($email === '') return null;
        return $this->unique($collection, ['email' => new \MongoDB\BSON\Regex('^' . preg_quote($email, '/') . '$', 'i')]);
    }

    public function accountById(string $collection, mixed $id): ?array
    {
        $this->checkCollection($collection);
        if (!(is_string($id) && $id !== '') && !is_int($id) && !($id instanceof \MongoDB\BSON\ObjectId)) {
            throw new AccountAccessDenied();
        }
        if (is_string($id) && preg_match('/^[a-f0-9]{24}$/iD', $id)) {
            return $this->unique($collection, ['$or' => [['_id' => $id], ['_id' => new \MongoDB\BSON\ObjectId($id)]]]);
        }
        return $this->unique($collection, ['_id' => $id]);
    }

    public function contextForAccount(string $collection, array $account): array
    {
        if (!isset($account['_id'])) throw new AccountAccessDenied();
        $reference = $this->reference($collection, $account);
        $fresh = $this->accountForReference($reference);
        if ($fresh === null || !$this->identityAllowed($collection, $fresh)
            || self::version($account) !== self::version($fresh)) throw new AccountAccessDenied();
        return $this->reference($collection, $fresh) + ['auth_version' => self::version($fresh)];
    }

    public function customerAccount(int $customerId): ?array
    {
        if ($customerId <= 0) return null;
        $profile = $this->unique('khach_hang', ['ma_kh' => $customerId]);
        if ($profile === null) return null;
        // Keep the same staff-over-customer precedence as password login.
        $email = (string)($profile['email'] ?? '');
        if ($this->accountByEmail('nhan_vien', $email) !== null) return null;
        return $this->accountByEmail('nguoidung', $email);
    }

    public function contextForCustomer(int $customerId): array
    {
        $account = $this->customerAccount($customerId);
        if ($account === null) throw new AccountAccessDenied();
        return $this->contextForAccount('nguoidung', $account);
    }

    public function validContext(array $context): bool
    {
        return $this->validatedAccount($context) !== null;
    }

    private function validatedAccount(array $context): ?array
    {
        if (!array_key_exists('auth_version', $context) || self::version($context) < 0) return null;
        $account = $this->accountForReference($context);
        if ($account === null || self::version($account) !== self::version($context)
            || !$this->identityAllowed($context['account_collection'], $account)) return null;
        return $account;
    }

    /** No cache: every authenticated request observes the canonical state. */
    public function validateWebSession(array &$session): bool
    {
        if (empty($session['user'])) {
            unset($session['auth_context']);
            return true;
        }
        if (!is_array($session['user'])) return $this->invalidate($session);
        $user = $session['user'];
        if (array_key_exists('auth_context', $session)) {
            if (!is_array($session['auth_context'])) return $this->invalidate($session);
            $context = $session['auth_context'];
            $account = $this->validatedAccount($context);
            if ($account === null) return $this->invalidate($session);
        } else {
            // Legacy sessions remain valid ONLY while the account's version is zero.
            // Never stamp the current version onto an old session after lock/unlock.
            $staff = isset($user['ma_nv']) || str_starts_with((string)($user['id'] ?? ''), 'staff-')
                || in_array(strtolower((string)($user['role'] ?? $user['vai_tro'] ?? '')), ['admin', 'nhanvien', 'staff', 'quantri'], true)
                || in_array((int)($user['ma_vai_tro'] ?? 0), [1, 2], true);
            $collection = $staff ? 'nhan_vien' : 'nguoidung';
            $account = $this->sessionAccount($collection, $user);
            if ($account === null || !$this->identityAllowed($collection, $account) || self::version($account) !== 0) return $this->invalidate($session);
            if ($staff && isset($user['ma_nv']) && (string)$user['ma_nv'] !== (string)($account['ma_nv'] ?? '')) return $this->invalidate($session);
            $context = $this->reference($collection, $account) + ['auth_version' => 0];
        }
        $collection = $context['account_collection'];
        $staffSession = isset($user['ma_nv']) || str_starts_with((string)($user['id'] ?? ''), 'staff-')
            || in_array(strtolower((string)($user['role'] ?? $user['vai_tro'] ?? '')), ['admin','nhanvien','staff','quantri'], true);
        if (($collection === 'nhan_vien') !== $staffSession) return $this->invalidate($session);
        $identity = $this->sessionAccount($collection, $user);
        if ($identity === null || $this->reference($collection, $identity) !== $this->reference($collection, $account)) {
            return $this->invalidate($session);
        }
        if (strcasecmp(trim((string)($user['email'] ?? '')), trim((string)($account['email'] ?? ''))) !== 0) {
            return $this->invalidate($session);
        }
        $session['auth_context'] = $context;
        return true;
    }

    public static function enforceWebRequest($db): void
    {
        if (empty($_SESSION['user'])) return;
        try {
            (new self($db))->validateWebSession($_SESSION);
        } catch (AccountAccessDenied $error) {
            $_SESSION = [];
        } catch (Throwable $error) {
            // A DB outage must not grant access or permanently log out healthy users.
            $requestId = bin2hex(random_bytes(8));
            // No exception message, URL query, identity, cookie or connection string.
            error_log(json_encode(['event'=>'authentication_unavailable','request_id'=>$requestId,
                'error_class'=>get_class($error),'error_code'=>(int)$error->getCode(),
                'route'=>substr(preg_replace('/[^a-zA-Z0-9_]/','',(string)($_GET['r']??'home')),0,60)]));
            http_response_code(503);
            header('X-SS-Failure: authentication-unavailable');
            header('X-Request-ID: ' . $requestId);
            header('Cache-Control: no-store');
            header('Retry-After: 5');
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'code' => 'authentication_unavailable', 'message' => 'Chưa thể kiểm tra phiên đăng nhập. Vui lòng thử lại.']);
            exit;
        }
    }

    public function assertDelegatedClaims(array $claims): void
    {
        $email = (string)($claims['em'] ?? '');
        if (isset($claims['auth_context'])) {
            $context = $claims['auth_context'];
            $account = is_array($context) ? $this->validatedAccount($context) : null;
        } else {
            $staff = $this->accountByEmail('nhan_vien', $email);
            $customer = $this->accountByEmail('nguoidung', $email);
            if ($staff !== null && $customer !== null) throw new AccountAccessDenied();
            $account = $staff ?? $customer;
            if ($account === null || self::version($account) !== 0 || !self::allowed($account)) throw new AccountAccessDenied();
        }
        if ($account === null || $email === '' || strcasecmp($email, (string)($account['email'] ?? '')) !== 0) throw new AccountAccessDenied();
    }

    /** Operator API, not an HTTP endpoint. Optional run guard is also part of the CAS filter. */
    public function changeStatus(string $collection, mixed $id, string $status, ?string $expectedAcceptanceRun = null, ?int $expectedVersion = null): array
    {
        $this->checkCollection($collection);
        if (!in_array($status, ['active', 'disabled', 'locked', 'inactive'], true)) throw new InvalidArgumentException('Invalid account status.');
        $account = $this->accountById($collection, $id);
        if ($account === null || self::version($account) < 0 || self::version($account) === PHP_INT_MAX) throw new AccountAccessDenied();
        if ($expectedVersion !== null && self::version($account) !== $expectedVersion) throw new RuntimeException('Account state changed concurrently.');
        $filter = ['_id' => $account['_id']];
        if ($expectedAcceptanceRun !== null || isset($account['acceptance_run'])) {
            if ($expectedAcceptanceRun === null) throw new AccountAccessDenied();
            if ($expectedAcceptanceRun === '' || ($account['is_test_account'] ?? false) !== true
                || ($account['acceptance_run'] ?? null) !== $expectedAcceptanceRun) throw new AccountAccessDenied();
            $filter += ['is_test_account' => true, 'acceptance_run' => $expectedAcceptanceRun];
        }
        if (!empty($account['deleted_at']) || strtolower(trim((string)($account['trang_thai'] ?? ''))) === 'deleted') throw new AccountAccessDenied();
        $filter['auth_version'] = array_key_exists('auth_version', $account) ? $account['auth_version'] : ['$exists' => false];
        $version = self::version($account) + 1;
        $now = new \MongoDB\BSON\UTCDateTime();
        $result = $this->db->{$collection}->updateOne($filter, [
            '$set' => ['trang_thai' => $status, 'auth_version' => $version, 'auth_changed_at' => $now, 'updated_at' => $now],
        ]);
        if ($result->getMatchedCount() !== 1) throw new RuntimeException('Account state changed concurrently.');
        // Version changed atomically BEFORE revocation; even a failed cleanup cannot
        // authenticate an old token or revive it when the account is unlocked.
        try {
            $count = $collection === 'nguoidung' ? $this->revokeMobileSessions($account, $version, $expectedAcceptanceRun) : 0;
            return ['auth_version' => $version, 'status' => $status, 'revocation_complete' => true, 'revoked_count' => $count];
        } catch (Throwable $error) {
            return ['auth_version' => $version, 'status' => $status, 'revocation_complete' => false, 'revoked_count' => null];
        }
    }

    public function revokeMobileSessions(array $account, ?int $beforeVersion = null, ?string $expectedAcceptanceRun = null): int
    {
        if (!isset($account['_id'])) throw new AccountAccessDenied();
        $reference = $this->reference('nguoidung', $account);
        $fresh = $this->accountForReference($reference);
        if ($fresh === null) throw new AccountAccessDenied();
        if ($expectedAcceptanceRun !== null || isset($account['acceptance_run']) || isset($fresh['acceptance_run'])) {
            if ($expectedAcceptanceRun === null || $expectedAcceptanceRun === ''
                || ($fresh['is_test_account'] ?? false) !== true
                || ($fresh['acceptance_run'] ?? null) !== $expectedAcceptanceRun) throw new AccountAccessDenied();
        }
        $emailOwner = $this->accountByEmail('nguoidung', (string)($fresh['email'] ?? ''));
        if (!$emailOwner || $this->reference('nguoidung', $emailOwner) !== $reference) throw new AccountAccessDenied();
        $ids = [];
        foreach ($this->db->khach_hang->find(['email' => new \MongoDB\BSON\Regex('^' . preg_quote((string)$fresh['email'], '/') . '$', 'i')]) as $profile) {
            $customerId = (int)($profile['ma_kh'] ?? 0);
            if ($customerId > 0) {
                $owner = $this->unique('khach_hang', ['ma_kh' => $customerId]);
                if (!$owner || strcasecmp((string)($owner['email'] ?? ''), $fresh['email']) !== 0) {
                    throw new RuntimeException('Ambiguous customer identity.');
                }
                $ids[] = $customerId;
            }
        }
        $canonical = $reference;
        if ($beforeVersion !== null) $canonical['auth_version'] = ['$lt' => $beforeVersion];
        $conditions = [$canonical];
        if ($ids) $conditions[] = ['account_id' => ['$exists' => false], 'customer_id' => ['$in' => array_values(array_unique($ids))]];
        $result = $this->db->mobile_sessions->updateMany([
            'revoked_at' => ['$exists' => false], '$or' => $conditions,
        ], ['$set' => ['revoked_at' => new \MongoDB\BSON\UTCDateTime()]]);
        return $result->getMatchedCount();
    }

    private function reference(string $collection, array $account): array
    {
        $this->checkCollection($collection);
        $id = $account['_id'] ?? null;
        if ($id instanceof \MongoDB\BSON\ObjectId) $type = 'objectid';
        elseif (is_int($id)) $type = 'int';
        elseif (is_string($id) && $id !== '') $type = 'string';
        else throw new AccountAccessDenied();
        return ['account_collection' => $collection, 'account_id' => (string)$id, 'account_id_type' => $type];
    }

    private function accountForReference(array $context): ?array
    {
        $collection = $context['account_collection'] ?? '';
        if (!in_array($collection, self::COLLECTIONS, true) || !is_string($context['account_id'] ?? null)) return null;
        $id = $context['account_id'];
        if (($context['account_id_type'] ?? '') === 'objectid' && preg_match('/^[a-f0-9]{24}$/iD', $id)) $id = new \MongoDB\BSON\ObjectId($id);
        elseif (($context['account_id_type'] ?? '') === 'int' && ctype_digit($id)) $id = (int)$id;
        elseif (($context['account_id_type'] ?? '') !== 'string' || $id === '') return null;
        return $this->unique($collection, ['_id' => $id]);
    }

    private function unique(string $collection, array $filter): ?array
    {
        $rows = iterator_to_array($this->db->{$collection}->find($filter, ['limit' => 2]), false);
        if (count($rows) > 1) throw new AccountAccessDenied();
        return count($rows) === 1 ? (array)$rows[0] : null;
    }

    private function checkCollection(string $collection): void
    {
        if (!in_array($collection, self::COLLECTIONS, true)) throw new InvalidArgumentException('Not a login account collection.');
    }

    private function identityAllowed(string $collection, array $account): bool
    {
        // Linked social identities cannot bypass password login's staff precedence.
        return self::allowed($account) && ($collection !== 'nguoidung'
            || $this->accountByEmail('nhan_vien', (string)($account['email'] ?? '')) === null);
    }

    private function sessionAccount(string $collection, array $user): ?array
    {
        $id = $user['id'] ?? null;
        $email = $user['email'] ?? null;
        if ((!is_string($id) && !is_int($id)) || !is_string($email) || trim($email) === ''
            || (string)$id === '' || strlen((string)$id) > 128 || preg_match('/[\x00-\x20]/', (string)$id)) return null;
        if ($collection === 'nhan_vien') {
            if (!preg_match('/^staff-([1-9][0-9]*)$/D', (string)$id, $match)
                || (isset($user['ma_nv']) && (string)$user['ma_nv'] !== $match[1])) return null;
            $number = filter_var($match[1], FILTER_VALIDATE_INT);
            if ($number === false) return null;
            $account = $this->unique($collection, ['ma_nv' => $number]);
        } else {
            $conditions = [['id' => $id], ['_id' => $id]];
            if (preg_match('/^[1-9][0-9]*$/D', (string)$id)) {
                $number = filter_var($id, FILTER_VALIDATE_INT);
                if ($number !== false) $conditions[] = ['id' => is_int($id) ? (string)$id : $number];
            }
            if (is_string($id) && preg_match('/^[a-f0-9]{24}$/iD', $id)) {
                $conditions[] = ['_id' => new \MongoDB\BSON\ObjectId($id)];
            }
            $account = $this->unique($collection, ['$or' => $conditions]);
            if ($account !== null) {
                $issuedId = $account['id'] ?? (string)$account['_id'];
                if ((!is_int($issuedId) && !is_string($issuedId)) || (string)$issuedId !== (string)$id) return null;
            }
        }
        if ($account === null || strcasecmp(trim($email), trim((string)($account['email'] ?? ''))) !== 0) return null;
        $emailAccount = $this->accountByEmail($collection, $email);
        return $emailAccount !== null && $this->reference($collection, $emailAccount) === $this->reference($collection, $account) ? $account : null;
    }

    private function invalidate(array &$session): bool
    {
        $session = [];
        return false;
    }
}
