<?php
// Kiểm tra câu trả lời của AI trước khi Syna đăng công khai trong chat live.
// Chỉ nhận khi: độ dài hợp lệ, không URL/email/SĐT, không nhắc hãng ngoài phiên,
// không lời khẳng định y tế, mọi số tiền khớp giá thật, mọi id sản phẩm thuộc danh sách đã gửi.
require_once __DIR__ . '/SupportKnowledge.php';

final class LiveSynaGuard
{
    public const MAX_LENGTH = 600;
    // Cụm y tế có dấu: dùng khi câu trả lời có dấu tiếng Việt ("chữa khỏi" khác "chưa khỏi").
    private const MEDICAL = ['chữa khỏi', 'chẩn đoán', 'kê đơn', 'đơn thuốc', 'điều trị bệnh', 'thay thế thuốc', 'đặc trị', 'khỏi hẳn'];
    // Chỉ dùng khi câu trả lời hoàn toàn không dấu.
    private const MEDICAL_FOLDED = ['chan doan', 'chua khoi', 'khoi han', 'ke don', 'don thuoc', 'dieu tri benh', 'thay the thuoc', 'dac tri'];
    // Tên hãng trùng từ thông dụng: chỉ tính khi xuất hiện đúng chữ hoa/thường của tên hãng.
    private const AMBIGUOUS_BRANDS = ['oxy', 'acnes', 'simple', 'some', 'pure', 'the', 'fresh', 'love', 'nature', 'natural', 'organic', 'active', 'clean', 'derma'];
    private const MONEY = '/(?<!\d)(\d{1,3}(?:[.,]\d{3}|\x20\d{3}(?!\d))+|\d+)\s?(vnd|dong|d|k|nghin|ngan)(?![a-z0-9])/u';
    private const MONEY_MILLION = '/(?<!\d)(\d+(?:[.,]\d{1,2})?)\s?(?:trieu|tr)(?![a-z0-9])/u';

    /**
     * @param list<string> $productIds id sản phẩm AI nói đã dùng
     * @param array<int,array> $products danh sách đã gửi cho AI (id, price, live_price)
     * @param list<string> $foreignBrands tên hãng không thuộc phiên live (giữ nguyên chữ hoa/thường nếu có)
     */
    public static function accept(string $answer, array $productIds, array $products, array $foreignBrands): bool
    {
        $answer = trim($answer);
        if ($answer === '' || mb_strlen($answer, 'UTF-8') > self::MAX_LENGTH) {
            return false;
        }

        $known = [];
        $prices = [];
        foreach ($products as $p) {
            if (!is_array($p)) {
                continue;
            }
            $known[(string)($p['id'] ?? '')] = true;
            foreach (['price', 'live_price'] as $k) {
                if (isset($p[$k]) && is_numeric($p[$k]) && (int)$p[$k] > 0) {
                    $prices[(int)$p[$k]] = true;
                }
            }
        }
        foreach ($productIds as $id) {
            if (!isset($known[(string)$id])) {
                return false;
            }
        }

        if (preg_match('#https?://|www\.|@#iu', $answer)) {
            return false;
        }
        if (preg_match('/\d{9,}/', $answer)) {
            return false;
        }
        if (preg_match('/(?<!\d)(?:\+?84|0)[\s.\-]?\d{2,3}[\s.\-]?\d{3}[\s.\-]?\d{3,4}(?!\d)/u', $answer)) {
            return false;
        }

        $folded = SupportKnowledge::fold(str_replace('₫', 'đ', $answer));
        if (preg_match('/(?<![a-z0-9])[a-z0-9\-]+\.(?:vn|com|net|org|io|me|shop)(?![a-z0-9])/', $folded)) {
            return false;
        }
        if (preg_match('/[^\x00-\x7F]/', $answer)) {
            $lower = mb_strtolower(class_exists('Normalizer') ? (string)\Normalizer::normalize($answer, \Normalizer::FORM_C) : $answer, 'UTF-8');
            $phrases = self::MEDICAL;
            $haystack = $lower;
        } else {
            $phrases = self::MEDICAL_FOLDED;
            $haystack = $folded;
        }
        foreach ($phrases as $phrase) {
            if (str_contains($haystack, $phrase)) {
                return false;
            }
        }
        foreach ($foreignBrands as $brand) {
            $brand = trim((string)$brand);
            $b = SupportKnowledge::fold($brand);
            if (mb_strlen($b, 'UTF-8') < 3) {
                continue;
            }
            if (self::isAmbiguousBrand($brand)) {
                $own = preg_match('/\p{Lu}/u', $brand) ? $brand : mb_convert_case($brand, MB_CASE_TITLE, 'UTF-8');
                if (preg_match('/(?<![\p{L}\p{N}])(?<!P\. )(?<!p\. )(?<!chống )(?<!Chống )(?<!chong )' . preg_quote($own, '/') . '(?![\p{L}\p{N}])/u', $answer)) {
                    return false;
                }
                continue;
            }
            if (preg_match('/(?<![a-z0-9])' . preg_quote($b, '/') . '(?![a-z0-9])/', $folded)) {
                return false;
            }
        }
        foreach (self::amounts($answer) as $amount) {
            if (!isset($prices[$amount])) {
                return false;
            }
        }
        return true;
    }

    /** Hãng trùng từ thông dụng ("Oxy", "Simple") hoặc viết tắt in hoa tối đa 4 chữ ("OXY"). */
    public static function isAmbiguousBrand(string $brand): bool
    {
        $brand = trim($brand);
        if (preg_match('/^\p{Lu}{2,4}$/u', $brand)) {
            return true;
        }
        return in_array(SupportKnowledge::fold($brand), self::AMBIGUOUS_BRANDS, true);
    }

    /** @return list<int> các số tiền (VND) xuất hiện trong câu trả lời */
    public static function amounts(string $answer): array
    {
        $folded = SupportKnowledge::fold(str_replace('₫', 'đ', $answer));
        $out = [];
        if (preg_match_all(self::MONEY, $folded, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $n = (int)preg_replace('/\D/', '', $hit[1]);
                if (in_array($hit[2], ['k', 'nghin', 'ngan'], true)) {
                    $n *= 1000;
                }
                if ($n >= 1000) {
                    $out[] = [strpos($folded, $hit[0]), $n];
                }
            }
        }
        if (preg_match_all(self::MONEY_MILLION, $folded, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $n = (int)round((float)str_replace(',', '.', $hit[1]) * 1000000);
                if ($n >= 1000) {
                    $out[] = [strpos($folded, $hit[0]), $n];
                }
            }
        }
        usort($out, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        return array_map(static fn(array $x): int => $x[1], $out);
    }
}
