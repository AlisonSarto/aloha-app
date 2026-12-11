@extends('layouts.auth')

@section('head')
    <title>Definir nova senha - Aloha App</title>
@endsection

@section('content')
    <div class="flex min-h-screen flex-col justify-center bg-gradient-to-b from-green-50 to-white px-6 py-12">
        <div class="mx-auto w-full max-w-sm">
            <img src="{{ asset('favicon.ico') }}" alt="Aloha App logo" class="mx-auto mb-4 h-16 w-auto" />
            <h1 class="text-center text-2xl font-bold tracking-tight text-gray-900">Defina uma nova senha</h1>
            <p class="mt-2 text-center text-sm text-gray-600">Escolha uma senha com pelo menos 8 caracteres.</p>
        </div>

        <div class="mx-auto mt-8 w-full max-w-sm">
            <form action="{{ route('password.update') }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}" />
                <input type="hidden" name="email" value="{{ $email }}" />
                <div>
                    <label for="password" class="mb-1 block text-sm font-medium text-gray-700">Nova senha</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password"
                        class="block w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 shadow-sm focus:border-green-500 focus:ring-green-500" />
                    @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="mb-1 block text-sm font-medium text-gray-700">Confirme a nova senha</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                        class="block w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 shadow-sm focus:border-green-500 focus:ring-green-500" />
                </div>
                @error('email')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                <button type="submit" class="w-full rounded-lg bg-green-600 px-4 py-3 text-base font-semibold text-white shadow-sm transition-colors hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">Salvar nova senha</button>
            </form>
        </div>
    </div>
@endsection
