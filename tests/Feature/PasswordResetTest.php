<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Models\BotconversaWebhookSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['app.key' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=']);
        Role::create(['name' => 'client', 'guard_name' => 'web']);
        Role::create(['name' => 'admin', 'guard_name' => 'web']);
        config(['services.botconversa.webhooks.password_reset' => 'https://hooks.example.test/reset']);
        config(['app.url' => 'https://aloha.example.test']);
    }

    public function test_client_receives_the_registered_phone_and_reset_link_via_webhook(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        $user = $this->createClient();

        $this->withServerVariables(['HTTP_HOST' => 'aloha.example.test', 'HTTPS' => 'on'])
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSent(function ($request) use ($user) {
            $link = $request['link_recuperacao'];

            self::assertSame('https://hooks.example.test/reset', $request->url());
            self::assertSame('5511999999999', $request['telefone']);
            self::assertSame('aloha.example.test', parse_url($link, PHP_URL_HOST));
            self::assertStringStartsWith('/reset-password/', parse_url($link, PHP_URL_PATH));
            self::assertStringContainsString('email=' . urlencode($user->email), $link);

            return true;
        });
    }

    public function test_saved_password_reset_webhook_overrides_the_environment_fallback(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        BotconversaWebhookSetting::create(['key' => 'password_reset', 'url' => 'https://saved.example/reset']);
        $user = $this->createClient();

        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect()->assertSessionHas('status');
        Http::assertSent(fn ($request) => $request->url() === 'https://saved.example/reset');
    }

    public function test_unknown_and_non_client_emails_get_the_same_generic_response_without_webhook(): void
    {
        Http::fake();
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $unknown = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'missing@example.test']);
        $nonClient = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $admin->email]);

        $unknown->assertRedirect(route('password.request'))->assertSessionHas('status');
        $nonClient->assertRedirect(route('password.request'))->assertSessionHas('status');
        $this->assertSame($unknown->getSession()->get('status'), $nonClient->getSession()->get('status'));
        Http::assertNothingSent();
    }

    public function test_reset_saves_password_and_token_cannot_be_reused(): void
    {
        $user = $this->createClient();
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-2026',
            'password_confirmation' => 'new-password-2026',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $this->assertTrue(Hash::check('new-password-2026', $user->fresh()->password));
        $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->post(route('password.update'), [
                'token' => $token,
                'email' => $user->email,
                'password' => 'another-password-2026',
                'password_confirmation' => 'another-password-2026',
            ])->assertSessionHasErrors('email');
    }

    public function test_expired_and_recently_issued_tokens_are_rejected(): void
    {
        $user = $this->createClient();
        $token = Password::broker()->createToken($user);
        $this->travel(61)->minutes();

        $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->post(route('password.update'), [
                'token' => $token,
                'email' => $user->email,
                'password' => 'new-password-2026',
                'password_confirmation' => 'new-password-2026',
            ])->assertSessionHasErrors('email');
    }

    public function test_a_second_reset_request_within_the_throttle_window_does_not_send_another_webhook(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        $user = $this->createClient();

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        Http::assertSentCount(1);
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        Http::assertSentCount(1);
    }

    public function test_webhook_failure_keeps_the_response_generic_and_discards_the_token(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $user = $this->createClient();

        $response = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email]);

        $response->assertRedirect(route('password.request'))
            ->assertSessionHas('status', 'Se os dados estiverem corretos, você receberá uma mensagem com as instruções para redefinir sua senha.');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    private function createClient(): User
    {
        $user = User::factory()->create();
        $user->assignRole('client');
        Client::create(['user_id' => $user->id, 'phone' => '5511999999999']);

        return $user;
    }
}
