<?php
declare(strict_types=1);

/**
 * Kho deal livestream mascot Syna (collection ai_live_deals).
 * validateConfig() và counts() là logic thuần, dùng được khi $db = null.
 */
final class MascotDeal
{
    public const COLLECTION = 'ai_live_deals';

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function ensureIndexes(): void
    {
        $this->db->{self::COLLECTION}->createIndex(
            ['campaign_id' => 1, 'product_id' => 1],
            ['unique' => true, 'name' => 'uniq_campaign_product']
        );
    }

    /**
     * @return array{ok:bool,errors:string[],warnings:string[],value:array}
     */
    public function validateConfig(array $input, int $giaBan, int $sold, int $held, ?int $stock = null): array
    {
        $errors = [];
        $warnings = [];

        $giaLive = self::intOrNull($input['gia_live'] ?? null);
        $soSuat = self::intOrNull($input['so_suat'] ?? null);
        $gioiHan = array_key_exists('gioi_han_moi_khach', $input) && $input['gioi_han_moi_khach'] !== '' && $input['gioi_han_moi_khach'] !== null
            ? self::intOrNull($input['gioi_han_moi_khach'])
            : 2;
        $soPhutMo = self::intOrNull($input['so_phut_mo'] ?? null);
        $active = filter_var($input['active'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;

        if ($giaLive === null || $giaLive <= 0) {
            $errors[] = 'Giá live phải lớn hơn 0.';
        } elseif ($giaLive >= $giaBan) {
            $errors[] = 'Giá live phải thấp hơn giá bán hiện tại.';
        }

        if ($soSuat === null || $soSuat < 1) {
            $errors[] = 'Số suất phải từ 1 trở lên.';
        } elseif ($soSuat < $sold + $held) {
            $errors[] = 'Số suất không được thấp hơn số đã bán và đang giữ (' . ($sold + $held) . ').';
        }

        if ($gioiHan === null || $gioiHan < 1) {
            $errors[] = 'Giới hạn mỗi khách phải từ 1 trở lên.';
        } elseif ($soSuat !== null && $soSuat >= 1 && $gioiHan > $soSuat) {
            $errors[] = 'Giới hạn mỗi khách không được lớn hơn số suất.';
        }

        if ($soPhutMo === null || $soPhutMo < 1 || $soPhutMo > 240) {
            $errors[] = 'Số phút mở deal phải từ 1 đến 240.';
        }

        if ($stock !== null && $soSuat !== null && $soSuat > $stock) {
            $warnings[] = 'Số suất lớn hơn tồn kho hiện tại (' . $stock . ').';
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'warnings' => $warnings,
            'value' => [
                'gia_live' => $giaLive ?? 0,
                'so_suat' => $soSuat ?? 0,
                'gioi_han_moi_khach' => $gioiHan ?? 0,
                'so_phut_mo' => $soPhutMo ?? 0,
                'active' => (bool) $active,
            ],
        ];
    }

    /**
     * Upsert cấu hình; không đụng sold, sold_by, holds.
     */
    public function saveConfig(string $campaignId, string $productId, array $value, string $adminId): bool
    {
        $result = $this->db->{self::COLLECTION}->updateOne(
            ['campaign_id' => $campaignId, 'product_id' => $productId],
            [
                '$set' => [
                    'gia_live' => (int) $value['gia_live'],
                    'so_suat' => (int) $value['so_suat'],
                    'gioi_han_moi_khach' => (int) $value['gioi_han_moi_khach'],
                    'so_phut_mo' => (int) $value['so_phut_mo'],
                    'active' => (bool) ($value['active'] ?? true),
                    'updated_at' => new MongoDB\BSON\UTCDateTime(),
                    'updated_by' => $adminId,
                ],
                '$setOnInsert' => [
                    'campaign_id' => $campaignId,
                    'product_id' => $productId,
                    'sold' => 0,
                    'sold_by' => new stdClass(),
                    'holds' => [],
                ],
            ],
            ['upsert' => true]
        );

        return $result->getMatchedCount() > 0 || $result->getUpsertedCount() > 0;
    }

    /**
     * @return array<string,array> product_id => deal doc (mảng thuần)
     */
    public function forCampaign(string $campaignId): array
    {
        $out = [];
        foreach ($this->db->{self::COLLECTION}->find(['campaign_id' => $campaignId]) as $doc) {
            $arr = self::toPlain($doc);
            $out[(string) ($arr['product_id'] ?? '')] = $arr;
        }
        return $out;
    }

    /**
     * @return array{sold:int,held:int,remaining:int}
     */
    public function counts(array $deal, int $now): array
    {
        $sold = (int) ($deal['sold'] ?? 0);
        $held = 0;
        foreach ((array) ($deal['holds'] ?? []) as $hold) {
            $hold = (array) $hold;
            if (($hold['order_id'] ?? null) !== null) {
                continue;
            }
            if (!empty($hold['released'])) {
                continue;
            }
            if (self::toTimestamp($hold['expires_at'] ?? 0) <= $now) {
                continue;
            }
            $held += (int) ($hold['qty'] ?? 0);
        }
        $remaining = max(0, (int) ($deal['so_suat'] ?? 0) - $sold - $held);

        return ['sold' => $sold, 'held' => $held, 'remaining' => $remaining];
    }

    private static function intOrNull($v): ?int
    {
        if (is_int($v)) {
            return $v;
        }
        if (is_float($v) && floor($v) === $v) {
            return (int) $v;
        }
        if (is_string($v) && preg_match('/^\s*-?\d+\s*$/', $v)) {
            return (int) trim($v);
        }
        return null;
    }

    private static function toTimestamp($v): int
    {
        if ($v instanceof MongoDB\BSON\UTCDateTime) {
            return intdiv((int) (string) $v, 1000);
        }
        return (int) $v;
    }

    private static function toPlain($v)
    {
        if ($v instanceof MongoDB\Model\BSONDocument || $v instanceof MongoDB\Model\BSONArray) {
            $v = $v->getArrayCopy();
        } elseif (is_object($v) && !($v instanceof MongoDB\BSON\UTCDateTime) && !($v instanceof MongoDB\BSON\ObjectId)) {
            $v = (array) $v;
        }
        if (is_array($v)) {
            foreach ($v as $k => $item) {
                $v[$k] = self::toPlain($item);
            }
        }
        return $v;
    }
}
