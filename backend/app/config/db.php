<?php
$autoloadCandidates = [
    __DIR__ . '/../../vendor/autoload.php',
    __DIR__ . '/../../../vendor/autoload.php',
    dirname(__DIR__, 3) . '/vendor/autoload.php',
];


foreach ($autoloadCandidates as $autoloadPath) {
    if (is_file($autoloadPath)) {
        require_once $autoloadPath;
        break;
    }
}

if (!function_exists('ss_env') && is_file(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

if (!class_exists('AtlasBreaker') && is_file(__DIR__ . '/../services/AtlasBreaker.php')) {
    require_once __DIR__ . '/../services/AtlasBreaker.php';
}
if (!class_exists('CacheService') && is_file(__DIR__ . '/../services/CacheService.php')) {
    require_once __DIR__ . '/../services/CacheService.php';
}

if (!class_exists('MongoCollectionGuard')) {
    // Thin proxy over MongoDB\Collection: fails fast while the Atlas breaker is open and
    // trips it on the first server-selection failure. Results are returned untouched.
    class MongoCollectionGuard {
        private \MongoDB\Collection $collection;

        public function __construct(\MongoDB\Collection $collection) {
            $this->collection = $collection;
        }

        public function __call(string $method, array $args) {
            if (class_exists('AtlasBreaker') && AtlasBreaker::isOpen()) {
                throw new \MongoDB\Driver\Exception\ConnectionTimeoutException('No suitable servers found: Atlas circuit breaker is open');
            }
            try {
                $result = $this->collection->{$method}(...$args);
            } catch (Throwable $e) {
                if (class_exists('AtlasBreaker') && AtlasBreaker::isSelectionFailure($e)) {
                    AtlasBreaker::trip($e);
                }
                throw $e;
            }
            return $result instanceof \MongoDB\Collection ? new self($result) : $result;
        }

        public function __get(string $name) {
            return $this->collection->{$name};
        }
    }
}

if (!class_exists('MongoDatabaseCompat')) {
    class MongoDatabaseCompat {
        private \MongoDB\Database $database;

        public function __construct(\MongoDB\Database $database) {
            $this->database = $database;
        }

        public function __get(string $name) {
            return new MongoCollectionGuard($this->database->selectCollection($name));
        }

        public function __call(string $method, array $args) {
            $result = $this->database->{$method}(...$args);
            return ($method === 'selectCollection' && $result instanceof \MongoDB\Collection)
                ? new MongoCollectionGuard($result)
                : $result;
        }

        public function raw(): \MongoDB\Database {
            return $this->database;
        }
    }
}

$bootstrapStarted = microtime(true);
$bootstrapBreakerWasOpen = false;
try {
    if (!class_exists('\\MongoDB\\Client')) {
        throw new RuntimeException('MongoDB PHP library not found. Install mongodb/mongodb or restore vendor/autoload.php.');
    }

    $dbMode = strtolower(trim((string)(function_exists('ss_env') ? ss_env('DB_MODE', '') : (getenv('DB_MODE') ?: ''))));
    $mongoDbName = function_exists('ss_env')
        ? ss_env('MONGO_DB_NAME', ss_env('MONGO_DB', 'skinsyntax'))
        : (getenv('MONGO_DB_NAME') ?: (getenv('MONGO_DB') ?: 'skinsyntax'));

    if ($dbMode === 'local') {
        // Chỉ kết nối Local MongoDB khi có cấu hình tường minh DB_MODE=local
        $mongoUri = file_exists('/.dockerenv') ? 'mongodb://mongodb:27017' : 'mongodb://127.0.0.1:27018';
        $activeMode = 'local';
    } else {
        // Mặc định hoặc DB_MODE=atlas: Dùng canonical Atlas URI từ MONGO_URI
        $mongoUri = function_exists('ss_env') ? ss_env('MONGO_URI', '') : (getenv('MONGO_URI') ?: '');
        if ($mongoUri === '') {
            $mongoUri = 'mongodb://127.0.0.1:27017';
        }
        // Chỉ replace Docker hostname khi KHÔNG dùng MongoDB Atlas (mongodb+srv://)
        if (!str_starts_with($mongoUri, 'mongodb+srv://') && str_contains($mongoUri, '://mongodb:')) {
            if (PHP_OS_FAMILY === 'Windows' || !file_exists('/.dockerenv')) {
                $mongoUri = str_replace('://mongodb:', '://127.0.0.1:', $mongoUri);
            }
        }
        $activeMode = str_starts_with($mongoUri, 'mongodb+srv://') ? 'atlas' : 'local';
    }

    defined('MONGO_URI') || define('MONGO_URI', $mongoUri);
    defined('MONGO_DB_NAME') || define('MONGO_DB_NAME', $mongoDbName);
    defined('MONGO_DB') || define('MONGO_DB', $mongoDbName);
    defined('DB_MODE') || define('DB_MODE', $activeMode);

    // DNS resolution happens in the constructor for mongodb+srv. Repeated
    // requests during a short outage must not all wait for the same DNS error.
    if ($activeMode === 'atlas' && AtlasBreaker::isOpen()) {
        $bootstrapBreakerWasOpen = true;
        throw new \MongoDB\Driver\Exception\ConnectionTimeoutException('Atlas circuit breaker is open');
    }

    // Đây là URI options (tham số thứ 2). Đặt ở tham số thứ 3 (driver options) thì driver bỏ qua.
    // serverSelectionTryOnce=false: khi mạng tới Atlas chập chờn, driver tự thử lại
    // trong khoảng serverSelectionTimeoutMS thay vì ném lỗi ngay ở lần hỏng đầu tiên.
    $uriOptions = [
        'serverSelectionTryOnce' => false,
        'serverSelectionTimeoutMS' => 3000,
        'connectTimeoutMS' => 3000,
    ];

    try {
        $client = new MongoDB\Client($mongoUri, $uriOptions);
        // Không ping mỗi request: driver kết nối lười, lỗi Atlas sẽ ném ra ở truy vấn đầu tiên (controller đã bắt).
    } catch (Throwable $connEx) {
        // Không silent fallback sang local. Nếu Atlas lỗi thì fail rõ ràng để xử lý.
        throw new RuntimeException("Ket noi MongoDB ($activeMode) that bai: " . $connEx->getMessage(), 0, $connEx);
    }

    $db = $client->selectDatabase($mongoDbName);
    $pdo = new MongoDatabaseCompat($db);
    $mongoClient = $client;
} catch (Throwable $e) {
    $cause = $e->getPrevious() ?? $e;
    $dns = AtlasBreaker::isDnsFailure($cause);
    if (!$bootstrapBreakerWasOpen && ($activeMode ?? '') === 'atlas' && AtlasBreaker::isSelectionFailure($cause)) AtlasBreaker::trip($cause);
    $requestId = bin2hex(random_bytes(8));
    error_log(json_encode(['event'=>'database_bootstrap_unavailable','request_id'=>$requestId,
        'error_class'=>get_class($cause),'error_code'=>(int)$cause->getCode(),'dns'=>$dns,
        'breaker_open'=>$bootstrapBreakerWasOpen,'ms'=>round((microtime(true)-$bootstrapStarted)*1000,2)]));
    http_response_code(503);
    header('Cache-Control: no-store');
    header('Retry-After: 5');
    header('X-Request-ID: ' . $requestId);
    header('X-SS-Failure: ' . ($dns ? 'database-dns' : ($bootstrapBreakerWasOpen ? 'database-breaker' : 'database-bootstrap')));
    die('Loi ket noi MongoDB. Vui long thu lai sau vai giay.');
}
