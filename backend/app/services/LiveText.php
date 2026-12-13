<?php
declare(strict_types=1);

/**
 * Text helpers owned by the livestream module, so it does not depend on
 * SupportKnowledge (chat/support). Algorithms are copied unchanged from it.
 */
final class LiveText
{
    /** Text of an item: a plain string or {"text": string, ...}. */
    public static function itemText(mixed $item): string
    {
        if (is_string($item)) return $item;
        if (is_array($item) && is_string($item['text'] ?? null)) return $item['text'];
        return '';
    }

    /** Lowercase, strip Vietnamese diacritics and symbols, collapse whitespace. */
    public static function fold(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $groups = ['a'=>'àáạảãâầấậẩẫăằắặẳẵ', 'e'=>'èéẹẻẽêềếệểễ', 'i'=>'ìíịỉĩ', 'o'=>'òóọỏõôồốộổỗơờớợởỡ', 'u'=>'ùúụủũưừứựửữ', 'y'=>'ỳýỵỷỹ', 'd'=>'đ'];
        foreach ($groups as $ascii => $letters) {
            $text = str_replace(preg_split('//u', $letters, -1, PREG_SPLIT_NO_EMPTY), $ascii, $text);
        }
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^a-z0-9%.,\s]/u', ' ', $text)));
    }
}
