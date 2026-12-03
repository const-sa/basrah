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

    public function test_chalet_bookings_are_left_out_of_the_hall_dashboard(): void
    {
        $this->book(Unit::where('type', 'chalet')->firstOrFail());

        $this->actingAs($this->user('super-admin'))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('counts.today', 0)->has('today', 0));
    }

    public function test_picking_a_hall_narrows_every_figure_to_it(): void
    {
        [$first, $second] = [$this->hall(), $this->hall(1)];

        $this->book($first);
        $this->book($second);
        $this->book($second, 2);

        $this->actingAs($this->user('super-admin'))
            ->get('/admin?unit_id='.$second->id)
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('hallId', $second->id)
                ->where('counts.today', 1)
                ->where('counts.deposit_paid', 2)
                ->has('today', 1)
                ->where('today.0.unit', $second->name)
                ->where('charts.split.by', 'event_type'),
            );
    }

    public function test_company_wide_blocks_hide_while_a_hall_is_picked(): void
    {
        $owner = $this->user('super-admin');

        $this->actingAs($owner)
            ->get('/admin')
            ->assertInertia(fn ($p) => $p->where('canSee.pos', true)->whereNot('pos', null)->whereNot('finance', null));

        $this->actingAs($owner)
            ->get('/admin?unit_id='.$this->hall()->id)
            ->assertInertia(fn ($p) => $p
                ->where('canSee.pos', false)
                ->where('pos', null)
                ->where('finance', null)
                ->where('hr', null)
                ->where('profitability', []),
            );
    }

    public function test_the_hall_list_offers_only_halls(): void
    {
        $halls = Unit::where('type', 'hall')->where('is_active', true)->count();

        $this->actingAs($this->user('super-admin'))
            ->get('/admin')
            ->assertInertia(fn ($p) => $p->has('halls', $halls)->where('hallId', null)->where('charts.split.by', 'hall'));
    }

    public function test_a_hall_outside_the_users_scope_is_ignored(): void
    {
        [$mine, $other] = [$this->hall(), $this->hall(1)];

        $supervisor = $this->user('unit-supervisor', allUnits: false);
        $supervisor->units()->sync([$mine->id]);

        $this->book($mine);
        $this->book($other);

        $this->actingAs($supervisor)
            ->get('/admin?unit_id='.$other->id)
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('hallId', null)
                ->has('halls', 1)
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

    public function test_pos_metrics_reflect_actual_sales(): void
    {
        $cashier = $this->user('cashier');
        $part = Item::where('code', 'SPR-001')->firstOrFail();

        app(SalesService::class)->checkout([
            'lines' => [['item_id' => $part->id, 'quantity' => 10]],
            'payment_method_id' => $this->paymentMethodId('cash'),
        ], $cashier->id);

        $this->actingAs($cashier)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('pos.today_count', 1)
                ->where('pos.today_total', 747.5),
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

    public function test_cashier_sees_pos_metrics_but_not_accounting_or_bookings(): void
    {
        $this->actingAs($this->user('cashier'))
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('canSee.pos', true)
                ->where('canSee.bookings', false)
                ->where('canSee.accounting', false)
                ->where('counts', null)
                ->where('amounts', null)
                ->where('charts', null)
                ->has('halls', 0)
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
