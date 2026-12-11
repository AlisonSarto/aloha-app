<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

class PasswordResetController extends Controller
{
    private const GENERIC_MESSAGE = 'Se os dados estiverem corretos, você receberá uma mensagem com as instruções para redefinir sua senha.';

    public function requestForm()
    {
        return view('auth.forgot-password');
    }

    public function resetForm(string $token, Request $request)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function sendLink(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $user = User::query()
            ->where('email', $validated['email'])
            ->whereHas('roles', fn ($query) => $query->where('name', 'client'))
            ->whereHas('client', fn ($query) => $query->whereNotNull('phone')->where('phone', '<>', ''))
            ->with('client')
            ->first();

        if (!$user) {
            return back()->with('status', self::GENERIC_MESSAGE);
        }

        $broker = Password::broker();
        $broker->sendResetLink(['email' => $user->email], function (User $resetUser, string $token) use ($broker) {
            $client = $resetUser->client;
            if (!$resetUser->hasRole('client') || !$client?->phone) {
                $broker->deleteToken($resetUser);
                return Password::INVALID_USER;
            }

            $webhook = \\App\\Models\\BotconversaWebhookSetting::url('password_reset');
            if (!$webhook) {
                $broker->deleteToken($resetUser);
                return Password::RESET_LINK_SENT;
            }

            $resetPath = route('password.reset', ['token' => $token, 'email' => $resetUser->email], false);
            $link = rtrim((string) config('app.url'), '/') . $resetPath;

            try {
                $response = Http::timeout(10)->post($webhook, [
                    'telefone' => $client->phone,
                    'link_recuperacao' => $link,
                ]);

                if (!$response->successful()) {
                    $broker->deleteToken($resetUser);
                }
            } catch (\Throwable) {
                $broker->deleteToken($resetUser);
            }

            return Password::RESET_LINK_SENT;
        });

        return back()->with('status', self::GENERIC_MESSAGE);
    }

    public function reset(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $eligibleClient = User::query()
            ->where('email', $validated['email'])
            ->whereHas('roles', fn ($query) => $query->where('name', 'client'))
            ->whereHas('client')
            ->exists();

        if (!$eligibleClient) {
            return back()->withErrors([
                'email' => 'Não foi possível redefinir sua senha. Solicite um novo link e tente novamente.',
            ]);
        }

        $status = Password::broker()->reset(
            $validated,
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->save();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'Sua senha foi redefinida. Faça login com a nova senha.');
        }

        return back()->withErrors([
            'email' => 'Não foi possível redefinir sua senha. Solicite um novo link e tente novamente.',
        ]);
    }
}
