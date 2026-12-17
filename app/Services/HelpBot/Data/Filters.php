<?php

namespace App\Services\HelpBot\Data;

use App\Models\Unit;
use App\Services\HelpBot\ArabicText;
use Illuminate\Support\Facades\Cache;

class Filters
{
    protected const UNIT_PREFIXES = ['قاعه', 'القاعه', 'لقاعه', 'بقاعه', 'شاليه', 'الشاليه', 'لشاليه', 'بشاليه', 'مسبح', 'المسبح', 'وحده', 'الوحده', 'لوحده'];

    protected const CACHE_SECONDS = 300;

    protected const MIN_PATTERN_LENGTH = 3;

    public function __construct(
        public ?array $unit = null,
        public string $rest = '',
    ) {
    }

    public static function parse(string $text): self
    {
        $text = ' ' . trim(ArabicText::normalize($text)) . ' ';
        $filters = new self(rest: trim($text));
        $prefixes = implode('|', array_map(fn($prefix) => preg_quote($prefix, '/'), self::UNIT_PREFIXES));

        foreach (static::units() as $unit) {
            if (preg_match('/(?<=\s)(?:(?:' . $prefixes . ')\s+)?[وبل]?' . preg_quote($unit['pattern'], '/') . '(?=\s)/u', $text, $match)) {
                $filters->unit = ['id' => $unit['id'], 'name' => $unit['name']];
                $text = str_replace($match[0], ' ', $text);
                break;
            }
        }

        $filters->rest = trim(preg_replace('/\s+/u', ' ', $text));

        return $filters;
    }

    public function any(): bool
    {
        return $this->unit !== null;
    }

    public function labels(): array
    {
        return array_values(array_filter([
            $this->unit ? 'الوحدة: ' . $this->unit['name'] : null,
        ]));
    }

    protected static function units(): array
    {
        return Cache::remember('help_bot:units', self::CACHE_SECONDS, function () {
            return Unit::query()->get(['id', 'name'])->map(function ($unit) {
                $pattern = preg_replace('/^(?:' . implode('|', self::UNIT_PREFIXES) . ')\s+/u', '', ArabicText::normalize((string) $unit->name));

                return mb_strlen($pattern) >= self::MIN_PATTERN_LENGTH ? ['id' => $unit->id, 'name' => $unit->name, 'pattern' => $pattern] : null;
            })->filter()->sortByDesc(fn($unit) => mb_strlen($unit['pattern']))->values()->all();
        });
    }
}
