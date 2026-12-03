<?php

namespace App\Services\Dashboard;

use App\Models\Contract;
use App\Models\Department;
use App\Models\Sale;
use App\Models\User;
use App\Services\Accounting\CostCenterStatementService;
use App\Support\ActivitySegment;
use App\Support\Weekdays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The dashboard's figures for the pools activity: shop sales, contracts and its books.
 *
 * The pools have no unit and no bookings, so they get their own set rather than
 * zeros in the halls' cards.
 */
class PoolsDashboard
{
    public function __construct(private CostCenterStatementService $statements) {}

    public static function department(): ?Department
    {
        return Department::where('code', ActivitySegment::POOLS_DEPARTMENT)->first();
    }

    /** Can this user read any of the pools figures? */
    public static function availableTo(User $user): bool
    {
        return self::canSales($user) || self::canContracts($user);
    }

    private static function canSales(User $user): bool
    {
        return $user->hasPermission('sales.view') || $user->hasPermission('pos.view');
    }

    private static function canContracts(User $user): bool
    {
        return $user->hasAnyPermission('contracts.view', 'pool_contracts.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, Department $department, CarbonImmutable $today): array
    {
        $sales = self::canSales($user);
        $contracts = self::canContracts($user);
        $finance = $user->hasPermission('fin_reports.view');

        return [
            'department_id' => $department->id,
            'canSee' => ['sales' => $sales, 'contracts' => $contracts, 'finance' => $finance],
            'sales' => $sales ? $this->sales($department, $today) : null,
            'contracts' => $contracts ? $this->contracts($user) : null,
            'charts' => [
                'monthly' => $sales ? $this->monthlySales($department, $today) : null,
                'weekly' => $sales ? $this->weeklySales($department, $today) : null,
                'contracts' => $contracts ? $this->contractsByStatus($user) : null,
            ],
            'finance' => $finance ? $this->finance($today) : null,
        ];
    }

    private function salesOf(Department $department): Builder
    {
        return Sale::query()->where('department_id', $department->id);
    }

    /**
     * @return array<string, float|int>
     */
    private function sales(Department $department, CarbonImmutable $today): array
    {
        $day = $today->toDateString();
        $monthStart = $today->startOfMonth()->toDateString();

        $todaySales = $this->salesOf($department)->where('type', 'sale')->whereDate('created_at', $day);
        $month = fn (string $type) => $this->salesOf($department)->where('type', $type)->whereDate('created_at', '>=', $monthStart);

        $monthSold = (float) $month('sale')->sum('total_amount');
        $monthReturned = (float) $month('return')->sum('total_amount');
        $monthCost = (float) $month('sale')->sum('cost_amount') - (float) $month('return')->sum('cost_amount');

        // What clients still owe on invoices, after their returns.
        $owed = Sale::returnedAmountExpression();
        $receivable = $this->salesOf($department)
            ->where('type', 'sale')
            ->whereRaw("total_amount - {$owed} - paid_amount > 0.005")
            ->selectRaw("SUM(total_amount - {$owed} - paid_amount) AS r")
            ->value('r');

        return [
            'today_total' => round((float) (clone $todaySales)->sum('total_amount'), 2),
            'today_count' => (clone $todaySales)->count(),
            'month_net' => round($monthSold - $monthReturned, 2),
            'month_profit' => round($monthSold - $monthReturned - $monthCost, 2),
            'month_returns' => round($monthReturned, 2),
            'receivable' => round((float) $receivable, 2),
        ];
    }

    /**
     * The pools' contracts: drawn with no booking, on any form but a hall's or chalet's.
     */
    private function contractsOf(User $user): Builder
    {
        return Contract::query()
            ->visibleTo($user)
            ->whereNull('booking_id')
            ->where(fn ($w) => $w->whereNull('data->form')->orWhereNotIn('data->form', Contract::UNIT_FORMS));
    }

    /**
     * @return array<string, float|int>
     */
    private function contracts(User $user): array
    {
        // Value lives in the JSON snapshot, so the sums are read in PHP.
        $open = $this->contractsOf($user)->where('status', '!=', 'cancelled')->get(['id', 'data', 'paid_amount', 'completed_at']);

        // A maintenance sheet's value is one month's fee, not a balance to pay off.
        $priced = $open->reject(fn (Contract $c) => $c->isMaintenanceForm() || $c->totalAmount() === null);

        return [
            'open' => $open->count(),
            'value' => round($priced->sum(fn (Contract $c) => $c->totalAmount()), 2),
            'paid' => round($open->sum(fn (Contract $c) => $c->paidAmount()), 2),
            'remaining' => round($priced->sum(fn (Contract $c) => $c->remainingAmount()), 2),
            'awaiting_handover' => $open->filter(fn (Contract $c) => $c->isInstallationForm() && $c->completed_at === null)->count(),
            'maintenance' => $open->filter(fn (Contract $c) => $c->isMaintenanceForm())->count(),
        ];
    }

    /**
     * Net sales (after returns) per month of this year.
     *
     * @return list<array{label: string, value: float}>
     */
    private function monthlySales(Department $department, CarbonImmutable $today): array
    {
        $byMonth = $this->salesOf($department)
            ->whereIn('type', ['sale', 'return'])
            ->whereDate('created_at', '>=', $today->startOfYear()->toDateString())
            ->whereDate('created_at', '<=', $today->endOfYear()->toDateString())
            ->get(['type', 'total_amount', 'created_at'])
            ->groupBy(fn (Sale $s) => $s->created_at->month)
            ->map(fn ($rows) => $rows->sum(fn (Sale $s) => $s->isReturn() ? -(float) $s->total_amount : (float) $s->total_amount));

        return collect(range(1, 12))->map(fn (int $m) => [
            'label' => $today->startOfYear()->setMonth($m)->locale('ar')->translatedFormat('F'),
            'value' => round((float) ($byMonth[$m] ?? 0), 2),
        ])->all();
    }

    /**
     * Net sales per day of this week, Saturday first.
     *
     * @return list<array{label: string, date: string, value: float}>
     */
    private function weeklySales(Department $department, CarbonImmutable $today): array
    {
        $start = $today->startOfWeek(CarbonImmutable::SATURDAY);

        $byDay = $this->salesOf($department)
            ->whereIn('type', ['sale', 'return'])
            ->whereDate('created_at', '>=', $start->toDateString())
            ->whereDate('created_at', '<=', $start->addDays(6)->toDateString())
            ->get(['type', 'total_amount', 'created_at'])
            ->groupBy(fn (Sale $s) => $s->created_at->toDateString())
            ->map(fn ($rows) => $rows->sum(fn (Sale $s) => $s->isReturn() ? -(float) $s->total_amount : (float) $s->total_amount));

        return collect(range(0, 6))->map(function (int $i) use ($start, $byDay) {
            $day = $start->addDays($i);

            return [
                'label' => Weekdays::label($day->dayOfWeek),
                'date' => $day->toDateString(),
                'value' => round((float) ($byDay[$day->toDateString()] ?? 0), 2),
            ];
        })->all();
    }

    /**
     * @return list<array{key: string, label: string, value: int}>
     */
    private function contractsByStatus(User $user): array
    {
        $counts = $this->contractsOf($user)->groupBy('status')->selectRaw('status, COUNT(*) AS c')->pluck('c', 'status');

        return collect(Contract::STATUSES)
            ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'value' => (int) ($counts[$key] ?? 0)])
            ->values()
            ->all();
    }

    /**
     * This month's revenue, expense and profit on the pools' cost centres.
     *
     * @return array{revenue: float, expense: float, profit: float}
     */
    private function finance(CarbonImmutable $today): array
    {
        $ids = app(ActivitySegment::class)->centerIds(ActivitySegment::POOLS);

        $rows = $ids ? $this->statements->profitabilityRolledUp(
            $ids,
            $today->startOfMonth()->toDateString(),
            $today->toDateString(),
        ) : [];

        $sum = fn (string $k) => round((float) collect($rows)->sum($k), 2);

        return ['revenue' => $sum('revenue'), 'expense' => $sum('expense'), 'profit' => $sum('profit')];
    }
}
