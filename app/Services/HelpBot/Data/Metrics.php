<?php

namespace App\Services\HelpBot\Data;

use App\Models\Booking;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Item;
use App\Models\Purchase;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class Metrics
{
    public const SECTION = 'الأرقام والإحصائيات';

    public const CURRENCY = 'ر.س';

    protected const TOP_UNITS = 5;

    protected const STOCKED_TYPES = ['stock', 'measured'];

    public function definitions(): array
    {
        $bookings = ['any' => [['hall_bookings.view', 'chalet_bookings.view']]];
        $sales = ['any' => [['sales.view']]];
        $receivables = ['any' => [['receivables.view', 'hall_bookings.view', 'chalet_bookings.view', 'sales.view']]];
        $clients = ['any' => [['clients.view', 'hall_clients.view', 'chalet_clients.view', 'pool_clients.view']]];
        $contracts = ['any' => [['contracts.view', 'hall_contracts.view', 'chalet_contracts.view', 'pool_contracts.view']]];
        $expenses = ['any' => [['expenses.view', 'hall_expenses.view', 'chalet_expenses.view', 'pool_expenses.view']]];

        return [
            'bookings_count' => ['list' => 'bookings', 'compute' => 'bookings', 'focus' => 'count', 'title' => 'عدد الحجوزات', 'keywords' => 'كم حجز عدد الحجوزات حجوزات القاعات الشاليهات المؤكده المؤجله الملغاه', 'access' => $bookings, 'filters' => true, 'route' => 'bookings.halls.index'],
            'bookings_total' => ['list' => 'bookings', 'compute' => 'bookings', 'focus' => 'total', 'title' => 'إجمالي قيمة الحجوزات', 'keywords' => 'اجمالي مجموع قيمه الحجوزات الايرادات المتوقعه مبالغ الحجوزات', 'access' => $bookings, 'filters' => true, 'route' => 'bookings.halls.index'],
            'bookings_paid' => ['list' => 'bookings', 'compute' => 'bookings', 'focus' => 'paid', 'title' => 'المبالغ المحصّلة من الحجوزات', 'keywords' => 'المدفوع المحصل التحصيل المقبوض العربون العرابين المستلم', 'access' => $bookings, 'filters' => true, 'route' => 'bookings.halls.index'],
            'bookings_rest' => ['list' => 'bookings', 'compute' => 'bookings', 'focus' => 'rest', 'title' => 'المتبقي على الحجوزات', 'keywords' => 'المتبقي الباقي غير مسدده المستحقات المديونيه المتبقي على العملاء', 'access' => $bookings, 'filters' => true, 'route' => 'bookings.halls.index'],
            'sales_count' => ['list' => 'sales', 'compute' => 'sales', 'focus' => 'count', 'title' => 'عدد فواتير المبيعات', 'keywords' => 'كم فاتوره عدد الفواتير فواتير المسابح المبيعات', 'access' => $sales, 'filters' => true, 'route' => 'sales.index'],
            'sales_total' => ['list' => 'sales', 'compute' => 'sales', 'focus' => 'total', 'title' => 'إجمالي المبيعات', 'keywords' => 'اجمالي مجموع قيمه الفواتير المبيعات الدخل الايراد الايرادات المداخيل', 'access' => $sales, 'filters' => true, 'route' => 'sales.index'],
            'sales_rest' => ['list' => 'sales', 'compute' => 'sales', 'focus' => 'rest', 'title' => 'المتبقي على فواتير المبيعات', 'keywords' => 'المتبقي الباقي الاجل غير مسدده ديون فواتير', 'access' => $sales, 'filters' => true, 'route' => 'sales.index'],
            'receivables' => ['compute' => 'receivables', 'focus' => 'total', 'title' => 'ذمم العملاء (المستحق علينا تحصيله)', 'keywords' => 'الذمم ذمم العملاء المستحقات الديون المديونيه المتاخرات المتبقي على العملاء', 'access' => $receivables, 'default' => 'all', 'route' => 'receivables.index', 'fixed' => true],
            'clients' => ['list' => 'clients', 'compute' => 'clients', 'focus' => 'count', 'title' => 'عدد العملاء', 'keywords' => 'عدد العملاء المسجلين عملاء جدد الجدد', 'access' => $clients, 'default' => 'all', 'route' => 'clients.index'],
            'contracts' => ['list' => 'contracts', 'compute' => 'contracts', 'focus' => 'count', 'title' => 'العقود', 'keywords' => 'عدد العقود العقود الموقعه المرسله المسوده', 'access' => $contracts, 'route' => 'contracts.index'],
            'expenses' => ['list' => 'expenses', 'compute' => 'expenses', 'focus' => 'amount', 'title' => 'المصروفات', 'keywords' => 'المصروفات المصاريف النفقات التكاليف', 'access' => $expenses, 'route' => 'expenses.index'],
            'purchases' => ['list' => 'purchases', 'compute' => 'purchases', 'focus' => 'total', 'title' => 'فواتير المشتريات', 'keywords' => 'المشتريات فواتير الشراء الموردين', 'access' => ['any' => [['purchases.view']]], 'route' => 'purchases.index'],
            'quotations' => ['compute' => 'quotations', 'focus' => 'count', 'title' => 'عروض الأسعار', 'keywords' => 'عروض الاسعار عرض سعر عروض اسعار', 'access' => ['any' => [['quotations.view']]], 'route' => 'quotations.index'],
            'stock' => ['list' => 'stock', 'compute' => 'stock', 'focus' => 'out', 'title' => 'حالة المخزون', 'keywords' => 'المخزون الاصناف نفد نفاد ناقص قليل الكميه المنتجات حد اعاده الطلب', 'access' => ['any' => [['items.view', 'inventory.view']]], 'default' => 'all', 'route' => 'items.index', 'fixed' => true],
            'units' => ['compute' => 'units', 'focus' => 'count', 'title' => 'القاعات والشاليهات', 'keywords' => 'عدد القاعات عدد الشاليهات الوحدات المسابح المتاحه المفعله', 'access' => ['any' => [['halls.view', 'chalets.view']]], 'default' => 'all', 'route' => 'dashboard', 'fixed' => true],
        ];
    }

    public function compute(string $id, Period $period, Filters $filters, User $user): array
    {
        $definition = $this->definitions()[$id];

        return $this->{$definition['compute']}($period, $filters, $user);
    }

    protected function bookings(Period $period, Filters $filters, User $user): array
    {
        $rows = $this->bookingQuery($period, $filters, $user)
            ->select('status', DB::raw('COUNT(*) c'), DB::raw('COALESCE(SUM(total_amount),0) t'), DB::raw('COALESCE(SUM(paid_amount),0) p'))
            ->groupBy('status')->get()->keyBy('status');

        $active = $rows->only(Booking::BLOCKING_STATUSES);
        $total = (float) $active->sum('t');
        $paid = (float) $active->sum('p');

        $top = $this->bookingQuery($period, $filters, $user)
            ->whereIn('status', Booking::BLOCKING_STATUSES)
            ->join('units', 'units.id', '=', 'bookings.unit_id')
            ->groupBy('units.id', 'units.name')
            ->select('units.name', DB::raw('COUNT(*) c'))
            ->orderByDesc('c')->limit(self::TOP_UNITS)->get();

        return [
            'values' => [
                'count' => ['label' => 'الحجوزات القائمة', 'value' => (int) $active->sum('c'), 'format' => 'count'],
                'total' => ['label' => 'إجمالي القيمة', 'value' => $total, 'format' => 'money'],
                'paid' => ['label' => 'المحصّل', 'value' => $paid, 'format' => 'money'],
                'rest' => ['label' => 'المتبقي', 'value' => max(0.0, $total - $paid), 'format' => 'money'],
                'postponed' => ['label' => 'مؤجلة', 'value' => (int) ($rows['postponed']->c ?? 0), 'format' => 'count'],
                'cancelled' => ['label' => 'ملغاة', 'value' => (int) ($rows['cancelled']->c ?? 0), 'format' => 'count'],
            ],
            'list' => $top->map(fn($row) => ['label' => $row->name, 'value' => $row->c . ' حجز'])->all(),
            'list_title' => 'الأكثر حجزاً',
        ];
    }

    protected function sales(Period $period, Filters $filters): array
    {
        $returned = Sale::returnedAmountExpression();
        $query = fn() => $this->between(Sale::query(), 'created_at', $period)
            ->when($filters->unit, fn($q) => $q->where('unit_id', $filters->unit['id']));

        $sales = $query()->where('type', 'sale')
            ->selectRaw("COUNT(*) c, COALESCE(SUM(total_amount),0) t, COALESCE(SUM(paid_amount),0) p, COALESCE(SUM(CASE WHEN (total_amount - {$returned} - paid_amount) > 0 THEN (total_amount - {$returned} - paid_amount) ELSE 0 END),0) r")
            ->first();
        $returns = (float) $query()->where('type', 'return')->sum('total_amount');

        return ['values' => [
            'count' => ['label' => 'عدد الفواتير', 'value' => (int) $sales->c, 'format' => 'count'],
            'total' => ['label' => 'إجمالي المبيعات', 'value' => (float) $sales->t, 'format' => 'money'],
            'returns' => ['label' => 'المرتجعات', 'value' => $returns, 'format' => 'money'],
            'paid' => ['label' => 'المحصّل', 'value' => (float) $sales->p, 'format' => 'money'],
            'rest' => ['label' => 'المتبقي', 'value' => (float) $sales->r, 'format' => 'money'],
        ]];
    }

    protected function receivables(Period $period, Filters $filters, User $user): array
    {
        $bookings = Booking::query()->visibleTo($user)->whereIn('status', Booking::BLOCKING_STATUSES)
            ->whereColumn('paid_amount', '<', 'total_amount')
            ->selectRaw('COUNT(*) c, COALESCE(SUM(total_amount - paid_amount),0) r')->first();

        $returned = Sale::returnedAmountExpression();
        $sales = Sale::query()->where('type', 'sale')
            ->whereRaw("(total_amount - {$returned} - paid_amount) > 0")
            ->selectRaw("COUNT(*) c, COALESCE(SUM(total_amount - {$returned} - paid_amount),0) r")->first();

        return ['values' => [
            'total' => ['label' => 'إجمالي المستحق', 'value' => (float) $bookings->r + (float) $sales->r, 'format' => 'money'],
            'bookings' => ['label' => 'على الحجوزات', 'value' => (float) $bookings->r, 'format' => 'money'],
            'sales' => ['label' => 'على فواتير المبيعات', 'value' => (float) $sales->r, 'format' => 'money'],
            'bookings_count' => ['label' => 'حجوزات عليها متبقٍ', 'value' => (int) $bookings->c, 'format' => 'count'],
            'sales_count' => ['label' => 'فواتير عليها متبقٍ', 'value' => (int) $sales->c, 'format' => 'count'],
        ]];
    }

    protected function clients(Period $period): array
    {
        $total = Client::query()->where('is_walk_in', false)->count();

        if (!$period->from) {
            return ['values' => [
                'count' => ['label' => 'إجمالي العملاء', 'value' => $total, 'format' => 'count'],
                'today' => ['label' => 'جدد اليوم', 'value' => $this->between(Client::query()->where('is_walk_in', false), 'created_at', Period::preset('today'))->count(), 'format' => 'count'],
                'month' => ['label' => 'جدد هذا الشهر', 'value' => $this->between(Client::query()->where('is_walk_in', false), 'created_at', Period::preset('month'))->count(), 'format' => 'count'],
            ]];
        }

        return ['values' => [
            'count' => ['label' => 'عملاء جدد', 'value' => $this->between(Client::query()->where('is_walk_in', false), 'created_at', $period)->count(), 'format' => 'count'],
            'all' => ['label' => 'إجمالي العملاء', 'value' => $total, 'format' => 'count'],
        ]];
    }

    protected function contracts(Period $period, Filters $filters, User $user): array
    {
        $rows = $this->between(Contract::query()->visibleTo($user), 'created_at', $period)
            ->select('status', DB::raw('COUNT(*) c'))->groupBy('status')->pluck('c', 'status');

        $values = ['count' => ['label' => 'إجمالي العقود', 'value' => (int) $rows->sum(), 'format' => 'count']];
        foreach (Contract::STATUSES as $key => $label) {
            if ($rows[$key] ?? 0) {
                $values[$key] = ['label' => $label, 'value' => (int) $rows[$key], 'format' => 'count'];
            }
        }

        return ['values' => $values];
    }

    protected function expenses(Period $period, Filters $filters, User $user): array
    {
        $row = $this->between(Expense::query()->posted()->visibleTo($user), 'expense_date', $period)
            ->selectRaw('COUNT(*) c, COALESCE(SUM(amount),0) a')->first();

        return ['values' => [
            'amount' => ['label' => 'إجمالي المصروفات', 'value' => (float) $row->a, 'format' => 'money'],
            'count' => ['label' => 'عدد المصروفات', 'value' => (int) $row->c, 'format' => 'count'],
        ]];
    }

    protected function purchases(Period $period): array
    {
        $row = $this->between(Purchase::query(), 'purchase_date', $period)
            ->selectRaw('COUNT(*) c, COALESCE(SUM(total_amount),0) t, COALESCE(SUM(tax_amount),0) x, COALESCE(SUM(discount_amount),0) d')->first();

        return ['values' => [
            'total' => ['label' => 'إجمالي المشتريات', 'value' => (float) $row->t, 'format' => 'money'],
            'count' => ['label' => 'عدد فواتير المشتريات', 'value' => (int) $row->c, 'format' => 'count'],
            'tax' => ['label' => 'الضريبة', 'value' => (float) $row->x, 'format' => 'money'],
            'discount' => ['label' => 'الخصم', 'value' => (float) $row->d, 'format' => 'money'],
        ]];
    }

    protected function quotations(Period $period): array
    {
        $row = $this->between(Quotation::query(), 'created_at', $period)->selectRaw('COUNT(*) c, COALESCE(SUM(total_amount),0) t')->first();

        return ['values' => [
            'count' => ['label' => 'عدد عروض الأسعار', 'value' => (int) $row->c, 'format' => 'count'],
            'total' => ['label' => 'إجمالي القيمة', 'value' => (float) $row->t, 'format' => 'money'],
        ]];
    }

    protected function stock(): array
    {
        $stocked = fn() => Item::query()->where('is_active', true)->whereIn('type', self::STOCKED_TYPES);
        $low = fn() => $stocked()->where('stock_qty', '>', 0)->where('reorder_point', '>', 0)->whereColumn('stock_qty', '<=', 'reorder_point');

        return [
            'values' => [
                'out' => ['label' => 'أصناف نفدت كميتها', 'value' => $stocked()->where('stock_qty', '<=', 0)->count(), 'format' => 'count'],
                'low' => ['label' => 'أصناف بلغت حد إعادة الطلب', 'value' => $low()->count(), 'format' => 'count'],
                'total' => ['label' => 'إجمالي الأصناف المخزنية', 'value' => $stocked()->count(), 'format' => 'count'],
            ],
            'list' => $low()->orderBy('stock_qty')->limit(5)->get(['name', 'stock_qty'])->map(fn($item) => ['label' => $item->name, 'value' => rtrim(rtrim(number_format((float) $item->stock_qty, 2), '0'), '.') . ' متبقي'])->all(),
            'list_title' => 'أقل الأصناف كمية',
        ];
    }

    protected function units(): array
    {
        $rows = Unit::query()->select('type', DB::raw('COUNT(*) c'))->groupBy('type')->pluck('c', 'type');

        return ['values' => [
            'count' => ['label' => 'إجمالي الوحدات', 'value' => (int) $rows->sum(), 'format' => 'count'],
            'hall' => ['label' => 'القاعات', 'value' => (int) ($rows['hall'] ?? 0), 'format' => 'count'],
            'chalet' => ['label' => 'الشاليهات', 'value' => (int) ($rows['chalet'] ?? 0), 'format' => 'count'],
        ]];
    }

    public function bookingQuery(Period $period, Filters $filters, User $user): Builder
    {
        return $this->between(Booking::query()->visibleTo($user), 'booking_date', $period)
            ->when($filters->unit, fn($q) => $q->where('bookings.unit_id', $filters->unit['id']));
    }

    public function between($query, string $column, Period $period)
    {
        if ($period->from) {
            $query->whereDate($column, '>=', $period->fromDate());
        }
        if ($period->to) {
            $query->whereDate($column, '<=', $period->toDate());
        }

        return $query;
    }

    public function money(float $value): string
    {
        return number_format($value, 2) . ' ' . self::CURRENCY;
    }

    public function format(array $value): string
    {
        return $value['format'] === 'money' ? $this->money((float) $value['value']) : number_format((float) $value['value']);
    }
}
