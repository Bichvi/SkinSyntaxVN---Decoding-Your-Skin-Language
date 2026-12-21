<?php
declare(strict_types=1);

/** Public product facts from the SAME visibility/model boundary as the storefront. Read-only. */
final class ChatCatalogContext
{
    public static function category(string $message): ?string
    {
        $text = SupportKnowledge::fold($message);
        $types = [
            'Serum / Tinh Chất' => '/\b(serum|tinh chat)\b/u',
            'Toner / Nước Cân Bằng Da' => '/\b(toner|nuoc can bang)\b/u',
            'Sữa Rửa Mặt' => '/\b(sua rua mat|cleanser|face wash)\b/u',
            'Tẩy Trang Mặt' => '/\b(tay trang|makeup remover|micellar)\b/u',
            'Chống Nắng Da Mặt' => '/\b(chong nang|sunscreen|sunblock)\b/u',
            'Kem / Gel / Dầu Dưỡng' => '/\b(kem duong|gel duong|moisturizer|moisturiser)\b/u',
            'Mặt Nạ Giấy' => '/\b(mat na giay)\b/u',
            'Hỗ Trợ Trị Mụn' => '/\b(ho tro tri mun)\b/u',
        ];
        foreach ($types as $type => $pattern) if (preg_match($pattern, $text)) return $type;
        return null;
    }

    public static function isRecommendation(string $message): bool
    {
        $text = SupportKnowledge::fold($message);
        return preg_match('/\b(goi y|rcm|recommend|tim giup|tim cho|de xuat|chon giup|gioi thieu|tu van.*san pham)\b/', $text) === 1
            || (self::category($message) !== null && preg_match('/\b(tu van|cho toi|cho tui|can mua)\b/', $text) === 1);
    }

    /**
     * A short skin-type answer ("da mình da khô nhé", optionally after a correction like "à nhầm,") or a
     * budget refinement ("thế cái nào dưới 300k?") to an earlier recommendation request.
     * $previous is the previous user message, or all of them oldest to newest.
     */
    public static function isRecommendationFollowUp(string $message, string|array|null $previous): bool
    {
        return self::followUpAnchor($message, $previous) !== null;
    }

    /** The earlier recommendation request a follow-up message refines, or null when there is none. */
    public static function followUpAnchor(string $message, string|array|null $previous): ?string
    {
        $list = is_array($previous) ? $previous : [$previous];
        $list = array_values(array_filter($list, static fn($item) => is_string($item) && trim($item) !== ''));
        if (!$list || !self::followUpShape($message)) return null;
        for ($i = count($list) - 1; $i >= 0; $i--) {
            $candidate = $list[$i];
            if (self::isRecommendation($candidate)) return self::productId($candidate, null) === null ? $candidate : null;
            if (!self::followUpShape($candidate)) return null;
        }
        return null;
    }

    private static function followUpShape(string $message): bool
    {
        if (self::isRecommendation($message) || self::productId($message, null) !== null) return false;
        $text = SupportKnowledge::fold($message);
        $words = count(preg_split('/\s+/u', trim($message), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if ($text === '' || $words > 15) return false;
        $type = '(?:dau|kho|hon hop|nhay cam|thuong|mun)';
        $particle = '(?:nha|nhe|nhen|a|ah|ne|day|ha|di|ak)';
        $answer = preg_replace('/^(?:(?:a|ah|oh|uh) )?(?:nham|khong phai|khong|xin loi|sorry|oops)\b[ ,.]*/', '', $text) ?? $text;
        if (preg_match('/^da (?:cua )?(?:(?:minh|toi|tui|em|e|t|mk|mik|mjk) )?(?:(?:la|thuoc|hoi|bi|kieu) )?(?:da )?'.$type.'\b/', $answer) === 1
            || preg_match('/^(?:(?:minh|toi|tui|em|e|t|mk|mik|mjk) )?(?:da )?'.$type.'(?: '.$particle.')?$/', $answer) === 1
            || preg_match('/^(?:(?:my skin is|i have|i am|im) )?(?:oily|dry|combination|sensitive|normal)(?: skin)?\b/', $answer) === 1) return true;
        return $words <= 12 && self::category($message) === null
            && preg_match('/\b(?:duoi|tam|toi da|khong qua|ngan sach|under|below)\s*\d+(?:[.,]\d+)?\s*(?:k|nghin|ngan|tr|trieu)\b/', $text) === 1
            && preg_match('/\b(?:ship|phi|van chuyen|don hang|giao)\b/', $text) !== 1;
    }

    /**
     * Product cards a guest's widget says it just showed, resolved against the storefront so name and
     * price never come from the browser. Order is kept (idx 1..n); unknown or hidden ids are dropped.
     *
     * @return list<array{idx:int,id:string,name:string,price:int}>
     */
    public static function shownProducts($db, array $ids): array
    {
        if ($db === null) return [];
        $clean = [];
        foreach ($ids as $id) {
            if ((is_string($id) || is_int($id)) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', (string)$id) === 1) $clean[(string)$id] = true;
        }
        $clean = array_map('strval', array_slice(array_keys($clean), 0, 6));
        if (!$clean) return [];
        try {
            require_once __DIR__.'/../models/SanPham.php';
            $rows = (new SanPham($db))->findVisibleByIds($clean);
        } catch (Throwable $e) {
            error_log('[SYNA] shown products unavailable: '.get_class($e));
            return [];
        }
        $shown = [];
        foreach ($rows as $row) {
            $fact = self::facts((string)$row['ma_san_pham'], $row, []);
            $shown[] = ['idx'=>count($shown) + 1, 'id'=>$fact['id'], 'name'=>$fact['name'], 'price'=>$fact['price']];
        }
        return $shown;
    }

    public static function requestedBrands(string $message, array $options): array
    {
        $text = SupportKnowledge::fold($message);
        $matched = [];
        foreach ($options as $option) {
            $name = trim((string)($option['ten_thuong_hieu'] ?? ''));
            $folded = SupportKnowledge::fold($name);
            if ($folded !== '' && preg_match('/\b'.preg_quote($folded, '/').'\b/u', $text)) $matched[$folded] = $name;
        }
        return array_values($matched);
    }

    public static function productId(string $message, ?string $currentId): ?string
    {
        $found = preg_match_all('/(?:\b(?:mã|ma|sku|id)\s*[:#]?\s*|#)(\d{1,12})\b/iu', $message, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $skippedOrderCode = false;
        for ($i = 0; $i < (int)$found; $i++) {
            $before = substr($message, 0, (int)$matches[$i][0][1]);
            // "đơn hàng mã 12345" / "đơn #555" is an order code, never a product code.
            if (preg_match('/(?<![\p{L}\p{N}])(?:đơn|don|order|vận đơn|van don)(?:\s+(?:hàng|hang))?\s*$/iu', $before) === 1) {
                $skippedOrderCode = true;
                continue;
            }
            return $matches[$i][1][0];
        }
        return $skippedOrderCode ? null : $currentId;
    }

    public static function facts(string $id, array $row, array $full): array
    {
        $inci = trim((string)($full['thanh_phan_full'] ?? ''));
        if (preg_match('/^(?:đang cập nhật|chưa có|không rõ|n\/a)$/iu', $inci)) $inci = '';
        $price = (int)($row['gia_ban'] ?? 0);
        if (function_exists('get_effective_product_price')) {
            $quote = get_effective_product_price($id, $row);
            $price = (int)($quote['effective_price'] ?? $price);
        }
        $image = $row['link_hinh_anh'] ?? $row['hinh_anh'] ?? '';
        if (is_array($image)) $image = reset($image) ?: '';
        $image = function_exists('resolve_image_url') ? resolve_image_url((string)$image)
            : trim((string)((preg_split('/\s*\|\s*/', trim((string)$image)) ?: [])[0] ?? ''));
        return [
            'id'=>$id, 'name'=>(string)($row['ten_san_pham'] ?? ''), 'price'=>$price,
            'brand'=>(string)($row['thuong_hieu'] ?? ''),
            'category'=>(string)($row['danh_muc_day_du'] ?? $row['loai_san_pham'] ?? ''),
            'skin_type'=>(string)($row['loai_da'] ?? ''),
            'ingredients_text'=>mb_substr($inci, 0, 14000, 'UTF-8'), 'ingredients_verified'=>$inci !== '',
            'usage'=>mb_substr((string)($full['hdsd'] ?? ''), 0, 3000, 'UTF-8'),
            'confirmed_summary'=>mb_substr((string)($full['thanh_phan'] ?? ''), 0, 3000, 'UTF-8'),
            'in_stock'=>(int)($row['so_luong_ton_kho'] ?? 0)>0 && ($row['trang_thai_kho'] ?? '') !== 'het_hang',
            'image_url'=>(string)$image, 'detail_url'=>'index.php?r=chitiet&id='.rawurlencode($id),
        ];
    }

    public static function load($db, string $message, ?string $currentId, array $cart, string|array|null $previousMessage = null): array
    {
        if ($db === null) return [];
        $category = self::category($message);
        $recommend = self::isRecommendation($message) && self::productId($message, null) === null;
        $id = self::productId($message, $currentId);
        $brands = [];
        $cartRequest = preg_match('/\b(phan tich|kiem tra|xung dot|co gi|xem)\b.*\bgio(?: hang)?\b|\bgio hang.*\b(phan tich|xung dot)\b/', SupportKnowledge::fold($message));
        $brandText = $message;
        $anchor = !$recommend && !$cartRequest ? self::followUpAnchor($message, $previousMessage) : null;
        if ($anchor !== null) {
            // The guest answered the skin-type question or refined the budget: keep the earlier request's category/brands.
            $recommend = true;
            $id = null;
            $category = $category ?? self::category($anchor);
            $brandText = $anchor.' '.$message;
        }
        if (!$recommend && !$id && !$cartRequest) return [];
        try {
            require_once __DIR__.'/../models/SanPham.php';
            $model = new SanPham($db);
            $kind = $cartRequest ? 'cart' : ($recommend ? 'recommend' : 'product');
            $ids = $id ? [$id] : [];
            $complete = true;
            if ($cartRequest) $ids = array_map(static fn($item)=>(string)$item['id'], $cart);
            elseif ($recommend) {
                $ids = [];
                $brandOptions = $model->getBrands();
                $brands = self::requestedBrands($brandText, $brandOptions);
                // Select small candidate IDs once; do not recount/paginate the entire catalog on
                // every chat turn. Visibility is still enforced below by the storefront model.
                $filter = [];
                if ($category) {
                    $leaf = new MongoDB\BSON\Regex('(?:^|->\\s*)'.preg_quote($category, '/').'\\s*$', 'i');
                    $filter = ['$or'=>[['loai_san_pham'=>$leaf], ['danh_muc_day_du'=>$leaf]]];
                }
                if ($brands) {
                    $brandIds = [];
                    foreach ($brandOptions as $option) {
                        if (!in_array((string)($option['ten_thuong_hieu'] ?? ''), $brands, true)) continue;
                        $bid = $option['ma_thuong_hieu'] ?? null;
                        if ($bid !== null) {
                            $brandIds[] = $bid;
                            $brandIds[] = (string)$bid;
                        }
                    }
                    $brandName = new MongoDB\BSON\Regex('^(?:'.implode('|', array_map(static fn($b)=>preg_quote($b, '/'), $brands)).')$', 'i');
                    $brandFilter = ['$or'=>[['thuong_hieu'=>$brandName], ['ma_thuong_hieu'=>['$in'=>$brandIds]]]];
                    $filter = $filter ? ['$and'=>[$filter, $brandFilter]] : $brandFilter;
                }
                foreach ($db->san_pham->find($filter, ['projection'=>['_id'=>0, 'ma_san_pham'=>1],
                    'sort'=>['so_luong_danh_gia'=>-1, 'ma_san_pham'=>-1], 'limit'=>2049]) as $item) {
                    if (count($ids) === 2048) { $complete = false; break; }
                    $ids[] = (string)$item['ma_san_pham'];
                }
            }
            $ids = array_values(array_unique($ids));
            // Do not trust the AI snapshot or client names/availability. Recheck public visibility in PHP.
            $visible = $ids ? $model->findVisibleByIds($ids) : [];
            $full = [];
            if ($visible) {
                $numeric = array_map(static fn($item)=>(int)$item['ma_san_pham'], $visible);
                foreach ($db->san_pham->find(['ma_san_pham'=>['$in'=>$numeric]], ['projection'=>[
                    '_id'=>0, 'ma_san_pham'=>1, 'thanh_phan_full'=>1, 'thanh_phan'=>1, 'hdsd'=>1,
                ]]) as $row) $full[(string)$row['ma_san_pham']] = (array)$row;
            }
            $products = [];
            foreach ($visible as $row) {
                $pid = (string)$row['ma_san_pham'];
                $products[] = self::facts($pid, $row, $full[$pid] ?? []);
            }
            return ['source'=>'storefront', 'kind'=>$kind, 'category'=>$category, 'requested_id'=>$id,
                'complete'=>$complete, 'requested_brands'=>$brands, 'products'=>$products];
        } catch (Throwable $e) {
            error_log('[SYNA] public catalog context unavailable: '.get_class($e));
            return ['source'=>'storefront', 'kind'=>$cartRequest?'cart':($recommend?'recommend':'product'),
                'category'=>$category, 'requested_id'=>$id, 'requested_brands'=>$brands, 'unavailable'=>true, 'products'=>[]];
        }
    }
}
