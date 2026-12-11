@extends('layouts.auth')

@section('head')
    <title>Recuperar senha - Aloha App</title>
@endsection

@section('content')
    <div class="flex min-h-screen flex-col justify-center bg-gradient-to-b from-green-50 to-white px-6 py-12">
        <div class="mx-auto w-full max-w-sm">
            <img src="{{ asset('favicon.ico') }}" alt="Aloha App logo" class="mx-auto mb-4 h-16 w-auto" />
            <h1 class="text-center text-2xl font-bold tracking-tight text-gray-900">Esqueceu sua senha?</h1>
            <p class="mt-2 text-center text-sm text-gray-600">Informe seu e-mail. Se os dados estiverem corretos, enviaremos as instruções pelo WhatsApp cadastrado.</p>
        </div>

        <div class="mx-auto mt-8 w-full max-w-sm">
            @if (session('status'))
                <p role="status" class="mb-4 rounded-lg bg-green-50 p-3 text-center text-sm text-green-800">{{ session('status') }}</p>
            @endif
            <form action="{{ route('password.email') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="email" class="mb-1 block text-sm font-medium text-gray-700">E-mail</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                        class="block w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 shadow-sm focus:border-green-500 focus:ring-green-500" />
                    @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="w-full rounded-lg bg-green-600 px-4 py-3 text-base font-semibold text-white shadow-sm transition-colors hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">Enviar instruções</button>
            </form>
            <div class="my-6 border-t border-gray-200"></div>
            <h2 class="text-center text-lg font-semibold text-gray-900">Esqueceu o e-mail também?</h2>
            <p class="mt-2 text-center text-sm text-gray-600">Informe o telefone cadastrado para receber um link pelo WhatsApp e atualizar seu e-mail e senha.</p>
            <form action="{{ route('password.phone') }}" method="POST" class="mt-4 space-y-4">
                @csrf
                <div>
                    <label for="phone" class="mb-1 block text-sm font-medium text-gray-700">Telefone</label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required autocomplete="tel"
                        class="block w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 shadow-sm focus:border-green-500 focus:ring-green-500" />
                    @error('phone')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="w-full rounded-lg border border-green-600 px-4 py-3 text-base font-semibold text-green-700">Recuperar e-mail e senha</button>
            </form>
            <div class="mt-6 text-center">
                <a href="{{ route('login') }}" class="text-sm font-medium text-green-600 hover:text-green-500">Voltar para o login</a>
            </div>
        </div>
    </div>
@endsection
