@extends('layouts.auth')

@section('head')
    <title>Recuperar conta - Aloha App</title>
@endsection

@section('content')
    <div class="flex min-h-screen flex-col justify-center bg-gradient-to-b from-green-50 to-white px-6 py-12">
        <div class="mx-auto w-full max-w-sm">
            <img src="{{ asset('favicon.ico') }}" alt="Aloha App logo" class="mx-auto mb-4 h-16 w-auto" />
            <h1 class="text-center text-2xl font-bold tracking-tight text-gray-900">Recupere sua conta</h1>
            <p class="mt-2 text-center text-sm text-gray-600">Informe seu novo e-mail e escolha uma senha com pelo menos 8 caracteres.</p>
        </div>
        <div class="mx-auto mt-8 w-full max-w-sm">
            <form action="{{ route('account-recovery.update') }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}" />
                <div><label for="email" class="mb-1 block text-sm font-medium text-gray-700">Novo e-mail</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="block w-full rounded-lg border border-gray-300 px-4 py-3" />@error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <div><label for="email_confirmation" class="mb-1 block text-sm font-medium text-gray-700">Confirme o novo e-mail</label><input id="email_confirmation" name="email_confirmation" type="email" required autocomplete="email" class="block w-full rounded-lg border border-gray-300 px-4 py-3" />@error('email_confirmation')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <div><label for="password" class="mb-1 block text-sm font-medium text-gray-700">Nova senha</label><input id="password" name="password" type="password" required autocomplete="new-password" class="block w-full rounded-lg border border-gray-300 px-4 py-3" />@error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <div><label for="password_confirmation" class="mb-1 block text-sm font-medium text-gray-700">Confirme a nova senha</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="block w-full rounded-lg border border-gray-300 px-4 py-3" /></div>
                @error('token')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                <button type="submit" class="w-full rounded-lg bg-green-600 px-4 py-3 font-semibold text-white">Atualizar e-mail e senha</button>
            </form>
        </div>
    </div>
@endsection
