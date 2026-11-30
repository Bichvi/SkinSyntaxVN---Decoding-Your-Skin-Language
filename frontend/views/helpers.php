<?php
// backend/app/helpers.php

function fixMojibake($text) {
    if (!is_string($text) || $text === '') {
        return $text;
    }

    static $generatedMap = null;
    if ($generatedMap === null) {
        $generatedMap = [];
        $chars = preg_split('//u', 'ÀÁẢÃẠÂẦẤẨẪẬĂẰẮẲẴẶÈÉẺẼẸÊỀẾỂỄỆÌÍỈĨỊÒÓỎÕỌÔỒỐỔỖỘƠỜỚỞỠỢÙÚỦŨỤƯỪỨỬỮỰỲÝỶỸỴĐàáảãạâầấẩẫậăằắẳẵặèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ·©«»–—‘’“”', -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $toLatin1Text = static function (string $value): string {
            $windows1252 = [
                0x80 => '€', 0x82 => '‚', 0x83 => 'ƒ', 0x84 => '„', 0x85 => '…',
                0x86 => '†', 0x87 => '‡', 0x88 => 'ˆ', 0x89 => '‰', 0x8A => 'Š',
                0x8B => '‹', 0x8C => 'Œ', 0x8E => 'Ž', 0x91 => '‘', 0x92 => '’',
                0x93 => '“', 0x94 => '”', 0x95 => '•', 0x96 => '–', 0x97 => '—',
                0x98 => '˜', 0x99 => '™', 0x9A => 'š', 0x9B => '›', 0x9C => 'œ',
                0x9E => 'ž', 0x9F => 'Ÿ',
            ];
            $bytes = unpack('C*', $value) ?: [];
            $out = '';
            foreach ($bytes as $byte) {
                if (isset($windows1252[(int)$byte])) {
                    $out .= $windows1252[(int)$byte];
                    continue;
                }
                $out .= function_exists('mb_chr') ? mb_chr((int)$byte, 'UTF-8') : html_entity_decode('&#' . (int)$byte . ';', ENT_NOQUOTES, 'UTF-8');
            }
            return $out;
        };
        foreach ($chars as $char) {
            $once = $toLatin1Text($char);
            $twice = $toLatin1Text($once);
            $third = $toLatin1Text($twice);
            $fourth = $toLatin1Text($third);
            foreach ([$fourth, $third, $twice, $once] as $variant) {
                $generatedMap[$variant] = $char;
                // Some files were partly repaired before, leaving mixed fragments such as "ệ".
                // Add those reduced variants too so code text can be normalized without touching DB data.
                $reduced = str_replace(
                    [
                        "\xC3\x83\xC2\xA1\xC3\x82\xC2\xBB",
                        "\xC3\x83\xC2\xA1\xC3\x82\xC2\xBA",
                        "\xC3\x83\xE2\x82\xAC\xC5\xBE",
                        "\xC3\x83\xE2\x80\xA0",
                        "\xC3\x83\xE2\x80\xA6",
                    ],
                    ['á»', 'áº', 'Ä', 'Æ', 'Å'],
                    $variant
                );
                $generatedMap[$reduced] = $char;
            }
        }
        uksort($generatedMap, static fn($a, $b) => strlen($b) <=> strlen($a));
    }

    return strtr($text, $generatedMap);
}

function h($str) {
    return htmlspecialchars(fixMojibake((string)($str ?? '')), ENT_QUOTES, 'UTF-8');
}

function product_stock_quantity(array $product): ?int {
    foreach (['so_luong_ton_kho', 'ton_kho_hien_thi', 'so_luong_ton', 'ton_kho', 'stock', 'quantity'] as $field) {
        if (array_key_exists($field, $product) && $product[$field] !== null && $product[$field] !== '') {
            return max(0, (int)$product[$field]);
        }
    }
    return null;
}

function product_is_out_of_stock(array $product): bool {
    $status = strtolower(trim((string)($product['trang_thai_kho'] ?? '')));
    $stock = product_stock_quantity($product);
    return $status === 'het_hang' || ($stock !== null && $stock <= 0);
}

// Chấm điểm URL ảnh để không chọn banner/thumbnail 20x50, 70x70 hoặc 80x80
// làm ảnh chính rồi phóng lớn gây mờ. Giữ nguyên thứ tự gốc khi điểm bằng nhau.
function image_url_score(string $url): int {
    $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?: $url));
    $score = 0;

    if (strpos($path, '/catalog/product/') !== false) $score += 400;
    if (strpos($path, '/wysiwyg/') !== false) $score += 250;
    // Promotion composites are frequently removed from the source catalog;
    // prefer a stable product/detail image when both are available.
    if (strpos($path, 'promotions-auto') !== false) $score -= 650;
    if (strpos($path, '/hsk/') !== false) $score -= 600;

    if (preg_match('/(?:^|[_-])img[_-](\d+)x(\d+)(?:[_-]|\.|$)/i', $path, $m)) {
        $maxDimension = max((int)$m[1], (int)$m[2]);
        if ($maxDimension <= 100) {
            $score -= 700;
        } elseif ($maxDimension < 300) {
            $score -= 150;
        } elseif ($maxDimension >= 400) {
            $score += 300;
        }
    }

    return $score;
}

// Ảnh thumbnail nhỏ bị phóng lên gallery sẽ mất nét và không đọc được chữ.
// Chỉ loại các URL có kích thước thấp được ghi rõ; ảnh chi tiết WYSIWYG không
// ghi kích thước vẫn được giữ lại để trình duyệt kiểm tra và hiển thị.
function image_url_is_gallery_quality(string $url): bool {
    $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?: $url));
    if (preg_match('/(?:^|[_-])img[_-](\d+)x(\d+)(?:[_-]|\.|$)/i', $path, $m)) {
        return max((int)$m[1], (int)$m[2]) >= 400;
    }

    return true;
}

function image_url_candidates($raw): array {
    $parts = preg_split('/\s*\|\s*/', trim((string)$raw)) ?: [];
    $ranked = [];
    $seen = [];
    foreach ($parts as $index => $part) {
        $url = trim((string)$part);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) continue;
        if (!image_url_is_gallery_quality($url)) continue;
        $key = strtolower($url);
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $ranked[] = [
            'url' => $url,
            'score' => image_url_score($url),
            'index' => $index,
        ];
    }

    usort($ranked, static function (array $left, array $right): int {
        return ($right['score'] <=> $left['score']) ?: ($left['index'] <=> $right['index']);
    });

    return array_values(array_map(static fn(array $item): string => $item['url'], $ranked));
}

// Tách chuỗi "url1 | url2 | url3" -> lấy ảnh có chất lượng phù hợp nhất.
function first_image_url($raw) {
    $candidates = image_url_candidates($raw);
    return $candidates[0] ?? null;
}

// Gộp các trường ảnh khác nhau từ catalog/API. Một số response có image_url
// nhưng vẫn tạo link_hinh_anh rỗng; gom tất cả giúp resolver chọn được ảnh thật.
function product_image_source(array $product): string {
    $sources = [];
    foreach (['image_url', 'image', 'link_hinh_anh', 'hinh_anh'] as $key) {
        $value = $product[$key] ?? '';
        if (is_array($value)) {
            $value = implode(' | ', array_map('strval', $value));
        }
        $value = trim((string)$value);
        if ($value !== '') $sources[] = $value;
    }
    return implode(' | ', array_values(array_unique($sources)));
}

// Sinh danh sách ảnh dự phòng cho trường hợp URL ảnh chính từ catalog đã hết hạn.
// Không gọi mạng từ PHP; trình duyệt chỉ thử lần lượt các URL vốn đã có trong dữ liệu sản phẩm.
function product_image_urls(array $product, int $max = 10, bool $includeSmall = false): array {
    $parts = [];
    foreach (['image_url', 'image', 'link_hinh_anh', 'hinh_anh'] as $key) {
        $value = $product[$key] ?? '';
        if (is_array($value)) {
            $value = implode(' | ', array_map('strval', $value));
        }
        foreach (preg_split('/\s*\|\s*/', trim((string)$value)) ?: [] as $part) {
            $url = trim((string)$part);
            if ($url !== '') {
                $parts[] = $url;
            }
        }
    }

    $candidates = [];
    $seen = [];
    $seenDetailImage = false;
    foreach (array_slice($parts, 0, 16) as $index => $url) {
        if (!filter_var($url, FILTER_VALIDATE_URL)) continue;
        if (!$includeSmall && !image_url_is_gallery_quality($url)) continue;
        $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?: $url));
        if (strpos($path, '/hsk/') !== false || preg_match('#/(?:brand|logo)/#i', $path)) continue;
        if ($seenDetailImage && strpos($path, '/catalog/product/') !== false) break;
        if (strpos($path, '/wysiwyg/') !== false) {
            $seenDetailImage = true;
        }
        $key = strtolower($url);
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $candidates[] = [
            'url' => $url,
            'score' => image_url_score($url),
            'index' => $index,
        ];
    }

    usort($candidates, static function (array $left, array $right): int {
        return ($right['score'] <=> $left['score']) ?: ($left['index'] <=> $right['index']);
    });

    return array_slice(array_values(array_map(static fn(array $item): string => $item['url'], $candidates)), 0, max(1, $max));
}

function product_image_fallbacks_json(array $product, ?string $current = null): string {
    $current = trim((string)($current ?? ''));
    $fallbacks = array_values(array_filter(
        product_image_urls($product, 12),
        static fn(string $url): bool => $current === '' || $url !== $current
    ));
    return htmlspecialchars(
        (string)json_encode(array_slice($fallbacks, 0, 8), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Thumbnail cards can safely fall back to a small catalog image. Gallery
// callers keep the high-resolution-only contract above so a 70x70/80x80 URL
// is never promoted into a large product gallery.
function product_thumbnail_fallbacks_json(array $product, ?string $current = null): string {
    $current = trim((string)($current ?? ''));
    $fallbacks = array_values(array_filter(
        product_image_urls($product, 12, true),
        static fn(string $url): bool => $current === '' || $url !== $current
    ));
    return htmlspecialchars(
        (string)json_encode(array_slice($fallbacks, 0, 10), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ENT_QUOTES,
        'UTF-8'
    );
}

if (!function_exists('product_brand_label')) {
    function product_brand_label(array $product): string {
        $sources = [$product];
        foreach (['raw_product', 'product', 'product_data'] as $nestedKey) {
            if (isset($product[$nestedKey]) && is_array($product[$nestedKey])) {
                $sources[] = $product[$nestedKey];
            }
        }

        foreach ($sources as $source) {
            foreach (['thuong_hieu', 'brand', 'ten_thuong_hieu', 'brand_name'] as $key) {
                $label = trim((string)($source[$key] ?? ''));
                if ($label !== '') {
                    return $label;
                }
            }
        }
        return 'SkinSyntax';
    }
}

if (!function_exists('homepage_visual_asset')) {
    function homepage_visual_asset(string $kind, string $label): string {
        $normalized = mb_strtolower(trim($label), 'UTF-8');
        $relative = '';

        if ($kind === 'category') {
            $categoryAssets = [
                'làm sạch da' => 'cleansing.jpg',
                'chống nắng da mặt' => 'sunscreen.jpg',
                'dưỡng ẩm' => 'moisturizing.jpg',
                'đặc trị' => 'treatment.jpg',
                'dưỡng môi' => 'lip-care.jpg',
                'dưỡng mắt' => 'eye-care.jpg',
                'bộ chăm sóc da' => 'skincare-set.jpg',
                'mặt nạ' => 'mask.jpg',
            ];
            $file = $categoryAssets[$normalized] ?? '';
            if ($file !== '') {
                $relative = 'assets/images/home-categories/' . $file;
            }
        } elseif ($kind === 'brand') {
            $brandAssets = [
                'dermal' => 'dermal.jpg',
                'elixir' => 'elixir.jpg',
                'felina' => 'felina.jpg',
                'hexze' => 'hexze.jpg',
                'loreal' => 'loreal.jpg',
                "l'oreal" => 'loreal.jpg',
                'melano cc' => 'melano-cc.jpg',
                'naris cosmetics' => 'naris-cosmetics.jpg',
                'vichy' => 'vichy.jpg',
            ];
            // Product imagery remains the first choice. This local neutral
            // background prevents a broken catalog URL from becoming a
            // SkinSyntax placeholder while keeping the brand name in the card.
            $file = $brandAssets[$normalized] ?? 'dermal.jpg';
            $relative = 'assets/images/home-brands/' . $file;
        }

        if ($relative === '' || !is_file(dirname(__DIR__) . '/public/' . $relative)) {
            return '';
        }

        $baseUrl = defined('BASE_URL') ? BASE_URL : '.';
        return rtrim($baseUrl, '/') . '/' . $relative;
    }
}

// Lấy nhiều ảnh cho gallery, ưu tiên ảnh sản phẩm lớn hơn thumbnail/banner.
function split_image_urls(?string $raw, int $max = 8): array {
    if (!$raw) return [];

    $remoteCandidates = image_url_candidates($raw);
    if ($remoteCandidates !== []) {
        return array_slice($remoteCandidates, 0, $max);
    }

    $parts = preg_split('/\s*\|\s*/', trim($raw)) ?: [];
    $urls = [];
    foreach ($parts as $part) {
        $resolved = resolve_image_url(trim((string)$part));
        if ($resolved === '' || in_array($resolved, $urls, true)) continue;
        $urls[] = $resolved;
        if (count($urls) >= $max) break;
    }
    return $urls;
}

if (!function_exists('default_placeholder_image')) {
    function default_placeholder_image(): string {
        $baseUrl = defined('BASE_URL') ? BASE_URL : '.';
        return $baseUrl . '/assets/images/placeholder.svg';
    }
}

function resolve_image_url(?string $raw): string {
    $raw = trim((string)($raw ?? ''));
    if ($raw === '') {
        return default_placeholder_image();
    }

    $remoteUrl = first_image_url($raw);
    if ($remoteUrl !== null) {
        return $remoteUrl;
    }

    $parts = preg_split('/\s*\|\s*/', $raw) ?: [];
    $candidate = trim((string)($parts[0] ?? ''));
    if ($candidate === '') {
        return '';
    }

    if (preg_match('/^https?:\/\//i', $candidate)) {
        return $candidate;
    }

    $normalized = str_replace('\\', '/', $candidate);
    $normalized = preg_replace('#^\./+#', '', $normalized) ?: $normalized;

    if (strpos($normalized, 'backend/public/uploads/products/') !== false) {
        $normalized = substr($normalized, strpos($normalized, 'backend/public/uploads/products/') + strlen('backend/public/uploads/products/'));
    }

    if (strpos($normalized, 'uploads/products/') !== false) {
        $normalized = substr($normalized, strpos($normalized, 'uploads/products/') + strlen('uploads/products/'));
    }

    if (strpos($normalized, 'backend/public/uploads/reviews/') !== false) {
        $normalized = substr($normalized, strpos($normalized, 'backend/public/') + strlen('backend/public/'));
        return BASE_URL . '/' . str_replace('%2F', '/', rawurlencode(ltrim($normalized, '/')));
    }

    if (strpos($normalized, 'uploads/reviews/') === 0) {
        return BASE_URL . '/' . str_replace('%2F', '/', rawurlencode(ltrim($normalized, '/')));
    }

    $normalized = ltrim($normalized, '/');

    if ($normalized === '') {
        return '';
    }

    return BASE_URL . '/uploads/products/' . str_replace('%2F', '/', rawurlencode($normalized));
}

function live_cover_url(string $roomId, string $cover): string {
    if (preg_match('~^uploads/live_thumbnails/[a-f0-9]{32}\.(?:jpg|png|webp)$~D', $cover)) {
        return BASE_URL . '/index.php?' . http_build_query(['r' => 'api_live_products', 'id' => $roomId, 'cover' => basename($cover)]);
    }
    return resolve_image_url($cover);
}

function nl2br_safe(?string $text): string {
    return nl2br(h($text ?? ''));
}

function vnd($value) {
    if ($value === null || $value === '') return '0 đ';
    if (!is_numeric($value)) {
        $num = preg_replace('/[^\d]/', '', (string)$value);
        $value = $num === '' ? 0 : (int)$num;
    }
    return number_format((float)$value, 0, ',', '.') . ' đ';
}

function product_discount_percent(array $product): ?int {
    $storedPercent = trim((string)($product['phan_tram_giam'] ?? ''));
    if ($storedPercent !== '' && is_numeric($storedPercent)) {
        $percent = (int)round((float)$storedPercent);
        return $percent > 0 ? $percent : null;
    }

    $giaBan = trim((string)($product['gia_ban'] ?? ''));
    $giaThiTruong = trim((string)($product['gia_thi_truong'] ?? ''));
    if ($giaBan === '' || $giaThiTruong === '' || !is_numeric($giaBan) || !is_numeric($giaThiTruong)) {
        return null;
    }

    $giaBanNum = (float)$giaBan;
    $giaThiTruongNum = (float)$giaThiTruong;
    if ($giaBanNum <= 0 || $giaThiTruongNum <= 0 || $giaThiTruongNum <= $giaBanNum) {
        return null;
    }

    $percent = (int)round((($giaThiTruongNum - $giaBanNum) / $giaThiTruongNum) * 100);
    return $percent > 0 ? $percent : null;
}

/**
 * Fix lỗi bạn gặp: $_SESSION['flash'] bị set thành string đâu đó -> offset error.
 */
function set_flash($key, $message) {
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][$key] = $message;
}

function get_flash($key) {
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) return null;
    if (!array_key_exists($key, $_SESSION['flash'])) return null;
    $msg = $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);
    // Trang đang hiển thị thông báo một lần thì Service Worker không được lưu (phòng khi middleware đầu request chưa thấy).
    if ($msg !== null && $msg !== '' && !headers_sent()) {
        header('X-SS-No-Store-Page: 1');
    }
    return $msg;
}

/** Nhãn ngắn của phiên/tài khoản hiện tại: 'guest' hoặc hash 12 ký tự; dùng cho cookie + meta ss-auth-tag. */
function ss_auth_tag(): string {
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) return 'guest';
    $who = (string)($user['id'] ?? $user['ma_kh'] ?? $user['email'] ?? '');
    if ($who === '') return 'guest';
    return substr(hash('sha256', $who . '|' . session_name()), 0, 12);
}

/**
 * Header cho cache trang của Service Worker: cookie ss_auth_tag (không HttpOnly để JS so sánh với meta)
 * và X-SS-No-Store-Page khi trang sẽ hiển thị thông báo flash một lần. Gọi sớm trong front controller (trước mọi output).
 */
function ss_emit_page_headers(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || headers_sent()) return;
    $tag = ss_auth_tag();
    if (($_COOKIE['ss_auth_tag'] ?? null) !== $tag) {
        setcookie('ss_auth_tag', $tag, [
            'expires' => 0,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }
    $flash = $_SESSION['flash'] ?? null;
    $hasFlash = is_array($flash) ? count(array_filter($flash, static fn($v) => $v !== null && $v !== '')) > 0 : ($flash !== null && $flash !== '');
    if ($hasFlash) {
        header('X-SS-No-Store-Page: 1');
    }
}

function get_top_10_sale_products(): array {
    static $memoryCache = [];

    $recentViewed = is_array($_SESSION['recent_viewed_products'] ?? null)
        ? array_values($_SESSION['recent_viewed_products'])
        : [];
    $cartIds = [];
    foreach ((array)($_SESSION['gio_hang'] ?? []) as $key => $value) {
        $id = is_array($value) ? ($value['ma_san_pham'] ?? $key) : $key;
        $id = trim((string)$id);
        if ($id !== '' && ctype_digit($id)) {
            $cartIds[] = $id;
        }
    }
    $searchHistory = is_array($_SESSION['search_history'] ?? null)
        ? array_slice(array_values($_SESSION['search_history']), -6)
        : [];

    global $db, $pdo;
    $mongoDb = $db ?? $pdo;
    if (!$mongoDb) return [];

    $profile = null;
    $email = trim((string)($_SESSION['user']['email'] ?? ''));
    if ($email !== '' && current_role() === 'khach_hang' && class_exists('TaiKhoan')) {
        try {
            $account = new TaiKhoan($mongoDb);
            $customer = $account->getKhachHangByEmail($email);
            if (!empty($customer['recommendation_consent'] ?? $customer['privacy_consent'] ?? false)) {
                $profile = $account->getSelectedSkinProfileByEmail($email);
            }
        } catch (Throwable $e) {
            $profile = null;
        }
    }

    $hasPersonalContext = $recentViewed !== [] || $cartIds !== [] || $searchHistory !== [] || is_array($profile);
    $cacheKey = $hasPersonalContext ? 'personalized' : 'guest';
    if (isset($memoryCache[$cacheKey])) {
        return $memoryCache[$cacheKey];
    }

    $cacheFile = dirname(__DIR__, 2) . '/backend/storage/cache/top_10_sale_cache.json';
    if (!$hasPersonalContext && file_exists($cacheFile)) {
        $mtime = filemtime($cacheFile);
        if ($mtime !== false && (time() - $mtime) < 3600) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && !empty($cached)) {
                $memoryCache[$cacheKey] = $cached;
                return $memoryCache[$cacheKey];
            }
        }
    }

    try {
        if (!class_exists('SanPham')) {
            require_once dirname(__DIR__, 2) . '/backend/app/models/SanPham.php';
        }
        $spModel = new SanPham($mongoDb);
        $build = function () use ($spModel, $hasPersonalContext, $recentViewed, $cartIds, $searchHistory, $profile): array {
            // Lấy một tập sale rộng rồi xếp hạng theo ngữ cảnh phiên hiện tại. Khách chưa có
            // tín hiệu vẫn nhận thứ tự giảm giá cũ, không ghi hồ sơ cá nhân vào cache dùng chung.
            $candidates = $spModel->getDiscountProducts([], $hasPersonalContext ? 48 : 10);

            $normalize = static function ($value): string {
                if ($value instanceof Traversable) {
                    $value = iterator_to_array($value);
                }
                if (is_array($value)) {
                    $value = implode(' ', array_map('strval', $value));
                }
                $text = mb_strtolower(trim((string)$value), 'UTF-8');
                $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;
                return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
            };
            $tokens = static function ($value) use ($normalize): array {
                $parts = preg_split('/\s+/u', $normalize($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                return array_values(array_unique(array_filter($parts, static fn($part) => mb_strlen($part, 'UTF-8') >= 3)));
            };

            $signalIds = array_values(array_unique(array_filter(array_merge($recentViewed, $cartIds), static function ($id) {
                if (!is_string($id) && !is_int($id)) return false;
                $id = trim((string)$id);
                return $id !== '' && ctype_digit($id);
            })));
            $signalProducts = $signalIds ? $spModel->findVisibleByIds($signalIds) : [];
            $signalBrands = [];
            $signalCategories = [];
            foreach ($signalProducts as $signalProduct) {
                $brand = $normalize($signalProduct['thuong_hieu'] ?? '');
                $category = $normalize($signalProduct['loai_san_pham'] ?? $signalProduct['danh_muc_day_du'] ?? '');
                if ($brand !== '') $signalBrands[$brand] = true;
                if ($category !== '') $signalCategories[$category] = true;
            }

            $profileText = '';
            $budget = 0;
            if (is_array($profile)) {
                $profileText = implode(' ', [
                    (string)($profile['loai_da'] ?? ''),
                    is_array($profile['van_de_da'] ?? null) ? implode(' ', $profile['van_de_da']) : (string)($profile['van_de_da'] ?? ''),
                    (string)($profile['muc_tieu_cham_soc'] ?? ''),
                ]);
                $budget = max(0, (int)($profile['ngan_sach'] ?? 0));
            }
            $profileTokens = $tokens($profileText);
            $searchTokens = $tokens(implode(' ', array_map(static function ($value): string {
                return is_string($value) || is_numeric($value) ? (string)$value : '';
            }, $searchHistory)));
            $cartSet = array_fill_keys(array_map('strval', $cartIds), true);

            foreach ($candidates as &$candidate) {
                $id = (string)($candidate['ma_san_pham'] ?? $candidate['id'] ?? '');
                $salePrice = (float)($candidate['gia_ban'] ?? 0);
                $marketPrice = (float)($candidate['gia_thi_truong'] ?? 0);
                $discount = $marketPrice > $salePrice ? (int)round((($marketPrice - $salePrice) / $marketPrice) * 100) : 0;
                $brand = $normalize($candidate['thuong_hieu'] ?? '');
                $category = $normalize($candidate['loai_san_pham'] ?? $candidate['danh_muc_day_du'] ?? '');
                $haystack = $normalize(implode(' ', [
                    (string)($candidate['ten_san_pham'] ?? ''),
                    (string)($candidate['thuong_hieu'] ?? ''),
                    (string)($candidate['loai_san_pham'] ?? ''),
                    (string)($candidate['danh_muc_day_du'] ?? ''),
                    (string)($candidate['loai_da'] ?? ''),
                    (string)($candidate['cong_dung'] ?? ''),
                ]));

                $score = $discount / 10;
                $reason = '';
                $profileMatches = array_values(array_filter($profileTokens, static fn($token) => str_contains($haystack, $token)));
                $searchMatches = array_values(array_filter($searchTokens, static fn($token) => str_contains($haystack, $token)));
                if ($profileMatches !== []) {
                    $score += min(8, count($profileMatches) * 2.5);
                    $reason = 'Hợp hồ sơ da';
                }
                if ($brand !== '' && isset($signalBrands[$brand])) {
                    $score += 5;
                    if ($reason === '') $reason = 'Theo thương hiệu bạn quan tâm';
                }
                if ($category !== '' && isset($signalCategories[$category])) {
                    $score += 4;
                    if ($reason === '') $reason = 'Cùng nhóm sản phẩm bạn quan tâm';
                }
                if ($searchMatches !== []) {
                    $score += min(6, count($searchMatches) * 2);
                    if ($reason === '') $reason = 'Theo tìm kiếm gần đây';
                }
                if ($budget > 0 && $salePrice > 0 && $salePrice <= $budget) {
                    $score += 2;
                    if ($reason === '') $reason = 'Trong ngân sách của bạn';
                }
                if (isset($cartSet[$id])) {
                    $score -= 20; // Không lặp lại món đã nằm trong giỏ.
                }
                $candidate['_sale_popup_score'] = $score;
                $candidate['_sale_popup_reason'] = $reason;
                $candidate['_sale_popup_discount'] = $discount;
            }
            unset($candidate);

            if ($hasPersonalContext) {
                usort($candidates, static function (array $a, array $b): int {
                    $byScore = ($b['_sale_popup_score'] ?? 0) <=> ($a['_sale_popup_score'] ?? 0);
                    return $byScore !== 0 ? $byScore : (($b['_sale_popup_discount'] ?? 0) <=> ($a['_sale_popup_discount'] ?? 0));
                });
            }

            $result = [];
            foreach (array_slice($candidates, 0, 10) as $item) {
                $id = (string)($item['ma_san_pham'] ?? $item['id'] ?? (isset($item['_id']) ? (string)$item['_id'] : ''));
                $salePrice = (float)($item['gia_ban'] ?? 0);
                $marketPrice = (float)($item['gia_thi_truong'] ?? 0);
                $discount = $marketPrice > $salePrice ? (int)round((($marketPrice - $salePrice) / $marketPrice) * 100) : 0;
                $img = resolve_image_url((string)($item['link_hinh_anh'] ?? $item['image_url'] ?? ''));
                $result[] = [
                    'id' => $id,
                    'name' => (string)($item['ten_san_pham'] ?? ''),
                    'brand' => (string)($item['thuong_hieu'] ?? 'SkinSyntax'),
                    'price' => (int)$salePrice,
                    'market_price' => (int)$marketPrice,
                    'discount' => $discount,
                    'image' => $img !== '' ? $img : default_placeholder_image(),
                    'detail_url' => BASE_URL . '/index.php?r=chitiet&id=' . rawurlencode($id),
                    'personalized' => $hasPersonalContext && (string)($item['_sale_popup_reason'] ?? '') !== '',
                    'reason' => (string)($item['_sale_popup_reason'] ?? ''),
                ];
            }
            return $result;
        };

        // Chỉ cache chung cho khách chưa có tín hiệu. Danh sách cá nhân hóa sống trong đúng request.
        if (!$hasPersonalContext && class_exists('ProductQueryCache')) {
            $memoryCache[$cacheKey] = ProductQueryCache::remember('top10Sale:' . (defined('BASE_URL') ? BASE_URL : ''), 120, $build);
            return $memoryCache[$cacheKey];
        }
        $memoryCache[$cacheKey] = $build();
        return $memoryCache[$cacheKey];
    } catch (Throwable $e) {
        return [];
    }
}

function is_logged_in(): bool {
    return !empty($_SESSION['user']);
}

function current_user() {
    return $_SESSION['user'] ?? null;
}

function account_avatar_url(array $user, bool $relative = false): string {
    $key = (string)($user['avatar_key'] ?? '');
    if (preg_match('/^[a-f0-9]{40}$/D', $key)) {
        return ($relative ? '' : BASE_URL . '/') . 'index.php?r=account_avatar_image&key=' . $key .
            '&v=' . rawurlencode((string)($user['avatar_version'] ?? ''));
    }
    return '';
}

function current_role(): string {
    $user = current_user() ?? [];
    if (empty($user)) {
        return 'guest';
    }

    $rawRole = strtolower(trim((string)($user['role'] ?? $user['vai_tro'] ?? '')));
    $maVaiTro = (int)($user['ma_vai_tro'] ?? 0);

    if ($rawRole === 'admin' || $maVaiTro === 1 || in_array($rawRole, ['quan_tri', 'quản trị', 'quan tri', 'quantri'], true)) {
        return 'admin';
    }

    if ($rawRole === 'nhanvien' || $rawRole === 'staff' || $maVaiTro === 2 || in_array($rawRole, ['nhân viên', 'nhan vien', 'nv'], true)) {
        return 'nhanvien';
    }

    if ($rawRole !== '') {
        return $rawRole;
    }

    return 'khach_hang';
}

function route_access_map(): array {
    return [
        'admin_dashboard' => ['admin'],
        'admin_content_articles' => ['admin', 'nhanvien'],
        'admin_content_article_save' => ['admin', 'nhanvien'],
        'admin_content_article_transition' => ['admin', 'nhanvien'],
        'admin_content_article_publish' => ['admin', 'nhanvien'],
        'admin_content_article_archive' => ['admin', 'nhanvien'],
        'admin_content_article_restore_draft' => ['admin', 'nhanvien'],
        'admin_content_article_preview' => ['admin', 'nhanvien'],
        'admin_content_article_upload' => ['admin', 'nhanvien'],
        'admin_content_category_save' => ['admin'],
        'admin_sp' => ['admin'],
        'admin_sp_create' => ['admin'],
        'admin_sp_edit' => ['admin'],
        'admin_sp_sua' => ['admin'],
        'admin_sp_tags' => ['admin'],
        'admin_tag_review' => ['admin'],
        'admin_tag_review_act' => ['admin'],
        'admin_search_ops' => ['admin'],
        'admin_sp_delete' => ['admin'],
        'admin_sp_visibility' => ['admin'],
        'admin_categories' => ['admin'],
        'admin_category_save' => ['admin'],
        'admin_category_delete' => ['admin'],
        'admin_vouchers' => ['admin'],
        'admin_voucher_save' => ['admin'],
        'admin_voucher_delete' => ['admin'],
        'admin_flash_sales' => ['admin'],
        'admin_flash_sale_create' => ['admin'],
        'admin_flash_sale_edit' => ['admin'],
        'admin_flash_sale_save' => ['admin'],
        'admin_flash_sale_toggle' => ['admin'],
        'admin_flash_sale_delete' => ['admin'],
        'admin_flash_sale_detail' => ['admin'],
        'api_admin_flash_sale_search_products' => ['admin'],
        'admin_users' => ['admin'],
        'admin_customer_save' => ['admin'],
        'admin_customer_delete' => ['admin'],
        'admin_staff_save' => ['admin'],
        'admin_staff_delete' => ['admin'],
        'admin_staff_hard_delete' => ['admin'],
        'admin_orders' => ['admin'],
        'admin_order_status' => ['admin'],
        'admin_lives' => ['admin', 'nhanvien'],
        'admin_live_create' => ['admin', 'nhanvien'],
        'admin_live_status' => ['admin', 'nhanvien'],
        'admin_live_delete' => ['admin', 'nhanvien'],
        'admin_live_pin_product' => ['admin', 'nhanvien'],
        'admin_ai_idol' => ['admin'],
        'admin_ai_product_videos' => ['admin'],
        'admin_reports' => ['admin'],
        'admin_feature_feedback' => ['admin'],
        'admin_questions' => ['admin', 'nhanvien'],
        'admin_question_reply' => ['admin', 'nhanvien'],
        'admin_question_hide' => ['admin', 'nhanvien'],
        'admin_notifications_seen' => ['admin', 'nhanvien'],
        'staff_dashboard' => ['admin', 'nhanvien'],
        'staff_orders' => ['admin', 'nhanvien'],
        'staff_order_status' => ['admin', 'nhanvien'],
        'staff_products' => ['admin', 'nhanvien'],
        'staff_product_create' => ['admin', 'nhanvien'],
        'staff_product_edit' => ['admin', 'nhanvien'],
        'staff_product_visibility' => ['admin', 'nhanvien'],
        'staff_reviews' => ['admin', 'nhanvien'],
        'staff_review_reply' => ['admin', 'nhanvien'],
        'staff_chats' => ['admin', 'nhanvien'],
        'staff_chat_state' => ['admin', 'nhanvien'],
        'staff_chat_send' => ['admin', 'nhanvien'],
        'lichsuchat' => ['khach_hang'],
        'chat_send' => ['khach_hang'],
        'mark_chat_read' => ['khach_hang'],
        'guidanhgia' => ['khach_hang'],
        'guicauhoi' => ['khach_hang'],
        'huydonhang' => ['khach_hang'],
        'apdung_voucher' => ['khach_hang'],
        'bo_voucher' => ['khach_hang'],
    ];
}

function user_can_access_route(string $route, ?array $user = null): bool {
    $role = current_role();
    $map = route_access_map();

    if (!isset($map[$route])) {
        return true;
    }

    return in_array($role, $map[$route], true);
}

function redirect($url) {
    header('Location: ' . $url);
    exit;
}

function get_effective_product_price($productId, ?array $product = null, ?int $nowTimestamp = null): array {
    global $db, $pdo;
    if (!class_exists('FlashSaleCampaign')) {
        $candidates = [
            dirname(__DIR__, 2) . '/backend/app/models/FlashSaleCampaign.php',
            dirname(__DIR__, 2) . '/app/models/FlashSaleCampaign.php',
            '/var/www/html/app/models/FlashSaleCampaign.php',
            (defined('BACKEND_PATH') ? BACKEND_PATH . '/app/models/FlashSaleCampaign.php' : ''),
        ];
        foreach ($candidates as $file) {
            if ($file !== '' && is_file($file)) {
                require_once $file;
                break;
            }
        }
    }
    if (!class_exists('FlashSaleCampaign')) {
        return [
            'product_id' => $productId,
            'regular_price' => (int)($product['gia_ban'] ?? 0),
            'effective_price' => (int)($product['gia_ban'] ?? 0),
            'is_flash_sale' => false,
            'discount_percent' => 0,
        ];
    }
    $dbInstance = $db ?? ($GLOBALS['db'] ?? ($pdo ?? ($GLOBALS['pdo'] ?? null)));
    if ($dbInstance instanceof MongoDatabaseCompat) {
        $dbInstance = $dbInstance->raw();
    }
    static $campaignModel = null;
    if ($campaignModel === null || $nowTimestamp !== null) {
        $model = new FlashSaleCampaign($dbInstance);
        if ($nowTimestamp === null) {
            $campaignModel = $model;
        }
        return $model->resolveEffectivePrice($productId, $nowTimestamp, $product);
    }
    return $campaignModel->resolveEffectivePrice($productId, $nowTimestamp, $product);
}
