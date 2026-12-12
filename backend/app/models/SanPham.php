<?php
// backend/app/models/SanPham.php
require_once __DIR__ . '/../services/ProductQueryCache.php';
require_once __DIR__ . '/../services/SearchSkinProfile.php';
require_once __DIR__ . '/../services/CatalogEvents.php';
require_once __DIR__ . '/../services/OrderTabs.php';

class SanPham {
    // Trang danh sách không dùng 3 trường nặng này; chitiet/admin đọc đầy đủ qua findById.
    private const LISTING_PROJECTION = ['mo_ta' => 0, 'thanh_phan_full' => 0, 'hdsd' => 0];

    // U05 - xếp hạng kết quả tìm kiếm (sort=default + có từ khóa): _score = tổng các thành phần dưới đây.
    // Chỉnh trọng số ở đây; công tắc khẩn cấp: SEARCH_RANKING_ENABLED=0 (quay lại thứ tự cũ của Mongo).
    public const RANK_W_PHRASE = 100;   // tên chứa đủ mọi từ khóa liền nhau, đúng thứ tự (không dấu)
    public const RANK_W_PREFIX = 60;    // tên bắt đầu bằng từ khóa đầu
    public const RANK_W_TOKENS = 40;    // x (số từ khóa có trong tên / tổng số từ khóa)
    public const RANK_W_BRAND = 30;     // thương hiệu khớp một trong các từ khóa
    public const RANK_W_SALES = 10;     // x log10(1 + so_luong_da_ban)
    public const RANK_W_OUT_OF_STOCK = 50; // trừ khi hết hàng
    // Chỉ các trường picker admin cần (kèm trường để normalizeProductRecord tính tồn kho/trạng thái)
    private const PICKER_PROJECTION = [
        'ma_san_pham' => 1, 'id' => 1, 'ten_san_pham' => 1, 'gia_ban' => 1,
        'so_luong' => 1, 'so_luong_kho' => 1, 'ton_kho' => 1, 'so_luong_ton_kho' => 1,
        'so_luong_ton' => 1, 'stock' => 1, 'quantity' => 1, 'trang_thai' => 1, 'status' => 1,
        'trang_thai_kho' => 1, 'ma_thuong_hieu' => 1, 'ma_danh_muc' => 1, 'ma_xuat_xu' => 1,
        'danh_muc_day_du' => 1,
    ];

    private $db;
    private ?string $lastErrorMessage = null;
    private const VI_ACCENTS = 'àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ';
    private const VI_ASCII = 'aaaaaaaaaaaaaaaaaeeeeeeeeeeeiiiiiooooooooooooooooouuuuuuuuuuuyyyyyd';

    // Gợi ý khi gõ chỉ cần các trường này (+ trường normalizeProductRecord dùng để suy ra hãng/danh mục/kho)
    private const SUGGEST_PROJECTION = [
        'ma_san_pham' => 1, 'id' => 1, 'ten_san_pham' => 1, 'gia_ban' => 1, 'link_hinh_anh' => 1, 'hinh_anh' => 1,
        'ma_thuong_hieu' => 1, 'ma_danh_muc' => 1, 'ma_xuat_xu' => 1, 'danh_muc_day_du' => 1, 'loai_san_pham' => 1,
        'trang_thai' => 1, 'trang_thai_kho' => 1, 'so_luong_ton_kho' => 1, 'so_luong_ton' => 1, 'ton_kho' => 1,
        'so_luong_da_ban' => 1, 'diem_danh_gia' => 1, 'so_luong_danh_gia' => 1,
    ];

    public const CARD_PROJECTION = [
        'ma_san_pham' => 1,
        'id' => 1,
        'ten_san_pham' => 1,
        'gia_ban' => 1,
        'gia_thi_truong' => 1,
        'tien_tiet_kiem' => 1,
        'phan_tram_giam' => 1,
        'dung_tich' => 1,
        'loai_da' => 1,
        'danh_muc_day_du' => 1,
        'loai_san_pham' => 1,
        'thuong_hieu' => 1,
        'ma_thuong_hieu' => 1,
        'ma_danh_muc' => 1,
        'ma_xuat_xu' => 1,
        'ma_noi_san_xuat' => 1,
        'ma_loai_da' => 1,
        'diem_danh_gia' => 1,
        'so_luong_danh_gia' => 1,
        'link_hinh_anh' => 1,
        'hinh_anh' => 1,
        'image_url' => 1,
        'image' => 1,
        'trang_thai' => 1,
        'trang_thai_kho' => 1,
        'so_luong_ton_kho' => 1,
        'so_luong_ton' => 1,
        'ton_kho' => 1,
        'so_luong_da_ban' => 1,
        'ngay_tao' => 1,
    ];

    public static ?array $menuTreeCache = null;

    public static function setMenuTreeCache(?array $tree): void {
        self::$menuTreeCache = $tree;
    }

    public function __construct($db) {
        $this->db = $db;
    }

    public function getLastErrorMessage(): ?string {
        return $this->lastErrorMessage;
    }

    private function setError(?string $message): void {
        $this->lastErrorMessage = $message;
    }

    private function normalizeProductVisibilityStatus(?string $status): string {
        $normalized = strtolower(trim((string)($status ?? '')));
        if (in_array($normalized, ['inactive', 'hidden', 'tam_an', 'taman', 'disabled', 'off', '0'], true)) {
            return 'inactive';
        }
        return 'active';
    }

    private function visibleProductFilter(): array {
        return ['trang_thai' => ['$nin' => ['inactive', 'hidden', 'tam_an', 'taman', 'disabled', 'off', '0']]];
    }

    private function availableProductFilter(): array {
        // Product discovery still shows out-of-stock products, but UI/backend disables buying them.
        return $this->visibleProductFilter();
    }

    public function getProductStock(array $product): ?int {
        foreach (['so_luong_ton_kho', 'so_luong_ton', 'so_luong_kho', 'so_luong', 'ton_kho', 'stock', 'quantity'] as $field) {
            if (array_key_exists($field, $product) && $product[$field] !== null && $product[$field] !== '') {
                return max(0, (int)$product[$field]);
            }
        }
        return null;
    }

    public function isProductAvailable($product): bool {
        if (!$product) return false;
        $p = (array)$product;
        if ($this->normalizeProductVisibilityStatus((string)($p['trang_thai'] ?? $p['status'] ?? 'active')) !== 'active') {
            return false;
        }
        if (strtolower(trim((string)($p['trang_thai_kho'] ?? ''))) === 'het_hang') {
            return false;
        }
        $stock = $this->getProductStock($p);
        return $stock === null || $stock > 0;
    }

    private static ?array $brandLookupMap = null;
    private static ?array $categoryLookupMap = null;
    private static ?array $originLookupMap = null;
    private static ?array $simpleRecommenderMemoryCache = null;
    private static ?array $categoryHierarchyCache = null;
    // collection => true khi map đã được nạp trực tiếp từ DB trong request này (không phải từ file cache)
    private static array $lookupLoadedFromDb = [];

    // collection => [tên static property giữ map, field mã, field tên]
    private const LOOKUP_SOURCES = [
        'thuong_hieu' => ['brandLookupMap', 'ma_thuong_hieu', 'ten_thuong_hieu'],
        'danh_muc' => ['categoryLookupMap', 'ma_danh_muc', 'ten_danh_muc'],
        'xuat_xu' => ['originLookupMap', 'ma_xuat_xu', 'ten_xuat_xu'],
    ];

    public static function clearLookupCache(): void {
        self::$brandLookupMap = null;
        self::$categoryLookupMap = null;
        self::$originLookupMap = null;
        self::$lookupLoadedFromDb = [];
        self::$simpleRecommenderMemoryCache = null;
        self::$menuTreeCache = null;
        self::$categoryHierarchyCache = null;
        ProductQueryCache::flush();
        self::purgeValkeyCatalogKeys();
    }

    private static function simpleRecommenderCacheFile(): string {
        // Isolate cold-file experiments; normal web requests retain the existing cache.
        $file=getenv('SS_SIMPLE_RCM_PROFILE_FILE')?:'';
        if((getenv('SS_HOME_PROFILE_FIXTURE')==='1'||getenv('SS_HOME_PROFILE_FCGI')==='1')
            && preg_match('#^/tmp/ss-simple-profile-[a-z0-9-]+\.json$#D',$file))return $file;
        return dirname(__DIR__) . '/content/simple_recommender_cache.json';
    }

    public static function clearSimpleRecommenderCache(): void {
        self::$simpleRecommenderMemoryCache = null;
        $cacheFile = self::simpleRecommenderCacheFile();
        if (file_exists($cacheFile)) {
            @unlink($cacheFile);
        }
        ProductQueryCache::flush();
    }

    public static function invalidateProductCache($productId = null): void {
        self::$menuTreeCache = null;
        self::clearSimpleRecommenderCache();
        if (!class_exists('CacheService') && is_file(dirname(__DIR__) . '/services/CacheService.php')) {
            require_once dirname(__DIR__) . '/services/CacheService.php';
        }
        if (class_exists('CacheService')) {
            $cache = CacheService::getInstance();
            if ($productId !== null && $productId !== '') {
                $cache->delete('product:detail:' . $productId);
                $cache->delete('product:freq_bought:' . $productId);
                $cache->delete('product:videos:' . $productId);
            }
        }
        self::purgeValkeyCatalogKeys();
    }

    /**
     * Xóa các khóa Valkey (lớp cache ngoài) của trang chủ, danh mục và menu. Bỏ qua mọi lỗi:
     * cache chỉ là tối ưu. Không gọi từ clearSimpleRecommenderCache để tránh đệ quy với invalidateProductCache.
     */
    private static function purgeValkeyCatalogKeys(): void {
        try {
            if (!class_exists('CacheService') && is_file(dirname(__DIR__) . '/services/CacheService.php')) {
                require_once dirname(__DIR__) . '/services/CacheService.php';
            }
            if (!class_exists('CacheService')) {
                return;
            }
            $cache = CacheService::getInstance();
            $cache->deleteByPattern('home:*');
            $cache->deleteByPattern('catalog:*');
            $cache->deleteByPattern('menu:*');
            // Invalidate shared Flask caches before the catalog-sync worker runs.
            if (class_exists('RedisLite') && ($redis = RedisLite::shared())) {
                $generation = $redis->incr('search:cachegen:v1');
                if ($generation !== null) {
                    $redis->publish('cache:invalidate', json_encode(['scope'=>'catalog', 'ids'=>[], 'gen'=>$generation, 'ts'=>(int)(microtime(true)*1000)]));
                }
            }
        } catch (\Throwable $e) {
            error_log('purgeValkeyCatalogKeys error: ' . $e->getMessage());
        }
    }

    public function rebuildSimpleRecommenderCache(): array {
        self::clearSimpleRecommenderCache();
        return $this->getSimpleRecommenderProducts(24);
    }

    /**
     * Cache liên request (CacheService/Redis) cho dữ liệu catalog dùng chung mọi người dùng; khóa phải bắt đầu bằng
     * 'catalog:' để lệnh purge của admin (deleteByPattern('catalog:*')) làm mới. Chỉ lưu mảng không rỗng;
     * mọi lỗi cache đều rơi về truy vấn MongoDB gốc.
     */
    private static function catalogCacheRemember(string $key, int $ttl, callable $producer): array {
        if (class_exists('CacheService') && CacheService::getInstance()->isAvailable()) {
            return CacheService::getInstance()->rememberPublicData($key, min(300, $ttl), 120, $producer);
        }
        $cache = null;
        try {
            if (!class_exists('CacheService') && is_file(dirname(__DIR__) . '/services/CacheService.php')) {
                require_once dirname(__DIR__) . '/services/CacheService.php';
            }
            if (class_exists('CacheService')) {
                $cache = CacheService::getInstance();
                $hit = $cache->get($key);
                if (is_array($hit) && $hit !== []) {
                    return $hit;
                }
            }
        } catch (\Throwable $e) {
            $cache = null;
        }

        $value = $producer();
        if ($cache !== null && is_array($value) && $value !== []) {
            try {
                $cache->set($key, $value, $ttl);
            } catch (\Throwable $e) {
                // Cache chỉ là tối ưu.
            }
        }
        return $value;
    }

    private function loadLookupMap(string $collection, string $idField, string $nameField): array {
        return self::catalogCacheRemember('catalog:lookup:v1:' . $collection . ':' . $idField . ':' . $nameField, 3600, function () use ($collection, $idField, $nameField): array {
            return $this->loadLookupMapFromDb($collection, $idField, $nameField);
        });
    }

    private function loadLookupMapFromDb(string $collection, string $idField, string $nameField): array {
        $map = [];
        $cursor = $this->db->{$collection}->find([], [
            'projection' => [$idField => 1, $nameField => 1, '_id' => 0],
            'batchSize' => 1000,
        ]);
        foreach ($cursor as $doc) {
            if (isset($doc[$idField])) {
                $map[(string)$doc[$idField]] = (string)($doc[$nameField] ?? '');
            }
        }
        return $map;
    }

    // Tra tên theo mã từ map thương hiệu/danh mục/xuất xứ: map lấy từ file cache (TTL 10 phút),
    // nếu mã chưa có trong map thì nạp lại từ DB đúng 1 lần/request để mục mới thêm hiện ngay.
    private function lookupName(string $collection, $id): string {
        if ($id === null || $id === '') {
            return '';
        }
        [$prop, $idField, $nameField] = self::LOOKUP_SOURCES[$collection];
        $key = (string)$id;

        if (self::${$prop} === null) {
            // Như cũ: gán [] trước để lỗi DB không bị thử lại nhiều lần trong cùng request
            self::${$prop} = [];
            self::$lookupLoadedFromDb[$collection] = true;
            $fromDb = false;
            self::${$prop} = ProductQueryCache::remember('lookup:' . $collection, 600, function () use ($collection, $idField, $nameField, &$fromDb): array {
                $fromDb = true;
                return $this->loadLookupMap($collection, $idField, $nameField);
            });
            self::$lookupLoadedFromDb[$collection] = $fromDb;
        }

        $map = self::${$prop};
        if (!array_key_exists($key, $map) && !(self::$lookupLoadedFromDb[$collection] ?? false)) {
            self::$lookupLoadedFromDb[$collection] = true;
            $map = $this->loadLookupMap($collection, $idField, $nameField);
            self::${$prop} = $map;
            ProductQueryCache::put('lookup:' . $collection, $map);
        }
        return $map[$key] ?? '';
    }

    private function getBrandName($brandId): string {
        return $this->lookupName('thuong_hieu', $brandId);
    }

    private function getCategoryName($categoryId): string {
        return $this->lookupName('danh_muc', $categoryId);
    }

    private function getOriginName($originId): string {
        return $this->lookupName('xuat_xu', $originId);
    }

    private function normalizeProductRecord($product): array {
        if (!$product) return [];
        $p = (array) $product;

        // Xử lý alias _id thành id nếu cần
        if (isset($p['ma_san_pham'])) {
            $p['id'] = (string) $p['ma_san_pham'];
        }

        // Ghép tên thương hiệu / danh mục từ các collection phụ (Lookup từ in-memory cache)
        if (isset($p['ma_thuong_hieu'])) {
            $brandName = $this->getBrandName($p['ma_thuong_hieu']);
            // Một số bản ghi cũ chỉ lưu tên trực tiếp trong thuong_hieu.
            // Không ghi đè tên đó bằng chuỗi rỗng nếu lookup theo mã không có kết quả.
            if ($brandName !== '') {
                $p['thuong_hieu'] = $brandName;
            }
        }

        if (isset($p['ma_danh_muc'])) {
            $p['loai_san_pham'] = $this->getCategoryName($p['ma_danh_muc']);
            if (empty($p['danh_muc_day_du'])) {
                $p['danh_muc_day_du'] = $p['loai_san_pham'];
            }
        }

        if (isset($p['ma_xuat_xu'])) {
            $p['xuat_xu_thuong_hieu'] = $this->getOriginName($p['ma_xuat_xu']);
        }

        // Chuẩn hóa một số field hay dùng
        if (empty($p['link_hinh_anh']) && !empty($p['hinh_anh'])) {
            $p['link_hinh_anh'] = $p['hinh_anh'];
        }
        if (empty($p['thanh_phan_chinh']) && !empty($p['thanh_phan'])) {
            $p['thanh_phan_chinh'] = $p['thanh_phan'];
        }

        $rawStatus = $p['trang_thai'] ?? $p['status'] ?? 'active';
        $normalizedStatus = $this->normalizeProductVisibilityStatus((string)$rawStatus);
        $p['trang_thai'] = $normalizedStatus;
        $p['status'] = $normalizedStatus;
        $stock = $this->getProductStock($p);
        $p['ton_kho_hien_thi'] = $stock;
        if ($stock !== null) {
            $p['so_luong_ton_kho'] = $stock;
            $p['trang_thai_kho'] = $stock > 0 ? 'con_hang' : 'het_hang';
        }
        $p['is_available'] = $this->isProductAvailable($p);

        return $p;
    }

    public function buildProductIdQuery($productId): array {
        $productId = trim((string)($productId ?? ''));
        $or = [
            ['ma_san_pham' => $productId],
            ['id' => $productId],
        ];
        if ($productId !== '' && is_numeric($productId)) {
            $or[] = ['ma_san_pham' => (int)$productId];
            $or[] = ['id' => (int)$productId];
        }
        if ($productId !== '' && preg_match('/^[a-f0-9]{24}$/i', $productId)) {
            try {
                $or[] = ['_id' => new \MongoDB\BSON\ObjectId($productId)];
            } catch (Throwable $e) {
                // Ignore invalid ObjectId strings; ma_san_pham/id lookup still applies.
            }
        }
        return ['$or' => $or];
    }

    private function productFlexibleFilter($productId): array {
        return $this->buildProductIdQuery($productId);
    }

    public function getProductBriefById($productId): array {
        $product = $this->db->san_pham->findOne($this->productFlexibleFilter($productId));
        if (!$product) return [];
        $p = $this->normalizeProductRecord($product);
        return [
            'id' => (string)($p['id'] ?? $p['ma_san_pham'] ?? $productId),
            'ma_san_pham' => (string)($p['ma_san_pham'] ?? $p['id'] ?? $productId),
            'ten_san_pham' => (string)($p['ten_san_pham'] ?? ''),
            'thuong_hieu' => (string)($p['thuong_hieu'] ?? ''),
            'gia_ban' => (int)($p['gia_ban'] ?? 0),
            'link_hinh_anh' => (string)($p['link_hinh_anh'] ?? ''),
            'loai_san_pham' => (string)($p['loai_san_pham'] ?? ''),
            'danh_muc_day_du' => (string)($p['danh_muc_day_du'] ?? ''),
            'so_luong_ton_kho' => $p['so_luong_ton_kho'] ?? null,
            'trang_thai_kho' => (string)($p['trang_thai_kho'] ?? ''),
        ];
    }

    // Helper tạo Regex tìm kiếm không phân biệt hoa thường và hỗ trợ tiếng Việt cơ bản
    private function buildSearchRegex(string $q): \MongoDB\BSON\Regex {
        $q = preg_quote(trim($q));
        return new \MongoDB\BSON\Regex($q, 'i');
    }

    // Từ ngắn không mang nghĩa tìm kiếm, bỏ khi tách token
    private const SEARCH_STOPWORDS = ['cho', 'và', 'của', 'các', 'loại', 'dành', 'the', 'for'];
    private const SEARCH_MAX_TOKENS = 6;
    // Chữ cái gốc => mọi biến thể có dấu (thường + hoa) để khớp không dấu trên Mongo
    private const SEARCH_ACCENT_CLASSES = [
        'a' => 'aàáạảãâầấậẩẫăằắặẳẵAÀÁẠẢÃÂẦẤẬẨẪĂẰẮẶẲẴ',
        'e' => 'eèéẹẻẽêềếệểễEÈÉẸẺẼÊỀẾỆỂỄ',
        'i' => 'iìíịỉĩIÌÍỊỈĨ',
        'o' => 'oòóọỏõôồốộổỗơờớợởỡOÒÓỌỎÕÔỒỐỘỔỖƠỜỚỢỞỠ',
        'u' => 'uùúụủũưừứựửữUÙÚỤỦŨƯỪỨỰỬỮ',
        'y' => 'yỳýỵỷỹYỲÝỴỶỸ',
        'd' => 'dđDĐ',
    ];

    // Chuẩn hóa q, tách theo khoảng trắng, bỏ stopword, giữ tối đa 6 token đầu
    private static function tokenizeSearchQuery(string $q): array {
        $q = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $q) ?? ''), 'UTF-8');
        if ($q === '') {
            return [];
        }
        $tokens = array_filter(explode(' ', $q), fn($t) => $t !== '' && !in_array($t, self::SEARCH_STOPWORDS, true));
        return array_slice(array_values($tokens), 0, self::SEARCH_MAX_TOKENS);
    }

    // Regex khớp token bất kể có dấu hay không ("sua" ~ "Sữa"), escape ký tự đặc biệt.
    // $mode: 'substr' (mặc định, như Bước 01) | 'prefix' (đầu từ: `(^|\s)tok`) | 'word' (đủ từ: đầu từ + hết từ).
    private function buildAccentInsensitiveRegex(string $token, string $mode = 'substr'): \MongoDB\BSON\Regex {
        $plain = strtr(mb_strtolower($token, 'UTF-8'), [
            'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
            'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
            'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
            'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
            'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
            'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y','đ'=>'d',
        ]);
        $pattern = '';
        foreach (mb_str_split($plain, 1, 'UTF-8') as $ch) {
            $pattern .= isset(self::SEARCH_ACCENT_CLASSES[$ch])
                ? '[' . self::SEARCH_ACCENT_CLASSES[$ch] . ']'
                : preg_quote($ch, '/');
        }
        if ($mode === 'prefix') {
            $pattern = '(^|\s)' . $pattern;
        } elseif ($mode === 'word') {
            $pattern = '(^|\s)' . $pattern . '($|[\s,.;:)\/-])';
        }
        return new \MongoDB\BSON\Regex($pattern, 'i');
    }

    // Mỗi token phải khớp ít nhất 1 trường (OR), mọi token phải khớp (AND). Hãng tra qua ma_thuong_hieu.
    // $suggestMode (U04, gợi ý khi gõ): token cuối khớp TIỀN TỐ từ (`(^|\s)tok`), các token trước khớp ĐỦ từ;
    // hãng tra bằng map tên hãng trong cache (không thêm round-trip Atlas). $includeIngredients thêm các
    // trường thành phần (khớp chuỗi con như trước) để chatbot vẫn tìm theo hoạt chất.
    private function buildTokenSearchFilter(array $tokens, bool $suggestMode = false, bool $includeIngredients = false): array {
        $and = [];
        $lastIndex = count($tokens) - 1;
        foreach ($tokens as $i => $tok) {
            $isLast = $i === $lastIndex;
            $rx = $this->buildAccentInsensitiveRegex($tok, $suggestMode ? ($isLast ? 'prefix' : 'word') : 'substr');
            $rxCode = $suggestMode ? new \MongoDB\BSON\Regex('^' . preg_quote($tok, '/'), 'i') : $rx;
            $or = [
                ['ten_san_pham' => $rx],
                ['ma_san_pham' => $rxCode],
                ['thuong_hieu' => $rx],
                ['danh_muc_day_du' => $rx],
                ['loai_san_pham' => $rx],
                ['barcode' => $rxCode],
            ];
            if ($suggestMode && $includeIngredients) {
                $rxSub = $this->buildAccentInsensitiveRegex($tok);
                foreach (['thanh_phan', 'thanh_phan_full', 'thanh_phan_sach', 'thanh_phan_chinh'] as $field) {
                    $or[] = [$field => $rxSub];
                }
            }
            $brandIds = $suggestMode ? $this->brandIdsMatchingRegex($rx) : $this->brandIdsFromDb($rx);
            if (!empty($brandIds)) {
                $or[] = ['ma_thuong_hieu' => ['$in' => $brandIds]];
            }
            $and[] = ['$or' => $or];
        }
        return ['$and' => $and];
    }

    private function brandIdsFromDb(\MongoDB\BSON\Regex $rx): array {
        $brandIds = [];
        try {
            foreach ($this->db->thuong_hieu->find(['ten_thuong_hieu' => $rx], ['projection' => ['ma_thuong_hieu' => 1], 'limit' => 50]) as $b) {
                if (isset($b['ma_thuong_hieu'])) {
                    $brandIds[] = $b['ma_thuong_hieu'];
                }
            }
        } catch (\Throwable $e) {
            // Không tra được hãng thì vẫn tìm theo các trường còn lại
        }
        return $brandIds;
    }

    // Như brandIdsFromDb nhưng khớp trên map mã->tên hãng đã cache (file 10 phút), không gọi Atlas.
    private function brandIdsMatchingRegex(\MongoDB\BSON\Regex $rx): array {
        $pattern = '/' . $rx->getPattern() . '/iu';
        $ids = [];
        try {
            foreach ($this->cachedLookupMap('thuong_hieu') as $id => $name) {
                if ($name !== '' && @preg_match($pattern, $name) === 1) {
                    // Mã hãng trong san_pham có thể lưu số hoặc chuỗi: đưa cả hai dạng vào $in
                    $ids[] = ctype_digit((string)$id) ? (int)$id : (string)$id;
                    if (ctype_digit((string)$id)) {
                        $ids[] = (string)$id;
                    }
                    if (count($ids) >= 100) {
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Không có map hãng thì vẫn tìm theo các trường còn lại
        }
        return $ids;
    }

    // Map mã => tên của một collection tra cứu (thuong_hieu|danh_muc|xuat_xu), cùng nguồn cache với lookupName().
    /** Optional off-request warmup. Never reads product prices, stock or users. */
    public function prewarmPublicLookupMetadata(): array {
        $counts = [];
        foreach (array_keys(self::LOOKUP_SOURCES) as $collection) {
            $counts[$collection] = count($this->cachedLookupMap($collection));
        }
        return $counts;
    }

    private function cachedLookupMap(string $collection): array {
        [$prop, $idField, $nameField] = self::LOOKUP_SOURCES[$collection];
        if (self::${$prop} === null) {
            self::${$prop} = [];
            self::$lookupLoadedFromDb[$collection] = true;
            $fromDb = false;
            self::${$prop} = ProductQueryCache::remember('lookup:' . $collection, 600, function () use ($collection, $idField, $nameField, &$fromDb): array {
                $fromDb = true;
                return $this->loadLookupMap($collection, $idField, $nameField);
            });
            self::$lookupLoadedFromDb[$collection] = $fromDb;
        }
        return self::${$prop};
    }

    public function latest(int $limit = 8, bool $onlyVisibleOnWebsite = false, bool $excludeNonBeauty = false, bool $cardOnly = false): array {
        $valkeyKey = 'home:latest:' . $limit . ':' . ($onlyVisibleOnWebsite ? '1' : '0') . ':' . ($excludeNonBeauty ? '1' : '0');
        if ($cardOnly) $valkeyKey .= ':cards-v1';
        if (class_exists('CacheService')) {
            $cached = CacheService::getInstance()->get($valkeyKey);
            if (is_array($cached) && !empty($cached)) {
                return $cached;
            }
        }

        $cacheIdentity = [$limit, $onlyVisibleOnWebsite, $excludeNonBeauty];
        if ($cardOnly) $cacheIdentity[] = 'cards-v1';
        $cacheKey = 'latest:' . md5(serialize($cacheIdentity));
        $items = ProductQueryCache::remember($cacheKey, 120, function () use ($limit, $onlyVisibleOnWebsite, $excludeNonBeauty, $cardOnly): array {
            $filter = [];
            if ($onlyVisibleOnWebsite) {
                $filter = $this->availableProductFilter();
            }

            if ($excludeNonBeauty) {
                $nonBeautyRegex = new \MongoDB\BSON\Regex('răng|bàn chải|toothpaste', 'i');
                $beautyFilter = [
                    'loai_san_pham' => ['$not' => $nonBeautyRegex],
                    'danh_muc_day_du' => ['$not' => $nonBeautyRegex],
                    'ten_san_pham' => ['$not' => $nonBeautyRegex],
                ];
                $filter = count($filter) > 0 ? ['$and' => [$filter, $beautyFilter]] : $beautyFilter;
            }

            $options = [
                'sort' => ['ngay_tao' => -1, 'ma_san_pham' => -1],
                'limit' => $limit,
                'projection' => self::LISTING_PROJECTION,
            ];
            if ($cardOnly) {
                // Initial public cards do not render ingredients. Personalized
                // ranking/detail keep the complete listing through the default path.
                // Preserve every price/stock alias, gallery and image fallback.
                $options['projection'] += array_fill_keys(['thanh_phan','thanh_phan_chinh','thanh_phan_sach','thanh_phan_day_du'], 0);
            }

            $cursor = $this->db->san_pham->find($filter, $options);
            $items = [];
            foreach ($cursor as $doc) {
                $items[] = $this->normalizeProductRecord($doc);
            }
            return $items;
        });

        if (class_exists('CacheService') && !empty($items)) {
            CacheService::getInstance()->set($valkeyKey, $items, 600);
        }

        return $items;
    }


    public function getAllProducts(array $filters = [], int $limit = 100, ?string $sort = null): array {
        $limit = max(1, $limit);
        return ProductQueryCache::remember('allProducts:' . $limit, 600, function () use ($limit): array {
            $res = $this->paginateWithProjection(1, $limit, '', '', '', '', false, '', 'default', self::LISTING_PROJECTION);
            return $res['items'] ?? [];
        });
    }

    // Same admin filter/sort; product edits invalidate the shared catalog cache.
    public function getProductPickerOptions(int $limit = 2000): array {
        $limit = max(1, $limit);
        $database = method_exists($this->db, 'getDatabaseName') ? $this->db->getDatabaseName() : '';
        return ProductQueryCache::remember('adminPicker:' . $database . ':' . $limit, 60, function () use ($limit): array {
            return $this->paginateWithProjection(1, $limit, '', '', '', '', false, '', 'default', self::PICKER_PROJECTION)['items'] ?? [];
        });
    }

    // Lấy nhiều sản phẩm trong 1 query: [id string => product đã normalize] (không lọc hiển thị, giống findById)
    public function findManyByIds(array $ids, array $projection = []): array {
        $wanted = [];
        foreach ($ids as $id) {
            $id = trim((string)($id ?? ''));
            if ($id !== '') {
                $wanted[$id] = true;
            }
        }
        if (!$wanted) {
            return [];
        }
        $or = [];
        foreach (array_keys($wanted) as $id) {
            $or[] = $this->productFlexibleFilter($id);
        }
        $map = [];
        $products = [];
        foreach ($this->db->san_pham->find(['$or' => $or], $projection ? ['projection' => $projection] : []) as $doc) {
            $p = $this->normalizeProductRecord($doc);
            $products[] = $p;
            $key = (string)($p['ma_san_pham'] ?? $p['id'] ?? '');
            if ($key !== '' && !isset($map[$key])) {
                $map[$key] = $p;
            }
        }
        // Map thêm theo id gốc được yêu cầu (ma_san_pham / id / _id)
        foreach (array_keys($wanted) as $id) {
            if (isset($map[$id])) {
                continue;
            }
            foreach ($products as $p) {
                if ((string)($p['ma_san_pham'] ?? '') === $id || (string)($p['id'] ?? '') === $id || (string)($p['_id'] ?? '') === $id) {
                    $map[$id] = $p;
                    break;
                }
            }
        }
        return $map;
    }

    public function findReviewProductsBySkus(array $ids): array {
        $ids = array_values(array_unique($ids));
        if (!$ids) return [];
        $products = [];
        foreach ($this->db->san_pham->find(['$and' => [
            ['$or' => array_map(fn($id) => $this->buildProductIdQuery($id), $ids)],
            $this->visibleProductFilter(),
        ]], ['projection' => [
            '_id' => 0, 'ma_san_pham' => 1, 'id' => 1, 'ten_san_pham' => 1,
            'dung_tich' => 1, 'link_hinh_anh' => 1, 'hinh_anh' => 1,
        ]]) as $document) {
            $product = (array)$document;
            $sku = (string)($product['ma_san_pham'] ?? $product['id'] ?? '');
            $products[$sku] ??= $product;
        }
        return $products;
    }

    /**
     * Smart Search Bước 06: lấy SP đang bán theo danh sách mã (1 truy vấn $in), trả về ĐÚNG thứ tự $ids,
     * bỏ id không tìm thấy/ẩn. ma_san_pham trong Atlas là số nguyên (long) -> ép int.
     */
    public function findVisibleByIds(array $ids): array {
        $order = [];
        foreach ($ids as $id) {
            $id = trim((string)$id);
            if ($id !== '' && ctype_digit($id) && !isset($order[$id])) {
                $order[$id] = (int)$id;
            }
        }
        if (!$order) {
            return [];
        }
        $filter = ['$and' => [
            ['ma_san_pham' => ['$in' => array_values($order)]],
            $this->availableProductFilter(),
        ]];
        $byId = [];
        foreach ($this->db->san_pham->find($filter, ['projection' => self::LISTING_PROJECTION]) as $doc) {
            $p = $this->normalizeProductRecord($doc);
            $key = (string)($p['ma_san_pham'] ?? '');
            if ($key !== '' && !isset($byId[$key])) {
                $byId[$key] = $p;
            }
        }
        return self::orderByIds(array_keys($order), $byId);
    }

    /**
     * Lấy chỉ một vài trường danh sách (vd. nhãn thẻ) của SP đang bán theo mã, projection hẹp để nhẹ payload.
     * Trả về [ma_san_pham(string) => [field => list]]; id không tìm thấy/ẩn thì không có trong kết quả.
     */
    public function findTagFieldsByIds(array $ids, array $fields): array {
        $order = [];
        foreach ($ids as $id) {
            $id = trim((string)$id);
            if ($id !== '' && ctype_digit($id) && !isset($order[$id])) {
                $order[$id] = (int)$id;
            }
        }
        if (!$order || !$fields) {
            return [];
        }
        $filter = ['$and' => [
            ['ma_san_pham' => ['$in' => array_values($order)]],
            $this->availableProductFilter(),
        ]];
        $projection = ['_id' => 0, 'ma_san_pham' => 1];
        foreach ($fields as $f) {
            $projection[(string)$f] = 1;
        }
        $out = [];
        foreach ($this->db->san_pham->find($filter, ['projection' => $projection]) as $doc) {
            $row = (array)$doc;
            $key = (string)($row['ma_san_pham'] ?? '');
            if ($key === '' || isset($out[$key])) {
                continue;
            }
            foreach ($fields as $f) {
                $v = $row[$f] ?? [];
                $out[$key][$f] = is_iterable($v) ? array_values(is_array($v) ? $v : iterator_to_array($v)) : [];
            }
        }
        return $out;
    }

    /**
     * Fallback cho khối sản phẩm tương tự khi AI/Neo4j chưa có dữ liệu.
     * Chỉ đọc catalog hiện tại, ưu tiên cùng thương hiệu hoặc cùng danh mục.
     */
    public function findSimilarFallback(array $product, array $excludeIds = [], int $limit = 8): array {
        $limit = max(1, min(20, $limit));
        $exclude = [];
        foreach ($excludeIds as $id) {
            $id = trim((string)$id);
            if ($id !== '' && ctype_digit($id)) {
                $exclude[] = (int)$id;
            }
        }

        $similarOr = [];
        foreach (['ma_thuong_hieu', 'ma_danh_muc'] as $field) {
            $value = $product[$field] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $similarOr[] = [$field => $value];
            if (is_numeric($value)) {
                $similarOr[] = [$field => (int)$value];
            }
            $similarOr[] = [$field => (string)$value];
        }

        $brand = trim((string)($product['thuong_hieu'] ?? ''));
        if ($brand !== '') {
            $similarOr[] = ['thuong_hieu' => $this->exactTextRegex($brand)];
        }

        $category = trim((string)($product['loai_san_pham'] ?? $product['danh_muc'] ?? ''));
        if ($category !== '') {
            $similarOr[] = ['loai_san_pham' => $this->exactTextRegex($category)];
            $similarOr[] = ['danh_muc' => $this->exactTextRegex($category)];
        }

        $parts = [$this->availableProductFilter()];
        if ($exclude !== []) {
            $parts[] = ['ma_san_pham' => ['$nin' => array_values(array_unique($exclude))]];
        }
        if ($similarOr !== []) {
            $parts[] = ['$or' => $similarOr];
        }

        $items = [];
        foreach ($this->db->san_pham->find(
            count($parts) === 1 ? $parts[0] : ['$and' => $parts],
            [
                'sort' => ['so_luong_da_ban' => -1, 'so_luong_danh_gia' => -1, 'luot_xem' => -1, 'ma_san_pham' => -1],
                'limit' => max($limit, 12),
                'projection' => self::LISTING_PROJECTION,
            ]
        ) as $doc) {
            $items[] = $this->normalizeProductRecord($doc);
            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    /** Hàm thuần: sắp $byId (map id => sp) theo thứ tự $ids, bỏ id thiếu. */
    public static function orderByIds(array $ids, array $byId): array {
        $out = [];
        foreach ($ids as $id) {
            $id = (string)$id;
            if (isset($byId[$id])) {
                $out[] = $byId[$id];
            }
        }
        return $out;
    }

    /** SP bán chạy (so_luong_da_ban giảm dần), chỉ SP đang bán. Dùng làm fallback khi Flask lỗi. */
    public function bestSellers(int $limit = 8): array {
        $limit = max(1, min(24, $limit));
        return ProductQueryCache::remember('search:bestSellers:' . $limit, 300, function () use ($limit): array {
            $items = [];
            $cursor = $this->db->san_pham->find($this->availableProductFilter(), [
                'sort' => ['so_luong_da_ban' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],
                'limit' => $limit,
                'projection' => self::LISTING_PROJECTION,
            ]);
            foreach ($cursor as $doc) {
                $items[] = $this->normalizeProductRecord($doc);
            }
            return $items;
        });
    }

    public function find($id, bool $onlyVisibleOnWebsite = false) {
        $filter = $this->productFlexibleFilter($id);
        
        if ($onlyVisibleOnWebsite) {
            $filter = ['$and' => [$filter, $this->visibleProductFilter()]];
        }

        $product = $this->db->san_pham->findOne($filter);

        if (!$product) {
            return false;
        }

        return $this->normalizeProductRecord($product);
    }

    public function findById($id, bool $onlyVisibleOnWebsite = false) {
        return $this->find($id, $onlyVisibleOnWebsite);
    }

    /** Public display snapshot. Purchases must continue using find/findById. */
    public function findForDisplay($id) {
        if (!class_exists('CacheService')) return $this->find($id, true);
        $entry = CacheService::getInstance()->rememberPublicData(
            'catalog:detail:v1:' . hash('sha256', (string)$id), 30, 60,
            fn(): array => ['product' => $this->find($id, true)]
        );
        return $entry['product'];
    }

    public function findVisibleByIdsForDisplay(array $ids): array {
        $key = 'catalog:visible:v1:' . hash('sha256', json_encode(array_values($ids)));
        return self::catalogCacheRemember($key, 60, fn(): array => $this->findVisibleByIds($ids));
    }

    /** Homepage labels need no descriptions, images or product hydration. */
    public function findCardTagsForDisplay(array $ids): array {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'ctype_digit')));
        sort($ids, SORT_STRING);
        if (!$ids) return [];
        return self::catalogCacheRemember('catalog:card-tags:v1:' . hash('sha256', serialize($ids)), 60, function () use ($ids): array {
            $fields = ['cong_dung_keys', 'loai_da_keys', 'van_de_da_keys'];
            $projection = ['ma_san_pham'=>1] + array_fill_keys($fields, 1);
            $result = [];
            foreach ($this->db->san_pham->find(['$and'=>[
                ['ma_san_pham'=>['$in'=>array_map('intval', $ids)]], $this->availableProductFilter(),
            ]], ['projection'=>$projection]) as $document) {
                $row = (array)$document; $key = (string)($row['ma_san_pham'] ?? '');
                if ($key === '') continue;
                foreach ($fields as $field) {
                    $value = $row[$field] ?? [];
                    $result[$key][$field] = is_iterable($value) ? array_values(is_array($value) ? $value : iterator_to_array($value)) : [];
                }
            }
            return $result;
        });
    }

    /** U11: đẩy sự kiện đổi catalog (Redis Stream) cho worker đồng bộ Neo4j/Chroma/cache. Không bao giờ ném lỗi. */
    private function emitCatalogEvent(string $type, string $id, array $extra = []): void {
        try {
            CatalogEvents::publish($type, $id, $extra + ['source' => 'admin']);
        } catch (Throwable $e) {
            error_log('emitCatalogEvent: ' . get_class($e));
        }
    }

    public function updateProductVisibility(string $id, string $status): bool {
        $this->setError(null);
        $id = trim($id);
        if ($id === '') {
            $this->setError('Thieu ma san pham can cap nhat.');
            return false;
        }

        $normalizedStatus = $this->normalizeProductVisibilityStatus($status);
        $payload = [
            'trang_thai' => $normalizedStatus,
            'status' => $normalizedStatus,
            'updated_at' => new \MongoDB\BSON\UTCDateTime(),
        ];

        try {
            $filter = $this->productFlexibleFilter($id);
            $result = $this->db->san_pham->updateMany($filter, ['$set' => $payload]);
            if ($result->getMatchedCount() > 0) {
                self::invalidateProductCache($id);
                $this->emitCatalogEvent(CatalogEvents::visibilityType($normalizedStatus), $id, ['reason' => 'visibility']);
                return true;
            }
            $this->setError('Khong tim thay san pham can cap nhat.');
            return false;
        } catch (Throwable $e) {
            error_log('updateProductVisibility failed: ' . $e->getMessage());
            $this->setError('Không thể cập nhật trạng thái sản phẩm.');
            return false;
        }
    }

    public function tangLuotXem(string $id): ?int {
        // Ưu tiên đệm vào Redis local (job nền ghi dồn sang Mongo); Redis không có thì ghi thẳng Mongo.
        if (!class_exists('ProductViewCounter') && is_file(dirname(__DIR__) . '/services/ProductViewCounter.php')) {
            require_once dirname(__DIR__) . '/services/ProductViewCounter.php';
        }
        if (class_exists('ProductViewCounter')) {
            $pending = ProductViewCounter::record($id);
            if ($pending !== null) {
                return $pending;
            }
        }
        $filter = ['ma_san_pham' => $id];
        $update = ['$inc' => ['luot_xem' => 1]];
        
        $result = $this->db->san_pham->updateOne($filter, $update);
        if ($result->getModifiedCount() === 0 && is_numeric($id)) {
            $this->db->san_pham->updateOne(['ma_san_pham' => (int) $id], $update);
        }
        return null;
    }

    /** Display-only hierarchy. Admin validation keeps the authoritative method. */
    public function getCategoryHierarchyForDisplay(): array {
        return self::catalogCacheRemember('catalog:hierarchy:v1',120,fn(): array => $this->getCanonicalCategoryHierarchy());
    }

    public function getCanonicalCategoryHierarchy(): array {
        if (self::$categoryHierarchyCache !== null) {
            return self::$categoryHierarchyCache;
        }

        $cursor = $this->db->danh_muc->find([
            'trang_thai' => ['$nin' => ['inactive', 'hidden', 'disabled', 'off', '0']]
        ]);

        $byId = [];
        $children = [];
        $roots = [];

        foreach ($cursor as $doc) {
            $cat = (array)$doc;
            if (!isset($cat['ma_danh_muc']) || !is_numeric($cat['ma_danh_muc'])) {
                continue;
            }
            $id = (int)$cat['ma_danh_muc'];
            $cat['ma_danh_muc'] = $id;
            $cat['ten_danh_muc'] = trim((string)($cat['ten_danh_muc'] ?? $cat['danh_muc_day_du'] ?? ''));
            $cat['parent_id'] = (isset($cat['parent_id']) && $cat['parent_id'] !== null && $cat['parent_id'] !== '' && is_numeric($cat['parent_id']))
                ? (int)$cat['parent_id']
                : null;
            $cat['level'] = isset($cat['level']) && is_numeric($cat['level']) ? (int)$cat['level'] : 1;
            $cat['thu_tu_hien_thi'] = isset($cat['thu_tu_hien_thi']) && is_numeric($cat['thu_tu_hien_thi']) ? (int)$cat['thu_tu_hien_thi'] : 999;
            $byId[$id] = $cat;
        }

        foreach ($byId as $id => $cat) {
            $pid = $cat['parent_id'];
            if ($pid !== null && isset($byId[$pid]) && $pid !== $id) {
                $children[$pid][] = $id;
            } else {
                $roots[] = $id;
            }
        }

        $sortFn = function (int $a, int $b) use ($byId): int {
            $orderA = $byId[$a]['thu_tu_hien_thi'] ?? 999;
            $orderB = $byId[$b]['thu_tu_hien_thi'] ?? 999;
            if ($orderA !== $orderB) {
                return $orderA <=> $orderB;
            }
            return $a <=> $b;
        };

        usort($roots, $sortFn);
        foreach ($children as $pid => &$cList) {
            usort($cList, $sortFn);
        }
        unset($cList);

        $leafIdsByNode = [];
        $collectLeaves = function (int $nodeId, array $visited = []) use (&$collectLeaves, $byId, $children, &$leafIdsByNode): array {
            if (isset($leafIdsByNode[$nodeId])) {
                return $leafIdsByNode[$nodeId];
            }
            if (isset($visited[$nodeId]) || !isset($byId[$nodeId])) {
                return [];
            }
            $visited[$nodeId] = true;
            $node = $byId[$nodeId];
            $nodeChildren = $children[$nodeId] ?? [];
            $leaves = [];

            if (empty($nodeChildren) || !empty($node['is_leaf'])) {
                if (empty($nodeChildren)) {
                    $leaves[] = $nodeId;
                }
            }
            foreach ($nodeChildren as $childId) {
                foreach ($collectLeaves($childId, $visited) as $leafId) {
                    $leaves[] = $leafId;
                }
            }
            $leaves = array_values(array_unique($leaves));
            $leafIdsByNode[$nodeId] = $leaves;
            return $leaves;
        };

        foreach (array_keys($byId) as $id) {
            $collectLeaves($id);
        }

        self::$categoryHierarchyCache = [
            'by_id' => $byId,
            'children' => $children,
            'roots' => $roots,
            'leaf_ids_by_node' => $leafIdsByNode,
        ];

        return self::$categoryHierarchyCache;
    }

    public function isLeafCategory($categoryId): bool {
        if ($categoryId === null || $categoryId === '' || !is_numeric($categoryId)) {
            return false;
        }
        $id = (int)$categoryId;
        $hierarchy = $this->getCanonicalCategoryHierarchy();
        if (!isset($hierarchy['by_id'][$id])) {
            return false;
        }
        $cat = $hierarchy['by_id'][$id];
        $hasChildren = !empty($hierarchy['children'][$id]);
        if ($hasChildren) {
            return false;
        }
        if (array_key_exists('is_leaf', $cat) && $cat['is_leaf'] === false) {
            return false;
        }
        return true;
    }

    private function normalizeCategoryMatchKey(string $val): string {
        $val = mb_strtolower(trim($val), 'UTF-8');
        $val = preg_replace('/\s+/', ' ', $val);
        return $val;
    }

    public function resolveCategoryLeafIds(string $cap1Val = '', string $cap2Val = ''): array {
        $hierarchy = $this->getCanonicalCategoryHierarchy();
        $byId = $hierarchy['by_id'];
        $leafIdsByNode = $hierarchy['leaf_ids_by_node'];

        $cap1Val = trim($cap1Val);
        $cap2Val = trim($cap2Val);
        if ($cap1Val === '' && $cap2Val === '') {
            return [];
        }

        $matchesNode = function (array $cat, string $query): bool {
            $qNorm = $this->normalizeCategoryMatchKey($query);
            if ($qNorm === '') return false;
            if (is_numeric($query) && (int)$query === (int)$cat['ma_danh_muc']) {
                return true;
            }
            $nameNorm = $this->normalizeCategoryMatchKey((string)($cat['ten_danh_muc'] ?? ''));
            if ($nameNorm === $qNorm) {
                return true;
            }
            $slugNorm = $this->normalizeCategoryMatchKey((string)($cat['slug'] ?? ''));
            if ($slugNorm !== '' && $slugNorm === $qNorm) {
                return true;
            }
            return false;
        };

        $isDescendantOrSelf = function (int $nodeId, int $ancestorId) use ($byId): bool {
            $cur = $nodeId;
            $guard = 0;
            while ($cur !== null && isset($byId[$cur]) && $guard < 10) {
                if ($cur === $ancestorId) {
                    return true;
                }
                $cur = $byId[$cur]['parent_id'] ?? null;
                $guard++;
            }
            return false;
        };

        $matchedCap1Ids = [];
        if ($cap1Val !== '') {
            foreach ($byId as $id => $cat) {
                if ($matchesNode($cat, $cap1Val)) {
                    $matchedCap1Ids[] = $id;
                }
            }
        }

        $targetNodeIds = [];
        if ($cap2Val !== '') {
            foreach ($byId as $id => $cat) {
                if ($matchesNode($cat, $cap2Val)) {
                    if (!empty($matchedCap1Ids)) {
                        foreach ($matchedCap1Ids as $c1Id) {
                            if ($isDescendantOrSelf($id, $c1Id)) {
                                $targetNodeIds[] = $id;
                                break;
                            }
                        }
                    } else {
                        $targetNodeIds[] = $id;
                    }
                }
            }
            // Fallback: if cap2Val matched a valid category node even without strict cap1 ancestor
            if (empty($targetNodeIds)) {
                foreach ($byId as $id => $cat) {
                    if ($matchesNode($cat, $cap2Val)) {
                        $targetNodeIds[] = $id;
                    }
                }
            }
        } else {
            $targetNodeIds = $matchedCap1Ids;
        }

        if (empty($targetNodeIds)) {
            return [];
        }

        $leafIds = [];
        foreach ($targetNodeIds as $nodeId) {
            foreach ($leafIdsByNode[$nodeId] ?? [] as $leafId) {
                $leafIds[] = (int)$leafId;
                $leafIds[] = (string)$leafId;
            }
        }

        return array_values(array_unique($leafIds, SORT_REGULAR));
    }

    public function menuTree(int $cap2LimitEach = 14): array {
        if (self::$menuTreeCache !== null) {
            return self::$menuTreeCache;
        }

        $cacheKey = 'menu:tree:' . $cap2LimitEach;
        if (class_exists('CacheService')) {
            $cached = CacheService::getInstance()->get($cacheKey);
            if (is_array($cached) && !empty($cached)) {
                self::$menuTreeCache = $cached;
                return $cached;
            }
        }

        $tree = ProductQueryCache::remember('menuTree:' . $cap2LimitEach, 600, function () use ($cap2LimitEach): array {
            $hierarchy = $this->getCanonicalCategoryHierarchy();
            $byId = $hierarchy['by_id'];
            $children = $hierarchy['children'];
            $roots = $hierarchy['roots'];
            $leafIdsByNode = $hierarchy['leaf_ids_by_node'];

            // Aggregate direct product counts from san_pham.ma_danh_muc
            $countPipeline = [
                ['$match' => $this->availableProductFilter()],
                ['$group' => [
                    '_id' => '$ma_danh_muc',
                    'so_luong' => ['$sum' => 1]
                ]]
            ];
            $countCursor = $this->db->san_pham->aggregate($countPipeline);
            $directCounts = [];
            foreach ($countCursor as $row) {
                if ($row['_id'] !== null && $row['_id'] !== '' && is_numeric($row['_id'])) {
                    $cid = (int)$row['_id'];
                    $directCounts[$cid] = ($directCounts[$cid] ?? 0) + (int)$row['so_luong'];
                }
            }

            if (!$children) {
                $groups = [];
                arsort($directCounts);
                foreach ($directCounts as $id => $count) {
                    $category = $byId[$id] ?? null;
                    if (!($category['ten_danh_muc'] ?? '')) {
                        continue;
                    }
                    $groups[] = [
                        'id' => $id,
                        'name' => $category['ten_danh_muc'],
                        'slug' => (string)($category['slug'] ?? ''),
                        'is_leaf' => true,
                        'direct_count' => $count,
                        'recursive_count' => $count,
                        'children' => [],
                    ];
                    if (count($groups) >= $cap2LimitEach) {
                        break;
                    }
                }
                return $groups ? ['Danh mục' => [
                    'root_id' => null,
                    'root_name' => 'Danh mục',
                    'total_count' => array_sum(array_column($groups, 'direct_count')),
                    'groups' => $groups,
                ]] : [];
            }

            $tree = [];
            foreach ($roots as $rootId) {
                $rootCat = $byId[$rootId] ?? null;
                if (!$rootCat) continue;
                $c1Name = $rootCat['ten_danh_muc'];
                if ($c1Name === '') continue;

                $level2Ids = $children[$rootId] ?? [];
                if (!$level2Ids) {
                    $count = (int)($directCounts[$rootId] ?? 0);
                    $tree[$c1Name] = ['root_id' => (int)$rootId, 'root_name' => $c1Name,
                        'total_count' => $count, 'groups' => [[
                            'id' => (int)$rootId, 'name' => $c1Name, 'slug' => (string)($rootCat['slug'] ?? ''),
                            'is_leaf' => true, 'direct_count' => $count, 'recursive_count' => $count, 'children' => [],
                        ]]];
                    continue;
                }
                $groups = [];
                $rootSum = 0;
                $legacyFlat = [];

                foreach ($level2Ids as $l2Id) {
                    $l2Cat = $byId[$l2Id] ?? null;
                    if (!$l2Cat) continue;
                    $c2Name = $l2Cat['ten_danh_muc'];
                    if ($c2Name === '') continue;

                    $isLeaf = empty($children[$l2Id]);
                    $leaves = $leafIdsByNode[$l2Id] ?? [];
                    $recSum = 0;
                    foreach ($leaves as $leafId) {
                        $recSum += $directCounts[$leafId] ?? 0;
                    }

                    $childItems = [];
                    if (!$isLeaf && !empty($children[$l2Id])) {
                        foreach ($children[$l2Id] as $l3Id) {
                            if (count($childItems) >= $cap2LimitEach) {
                                break;
                            }
                            $l3Cat = $byId[$l3Id] ?? null;
                            if (!$l3Cat) continue;
                            $childCount = $directCounts[$l3Id] ?? 0;
                            $childItems[] = [
                                'id' => (int)$l3Id,
                                'name' => $l3Cat['ten_danh_muc'],
                                'slug' => (string)($l3Cat['slug'] ?? ''),
                                'is_leaf' => true,
                                'count' => (int)$childCount
                            ];
                        }
                    }

                    $groupData = [
                        'id' => (int)$l2Id,
                        'name' => $c2Name,
                        'slug' => (string)($l2Cat['slug'] ?? ''),
                        'is_leaf' => $isLeaf,
                        'direct_count' => (int)($directCounts[$l2Id] ?? 0),
                        'recursive_count' => (int)$recSum,
                        'children' => $childItems
                    ];

                    $groups[] = $groupData;
                    $rootSum += $recSum;
                    $legacyFlat[$c2Name] = (int)$recSum;
                }

                if (!empty($groups) || $rootSum > 0) {
                    $tree[$c1Name] = array_merge([
                        'root_id' => (int)$rootId,
                        'root_name' => $c1Name,
                        'total_count' => (int)$rootSum,
                        'groups' => $groups,
                    ], $legacyFlat);
                }
            }

            return $tree;
        });

        self::$menuTreeCache = $tree;
        if (class_exists('CacheService') && !empty($tree)) {
            CacheService::getInstance()->set($cacheKey, $tree, 3600);
        }
        return $tree;
    }

    /**
     * Các danh mục dùng cho homepage phải đi từ cây danh_muc canonical và có
     * ít nhất một sản phẩm đang bán. Ảnh đại diện lấy từ chính sản phẩm đó,
     * không dùng artwork tĩnh hay ảnh sinh tự động.
     */
    public function homepageCategoryCards(int $limit = 12): array {
        $limit = max(1, min(24, $limit));
        return ProductQueryCache::remember('home:category_cards:v4:' . $limit, 1800, function () use ($limit): array {
            $tree = $this->menuTree();
            $hierarchy = $this->getCanonicalCategoryHierarchy();
            $groups = [];
            foreach ($tree as $rootItem) {
                foreach ((array)($rootItem['groups'] ?? []) as $group) {
                    $id = (int)($group['id'] ?? 0);
                    $name = trim((string)($group['name'] ?? ''));
                    if ($id <= 0 || $name === '') continue;
                    $leaves = array_values(array_unique(array_map('intval',
                        (array)($hierarchy['leaf_ids_by_node'][$id] ?? [$id]))));
                    if ($leaves !== []) $groups[] = ['id'=>$id,'name'=>$name,'leaves'=>$leaves,
                        'count'=>max(0,(int)($group['recursive_count'] ?? $group['direct_count'] ?? 0))];
                }
            }
            $cards = [];
            // Preserve top 12 and PHP stock semantics. Transfer only candidate
            // identity/stock first; hydrate just the chosen image cards once.
            $candidateProjection = array_intersect_key(self::CARD_PROJECTION, array_fill_keys([
                'ma_san_pham','id','trang_thai','trang_thai_kho','so_luong_ton_kho','so_luong_ton','ton_kho',
            ], true));
            foreach (array_chunk($groups,24) as $batch) {
                $facets = []; $allLeaves = [];
                foreach ($batch as $index=>$group) {
                    $allLeaves = array_merge($allLeaves,$group['leaves']);
                    $facets['g'.$index] = [
                        ['$match'=>['ma_danh_muc'=>['$in'=>$group['leaves']]]],
                        ['$limit'=>12],
                    ];
                }
                $rows = $this->db->san_pham->aggregate([
                    ['$match'=>['$and'=>[$this->availableProductFilter(),
                        ['ma_danh_muc'=>['$in'=>array_values(array_unique($allLeaves))]]]]],
                    // One shared ordering preserves the relative order in every
                    // category. Drop descriptions before duplicating into facets.
                    ['$sort'=>['so_luong_da_ban'=>-1,'so_luong_danh_gia'=>-1,'ma_san_pham'=>-1]],
                    ['$project'=>$candidateProjection + ['ma_danh_muc'=>1]],
                    ['$facet'=>$facets],
                ]);
                $result = [];
                foreach ($rows as $row) { $result = (array)$row; break; }
                $chosen = [];
                foreach ($batch as $index=>$group) {
                    foreach ($result['g'.$index] ?? [] as $doc) {
                        $product = $this->normalizeProductRecord($doc);
                        if (!$this->isProductAvailable($product)) continue;
                        $chosen[] = ['group'=>$group,'object_id'=>$product['_id']];
                        break;
                    }
                    if (count($cards) + count($chosen) >= $limit) break;
                }
                if ($chosen) {
                    $products = [];
                    foreach ($this->db->san_pham->find(['$and'=>[
                        ['_id'=>['$in'=>array_column($chosen,'object_id')]], $this->availableProductFilter(),
                    ]], ['projection'=>self::CARD_PROJECTION]) as $doc) {
                        $product = $this->normalizeProductRecord($doc);
                        if ($this->isProductAvailable($product)) $products[(string)$product['_id']] = $product;
                    }
                    foreach ($chosen as $selection) {
                        $product = $products[(string)$selection['object_id']] ?? null;
                        if (!$product) continue;
                        $group = $selection['group'];
                        $cards[] = ['id'=>$group['id'],'name'=>$group['name'],'count'=>$group['count'],'product'=>$product];
                    }
                }
                if (count($cards) >= $limit) return $cards;
            }
            return $cards;
        });
    }

    /**
     * Thương hiệu homepage được gom từ các sản phẩm thật đang bán. Sản phẩm
     * bán chạy nhất của mỗi thương hiệu làm ảnh đại diện; không gán ảnh theo
     * tên thương hiệu và không tạo dữ liệu nếu catalog không có.
     */
    public function homepageBrandCards(int $limit = 12): array {
        $limit = max(1, min(24, $limit));

        return ProductQueryCache::remember('home:brand_cards:v3:' . $limit, 1800, function () use ($limit): array {
            $brandNames = [];
            foreach ($this->listBrandOptions() as $brand) {
                $brandId = trim((string)($brand['ma_thuong_hieu'] ?? ''));
                $brandName = trim((string)($brand['ten_thuong_hieu'] ?? ''));
                if ($brandId !== '' && $brandName !== '') {
                    $brandNames[$brandId] = $brandName;
                }
            }

            $pipeline = [
                ['$match' => [
                    '$and' => [
                        $this->availableProductFilter(),
                        ['$or' => [
                            ['thuong_hieu' => ['$exists' => true, '$ne' => '']],
                            ['ma_thuong_hieu' => ['$exists' => true, '$ne' => '']],
                        ]],
                    ],
                ]],
                ['$sort' => ['so_luong_da_ban' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1]],
                ['$group' => [
                    '_id' => ['$cond' => [
                        ['$ne' => [
                            ['$ifNull' => ['$thuong_hieu', '']],
                            '',
                        ]],
                        ['$ifNull' => ['$thuong_hieu', '']],
                        '$ma_thuong_hieu',
                    ]],
                    'count' => ['$sum' => 1],
                    'product' => ['$first' => [
                        'ma_san_pham' => '$ma_san_pham',
                        'ten_san_pham' => '$ten_san_pham',
                        'thuong_hieu' => '$thuong_hieu',
                        'ma_thuong_hieu' => '$ma_thuong_hieu',
                        'link_hinh_anh' => '$link_hinh_anh',
                        'hinh_anh' => '$hinh_anh',
                        'image_url' => '$image_url',
                        'image' => '$image',
                    ]],
                ]],
                ['$sort' => ['count' => -1, '_id' => 1]],
                ['$limit' => $limit * 2],
            ];

            $cards = [];
            foreach ($this->db->san_pham->aggregate($pipeline) as $row) {
                $rawKey = trim((string)($row['_id'] ?? ''));
                $name = is_numeric($rawKey) ? ($brandNames[$rawKey] ?? '') : $rawKey;
                if ($name === '') {
                    continue;
                }
                $product = (array)($row['product'] ?? []);
                $cards[] = [
                    'id' => $rawKey,
                    'name' => $name,
                    'count' => max(0, (int)($row['count'] ?? 0)),
                    'product' => $product,
                ];
                if (count($cards) >= $limit) {
                    break;
                }
            }

            return $cards;
        });
    }

    /**
     * Tổng hợp lượng mua trong các đơn hoàn thành của 30 ngày gần nhất.
     * Không dùng so_luong_da_ban tích lũy làm nguồn cho nhãn "bán chạy".
     * Kết quả được cache 6 giờ; sản phẩm vẫn phải còn hiển thị và còn bán được.
     */
    public function recentTopSellers(int $limit = 16, int $days = 30): array {
        $limit = max(1, min(40, $limit));
        $days = max(1, min(90, $days));
        $cacheKey = 'home:recent_top_sellers:v1:' . $days . ':' . $limit;

        return ProductQueryCache::remember($cacheKey, 21600, function () use ($limit, $days): array {
            $cutoff = new \MongoDB\BSON\UTCDateTime((time() - ($days * 86400)) * 1000);
            $completedStatuses = ['completed', 'Hoàn thành', 'Hoan thanh', 'Đã hoàn thành', 'Da hoan thanh'];
            $orderFilter = [
                '$and' => [
                    ['$or' => [
                        ['trang_thai_normalized' => 'completed'],
                        ['trang_thai' => ['$in' => $completedStatuses]],
                    ]],
                    ['$or' => [
                        ['ngay_dat' => ['$gte' => $cutoff]],
                        ['created_at' => ['$gte' => $cutoff]],
                    ]],
                ],
            ];

            $orderIds = [];
            foreach ($this->db->hoa_don->find($orderFilter, [
                'projection' => [
                    'ma_hoa_don' => 1,
                    'trang_thai' => 1,
                    'trang_thai_normalized' => 1,
                    'return_status' => 1,
                    'refund_status' => 1,
                ],
                'limit' => 10000,
            ]) as $order) {
                $orderState = OrderTabs::fold(implode(' ', array_filter([
                    $order['return_status'] ?? '',
                    $order['refund_status'] ?? '',
                ], static fn($value): bool => trim((string)$value) !== '')));
                if ($orderState !== '' && preg_match('/cancel|return|refund|huy|tra hang|hoan tra|hoan tien/', $orderState)) {
                    continue;
                }
                $orderId = trim((string)($order['ma_hoa_don'] ?? ''));
                if ($orderId !== '') {
                    $orderIds[$orderId] = is_numeric($orderId) ? (int)$orderId : $orderId;
                }
            }
            if ($orderIds === []) {
                return [];
            }

            $quantities = [];
            foreach ($this->db->chi_tiet_hoa_don->find([
                'ma_hoa_don' => ['$in' => array_values($orderIds)],
            ]) as $item) {
                $lineStatus = OrderTabs::fold((string)(
                    $item['trang_thai'] ?? $item['return_status'] ?? $item['refund_status'] ?? ''
                ));
                if ($lineStatus !== '' && preg_match('/cancel|return|refund|huy|tra|hoan tra|hoan tien/', $lineStatus)) {
                    continue;
                }
                $productId = trim((string)(
                    $item['ma_san_pham'] ?? $item['id_san_pham'] ?? $item['product_id'] ?? ''
                ));
                $quantity = (int)($item['so_luong'] ?? $item['quantity'] ?? 0);
                if ($productId === '' || $quantity <= 0) {
                    continue;
                }
                $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
            }
            if ($quantities === []) {
                return [];
            }

            $products = $this->findManyByIds(array_keys($quantities));
            $ranked = [];
            foreach ($quantities as $productId => $quantity) {
                $product = $products[$productId] ?? null;
                if (!is_array($product) || !$this->isProductAvailable($product)) {
                    continue;
                }
                $product['homepage_sales_30d'] = $quantity;
                $ranked[] = $product;
            }

            usort($ranked, static function (array $left, array $right): int {
                $qtyCompare = (int)($right['homepage_sales_30d'] ?? 0) <=> (int)($left['homepage_sales_30d'] ?? 0);
                if ($qtyCompare !== 0) {
                    return $qtyCompare;
                }
                return strnatcasecmp(
                    (string)($left['ten_san_pham'] ?? ''),
                    (string)($right['ten_san_pham'] ?? '')
                );
            });

            return array_slice($ranked, 0, $limit);
        });
    }

    public function paginate(int $page, int $perPage, string $q = '', string $cap1Val = '', string $cap2Val = '', string $statusFilter = '', bool $onlyVisibleOnWebsite = false, string $stockStatusFilter = '', string $sort = 'default', array $extra = []): array {
        // Trang public không render mo_ta/thanh_phan_full/hdsd -> bỏ khỏi projection; admin giữ full doc
        return $this->paginateWithProjection($page, $perPage, $q, $cap1Val, $cap2Val, $statusFilter, $onlyVisibleOnWebsite, $stockStatusFilter, $sort, $onlyVisibleOnWebsite ? self::LISTING_PROJECTION : null, $extra);
    }

    /** Listing cards only; detail, admin and recommendation ingredient data keep their existing projections. */
    public function paginateCatalogCards(int $page, int $perPage, string $q, string $cap1, string $cap2, string $sort, array $extra = []): array {
        $projection = self::CARD_PROJECTION + array_fill_keys([
            'so_luong_kho', 'so_luong', 'stock', 'quantity', 'status',
        ], 1);
        return $this->paginateWithProjection($page, $perPage, $q, $cap1, $cap2, '', true, '', $sort, $projection, $extra);
    }

    private function paginateWithProjection(int $page, int $perPage, string $q, string $cap1Val, string $cap2Val, string $statusFilter, bool $onlyVisibleOnWebsite, string $stockStatusFilter, string $sort, ?array $projection, array $extra = []): array {
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $skip = ($page - 1) * $perPage;
        
        $filter = [];

        $searchTokens = is_numeric(trim($q)) ? [] : self::tokenizeSearchQuery($q);
        if (!empty($searchTokens)) {
            $filter = $this->buildTokenSearchFilter($searchTokens);
        } elseif (trim($q) !== '') {
            // q là số (mã SP) hoặc chỉ toàn stopword: giữ hành vi cũ nguyên cụm
            $regex = $this->buildSearchRegex($q);
            $filter['$or'] = [
                ['ten_san_pham' => $regex],
                ['ma_san_pham' => $regex],
                ['thuong_hieu' => $regex],
                ['danh_muc_day_du' => $regex],
                ['loai_san_pham' => $regex],
                ['barcode' => $regex],
            ];
            if (is_numeric(trim($q))) {
                $filter['$or'][] = ['ma_san_pham' => (int)trim($q)];
            }
        }

        // Nếu $extra['categories'] đã mang danh mục (nhiều lá) thì không áp cap1/cap2 lần nữa
        if (($cap1Val !== '' || $cap2Val !== '') && empty($extra['categories'])) {
            $leafIds = $this->resolveCategoryLeafIds($cap1Val, $cap2Val);
            if (!empty($leafIds)) {
                $filter['ma_danh_muc'] = ['$in' => $leafIds];
            } else {
                // Backward compatibility fallback if unmapped category string is queried
                $searchCat = trim($cap1Val . ' -> ' . $cap2Val, ' -> ');
                $filter['danh_muc_day_du'] = $this->buildSearchRegex($searchCat);
            }
        }

        // Bộ lọc phụ (hãng/giá/loại da/...): AND thêm vào, không ghi đè khóa sẵn có
        if (!empty($extra)) {
            $extraParts = $this->buildCatalogExtraFilter($extra);
            if (!empty($extraParts)) {
                $filter = empty($filter) ? ['$and' => $extraParts] : ['$and' => array_merge([$filter], $extraParts)];
            }
        }

        if ($onlyVisibleOnWebsite) {
            $filter = empty($filter) ? $this->availableProductFilter() : ['$and' => [$filter, $this->availableProductFilter()]];
        } elseif (in_array(strtolower(trim($statusFilter)), ['active', 'inactive'])) {
            if ($statusFilter === 'active') {
                $filter['trang_thai'] = ['$nin' => ['inactive', 'hidden', 'tam_an', 'taman', 'disabled', 'off', '0']];
            } else {
                $filter['trang_thai'] = ['$in' => ['inactive', 'hidden', 'tam_an', 'taman', 'disabled', 'off', '0']];
            }
        }

        $stockStatusFilter = strtolower(trim($stockStatusFilter));
        if (in_array($stockStatusFilter, ['con_hang', 'het_hang'], true)) {
            $stockFilter = $stockStatusFilter === 'con_hang'
                ? ['$or' => [['so_luong_ton_kho' => ['$gt' => 0]], ['trang_thai_kho' => 'con_hang']]]
                : ['$or' => [['so_luong_ton_kho' => ['$lte' => 0]], ['trang_thai_kho' => 'het_hang']]];
            $filter = empty($filter) ? $stockFilter : ['$and' => [$filter, $stockFilter]];
        }

        // U05: trang công khai + có từ khóa + sort mặc định -> xếp theo độ phù hợp (aggregate). Admin/sort khác giữ find().
        if ($onlyVisibleOnWebsite && !empty($searchTokens) && $this->isDefaultSort($sort) && self::rankingEnabled()) {
            try {
                return $this->paginateRanked($filter, $searchTokens, $skip, $perPage, $projection);
            } catch (\Throwable $e) {
                error_log('[SEARCH_RANK] aggregate failed, falling back to find(): ' . get_class($e));
            }
        }

        $total = $this->db->san_pham->countDocuments($filter);
        
        $options = [
            'sort' => $this->buildProductSort($sort, ['ma_san_pham' => -1]),
            'skip' => $skip,
            'limit' => $perPage
        ];
        if ($projection !== null) {
            $options['projection'] = $projection;
        }

        $cursor = $this->db->san_pham->find($filter, $options);
        $items = [];
        foreach ($cursor as $doc) {
            $items[] = $this->normalizeProductRecord($doc);
        }

        return ['items' => $items, 'total' => $total];
    }

    /** Hãng (tên, không phân biệt hoa thường) -> ma_thuong_hieu; không có -> null. Tách riêng để phần còn lại test không cần DB. */
    public function resolveBrandId(string $name): ?int {
        $needle = mb_strtolower(trim($name), 'UTF-8');
        if ($needle === '') {
            return null;
        }
        foreach ($this->cachedLookupMap('thuong_hieu') as $id => $brandName) {
            if (mb_strtolower(trim((string)$brandName), 'UTF-8') === $needle && is_numeric($id)) {
                return (int)$id;
            }
        }
        return null;
    }

    /** Tên các hãng (không rỗng) trong bảng thuong_hieu, dùng để nhận diện hãng ngoài phiên live. */
    public function brandNames(): array {
        $names = [];
        foreach ($this->cachedLookupMap('thuong_hieu') as $brandName) {
            $n = trim((string)$brandName);
            if ($n !== '' && !self::isPlaceholderBrandName($n)) {
                $names[] = $n;
            }
        }
        return $names;
    }

    /** Tên hãng giữ chỗ trong dữ liệu ("Unknown", "Khác", "N/A"), không phải hãng thật. */
    public static function isPlaceholderBrandName(string $name): bool {
        $n = mb_strtolower(trim($name), 'UTF-8');
        return in_array($n, ['unknown', 'khác', 'khac', 'n/a', 'na', 'none', 'other', 'others', 'không rõ', 'khong ro'], true);
    }

    private const SKIN_FILTER_KEYWORDS = ['dau' => 'dầu', 'kho' => 'khô', 'nhay_cam' => 'nhạy cảm', 'mun' => 'mụn'];

    /** Điều kiện loại da: khớp từ khóa HOẶC "Mọi loại da" (hợp với mọi người). */
    private function skinFilterCondition(string $skin): ?array {
        $kw = self::SKIN_FILTER_KEYWORDS[$skin] ?? null;
        if ($kw === null) {
            return null;
        }
        return ['$or' => [
            ['loai_da' => new \MongoDB\BSON\Regex(preg_quote($kw, '/'), 'i')],
            ['loai_da' => new \MongoDB\BSON\Regex('Mọi loại da', 'i')],
        ]];
    }

    /** Điều kiện "còn hàng": tồn kho > 0 và chưa đánh dấu hết hàng. */
    private function inStockCondition(): array {
        return ['$and' => [['so_luong_ton_kho' => ['$gt' => 0]], ['trang_thai_kho' => ['$ne' => 'het_hang']]]];
    }

    /**
     * Các điều kiện bộ lọc phụ theo từng chiều: brand, price, skin, rating, sale, stock => điều kiện Mongo.
     * Khóa $extra: brand, price_min, price_max, skin, min_rating, on_sale, in_stock. Giá trị rỗng/không hợp lệ bị bỏ qua.
     */
    public function buildCatalogExtraParts(array $extra): array {
        $parts = [];

        // Danh mục lá (nhiều id, OR trong chiều): chỉ nhận số nguyên dương, tối đa 50
        $catIds = [];
        foreach ((array)($extra['categories'] ?? []) as $cid) {
            if (is_scalar($cid) && ctype_digit((string)$cid) && (int)$cid > 0) {
                $catIds[(int)$cid] = true;
            }
        }
        $catIds = array_slice(array_keys($catIds), 0, 50);
        if (!empty($catIds)) {
            $parts['category'] = ['ma_danh_muc' => ['$in' => $catIds]];
        }

        // Hãng: gộp 'brand' (đơn, goiy) và 'brands' (mảng); hãng không tồn tại bị bỏ, hết sạch -> không khớp gì
        $brandNames = [];
        $single = trim((string)($extra['brand'] ?? ''));
        if ($single !== '') {
            $brandNames[] = $single;
        }
        foreach ((array)($extra['brands'] ?? []) as $bn) {
            if (is_scalar($bn) && trim((string)$bn) !== '') {
                $brandNames[] = trim((string)$bn);
            }
        }
        if (!empty($brandNames)) {
            $brandIds = [];
            foreach (array_slice(array_unique($brandNames), 0, 30) as $bn) {
                $bid = $this->resolveBrandId($bn);
                if ($bid !== null) {
                    $brandIds[$bid] = true;
                }
            }
            $parts['brand'] = !empty($brandIds)
                ? ['ma_thuong_hieu' => ['$in' => array_keys($brandIds)]]
                : ['ma_thuong_hieu' => '__none__'];
        }

        $min = preg_replace('/\D+/', '', (string)($extra['price_min'] ?? ''));
        $max = preg_replace('/\D+/', '', (string)($extra['price_max'] ?? ''));
        $range = [];
        if ($min !== '') {
            $range['$gte'] = (int)$min;
        }
        if ($max !== '') {
            $range['$lte'] = (int)$max;
        }
        if (!empty($range)) {
            $parts['price'] = ['gia_ban' => $range];
        }

        // Loại da: gộp 'skin' (đơn) và 'skins' (mảng) -> OR các điều kiện
        $skinKeys = [];
        if (trim((string)($extra['skin'] ?? '')) !== '') {
            $skinKeys[] = trim((string)$extra['skin']);
        }
        foreach ((array)($extra['skins'] ?? []) as $sk) {
            if (is_scalar($sk)) {
                $skinKeys[] = trim((string)$sk);
            }
        }
        $skinConds = [];
        foreach (array_unique($skinKeys) as $sk) {
            $c = $this->skinFilterCondition($sk);
            if ($c !== null) {
                $skinConds[] = $c;
            }
        }
        if (count($skinConds) === 1) {
            $parts['skin'] = $skinConds[0];
        } elseif (count($skinConds) > 1) {
            $parts['skin'] = ['$or' => $skinConds];
        }

        $rating = $extra['min_rating'] ?? null;
        if (is_numeric($rating) && (float)$rating > 0) {
            $parts['rating'] = ['diem_danh_gia' => ['$gte' => (float)$rating]];
        }

        if (!empty($extra['on_sale'])) {
            $parts['sale'] = ['phan_tram_giam' => ['$gt' => 0]];
        }
        if (!empty($extra['in_stock'])) {
            $parts['stock'] = $this->inStockCondition();
        }

        return $parts;
    }

    /** Danh sách điều kiện (AND với nhau) của bộ lọc phụ; $extra rỗng -> []. */
    public function buildCatalogExtraFilter(array $extra): array {
        return array_values($this->buildCatalogExtraParts($extra));
    }

    /**
     * Facet cho bộ lọc: số sản phẩm theo hãng/danh mục/giá/loại da/cờ. Mỗi facet áp mọi bộ lọc KHÁC chiều của nó.
     * Một aggregate ($facet), cache 120 giây. Lỗi Mongo ném ra (controller bắt).
     */
    public function catalogFacets(string $q, string $cap1, string $cap2, array $extra): array {
        // The recommendation form supplies explicit empty controls; navigation
        // supplies []. They have identical predicates and must share one entry.
        // In particular, retain price "0": it is an actual range constraint.
        $cacheExtra = $extra;
        foreach (['brand'=>'', 'price_min'=>'', 'price_max'=>'', 'skin'=>'',
                  'min_rating'=>0, 'on_sale'=>false, 'in_stock'=>false,
                  'brands'=>[], 'categories'=>[], 'skins'=>[]] as $field=>$empty) {
            if (array_key_exists($field, $cacheExtra) && $cacheExtra[$field] === $empty) unset($cacheExtra[$field]);
        }
        ksort($cacheExtra);
        $key = 'catalogFacets:' . md5(json_encode([$q, $cap1, $cap2, $cacheExtra, 'v' => 5], JSON_UNESCAPED_UNICODE));
        return ProductQueryCache::remember($key, 120, fn() => $this->computeCatalogFacets($q, $cap1, $cap2, $extra));
    }

    /**
     * Top hãng cho mega menu header (render ở mọi trang): [['name' => ..., 'count' => ...], ...].
     * Cache Redis kiểu stale-while-revalidate: sau 120s vẫn trả bản cache ngay rồi làm mới sau response,
     * hết hạn cứng 1 giờ. Key nằm dưới catalog:* nên sửa SP (deleteByPattern('catalog:*')) sẽ xóa luôn.
     * Lỗi Mongo khi dựng ném ra (header.php bắt).
     */
    public function navigationTopBrands(int $limit = 9): array {
        $limit = max(1, min(24, $limit));
        $cacheKey = 'catalog:nav_top_brands:v1';
        $build = fn(): array => [[
            'brands' => array_values(array_slice((array)($this->catalogFacets('', '', '', [])['brands'] ?? []), 0, 24)),
            '__refresh_after' => time() + 120,
        ], 3600];

        $hasCache = class_exists('CacheService');
        if ($hasCache) {
            $c = CacheService::getInstance()->get($cacheKey);
            if (is_array($c) && is_array($c['brands'] ?? null)) {
                $isSoftExpired = time() >= (int)($c['__refresh_after'] ?? 0);
                if (!$isSoftExpired || function_exists('fastcgi_finish_request')) {
                    if ($isSoftExpired) {
                        require_once __DIR__ . '/../services/AfterResponse.php';
                        AfterResponse::defer(static function () use ($cacheKey, $c, $build): void {
                            CacheService::getInstance()->refreshIfCurrent($cacheKey, $c, $build);
                        });
                    }
                    return array_slice($c['brands'], 0, $limit);
                }
            }
        }

        [$data, $ttl] = $build();
        if ($hasCache) {
            CacheService::getInstance()->set($cacheKey, $data, $ttl);
        }
        return array_slice($data['brands'], 0, $limit);
    }

    private function computeCatalogFacets(string $q, string $cap1, string $cap2, array $extra): array {
        // Phần nền: sản phẩm hiển thị + từ khóa (giống paginateWithProjection)
        $base = [$this->availableProductFilter()];
        $tokens = is_numeric(trim($q)) ? [] : self::tokenizeSearchQuery($q);
        if (!empty($tokens)) {
            $base[] = $this->buildTokenSearchFilter($tokens);
        } elseif (trim($q) !== '') {
            $regex = $this->buildSearchRegex($q);
            $or = [
                ['ten_san_pham' => $regex], ['ma_san_pham' => $regex], ['thuong_hieu' => $regex],
                ['danh_muc_day_du' => $regex], ['loai_san_pham' => $regex], ['barcode' => $regex],
            ];
            if (is_numeric(trim($q))) {
                $or[] = ['ma_san_pham' => (int)trim($q)];
            }
            $base[] = ['$or' => $or];
        }

        // Các chiều lọc đang bật
        $dims = $this->buildCatalogExtraParts($extra);
        if (($cap1 !== '' || $cap2 !== '') && !isset($dims['category'])) {
            $leafIds = $this->resolveCategoryLeafIds($cap1, $cap2);
            $dims['category'] = !empty($leafIds)
                ? ['ma_danh_muc' => ['$in' => $leafIds]]
                : ['danh_muc_day_du' => $this->buildSearchRegex(trim($cap1 . ' -> ' . $cap2, ' -> '))];
        }

        // Pipeline con: áp mọi chiều trừ $skip, cộng thêm $own (điều kiện của chính facet)
        $sub = function (array $skip, array $own = []) use ($base, $dims): array {
            $conds = $base;
            foreach ($dims as $dim => $cond) {
                if (!in_array($dim, $skip, true)) {
                    $conds[] = $cond;
                }
            }
            foreach ($own as $cond) {
                $conds[] = $cond;
            }
            return [['$match' => ['$and' => $conds]]];
        };
        $count = ['$count' => 'n'];

        $facet = [
            'brands' => array_merge($sub(['brand']), [['$group' => ['_id' => '$ma_thuong_hieu', 'n' => ['$sum' => 1]]]]),
            'categories' => array_merge($sub(['category']), [['$group' => ['_id' => '$ma_danh_muc', 'n' => ['$sum' => 1]]]]),
            'price' => array_merge($sub(['price']), [['$bucket' => [
                'groupBy' => '$gia_ban',
                'boundaries' => [0, 200000, 500000, 1000000, 1000000000000],
                'default' => 'other',
                'output' => ['n' => ['$sum' => 1]],
            ]]]),
            'on_sale' => array_merge($sub(['sale'], [['phan_tram_giam' => ['$gt' => 0]]]), [$count]),
            'in_stock' => array_merge($sub(['stock'], [$this->inStockCondition()]), [$count]),
            'rating4' => array_merge($sub(['rating'], [['diem_danh_gia' => ['$gte' => 4.0]]]), [$count]),
        ];
        foreach (array_keys(self::SKIN_FILTER_KEYWORDS) as $skinKey) {
            $facet['skin_' . $skinKey] = array_merge($sub(['skin'], [$this->skinFilterCondition($skinKey)]), [$count]);
        }

        $rows = iterator_to_array($this->db->san_pham->aggregate([['$facet' => $facet]], ['allowDiskUse' => true]), false);
        $row = (array)($rows[0] ?? []);
        $list = static fn($k): array => array_map(static fn($d) => (array)$d, (array)($row[$k] ?? []));
        $single = static function ($k) use ($row): int {
            $first = (array)(((array)($row[$k] ?? []))[0] ?? []);
            return (int)($first['n'] ?? 0);
        };

        $brandNames = $this->cachedLookupMap('thuong_hieu');
        $brands = [];
        $seenBrand = [];
        foreach ($list('brands') as $b) {
            $name = trim((string)($brandNames[(string)($b['_id'] ?? '')] ?? ''));
            if ($name !== '') {
                $brands[] = ['name' => $name, 'count' => (int)$b['n']];
                $seenBrand[mb_strtolower($name, 'UTF-8')] = true;
            }
        }
        // Hãng 0 sản phẩm không liệt kê (hàng trăm dòng mờ gây rối); view tự giữ hãng đang chọn
        usort($brands, static fn($a, $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        $hier = $this->getCanonicalCategoryHierarchy();
        $byId = $hier['by_id'];
        $childMap = $hier['children'] ?? [];
        $countById = [];
        foreach ($list('categories') as $c) {
            if (is_numeric($c['_id'] ?? null)) {
                $countById[(int)$c['_id']] = (int)$c['n'];
            }
        }
        // Chuỗi tổ tiên (tên) của một nút, gần nhất trước; dùng cho cap1 (cap1 khớp mọi cấp tổ tiên)
        $ancestorsOf = static function (int $id) use ($byId): array {
            $names = [];
            $cur = $byId[$id]['parent_id'] ?? null;
            $guard = 0;
            while ($cur !== null && isset($byId[$cur]) && $guard++ < 10) {
                $names[] = (string)$byId[$cur]['ten_danh_muc'];
                $cur = $byId[$cur]['parent_id'] ?? null;
            }
            return $names;
        };
        // Danh mục lá (kể cả số 0 để UI mờ đi) + nhóm cha trực tiếp; số của nhóm = tổng lá con cháu
        $categories = [];
        $parents = [];
        foreach ($byId as $cid => $cat) {
            $isLeaf = empty($childMap[$cid]);
            if (!$isLeaf && !isset($countById[$cid])) {
                continue;
            }
            $anc = $ancestorsOf((int)$cid);
            $cnt = $countById[$cid] ?? 0;
            $categories[] = [
                'id' => (int)$cid,
                'name' => (string)$cat['ten_danh_muc'],
                'parent' => $anc[0] ?? '',
                'ancestors' => $anc,
                'count' => $cnt,
            ];
            foreach ($anc as $i => $an) {
                if (!isset($parents[$an])) {
                    $parents[$an] = ['name' => $an, 'count' => 0, 'direct' => false];
                }
                $parents[$an]['count'] += $cnt;
                if ($i === 0) {
                    $parents[$an]['direct'] = true; // là cha trực tiếp của ít nhất một mục
                }
            }
        }
        usort($categories, static fn($a, $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);
        $parents = array_values(array_filter($parents, static fn($p) => $p['direct']));
        usort($parents, static fn($a, $b) => strcmp($a['name'], $b['name']));

        $price = ['lt200' => 0, '200_500' => 0, '500_1000' => 0, 'gt1000' => 0];
        $priceKeys = [0 => 'lt200', 200000 => '200_500', 500000 => '500_1000', 1000000 => 'gt1000'];
        foreach ($list('price') as $b) {
            if (isset($b['_id']) && is_numeric($b['_id']) && isset($priceKeys[(int)$b['_id']])) {
                $price[$priceKeys[(int)$b['_id']]] = (int)$b['n'];
            }
        }

        $skin = [];
        foreach (array_keys(self::SKIN_FILTER_KEYWORDS) as $skinKey) {
            $skin[$skinKey] = $single('skin_' . $skinKey);
        }

        return [
            'brands' => $brands,
            'categories' => $categories,
            'parents' => $parents,
            'price' => $price,
            'skin' => $skin,
            'on_sale' => $single('on_sale'),
            'in_stock' => $single('in_stock'),
            'rating4' => $single('rating4'),
        ];
    }

    private static function rankingEnabled(): bool {
        $v = function_exists('ss_env') ? ss_env('SEARCH_RANKING_ENABLED', '1') : '1';
        return !in_array(strtolower($v), ['0', 'false', 'off', 'no'], true);
    }

    private function isDefaultSort(string $sort): bool {
        $marker = ['__default__' => 1];
        return $this->buildProductSort($sort, $marker) === $marker;
    }

    /** Trang kết quả đã xếp hạng: một aggregate ($facet) trả cả items và total. */
    private function paginateRanked(array $filter, array $tokens, int $skip, int $perPage, ?array $projection): array {
        $pipeline = $this->buildRankedSearchPipeline($filter, $tokens, $skip, $perPage, $projection);
        $rows = iterator_to_array($this->db->san_pham->aggregate($pipeline, ['allowDiskUse' => true]), false);
        $row = (array)($rows[0] ?? []);
        $items = [];
        foreach ((array)($row['items'] ?? []) as $doc) {
            $items[] = $this->normalizeProductRecord($doc);
        }
        $totalRow = (array)(((array)($row['total'] ?? []))[0] ?? []);
        return ['items' => $items, 'total' => (int)($totalRow['n'] ?? 0)];
    }

    /**
     * Pipeline xếp hạng (U05). Công khai để test cấu trúc không cần DB.
     * $match(filter) -> bỏ trường nặng -> $addFields _score -> $sort {_score, so_luong_da_ban, ma_san_pham}
     * -> $facet {items: skip/limit/project, total: count}. Tie-breaker ma_san_pham giữ phân trang ổn định.
     */
    public function buildRankedSearchPipeline(array $filter, array $tokens, int $skip, int $limit, ?array $projection = null): array {
        $tokens = array_values($tokens);
        $stages = [['$match' => $filter]];
        if ($projection !== null && $projection !== [] && !in_array(1, $projection, true)) {
            $stages[] = ['$project' => $projection]; // chỉ dạng loại trừ: bỏ mo_ta/thanh_phan_full/hdsd trước khi sắp xếp
        }
        $stages[] = ['$addFields' => ['_score' => $this->rankingScoreExpression($tokens)]];
        $stages[] = ['$sort' => ['_score' => -1, 'so_luong_da_ban' => -1, 'ma_san_pham' => 1]];
        $stages[] = ['$facet' => [
            'items' => [['$skip' => max(0, $skip)], ['$limit' => max(1, $limit)], ['$project' => ['_score' => 0]]],
            'total' => [['$count' => 'n']],
        ]];
        if ($projection !== null && in_array(1, $projection, true)) {
            // Apply inclusion only after ranking/limit: never remove fields used
            // to compute relevance, break ties, filter, or count all matches.
            $stages[count($stages)-1]['$facet']['items'][2] = ['$project' => $projection];
        }
        return $stages;
    }

    /** Biểu thức $add các thành phần điểm (xem RANK_W_*). */
    public function rankingScoreExpression(array $tokens): array {
        $patterns = [];
        foreach ($tokens as $tok) {
            $patterns[] = $this->buildAccentInsensitiveRegex((string)$tok)->getPattern();
        }
        $n = max(1, count($patterns));
        $match = static fn(string $pattern): array => ['$regexMatch' => ['input' => '$$n', 'regex' => $pattern, 'options' => 'i']];
        $when = static fn(array $cond, $then): array => ['$cond' => [$cond, $then, 0]];

        $brandIds = [];
        foreach ($tokens as $tok) {
            foreach ($this->brandIdsMatchingRegex($this->buildAccentInsensitiveRegex((string)$tok)) as $id) {
                $brandIds[gettype($id) . ':' . $id] = $id; // int 24 và "24" là hai giá trị khác nhau trong Mongo
            }
        }
        $brandIds = array_values($brandIds);

        $terms = [
            $when($match(implode('\s+', $patterns)), self::RANK_W_PHRASE),
            $when($match('^' . $patterns[0]), self::RANK_W_PREFIX),
            ['$multiply' => [
                self::RANK_W_TOKENS / $n,
                ['$add' => array_map(static fn(string $pt): array => ['$cond' => [$match($pt), 1, 0]], $patterns)],
            ]],
            $brandIds === [] ? 0 : $when(['$in' => ['$ma_thuong_hieu', $brandIds]], self::RANK_W_BRAND),
            ['$multiply' => [self::RANK_W_SALES, ['$log10' => ['$add' => [1, ['$max' => [0,
                ['$convert' => ['input' => '$so_luong_da_ban', 'to' => 'double', 'onError' => 0, 'onNull' => 0]]]]]]]]],
            $when(['$or' => [
                ['$eq' => ['$trang_thai_kho', 'het_hang']],
                ['$and' => [['$isNumber' => '$so_luong_ton_kho'], ['$lte' => ['$so_luong_ton_kho', 0]]]],
            ]], -self::RANK_W_OUT_OF_STOCK),
        ];
        return ['$let' => [
            'vars' => ['n' => ['$convert' => ['input' => '$ten_san_pham', 'to' => 'string', 'onError' => '', 'onNull' => '']]],
            'in' => ['$add' => $terms],
        ]];
    }

    /**
     * Gợi ý sản phẩm khi gõ (U04). Cùng logic token với tìm kiếm Bước 01: AND giữa token, OR giữa trường,
     * không dấu, hãng tra qua ma_thuong_hieu; token cuối (đang gõ dở) khớp TIỀN TỐ từ, các token trước khớp đủ từ.
     * Xếp: tên bắt đầu bằng cụm đang gõ -> mọi token là đầu từ trong tên -> còn lại; trong mỗi bậc theo so_luong_da_ban.
     * $includeIngredients (mặc định true, giữ hành vi cũ cho chatbot) thêm khớp theo trường thành phần.
     * Định dạng phần tử trả về không đổi (normalizeProductRecord).
     */
    public function searchSuggestions(string $q, int $limit = 8, bool $onlyVisibleOnWebsite = false, bool $includeIngredients = true): array {
        $limit = max(1, min(20, $limit));
        $q = trim($q);
        if ($q === '') return [];

        $tokens = self::tokenizeSearchQuery($q);
        if ($tokens === []) {
            // Chỉ toàn stopword: giữ khớp nguyên cụm như trước
            $tokens = [mb_strtolower(preg_replace('/\s+/u', ' ', $q) ?? $q, 'UTF-8')];
        }
        $filter = $this->buildTokenSearchFilter($tokens, true, $includeIngredients);
        if (is_numeric($q)) {
            $filter = ['$or' => [['ma_san_pham' => (int)$q], ['ma_san_pham' => (string)(int)$q], $filter]];
        }

        if ($onlyVisibleOnWebsite) {
            $filter = ['$and' => [$filter, $this->availableProductFilter()]];
        }

        // Lấy dư (theo bán chạy) rồi xếp lại trong PHP để tên khớp tiền tố lên đầu; projection mỏng + cache 120 s.
        $fetch = max(30, $limit * 3);
        $options = [
            'sort' => ['so_luong_da_ban' => -1, 'ten_san_pham' => 1],
            'limit' => $fetch,
            'projection' => self::SUGGEST_PROJECTION,
        ];

        $cacheKey = 'suggest:v2:' . md5(serialize([$q, $limit, $onlyVisibleOnWebsite, $includeIngredients]));
        return ProductQueryCache::remember($cacheKey, 120, function () use ($filter, $options, $q, $limit): array {
            $cursor = $this->db->san_pham->find($filter, $options);
            $items = [];
            foreach ($cursor as $doc) {
                $items[] = $this->normalizeProductRecord($doc);
            }
            return self::rankSuggestions($items, $q, $limit);
        });
    }

    /**
     * Toàn bộ sản phẩm đang hiển thị trên web ở dạng rút gọn (chỉ đọc) cho chỉ mục gợi ý SearchSuggestIndex.
     * Một truy vấn Atlas; gọi ngoài đường phục vụ request (sau response).
     */
    public function buildSuggestIndex(): array {
        $items = [];
        foreach ($this->db->san_pham->find($this->availableProductFilter(), ['projection' => self::SUGGEST_PROJECTION]) as $doc) {
            $items[] = $this->normalizeProductRecord($doc);
        }
        return $items;
    }

    /** @internal Xếp lại danh sách đã lấy (public static để test không cần DB). */
    public static function rankSuggestions(array $items, string $q, int $limit): array {
        $foldQ = SearchSkinProfile::fold($q);
        $tokens = array_map([SearchSkinProfile::class, 'fold'], self::tokenizeSearchQuery($q));
        $scored = [];
        foreach (array_values($items) as $pos => $item) {
            $name = SearchSkinProfile::fold((string)($item['ten_san_pham'] ?? ''));
            $tier = 2;
            if ($foldQ !== '' && strncmp($name, $foldQ, strlen($foldQ)) === 0) {
                $tier = 0;
            } elseif ($tokens !== [] && self::allTokensStartWords($name, $tokens)) {
                $tier = 1;
            }
            // Hòa điểm: tên (không dấu) rồi mã -> thứ tự ổn định, không phụ thuộc thứ tự tài liệu đầu vào
            $scored[] = [$tier, -(int)($item['so_luong_da_ban'] ?? 0), $name, (string)($item['id'] ?? $item['ma_san_pham'] ?? $pos), $item];
        }
        usort($scored, static fn(array $a, array $b): int => [$a[0], $a[1], $a[2], $a[3]] <=> [$b[0], $b[1], $b[2], $b[3]]);
        return array_map(static fn(array $row): array => $row[4], array_slice($scored, 0, max(1, $limit)));
    }

    private static function allTokensStartWords(string $foldedName, array $foldedTokens): bool {
        $words = $foldedName === '' ? [] : explode(' ', $foldedName);
        foreach ($foldedTokens as $tok) {
            $hit = false;
            foreach ($words as $w) {
                if ($tok !== '' && strncmp($w, $tok, strlen($tok)) === 0) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                return false;
            }
        }
        return true;
    }

    public function getTopTrending(int $limit = 5, bool $onlyVisibleOnWebsite = false): array {
        $limit = max(1, min(20, $limit));
        $filter = [];
        if ($onlyVisibleOnWebsite) {
            $filter = $this->availableProductFilter();
        }

        $options = [
            'sort' => ['luot_xem' => -1, 'so_luong_danh_gia' => -1, 'ten_san_pham' => 1],
            'limit' => $limit
        ];

        $cacheKey = 'trending:' . md5(serialize([$limit, $onlyVisibleOnWebsite]));
        return ProductQueryCache::remember($cacheKey, 120, function () use ($filter, $options): array {
            $cursor = $this->db->san_pham->find($filter, $options);
            $items = [];
            foreach ($cursor as $doc) {
                $items[] = $this->normalizeProductRecord($doc);
            }
            return $items;
        });
    }

    public function searchLive(string $q, int $limit = 5, bool $onlyVisibleOnWebsite = false): array {
        return $this->searchSuggestions($q, $limit, $onlyVisibleOnWebsite);
    }

    private function findHomepageProducts(array $extraFilter, array $sort, int $limit): array {
        $limit = max(1, min(24, $limit));
        $filter = $this->availableProductFilter();
        if (!empty($extraFilter)) {
            $filter = ['$and' => [$filter, $extraFilter]];
        }

        $cacheKey = 'homepageProducts:' . md5(serialize([$extraFilter, $sort, $limit]));
        return ProductQueryCache::remember($cacheKey, 120, function () use ($filter, $sort, $limit): array {
            $cursor = $this->db->san_pham->find($filter, [
                'sort' => $sort,
                'limit' => $limit,
                'projection' => self::LISTING_PROJECTION,
            ]);
            $items = [];
            foreach ($cursor as $doc) {
                $items[] = $this->normalizeProductRecord($doc);
            }
            return $items;
        });
    }

    public function getHomepageProductSections(
        int $limitEach = 4,
        array $recentViewedIds = [],
        ?array $userProfile = null,
        array $behaviorSignals = [],
        ?array $preloadedFlashDeals = null,
        ?int $refreshSeed = null,
        array $latestProducts = []
    ): array {
        $limitEach = max(4, min(12, $limitEach));

        $flashDeals = ($preloadedFlashDeals !== null) ? $preloadedFlashDeals : $this->getFlashSaleProducts($limitEach);

        // Adaptive Recommender V1 (Phase A)
        // On a normal homepage request we load a wider candidate pool and use the
        // request seed to rotate the visible window. Calls without a seed retain
        // the deterministic legacy behavior used by CLI/integration checks.
        $candidateLimit = $refreshSeed === null
            ? $limitEach
            : min(24, max($limitEach * 3, 12));
        $adaptiveCandidates = $this->getHybridRecommendations($recentViewedIds, $userProfile, $candidateLimit, $behaviorSignals);

        // If adaptiveRecs is empty (e.g. cold start guest or simple mode), fallback to Simple Recommender Top-4
        if (empty($adaptiveCandidates)) {
            $fallbackSimple = $this->getSimpleRecommenderProducts($candidateLimit);
            $adaptiveCandidates = [];
            foreach ($fallbackSimple as $p) {
                $p['recommender_meta'] = [
                    'algorithm' => 'adaptive_v1',
                    'algorithm_mode' => 'SIMPLE',
                    'source_mode' => 'simple',
                    'active_signals' => [],
                    'dominant_signal' => 'SIMPLE',
                    'similarity_score' => 0.0,
                    'content_score' => 0.0,
                    'skin_score' => 0.70,
                    'skin_type_match' => 0.70,
                    'budget_score' => 1.0,
                    'final_score' => round((float)($p['diem_danh_gia_weighted'] ?? $p['diem_danh_gia'] ?? 4.8), 4),
                    'behavior_contribution' => 0.0,
                    'profile_contribution' => 0.0,
                    'source_recent_items' => [],
                    'profile_terms_used' => [],
                    'reason_tags' => ['Sản phẩm nổi bật được yêu thích'],
                    'reason' => 'Sản phẩm nổi bật được yêu thích',
                ];
                $adaptiveCandidates[] = $p;
            }
        }

        $adaptiveRecs = $this->selectHomepageProductWindow($adaptiveCandidates, $limitEach, $refreshSeed);

        // Section 5.5 Simple Recommender using IMDb Weighted Rating (Top-24)
        // Presentation-level deduplication: avoid duplicating SKUs rendered in forYou
        $forYouIds = array_map('strval', array_column($adaptiveRecs, 'ma_san_pham'));
        $simplePool = $this->getSimpleRecommenderProducts(max(16, $candidateLimit));
        $topRatedWeighted = $this->selectHomepageProductWindow($simplePool, $limitEach, $refreshSeed, $forYouIds);

        $topRatedIds = array_map('strval', array_column($topRatedWeighted, 'ma_san_pham'));

        // Fresh "today" suggestions use the unused part of the personalized pool
        // first, then fall back to strong global candidates. This keeps profile and
        // behavior context useful without duplicating the main For-You or rating row.
        $todayPool = array_merge(
            $this->selectHomepageProductWindow($adaptiveCandidates, count($adaptiveCandidates), null, $forYouIds),
            $simplePool,
            $latestProducts
        );
        $todayProducts = $this->selectHomepageProductWindow(
            $todayPool,
            $limitEach,
            $refreshSeed,
            array_values(array_unique(array_merge($forYouIds, $topRatedIds)))
        );

        // The latest pool is loaded by HomeController with a wider limit. Choose a
        // refresh-aware subset and exclude products already shown above. The rating
        // row is included here as well so the homepage keeps four distinct blocks
        // when the latest-products pool overlaps with the global ranking pool.
        $shownIds = array_values(array_unique(array_merge(
            $forYouIds,
            $topRatedIds,
            array_map('strval', array_column($todayProducts, 'ma_san_pham'))
        )));
        $newProducts = $this->selectHomepageProductWindow($latestProducts, $limitEach, $refreshSeed, $shownIds);

        return [
            'flashDeals' => $flashDeals,
            'bestSellers' => [],
            'topSearches' => [],
            'forYou' => $adaptiveRecs, // Section 3 single primary Adaptive For-You section
            'adaptiveForYou' => $adaptiveRecs,
            'topRatedWeighted' => $topRatedWeighted, // Section 5.5 Simple Recommender
            'today' => $todayProducts,
            'newProducts' => $newProducts,
            'contentBased' => $adaptiveRecs, // Backward compatibility
            'hybridRecs' => $adaptiveRecs,
        ];
    }

    /**
     * Select a unique, visible homepage window without changing recommendation scores.
     * A null seed preserves the old score order; a request seed rotates exploration
     * across the already-approved candidate pool so each refresh can feel new.
     */
    private function selectHomepageProductWindow(
        array $products,
        int $limit,
        ?int $seed = null,
        array $excludeIds = []
    ): array {
        $limit = max(1, min(24, $limit));
        $excluded = [];
        foreach ($excludeIds as $id) {
            $value = trim((string)$id);
            if ($value !== '') {
                $excluded[$value] = true;
            }
        }

        $unique = [];
        foreach ($products as $product) {
            if (!is_array($product)) {
                continue;
            }
            $id = trim((string)($product['ma_san_pham'] ?? $product['id'] ?? ''));
            if ($id === '' || isset($excluded[$id]) || isset($unique[$id])) {
                continue;
            }
            $unique[$id] = $product;
        }

        $items = array_values($unique);
        if ($seed !== null && count($items) > 1) {
            usort($items, static function (array $left, array $right) use ($seed): int {
                $leftId = (string)($left['ma_san_pham'] ?? $left['id'] ?? '');
                $rightId = (string)($right['ma_san_pham'] ?? $right['id'] ?? '');
                return strcmp(
                    hash('sha256', (string)$seed . '|' . $leftId),
                    hash('sha256', (string)$seed . '|' . $rightId)
                );
            });
        }

        return array_slice($items, 0, $limit);
    }

    /**
     * Adaptive Recommender V1 (Phase A): Combines in-session behavior with customer skin profile
     *
     * @param array $recentViewedIds Array of viewed ma_san_pham
     * @param array|null $userProfile Skin profile from customer survey
     * @param int $limit Max items to return
     * @param array $behaviorSignals Multi-signal behavior payload
     * @return array List of normalized product records with recommender_meta
     */
    public function getHybridRecommendations(
        array $recentViewedIds = [],
        ?array $userProfile = null,
        int $limit = 4,
        array $behaviorSignals = []
    ): array {
        require_once dirname(__DIR__) . '/services/ContentBasedRecommender.php';
        $service = new ContentBasedRecommender();
        $recommendations = $service->recommendHybrid($recentViewedIds, $userProfile, $limit, $this->db, $behaviorSignals);

        if (empty($recommendations)) {
            $fallback = $this->getSimpleRecommenderProducts($limit);
            $stamped = [];
            foreach ($fallback as $p) {
                $p['recommender_meta'] = [
                    'algorithm' => 'adaptive_v1',
                    'algorithm_mode' => 'SIMPLE',
                    'source_mode' => 'simple',
                    'active_signals' => [],
                    'dominant_signal' => 'SIMPLE',
                    'similarity_score' => 0.0,
                    'content_score' => 0.0,
                    'skin_score' => 0.70,
                    'skin_type_match' => 0.70,
                    'budget_score' => 1.0,
                    'final_score' => round((float)($p['diem_danh_gia_weighted'] ?? $p['diem_danh_gia'] ?? 4.8), 4),
                    'behavior_contribution' => 0.0,
                    'profile_contribution' => 0.0,
                    'source_recent_items' => [],
                    'profile_terms_used' => [],
                    'reason_tags' => ['Sản phẩm nổi bật được yêu thích'],
                    'reason' => 'Sản phẩm nổi bật được yêu thích',
                    'ingredient_warning' => null,
                ];
                $stamped[] = $p;
            }
            return $stamped;
        }

        $targetIds = array_column($recommendations, 'ma_san_pham');
        $recMetaMap = [];
        foreach ($recommendations as $rec) {
            $recMetaMap[$rec['ma_san_pham']] = $rec;
        }

        $targetIdsInt = array_map(fn($id) => is_numeric($id) ? (int)$id : $id, $targetIds);
        $targetIdsStr = array_map(fn($id) => (string)$id, $targetIds);
        $queryIds = array_values(array_unique(array_merge($targetIdsInt, $targetIdsStr)));

        // Query products from MongoDB by target IDs
        $cursor = $this->db->san_pham->find([
            'ma_san_pham' => ['$in' => $queryIds],
            'trang_thai' => 'active',
            'gia_ban' => ['$gt' => 0]
        ]);

        $productMap = [];
        foreach ($cursor as $doc) {
            $p = $this->normalizeProductRecord($doc);
            $pid = (string)($p['ma_san_pham'] ?? '');
            if ($pid !== '') {
                $meta = $recMetaMap[$pid] ?? [];
                $p['recommender_meta'] = [
                    'algorithm' => 'adaptive_v1',
                    'algorithm_mode' => $meta['algorithm_mode'] ?? 'ADAPTIVE_HYBRID',
                    'source_mode' => $meta['source_mode'] ?? 'hybrid',
                    'active_signals' => $meta['active_signals'] ?? [],
                    'dominant_signal' => $meta['dominant_signal'] ?? 'HYBRID',
                    'similarity_score' => $meta['similarity'] ?? ($meta['content_score'] ?? 0.0),
                    'content_score' => $meta['content_score'] ?? 0.0,
                    'skin_score' => $meta['skin_score'] ?? ($meta['skin_type_match'] ?? 0.0),
                    'skin_type_match' => $meta['skin_type_match'] ?? 0.0,
                    'budget_score' => $meta['budget_score'] ?? 1.0,
                    'final_score' => $meta['final_score'] ?? 0.0,
                    'behavior_contribution' => $meta['behavior_contribution'] ?? 0.0,
                    'profile_contribution' => $meta['profile_contribution'] ?? 0.0,
                    'source_recent_items' => $meta['source_recent_items'] ?? $recentViewedIds,
                    'profile_terms_used' => $meta['profile_terms_used'] ?? [],
                    'reason_tags' => $meta['reason_tags'] ?? [],
                    'reason' => $meta['reason'] ?? 'Dành riêng cho bạn',
                    'ingredient_warning' => $meta['ingredient_warning'] ?? null,
                ];
                $productMap[$pid] = $p;
            }
        }

        // Maintain sorted order by final_score descending
        $ordered = [];
        foreach ($targetIds as $tid) {
            if (isset($productMap[$tid])) {
                $ordered[] = $productMap[$tid];
            }
        }

        return $ordered;
    }

    /**
     * Backward-compatible Content-Based Recommender wrapper
     */
    public function getContentBasedRecommendations(array $recentViewedIds, int $limit = 4): array {
        return $this->getHybridRecommendations($recentViewedIds, null, $limit);
    }

    /**
     * Simple Recommender: IMDb Weighted Rating formula
     * WR = (v / (v + m)) * R + (m / (v + m)) * C
     *
     * @param int $limit Number of top products to return
     * @param float|null $m Minimum vote threshold (default 21.0, P75)
     * @param float|null $C Global mean rating (default 4.8890)
     * @return array Top rated products with recommender_meta
     */
    public function getSimpleRecommenderProducts(int $limit = 8, ?float $m = null, ?float $C = null): array {
        $limit = max(1, min(24, $limit));
        $isDefaultConfig = ($m === null || abs($m - 21.0) < 0.0001) && ($C === null || abs($C - 4.8890) < 0.0001);
        $m = $m ?? 21.0;
        $C = $C ?? 4.8890;

        // 1. In-memory static cache hit (for repeated calls within same request)
        if ($isDefaultConfig && self::$simpleRecommenderMemoryCache !== null) {
            return array_slice(self::$simpleRecommenderMemoryCache, 0, $limit);
        }

        // 2. Application file-level cache hit (TTL: 86400s / 24h with stale fallback)
        $cacheFile = self::simpleRecommenderCacheFile();
        $fallbackCached = null;
        if ($isDefaultConfig && file_exists($cacheFile)) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && !empty($cached)) {
                $fallbackCached = $cached;
                $mtime = filemtime($cacheFile);
                if ($mtime !== false && (time() - $mtime) < 86400) {
                    self::$simpleRecommenderMemoryCache = $cached;
                    return array_slice(self::$simpleRecommenderMemoryCache, 0, $limit);
                }
            }
        }

        try {
            // 3. Optimized query with projection (excludes heavy HTML/text fields)
            $filter = $this->availableProductFilter();
            $condition = [
                'so_luong_danh_gia' => ['$gte' => $m],
                'diem_danh_gia' => ['$gt' => 0],
                'gia_ban' => ['$gt' => 0]
            ];
            $filter = ['$and' => [$filter, $condition]];

            $projection = self::CARD_PROJECTION;

        // Tính WR phía server, chỉ lấy top 60 thay vì tải toàn bộ ứng viên
        $vExpr = ['$toInt' => '$so_luong_danh_gia'];
        $rExpr = ['$toDouble' => '$diem_danh_gia'];
        $vmExpr = ['$add' => [$vExpr, $m]];
        $cursor = $this->db->san_pham->aggregate([
            ['$match' => $filter],
            ['$addFields' => ['_wr' => ['$add' => [
                ['$multiply' => [['$divide' => [$vExpr, $vmExpr]], $rExpr]],
                ['$multiply' => [['$divide' => [$m, $vmExpr]], $C]],
            ]]]],
            ['$sort' => ['_wr' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => 1]],
            ['$limit' => 60],
            ['$project' => $projection],
        ]);
        $candidates = [];

        foreach ($cursor as $doc) {
            $p = $this->normalizeProductRecord($doc);
            $r = (float)($p['diem_danh_gia'] ?? 0);
            $v = (int)($p['so_luong_danh_gia'] ?? 0);
            $wr = ($v + $m > 0) ? (($v / ($v + $m)) * $r + ($m / ($v + $m)) * $C) : 0.0;
            $p['recommender_meta'] = [
                'R' => $r,
                'v' => $v,
                'C' => $C,
                'm' => $m,
                'weighted_rating' => round($wr, 4)
            ];
            $candidates[] = $p;
        }

        usort($candidates, function($a, $b) {
            $diff = $b['recommender_meta']['weighted_rating'] <=> $a['recommender_meta']['weighted_rating'];
            if ($diff !== 0) return $diff;
            $vDiff = $b['recommender_meta']['v'] <=> $a['recommender_meta']['v'];
            if ($vDiff !== 0) return $vDiff;
            return strcmp((string)($a['ma_san_pham'] ?? ''), (string)($b['ma_san_pham'] ?? ''));
        });

        $topCandidates = array_slice($candidates, 0, 24);

        if ($isDefaultConfig && !empty($topCandidates)) {
            self::$simpleRecommenderMemoryCache = $topCandidates;
            $dir = dirname($cacheFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            @file_put_contents($cacheFile, json_encode($topCandidates, JSON_UNESCAPED_UNICODE));
        }

        return array_slice($topCandidates, 0, $limit);
        } catch (Throwable $e) {
            error_log('getSimpleRecommenderProducts error: ' . $e->getMessage());
            if ($fallbackCached !== null) {
                self::$simpleRecommenderMemoryCache = $fallbackCached;
                return array_slice($fallbackCached, 0, $limit);
            }
            throw $e;
        }
    }

    public function getFlashSaleProducts(int $limit = 8): array {
        $cacheKey = 'home:flash_deals:' . $limit;
        if (class_exists('CacheService')) {
            $cached = CacheService::getInstance()->get($cacheKey);
            if (is_array($cached) && !empty($cached)) {
                return $cached;
            }
        }

        $discountFilter = [
            '$or' => [
                ['phan_tram_giam' => ['$gt' => 0]],
                ['tien_tiet_kiem' => ['$gt' => 0]],
            ],
        ];

        $items = $this->findHomepageProducts(
            $discountFilter,
            ['phan_tram_giam' => -1, 'tien_tiet_kiem' => -1, 'ma_san_pham' => -1],
            max(1, min(24, $limit))
        );

        if (class_exists('CacheService') && !empty($items)) {
            CacheService::getInstance()->set($cacheKey, $items, 180);
        }

        return $items;
    }

    private function normalizeDiscoveryArgs($filters = [], int $limit = 6, ?string $sort = null): array {
        if (is_int($filters)) {
            return [[], max(1, min(48, $filters)), $sort];
        }

        if (!is_array($filters)) {
            $filters = [];
        }

        return [$filters, max(1, min(48, $limit)), $sort];
    }

    public function buildProductFilters(array $request): array {
        $parts = [$this->availableProductFilter()];

        $keyword = trim((string)($request['keyword'] ?? $request['q'] ?? ''));
        if ($keyword !== '') {
            $regex = $this->buildSearchRegex($keyword);
            $parts[] = ['$or' => [
                ['ten_san_pham' => $regex],
                ['thuong_hieu' => $regex],
                ['danh_muc_day_du' => $regex],
                ['loai_san_pham' => $regex],
                ['thanh_phan_sach' => $regex],
                ['thanh_phan_chinh' => $regex],
                ['thanh_phan_day_du' => $regex],
                ['loai_da' => $regex],
                ['mo_ta' => $regex],
                ['mo_ta_san_pham' => $regex],
            ]];
        }

        $category = trim((string)($request['danh_muc'] ?? $request['category'] ?? ''));
        if ($category !== '') {
            $leafIds = $this->resolveCategoryLeafIds('', $category);
            if (!empty($leafIds)) {
                $parts[] = ['ma_danh_muc' => ['$in' => $leafIds]];
            } else {
                $regex = $this->buildSearchRegex($category);
                $parts[] = ['$or' => [
                    ['danh_muc_day_du' => $regex],
                    ['loai_san_pham' => $regex],
                ]];
            }
        }

        $brand = trim((string)($request['thuong_hieu'] ?? $request['brand'] ?? ''));
        if ($brand !== '') {
            $regex = $this->exactTextRegex($brand);
            $brandConditions = [
                ['thuong_hieu' => $regex],
                ['ten_thuong_hieu' => $regex],
            ];
            $brandDoc = $this->db->thuong_hieu->findOne(['ten_thuong_hieu' => $regex], ['projection' => ['ma_thuong_hieu' => 1]]);
            if ($brandDoc && isset($brandDoc['ma_thuong_hieu'])) {
                $brandConditions[] = ['ma_thuong_hieu' => $brandDoc['ma_thuong_hieu']];
                $brandConditions[] = ['ma_thuong_hieu' => (string)$brandDoc['ma_thuong_hieu']];
            }
            $parts[] = ['$or' => $brandConditions];
        }

        $price = [];
        $min = preg_replace('/[^\d]/', '', (string)($request['gia_tu'] ?? $request['price_min'] ?? ''));
        $max = preg_replace('/[^\d]/', '', (string)($request['gia_den'] ?? $request['price_max'] ?? ''));
        if ($min !== '') $price['$gte'] = (int)$min;
        if ($max !== '') $price['$lte'] = (int)$max;
        if (!empty($price)) {
            $parts[] = ['gia_ban' => $price];
        }

        return count($parts) === 1 ? $parts[0] : ['$and' => $parts];
    }

    public function buildProductSort(?string $sort, array $defaultSort): array {
        $sort = trim((string)$sort);
        if ($sort === '' || $sort === 'default' || $sort === 'mac_dinh') {
            return $defaultSort;
        }

        $sortMap = [
            'price_asc' => ['gia_ban' => 1, 'ma_san_pham' => -1],
            'gia_asc' => ['gia_ban' => 1, 'ma_san_pham' => -1],

            'price_desc' => ['gia_ban' => -1, 'ma_san_pham' => -1],
            'gia_desc' => ['gia_ban' => -1, 'ma_san_pham' => -1],

            'best_seller' => ['so_luong_da_ban' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],
            'ban_chay' => ['so_luong_da_ban' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],

            'top_rated' => ['diem_danh_gia' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],
            'high_rating' => ['diem_danh_gia' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],
            'danh_gia_cao' => ['diem_danh_gia' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],

            'discount' => ['phan_tram_giam' => -1, 'tien_tiet_kiem' => -1, 'ma_san_pham' => -1],
            'discount_desc' => ['phan_tram_giam' => -1, 'tien_tiet_kiem' => -1, 'ma_san_pham' => -1],
            'giam_gia' => ['phan_tram_giam' => -1, 'tien_tiet_kiem' => -1, 'ma_san_pham' => -1],

            'newest' => ['ngay_tao' => -1, 'created_at' => -1, 'ma_san_pham' => -1],
            'moi_nhat' => ['ngay_tao' => -1, 'created_at' => -1, 'ma_san_pham' => -1],

            'most_viewed' => ['luot_xem' => -1, 'ma_san_pham' => -1],
            'views_desc' => ['luot_xem' => -1, 'ma_san_pham' => -1],
            'nhieu_luot_xem' => ['luot_xem' => -1, 'ma_san_pham' => -1],
        ];

        return $sortMap[$sort] ?? $defaultSort;
    }

    public function deduplicateProductVariants(array $items, int $maxPerLine = 1): array {
        if (empty($items)) {
            return [];
        }

        $deduped = [];
        $counts = [];

        foreach ($items as $item) {
            if (!is_array($item)) continue;

            $groupKey = '';
            foreach (['parent_product_id', 'product_group', 'ma_dong_san_pham', 'dong_san_pham'] as $field) {
                if (!empty($item[$field])) {
                    $groupKey = strtolower(trim((string)$item[$field]));
                    break;
                }
            }

            if ($groupKey === '') {
                $name = (string)($item['ten_san_pham'] ?? $item['name'] ?? '');
                $brand = (string)($item['thuong_hieu'] ?? $item['brand'] ?? '');
                
                // Strip shade numbers, volume numbers, shade names, etc.
                $cleanName = preg_replace('/(\b\d{2,4}[a-z]?\b|\b\d+\s*(ml|g|kg|oz)\b|\b(shade|tone|màu)\s*\w+\b|\b(fair|light|medium|deep|honey|neutralizer|nude|ivory)\b)/i', '', $name);
                $cleanName = preg_replace('/\([^)]*\)/', '', $cleanName);
                $cleanName = preg_replace('/[^\p{L}\p{N}\s]/u', '', $cleanName);
                $cleanName = preg_replace('/\s+/', ' ', trim($cleanName));

                $groupKey = strtolower(trim($brand . '_' . $cleanName));
            }

            if ($groupKey === '') {
                $deduped[] = $item;
                continue;
            }

            $currentCount = $counts[$groupKey] ?? 0;
            if ($currentCount < $maxPerLine) {
                $counts[$groupKey] = $currentCount + 1;
                $deduped[] = $item;
            }
        }

        return $deduped;
    }

    private function findDiscoveryProducts(array $baseFilter, array $filters, array $defaultSort, int $limit, ?string $sort = null): array {
        $filter = $this->buildProductFilters($filters);
        if (!empty($baseFilter)) {
            $filter = ['$and' => [$filter, $baseFilter]];
        }

        $rawItems = [];
        // Fetch extra items so deduplication leaves enough diverse items
        $fetchLimit = max(24, $limit * 4);
        $options = [
            'sort' => $this->buildProductSort($sort ?? (string)($filters['sort'] ?? ''), $defaultSort),
            'limit' => max(1, min(60, $fetchLimit)),
            'projection' => self::LISTING_PROJECTION,
        ];
        $fetch = function () use ($filter, $options, $limit): array {
            $rawItems = [];
            $cursor = $this->db->san_pham->find($filter, $options);
            foreach ($cursor as $doc) {
                $rawItems[] = $this->normalizeProductRecord($doc);
            }

            $deduped = $this->deduplicateProductVariants($rawItems, 1);
            return array_slice($deduped, 0, $limit);
        };

        // Dữ liệu catalog thuần (không có trường theo người dùng): cache chung 5 phút theo (filter, options, limit).
        try {
            $cacheKey = 'catalog:discovery:v1:' . md5(serialize([$filter, $options, $limit]));
        } catch (\Throwable $e) {
            return $fetch();
        }
        return self::catalogCacheRemember($cacheKey, 300, $fetch);
    }

    private function discountDiscoveryFilter(): array {
        return ['$or' => [
            ['phan_tram_giam' => ['$gt' => 0]],
            ['tien_tiet_kiem' => ['$gt' => 0]],
        ]];
    }

    public function getBestSellerProducts($filters = [], int $limit = 6, ?string $sort = null): array {
        [$filters, $limit, $sort] = $this->normalizeDiscoveryArgs($filters, $limit, $sort);
        return $this->findDiscoveryProducts([], $filters, ['so_luong_da_ban' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1], $limit, $sort);
    }

    public function getTopRatedProducts($filters = [], int $limit = 6, ?string $sort = null): array {
        [$filters, $limit, $sort] = $this->normalizeDiscoveryArgs($filters, $limit, $sort);
        return $this->findDiscoveryProducts([], $filters, ['diem_danh_gia' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1], $limit, $sort);
    }

    public function getHighRatingProducts($filters = [], int $limit = 6, ?string $sort = null): array {
        return $this->getTopRatedProducts($filters, $limit, $sort);
    }

    public function getDiscountProducts($filters = [], int $limit = 6, ?string $sort = null): array {
        [$filters, $limit, $sort] = $this->normalizeDiscoveryArgs($filters, $limit, $sort);
        return $this->findDiscoveryProducts($this->discountDiscoveryFilter(), $filters, ['phan_tram_giam' => -1, 'tien_tiet_kiem' => -1, 'ma_san_pham' => -1], $limit, $sort);
    }

    public function getMostViewedProducts($filters = [], int $limit = 6, ?string $sort = null): array {
        [$filters, $limit, $sort] = $this->normalizeDiscoveryArgs($filters, $limit, $sort);
        return $this->findDiscoveryProducts([], $filters, ['luot_xem' => -1, 'ma_san_pham' => -1], $limit, $sort);
    }

    public function getPopularProducts($filters = [], int $limit = 6, ?string $sort = null): array {
        return $this->getMostViewedProducts($filters, $limit, $sort);
    }

    public function getNewProducts($filters = [], int $limit = 6, ?string $sort = null): array {
        [$filters, $limit, $sort] = $this->normalizeDiscoveryArgs($filters, $limit, $sort);
        return $this->findDiscoveryProducts([], $filters, ['ngay_tao' => -1, 'ma_san_pham' => -1], $limit, $sort);
    }

    public function getProductsByType(string $type, array $filters = [], int $page = 1, int $perPage = 24): array {
        $page = max(1, $page);
        $perPage = max(1, min(60, $perPage));
        $type = trim($type);

        $baseFilter = $this->availableProductFilter();
        $sort = ['ma_san_pham' => -1];

        switch ($type) {
            case 'flash-sale':
            case 'discount':
                $baseFilter = ['$and' => [
                    $baseFilter,
                    ['$or' => [
                        ['phan_tram_giam' => ['$gt' => 0]],
                        ['tien_tiet_kiem' => ['$gt' => 0]],
                    ]],
                ]];
                $sort = ['phan_tram_giam' => -1, 'tien_tiet_kiem' => -1, 'ma_san_pham' => -1];
                break;
            case 'best-seller':
                $sort = ['so_luong_ban' => -1, 'luot_mua' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1];
                break;
            case 'high-rating':
                $sort = ['diem_danh_gia' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1];
                break;
            case 'popular':
                $sort = ['so_luong_danh_gia' => -1, 'diem_danh_gia' => -1, 'luot_xem' => -1, 'ma_san_pham' => -1];
                break;
            case 'new':
                $sort = ['ngay_tao' => -1, 'ma_san_pham' => -1];
                break;
            default:
                return $this->paginate($page, $perPage, (string)($filters['q'] ?? ''), (string)($filters['cap1'] ?? ''), (string)($filters['cap2'] ?? ''), '', true);
        }

        $options = [
            'sort' => $sort,
            'skip' => ($page - 1) * $perPage,
            'limit' => $perPage,
        ];

        $items = [];
        $cursor = $this->db->san_pham->find($baseFilter, $options);
        foreach ($cursor as $doc) {
            $items[] = $this->normalizeProductRecord($doc);
        }

        return [
            'items' => $items,
            'total' => $this->db->san_pham->countDocuments($baseFilter),
        ];
    }

    public function getCollectionProducts(string $type, array $filters = [], int $page = 1, int $perPage = 20, ?string $sort = null): array {
        $cacheKey = 'collection:' . md5(serialize(func_get_args()));
        return ProductQueryCache::remember($cacheKey, 120, function () use ($type, $filters, $page, $perPage, $sort): array {
            return $this->queryCollectionProducts($type, $filters, $page, $perPage, $sort);
        });
    }

    private function queryCollectionProducts(string $type, array $filters, int $page, int $perPage, ?string $sort): array {
        $page = max(1, $page);
        $perPage = max(1, min(60, $perPage));
        $type = trim($type);

        $baseFilter = [];
        $defaultSort = ['so_luong_da_ban' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1];

        switch ($type) {
            case 'top_rated':
                $defaultSort = ['diem_danh_gia' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1];
                break;
            case 'discount':
                $baseFilter = $this->discountDiscoveryFilter();
                $defaultSort = ['phan_tram_giam' => -1, 'tien_tiet_kiem' => -1, 'ma_san_pham' => -1];
                break;
            case 'most_viewed':
                $defaultSort = ['luot_xem' => -1, 'ma_san_pham' => -1];
                break;
            case 'new':
                $defaultSort = ['ngay_tao' => -1, 'ma_san_pham' => -1];
                break;
            case 'best_seller':
            default:
                $type = 'best_seller';
                break;
        }

        $filter = $this->buildProductFilters($filters);
        if (!empty($baseFilter)) {
            $filter = ['$and' => [$filter, $baseFilter]];
        }

        $total = $this->db->san_pham->countDocuments($filter);
        $cursor = $this->db->san_pham->find($filter, [
            'sort' => $this->buildProductSort($sort ?? (string)($filters['sort'] ?? ''), $defaultSort),
            'skip' => ($page - 1) * $perPage,
            'limit' => $perPage,
            'projection' => self::LISTING_PROJECTION,
        ]);

        $items = [];
        foreach ($cursor as $doc) {
            $items[] = $this->normalizeProductRecord($doc);
        }

        return [
            'type' => $type,
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pages' => (int)max(1, ceil($total / $perPage)),
        ];
    }

    public function publicRecommendationDiscovery(array $params, int $limit = 24): array {
        // Public candidates only: exclusion/personalization stays in the caller.
        // The concern rail previously repeated regex search + count on each home load.
        $key = 'publicDiscovery:v1:' . hash('sha256', serialize([$params, $limit]));
        return ProductQueryCache::remember($key, 120, fn(): array =>
            $this->searchProducts($params, trim((string)($params['sort'] ?? 'popular')), 1, $limit)['items']
        );
    }

    public function searchProducts(array $filters, string $sort = 'popular', int $page = 1, int $limit = 24): array {
        $page = max(1, $page);
        $limit = max(4, min(48, $limit));
        $filterParts = [];

        $keyword = trim((string)($filters['keyword'] ?? $filters['q'] ?? ''));
        if ($keyword !== '') {
            $regex = $this->buildSearchRegex($keyword);
            $brandIds = [];
            $brandCursor = $this->db->thuong_hieu->find(['ten_thuong_hieu' => $regex], ['projection' => ['ma_thuong_hieu' => 1], 'limit' => 20]);
            foreach ($brandCursor as $brandDoc) {
                if (isset($brandDoc['ma_thuong_hieu'])) {
                    $brandIds[] = $brandDoc['ma_thuong_hieu'];
                }
            }

            $filterParts[] = [
                '$or' => [
                    ['ten_san_pham' => $regex],
                    ['thuong_hieu' => $regex],
                    ['loai_san_pham' => $regex],
                    ['danh_muc_day_du' => $regex],
                    ['loai_da' => $regex],
                    ['thanh_phan' => $regex],
                    ['thanh_phan_full' => $regex],
                    ['thanh_phan_sach' => $regex],
                    ['thanh_phan_chinh' => $regex],
                    ['thanh_phan_day_du' => $regex],
                    ['mo_ta' => $regex],
                    ['mo_ta_san_pham' => $regex],
                    ['ma_thuong_hieu' => ['$in' => array_values(array_unique($brandIds))]],
                ],
            ];
        }

        $priceFilter = [];
        $priceMin = preg_replace('/[^\d]/', '', (string)($filters['price_min'] ?? ''));
        $priceMax = preg_replace('/[^\d]/', '', (string)($filters['price_max'] ?? ''));
        if ($priceMin !== '') $priceFilter['$gte'] = (int)$priceMin;
        if ($priceMax !== '') $priceFilter['$lte'] = (int)$priceMax;
        if (!empty($priceFilter)) {
            $filterParts[] = ['gia_ban' => $priceFilter];
        }

        $category = trim((string)($filters['category'] ?? ''));
        if ($category !== '') {
            $leafIds = $this->resolveCategoryLeafIds('', $category);
            if (!empty($leafIds)) {
                $filterParts[] = ['ma_danh_muc' => ['$in' => $leafIds]];
            } else {
                $categoryRegex = $this->buildSearchRegex($category);
                $filterParts[] = ['$or' => [
                    ['danh_muc_day_du' => $categoryRegex],
                    ['loai_san_pham' => $categoryRegex],
                ]];
            }
        }

        $brand = trim((string)($filters['brand'] ?? ''));
        if ($brand !== '') {
            $brandDoc = $this->db->thuong_hieu->findOne(['ten_thuong_hieu' => $this->exactTextRegex($brand)]);
            if ($brandDoc && isset($brandDoc['ma_thuong_hieu'])) {
                $filterParts[] = ['$or' => [
                    ['ma_thuong_hieu' => $brandDoc['ma_thuong_hieu']],
                    ['thuong_hieu' => $this->exactTextRegex($brand)],
                ]];
            } else {
                $filterParts[] = ['thuong_hieu' => $this->buildSearchRegex($brand)];
            }
        }

        $filter = $this->availableProductFilter();
        if (!empty($filterParts)) {
            $filter = ['$and' => array_merge([$filter], $filterParts)];
        }

        $sortKey = trim($sort !== '' ? $sort : (string)($filters['sort'] ?? 'popular'));
        $sortMap = [
            'best_seller' => ['so_luong_ban' => -1, 'luot_mua' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],
            'top_rated' => ['diem_danh_gia' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],
            'discount' => ['phan_tram_giam' => -1, 'tien_tiet_kiem' => -1, 'ma_san_pham' => -1],
            'price_asc' => ['gia_ban' => 1, 'ma_san_pham' => -1],
            'price_desc' => ['gia_ban' => -1, 'ma_san_pham' => -1],
            'newest' => ['ngay_tao' => -1, 'ma_san_pham' => -1],
            'most_viewed' => ['luot_xem' => -1, 'ma_san_pham' => -1],
            'popular' => ['so_luong_danh_gia' => -1, 'diem_danh_gia' => -1, 'luot_xem' => -1, 'ma_san_pham' => -1],
        ];

        $cursor = $this->db->san_pham->find($filter, [
            'sort' => $sortMap[$sortKey] ?? $sortMap['popular'],
            'skip' => ($page - 1) * $limit,
            'limit' => $limit,
            'projection' => self::LISTING_PROJECTION,
        ]);

        $items = [];
        foreach ($cursor as $doc) {
            $items[] = $this->normalizeProductRecord($doc);
        }

        return [
            'items' => $items,
            'total' => $this->db->san_pham->countDocuments($filter),
        ];
    }

    public function publicRecommendationSections(int $limitEach = 6, array $filters = [], ?string $sort = null): array {
        $limitEach = max(1, min(16, $limitEach));
        // Select variants with small records, then hydrate only the visible cards.
        // Preserve original sorting, candidate caps, galleries and PHP deduplication.
        $cacheKey = 'recsections:v3:' . md5(serialize([$limitEach, $filters, $sort]));
        return ProductQueryCache::remember($cacheKey, 120, function () use ($filters, $limitEach, $sort): array {
            $sorts = [
                'best_seller' => ['so_luong_da_ban' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],
                'top_rated' => ['diem_danh_gia' => -1, 'so_luong_danh_gia' => -1, 'ma_san_pham' => -1],
                'discount' => ['phan_tram_giam' => -1, 'tien_tiet_kiem' => -1, 'ma_san_pham' => -1],
                'most_viewed' => ['luot_xem' => -1, 'ma_san_pham' => -1],
                'new' => ['ngay_tao' => -1, 'ma_san_pham' => -1],
            ];
            $pipeline = [];
            foreach ($sorts as $name => $defaultSort) {
                $filter = $this->buildProductFilters($filters);
                if ($name === 'discount') $filter = ['$and' => [$filter, $this->discountDiscoveryFilter()]];
                $stages = [['$match' => $filter]];
                $stages[] = ['$sort' => $this->buildProductSort($sort ?? (string)($filters['sort'] ?? ''), $defaultSort)];
                $stages[] = ['$limit' => max(1, min(60, max(24, $limitEach * 4)))];
                $stages[] = ['$project' => array_fill_keys([
                    'ma_san_pham','id','ten_san_pham','name','thuong_hieu','brand','ma_thuong_hieu',
                    'parent_product_id','product_group','ma_dong_san_pham','dong_san_pham',
                ], 1)];
                $stages[] = ['$replaceWith' => ['section' => ['$literal' => $name], 'product' => '$$ROOT']];
                if (!$pipeline) $pipeline = $stages;
                else $pipeline[] = ['$unionWith' => ['coll' => 'san_pham', 'pipeline' => $stages]];
            }
            // Unlike $facet, each branch can still use its own filter/sort index.
            $result = $this->db->san_pham->aggregate($pipeline, ['batchSize' => 300]);
            $sections = array_fill_keys(array_keys($sorts), []);
            foreach ($result as $row) {
                $sections[(string)$row['section']][] = $this->normalizeProductRecord($row['product']);
            }
            $ids = [];
            $idKey = static fn($id): string => get_debug_type($id) . ':' . (string)$id;
            foreach ($sections as $name => $items) {
                $sections[$name] = array_slice($this->deduplicateProductVariants($items, 1), 0, $limitEach);
                foreach ($sections[$name] as $item) $ids[$idKey($item['_id'])] = $item['_id'];
            }
            $hydrated = [];
            if ($ids) {
                foreach ($this->db->san_pham->find(['_id' => ['$in' => array_values($ids)]], [
                    'projection' => self::LISTING_PROJECTION, 'batchSize' => 80,
                ]) as $doc) $hydrated[$idKey($doc['_id'])] = $this->normalizeProductRecord($doc);
            }
            foreach ($sections as $name => $items) {
                $sections[$name] = [];
                foreach ($items as $item) {
                    $product = $hydrated[$idKey($item['_id'])] ?? null;
                    // Discovery intentionally includes sold-out cards (buying stays disabled).
                    if ($product !== null && ($product['trang_thai'] ?? '') === 'active') $sections[$name][] = $product;
                }
            }
            return $sections;
        });
    }

    private function parseLookupLabel(string $label): array {
        $label = trim($label);
        $id = null;
        if (preg_match('/\(#\s*([^)]+)\)\s*$/', $label, $matches)) {
            $id = trim((string)$matches[1]);
            $label = trim((string)preg_replace('/\s*\(#\s*[^)]+\)\s*$/', '', $label));
        }
        return [$label, $id];
    }

    private function nextNumericCode(string $collectionName, string $fieldName, int $startAt = 1): int {
        $max = $startAt - 1;
        $cursor = $this->db->{$collectionName}->find([], ['projection' => [$fieldName => 1]]);
        foreach ($cursor as $doc) {
            $value = $doc[$fieldName] ?? null;
            if (is_numeric($value)) {
                $max = max($max, (int)$value);
            }
        }
        return $max + 1;
    }

    private function exactTextRegex(string $value): \MongoDB\BSON\Regex {
        return new \MongoDB\BSON\Regex('^' . preg_quote(trim($value), '/') . '$', 'i');
    }

    private function productIdentityFilters(string $code): array {
        $code = trim($code);
        $filters = [['ma_san_pham' => $code], ['id' => $code]];
        if (is_numeric($code)) {
            $filters[] = ['ma_san_pham' => (int)$code];
            $filters[] = ['id' => (int)$code];
        }
        if ($code !== '' && preg_match('/^[a-f0-9]{24}$/i', $code)) {
            try {
                $filters[] = ['_id' => new \MongoDB\BSON\ObjectId($code)];
            } catch (Throwable $e) {
                // Keep flexible product code lookup even when ObjectId parsing fails.
            }
        }
        return $filters;
    }

    private function normalizeAdminPayload(array $data, ?array $current = null): array {
        $payload = [
            'ma_san_pham' => trim((string)($data['ma_san_pham'] ?? $current['ma_san_pham'] ?? '')),
            'ten_san_pham' => trim((string)($data['ten_san_pham'] ?? $current['ten_san_pham'] ?? '')),
            'ma_thuong_hieu' => trim((string)($data['ma_thuong_hieu'] ?? $current['ma_thuong_hieu'] ?? '')),
            'ma_danh_muc' => trim((string)($data['ma_danh_muc'] ?? $current['ma_danh_muc'] ?? '')),
            'gia_ban' => trim((string)($data['gia_ban'] ?? $current['gia_ban'] ?? '')),
            'gia_thi_truong' => trim((string)($data['gia_thi_truong'] ?? $current['gia_thi_truong'] ?? '')),
            'dung_tich' => trim((string)($data['dung_tich'] ?? $current['dung_tich'] ?? '')),
            'loai_da' => trim((string)($data['loai_da'] ?? $current['loai_da'] ?? '')),
            'mo_ta' => trim((string)($data['mo_ta'] ?? $current['mo_ta'] ?? '')),
            'thanh_phan_chinh' => trim((string)($data['thanh_phan_chinh'] ?? $current['thanh_phan_chinh'] ?? '')),
            'thanh_phan_day_du' => trim((string)($data['thanh_phan_day_du'] ?? $current['thanh_phan_day_du'] ?? '')),
            'hdsd' => trim((string)($data['hdsd'] ?? $current['hdsd'] ?? '')),
            'link_hinh_anh' => trim((string)($data['link_hinh_anh'] ?? $current['link_hinh_anh'] ?? '')),
        ];

        foreach (['ma_san_pham', 'ma_thuong_hieu', 'ma_danh_muc'] as $field) {
            if ($payload[$field] !== '' && is_numeric($payload[$field])) {
                $payload[$field] = (int)$payload[$field];
            }
        }
        foreach (['gia_ban', 'gia_thi_truong'] as $field) {
            if ($payload[$field] !== '' && is_numeric($payload[$field])) {
                $payload[$field] = (float)$payload[$field];
            }
        }
        $market = (float)($payload['gia_thi_truong'] ?? 0);
        $sale = (float)($payload['gia_ban'] ?? 0);
        $payload['phan_tram_giam'] = ($market > 0 && $sale > 0 && $market > $sale) ? round((($market - $sale) / $market) * 100) : 0;
        $status = $this->normalizeProductVisibilityStatus((string)($data['trang_thai'] ?? $current['trang_thai'] ?? 'active'));
        $payload['trang_thai'] = $status;
        $payload['status'] = $status;
        $payload['updated_at'] = new \MongoDB\BSON\UTCDateTime();
        return $payload;
    }

    public function getNextProductCode(): string {
        return (string)$this->nextNumericCode('san_pham', 'ma_san_pham', 1);
    }

    public function hasProductCode(string $code, ?string $excludeId = null): bool {
        $code = trim($code);
        if ($code === '') return false;
        foreach ($this->productIdentityFilters($code) as $filter) {
            if ($excludeId !== null && trim($excludeId) !== '') {
                $filter = ['$and' => [$filter, ['$nor' => $this->productIdentityFilters($excludeId)]]];
            }
            if ($this->db->san_pham->findOne($filter, ['projection' => ['ma_san_pham' => 1]])) {
                return true;
            }
        }
        return false;
    }

    public function hasProductName(string $name, ?string $excludeId = null): bool {
        $name = trim($name);
        if ($name === '') return false;
        $filter = ['ten_san_pham' => $this->exactTextRegex($name)];
        if ($excludeId !== null && trim($excludeId) !== '') {
            $filter = ['$and' => [$filter, ['$nor' => $this->productIdentityFilters($excludeId)]]];
        }
        return (bool)$this->db->san_pham->findOne($filter, ['projection' => ['ma_san_pham' => 1]]);
    }

    public function ensureBrandByName(string $name): ?int {
        [$name, $pickedId] = $this->parseLookupLabel($name);
        if ($pickedId !== null && $pickedId !== '') return (int)$pickedId;
        if ($name === '') return null;
        $existing = $this->db->thuong_hieu->findOne(['ten_thuong_hieu' => $this->exactTextRegex($name)]);
        if ($existing && isset($existing['ma_thuong_hieu'])) return (int)$existing['ma_thuong_hieu'];
        $id = $this->nextNumericCode('thuong_hieu', 'ma_thuong_hieu', 1);
        $this->db->thuong_hieu->insertOne(['ma_thuong_hieu' => $id, 'ten_thuong_hieu' => $name, 'created_at' => new \MongoDB\BSON\UTCDateTime(), 'updated_at' => new \MongoDB\BSON\UTCDateTime()]);
        if (self::$brandLookupMap !== null) {
            self::$brandLookupMap[(string)$id] = $name;
        }
        return $id;
    }

    public function ensureCategoryByName(string $name): ?int {
        [$name, $pickedId] = $this->parseLookupLabel($name);
        if ($pickedId !== null && $pickedId !== '') {
            $cid = (int)$pickedId;
            return $this->isLeafCategory($cid) ? $cid : null;
        }
        if ($name === '') return null;
        $existing = $this->db->danh_muc->findOne(['ten_danh_muc' => $this->exactTextRegex($name)]);
        if ($existing && isset($existing['ma_danh_muc'])) {
            $cid = (int)$existing['ma_danh_muc'];
            return $this->isLeafCategory($cid) ? $cid : null;
        }
        $id = $this->nextNumericCode('danh_muc', 'ma_danh_muc', 1);
        $this->db->danh_muc->insertOne([
            'ma_danh_muc' => $id,
            'ten_danh_muc' => $name,
            'danh_muc_day_du' => 'Sức Khỏe - Làm Đẹp -> ' . $name,
            'full_path' => 'Sức Khỏe - Làm Đẹp -> ' . $name,
            'parent_id' => null,
            'level' => 1,
            'is_leaf' => true,
            'thu_tu_hien_thi' => 99,
            'trang_thai' => 'active',
            'created_at' => new \MongoDB\BSON\UTCDateTime(),
            'updated_at' => new \MongoDB\BSON\UTCDateTime()
        ]);
        self::clearLookupCache();
        return $id;
    }

    public function adminInsert(array $data): bool {
        $this->setError(null);
        try {
            $payload = $this->normalizeAdminPayload($data);
            if ((string)$payload['ma_san_pham'] === '' || (string)$payload['ten_san_pham'] === '') {
                $this->setError('Thieu ma hoac ten san pham.');
                return false;
            }
            if ((string)$payload['ma_danh_muc'] === '' || !$this->isLeafCategory($payload['ma_danh_muc'])) {
                $this->setError('Sản phẩm chỉ được gắn vào danh mục lá.');
                return false;
            }
            $hierarchy = $this->getCanonicalCategoryHierarchy();
            $catDoc = $hierarchy['by_id'][(int)$payload['ma_danh_muc']] ?? null;
            if ($catDoc) {
                $payload['loai_san_pham'] = (string)($catDoc['ten_danh_muc'] ?? '');
                $payload['danh_muc_day_du'] = (string)($catDoc['full_path'] ?? $catDoc['danh_muc_day_du'] ?? $catDoc['ten_danh_muc'] ?? '');
            }
            $payload['ngay_tao'] = new \MongoDB\BSON\UTCDateTime();
            $payload['created_at'] = new \MongoDB\BSON\UTCDateTime();
            $this->db->san_pham->insertOne($payload);
            self::invalidateProductCache();
            $this->emitCatalogEvent(CatalogEvents::TYPE_CREATED, (string)$payload['ma_san_pham'], ['reason' => 'admin_insert']);
            return true;
        } catch (Throwable $e) {
            error_log('adminInsert failed: ' . $e->getMessage());
            $this->setError('Không thể thêm sản phẩm. Vui lòng thử lại.');
            return false;
        }
    }

    public function adminUpdate(string $id, array $data): bool {
        $this->setError(null);
        try {
            $current = $this->findById($id);
            if (!$current) {
                $this->setError('Khong tim thay san pham can cap nhat.');
                return false;
            }
            $payload = $this->normalizeAdminPayload($data, $current);
            if ((string)$payload['ma_danh_muc'] === '' || !$this->isLeafCategory($payload['ma_danh_muc'])) {
                $this->setError('Sản phẩm chỉ được gắn vào danh mục lá.');
                return false;
            }
            $hierarchy = $this->getCanonicalCategoryHierarchy();
            $catDoc = $hierarchy['by_id'][(int)$payload['ma_danh_muc']] ?? null;
            if ($catDoc) {
                $payload['loai_san_pham'] = (string)($catDoc['ten_danh_muc'] ?? '');
                $payload['danh_muc_day_du'] = (string)($catDoc['full_path'] ?? $catDoc['danh_muc_day_du'] ?? $catDoc['ten_danh_muc'] ?? '');
            }
            unset($payload['ma_san_pham'], $payload['ngay_tao'], $payload['created_at']);
            [$eventType, $changedFields] = CatalogEvents::classifyChange(is_array($current) ? $current : [], $payload);
            foreach ($this->productIdentityFilters($id) as $filter) {
                $result = $this->db->san_pham->updateOne($filter, ['$set' => $payload]);
                if ($result->getMatchedCount() > 0) {
                    self::invalidateProductCache($id);
                    $this->emitCatalogEvent($eventType, $id, ['reason' => 'admin_update', 'fields' => implode(',', array_slice($changedFields, 0, 12))]);
                    return true;
                }
            }
            $this->setError('Khong tim thay san pham can cap nhat.');
            return false;
        } catch (Throwable $e) {
            error_log('adminUpdate failed: ' . $e->getMessage());
            $this->setError('Không thể cập nhật sản phẩm.');
            return false;
        }
    }

    public function adminDelete(string $id): bool {
        $ok = $this->updateProductVisibility($id, 'inactive');
        if (!$ok && $this->getLastErrorMessage() === 'Không thể cập nhật trạng thái sản phẩm.') {
            $this->setError('Không thể xóa sản phẩm.');
        }
        return $ok;
    }

    public function updateInventory(string $id, int $stock): bool {
        $this->setError(null);
        $id = trim($id);
        $stock = max(0, $stock);
        if ($id === '') {
            $this->setError('Thieu ma san pham can cap nhat kho.');
            return false;
        }

        $payload = [
            'so_luong_ton_kho' => $stock,
            'trang_thai_kho' => $stock > 0 ? 'con_hang' : 'het_hang',
            'da_khoi_tao_kho' => true,
            'updated_at' => new \MongoDB\BSON\UTCDateTime(),
        ];

        try {
            foreach ($this->productIdentityFilters($id) as $filter) {
                $result = $this->db->san_pham->updateOne($filter, ['$set' => $payload]);
                if ($result->getMatchedCount() > 0) {
                    self::invalidateProductCache($id);
                    $this->emitCatalogEvent(CatalogEvents::TYPE_STOCK, $id, ['reason' => 'admin_inventory']);
                    return true;
                }
            }
            $this->setError('Khong tim thay san pham can cap nhat kho.');
            return false;
        } catch (Throwable $e) {
            $this->setError('Loi cap nhat ton kho: ' . $e->getMessage());
            return false;
        }
    }

    public function listBrandOptions(): array {
        $options = ['sort' => ['ten_thuong_hieu' => 1], 'batchSize' => 1000];
        $cursor = $this->db->thuong_hieu->find([], $options);
        $items = [];
        foreach ($cursor as $doc) {
            if (!empty($doc['ten_thuong_hieu'])) {
                $items[] = (array) $doc;
            }
        }
        return $items;
    }

    public function getBrands(): array {
        return $this->listBrandOptions();
    }

    public function listCategoryOptions(bool $onlyLeaf = true): array {
        $hierarchy = $this->getCanonicalCategoryHierarchy();
        $byId = $hierarchy['by_id'];
        $children = $hierarchy['children'];
        $roots = $hierarchy['roots'];

        $orderedIds = [];
        $traverse = function (int $nodeId, array $visited = []) use (&$traverse, $children, &$orderedIds): void {
            if (isset($visited[$nodeId])) return;
            $visited[$nodeId] = true;
            $orderedIds[] = $nodeId;
            foreach ($children[$nodeId] ?? [] as $childId) {
                $traverse($childId, $visited);
            }
        };
        foreach ($roots as $rootId) {
            $traverse($rootId);
        }
        foreach (array_keys($byId) as $id) {
            if (!in_array($id, $orderedIds, true)) {
                $orderedIds[] = $id;
            }
        }

        $items = [];
        foreach ($orderedIds as $id) {
            $cat = $byId[$id] ?? null;
            if (!$cat) continue;
            if ($onlyLeaf && !$this->isLeafCategory($id)) {
                continue;
            }
            $pid = $cat['parent_id'] ?? null;
            $cat['parent_name'] = ($pid !== null && isset($byId[$pid])) ? $byId[$pid]['ten_danh_muc'] : '';
            $items[] = $cat;
        }

        return $items;
    }

    public function getCategories(): array {
        return $this->listCategoryOptions(true);
    }

    /** Bước routine mẫu: key => [nhãn, các đuôi danh_muc_day_du]. */
    private const ROUTINE_STEPS = [
        'lam_sach' => ['Làm sạch', ['Làm Sạch Da -> Sữa Rửa Mặt']],
        'dac_tri' => ['Đặc trị', ['Đặc Trị -> Serum / Tinh Chất']],
        'duong_am' => ['Dưỡng ẩm', ['Dưỡng Ẩm -> Kem / Gel / Dầu Dưỡng', 'Dưỡng Ẩm -> Lotion / Sữa Dưỡng']],
        'chong_nang' => ['Chống nắng', ['Chống Nắng Da Mặt']],
    ];

    /** Nhãn 4 bước routine: key => nhãn hiển thị. */
    public static function routineStepLabels(): array {
        $out = [];
        foreach (self::ROUTINE_STEPS as $step => [$label]) {
            $out[$step] = $label;
        }
        return $out;
    }

    /**
     * Bước routine của một sản phẩm: suffix danh mục ở cuối `danh_muc_day_du`
     * (đứng đầu chuỗi hoặc sau khoảng trắng), cùng quy tắc với routineStarter. Không khớp -> null.
     */
    public static function routineStepOf(array $product): ?string {
        $path = trim((string)($product['danh_muc_day_du'] ?? ''));
        if ($path === '') {
            return null;
        }
        foreach (self::ROUTINE_STEPS as $step => [, $suffixes]) {
            $pattern = '/(^|\s)(' . implode('|', array_map(static fn(string $x): string => preg_quote($x, '/'), $suffixes)) . ')$/u';
            if (preg_match($pattern, $path) === 1) {
                return $step;
            }
        }
        return null;
    }

    /**
     * Routine mẫu 4 bước cho trang chủ khách: mỗi bước 1 SP bán chạy hợp loại da (không có thì lấy "mọi loại da").
     * Bước thiếu SP bị bỏ. Cache 30 phút / loại da.
     * @return array<int,array{step:string,label:string,product:array}>
     */
    public function routineStarter(string $skinKey): array {
        if (!in_array($skinKey, SearchSkinProfile::SKIN_TYPES, true)) {
            return [];
        }
        return ProductQueryCache::remember('home:routine:v1:' . $skinKey, 1800, function () use ($skinKey): array {
            $out = [];
            foreach (self::ROUTINE_STEPS as $step => [$label, $suffixes]) {
                $pattern = '(^|\s)(' . implode('|', array_map(static fn(string $x): string => preg_quote($x, '/'), $suffixes)) . ')$';
                $product = null;
                $tryKeys = $skinKey === 'moi_loai_da' ? ['moi_loai_da'] : [$skinKey, 'moi_loai_da'];
                foreach ($tryKeys as $tk) {
                    $filter = ['$and' => [
                        $this->availableProductFilter(),
                        ['loai_da_keys' => $tk],
                        ['danh_muc_day_du' => new \MongoDB\BSON\Regex($pattern)],
                    ]];
                    $cursor = $this->db->san_pham->find($filter, [
                        'sort' => ['so_luong_da_ban' => -1, 'diem_danh_gia' => -1, 'ma_san_pham' => -1],
                        'limit' => 6,
                        'projection' => self::LISTING_PROJECTION,
                    ]);
                    foreach ($cursor as $doc) {
                        $p = $this->normalizeProductRecord($doc);
                        if ($p && $this->isProductAvailable($p)) {
                            $product = $p;
                            break;
                        }
                    }
                    if ($product !== null) {
                        break;
                    }
                }
                if ($product !== null) {
                    $out[] = ['step' => $step, 'label' => $label, 'product' => $product];
                }
            }
            return $out;
        });
    }
}
