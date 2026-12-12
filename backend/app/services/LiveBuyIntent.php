<?php
declare(strict_types=1);

require_once __DIR__ . '/SupportKnowledge.php';

/**
 * Nhận ý muốn mua trong câu hỏi @syna của phiên live. Thuần xử lý chuỗi, không chạm DB.
 */
final class LiveBuyIntent
{
    private const BUY_PLAIN = '/\b(mua|chot|order)\b/';
    // "cho mình" chỉ là ý mua khi phía sau không phải từ hỏi ("cho mình hỏi...").
    private const BUY_CHO = '/(?<!\btu van |\bgoi y |\bchi |\bhuong dan |\bgiai thich |\bso sanh |\breview |\bdanh gia |\bgiup )\bcho (?:minh|toi|tui|em)\b(?!\s+(?:xin hoi|hoi|biet|tu van|xem|thac mac|y kien|review|danh gia|nhan xet|xin (?:gia|thong tin|tu van|y kien|review|link|ten|cach|hdsd|huong dan))\b)/';
    private const LAY_USAGE = '/^(?:(?:bao nhieu|may) (?:giot|lan|ml)|luong)\b/';
    private const DAT_NEXT_NOT_BUY = '/^(?:qua|lam|khong|ko|k|vay|the|hon|nhat|chuan|tieu chuan|hieu qua)\b/';
    private const DAT_PREV_NOT_BUY = ['co', 'hoi', 'kha', 'rat', 'qua'];
    private const LAY_NEXT_NOT_BUY = '/^(?:lan|nhiem|benh|khong|ko|qua)\b/';
    private const NEGATED = '/\b(khong|chua|ko)\s+(muon\s+)?(mua|dat|chot|lay)\b/';
    private const MAX_QTY = 10;

    /**
     * @param array<string|int, array> $products [productId => productDoc]
     * @return array{status:string, product_id?:string, quantity?:int, product_ids?:string[]} (status: one|many|multi|none)
     */
    public static function match(string $question, array $products): array
    {
        $folded = SupportKnowledge::fold($question);
        if ($folded === '' || !self::hasBuyWord($question, $folded) || preg_match(self::NEGATED, $folded)) {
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
     * Có từ mua hay không. Văn bản đã fold làm "đặt/đắt/đạt" đều thành "dat" và "lấy/lây" thành "lay",
     * nên dùng câu gốc (chữ thường, giữ dấu) để phân biệt; chữ gõ không dấu xét thêm ngữ cảnh.
     */
    private static function hasBuyWord(string $question, string $folded): bool
    {
        if (preg_match(self::BUY_PLAIN, $folded) || preg_match(self::BUY_CHO, $folded)) return true;

        $raw = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
        $fold = array_map([SupportKnowledge::class, 'fold'], $raw);
        foreach ($fold as $i => $token) {
            if ($token !== 'dat' && $token !== 'lay') continue;
            $word = $raw[$i];
            // Có dấu: chỉ "đặt" và "lấy" là từ mua; "đắt", "đạt", "dắt", "lây"... thì không.
            $next = implode(' ', array_slice($fold, $i + 1, 3));
            if ($token === 'lay' && preg_match(self::LAY_USAGE, $next)) continue;
            if ($word === 'đặt' || $word === 'lấy') return true;
            if ($word !== $token && $word !== 'đat') continue;
            // Gõ không dấu: loại các cách nói thường không phải mua.
            if ($token === 'dat') {
                if (preg_match(self::DAT_NEXT_NOT_BUY, $next) || in_array($fold[$i - 1] ?? '', self::DAT_PREV_NOT_BUY, true)) continue;
            } elseif (preg_match(self::LAY_NEXT_NOT_BUY, $next)) {
                continue;
            }
            return true;
        }
        return false;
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
