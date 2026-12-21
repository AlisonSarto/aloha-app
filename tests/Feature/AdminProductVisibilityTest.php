<?php

namespace Tests\Feature;

use App\Models\ProductVisibility;
use App\Models\Client;
use App\Models\PriceTable;
use App\Models\PriceTableRange;
use App\Models\Store;
use App\Models\User;
use App\Services\GestaoClickService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProductVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'client', 'guard_name' => 'web']);
    }

    public function test_admin_can_save_product_visibility_and_it_is_shown_after_reload(): void
    {
        $this->mock(GestaoClickService::class, function ($mock) {
            $mock->shouldReceive('getProductCatalog')->times(3)->andReturn([
                ['id' => 'product-visible', 'nome' => 'Coco'],
                ['id' => 'product-hidden', 'nome' => 'Morango'],
            ]);
        });

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get(route('admin.products.index'))
            ->assertOk()->assertSee('Coco')->assertSee('Morango');
        $this->actingAs($admin)->put(route('admin.products.update'), [
            'visible_products' => ['product-visible'],
        ])->assertRedirect();

        $this->assertDatabaseHas('product_visibility', ['product_id' => 'product-visible', 'is_visible' => true]);
        $this->assertDatabaseHas('product_visibility', ['product_id' => 'product-hidden', 'is_visible' => false]);

        $this->actingAs($admin)->get(route('admin.products.index'))
            ->assertOk()->assertSee('product-visible')->assertSee('product-hidden');
    }

    public function test_admin_cannot_save_product_ids_outside_the_catalog(): void
    {
        $this->mock(GestaoClickService::class, function ($mock) {
            $mock->shouldReceive('getProductCatalog')->once()->andReturn([
                ['id' => 'known-product', 'nome' => 'Coco'],
            ]);
        });
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->from(route('admin.products.index'))
            ->put(route('admin.products.update'), ['visible_products' => ['unknown-product']])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHasErrors('visible_products');

        $this->assertDatabaseCount('product_visibility', 0);
    }

    public function test_hidden_products_are_omitted_from_order_creation_and_rejected_on_submission(): void
    {
        $this->mock(GestaoClickService::class, function ($mock) {
            $mock->shouldReceive('getProducts')->twice()->andReturn([
                ['id' => 'product-visible', 'nome' => 'COCO 50 unidades'],
                ['id' => 'product-hidden', 'nome' => 'MORANGO 50 unidades'],
            ]);
            $mock->shouldReceive('getRecebimentos')->once()->andReturn([]);
            $mock->shouldNotReceive('createOrder');
        });
        ProductVisibility::create(['product_id' => 'product-hidden', 'is_visible' => false]);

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

        $this->actingAs($user)->get(route('client.orders.create'))
            ->assertOk()->assertSee('COCO 50 unidades')->assertDontSee('MORANGO 50 unidades');

        $this->actingAs($user)->postJson(route('client.orders.store'), [
            'flavors' => [['id' => 'product-hidden', 'qty' => 1]],
            'delivery_type' => 'pickup',
            'delivery_date' => now()->addDay()->toDateString(),
            'payment' => 'pix',
        ])->assertUnprocessable()
            ->assertJson(['message' => 'Um ou mais produtos não estão disponíveis para pedido.']);
    }
}
