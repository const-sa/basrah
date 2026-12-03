<?php

namespace App\Services\Dashboard;

use App\Models\Booking;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Sale;
use App\Models\User;
use App\Services\Accounting\CostCenterStatementService;
use Carbon\CarbonImmutable;

/**
 * The dashboard's company-wide blocks: the till, the month's books, unit profitability, staff and alerts.
 */
class CompanyDashboard
{
    public function __construct(private CostCenterStatementService $statements) {}

    /**
     * @return array<string, float|int>
     */
    public function pos(CarbonImmutable $today): array
    {
        $todaySales = Sale::sales()->whereDate('created_at', $today->toDateString());
        $monthSales = Sale::sales()->whereDate('created_at', '>=', $today->startOfMonth()->toDateString());

        return [
            'today_total' => round((float) (clone $todaySales)->sum('total_amount'), 2),
            'today_count' => (clone $todaySales)->count(),
            'month_total' => round((float) (clone $monthSales)->sum('total_amount'), 2),
            'month_profit' => round(
                (float) (clone $monthSales)->sum('total_amount') - (float) (clone $monthSales)->sum('cost_amount'),
                2,
            ),
            'low_stock' => Item::lowStock()->count(),
        ];
    }

    /**
     * إيراد الشهر ومصروفه وصافي ربحه (§13) — من الدفاتر لا من الشاشات.
     *
     * @return array{revenue: float, expense: float, profit: float}
     */
    public function finance(CarbonImmutable $today): array
    {
        $totals = JournalLine::query()
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_entries.status', JournalEntry::EFFECTIVE_STATUSES)
            ->whereIn('accounts.type', ['revenue', 'expense'])
            ->whereBetween('journal_entries.entry_date', [$today->startOfMonth()->toDateString(), $today->toDateString()])
            ->groupBy('accounts.type')
            ->selectRaw('accounts.type, SUM(journal_lines.debit) AS debit, SUM(journal_lines.credit) AS credit')
            ->get();

        $revenue = (float) ($totals->firstWhere('type', 'revenue')?->credit ?? 0)
            - (float) ($totals->firstWhere('type', 'revenue')?->debit ?? 0);
        $expense = (float) ($totals->firstWhere('type', 'expense')?->debit ?? 0)
            - (float) ($totals->firstWhere('type', 'expense')?->credit ?? 0);

        return [
            'revenue' => round($revenue, 2),
            'expense' => round($expense, 2),
            'profit' => round($revenue - $expense, 2),
        ];
    }

    /**
     * ربحية الوحدات هذا الشهر — أعلى خمس.
     *
     * @return list<array<string, mixed>>
     */
    public function profitability(CarbonImmutable $today): array
    {
        // Rooms fold into their unit: a row of their own beside it reads the
        // same riyal twice, and leaves the unit all expense and no income.
        $centres = CostCenter::with('unit:id,name')
            ->where('is_active', true)
            ->whereNull('unit_section_id')
            ->get();

        $profit = $this->statements->profitabilityRolledUp(
            $centres->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $today->startOfMonth()->toDateString(),
            $today->toDateString(),
        );

        return $centres
            ->map(fn (CostCenter $cc) => ['name' => $cc->name, ...$profit[$cc->id]])
            ->filter(fn ($r) => $r['revenue'] > 0 || $r['expense'] > 0)
            ->sortByDesc('profit')
            ->take(5)
            ->values()
            ->all();
    }

    /**
     * @return array<string, float|int>
     */
    public function staff(): array
    {
        return [
            'employees' => Employee::where('is_active', true)->count(),
            'expiring_docs' => Employee::withExpiringDocuments($this->documentAlertDays())->count(),
            'monthly_cost' => round((float) Employee::where('is_active', true)
                ->selectRaw('SUM(basic_salary + housing_allowance + transport_allowance + other_allowance) AS t')
                ->value('t'), 2),
        ];
    }

    /**
     * تنبيهات تحتاج تصرّفًا — تُعرض أولًا لأنها ما يضيع بلا متابعة.
     *
     * @return list<array<string, string>>
     */
    public function alerts(User $user): array
    {
        $alerts = [];

        // التنبيه يُفصَل بحسب النوع لأن شاشتَي الحجز منفصلتان: تنبيهٌ واحد
        // يجمعهما يقود إلى شاشة لا تعرض نصف حجوزاته — ولأن الصلاحية نفسها
        // صارت مفصولة، فلا يُنبَّه أحدٌ إلى نشاط لا يراه.
        foreach ([
            ['hall', 'events', 'حجزًا في القاعات', 'halls'],
            ['chalet', 'stays', 'إقامةً في الشاليهات', 'chalets'],
        ] as [$type, $scope, $label, $screen]) {
            if (! $user->hasPermission("{$type}_bookings.view")) {
                continue;
            }

            $unpaid = Booking::visibleTo($user)->blocking()->{$scope}()
                ->whereHas('unit', fn ($q) => $q->where('type', $type))
                ->whereColumn('paid_amount', '<', 'deposit_amount')
                ->count();

            if ($unpaid > 0) {
                $alerts[] = [
                    'type' => 'warning',
                    'text' => "{$unpaid} {$label} لم يُستوفَ عربونها",
                    'href' => "/admin/bookings/{$screen}",
                ];
            }
        }

        if ($user->hasPermission('items.view')) {
            $low = Item::lowStock()->count();

            if ($low > 0) {
                $alerts[] = [
                    'type' => 'danger',
                    'text' => "{$low} صنفًا بلغ حد إعادة الطلب",
                    'href' => '/admin/items?low_stock=1',
                ];
            }
        }

        if ($user->hasPermission('staff.view')) {
            $docs = Employee::withExpiringDocuments($this->documentAlertDays())->count();

            if ($docs > 0) {
                $alerts[] = [
                    'type' => 'warning',
                    'text' => "{$docs} موظفًا توشك وثائقه على الانتهاء",
                    'href' => '/admin/hr/staff?expiring=1',
                ];
            }
        }

        return $alerts;
    }

    private function documentAlertDays(): int
    {
        return (int) config('operations.hr.document_alert_days', 60);
    }
}
