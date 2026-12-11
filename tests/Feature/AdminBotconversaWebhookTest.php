<?php

namespace Tests\Feature;

use App\Models\BotconversaWebhookSetting;
use App\Models\User;
use App\Services\BotconversaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminBotconversaWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'client', 'guard_name' => 'web']);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        return $user;
    }

    public function test_admin_can_view_fallback_urls_and_save_each_webhook_independently(): void
    {
        config([
            'services.botconversa.webhooks.new_order' => 'https://env.example/order',
            'services.botconversa.webhooks.password_reset' => 'https://env.example/reset',
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.webhooks.index'))
            ->assertOk()->assertSee('https://env.example/order')->assertSee('https://env.example/reset');
        $this->actingAs($admin)->put(route('admin.webhooks.update', 'new_order'), ['url' => 'https://saved.example/order'])
            ->assertRedirect();

        $this->assertSame('https://saved.example/order', BotconversaWebhookSetting::url('new_order'));
        $this->assertSame('https://env.example/reset', BotconversaWebhookSetting::url('password_reset'));
    }

    public function test_admin_test_sends_safe_new_order_payload_and_returns_http_status(): void
    {
        Http::fake(['https://hooks.example/order' => Http::response([], 202)]);
        BotconversaWebhookSetting::create(['key' => 'new_order', 'url' => 'https://hooks.example/order']);

        $this->actingAs($this->admin())->postJson(route('admin.webhooks.test', 'new_order'), ['phone' => '(11) 99999-1234'])
            ->assertOk()->assertJson(['success' => true, 'status' => 202]);

        Http::assertSent(fn ($request) => $request->url() === 'https://hooks.example/order'
            && $request['telefone'] === '5511999991234'
            && $request['codigo_venda'] === 'TESTE'
            && $request['nome_comercio'] === 'Teste de webhook'
            && str_starts_with($request['id_venda'], 'TESTE-'));
    }

    public function test_new_order_notifications_use_the_saved_webhook_url(): void
    {
        Http::fake(['https://saved.example/order' => Http::response([], 200)]);
        BotconversaWebhookSetting::create(['key' => 'new_order', 'url' => 'https://saved.example/order']);

        app(BotconversaService::class)->newOrderNotification('11999991234', 'sale-1', 'A-1', 'Mercado Teste');

        Http::assertSent(fn ($request) => $request->url() === 'https://saved.example/order'
            && $request['telefone'] === '5511999991234'
            && $request['id_venda'] === 'sale-1');
    }

    public function test_admin_test_sends_example_recovery_link_without_creating_reset_token(): void
    {
        Http::fake(['https://hooks.example/reset' => Http::response([], 200)]);
        BotconversaWebhookSetting::create(['key' => 'password_reset', 'url' => 'https://hooks.example/reset']);

        $this->actingAs($this->admin())->postJson(route('admin.webhooks.test', 'password_reset'), ['phone' => '11999991234'])
            ->assertOk()->assertJson(['success' => true, 'status' => 200]);

        Http::assertSent(fn ($request) => $request['telefone'] === '5511999991234'
            && $request['link_recuperacao'] === 'https://example.com/reset-password/EXEMPLO?email=teste@example.com');
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_non_admin_cannot_read_save_or_test_and_invalid_inputs_are_rejected(): void
    {
        $client = User::factory()->create();
        $client->assignRole('client');
        $this->actingAs($client)->get(route('admin.webhooks.index'))->assertForbidden();
        $this->actingAs($client)->put(route('admin.webhooks.update', 'new_order'), ['url' => 'http://hooks.example/order'])->assertForbidden();
        $this->actingAs($client)->postJson(route('admin.webhooks.test', 'new_order'), ['phone' => '11999991234'])->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->from(route('admin.webhooks.index'))
            ->put(route('admin.webhooks.update', 'new_order'), ['url' => 'http://hooks.example/order'])
            ->assertSessionHasErrors('url');
        $this->actingAs($admin)->postJson(route('admin.webhooks.test', 'new_order'), ['phone' => '123'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
    }
}
