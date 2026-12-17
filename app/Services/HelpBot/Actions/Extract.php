<?php

namespace App\Services\HelpBot\Actions;

use App\Services\HelpBot\ArabicText;

class Extract
{
    protected const MIN_PHONE_DIGITS = 7;

    protected const MAX_PHONE_DIGITS = 15;

    protected const MIN_NAME_LENGTH = 2;

    protected const MAX_NAME_WORDS = 6;

    protected const NAME_STOPS = 'جوال|جواله|جوالها|رقم|رقمه|رقمها|موبايل|تلفون|هاتف|هويه|هوية|مدينه|مدينة|بريد|ايميل|نوع|نشاط|عند|مع|في|و';

    public static function latinDigits(string $text): string
    {
        return strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
    }

    public static function phone(string $text): ?string
    {
        $text = self::latinDigits($text);

        if (preg_match('/(?:جوال|جواله|جوالها|موبايل|تلفون|هاتف|رقمه|رقمها|phone)\D{0,12}(\+?\d[\d\s]{6,22}\d)/u', $text, $match)) {
            return self::digits($match[1]);
        }

        return preg_match('/(?<!\d)(0\d{9})(?!\d)/', $text, $match) ? $match[1] : null;
    }

    public static function digits(string $text): ?string
    {
        $digits = preg_replace('/\D/', '', self::latinDigits($text));
        $length = strlen($digits);

        return $length >= self::MIN_PHONE_DIGITS && $length <= self::MAX_PHONE_DIGITS ? $digits : null;
    }

    public static function name(string $text): ?string
    {
        $pattern = '/(?:اسمه|اسمها|باسم|الاسم|اسم العميل|اسم العميله)\s*[:：]?\s*((?:(?!و?(?:' . self::NAME_STOPS . ')(?:\s|$))[\p{Arabic}\p{L}]+\s*){1,' . self::MAX_NAME_WORDS . '})/u';

        if (preg_match($pattern, $text, $match)) {
            $name = trim(preg_replace('/\s+/u', ' ', $match[1]));

            return mb_strlen($name) >= self::MIN_NAME_LENGTH ? $name : null;
        }

        return null;
    }

    public static function isCancel(string $text): bool
    {
        $words = ArabicText::words($text);

        return (bool) array_intersect($words, ['الغاء', 'الغي', 'الغ', 'كنسل', 'cancel', 'توقف', 'وقف', 'خروج']) || in_array(ArabicText::normalize($text), ['لا', 'لا شكرا', 'خلاص', 'بلاش'], true);
    }

    public static function isYes(string $text): bool
    {
        return in_array(ArabicText::normalize($text), ['نعم', 'ايوه', 'ايوا', 'اي', 'اكيد', 'تمام', 'موافق', 'اكد', 'تاكيد', 'احفظ', 'حفظ', 'yes', 'ok', 'اوكي', 'صح'], true);
    }
}
