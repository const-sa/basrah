<?php

namespace App\Services\HelpBot\Data;

use App\Models\Booking;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Item;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Route;

class Lists
{
    public const LIMIT = 25;

    public const TITLES = [
        'bookings' => 'الحجوزات', 'sales' => 'فواتير المبيعات', 'clients' => 'العملاء', 'contracts' => 'العقود',
        'expenses' => 'المصروفات', 'purchases' => 'فواتير المشتريات', 'stock' => 'الأصناف الناقصة',
    ];

    protected const FIXED_LISTS = ['stock'];

    protected const ALL_PERIOD_LISTS = ['clients', 'stock'];

    protected const BOOKING_ROUTES = ['hall' => 'bookings.halls.edit', 'chalet' => 'bookings.chalets.edit'];

    protected const EMPTY_CELL = '-';

    public function __construct(protected Metrics $metrics)
    {
    }

    public function build(string $list, Period $period, Filters $filters, User $user): array
    {
        return $this->{$list}($period, $filters, $user);
    }

    public function defaultsToAll(string $list): bool
    {
        return in_array($list, self::ALL_PERIOD_LISTS, true);
    }

    public function fixed(string $list): bool
    {
        return in_array($list, self::FIXED_LISTS, true);
    }

    protected function bookings(Period $period, Filters $filters, User $user): array
    {
        return $this->result(
            ['التاريخ', 'المرجع', 'الوحدة', 'العميل', 'الإجمالي', 'المتبقي', 'الحالة'],
            $this->metrics->bookingQuery($period, $filters, $user),
            fn($q) => $q->with(['unit:id,name,type', 'client:id,name'])->orderByDesc('booking_date')->orderByDesc('id'),
            fn(Booking $b) => [
                'cells' => [
                    $b->booking_date?->format('d/m/Y'),
                    $b->reference,
                    $b->unit?->name,
                    $b->client?->name,
                    $this->metrics->money((float) $b->total_amount),
                    $this->metrics->money($b->remainingAmount()),
                    Booking::STATUSES[$b->status] ?? $b->status,
                ],
                'url' => $this->routeUrl(self::BOOKING_ROUTES[$b->unit?->type] ?? null, $b->id),
            ],
        );
    }

    protected function sales(Period $period, Filters $filters): array
    {
        $query = $this->metrics->between(Sale::query()->where('type', 'sale'), 'created_at', $period)
            ->when($filters->unit, fn($q) => $q->where('unit_id', $filters->unit['id']));

        return $this->result(
            ['رقم الفاتورة', 'التاريخ', 'العميل', 'الإجمالي', 'المتبقي'],
            $query,
            fn($q) => $q->with('client:id,name')->latest('id'),
            fn(Sale $s) => [
                'cells' => [$s->number, $s->created_at?->format('d/m/Y'), $s->client?->name, $this->metrics->money((float) $s->total_amount), $this->metrics->money($s->remainingAmount())],
                'url' => $this->routeUrl('sales.show', $s->id),
            ],
        );
    }

    protected function clients(Period $period): array
    {
        $query = $this->metrics->between(Client::query()->where('is_walk_in', false), 'created_at', $period);

        return $this->result(
            ['الاسم', 'الجوال', 'المدينة', 'تاريخ التسجيل'],
            $query,
            fn($q) => $q->latest('id'),
            fn(Client $c) => [
                'cells' => [$c->name, $c->mobile, $c->city, $c->created_at?->format('d/m/Y')],
                'url' => $this->routeUrl('clients.show', $c->id),
            ],
        );
    }

    protected function contracts(Period $period, Filters $filters, User $user): array
    {
        $query = $this->metrics->between(Contract::query()->visibleTo($user), 'created_at', $period)
            ->when($filters->unit, fn($q) => $q->where('unit_id', $filters->unit['id']));

        return $this->result(
            ['الرقم', 'التاريخ', 'العميل', 'الوحدة', 'الحالة'],
            $query,
            fn($q) => $q->with(['client:id,name', 'unit:id,name'])->latest('id'),
            fn(Contract $c) => [
                'cells' => [$c->number, $c->created_at?->format('d/m/Y'), $c->client?->name, $c->unit?->name, Contract::STATUSES[$c->status] ?? $c->status],
                'url' => $this->routeUrl('contracts.show', $c->id),
            ],
        );
    }

    protected function expenses(Period $period, Filters $filters, User $user): array
    {
        $query = $this->metrics->between(Expense::query()->posted()->visibleTo($user), 'expense_date', $period);

        return $this->result(
            ['الرقم', 'التاريخ', 'البند', 'البيان', 'المبلغ'],
            $query,
            fn($q) => $q->with('category:id,name')->latest('id'),
            fn(Expense $e) => [
                'cells' => [$e->number, Carbon::parse($e->expense_date)->format('d/m/Y'), $e->category?->name, $e->description, $this->metrics->money((float) $e->amount)],
                'url' => null,
            ],
        );
    }

    protected function purchases(Period $period): array
    {
        $query = $this->metrics->between(Purchase::query(), 'purchase_date', $period);

        return $this->result(
            ['الرقم', 'التاريخ', 'المورد', 'الإجمالي'],
            $query,
            fn($q) => $q->with('supplier:id,name')->latest('id'),
            fn(Purchase $p) => [
                'cells' => [$p->number, Carbon::parse($p->purchase_date)->format('d/m/Y'), $p->supplier?->name, $this->metrics->money((float) $p->total_amount)],
                'url' => $this->routeUrl('purchases.show', $p->id),
            ],
        );
    }

    protected function stock(): array
    {
        $query = Item::query()
            ->where('is_active', true)
            ->whereIn('type', Item::STOCKED_TYPES)
            ->where(fn($q) => $q->where('stock_qty', '<=', 0)->orWhere(fn($low) => $low->where('reorder_point', '>', 0)->whereColumn('stock_qty', '<=', 'reorder_point')));

        return $this->result(
            ['الصنف', 'الكمية المتبقية', 'حد إعادة الطلب'],
            $query,
            fn($q) => $q->orderBy('stock_qty'),
            fn(Item $i) => [
                'cells' => [$i->name, $this->quantity($i->stock_qty), $this->quantity($i->reorder_point)],
                'url' => null,
            ],
        );
    }

    protected function result(array $columns, $query, \Closure $prepare, \Closure $row): array
    {
        $total = (clone $query)->count();
        $records = $prepare($query)->limit(self::LIMIT)->get();

        return [
            'columns' => $columns,
            'rows' => $records->map(function ($record) use ($row) {
                $data = $row($record);
                $data['cells'] = array_map(function ($cell) {
                    $cell = trim(preg_replace('/\s+/u', ' ', (string) $cell));

                    return $cell === '' ? self::EMPTY_CELL : $cell;
                }, $data['cells']);

                return $data;
            })->all(),
            'total' => $total,
        ];
    }

    protected function routeUrl(?string $name, int $id): ?string
    {
        return $name && Route::has($name) ? route($name, $id) : null;
    }

    protected function quantity($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    }
}
