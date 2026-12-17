<?php

namespace App\Services\HelpBot;

class Similarity
{
    public static function grams(string $text): array
    {
        $words = array_filter(ArabicText::words($text), fn($w) => !Lexicon::isStopword($w));
        $grams = [];

        foreach ($words as $word) {
            $chars = mb_str_split(' ' . ArabicText::stem($word) . ' ');
            for ($i = 0, $n = count($chars) - 1; $i < $n; $i++) {
                $gram = $chars[$i] . $chars[$i + 1];
                $grams[$gram] = ($grams[$gram] ?? 0) + 1;
            }
        }

        return $grams;
    }

    public static function dice(array $a, array $b): float
    {
        $total = array_sum($a) + array_sum($b);
        if ($total === 0) {
            return 0.0;
        }

        $shared = 0;
        foreach ($a as $gram => $count) {
            $shared += min($count, $b[$gram] ?? 0);
        }

        return 2 * $shared / $total;
    }
}
