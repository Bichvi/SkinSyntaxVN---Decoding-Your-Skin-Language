<?php
declare(strict_types=1);

require_once __DIR__ . '/AccountAccess.php';

/** Opaque mobile bearer sessions. Only a SHA-256 digest is persisted. */
final class MobileSessionStore
{
    public const TTL_SECONDS = 2592000; // 30 days
    private $sessions;
    private AccountAccess $access;

    public function __construct($db)
    {
        $this->sessions = $db->mobile_sessions;
        $this->access = new AccountAccess($db);
    }

    /** @return array{token:string,expires_at:int} */
    public function issue(int $customerId, ?array $authenticatedContext = null): array
    {
        if ($customerId <= 0) {
            throw new InvalidArgumentException('Customer id is required.');
        }

        $context = $this->access->contextForCustomer($customerId);
        if ($authenticatedContext !== null && $authenticatedContext !== $context) {
            throw new AccountAccessDenied();
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $expiresAt = time() + self::TTL_SECONDS;
        $this->sessions->insertOne($context + [
            'customer_id' => $customerId,
            'token_hash' => hash('sha256', $token),
            'created_at' => new \MongoDB\BSON\UTCDateTime(),
            'expires_at' => new \MongoDB\BSON\UTCDateTime($expiresAt * 1000),
        ]);

        // Recheck the exact bearer and profile mapping in case a lock, revoke,
        // or account reassignment overlapped insertion.
        if ($this->customerIdForToken($token) !== $customerId) {
            $this->revoke($token);
            throw new AccountAccessDenied();
        }

        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    public function customerIdForToken(string $token): ?int
    {
        if (!preg_match('/^[A-Za-z0-9_-]{40,64}$/D', $token)) {
            return null;
        }

        $row = $this->sessions->findOne([
            'token_hash' => hash('sha256', $token),
            'revoked_at' => ['$exists' => false],
        ]);
        if ($row === null) {
            return null;
        }

        $row = (array)$row;
        $expiresAt = $row['expires_at'] ?? null;
        if ($expiresAt instanceof \MongoDB\BSON\UTCDateTime) {
            $expiry = $expiresAt->toDateTime()->getTimestamp();
        } elseif (is_numeric($expiresAt)) {
            $expiry = (int)$expiresAt;
        } else {
            return null;
        }

        $customerId = (int)($row['customer_id'] ?? 0);
        if ($expiry <= time() || $customerId <= 0) return null;
        try {
            $current = $this->access->contextForCustomer($customerId);
        } catch (AccountAccessDenied $error) {
            return null;
        }
        $identityFields = ['account_collection', 'account_id', 'account_id_type', 'auth_version'];
        if (array_intersect($identityFields, array_keys($row))) {
            foreach ($identityFields as $key) {
                if (!array_key_exists($key, $row) || $row[$key] !== $current[$key]) return null;
            }
        } elseif ($current['auth_version'] !== 0) {
            return null;
        }
        return $customerId;
    }

    public function revoke(string $token): bool
    {
        if (!preg_match('/^[A-Za-z0-9_-]{40,64}$/D', $token)) {
            return false;
        }

        $filter = ['token_hash' => hash('sha256', $token)];
        $this->sessions->updateOne(
            $filter + ['revoked_at' => ['$exists' => false]],
            ['$set' => ['revoked_at' => new \MongoDB\BSON\UTCDateTime()]]
        );

        return $this->sessions->findOne($filter) !== null;
    }

    /** Soft revocation for exactly one canonical nguoidung ID, including legacy rows. */
    public function revokeForAccountId(mixed $accountId, ?string $expectedAcceptanceRun = null): int
    {
        $account = $this->access->accountById('nguoidung', $accountId);
        if ($account === null) throw new AccountAccessDenied();
        return $this->access->revokeMobileSessions($account, null, $expectedAcceptanceRun);
    }
}
