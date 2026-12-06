<?php
declare(strict_types=1);

require_once __DIR__ . '/SupportKnowledge.php';

/**
 * Nhận ý muốn mua trong câu hỏi @syna của phiên live. Thuần xử lý chuỗi, không chạm DB.
 */
final class LiveBuyIntent
{
    private const BUY = '/\b(mua|dat|chot|lay|cho minh|cho toi|cho tui|order)\b/';
    private const NEGATED = '/\b(khong|chua|ko)\s+(muon\s+)?(mua|dat|chot|lay)\b/';
    private const MAX_QTY = 10;

    /**
     * @param array<string|int, array> $products [productId => productDoc]
     * @return array{status:string, product_id?:string, quantity?:int, product_ids?:string[]} (status: one|many|multi|none)
     */
    public static function match(string $question, array $products): array
    {
        $folded = SupportKnowledge::fold($question);
        if ($folded === '' || !preg_match(self::BUY, $folded) || preg_match(self::NEGATED, $folded)) {
            return ['status' => 'none'];
        }
        $multi = self::multi($folded, $products);
        if ($multi !== null) return $multi;
        $compact = str_replace(' ', '', $folded);
        $words = array_flip(preg_split('/\s+/', $folded, -1, PREG_SPLIT_NO_EMPTY));

        $scores = [];
        foreach ($products as $productId => $product) {
            $score = self::score($product, $compact, $words);
            if ($score > 0) $scores[(string)$productId] = $score;
        }
        if (!$scores) return ['status' => 'none'];

        $best = max($scores);
        // PHP đổi khóa số thành int nên ép lại thành chuỗi.
        $top = array_map('strval', array_keys(array_filter($scores, static fn(int $s): bool => $s === $best)));
        if (count($top) > 1) return ['status' => 'many', 'product_ids' => $top];
        return ['status' => 'one', 'product_id' => $top[0], 'quantity' => self::quantity($folded)];
    }

    /**
     * Nhận diện sản phẩm được nhắc tới, không cần từ mua. Chặt hơn match: phải khớp thương hiệu
     * hoặc ít nhất 2 từ trong tên; riêng loại sản phẩm chưa đủ.
     * @return array{status:string, product_id?:string, product_ids?:string[]}
     */
    public static function identify(string $question, array $products): array
    {
        $folded = SupportKnowledge::fold($question);
        if ($folded === '') return ['status' => 'none'];
        $compact = str_replace(' ', '', $folded);
        $words = array_flip(preg_split('/\s+/', $folded, -1, PREG_SPLIT_NO_EMPTY));
        $scores = [];
        foreach ($products as $productId => $product) {
            $score = self::score($product, $compact, $words, true);
            if ($score > 0) $scores[(string)$productId] = $score;
        }
        if (!$scores) return ['status' => 'none'];
        $best = max($scores);
        $top = array_map('strval', array_keys(array_filter($scores, static fn(int $s): bool => $s === $best)));
        if (count($top) > 1) return ['status' => 'many', 'product_ids' => $top];
        return ['status' => 'one', 'product_id' => $top[0]];
    }

    private static function multi(string $folded, array $products): ?array
    {
        $segments = preg_split('/\b(?:voi|va|cung)\b|,|\+/', $folded, -1, PREG_SPLIT_NO_EMPTY);
        if (count($segments) < 2) return null;
        $ids = [];
        foreach ($segments as $segment) {
            $found = self::identify($segment, $products);
            if ($found['status'] === 'one' && !in_array($found['product_id'], $ids, true)) $ids[] = $found['product_id'];
        }
        return count($ids) >= 2 ? ['status' => 'multi', 'product_ids' => $ids] : null;
    }

    private static function score(array $product, string $compact, array $words, bool $strict = false): int
    {
        $brand = str_replace(' ', '', SupportKnowledge::fold((string)($product['thuong_hieu'] ?? '')));
        $type = str_replace(' ', '', SupportKnowledge::fold((string)($product['loai_san_pham'] ?? '')));
        $identity = 0;
        $brandHit = strlen($brand) >= 3 && str_contains($compact, $brand);
        if ($brandHit) $identity++;
        if (strlen($type) >= 3 && str_contains($compact, $type)) $identity++;

        $nameTokens = array_unique(preg_split('/\s+/', SupportKnowledge::fold((string)($product['ten_san_pham'] ?? '')), -1, PREG_SPLIT_NO_EMPTY));
        $tokenHits = 0;
        foreach ($nameTokens as $token) {
            if (strlen($token) >= 3 && isset($words[$token])) $tokenHits++;
        }
        // Một từ tên lẻ (ví dụ "kem") chưa đủ để xác định sản phẩm.
        if ($identity === 0 && $tokenHits < 2) return 0;
        if ($strict && !$brandHit && $tokenHits < 2) return 0;
        return $identity + $tokenHits;
    }

    private static function quantity(string $folded): int
    {
        // Chỉ nhận số gắn với ý mua; số trong tên hoặc mã sản phẩm (902, SPF 50, 30 Days) không phải số lượng.
        $patterns = [
            '/\b(?:mua|dat|chot|lay|order)\s+(\d{1,3})(?![\d.,%])(?!\s?(?:ml|g|mg|l)\b)/',
            '/(?<![\d.,])(\d{1,3})\s*(?:chai|hop|tuyp|cai|lo|hu|goi|cay|mieng|bo|san pham|sp)\b/',
            '/\b(?:so luong|sl|x)\s*:?\s*(\d{1,3})\b/',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $folded, $m)) return min(self::MAX_QTY, max(1, (int)$m[1]));
        }
        return 1;
    }
}
