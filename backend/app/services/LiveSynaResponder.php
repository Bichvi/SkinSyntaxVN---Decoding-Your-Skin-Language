<?php
// Định tuyến một câu @syna: luật dữ kiện -> sản phẩm ngoài phiên -> AI (có cache) -> dự phòng.
// Chưa nối vào controller; LiveController gọi respond() ở bước sau.

require_once __DIR__ . '/SupportKnowledge.php';
require_once __DIR__ . '/LiveSyna.php';
require_once __DIR__ . '/LiveBuyIntent.php';
require_once __DIR__ . '/LiveSynaAiClient.php';
require_once __DIR__ . '/LiveSynaGuard.php';

final class LiveSynaResponder
{
    private const ADVICE = ['phu hop', 'hop da', 'hop voi', 'co hop', 'co tot', 'tot khong', 'tri mun', 'cong dung', 'tac dung',
        'so sanh', 'khac gi', 'khac nhau', 'nen dung', 'nen chon', 'nen mua', 'tu van', 'dung chung', 'ket hop', 'da dau',
        'da kho', 'da mun', 'da nhay cam', 'da hon hop', 'bau', 'kich ung', 'review', 'co nen',
        // câu hỏi cách dùng tự do về một sản phẩm trong phiên (không phải dữ kiện trong danh mục)
        'duoc khong', 'dung duoc', 'buoi sang', 'buoi toi', 'co mui', 'bao lau', 'hieu qua', 'cho nam', 'cho nu', 'tre em',
        'thay doi'];
    // Từ đệm trong câu hỏi tự nhiên, không giúp tìm sản phẩm.
    private const FILLER = ['ban', 'shop', 'oi', 'minh', 'ben', 'muon', 'hoi', 'nha', 'ad', 'ak', 'a', 'ah', 'ha', 'nhe', 'voi', 'cho', 'em',
        'chi', 'anh', 'ko', 'k', 'khong', 'co', 'la', 'gi', 'nao', 'dang', 'con', 'hang', 'hien', 'tai', 'live', 'phien', 'hom', 'nay',
        'vay', 'thi', 'ma', 'nua', 'roi', 'xin', 'day', 'kia', 'nhi', 'can', 'tim', 'xem', 'cua', 'va', 'hay', 'duoc', 'khum'];
    private const COMMON = ['kem', 'chong', 'nang', 'serum', 'sua', 'rua', 'mat', 'duong', 'toner', 'nuoc', 'tay', 'trang', 'tinh',
        'chat', 'mask', 'lotion', 'gel', 'cream', 'cho', 'phien', 'live', 'mon', 'nao', 'san', 'pham',
        // loại da, vấn đề da, hoạt chất phổ biến: mô tả nhu cầu, không phải tên sản phẩm
        'da', 'dau', 'kho', 'mun', 'nhay', 'cam', 'hon', 'hop', 'thuong', 'lao', 'hoa', 'tham', 'nam', 'sam', 'lo', 'chan', 'long',
        'mo', 'seo', 'kiem', 'vitamin', 'acid', 'bha', 'aha', 'pha', 'niacinamide', 'retinol', 'ceramide', 'peptide', 'collagen',
        'hyaluronic', 'glycerin', 'panthenol', 'spf', 'duong', 'am', 'cap', 'lam', 'sach', 'diu', 'nhe', 'ngua', 'ngay', 'dem',
        'body', 'mat', 'moi', 'toc', 'tay', 'te', 'bao', 'chet', 'khong', 'cung', 'voi', 'va', 'cua', 'cac', 'nhung', 'loai',
        'b5', 'b3', 'c', 'e'];
    private const STOP = '/\b(?:so sanh|thanh phan|ton kho|con hang|co hang|het hang|bao nhieu|xuat xu|san pham|syna oi|syna|giup minh|the nao|cach dung|cong dung|gia(?: cua)?|sale|khong|ko|co|a|ha|nhe|voi|hay|va|la|gi)\b/';
    // Dữ kiện/danh mục mà luật trả lời được: câu hỏi tự do không chứa các từ này mới đi AI (chuỗi đã fold).
    private const FACT = '/ (?:(?<!tham )(?<!chuyen )(?<!hang )(?<!da )gia|sale|ton kho|con hang(?! gia )|co hang(?! gia )|het hang|thanh phan|xuat xu|dang ghim|cach dung|huong dan|danh sach|(?:bao nhieu|may|nhieu|het) tien|het chua|con nhieu khong) | (?:bao nhieu|con (?:khong|ko|k)(?: (?:a|nhe|vay|ha))?) $/';
    // Câu so sánh/gợi ý: AI cần thấy đủ danh sách sản phẩm của phiên.
    private const COMPARE = '/ (?:so sanh|khac gi|khac nhau|hay la|nen chon|chon mon|goi y|mon nao|loai nao|ket hop|dung chung) /';
    private const PINNED_REF = '/ (?:sp nay|sp ghim|san pham nay|san pham ghim|mon nay) /';
    private const BUY_QUANTITY = '/ mua \d+ /';
    private const CACHE_TTL = 600;

    public function __construct(
        private SanPham $catalog,
        private ?LiveSynaAiClient $ai,
        private $cache = null,
        private bool $handoffEnabled = true,
        // true: AI đang bật nhưng không dùng được (Redis hỏng); câu tư vấn chờ nhân viên thay vì trả bằng luật
        private bool $aiOutage = false
    ) {}

    /** @var list<string>|null danh sách tên hãng của catalog (null: chưa tải) */
    private ?array $brandList = null;

    public static function isAdvice(string $folded): bool
    {
        $folded = ' ' . trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $folded)) . ' ';
        // Mua hàng, thanh toán, giao hàng: luôn để luật xử lý (hướng dẫn Mua nhanh, không đăng địa chỉ/SĐT công khai).
        if (self::isBuyIntent($folded)) return false;
        foreach (self::ADVICE as $phrase) {
            if (str_contains($folded, ' ' . $phrase . ' ')) return true;
        }
        return false;
    }

    /** $norm: chuỗi đã fold, chỉ chữ/số, có khoảng trắng hai đầu. */
    private static function isBuyIntent(string $norm): bool
    {
        return (bool)preg_match(LiveSyna::CHECKOUT_PATTERN, $norm) || (bool)preg_match(self::BUY_QUANTITY, $norm);
    }

    /**
     * Id sản phẩm mà câu hỏi tự do đang nói tới (sản phẩm được nêu tên, hoặc sản phẩm ghim khi câu nói "sp này/sp ghim..."),
     * hoặc null khi câu không có dạng hỏi, hỏi dữ kiện, có ý định mua, hoặc không xác định được một sản phẩm.
     * @param array $named kết quả LiveBuyIntent::identify
     */
    public static function isFreeFormAbout(string $question, array $named, string $pinnedId): ?string
    {
        $norm = ' ' . trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', SupportKnowledge::fold($question))) . ' ';
        if (self::isBuyIntent($norm) || preg_match(self::FACT, $norm)) return null;
        $isQuestion = str_contains($question, '?') || str_contains($question, '？')
            || preg_match('/ (?:khong|ko|k|chua|sao|the nao|gi|nao)(?: (?:a|ah|ak|nhe|nha|nhi|vay|v|z|ha|ban|shop|ad|sp|em|chi|anh|oi))* $/', $norm);
        if (!$isQuestion) return null;
        if (($named['status'] ?? 'none') === 'one' && (string)($named['product_id'] ?? '') !== '') return (string)$named['product_id'];
        if ($pinnedId !== '' && preg_match(self::PINNED_REF, $norm)) return $pinnedId;
        return null;
    }

    /** @return array{answer:string, handoff:?array, source:string} */
    public function respond(string $room, string $question, array $sessionProducts, array $livePrices, string $pinnedId, callable $ruleAnswer): array
    {
        $folded = SupportKnowledge::fold($question);
        $named = LiveBuyIntent::identify($question, $sessionProducts);
        $focus = self::isFreeFormAbout($question, $named, $pinnedId);
        $advice = self::isAdvice($folded) || $focus !== null;
        $r = null;
        if (!$advice) {
            $r = (string)$ruleAnswer();
            if ($r !== LiveSyna::REDIRECT) return ['answer' => $r, 'handoff' => null, 'source' => 'rule'];
        }

        $norm = ' ' . trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $folded)) . ' ';
        $foreignHits = $this->handoffEnabled ? $this->foreignBrandHits($norm, $sessionProducts) : [];
        $namesOwn = $foreignHits !== [] && $this->namesSessionProduct($norm, $sessionProducts);
        if ($this->handoffEnabled && (($named['status'] ?? 'none') === 'none' || ($foreignHits !== [] && !$namesOwn))) {
            $foreign = $this->offSession($norm, $sessionProducts, $foreignHits);
            if ($foreign) return ['answer' => $this->handoffCopy($foreign), 'handoff' => ['products' => $this->handoffCards($foreign)], 'source' => 'handoff'];
        }

        if ($this->ai !== null) {
            // Hỏi riêng về một sản phẩm: AI chỉ thấy sản phẩm đó. So sánh/gợi ý hoặc nêu nhiều món: gửi đủ danh sách.
            $focusId = null;
            if (!preg_match(self::COMPARE, $norm)) {
                if (($named['status'] ?? 'none') === 'one') $focusId = (string)($named['product_id'] ?? '');
                elseif ($focus !== null) $focusId = $focus;
            }
            $payload = $this->aiProducts($sessionProducts, $livePrices, $pinnedId, $focusId !== '' ? $focusId : null);
            $key = $this->cacheKey($room, $folded, $payload);
            $hit = $this->cacheGet($key);
            if ($hit !== null) return ['answer' => $hit, 'handoff' => null, 'source' => 'cache'];
            $res = $this->ai->answer(mb_substr($question, 0, 500, 'UTF-8'), $payload);
            if (is_array($res) && isset($res['answer']) && is_string($res['answer'])
                && LiveSynaGuard::accept($res['answer'], array_map('strval', (array)($res['product_ids'] ?? [])), $payload, $this->foreignBrands($sessionProducts))) {
                $this->cacheSet($key, $res['answer']);
                return ['answer' => $res['answer'], 'handoff' => null, 'source' => 'ai'];
            }
        }

        // Câu tư vấn mà AI bật nhưng không dùng được (lỗi, quá hạn, guard từ chối, Redis hỏng): không trả bằng thẻ luật, để nhân viên trả lời.
        if ($advice && ($this->ai !== null || $this->aiOutage)) {
            return ['answer' => '', 'handoff' => null, 'source' => 'staff'];
        }

        $fallback = $r ?? (string)$ruleAnswer();
        if ($fallback === LiveSyna::REDIRECT) {
            return $this->ai !== null
                ? ['answer' => LiveSyna::GENERIC, 'handoff' => ['products' => []], 'source' => 'generic']
                : ['answer' => LiveSyna::REDIRECT, 'handoff' => null, 'source' => 'rule'];
        }
        return ['answer' => $fallback, 'handoff' => null, 'source' => $advice ? 'fallback' : 'rule'];
    }

    /** @return list<array> payload gửi AI (tối đa 15 sản phẩm, sản phẩm ghim luôn có mặt và đứng đầu; có $focusId thì chỉ sản phẩm đó) */
    public function aiProducts(array $sessionProducts, array $livePrices, string $pinnedId, ?string $focusId = null): array
    {
        $ordered = [];
        if ($focusId !== null && $focusId !== '' && isset($sessionProducts[$focusId])) {
            $sessionProducts = [$focusId => $sessionProducts[$focusId]];
        }
        if ($pinnedId !== '' && isset($sessionProducts[$pinnedId])) $ordered[$pinnedId] = $sessionProducts[$pinnedId];
        foreach ($sessionProducts as $id => $p) {
            if (!isset($ordered[(string)$id])) $ordered[(string)$id] = $p;
        }
        $out = [];
        foreach ($ordered as $id => $p) {
            if (count($out) >= 15) break;
            if (!is_array($p)) continue;
            $id = (string)$id;
            $live = isset($livePrices[$id]) && (float)$livePrices[$id] > 0 ? (int)round((float)$livePrices[$id]) : null;
            $out[] = [
                'id' => $id,
                'name' => (string)($p['ten_san_pham'] ?? ''),
                'brand' => (string)($p['thuong_hieu'] ?? ''),
                'type' => (string)($p['loai_san_pham'] ?? ''),
                'skin_type' => $this->skinType($p),
                'price' => (int)round((float)($p['gia_ban'] ?? 0)),
                'live_price' => $live,
                'stock' => $this->catalog->getProductStock($p),
                'pinned' => $pinnedId !== '' && $id === $pinnedId,
                'ingredients' => $this->clip($p['thanh_phan_day_du'] ?? $p['thanh_phan_full'] ?? $p['thanh_phan_chinh'] ?? '', 400),
                'description' => $this->clip($p['mo_ta'] ?? '', 500),
                'usage' => $this->clip($p['hdsd'] ?? '', 300),
                'origin' => $this->clip($p['xuat_xu'] ?? '', 100),
            ];
        }
        return $out;
    }

    /** Loại da phù hợp của sản phẩm (loai_da); giá trị giữ chỗ như "Unknown" coi là chưa có dữ liệu. */
    private function skinType(array $p): string
    {
        $text = $this->clip($p['loai_da'] ?? '', 120);
        $folded = mb_strtolower(trim($text), 'UTF-8');
        return in_array($folded, ['unknown', 'n/a', 'none', 'null', 'không rõ', 'khong ro'], true) ? '' : $text;
    }

    private function clip(mixed $value, int $max): string
    {
        if (is_iterable($value) && !is_string($value)) {
            $parts = [];
            foreach ($value as $item) {
                $t = SupportKnowledge::itemText(is_object($item) ? (array)$item : $item);
                if ($t !== '') $parts[] = $t;
            }
            $text = implode(', ', $parts);
        } else {
            $text = SupportKnowledge::itemText($value);
            if ($text === '' && is_scalar($value)) $text = (string)$value;
        }
        return mb_substr(trim(strip_tags($text)), 0, $max, 'UTF-8');
    }

    /** @return list<string> tên hãng trong catalog (bỏ tên giữ chỗ); lỗi thì ghi log một lần và trả [] */
    private function brandList(): array
    {
        if ($this->brandList !== null) return $this->brandList;
        try {
            $names = [];
            foreach ($this->catalog->brandNames() as $name) {
                $name = trim((string)$name);
                if ($name !== '' && !SanPham::isPlaceholderBrandName($name)) $names[] = $name;
            }
            $this->brandList = $names;
        } catch (\Throwable $e) {
            error_log('[LIVE_SYNA] brand list unavailable: ' . get_class($e));
            $this->brandList = [];
        }
        return $this->brandList;
    }

    /** @return array<string,true> tên hãng đã fold của các sản phẩm trong phiên */
    private function sessionBrands(array $sessionProducts): array
    {
        $own = [];
        foreach ($sessionProducts as $p) {
            $b = SupportKnowledge::fold((string)($p['thuong_hieu'] ?? ''));
            if ($b !== '') $own[$b] = true;
        }
        return $own;
    }

    /** @return list<string> tên hãng (giữ chữ hoa/thường gốc), không thuộc phiên, dùng cho guard */
    private function foreignBrands(array $sessionProducts): array
    {
        $own = $this->sessionBrands($sessionProducts);
        $out = [];
        foreach ($this->brandList() as $name) {
            $f = SupportKnowledge::fold($name);
            if ($f !== '' && !isset($own[$f]) && !isset($out[$f])) $out[$f] = $name;
        }
        return array_values($out);
    }

    /** @return list<string> hãng ngoài phiên (đã fold) được gọi tên trong câu hỏi; bỏ hãng trùng từ thông dụng */
    private function foreignBrandHits(string $norm, array $sessionProducts): array
    {
        $own = $this->sessionBrands($sessionProducts);
        $hits = [];
        foreach ($this->brandList() as $name) {
            if (LiveSynaGuard::isAmbiguousBrand($name)) continue;
            $f = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', SupportKnowledge::fold($name)));
            if (mb_strlen($f, 'UTF-8') < 3 || isset($own[$f])) continue;
            if (str_contains($norm, ' ' . $f . ' ')) $hits[$f] = true;
        }
        $hits = array_keys($hits);
        usort($hits, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        $kept = [];
        foreach ($hits as $h) {
            foreach ($kept as $k) {
                if (str_contains(' ' . $k . ' ', ' ' . $h . ' ')) continue 2;
            }
            $kept[] = $h;
        }
        return array_slice($kept, 0, 2);
    }

    /** @return list<string> token tên sản phẩm không phải từ mô tả chung */
    private function genericTokens(): array
    {
        $generic = self::COMMON;
        foreach (self::ADVICE as $phrase) {
            foreach (explode(' ', $phrase) as $w) $generic[] = $w;
        }
        return $generic;
    }

    /** Câu hỏi gọi đúng hãng của một sản phẩm trong phiên, hoặc >= 2 từ đặc trưng của tên sản phẩm đó. */
    private function namesSessionProduct(string $norm, array $sessionProducts): bool
    {
        $words = array_flip(preg_split('/\s+/', trim($norm), -1, PREG_SPLIT_NO_EMPTY));
        $generic = $this->genericTokens();
        foreach ($sessionProducts as $p) {
            if (!is_array($p)) continue;
            $brand = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', SupportKnowledge::fold((string)($p['thuong_hieu'] ?? ''))));
            if (mb_strlen($brand, 'UTF-8') >= 3 && str_contains($norm, ' ' . $brand . ' ')) return true;
            $hits = 0;
            $seen = [];
            foreach (preg_split('/\s+/', SupportKnowledge::fold((string)($p['ten_san_pham'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $tok) {
                if (isset($seen[$tok]) || mb_strlen($tok, 'UTF-8') < 3 || in_array($tok, $generic, true)) continue;
                $seen[$tok] = true;
                if (isset($words[$tok])) $hits++;
            }
            if ($hits >= 2) return true;
        }
        return false;
    }

    /**
     * @param list<string> $brandHits hãng ngoài phiên (đã fold) được gọi tên
     * @return list<array> sản phẩm ngoài phiên (tối đa 3) khớp câu hỏi
     */
    private function offSession(string $norm, array $sessionProducts, array $brandHits = []): array
    {
        $text = $norm;
        foreach ($brandHits as $b) {
            $text = str_replace(' ' . $b . ' ', ' ', $text);
        }
        $text = (string)preg_replace(self::STOP, ' ', $text);
        foreach (self::ADVICE as $phrase) {
            $text = (string)preg_replace('/\b' . preg_quote($phrase, '/') . '\b/', ' ', $text);
        }
        $generic = $this->genericTokens();
        $tokens = [];
        foreach (preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $tok) {
            if (in_array($tok, self::FILLER, true)) continue;
            if ($brandHits && (mb_strlen($tok, 'UTF-8') < 2 || in_array($tok, $generic, true))) continue;
            if (!in_array($tok, $tokens, true)) $tokens[] = $tok;
        }
        $rest = implode(' ', $tokens);
        $queries = [];
        if ($brandHits) {
            foreach ($brandHits as $b) $queries[] = trim($b . ' ' . $rest);
        } else {
            $queries[] = $rest;
        }
        $ids = [];
        foreach ($queries as $q) {
            if (mb_strlen($q, 'UTF-8') < 3) continue;
            $found = $this->searchSafe($q);
            if (!$found && $brandHits && $rest !== '') {
                $brand = substr($q, 0, strlen($q) - strlen($rest) - 1);
                $found = $this->searchSafe($brand);
            }
            foreach ($found as $item) {
                $id = (string)($item['ma_san_pham'] ?? $item['id'] ?? '');
                if ($id !== '' && !isset($sessionProducts[$id])) $ids[$id] = true;
            }
        }
        if (!$ids) return [];
        $docs = $this->catalog->findManyByIds(array_keys($ids));
        $words = array_flip(preg_split('/\s+/', trim($norm), -1, PREG_SPLIT_NO_EMPTY));
        $picked = [];
        foreach (array_keys($ids) as $id) {
            $doc = $docs[$id] ?? null;
            if (!is_array($doc)) continue;
            $brand = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', SupportKnowledge::fold((string)($doc['thuong_hieu'] ?? ''))));
            $match = mb_strlen($brand, 'UTF-8') >= 3 && str_contains($norm, ' ' . $brand . ' ');
            if (!$match) {
                $hits = 0;
                $seen = [];
                foreach (preg_split('/\s+/', SupportKnowledge::fold((string)($doc['ten_san_pham'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $tok) {
                    if (isset($seen[$tok]) || mb_strlen($tok, 'UTF-8') < 3 || in_array($tok, $generic, true)) continue;
                    $seen[$tok] = true;
                    if (isset($words[$tok])) $hits++;
                }
                $match = $hits >= 2;
            }
            if ($match) {
                $doc['ma_san_pham'] = $doc['ma_san_pham'] ?? $id;
                $picked[] = $doc;
                if (count($picked) >= 3) break;
            }
        }
        return $picked;
    }

    private function searchSafe(string $q): array
    {
        try {
            return (array)$this->catalog->searchSuggestions($q, 5, true, false);
        } catch (\Throwable) {
            return [];
        }
    }

    private function handoffCopy(array $docs): string
    {
        $names = array_map(static fn(array $d): string => (string)($d['ten_san_pham'] ?? ''), $docs);
        if (count($names) === 1) {
            return 'Tiếc quá, hôm nay phiên live chưa có ' . $names[0] . '. Nhưng bạn có thể hỏi thêm về sản phẩm này ở chatbot Syna góc phải màn hình nhé!';
        }
        return 'Tiếc quá, hôm nay phiên live chưa có ' . implode(', ', $names) . '. Bạn có thể hỏi thêm ở chatbot Syna góc phải màn hình nhé!';
    }

    private function handoffCards(array $docs): array
    {
        $cards = [];
        foreach ($docs as $d) {
            $id = (string)($d['ma_san_pham'] ?? $d['id'] ?? '');
            $img = (string)($d['link_hinh_anh'] ?? '');
            if (function_exists('resolve_image_url')) $img = (string)resolve_image_url($img);
            $cards[] = [
                'id' => $id,
                'name' => (string)($d['ten_san_pham'] ?? ''),
                'brand' => (string)($d['thuong_hieu'] ?? ''),
                'image_url' => $img,
                'detail_url' => (defined('BASE_URL') ? BASE_URL : '') . '/index.php?r=chitiet&id=' . rawurlencode($id),
                'price' => (int)round((float)($d['gia_ban'] ?? 0)),
            ];
        }
        return $cards;
    }

    private function cacheKey(string $room, string $foldedQuestion, array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return 'live:syna:{' . hash('sha256', $room) . '}:ans:' . hash('sha256', $foldedQuestion . '|' . hash('sha256', (string)$json));
    }

    private function cacheGet(string $key): ?string
    {
        if ($this->cache === null) return null;
        try {
            $v = $this->cache->command(['GET', $key]);
        } catch (\Throwable) {
            return null;
        }
        return is_string($v) && $v !== '' ? $v : null;
    }

    private function cacheSet(string $key, string $answer): void
    {
        if ($this->cache === null) return;
        try {
            $this->cache->command(['SET', $key, $answer, 'EX', self::CACHE_TTL]);
        } catch (\Throwable) {
        }
    }
}
