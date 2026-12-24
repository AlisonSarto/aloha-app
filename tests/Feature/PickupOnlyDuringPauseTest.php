<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DeliveryConfig;
use App\Models\PriceTable;
use App\Models\PriceTableRange;
use App\Models\Store;
use App\Models\User;
use App\Services\GestaoClickService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PickupOnlyDuringPauseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'client', 'guard_name' => 'web']);
    }

    public function test_admin_can_enable_pickup_only_and_paused_clients_cannot_submit_delivery_orders(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->put(route('admin.delivery-config.update'), [
            'delivery_days' => [0, 1, 2, 3, 4, 5],
            'lead_days' => 1,
            'late_direction' => 'after',
            'manual_pause' => '1',
            'pickup_only_during_pause' => '1',
            'pause_message' => 'Entregas pausadas.',
        ])->assertRedirect();

        $this->assertDatabaseHas('delivery_configs', [
            'manual_pause' => true,
            'pickup_only_during_pause' => true,
        ]);

        $this->mock(GestaoClickService::class, function ($mock) {
            $mock->shouldReceive('getProducts')->twice()->andReturn([
                ['id' => 'pickup-product', 'nome' => 'Coco 50 unidades'],
            ]);
            $mock->shouldReceive('createOrder')->once()
                ->withArgs(fn ($storeId, $data) => $storeId === 'test-store' && $data['tipo_entrega'] === 'retirada')
                ->andReturn(['data' => ['id' => 'pickup-order', 'numero' => 'P123', 'valor_total' => 50]]);
        });

        $user = User::factory()->create();
        $user->assignRole('client');
        $client = Client::factory()->create(['user_id' => $user->id]);
        $priceTable = PriceTable::create(['name' => 'Default', 'is_default' => true]);
        PriceTableRange::create([
            'price_table_id' => $priceTable->id,
            'min_quantity' => 1,
            'max_quantity' => null,
            'unit_price' => 1,
        ]);
        $store = Store::factory()->create([
            'gestao_click_id' => 'test-store',
            'price_table_id' => $priceTable->id,
        ]);
        $client->stores()->attach($store);

        $this->actingAs($user)->withSession(['store_id' => $store->id])
            ->get(route('client.orders.create'))
            ->assertOk()
            ->assertSee('Estamos sem entregas no momento')
            ->assertSee('Pedido somente para retirada')
            ->assertSee('pickup-confirmed')
            ->assertSee('pickup-confirm-button')
            ->assertSee('display: none', false);

        $this->withSession(['store_id' => $store->id])->postJson(route('client.orders.store'), [
            'flavors' => [['id' => 'pickup-product', 'qty' => 1]],
            'delivery_type' => 'delivery',
            'delivery_date' => now()->addDay()->toDateString(),
            'payment' => 'pix',
        ])->assertUnprocessable()
            ->assertJson(['message' => 'Durante a pausa, os pedidos estão disponíveis somente para retirada.']);

        $this->withSession(['store_id' => $store->id])->postJson(route('client.orders.store'), [
            'flavors' => [['id' => 'pickup-product', 'qty' => 1]],
            'delivery_type' => 'pickup',
            'delivery_date' => now()->addDay()->toDateString(),
            'payment' => 'pix',
        ])->assertUnprocessable()
            ->assertJson(['message' => 'Confirme que fará a retirada antes de continuar.']);

        $this->withSession(['store_id' => $store->id])->postJson(route('client.orders.store'), [
            'flavors' => [['id' => 'pickup-product', 'qty' => 1]],
            'delivery_type' => 'pickup',
            'pickup_confirmed' => true,
            'delivery_date' => now()->addDay()->toDateString(),
            'payment' => 'pix',
        ])->assertOk()->assertJson(['success' => true, 'order_id' => 'pickup-order']);

        $this->assertTrue(DeliveryConfig::current()->allowsPickupOnlyOrders());
    }

    public function test_paused_order_creation_remains_blocked_when_pickup_only_is_disabled(): void
    {
        DeliveryConfig::current()->update([
            'manual_pause' => true,
            'pickup_only_during_pause' => false,
            'pause_message' => 'Pedidos pausados.',
        ]);

        $this->mock(GestaoClickService::class, fn ($mock) => $mock->shouldNotReceive('getProducts'));
        $user = User::factory()->create();
        $user->assignRole('client');
        $client = Client::factory()->create(['user_id' => $user->id]);
        $store = Store::factory()->create(['gestao_click_id' => 'test-store']);
        $client->stores()->attach($store);

        $this->actingAs($user)->withSession(['store_id' => $store->id])
            ->get(route('client.orders.create'))
            ->assertOk()->assertSee('Não estamos recebendo pedidos agora');

        $this->withSession(['store_id' => $store->id])->postJson(route('client.orders.store'), [])
            ->assertStatus(423)
            ->assertJson(['ordering_paused' => true]);
    }
}
