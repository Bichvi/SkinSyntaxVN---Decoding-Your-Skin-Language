<?php
require __DIR__ . '/../../app/services/CatalogReplicaRead.php';
final class ReplicaSessionFixture {
    public bool $ended = false;
    public $time = null;
    public function getOperationTime() { return $this->time; }
    public function endSession(): void { $this->ended = true; }
}
final class ReplicaCollectionFixture {
    public array $calls = [];
    public array $rows = [['id' => 2, 'price' => 120, 'ingredients' => 'retinol'], ['id' => 1, 'stock' => 0]];
    public bool $lag = false;
    public bool $missingTime = false;
    public bool $anchorFails = false;
    public function findOne($filter, $options) {
        $this->calls[] = ['anchor', $options];
        if ($this->anchorFails) throw new RuntimeException('Primary is unavailable');
        if (!$this->missingTime) $options['session']->time = 123;
        return ['_id' => 1];
    }
    public function aggregate($pipeline, $options): iterable {
        $this->calls[] = [isset($options['readPreference']) ? $options['readPreference']->getModeString() : 'primary', $options, $pipeline];
        if ($this->lag && isset($options['session'])) {
            yield ['partial' => true];
            throw new MongoDB\Driver\Exception\RuntimeException('Replica did not reach the fence', 50);
        }
        foreach ($this->rows as $row) yield $row;
    }
}
final class ReplicaDatabaseFixture {
    public ReplicaSessionFixture $session;
    public ReplicaCollectionFixture $san_pham;
    public function __construct() { $this->session = new ReplicaSessionFixture(); $this->san_pham = new ReplicaCollectionFixture(); }
    public function raw() { return $this; }
    public function startReadOnlySession() { return $this->session; }
}
$check = static function ($name, $ok) { if (!$ok) throw new RuntimeException('FAIL ' . $name); echo 'PASS ' . $name . PHP_EOL; };
$pipeline = [['$match' => ['ma_danh_muc' => ['$in' => [11, 12]], 'gia_ban' => ['$lte' => 500000]]], ['$sort' => ['ma_san_pham' => -1]], ['$limit' => 2000]];
$options = ['batchSize' => 200, 'typeMap' => ['root' => 'array']];
$db = new ReplicaDatabaseFixture();
$result = CatalogReplicaRead::aggregate($db, 'san_pham', $pipeline, $options);
$check('full rows, order, price, stock and ingredients preserved', $result === $db->san_pham->rows);
$calls = $db->san_pham->calls;
$check('primary anchor precedes secondary read', array_column($calls, 0) === ['anchor', 'secondaryPreferred']);
$check('anchor uses primary local read with only the id', $calls[0][1]['readPreference']->getModeString() === 'primary' && $calls[0][1]['readConcern']->getLevel() === 'local' && $calls[0][1]['projection'] === ['_id' => 1]);
$check('same causal session and majority read fence', $calls[0][1]['session'] === $calls[1][1]['session'] && $calls[1][1]['readConcern']->getLevel() === 'majority');
$check('lag wait is bounded and original filtering/projection retained', $calls[1][1]['maxTimeMS'] === 2000 && $calls[1][1]['batchSize'] === 200 && $calls[1][2] === $pipeline);
$check('session ends after full cursor consumption', $db->session->ended);
$db = new ReplicaDatabaseFixture(); $db->san_pham->lag = true;
$check('partial replica cursor is discarded and primary supplies complete rows', CatalogReplicaRead::aggregate($db, 'san_pham', $pipeline, $options) === $db->san_pham->rows && array_column($db->san_pham->calls, 0) === ['anchor', 'secondaryPreferred', 'primary'] && $db->session->ended);
$db = new ReplicaDatabaseFixture(); $db->san_pham->missingTime = true;
CatalogReplicaRead::aggregate($db, 'san_pham', $pipeline, $options);
$check('missing fence never permits a secondary read', array_column($db->san_pham->calls, 0) === ['anchor', 'primary'] && $db->session->ended);
$db = new ReplicaDatabaseFixture(); $db->san_pham->anchorFails = true;
try { CatalogReplicaRead::aggregate($db, 'san_pham', $pipeline, $options); throw new LogicException('Expected primary failure'); }
catch (RuntimeException $error) { $check('primary anchor failure propagates and closes session', $error->getMessage() === 'Primary is unavailable' && count($db->san_pham->calls) === 1 && $db->session->ended); }
$db = new class { public $san_pham; public function __construct() { $this->san_pham = new ReplicaCollectionFixture(); } };
$check('legacy database adapters retain primary behavior', CatalogReplicaRead::aggregate($db, 'san_pham', $pipeline, $options) === $db->san_pham->rows && array_column($db->san_pham->calls, 0) === ['primary']);
$db = new class {
    public $san_pham;
    public function __construct() { $this->san_pham = new ReplicaCollectionFixture(); }
    public function raw() { return $this; }
    public function getManager() { return new class {
        public function selectServer($preference) { return new class { public function getType() { return MongoDB\Driver\Server::TYPE_STANDALONE; } }; }
        public function startSession($options) { throw new LogicException('Standalone must not start a session'); }
    }; }
};
$check('standalone Mongo keeps its original primary read without a session', CatalogReplicaRead::aggregate($db, 'san_pham', $pipeline, $options) === $db->san_pham->rows && array_column($db->san_pham->calls, 0) === ['primary']);

// The application's normal guard trips a global breaker on connection timeouts.
// A replica timeout must not prevent an otherwise healthy primary fallback.
$state = (object)['breaker' => false, 'primary_reads' => 0];
$db = new class($state) {
    public $san_pham;
    public $session;
    public function __construct(public $state) {
        $this->session = new ReplicaSessionFixture();
        $this->san_pham = new class($state) {
            public function __construct(private $state) {}
            public function findOne($filter, $options) { $options['session']->time = 123; return ['_id' => 1]; }
            public function aggregate($pipeline, $options) {
                if ($this->state->breaker) throw new RuntimeException('Application primary breaker is open');
                if (isset($options['session'])) { $this->state->breaker = true; throw new MongoDB\Driver\Exception\ConnectionTimeoutException('Replica timeout', 89); }
                $this->state->primary_reads++;
                return new ArrayIterator([['id' => 1]]);
            }
        };
    }
    public function raw() { return $this; }
    public function startReadOnlySession() { return $this->session; }
    public function selectCollection($name) { return new class {
        public function aggregate($pipeline, $options) { throw new MongoDB\Driver\Exception\ConnectionTimeoutException('Replica timeout', 89); }
    }; }
};
try { $value = CatalogReplicaRead::aggregate($db, 'san_pham', $pipeline, $options); }
catch (RuntimeException $error) { $value = null; }
$check('replica timeout cannot trip the primary application breaker', $value === [['id' => 1]] && !$state->breaker && $state->primary_reads === 1 && $db->session->ended);

// Exercise the actual model, not just the read helper; a missing integration must fail.
require getenv('SS_CATALOG_MODEL_TEST_PATH') ?: __DIR__ . '/../../app/models/GoiYContentBased.php';
$db = new ReplicaDatabaseFixture();
$db = new class($db) {
    public $san_pham;
    public $metadata;
    public function __construct(public $source) {
        $this->san_pham = $source->san_pham;
        $this->metadata = new class {
            public function find($filter, $options) { return new ArrayIterator([
                ['ma_danh_muc' => 1001, 'ten_danh_muc' => 'Chăm Sóc Da Mặt', 'slug' => 'cham-soc-da-mat', 'parent_id' => null],
                ['ma_danh_muc' => 11, 'ten_danh_muc' => 'Sữa Rửa Mặt', 'parent_id' => 1001],
            ]); }
        };
    }
    public function __get($name) { return $this->metadata; }
    public function raw() { return $this->source; }
};
$cacheDirectory = sys_get_temp_dir() . '/ss-replica-model-test-' . bin2hex(random_bytes(8));
ProductQueryCache::setDirectory($cacheDirectory);
try {
    $model = new GoiYContentBased($db);
    $method = new ReflectionMethod($model, 'fetchRoutineCandidateProducts');
    $method->invoke($model, 28, null, 500000);
    $calls = $db->san_pham->calls;
    $check('real routine model uses the fenced replica path', array_column($calls, 0) === ['anchor', 'secondaryPreferred']);
    $filter = $calls[1][2][0]['$match'];
    $check('real candidate query retains facial leaves, budget and full pool cap', $filter['ma_danh_muc']['$in'] === [11] && $filter['gia_ban'] === ['$lte' => 500000] && $calls[1][2][2]['$limit'] === 2000);
    $method->invoke(new GoiYContentBased($db), 28, null, 500000);
    $check('cached raw frame bypasses further Mongo reads', count($db->san_pham->calls) === count($calls));
} finally {
    foreach (glob($cacheDirectory . '/*.cache') ?: [] as $file) unlink($file);
    if (is_dir($cacheDirectory)) rmdir($cacheDirectory);
    ProductQueryCache::setDirectory(null);
}
