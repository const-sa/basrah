<?php

namespace App\Services\HelpBot\Data;

use App\Services\HelpBot\ArabicText;
use Carbon\Carbon;

class Period
{
    protected const MONTHS = [
        1 => ['يناير', 'جانفي', 'كانون الثاني', 'january', 'jan'],
        2 => ['فبراير', 'فيفري', 'شباط', 'february', 'feb'],
        3 => ['مارس', 'اذار', 'march', 'mar'],
        4 => ['ابريل', 'افريل', 'نيسان', 'april', 'apr'],
        5 => ['مايو', 'ماي', 'ايار', 'may'],
        6 => ['يونيو', 'جوان', 'حزيران', 'june', 'jun'],
        7 => ['يوليو', 'جويليه', 'تموز', 'july', 'jul'],
        8 => ['اغسطس', 'اوت', 'اب', 'august', 'aug'],
        9 => ['سبتمبر', 'ايلول', 'september', 'sep'],
        10 => ['اكتوبر', 'تشرين الاول', 'october', 'oct'],
        11 => ['نوفمبر', 'تشرين الثاني', 'november', 'nov'],
        12 => ['ديسمبر', 'كانون الاول', 'december', 'dec'],
    ];

    public const PRESETS = ['today', 'yesterday', 'week', 'last_week', 'month', 'last_month', 'year', 'all'];

    public function __construct(
        public ?Carbon $from,
        public ?Carbon $to,
        public string $label,
        public bool $explicit = false,
        public string $rest = '',
        public ?string $preset = null,
    ) {
    }

    public static function today(): Carbon
    {
        return Carbon::today();
    }

    public static function preset(string $key): self
    {
        $today = static::today();

        return match ($key) {
            'yesterday' => new self($today->copy()->subDay(), $today->copy()->subDay()->endOfDay(), 'أمس', true, '', $key),
            'week' => new self($today->copy()->startOfWeek(Carbon::SATURDAY), $today->copy()->endOfDay(), 'هذا الأسبوع', true, '', $key),
            'last_week' => new self($today->copy()->startOfWeek(Carbon::SATURDAY)->subWeek(), $today->copy()->startOfWeek(Carbon::SATURDAY)->subDay()->endOfDay(), 'الأسبوع الماضي', true, '', $key),
            'month' => new self($today->copy()->startOfMonth(), $today->copy()->endOfDay(), 'هذا الشهر', true, '', $key),
            'last_month' => new self($today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth(), 'الشهر الماضي', true, '', $key),
            'year' => new self($today->copy()->startOfYear(), $today->copy()->endOfDay(), 'هذه السنة', true, '', $key),
            'all' => new self(null, null, 'كل الفترات', true, '', $key),
            default => new self($today->copy(), $today->copy()->endOfDay(), 'اليوم', true, '', 'today'),
        };
    }

    public static function parse(string $question): self
    {
        $text = ' ' . ArabicText::normalize($question) . ' ';
        $today = static::today();
        $p = '(?<=\s)[وبلف]?(?:ل)?';

        $rules = [
            ["/{$p}(?:من|منذ)\s+(\d{1,4})\s+(\d{1,2})\s+(\d{1,4})\s+(?:الي|حتي|لغايه|ل)\s+(\d{1,4})\s+(\d{1,2})\s+(\d{1,4})(?=\s)/u", fn($m) => static::range(static::date($m[1], $m[2], $m[3]), static::date($m[4], $m[5], $m[6]))],
            ["/{$p}(?:يوم|تاريخ)?\s*(\d{1,4})\s+(\d{1,2})\s+(\d{1,4})(?=\s)/u", fn($m) => ($d = static::date($m[1], $m[2], $m[3])) ? new self($d->copy(), $d->copy()->endOfDay(), static::format($d), true) : null],
            ["/{$p}(?:اخر|الاخير[هة]?)\s+(\d{1,3})\s+(?:يوم|ايام)(?=\s)/u", fn($m) => new self($today->copy()->subDays(max(1, (int) $m[1]) - 1), $today->copy()->endOfDay(), "آخر {$m[1]} يوم", true)],
            ["/{$p}(?:اخر|الاخير[هة]?)\s+(\d{1,2})\s+(?:شهر|اشهر|شهور)(?=\s)/u", fn($m) => new self($today->copy()->subMonthsNoOverflow(max(1, (int) $m[1]))->addDay(), $today->copy()->endOfDay(), "آخر {$m[1]} شهر", true)],
            ["/{$p}(?:اخر|الاخير[هة]?)\s+(?:اسبوع|سبع ايام|7 ايام)(?=\s)/u", fn() => new self($today->copy()->subDays(6), $today->copy()->endOfDay(), 'آخر 7 أيام', true)],
            ["/{$p}(?:اخر|الاخير[هة]?)\s+شهر(?=\s)/u", fn() => new self($today->copy()->subDays(29), $today->copy()->endOfDay(), 'آخر 30 يوم', true)],
            ["/{$p}(?:الاسبوع|اسبوع)\s+(?:الماضي|السابق|اللي فات|الفايت)(?=\s)/u", fn() => static::preset('last_week')],
            ["/{$p}(?:الشهر|شهر)\s+(?:الماضي|السابق|اللي فات|الفايت)(?=\s)/u", fn() => static::preset('last_month')],
            ["/{$p}(?:السنه|العام|سنه)\s+(?:الماضيه|الماضي|السابقه|السابق|اللي فاتت|الفايته)(?=\s)/u", fn() => new self($today->copy()->subYear()->startOfYear(), $today->copy()->subYear()->endOfYear(), 'السنة الماضية', true)],
            ["/{$p}(?:سنه|عام|السنه|العام)\s+(\d{4})(?=\s)/u", fn($m) => new self(Carbon::create((int) $m[1])->startOfYear(), Carbon::create((int) $m[1])->endOfYear(), "سنة {$m[1]}", true)],
            ["/{$p}(?:شهر)\s+(\d{1,2})(?:\s+(\d{4}))?(?=\s)/u", fn($m) => static::month((int) $m[1], isset($m[2]) ? (int) $m[2] : null)],
            ["/{$p}(?:هذا|هاذا|هالـ?)?\s*(?:الاسبوع)(?:\s+(?:الحالي|ده|هذا))?(?=\s)/u", fn() => static::preset('week')],
            ["/{$p}(?:هذا|هاذا)?\s*(?:الشهر)(?:\s+(?:الحالي|ده|هذا))?(?=\s)/u", fn() => static::preset('month')],
            ["/{$p}(?:هذه|هذي|هاذي)?\s*(?:السنه|العام)(?:\s+(?:الحاليه|الحالي|دي|هذه))?(?=\s)/u", fn() => static::preset('year')],
            ["/{$p}(?:امس|البارحه|مبارح|يوم امس)(?=\s)/u", fn() => static::preset('yesterday')],
            ["/{$p}(?:اليوم|النهارده|الحين|حاليا|الان)(?=\s)/u", fn() => static::preset('today')],
            ["/{$p}(?:كل الفترات|كل الوقت|من البدايه|منذ البدايه|الكلي|على الاطلاق|طول الوقت)(?=\s)/u", fn() => static::preset('all')],
        ];

        foreach (self::MONTHS as $number => $names) {
            $alternatives = implode('|', array_map(fn($n) => preg_quote(ArabicText::normalize($n), '/'), $names));
            $rules[] = ["/{$p}(?:شهر\s+)?(?:{$alternatives})(?:\s+(\d{4}))?(?=\s)/u", fn($m) => static::month($number, isset($m[1]) ? (int) $m[1] : null)];
        }

        foreach ($rules as [$pattern, $build]) {
            if (preg_match($pattern, $text, $m) && ($period = $build($m))) {
                $period->rest = trim(preg_replace('/\s+/u', ' ', str_replace($m[0], ' ', $text)));

                return $period;
            }
        }

        return new self($today->copy(), $today->copy()->endOfDay(), 'اليوم', false, trim($text), 'today');
    }

    public function previous(): ?self
    {
        if (!$this->from || !$this->to) {
            return null;
        }

        $from = $this->from->copy()->startOfDay();
        $to = $this->to->copy()->startOfDay();
        $days = (int) round(abs($from->diffInDays($to)));

        if ($from->day === 1 && $from->month === 1 && $from->year === $to->year && $days > 31) {
            return new self($from->copy()->subYear(), $to->copy()->subYear()->endOfDay(), 'الفترة السابقة');
        }

        if ($from->day === 1 && $from->isSameMonth($to)) {
            $start = $from->copy()->subMonthNoOverflow()->startOfMonth();
            $end = $to->isSameDay($to->copy()->endOfMonth()) ? $start->copy()->endOfMonth() : $start->copy()->addDays($days)->min($start->copy()->endOfMonth());

            return new self($start, $end->copy()->endOfDay(), 'الفترة السابقة');
        }

        $days++;

        return new self($this->from->copy()->subDays($days), $this->from->copy()->subDay()->endOfDay(), 'الفترة السابقة');
    }

    public function describe(): string
    {
        if (!$this->from) {
            return $this->label;
        }

        $range = $this->from->isSameDay($this->to) ? static::format($this->from) : static::format($this->from) . ' - ' . static::format($this->to);

        return str_contains($this->label, '/') ? $this->label : "{$this->label} ({$range})";
    }

    public function fromDate(): ?string
    {
        return $this->from?->format('Y-m-d');
    }

    public function toDate(): ?string
    {
        return $this->to?->format('Y-m-d');
    }

    public function isToday(): bool
    {
        return $this->from && $this->from->isSameDay(static::today()) && $this->to->isSameDay(static::today());
    }

    protected static function month(int $month, ?int $year): ?self
    {
        if ($month < 1 || $month > 12) {
            return null;
        }

        $today = static::today();
        $year ??= $month > $today->month ? $today->year - 1 : $today->year;
        $from = Carbon::create($year, $month, 1)->startOfDay();
        $to = $from->copy()->endOfMonth();

        if ($to->greaterThan($today)) {
            $to = $today->copy()->endOfDay();
        }

        return new self($from, $to, 'شهر ' . $month . '/' . $year, true);
    }

    protected static function range(?Carbon $from, ?Carbon $to): ?self
    {
        if (!$from || !$to) {
            return null;
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return new self($from->copy()->startOfDay(), $to->copy()->endOfDay(), static::format($from) . ' - ' . static::format($to), true);
    }

    protected static function date(string $a, string $b, string $c): ?Carbon
    {
        [$year, $day] = strlen($a) === 4 ? [(int) $a, (int) $c] : [(int) $c, (int) $a];
        $month = (int) $b;

        if ($year < 2000 || $year > 2100 || !checkdate($month, $day, $year)) {
            return null;
        }

        return Carbon::create($year, $month, $day)->startOfDay();
    }

    protected static function format(Carbon $date): string
    {
        return $date->format('d/m/Y');
    }
}
