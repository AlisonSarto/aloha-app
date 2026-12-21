@extends('layouts.admin')

@section('title', 'Configuração de Produtos')

@section('content')
    <div class="max-w-4xl mx-auto">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Configuração de Produtos</h1>
            <p class="mt-1 text-sm text-gray-500">Marque os produtos que os clientes podem visualizar e pedir.</p>
        </div>

        @if (session('success'))
            <div class="mb-5 rounded-xl bg-green-50 px-4 py-3 text-sm font-medium text-green-700 ring-1 ring-green-200" role="status">
                <i class="fas fa-check-circle mr-1"></i> {{ session('success') }}
            </div>
        @endif

        @error('visible_products')
            <div class="mb-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200" role="alert">{{ $message }}</div>
        @enderror

        <form method="POST" action="{{ route('admin.products.update') }}">
            @csrf
            @method('PUT')
            <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-black/5">
                <div class="flex items-center justify-between border-b border-gray-100 bg-green-50 px-5 py-3">
                    <span class="text-xs font-semibold uppercase tracking-wide text-green-800">Produto</span>
                    <span class="text-xs font-semibold uppercase tracking-wide text-green-800">Visível para clientes</span>
                </div>
                <div class="divide-y divide-gray-100">
                    @forelse ($products as $product)
                        <label class="flex cursor-pointer items-center justify-between gap-4 px-5 py-4 hover:bg-green-50/40">
                            <span class="text-sm font-medium text-gray-900">{{ $product['nome'] }}</span>
                            <input type="checkbox" name="visible_products[]" value="{{ $product['id'] }}"
                                @checked($product['visible'])
                                class="h-5 w-5 rounded border-gray-300 text-green-600 focus:ring-green-500">
                        </label>
                    @empty
                        <p class="px-5 py-12 text-center text-sm text-gray-500">Nenhum produto encontrado no catálogo.</p>
                    @endforelse
                </div>
            </div>

            <div class="mt-5 flex justify-end">
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-green-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-green-700">
                    <i class="fas fa-save text-xs"></i> Salvar configuração
                </button>
            </div>
        </form>
    </div>
@endsection
