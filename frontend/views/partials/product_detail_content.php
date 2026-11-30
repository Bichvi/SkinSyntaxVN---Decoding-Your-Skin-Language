<?php

/**
 * Build display-only PDP copy from the original catalog fields.
 * Keep section and variant boundaries so facts about one variant do not
 * become claims about the SKU or another variant.
 */
function product_detail_content(array $product): array
{
    $copy = [
        'description' => [], 'ingredients' => [], 'full_ingredients' => [], 'usage' => [],
    ];
    $seen = [];
    $labels = [
        'details' => 'Thông tin sản phẩm', 'benefits' => 'Công dụng và đặc điểm',
        'storage' => 'Bảo quản', 'notes' => 'Lưu ý',
    ];
    $markers = [
        'details' => 'thông\s+tin\s+sản\s+phẩm|mô\s+tả\s+sản\s+phẩm',
        'benefits' => '(?:ưu\s+thế\s+nổi\s+bật|công\s+dụng)(?:\s+của\s+[^:\n]{1,240})?',
        'storage' => 'hướng\s+dẫn\s+bảo\s+quản(?:\s+[^:\n]{1,180})?|bảo\s+quản',
        'notes' => 'lưu\s+ý',
        'full_ingredients' => 'thành\s+phần\s+đầy\s+đủ',
        'ingredients' => 'thành\s+phần(?:\s+chính)?',
        'usage' => 'hướng\s+dẫn\s+sử\s+dụng|cách\s+dùng',
    ];
    $usageHeading = '(?:hướng\s+dẫn\s+sử\s+dụng|cách\s+dùng)';

    foreach ([
        ['details', $product['mo_ta'] ?? ''],
        ['ingredients', $product['thanh_phan_chinh'] ?? $product['thanh_phan'] ?? ''],
        ['full_ingredients', $product['thanh_phan_day_du'] ?? $product['thanh_phan_full'] ?? ''],
        ['usage', $product['hdsd'] ?? ''],
    ] as [$default, $source]) {
        if (!is_string($source) || trim($source) === '') {
            continue;
        }

        $text = html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('~<(script|style|template|iframe)\b[^>]*>.*?(?:</\1\s*>|$)|<!--.*?(?:-->|$)~isu', '', $text);
        $text = preg_replace('~<(?:br\b[^>]*|/(?:p|div|li|h[1-6]|section|tr))\s*/?>~iu', "\n", $text);
        $text = preg_replace('~<li\b[^>]*>~iu', '• ', $text);
        $text = strip_tags($text);
        $text = str_replace(["\r\n", "\r", "\u{00A0}", "\u{200B}", "\u{FEFF}"], ["\n", "\n", ' ', '', ''], $text);
        // Crawl wraps such as make\n-up, 3\n-4, or mát\n-xa.
        $text = preg_replace('/(?<=[\p{L}\d])\n[ \t]*-(?=[\p{L}\d])/u', '-', $text);
        $text = preg_replace('/\h*Làm sao để phân biệt hàng có trộn hay không\?/iu', "\n", $text);
        $text = preg_replace('/(?<!\p{L})' . $usageHeading . '(?=\h*\d+\.\s)/iu', "\n" . 'Hướng dẫn sử dụng' . "\n", $text);
        $text = preg_replace('/\h+(?=\d+\.\h+(?:nước|gel|sữa|serum|kem|dầu|toner|mặt nạ|tinh chất|son|bút|xịt)\b)/iu', "\n", $text);
        $text = preg_replace('/\h+\*?(?=(?:thông\s+tin\s+sản\s+phẩm\h*(?:\n|:)|(?:hướng\s+dẫn\s+bảo\s+quản(?:\s+[^:\n]{1,180})?|ưu\s+thế\s+nổi\s+bật(?:\s+của\s+[^:\n]{1,240})?|bảo\s+quản|lưu\s+ý|' . $usageHeading . ')\h*:))/iu', "\n", $text);

        $section = $default;
        $variant = '';
        $usageTitle = '';
        $skipUsageVariant = false;
        $group = null;
        foreach (explode("\n", $text) as $line) {
            $line = trim(preg_replace('/\h+/u', ' ', $line));
            if ($line === '') {
                if ($group !== null) {
                    $copy[$bucket][$group]['lines'][] = '';
                }
                continue;
            }
            if (preg_match('/^[•*–-]?\h*(?:xem thêm|thu gọn)\.?$|^[•*–-]?\h*(?:hàng trộn sẽ không thể xuất|tại Hasaki,|do 100% hàng hóa bán ra đều được xuất)/iu', $line)) {
                continue;
            }
            $heading = false;
            foreach ($markers as $name => $pattern) {
                if (preg_match('/^\*?\h*(?:' . $pattern . ')(?:\h*:\h*(?<body>.*)|\h*)$/iu', $line, $match)) {
                    $section = $name;
                    if (in_array($name, ['storage', 'notes', 'usage'], true)) {
                        $variant = '';
                    }
                    if ($name === 'usage') {
                        $usageTitle = '';
                        $skipUsageVariant = false;
                    }
                    $group = null;
                    $line = $match['body'] ?? '';
                    $heading = true;
                    break;
                }
            }
            if ($heading && $line === '') {
                continue;
            }
            if (preg_match('/^(\d+)\.\h+(?:nước|gel|sữa|serum|kem|dầu|toner|mặt nạ|tinh chất|son|bút|xịt)\b/iu', $line, $number)) {
                $variant = $number[1];
                $group = null;
                if ($section === 'usage') {
                    $usageTitle = trim(substr($line, strlen($variant) + 1));
                    // Catalog SKU 6375 sells the 95 ml cleanser. The source's
                    // 400 ml block contains directions for applying sunscreen.
                    $skipUsageVariant = (string)($product['ma_san_pham'] ?? '') === '6375'
                        && preg_match('/nước\s+tẩy\s+trang.*\b400\s*ml\b/iu', $line) === 1;
                    continue;
                } elseif ($default === 'details') {
                    $section = 'details';
                }
            }
            if ($skipUsageVariant) {
                continue;
            }
            if (preg_match('/\bHasaki\b/iu', $line)) {
                // Drop the retailer's standalone promotion or availability
                // sentence. Keep the introduction to a source variant list.
                $line = preg_replace('/(?:^|(?<=[.!?])\h+)[^.!?\n]*?\b(?:chính hãng\h+)?hiện\h+đã\h+có\h+mặt\h+tại\h+Hasaki\h*[.!?]?(?=\h*$)/iu', '', $line);
                $line = preg_replace('/(?:chính hãng\h+)?(?:hiện\h+)?(?:đã\h+)?có\h+(?:mặt\h+)?tại\h+Hasaki\h+(?=(?:gồm|với)\b)/iu', '', $line);
                $line = trim(preg_replace('/(?:^|(?<=[.!?])\h+)[^.!?\n]*\bHasaki\b[^.!?\n]*[.!?]?/iu', '', $line));
            }
            if ($line === '' || preg_match('/^(?:hiện\s+)?(?:đang\s+)?bán\s+song\s+song\b/iu', $line)) {
                continue;
            }

            $bucket = isset($copy[$section]) ? $section : 'description';
            $key = mb_strtolower(trim(preg_replace('/^(?:[•*–-]|\d+[.)]\s+)\h*/u', '', $line), " .:\t"), 'UTF-8');
            if ($key === '' || isset($seen[$section][$variant][$key])) {
                continue;
            }
            $seen[$section][$variant][$key] = true;
            if ($group === null) {
                $label = $section === 'usage' ? $usageTitle : ($labels[$section] ?? '');
                if ($variant !== '' && $section === 'details') {
                    $label = 'Phân loại ' . $variant;
                }
                $copy[$bucket][] = ['label' => $label, 'lines' => []];
                $group = array_key_last($copy[$bucket]);
            }
            $copy[$bucket][$group]['lines'][] = $line;
        }
    }
    return $copy;
}
