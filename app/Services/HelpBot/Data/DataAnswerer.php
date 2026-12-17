<?php

namespace App\Services\HelpBot\Data;

use App\Models\User;
use Illuminate\Support\Facades\Route;

class DataAnswerer
{
    protected const QUICK = ['today' => 'اليوم', 'yesterday' => 'أمس', 'week' => 'هذا الأسبوع', 'month' => 'هذا الشهر', 'last_month' => 'الشهر الماضي', 'year' => 'هذه السنة', 'all' => 'كل الفترات'];

    protected ?User $viewer = null;

    public function __construct(protected Metrics $metrics, protected Lists $lists)
    {
    }

    public function hasList(string $id): bool
    {
        return isset($this->metrics->definitions()[$id]['list']);
    }

    public function table(string $id, Period $period, Filters $filters, User $user, ?string $blocked = null): ?array
    {
        $this->viewer = $user;
        $definition = $this->metrics->definitions()[$id] ?? null;
        $list = $definition['list'] ?? null;
        if (!$list) {
            return null;
        }

        $scoped = null;

        $fixed = $this->lists->fixed($list);
        if ($fixed || (!$period->explicit && $this->lists->defaultsToAll($list))) {
            $period = Period::preset('all');
        }

        $base = [
            'type' => 'table',
            'title' => Lists::TITLES[$list],
            'section' => Metrics::SECTION,
            'doc_id' => 't:' . $id,
            'period' => $fixed ? 'الآن' : ($period->from ? $period->describe() : 'الأحدث أولاً'),
            'period_key' => $period->preset,
            'filters' => $filters->labels(),
            'points' => [],
            'related' => [],
            'score' => null,
        ];

        if ($blocked) {
            return $base + ['note' => $blocked, 'columns' => [], 'rows' => [], 'total' => 0, 'periods' => []];
        }

        try {
            $result = $this->lists->build($list, $period, $filters, $user);
        } catch (\Throwable $e) {
            report($e);

            return $base + ['note' => 'تعذر عرض هذه السجلات حالياً، جرّب فتح الصفحة مباشرة.', 'columns' => [], 'rows' => [], 'total' => 0, 'periods' => [], 'link' => $this->link($definition, $period, 'فتح الصفحة')];
        }

        if (isset($result['denied'])) {
            return $base + ['note' => $result['denied'], 'columns' => [], 'rows' => [], 'total' => 0, 'periods' => $this->periods($period, ['today'])];
        }

        return $base + [
            'columns' => $result['columns'],
            'rows' => $result['rows'],
            'total' => $result['total'],
            'note' => $scoped,
            'link' => $this->link($definition, $period, $result['total'] > count($result['rows']) ? 'عرض الكل (' . number_format($result['total']) . ') في الصفحة' : 'فتح الصفحة'),
            'periods' => $fixed ? [] : $this->periods($period, $this->lists->defaultsToAll($list) ? null : array_diff(array_keys(self::QUICK), ['all'])),
        ];
    }

    public function docs(): array
    {
        $docs = [];

        foreach ($this->metrics->definitions() as $id => $definition) {
            $docs[] = [
                'id' => 'd:' . $id,
                'source' => 'metric',
                'area' => null,
                'section' => Metrics::SECTION,
                'title' => $definition['title'],
                'intent' => 'count',
                'route' => null,
                'page' => null,
                'access' => $definition['access'] + ['any' => [], 'systems' => []],
                'points' => [],
                'fields' => [],
                'tour' => [],
                'keywords' => $definition['keywords'],
                'body' => '',
                'priority' => 1.2,
            ];
        }

        return $docs;
    }

    public function answer(string $id, Period $period, Filters $filters, User $user, ?string $blocked = null): ?array
    {
        $this->viewer = $user;
        $definition = $this->metrics->definitions()[$id] ?? null;
        if (!$definition) {
            return null;
        }

        $scoped = null;

        $fixed = $definition['fixed'] ?? false;
        if ($fixed || (!$period->explicit && ($definition['default'] ?? 'today') === 'all')) {
            $period = Period::preset('all');
        }

        $base = [
            'type' => 'data',
            'title' => $definition['title'],
            'section' => Metrics::SECTION,
            'doc_id' => 'd:' . $id,
            'period' => $fixed ? 'الآن' : $period->describe(),
            'period_key' => $period->preset,
            'filters' => $filters->labels(),
            'points' => [],
            'related' => [],
            'score' => null,
        ];

        if ($blocked) {
            return $base + ['note' => $blocked, 'value' => null, 'parts' => [], 'list' => [], 'periods' => []];
        }

        try {
            $result = $this->metrics->compute($id, $period, $filters, $user);
        } catch (\Throwable $e) {
            report($e);

            return $base + ['note' => 'تعذر حساب هذا الرقم حالياً، جرّب فتح التقرير مباشرة.', 'value' => null, 'parts' => [], 'list' => [], 'periods' => [], 'link' => $this->link($definition, $period)];
        }

        if (isset($result['denied'])) {
            return $base + ['note' => $result['denied'], 'value' => null, 'parts' => [], 'list' => [], 'periods' => $this->periods($period, ['today'])];
        }

        $values = $result['values'];
        $focus = $definition['focus'];
        $main = $values[$focus] ?? reset($values);

        $parts = [];
        foreach ($values as $key => $value) {
            if ($key !== $focus) {
                $parts[] = ['label' => $value['label'], 'value' => $this->metrics->format($value)];
            }
        }

        return $base + [
            'value' => $this->metrics->format($main),
            'value_label' => $main['label'],
            'parts' => $parts,
            'list' => $result['list'] ?? [],
            'list_title' => $result['list_title'] ?? null,
            'compare' => $fixed ? null : $this->compare($id, $period, $filters, $user, $focus, (float) $main['value']),
            'note' => $scoped,
            'link' => $this->link($definition, $period),
            'periods' => $fixed ? [] : $this->periods($period, ($definition['default'] ?? null) === 'all' ? null : array_diff(array_keys(self::QUICK), ['all'])),
        ];
    }

    protected function compare(string $id, Period $period, Filters $filters, User $user, string $focus, float $current): ?array
    {
        $previous = $period->previous();
        if (!$previous) {
            return null;
        }

        try {
            $result = $this->metrics->compute($id, $previous, clone $filters, $user);
        } catch (\Throwable) {
            return null;
        }

        $before = (float) ($result['values'][$focus]['value'] ?? 0);
        $range = $previous->from->isSameDay($previous->to) ? $previous->from->format('d/m') : $previous->from->format('d/m') . ' - ' . $previous->to->format('d/m');

        if ($before == 0.0 && $current == 0.0) {
            return null;
        }

        if ($before == 0.0) {
            return ['trend' => 'up', 'text' => "لا توجد بيانات في الفترة السابقة ({$range})"];
        }

        $change = ($current - $before) / abs($before) * 100;
        $trend = abs($change) < 0.5 ? 'same' : ($change > 0 ? 'up' : 'down');
        $before = isset($result['values'][$focus]) ? $this->metrics->format($result['values'][$focus]) : $before;

        return [
            'trend' => $trend,
            'text' => $trend === 'same'
                ? "مماثل للفترة السابقة ({$range}: {$before})"
                : ($trend === 'up' ? '+' : '-') . number_format(abs($change), 1) . "% عن الفترة السابقة ({$range}: {$before})",
        ];
    }

    protected function link(array $definition, Period $period, string $label = 'فتح التقرير'): ?array
    {
        $name = $definition['route'] ?? null;

        if (!$name || !Route::has($name)) {
            return null;
        }

        try {
            return ['url' => route($name, array_filter(['from' => $period->fromDate(), 'to' => $period->toDate()])), 'label' => $label];
        } catch (\Throwable) {
            return null;
        }
    }

    protected function periods(Period $period, ?array $only): array
    {
        $out = [];
        foreach (self::QUICK as $key => $label) {
            if ($key !== $period->preset && ($only === null || in_array($key, $only, true))) {
                $out[] = ['key' => $key, 'label' => $label];
            }
        }

        return $out;
    }
}
