<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
        Role::firstOrCreate(['name' => 'client', 'guard_name' => 'web']);
    }

    public function test_valid_credentials_redirect_to_the_originally_requested_page(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);
        $intendedUrl = '/client/orders/create';

        $this->withSession(['url.intended' => $intendedUrl])
            ->post(route('login'), [
                'email' => $user->email,
                'password' => 'correct-password',
            ])
            ->assertRedirect($intendedUrl);

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_credentials_return_to_login_with_the_existing_error_message(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);

        $this->from(route('login'))
            ->post(route('login'), [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['error' => 'Credenciais inválidas']);

        $this->assertGuest();
    }
}
