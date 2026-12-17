<?php

namespace App\Services\HelpBot;

class ArabicText
{
    protected const MAP = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي', 'ظ' => 'ض',
        'ک' => 'ك', 'ی' => 'ي', 'گ' => 'ك', 'پ' => 'ب', 'چ' => 'ج', 'ڤ' => 'ف',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    protected const PREFIXES = ['وبال', 'وكال', 'وال', 'بال', 'كال', 'فال', 'ولل', 'لل', 'ال'];

    protected const SUFFIXES = ['هما', 'كما', 'تين', 'تان', 'ات', 'ون', 'ين', 'ان', 'ها', 'هم', 'كم', 'هن', 'نا', 'يه', 'ه', 'ي'];

    public static function normalize(string $text): string
    {
        $text = mb_strtolower(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);
        $text = strtr($text, self::MAP);
        $text = preg_replace('/(.)\1{2,}/u', '$1', $text);

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }

    public static function words(string $text): array
    {
        $normalized = self::normalize($text);

        return $normalized === '' ? [] : explode(' ', $normalized);
    }

    public static function stem(string $word): string
    {
        if (!preg_match('/\p{Arabic}/u', $word)) {
            return strlen($word) > 4 ? preg_replace('/(es|s)$/', '', $word) : $word;
        }

        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($word, $prefix) && mb_strlen($word) - mb_strlen($prefix) >= 2) {
                $word = mb_substr($word, mb_strlen($prefix));
                break;
            }
        }

        foreach (self::SUFFIXES as $suffix) {
            if (str_ends_with($word, $suffix) && mb_strlen($word) - mb_strlen($suffix) >= 3) {
                $word = mb_substr($word, 0, mb_strlen($word) - mb_strlen($suffix));
                break;
            }
        }

        return $word;
    }

    public static function distance(string $a, string $b): int
    {
        $chars = [];
        $encode = function (string $value) use (&$chars) {
            $out = '';
            foreach (mb_str_split($value) as $char) {
                $chars[$char] ??= chr(33 + count($chars) % 200);
                $out .= $chars[$char];
            }

            return $out;
        };

        return levenshtein($encode($a), $encode($b));
    }

    public static function clean(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
