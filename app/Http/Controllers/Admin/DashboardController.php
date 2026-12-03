<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Sale;
use App\Models\Unit;
use App\Services\Accounting\CostCenterStatementService;
use App\Support\LandingPage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * لوحة المؤشرات — تعرض ما يخصّ المستخدم فقط.
 *
 * كل رقم هنا محكوم بنطاق وحدات المستخدم وبصلاحياته، فلا يرى مشرف
 * الوحدة إيراد وحدة غيره ولا يرى الكاشير أرقام المحاسبة.
 */
class DashboardController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        // Login and the sidebar logo both lead here: a role without the dashboard
        // moves on to its first screen, and only a role with none is refused.
        if (! $user->hasPermission('dashboard.view')) {
            $landing = LandingPage::for($user);

            abort_if($landing === null, 403, 'ليس لديك صلاحية للوصول إلى أي شاشة.');

            return redirect($landing);
        }

        $today = CarbonImmutable::now()->startOfDay();
        $monthStart = $today->startOfMonth();

        $canHalls = $user->hasPermission('hall_bookings.view');
        $seesTotals = $canHalls && $user->hasPermission('hall_bookings.totals');

        // The hall filter: only halls the user can reach, so a forged id is ignored.
        $halls = $canHalls
            ? Unit::visibleTo($user)->where('type', 'hall')->where('is_active', true)->orderBy('sort_order')->get(['id', 'name'])
            : collect();
        $hallId = $halls->contains('id', $request->integer('unit_id')) ? $request->integer('unit_id') : null;

        // Company-wide blocks can't be narrowed to one hall, so they hide while one is picked.
        $companyWide = $hallId === null;

        $scope = fn () => $this->hallBookings($user, $hallId);

        return Inertia::render('Dashboard', [
            'halls' => $halls->map(fn (Unit $u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'hallId' => $hallId,
            // Server dates for the card links, so they match the counts whatever the browser's clock.
            'dates' => [
                'today' => $today->toDateString(),
                'yesterday' => $today->subDay()->toDateString(),
                'tomorrow' => $today->addDay()->toDateString(),
            ],
            'canSee' => [
                'bookings' => $canHalls,
                'totals' => $seesTotals,
                'pos' => $companyWide && ($user->hasPermission('sales.view') || $user->hasPermission('pos.view')),
                'accounting' => $companyWide && $user->hasPermission('fin_reports.view'),
                'hr' => $companyWide && $user->hasPermission('staff.view'),
            ],
            'counts' => $canHalls ? $this->hallCounts($scope, $today) : null,
            'amounts' => $seesTotals ? $this->hallAmounts($scope, $today) : null,
            'charts' => $canHalls ? [
                'weekly' => $this->weekly($scope, $today),
                'monthly' => $this->monthly($scope, $today, $seesTotals),
                'split' => $this->split($scope, $halls, $hallId),
            ] : null,
            'today' => $canHalls ? $this->todaySchedule($scope) : [],
            'pos' => $companyWide && ($user->hasPermission('sales.view') || $user->hasPermission('pos.view'))
                ? $this->posStats($user, $today, $monthStart) : null,
            'profitability' => $companyWide && $user->hasPermission('fin_reports.view')
                ? $this->profitability($monthStart, $today) : [],
            'finance' => $companyWide && $user->hasPermission('fin_reports.view')
                ? $this->monthFinance($monthStart, $today) : null,
            'hr' => $companyWide && $user->hasPermission('staff.view') ? $this->hrStats() : null,
            'alerts' => $this->alerts($user),
        ]);
    }

    /**
     * Hall bookings the user can see — one hall, or every hall when none is picked.
     */
    private function hallBookings($user, ?int $hallId): Builder
    {
        return Booking::query()
            ->visibleTo($user)
            ->when(
                $hallId,
                fn ($q) => $q->where('unit_id', $hallId),
                fn ($q) => $q->whereHas('unit', fn ($u) => $u->where('type', 'hall')),
            );
    }

    /**
     * Booking counts: today/tomorrow, each status, finished vs still to come.
     *
     * @return array<string, int>
     */
    private function hallCounts(callable $scope, CarbonImmutable $today): array
    {
        $byStatus = $scope()->groupBy('status')->selectRaw('status, COUNT(*) AS c')->pluck('c', 'status');

        return [
            'today' => $scope()->blocking()->today()->count(),
            'tomorrow' => $scope()->blocking()->whereDate('booking_date', $today->addDay()->toDateString())->count(),
            ...collect(array_keys(Booking::STATUSES))->mapWithKeys(fn ($s) => [$s => (int) ($byStatus[$s] ?? 0)])->all(),
            'finished' => $scope()->blocking()->whereDate('booking_date', '<', $today->toDateString())->count(),
            'upcoming' => $scope()->blocking()->whereDate('booking_date', '>=', $today->toDateString())->count(),
        ];
    }

    /**
     * Booking money — behind hall_bookings.totals, like the bookings list footer.
     *
     * @return array<string, float>
     */
    private function hallAmounts(callable $scope, CarbonImmutable $today): array
    {
        $sum = fn ($q, string $col) => round((float) $q->sum($col), 2);

        // paid_amount is already net of refunds and leaves the security deposit out.
        $total = $sum($scope()->blocking(), 'total_amount');
        $paid = $sum($scope()->blocking(), 'paid_amount');

        return [
            'total' => $total,
            'paid' => $paid,
            'remaining' => round($total - $paid, 2),
            'finished' => $sum($scope()->blocking()->whereDate('booking_date', '<', $today->toDateString()), 'total_amount'),
            'upcoming' => $sum($scope()->blocking()->whereDate('booking_date', '>=', $today->toDateString()), 'total_amount'),
            'kept_from_cancelled' => $sum($scope()->where('status', 'cancelled'), 'paid_amount'),
        ];
    }

    /**
     * This week's bookings per day, Saturday first.
     *
     * @return list<array{label: string, date: string, value: int}>
     */
    private function weekly(callable $scope, CarbonImmutable $today): array
    {
        $start = $today->startOfWeek(CarbonImmutable::SATURDAY);
        $names = ['السبت', 'الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة'];

        // Grouped in PHP: whereDate keeps dates stored with a time, and stays portable.
        $counts = $scope()->blocking()
            ->whereDate('booking_date', '>=', $start->toDateString())
            ->whereDate('booking_date', '<=', $start->addDays(6)->toDateString())
            ->get(['booking_date'])
            ->countBy(fn (Booking $b) => $b->booking_date->toDateString());

        return collect(range(0, 6))->map(fn (int $i) => [
            'label' => $names[$i],
            'date' => $start->addDays($i)->toDateString(),
            'value' => (int) ($counts[$start->addDays($i)->toDateString()] ?? 0),
        ])->all();
    }

    /**
     * Twelve months of this year: money collected, or bookings for a role kept from totals.
     *
     * @return array{metric: string, rows: list<array{label: string, value: float}>}
     */
    private function monthly(callable $scope, CarbonImmutable $today, bool $money): array
    {
        $months = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
        $from = $today->startOfYear()->toDateString();
        $to = $today->endOfYear()->toDateString();

        if ($money) {
            // Cash in by payment date; a refund goes out, the security deposit is not revenue.
            $byMonth = BookingPayment::query()
                ->whereIn('booking_id', $scope()->select('id'))
                ->whereIn('type', ['deposit', 'payment', 'refund'])
                ->whereDate('paid_on', '>=', $from)
                ->whereDate('paid_on', '<=', $to)
                ->get(['paid_on', 'type', 'amount'])
                ->groupBy(fn (BookingPayment $p) => $p->paid_on->month)
                ->map(fn ($rows) => $rows->sum(fn (BookingPayment $p) => $p->signedAmount()));
        } else {
            $byMonth = $scope()->blocking()
                ->whereDate('booking_date', '>=', $from)
                ->whereDate('booking_date', '<=', $to)
                ->get(['booking_date'])
                ->countBy(fn (Booking $b) => $b->booking_date->month);
        }

        return [
            'metric' => $money ? 'collected' : 'bookings',
            'rows' => collect($months)->map(fn (string $name, int $i) => [
                'label' => $name,
                'value' => round((float) ($byMonth[$i + 1] ?? 0), 2),
            ])->all(),
        ];
    }

    /**
     * Booking share: per hall, or per event type once a single hall is picked.
     *
     * @return array{by: string, segments: list<array{label: string, value: int, color: ?string}>}
     */
    private function split(callable $scope, $halls, ?int $hallId): array
    {
        if ($hallId === null) {
            $counts = $scope()->blocking()->groupBy('unit_id')->selectRaw('unit_id, COUNT(*) AS c')->pluck('c', 'unit_id');

            return [
                'by' => 'hall',
                'segments' => $halls->map(fn (Unit $u) => [
                    'label' => $u->name,
                    'value' => (int) ($counts[$u->id] ?? 0),
                    'color' => null,
                ])->values()->all(),
            ];
        }

        return [
            'by' => 'event_type',
            'segments' => $scope()->blocking()
                ->with('eventType:id,name,color')
                ->get(['id', 'event_type_id'])
                ->groupBy('event_type_id')
                ->map(fn ($rows) => [
                    'label' => $rows->first()->eventType?->name ?? 'بلا نوع مناسبة',
                    'value' => $rows->count(),
                    'color' => $rows->first()->eventType?->color,
                ])
                ->sortByDesc('value')
                ->values()
                ->all(),
        ];
    }

    /**
     * إيراد الشهر ومصروفه وصافي ربحه (§13) — من الدفاتر لا من الشاشات.
     *
     * @return array<string, float>
     */
    private function monthFinance(CarbonImmutable $monthStart, CarbonImmutable $today): array
    {
        $totals = JournalLine::query()
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_entries.status', JournalEntry::EFFECTIVE_STATUSES)
            ->whereIn('accounts.type', ['revenue', 'expense'])
            ->whereBetween('journal_entries.entry_date', [$monthStart->toDateString(), $today->toDateString()])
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
     * حجوزات اليوم مرتّبة بوقت البداية — أول ما يحتاجه موظف الاستقبال.
     *
     * @return list<array<string, mixed>>
     */
    private function todaySchedule(callable $scope): array
    {
        return $scope()->blocking()
            ->with(['unit:id,name', 'client:id,name,mobile', 'sections:id,name'])
            ->today()
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Booking $b) => [
                'id' => $b->id,
                'reference' => $b->reference,
                'unit' => $b->unit?->name,
                'scope' => $b->scope === 'whole' ? 'الوحدة كاملة' : $b->sections->pluck('name')->implode('، '),
                'client' => $b->client?->name,
                'mobile' => $b->client?->mobile,
                'period' => $b->periodLabel(),
                'status' => $b->statusLabel(),
                'color' => Booking::STATUS_COLORS[$b->status] ?? 'slate',
                'remaining' => $b->remainingAmount(),
            ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function posStats($user, CarbonImmutable $today, CarbonImmutable $monthStart): array
    {
        $todaySales = Sale::sales()->whereDate('created_at', $today->toDateString());
        $monthSales = Sale::sales()->whereDate('created_at', '>=', $monthStart->toDateString());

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
     * ربحية الوحدات هذا الشهر — أعلى خمس.
     *
     * @return list<array<string, mixed>>
     */
    private function profitability(CarbonImmutable $from, CarbonImmutable $to): array
    {
        // Rooms fold into their unit: a row of their own beside it reads the
        // same riyal twice, and leaves the unit all expense and no income.
        $centres = CostCenter::with('unit:id,name')
            ->where('is_active', true)
            ->whereNull('unit_section_id')
            ->get();

        $profit = app(CostCenterStatementService::class)->profitabilityRolledUp(
            $centres->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $from->toDateString(),
            $to->toDateString(),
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
     * @return array<string, mixed>
     */
    private function hrStats(): array
    {
        return [
            'employees' => Employee::where('is_active', true)->count(),
            'expiring_docs' => Employee::withExpiringDocuments((int) config('operations.hr.document_alert_days', 60))->count(),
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
    private function alerts($user): array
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
            $docs = Employee::withExpiringDocuments((int) config('operations.hr.document_alert_days', 60))->count();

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
}
