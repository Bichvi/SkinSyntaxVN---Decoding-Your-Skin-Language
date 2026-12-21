<?php
declare(strict_types=1);

/**
 * Phiên Syna chạy lại từ bản ghi của một campaign đã kết thúc (collection ai_live_reruns).
 * Các hàm static là logic thuần; phần còn lại cần $db có thuộc tính ai_live_reruns.
 */
class SynaRerun
{
    public const COLLECTION = 'ai_live_reruns';
    public const MIN_SECONDS = 60;
    public const MAX_SECONDS = 43200;
    public const DEFAULT_SECONDS = 1800;

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public static function rerunLength(int $startedTs, int $endsTs): int
    {
        $len = $endsTs - $startedTs;
        if ($len <= 0) {
            return self::DEFAULT_SECONDS;
        }
        return max(self::MIN_SECONDS, min(self::MAX_SECONDS, $len));
    }

    public static function isEligible(array $campaign): bool
    {
        $platforms = $campaign['platforms'] ?? [];
        if (!is_array($platforms) || !in_array('internal', $platforms, true)) {
            return false;
        }
        if (!in_array($campaign['status'] ?? '', ['COMPLETED', 'PARTIAL_FAILURE'], true)) {
            return false;
        }
        $url = $campaign['replay']['video_url'] ?? '';
        return is_string($url) && trim($url) !== '';
    }

    public static function isActive(array $rerun, int $now): bool
    {
        return (int)($rerun['started_at_ts'] ?? 0) <= $now && $now < (int)($rerun['ends_at_ts'] ?? 0);
    }

    public static function liveView(array $rerun, array $base): array
    {
        $view = $base;
        $view['started_at_ts'] = (int)($rerun['started_at_ts'] ?? 0);
        $view['ends_at_ts'] = (int)($rerun['ends_at_ts'] ?? 0);
        $view['duration_seconds'] = (float)($rerun['duration_seconds'] ?? 0);
        $view['status'] = 'LIVE';
        $view['video_url'] = (string)($rerun['video_url'] ?? '');
        $view['rerun_id'] = (string)($rerun['id'] ?? '');
        return $view;
    }

    public function ensureIndexes(): void
    {
        $this->db->{self::COLLECTION}->createIndex(['ends_at' => -1], ['name' => 'idx_ends_at']);
    }

    public function active(int $now, string $campaignId = ''): ?array
    {
        $at = self::utc($now);
        $filter = ['started_at' => ['$lte' => $at], 'ends_at' => ['$gt' => $at]];
        if ($campaignId !== '') {
            $filter['campaign_id'] = $campaignId;
        }
        $doc = $this->db->{self::COLLECTION}->findOne($filter, ['sort' => ['started_at' => -1]]);
        if ($doc === null) {
            return null;
        }
        $doc = self::toArray($doc);
        return [
            'id' => (string)($doc['_id'] ?? ''),
            'campaign_id' => (string)($doc['campaign_id'] ?? ''),
            'video_url' => (string)($doc['video_url'] ?? ''),
            'duration_seconds' => (float)($doc['duration_seconds'] ?? 0),
            'started_at_ts' => self::seconds($doc['started_at'] ?? null),
            'ends_at_ts' => self::seconds($doc['ends_at'] ?? null),
        ];
    }

    public function start(array $campaign, string $adminId, int $now): array
    {
        $length = self::rerunLength((int)($campaign['started_at_ts'] ?? 0), (int)($campaign['ends_at_ts'] ?? 0));
        $duration = (float)($campaign['replay']['duration'] ?? 0);
        if ($duration <= 0) {
            $duration = (float)($campaign['duration_seconds'] ?? 0);
        }
        $videoUrl = (string)($campaign['replay']['video_url'] ?? '');
        $campaignId = (string)($campaign['id'] ?? '');

        $result = $this->db->{self::COLLECTION}->insertOne([
            'campaign_id' => $campaignId,
            'video_url' => $videoUrl,
            'duration_seconds' => $duration,
            'started_at' => self::utc($now),
            'ends_at' => self::utc($now + $length),
            'created_by' => $adminId,
            'created_at' => self::utc($now),
        ]);

        return [
            'id' => (string)$result->getInsertedId(),
            'campaign_id' => $campaignId,
            'video_url' => $videoUrl,
            'duration_seconds' => $duration,
            'started_at_ts' => $now,
            'ends_at_ts' => $now + $length,
        ];
    }

    public function stop(string $rerunId, string $adminId, int $now): bool
    {
        try {
            $oid = new MongoDB\BSON\ObjectId($rerunId);
        } catch (Throwable $e) {
            return false;
        }
        $at = self::utc($now);
        $this->db->{self::COLLECTION}->updateOne(
            ['_id' => $oid, 'ends_at' => ['$gt' => $at]],
            ['$set' => ['ended_at' => $at, 'ended_by' => $adminId, 'ends_at' => $at]]
        );
        return true;
    }

    private static function utc(int $seconds): MongoDB\BSON\UTCDateTime
    {
        return new MongoDB\BSON\UTCDateTime($seconds * 1000);
    }

    private static function seconds($value): int
    {
        return $value instanceof MongoDB\BSON\UTCDateTime ? intdiv((int)(string)$value, 1000) : 0;
    }

    private static function toArray($doc): array
    {
        if (is_array($doc)) {
            return $doc;
        }
        if ($doc instanceof ArrayObject) {
            return $doc->getArrayCopy();
        }
        return (array)$doc;
    }
}
