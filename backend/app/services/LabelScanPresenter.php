<?php
// Chụp bảng thành phần: gắn thông tin sản phẩm shop (tên, giá, ảnh, link) vào kết quả Flask đã validate.
// Thuần: không session, không DB; việc tra sản phẩm do caller truyền vào (callable $lookup).
// Chuỗi để nguyên (widget tự escape), chỉ kẹp độ dài.

final class LabelScanPresenter
{
    /**
     * @param array    $result  kết quả SearchRecommendClient::validateLabelResponse()
     * @param callable $lookup  fn(array $ids): array<string,array> — hàng sản phẩm theo id (ma_san_pham, ten_san_pham, gia_ban, hinh_anh...)
     */
    public static function present(array $result, callable $lookup): array
    {
        unset($result['usage']); // token/chi phí chỉ dành cho đo lường phía server, không ra trình duyệt
        $ids = [];
        $matched = $result['product']['matched_product_id'] ?? null;
        if (is_string($matched) && $matched !== '') {
            $ids[] = $matched;
        }
        // Mọi variant (món khớp và ứng viên) đi chung một lần lookup.
        foreach ((array)($result['product']['variants'] ?? []) as $vr) {
            if (is_array($vr) && is_string($vr['product_id'] ?? null)) {
                $ids[] = $vr['product_id'];
            }
        }
        foreach ((array)($result['product']['candidates'] ?? []) as $cd) {
            foreach (is_array($cd) ? (array)($cd['variants'] ?? []) : [] as $vr) {
                if (is_array($vr) && is_string($vr['product_id'] ?? null)) {
                    $ids[] = $vr['product_id'];
                }
            }
        }
        foreach ((array)($result['conflicts'] ?? []) as $c) {
            if (is_array($c) && is_string($c['cart_product_id'] ?? null)) {
                $ids[] = $c['cart_product_id'];
            }
        }
        foreach ((array)($result['alternatives'] ?? []) as $a) {
            if (is_array($a) && is_string($a['product_id'] ?? null)) {
                $ids[] = $a['product_id'];
            }
            foreach (is_array($a['overlaps'] ?? null) ? $a['overlaps'] : [] as $o) {
                if (is_array($o) && is_string($o['cart_product_id'] ?? null) && $o['cart_product_id'] !== '') {
                    $ids[] = $o['cart_product_id'];
                }
            }
        }
        $ids = array_values(array_unique($ids));
        $rows = [];
        if ($ids) {
            $found = $lookup($ids);
            foreach (is_array($found) ? $found : [] as $key => $row) {
                if (is_array($row)) {
                    $rows[(string)($row['ma_san_pham'] ?? $key)] = $row;
                }
            }
        }

        $hasVariants = !empty($result['product']['variants']) || !empty($result['product']['candidates']);
        if ($hasVariants) {
            $result['product'] = self::presentMatch($result['product'], $rows);
        } elseif (is_string($matched) && $matched !== '') {
            if (isset($rows[$matched])) {
                $result['product']['url'] = self::detailUrl($matched);
            } else {
                $result['product']['matched_product_id'] = null;
                $result['product']['match_score'] = null;
                if (isset($result['product']['match_status'])) {
                    $result['product']['match_status'] = 'none';
                }
            }
        }

        $conflicts = [];
        foreach ((array)($result['conflicts'] ?? []) as $c) {
            $id = is_array($c) ? (string)($c['cart_product_id'] ?? '') : '';
            if ($id === '' || !isset($rows[$id])) {
                continue;
            }
            $c['cart_product'] = self::card($id, $rows[$id]);
            $conflicts[] = $c;
        }
        $result['conflicts'] = $conflicts;

        $alts = [];
        foreach ((array)($result['alternatives'] ?? []) as $a) {
            $id = is_array($a) ? (string)($a['product_id'] ?? '') : '';
            if ($id === '' || !isset($rows[$id])) {
                continue;
            }
            $overlaps = [];
            foreach (is_array($a['overlaps'] ?? null) ? $a['overlaps'] : [] as $o) {
                if (!is_array($o)) {
                    continue;
                }
                $cartId = (string)($o['cart_product_id'] ?? '');
                $name = (string)($o['cart_product_name'] ?? '');
                if ($name === '' && $cartId !== '' && isset($rows[$cartId])) {
                    $name = mb_substr((string)($rows[$cartId]['ten_san_pham'] ?? ''), 0, 200, 'UTF-8');
                }
                $o['cart_product_name'] = $name;
                $o['level'] = in_array($o['level'] ?? null, ['warn', 'info'], true) ? $o['level'] : 'warn';
                $overlaps[] = $o;
            }
            $alts[] = self::card($id, $rows[$id]) + [
                'reason_code' => (string)($a['reason_code'] ?? ''),
                'reason_params' => array_values((array)($a['reason_params'] ?? [])),
                'overlaps' => array_slice($overlaps, 0, 4),
            ];
        }
        $result['alternatives'] = array_slice($alts, 0, 3);

        if (isset($result['ingredients']['raw_text']) && is_string($result['ingredients']['raw_text'])) {
            $result['ingredients']['raw_text'] = mb_substr($result['ingredients']['raw_text'], 0, 6000, 'UTF-8');
        }
        if (isset($result['summary_vi']) && is_string($result['summary_vi'])) {
            $result['summary_vi'] = mb_substr($result['summary_vi'], 0, 600, 'UTF-8');
        }
        return $result;
    }

    /**
     * Lịch sử hội thoại: mỗi tin có label_scan (Flask lưu thô) được validate rồi present lại,
     * nên giá/hiển thị luôn mới. Validate lỗi -> bỏ label_scan, không ném lỗi.
     *
     * @param array    $messages danh sách tin từ conversation.messages
     * @param callable $validate fn(array): ?array — thường SearchRecommendClient::validateLabelResponse
     * @param callable $lookup   như present()
     */
    public static function presentHistory(array $messages, callable $validate, callable $lookup): array
    {
        foreach ($messages as $i => $m) {
            if (!is_array($m) || !array_key_exists('label_scan', $m)) {
                continue;
            }
            $out = null;
            try {
                $valid = is_array($m['label_scan']) ? $validate($m['label_scan']) : null;
                $out = is_array($valid) ? self::present($valid, $lookup) : null;
            } catch (Throwable $e) {
                $out = null;
            }
            if ($out === null) {
                unset($messages[$i]['label_scan']);
            } else {
                $messages[$i]['label_scan'] = $out;
            }
        }
        return $messages;
    }

    /**
     * Lọc variant hiển thị được, làm giàu (name, price, image_url, url), chọn lại nếu variant đang chọn bị ẩn.
     * @return array{0:array,1:?string} [variants, selected_id]
     */
    private static function visibleVariants(array $variants, $selected, array $rows): array
    {
        $out = [];
        foreach ($variants as $vr) {
            $id = is_array($vr) ? (string)($vr['product_id'] ?? '') : '';
            if ($id === '' || !isset($rows[$id])) {
                continue;
            }
            $card = self::card($id, $rows[$id]);
            $out[] = $vr + ['name' => $card['name'], 'price' => $card['price'], 'image_url' => $card['image_url'], 'url' => $card['url']];
        }
        $sel = null;
        foreach ($out as $vr) {
            if ($vr['product_id'] === $selected) {
                $sel = ($vr['in_stock'] ?? true) === false ? null : $vr['product_id'];
                if ($sel === null) {
                    $fallback = $vr['product_id']; // đang chọn nhưng hết hàng: chỉ giữ nếu không còn variant nào còn hàng
                }
                break;
            }
        }
        if ($sel === null) {
            // Variant đã ranked sẵn: ưu tiên còn hàng, rồi theo thứ tự gốc.
            foreach ($out as $vr) {
                if (($vr['in_stock'] ?? false) === true) {
                    $sel = $vr['product_id'];
                    break;
                }
            }
            if ($sel === null && isset($fallback)) {
                $sel = $fallback;
            }
            if ($sel === null && $out) {
                $sel = $out[0]['product_id'];
            }
        }
        return [$out, $sel];
    }

    /** Áp kết quả khớp shop (matched / ambiguous / none) lên khối product theo các sản phẩm còn hiển thị. */
    private static function presentMatch(array $product, array $rows): array
    {
        $status = (string)($product['match_status'] ?? 'matched');
        $candidates = [];
        if ($status === 'ambiguous') {
            foreach ((array)($product['candidates'] ?? []) as $cd) {
                if (!is_array($cd)) {
                    continue;
                }
                [$vars, $sel] = self::visibleVariants((array)($cd['variants'] ?? []), $cd['selected_variant_id'] ?? null, $rows);
                if ($vars) {
                    $candidates[] = ['variants' => $vars, 'selected_variant_id' => $sel] + $cd;
                }
            }
            if (count($candidates) >= 2) {
                $product['candidates'] = $candidates;
                $product['variants'] = [];
                $product['selected_variant_id'] = null;
                $product['matched_product_id'] = null;
                return $product;
            }
            // Còn đúng một dòng: coi như đã khớp dòng đó.
            if (count($candidates) === 1) {
                $product['name'] = $candidates[0]['name'] ?? ($product['name'] ?? '');
                $product['variants'] = $candidates[0]['variants'];
                $product['selected_variant_id'] = $candidates[0]['selected_variant_id'];
                $product['match_score'] = null;
                $status = 'matched';
            } else {
                $product['variants'] = [];
            }
            $product['candidates'] = [];
        } else {
            [$product['variants'], $product['selected_variant_id']] = self::visibleVariants((array)($product['variants'] ?? []), $product['selected_variant_id'] ?? null, $rows);
            $product['candidates'] = [];
            if ($status !== 'matched') {
                $product['variants'] = [];
                $product['selected_variant_id'] = null;
            }
        }
        $sel = $product['selected_variant_id'] ?? null;
        if ($status === 'matched' && is_string($sel) && $sel !== '') {
            $chosen = null;
            foreach ($product['variants'] as $vr) {
                if ($vr['product_id'] === $sel) {
                    $chosen = $vr;
                }
            }
            $product['match_status'] = 'matched';
            $product['matched_product_id'] = $sel;
            $product['name'] = $chosen['name'] ?? ($product['name'] ?? '');
            $product['url'] = $chosen['url'] ?? self::detailUrl($sel);
            return $product;
        }
        $product['match_status'] = 'none';
        $product['matched_product_id'] = null;
        $product['match_score'] = null;
        $product['selected_variant_id'] = null;
        $product['variants'] = [];
        unset($product['url']);
        return $product;
    }

    /** @return array{id:string,name:string,price:int|float,image_url:string,url:string} */
    private static function card(string $id, array $row): array
    {
        $price = $row['gia_ban'] ?? $row['gia'] ?? 0;
        return [
            'id' => $id,
            'name' => mb_substr((string)($row['ten_san_pham'] ?? ''), 0, 200, 'UTF-8'),
            'price' => is_numeric($price) ? $price + 0 : 0,
            'image_url' => self::imageUrl((string)($row['link_hinh_anh'] ?? $row['hinh_anh'] ?? '')),
            'url' => self::detailUrl($id),
        ];
    }

    private static function detailUrl(string $id): string
    {
        $base = defined('BASE_URL') ? (string)BASE_URL : '.';
        return $base . '/index.php?r=chitiet&id=' . rawurlencode($id);
    }

    private static function imageUrl(string $raw): string
    {
        if (function_exists('resolve_image_url')) {
            return mb_substr((string)resolve_image_url($raw), 0, 500, 'UTF-8');
        }
        $parts = preg_split('/\s*\|\s*/', trim($raw)) ?: [];
        return mb_substr(trim((string)($parts[0] ?? '')), 0, 500, 'UTF-8');
    }
}
