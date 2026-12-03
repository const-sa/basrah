<?php

namespace App\Services\Dashboard;

use App\Models\Department;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which part of the business the dashboard shows: halls, chalets (all or one unit) or the pools.
 *
 * Only what the user may reach is offered, so a forged activity or unit id falls back to the default.
 */
final class DashboardView
{
    /** The activities sold as bookings, in the filter's order. A null totals key means anyone who sees them sees the money. */
    public const BOOKING_ACTIVITIES = [
        'halls' => ['type' => 'hall', 'perm' => 'hall_bookings', 'totals' => 'hall_bookings.totals'],
        'chalets' => ['type' => 'chalet', 'perm' => 'chalet_bookings', 'totals' => null],
    ];

    /**
     * @param  Collection<string, Collection<int, Unit>>  $units  each booking activity's units, keyed by activity
     */
    private function __construct(
        public readonly Collection $units,
        public readonly ?Department $poolsDepartment,
        public readonly ?string $default,
        public readonly ?string $activity,
        public readonly ?int $unitId,
    ) {}

    public static function resolve(User $user, string $requested, int $requestedUnit): self
    {
        $units = collect(self::BOOKING_ACTIVITIES)
            ->filter(fn (array $a) => $user->hasPermission($a['perm'].'.view'))
            ->map(fn (array $a) => Unit::visibleTo($user)->where('type', $a['type'])->where('is_active', true)
                ->orderBy('sort_order')->get(['id', 'name']));

        $poolsDepartment = PoolsDashboard::availableTo($user) ? PoolsDashboard::department() : null;

        $available = [...$units->keys()->all(), ...($poolsDepartment ? ['pools'] : [])];
        $default = $available[0] ?? null;
        $activity = in_array($requested, $available, true) ? $requested : $default;

        $unitId = $units->get($activity, collect())->contains('id', $requestedUnit) ? $requestedUnit : null;

        return new self($units, $poolsDepartment, $default, $activity, $unitId);
    }

    /** The picked booking activity's settings, or null for the pools / nothing. */
    public function booking(): ?array
    {
        return self::BOOKING_ACTIVITIES[$this->activity ?? ''] ?? null;
    }

    public function isPools(): bool
    {
        return $this->activity === 'pools';
    }

    /** The picked activity's units — the per-unit split reads them. */
    public function activityUnits(): Collection
    {
        return $this->units->get($this->activity ?? '', collect());
    }

    public function seesTotals(User $user): bool
    {
        $booking = $this->booking();

        return $booking !== null && ($booking['totals'] === null || $user->hasPermission($booking['totals']));
    }

    /** Company-wide blocks can't be narrowed to one unit or activity, so they show on the default view only. */
    public function isCompanyWide(): bool
    {
        return $this->activity === $this->default && $this->unitId === null;
    }

    /**
     * The filter's options for the page.
     *
     * @return array{halls: ?Collection, chalets: ?Collection, pools: bool}
     */
    public function options(): array
    {
        $list = fn (string $activity) => $this->units->get($activity)
            ?->map(fn (Unit $u) => ['id' => $u->id, 'name' => $u->name])->values();

        return ['halls' => $list('halls'), 'chalets' => $list('chalets'), 'pools' => $this->poolsDepartment !== null];
    }
}
