<?php

namespace Tests\Feature;

use App\Models\ProductVisibility;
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
}
