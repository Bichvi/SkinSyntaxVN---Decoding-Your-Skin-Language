<?php
// Opt-in read-only explain of the exact model pipeline, with aggregate totals only.
if (PHP_SAPI !== 'cli' || getenv('SS_COLD_ROUTINE_PROBE') !== '1') exit(1);
$root = getenv('SS_COLD_PROBE_ROOT') ?: dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/app/config/config.php';
require $root . '/tests/MongoReadOnlyProfile.php';
require $root . '/app/config/db.php';
require $root . '/app/models/GoiYContentBased.php';
ProductQueryCache::setDirectory(sys_get_temp_dir() . '/ss-cold-explain-' . bin2hex(random_bytes(8)));
$wrapped = new class($pdo) {
    public function __construct(private $db) {}
    public function __get($name) {
        if ($name !== 'san_pham') return $this->db->{$name};
        return new class($this->db) {
            public function __construct(private $db) {}
            public function aggregate($pipeline, $options) {
                $t = microtime(true);
                if (getenv('SS_COLD_SIZE_AUDIT') === '1') {
                    $facets = ['total' => [['$group' => ['_id' => null, 'rows' => ['$sum' => 1], 'bytes' => ['$sum' => ['$bsonSize' => '$$ROOT']]]]]];
                    foreach (['mo_ta', 'thanh_phan_full', 'thanh_phan_sach', 'hdsd'] as $field) {
                        $value = ['$toString' => ['$ifNull' => ['$' . $field, '']]];
                        $facets[$field . '_total'] = [['$group' => ['_id' => null, 'bytes' => ['$sum' => ['$strLenBytes' => $value]]]]];
                        $facets[$field . '_unique'] = [['$group' => ['_id' => $value]], ['$group' => ['_id' => null, 'distinct' => ['$sum' => 1], 'bytes' => ['$sum' => ['$strLenBytes' => '$_id']]]]];
                    }
                    $pipeline[] = ['$facet' => $facets];
                    $result = $this->db->san_pham->aggregate($pipeline, ['maxTimeMS' => 6000])->toArray();
                    echo json_encode(['wall_ms' => round((microtime(true) - $t) * 1000, 2), 'sizes' => $result, 'blocked_writes' => MongoCollectionGuard::$blockedWrites]), PHP_EOL;
                    return new ArrayIterator([]);
                }
                $reply = $this->db->raw()->command(['explain' => [
                    'aggregate' => 'san_pham', 'pipeline' => $pipeline,
                    'cursor' => new stdClass(), 'maxTimeMS' => 6000,
                ], 'verbosity' => 'executionStats'])->toArray();
                $stats = [];
                $visit = function ($value) use (&$visit, &$stats) {
                    foreach ((array)$value as $key => $item) {
                        if (in_array($key, ['executionTimeMillis', 'nReturned', 'totalDocsExamined', 'totalKeysExamined', 'stage', 'indexName'], true)) $stats[$key][] = $item;
                        elseif (is_array($item) || is_object($item)) $visit($item);
                    }
                };
                $visit($reply);
                echo json_encode(['wall_ms' => round((microtime(true) - $t) * 1000, 2), 'stats' => $stats, 'blocked_writes' => MongoCollectionGuard::$blockedWrites]), PHP_EOL;
                return new ArrayIterator([]);
            }
        };
    }
};
(new GoiYContentBased($wrapped))->recommendFromPost(['skin_type' => 'Da dầu', 'concerns' => ['mụn'], 'is_routine' => true], 28);
