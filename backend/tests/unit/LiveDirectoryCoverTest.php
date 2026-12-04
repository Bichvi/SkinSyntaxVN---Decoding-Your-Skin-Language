<?php
declare(strict_types=1);

// Render the real directory controller with in-memory data and a capture view.
// No MongoDB connection, external request, config file or application session.
define('BASE_URL', 'https://store.example.test');
require_once __DIR__ . '/../../../frontend/views/helpers.php';
require_once __DIR__ . '/../../app/models/SanPham.php';
require_once __DIR__ . '/../../app/controllers/LiveController.php';

final class CoverFixtureCollection
{
    public function __construct(public array $rows = []) {}
    public function find(array $filter = [], array $options = []): ArrayIterator
    {
        return new ArrayIterator($this->rows);
    }
    public function aggregate(array $pipeline): ArrayIterator
    {
        return new ArrayIterator([]);
    }
}

final class CoverFixtureDb
{
    public CoverFixtureCollection $phien_live;
    public CoverFixtureCollection $phien_live_viewers;
    public function __construct()
    {
        $this->phien_live = new CoverFixtureCollection();
        $this->phien_live_viewers = new CoverFixtureCollection();
    }
}

$view = sys_get_temp_dir() . '/ss-live-cover-' . bin2hex(random_bytes(8));
if (!mkdir($view, 0700)) throw new RuntimeException('Could not create capture view.');
file_put_contents($view . '/live.php', '<?php $GLOBALS["cover_sessions"] = $liveSessions;');
define('VIEW_DIR', $view);
$db = new CoverFixtureDb();
$_SESSION = [];
$_GET = ['view' => 'all'];
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});

try {
    $controller = new LiveController($db);
    $db->phien_live->rows = [
        ['ma_phong' => 'first', 'trang_thai' => 'scheduled',
            'thumbnail' => 'uploads/live_thumbnails/' . str_repeat('a', 32) . '.webp'],
        ['ma_phong' => 'second', 'trang_thai' => 'scheduled',
            'thumbnail' => 'uploads/live_thumbnails/' . str_repeat('b', 32) . '.webp'],
        ['ma_phong' => 'third', 'trang_thai' => 'scheduled', 'thumbnail' => ''],
    ];
    $controller->index();
    $sessions = array_column($GLOBALS['cover_sessions'], null, 'id');
    foreach (['first', 'second'] as $room) {
        parse_str((string)parse_url($sessions[$room]['thumbnail'], PHP_URL_QUERY), $query);
        if (($query['id'] ?? null) !== $room || ($query['r'] ?? null) !== 'api_live_products') {
            throw new RuntimeException('Cover belongs to another room: ' . $room);
        }
    }
    if ($sessions['third']['thumbnail'] !== '') throw new RuntimeException('Empty cover changed.');
    echo "PASS directory cover uses its own room ID on first and subsequent cards\n";
} finally {
    restore_error_handler();
    unlink($view . '/live.php');
    rmdir($view);
}
