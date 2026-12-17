<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HelpBotTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/admin/help-bot/api';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
    }

    private function user(string $slug): User
    {
        return User::factory()->create([
            'role_id' => Role::where('slug', $slug)->firstOrFail()->id,
            'is_active' => true,
            'has_all_units' => true,
        ]);
    }

    public function test_guests_cannot_reach_the_assistant(): void
    {
        $this->getJson(self::API . '/welcome')->assertUnauthorized();
    }

    public function test_welcome_returns_a_greeting_and_starters(): void
    {
        $this->actingAs($this->user('super-admin'))
            ->getJson(self::API . '/welcome?area=admin')
            ->assertOk()
            ->assertJsonStructure(['greeting', 'starters']);
    }

    public function test_a_how_to_question_returns_an_answer_with_steps(): void
    {
        $this->actingAs($this->user('super-admin'))
            ->postJson(self::API . '/ask', ['question' => 'كيف احجز قاعة', 'area' => 'admin'])
            ->assertOk()
            ->assertJsonPath('type', 'answer')
            ->assertJsonStructure(['title', 'points']);
    }

    public function test_a_count_question_is_answered_from_data(): void
    {
        $this->actingAs($this->user('super-admin'))
            ->postJson(self::API . '/ask', ['question' => 'كم عميل عندي', 'area' => 'admin'])
            ->assertOk()
            ->assertJsonPath('type', 'data');
    }

    public function test_the_assistant_can_add_a_client_through_chat(): void
    {
        $this->actingAs($this->user('super-admin'));

        $answer = $this->postJson(self::API . '/ask', ['question' => 'اضف عميل اسمه خالد العتيبي جواله 0501234567', 'area' => 'admin'])
            ->assertOk()
            ->assertJsonPath('type', 'action')
            ->json();

        $answer = $this->reply($answer, 'القاعات', 'hall');

        $this->assertNotEmpty($answer['buttons'] ?? []);
        $confirm = collect($answer['buttons'])->firstWhere('value', '__confirm');
        $this->assertNotNull($confirm);

        $done = $this->reply($answer, $confirm['label'], '__confirm');

        $this->assertSame('تمت إضافة العميل بنجاح', $done['title']);
        $this->assertSame(1, Client::where('mobile', 'like', '%501234567')->count());
    }

    public function test_the_assistant_flow_can_be_cancelled_without_saving(): void
    {
        $this->actingAs($this->user('super-admin'));

        $answer = $this->postJson(self::API . '/ask', ['question' => 'اضف عميل اسمه سعد', 'area' => 'admin'])->json();
        $this->reply($answer, 'إلغاء', '__cancel');

        $this->assertSame(0, Client::count());
    }

    private function reply(array $answer, string $label, string $value): array
    {
        return $this->postJson(self::API . '/ask', [
            'question' => $label,
            'value' => $value,
            'action' => $answer['action'],
            'area' => 'admin',
        ])->assertOk()->json();
    }

    public function test_the_admin_page_is_closed_to_users_without_settings_permission(): void
    {
        $this->actingAs($this->user('accountant'))->get('/admin/help-bot')->assertForbidden();
    }

    public function test_the_admin_page_opens_for_the_super_admin(): void
    {
        $this->actingAs($this->user('super-admin'))
            ->get('/admin/help-bot')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/help-bot/Index'));
    }
}
