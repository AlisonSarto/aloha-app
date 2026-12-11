<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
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

            $webhook = \App\Models\BotconversaWebhookSetting::url('password_reset');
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

    public function sendPhoneRecovery(Request $request)
    {
        $validated = $request->validate(['phone' => ['required', 'string', 'max:30']]);
        $digits = preg_replace('/\\D+/', '', $validated['phone']);
        $rateKey = 'account-recovery:' . hash('sha256', $digits);
        $allowed = Cache::add($rateKey, true, now()->addMinutes(15));

        if ($allowed && strlen($digits) >= 10) {
            $user = User::query()
                ->whereHas('roles', fn ($query) => $query->where('name', 'client'))
                ->whereDoesntHave('roles', fn ($query) => $query->where('name', '<>', 'client'))
                ->whereHas('client', fn ($query) => $query->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', ''), '(', '') = ?", [$digits]))
                ->with('client')->first();

            if ($user && $user->client) {
                $token = Str::random(64);
                DB::table('account_recovery_tokens')->updateOrInsert(
                    ['user_id' => $user->id],
                    ['token_hash' => hash('sha256', $token), 'created_at' => now()]
                );
                $webhook = \\App\\Models\\BotconversaWebhookSetting::url('password_reset');
                if ($webhook) {
                    try {
                        $link = rtrim((string) config('app.url'), '/') . route('account-recovery.form', ['token' => $token], false);
                        $response = Http::timeout(10)->post($webhook, [
                            'telefone' => preg_replace('/\\D+/', '', $user->client->phone),
                            'link_recuperacao' => $link,
                        ]);
                        if (!$response->successful()) {
                            DB::table('account_recovery_tokens')->where('user_id', $user->id)->delete();
                        }
                    } catch (\\Throwable) {
                        DB::table('account_recovery_tokens')->where('user_id', $user->id)->delete();
                    }
                } else {
                    DB::table('account_recovery_tokens')->where('user_id', $user->id)->delete();
                }
            }
        }

        return back()->with('status', 'Se o telefone estiver cadastrado, você receberá uma mensagem com as instruções para recuperar sua conta.');
    }

    public function accountRecoveryForm(string $token)
    {
        $record = DB::table('account_recovery_tokens')->where('token_hash', hash('sha256', $token))->first();
        $valid = $record && now()->diffInMinutes($record->created_at) <= 30 && User::query()
            ->whereKey($record->user_id)->whereHas('roles', fn ($query) => $query->where('name', 'client'))
            ->whereDoesntHave('roles', fn ($query) => $query->where('name', '<>', 'client'))->whereHas('client')->exists();
        abort_unless($valid, 404);
        return view('auth.recover-account', ['token' => $token]);
    }

    public function recoverAccount(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'email_confirmation' => ['required', 'same:email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], ['email.unique' => 'Este e-mail já está sendo usado.', 'email.email' => 'Informe um e-mail válido.']);

        $updated = DB::transaction(function () use ($validated) {
            $record = DB::table('account_recovery_tokens')->where('token_hash', hash('sha256', $validated['token']))->lockForUpdate()->first();
            if (!$record || now()->diffInMinutes($record->created_at) > 30) return false;
            $user = User::query()->whereKey($record->user_id)->whereHas('roles', fn ($query) => $query->where('name', 'client'))
                ->whereDoesntHave('roles', fn ($query) => $query->where('name', '<>', 'client'))
                ->whereHas('client')->lockForUpdate()->first();
            if (!$user || User::query()->where('email', $validated['email'])->whereKeyNot($user->id)->exists()) return false;
            $user->forceFill(['email' => $validated['email'], 'password' => Hash::make($validated['password']), 'email_verified_at' => null])->save();
            DB::table('account_recovery_tokens')->where('user_id', $user->id)->delete();
            return true;
        });

        if (!$updated) return back()->withErrors(['token' => 'Este link expirou ou já foi utilizado. Solicite um novo link.']);
        return redirect()->route('login')->with('status', 'E-mail e senha atualizados. Faça login com seus novos dados.');
    }

}
