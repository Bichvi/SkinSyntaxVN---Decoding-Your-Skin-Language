<?php
// backend/app/models/ProductFavorite.php
declare(strict_types=1);

/**
 * Persistent product favorites keyed to the authenticated account.
 *
 * Favorites are intentionally stored in their own collection so they do not
 * mutate the existing product or customer documents. MongoDB creates the
 * collection on the first successful save; no relational migration is needed.
 */
class ProductFavorite {
    private const COLLECTION = 'product_favorites';
    private $db;

    public static function accountKey(array $user): string {
        $email = trim((string)($user['email'] ?? ''));
        if ($email !== '') {
            return 'email:' . strtolower($email);
        }
        $id = trim((string)($user['id'] ?? $user['ma_nd'] ?? $user['ma_kh'] ?? ''));
        return $id !== '' ? 'user:' . $id : '';
    }

    public function __construct($db) {
        $this->db = $db;
    }

    private function collection() {
        return $this->db->{self::COLLECTION};
    }

    public function idsForAccount(string $accountKey, int $limit = 200): array {
        $accountKey = trim($accountKey);
        if ($accountKey === '') {
            return [];
        }

        $ids = [];
        foreach ($this->collection()->find(
            ['account_key' => $accountKey],
            [
                'sort' => ['saved_at' => -1],
                'limit' => max(1, min(500, $limit)),
                'projection' => ['product_id' => 1],
            ]
        ) as $row) {
            $id = trim((string)($row['product_id'] ?? ''));
            if ($id !== '' && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    public function contains(string $accountKey, string $productId): bool {
        return $accountKey !== '' && $productId !== '' && $this->collection()->findOne(
            ['account_key' => $accountKey, 'product_id' => $productId],
            ['projection' => ['_id' => 1]]
        ) !== null;
    }

    /** @return array{favorite: bool, product_id: string} */
    public function toggle(string $accountKey, string $productId): array {
        $accountKey = trim($accountKey);
        $productId = trim($productId);
        if ($accountKey === '' || $productId === '') {
            throw new InvalidArgumentException('Thiếu thông tin tài khoản hoặc sản phẩm.');
        }

        $collection = $this->collection();
        $filter = ['account_key' => $accountKey, 'product_id' => $productId];
        $existing = $collection->findOne($filter, ['projection' => ['_id' => 1]]);
        if ($existing !== null) {
            $collection->deleteOne($filter);
            return ['favorite' => false, 'product_id' => $productId];
        }

        try {
            $collection->insertOne([
                'account_key' => $accountKey,
                'product_id' => $productId,
                'saved_at' => new \MongoDB\BSON\UTCDateTime(),
            ]);
        } catch (Throwable $e) {
            // A concurrent double click can race the unique index. Treat an
            // already-created row as saved instead of reporting a false error.
            $existingAfterRace = $collection->findOne($filter, ['projection' => ['_id' => 1]]);
            if ($existingAfterRace === null) {
                throw $e;
            }
        }

        return ['favorite' => true, 'product_id' => $productId];
    }
}
