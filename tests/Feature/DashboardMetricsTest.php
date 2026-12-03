<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Item;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\BookingService;
use App\Services\InventoryService;
use App\Services\SalesService;
use Database\Seeders\AccountsSeeder;
use Database\Seeders\BookingSetupSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DepartmentsSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\UnitsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * مؤشرات لوحة التحكم مع بيانات فعلية، ومحكومة بالصلاحيات والنطاق وفلتر القاعة.
 */
class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // مبالغ هذا الاختبار شاملة للضريبة، فالمنشأة فيه مسجَّلة.
        $this->registerForVat();

        Queue::fake();
        $this->seed([RolesSeeder::class, DepartmentsSeeder::class, UnitsSeeder::class, BookingSetupSeeder::class, AccountsSeeder::class, CatalogSeeder::class]);
    }

    private function user(string $slug, bool $allUnits = true): User
    {
        return User::factory()->create([
            'role_id' => Role::where('slug', $slug)->value('id'),
            'is_active' => true,
            'has_all_units' => $allUnits,
        ]);
    }

    private function userWith(array $permissions): User
    {
        $role = Role::create(['name' => 'دور اختبار', 'slug' => 'test-'.uniqid(), 'permissions' => $permissions]);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true, 'has_all_units' => true]);
    }

    private function hall(int $nth = 0): Unit
    {
        return Unit::where('type', 'hall')->orderBy('id')->skip($nth)->firstOrFail();
    }

    private function book(Unit $unit, int $inDays = 0): Booking
    {
        return app(BookingService::class)->create([
            'unit_id' => $unit->id, 'scope' => 'whole',
            'booking_date' => now()->addDays($inDays)->toDateString(), 'period' => 'full_day', 'status' => 'deposit_paid',
        ]);
    }

    public function test_counts_and_today_schedule_reflect_hall_bookings(): void
    {
        $this->book($this->hall());
        $this->book($this->hall(1), 1);
        $this->book($this->hall(), 5);

        $this->actingAs($this->user('super-admin'))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('today', 1)
                ->where('counts.today', 1)
                ->where('counts.tomorrow', 1)
                ->where('counts.deposit_paid', 3)
                ->where('counts.paid_in_full', 0)
                ->where('counts.upcoming', 3)
                ->where('counts.finished', 0),
            );
    }

    public function test_a_booking_dated_before_today_counts_as_finished(): void
    {
        $booking = $this->book($this->hall(), 1);

        // Booking in the past is refused, so the date is moved after the fact.
        $booking->updateQuietly(['booking_date' => now()->subDays(3)->toDateString()]);

        $this->actingAs($this->user('super-admin'))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('counts.finished', 1)->where('counts.upcoming', 0));
    }

    public function test_the_halls_view_leaves_chalet_bookings_out(): void
    {
        $this->book(Unit::where('type', 'chalet')->firstOrFail());

        $this->actingAs($this->user('super-admin'))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('activity', 'halls')->where('counts.today', 0)->has('today', 0));
    }

    public function test_the_chalets_view_counts_chalet_bookings_only(): void
    {
        $chalet = Unit::where('type', 'chalet')->orderBy('id')->firstOrFail();

        $this->book($chalet);
        $this->book($this->hall());

        $this->actingAs($this->user('super-admin'))
            ->get('/admin?activity=chalets')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('activity', 'chalets')
                ->where('counts.today', 1)
                ->where('today.0.unit', $chalet->name)
                ->where('charts.split.by', 'unit'),
            );

        // One chalet has no event types, so its share splits by status.
        $this->actingAs($this->user('super-admin'))
            ->get('/admin?activity=chalets&unit_id='.$chalet->id)
            ->assertInertia(fn ($p) => $p->where('unitId', $chalet->id)->where('charts.split.by', 'status'));
    }

    public function test_picking_a_hall_narrows_every_figure_to_it(): void
    {
        [$first, $second] = [$this->hall(), $this->hall(1)];

        $this->book($first);
        $this->book($second);
        $this->book($second, 2);

        $this->actingAs($this->user('super-admin'))
            ->get('/admin?activity=halls&unit_id='.$second->id)
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('unitId', $second->id)
                ->where('counts.today', 1)
                ->where('counts.deposit_paid', 2)
                ->has('today', 1)
                ->where('today.0.unit', $second->name)
                ->where('charts.split.by', 'event_type'),
            );
    }

    public function test_a_unit_of_another_activity_is_ignored(): void
    {
        $chalet = Unit::where('type', 'chalet')->firstOrFail();

        $this->actingAs($this->user('super-admin'))
            ->get('/admin?activity=halls&unit_id='.$chalet->id)
            ->assertInertia(fn ($p) => $p->where('activity', 'halls')->where('unitId', null));
    }

    public function test_company_wide_blocks_show_on_the_default_view_only(): void
    {
        $owner = $this->user('super-admin');

        $this->actingAs($owner)
            ->get('/admin')
            ->assertInertia(fn ($p) => $p->where('canSee.pos', true)->whereNot('pos', null)->whereNot('finance', null));

        foreach (['/admin?activity=halls&unit_id='.$this->hall()->id, '/admin?activity=chalets', '/admin?activity=pools'] as $url) {
            $this->actingAs($owner)
                ->get($url)
                ->assertInertia(fn ($p) => $p
                    ->where('canSee.pos', false)
                    ->where('pos', null)
                    ->where('finance', null)
                    ->where('hr', null)
                    ->where('profitability', []),
                );
        }
    }

    public function test_the_filter_offers_halls_chalets_and_pools(): void
    {
        $halls = Unit::where('type', 'hall')->where('is_active', true)->count();
        $chalets = Unit::where('type', 'chalet')->where('is_active', true)->count();

        $this->actingAs($this->user('super-admin'))
            ->get('/admin')
            ->assertInertia(fn ($p) => $p
                ->has('filter.halls', $halls)
                ->has('filter.chalets', $chalets)
                ->where('filter.pools', true)
                ->where('activity', 'halls')
                ->where('unitId', null)
                ->where('charts.split.by', 'unit'),
            );
    }

    public function test_an_activity_the_user_cannot_see_falls_back_to_the_default(): void
    {
        $this->actingAs($this->userWith(['dashboard.view', 'hall_bookings.view']))
            ->get('/admin?activity=pools')
            ->assertInertia(fn ($p) => $p
                ->where('activity', 'halls')
                ->where('pools', null)
                ->where('filter.pools', false)
                ->where('filter.chalets', null),
            );
    }

    public function test_a_hall_outside_the_users_scope_is_ignored(): void
    {
        [$mine, $other] = [$this->hall(), $this->hall(1)];

        $supervisor = $this->user('unit-supervisor', allUnits: false);
        $supervisor->units()->sync([$mine->id]);

        $this->book($mine);
        $this->book($other);

        $this->actingAs($supervisor)
            ->get('/admin?activity=halls&unit_id='.$other->id)
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('unitId', null)
                ->has('filter.halls', 1)
                ->where('counts.today', 1)
                ->has('today', 1),
            );
    }

    /**
     * Money follows hall_bookings.totals, like the bookings list footer.
     */
    public function test_amounts_need_the_totals_permission(): void
    {
        $this->book($this->hall());

        $this->actingAs($this->userWith(['dashboard.view', 'hall_bookings.view']))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('canSee.totals', false)
                ->where('amounts', null)
                ->where('counts.today', 1)
                ->where('charts.monthly.metric', 'bookings'),
            );

        $this->actingAs($this->userWith(['dashboard.view', 'hall_bookings.view', 'hall_bookings.totals']))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('canSee.totals', true)->has('amounts.total')->where('charts.monthly.metric', 'collected'));
    }

    public function test_paid_and_monthly_revenue_subtract_refunds(): void
    {
        $owner = $this->user('super-admin');
        $service = app(BookingService::class);
        $booking = $this->book($this->hall(), 1);

        $service->recordPayment($booking, [
            'type' => 'deposit', 'payment_method_id' => $this->paymentMethodId(),
            'amount' => 500, 'paid_on' => now()->toDateString(),
        ], $owner->id);

        $service->recordPayment($booking->fresh(), [
            'type' => 'refund', 'payment_method_id' => $this->paymentMethodId(),
            'amount' => 200, 'paid_on' => now()->toDateString(),
        ], $owner->id);

        $total = (float) $booking->fresh()->total_amount;

        $this->actingAs($owner)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('amounts.paid', 300)
                ->where('amounts.total', round($total, 2))
                ->where('amounts.remaining', round($total - 300, 2))
                ->where('charts.monthly.rows.'.(now()->month - 1).'.value', 300),
            );
    }

    public function test_money_kept_from_a_cancelled_booking_is_reported(): void
    {
        $owner = $this->user('super-admin');
        $service = app(BookingService::class);
        $booking = $this->book($this->hall(), 1);

        $service->recordPayment($booking, [
            'type' => 'deposit', 'payment_method_id' => $this->paymentMethodId(),
            'amount' => 250, 'paid_on' => now()->toDateString(),
        ], $owner->id);

        $service->cancel($booking->fresh(), 'ظرف طارئ');

        $this->actingAs($owner)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('counts.cancelled', 1)
                ->where('counts.deposit_paid', 0)
                ->where('amounts.kept_from_cancelled', 250)
                ->where('amounts.total', 0),
            );
    }

    public function test_weekly_chart_has_seven_days_starting_saturday(): void
    {
        $this->book($this->hall());

        $response = $this->actingAs($this->user('super-admin'))->get('/admin')->assertOk();
        $weekly = $response->viewData('page')['props']['charts']['weekly'];

        $this->assertCount(7, $weekly);
        $this->assertSame('السبت', $weekly[0]['label']);
        $this->assertSame(now()->startOfWeek(\Carbon\Carbon::SATURDAY)->toDateString(), $weekly[0]['date']);

        $todayRow = collect($weekly)->firstWhere('date', now()->toDateString());
        $this->assertSame(1, $todayRow['value']);
    }

    public function test_pos_block_reflects_actual_sales(): void
    {
        $owner = $this->user('super-admin');
        $part = Item::where('code', 'SPR-001')->firstOrFail();

        app(SalesService::class)->checkout([
            'lines' => [['item_id' => $part->id, 'quantity' => 10]],
            'payment_method_id' => $this->paymentMethodId('cash'),
        ], $owner->id);

        $this->actingAs($owner)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('pos.today_count', 1)
                ->where('pos.today_total', 747.5),
            );
    }

    public function test_the_pools_view_reads_its_own_sales(): void
    {
        $cashier = $this->user('cashier');
        $part = Item::where('code', 'SPR-001')->firstOrFail();

        app(SalesService::class)->checkout([
            'lines' => [['item_id' => $part->id, 'quantity' => 10]],
            'payment_method_id' => $this->paymentMethodId('cash'),
        ], $cashier->id);

        // The cashier sees no bookings, so the pools are their default view.
        $this->actingAs($cashier)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('activity', 'pools')
                ->where('pools.sales.today_count', 1)
                ->where('pools.sales.today_total', 747.5)
                ->where('pools.sales.month_net', 747.5)
                ->has('pools.charts.weekly', 7)
                ->has('pools.charts.monthly', 12),
            );
    }

    public function test_pools_contracts_and_books_follow_their_permissions(): void
    {
        $this->actingAs($this->user('cashier'))
            ->get('/admin?activity=pools')
            ->assertInertia(fn ($p) => $p
                ->where('pools.canSee.contracts', false)
                ->where('pools.contracts', null)
                ->where('pools.charts.contracts', null)
                ->where('pools.finance', null),
            );

        $this->actingAs($this->user('super-admin'))
            ->get('/admin?activity=pools')
            ->assertInertia(fn ($p) => $p
                ->where('pools.contracts.open', 0)
                ->has('pools.charts.contracts', 4)
                ->has('pools.finance.profit'),
            );
    }

    public function test_low_stock_alert_appears_when_an_item_drops(): void
    {
        $owner = $this->user('super-admin');
        $pump = Item::where('code', 'PMP-001')->firstOrFail();

        app(InventoryService::class)->adjust($pump, 2, $owner->id);

        $response = $this->actingAs($owner)->get('/admin')->assertOk();
        $alerts = $response->viewData('page')['props']['alerts'];

        $this->assertNotEmpty(array_filter($alerts, fn ($a) => str_contains($a['text'], 'حد إعادة الطلب')));
    }

    public function test_cashier_sees_pools_sales_but_not_accounting_or_bookings(): void
    {
        $this->actingAs($this->user('cashier'))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('canSee.bookings', false)
                ->where('canSee.accounting', false)
                ->where('counts', null)
                ->where('amounts', null)
                ->where('charts', null)
                ->where('filter.halls', null)
                ->where('filter.chalets', null)
                ->whereNot('pools.sales', null)
                ->where('profitability', []),
            );
    }

    /**
     * أرقام الدفاتر محكومة بصلاحياتها كبقية اللوحة.
     */
    public function test_finance_block_is_hidden_without_permission(): void
    {
        $this->actingAs($this->user('cashier'))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('finance', null));

        // اللوحة نفسها تحتاج صلاحيتها، وما وراءها من أرقام يحتاج صلاحياته.
        $this->actingAs($this->userWith(['dashboard.view']))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('finance', null)->where('counts', null));
    }
}
