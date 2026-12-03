<?php

namespace App\Services\Dashboard;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Unit;
use App\Models\User;
use App\Support\Weekdays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The dashboard's booking figures for one activity (halls or chalets), all its units or one.
 */
class BookingsDashboard
{
    /**
     * @param  Collection<int, Unit>  $units  the activity's units, for the per-unit split
     * @return array{counts: array, amounts: ?array, charts: array, today: array}
     */
    public function for(User $user, string $type, Collection $units, ?int $unitId, CarbonImmutable $today, bool $money): array
    {
        $scope = fn () => $this->bookings($user, $type, $unitId);

        return [
            'counts' => $this->counts($scope, $today),
            'amounts' => $money ? $this->amounts($scope, $today) : null,
            'charts' => [
                'weekly' => $this->weekly($scope, $today),
                'monthly' => $this->monthly($scope, $today, $money),
                'split' => $this->split($scope, $units, $type, $unitId),
            ],
            'today' => $this->todaySchedule($scope),
        ];
    }

    /**
     * Bookings the user can see — one unit, or every unit of the type when none is picked.
     */
    private function bookings(User $user, string $type, ?int $unitId): Builder
    {
        return Booking::query()
            ->visibleTo($user)
            ->when(
                $unitId,
                fn ($q) => $q->where('unit_id', $unitId),
                fn ($q) => $q->whereHas('unit', fn ($u) => $u->where('type', $type)),
            );
    }

    /**
     * Today/tomorrow, each status, finished vs still to come.
     *
     * @return array<string, int>
     */
    private function counts(callable $scope, CarbonImmutable $today): array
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
     * @return array<string, float>
     */
    private function amounts(callable $scope, CarbonImmutable $today): array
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

        // Grouped in PHP: whereDate keeps dates stored with a time, and stays portable.
        $counts = $scope()->blocking()
            ->whereDate('booking_date', '>=', $start->toDateString())
            ->whereDate('booking_date', '<=', $start->addDays(6)->toDateString())
            ->get(['booking_date'])
            ->countBy(fn (Booking $b) => $b->booking_date->toDateString());

        return collect(range(0, 6))->map(fn (int $i) => [
            'label' => Weekdays::label($start->addDays($i)->dayOfWeek),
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
            'rows' => collect(range(1, 12))->map(fn (int $m) => [
                'label' => $today->startOfYear()->setMonth($m)->locale('ar')->translatedFormat('F'),
                'value' => round((float) ($byMonth[$m] ?? 0), 2),
            ])->all(),
        ];
    }

    /**
     * Booking share: per unit; once one is picked, a hall's by event type and a chalet's by status.
     *
     * @return array{by: string, segments: list<array{label: string, value: int, color: ?string}>}
     */
    private function split(callable $scope, Collection $units, string $type, ?int $unitId): array
    {
        if ($unitId === null) {
            $counts = $scope()->blocking()->groupBy('unit_id')->selectRaw('unit_id, COUNT(*) AS c')->pluck('c', 'unit_id');

            return [
                'by' => 'unit',
                'segments' => $units->map(fn (Unit $u) => [
                    'label' => $u->name,
                    'value' => (int) ($counts[$u->id] ?? 0),
                    'color' => null,
                ])->values()->all(),
            ];
        }

        // A chalet has no event types, so its own bookings split by status instead.
        if ($type === 'chalet') {
            $counts = $scope()->groupBy('status')->selectRaw('status, COUNT(*) AS c')->pluck('c', 'status');

            return [
                'by' => 'status',
                'segments' => collect(Booking::STATUSES)->map(fn (string $label, string $key) => [
                    'label' => $label,
                    'value' => (int) ($counts[$key] ?? 0),
                    'color' => Booking::STATUS_COLORS[$key] ?? null,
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
}
