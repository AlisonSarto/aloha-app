@extends('layouts.app')

@section('head')
    <title>@yield('title') - Aloha App</title>
@endsection

@section('body')
    <body class="min-h-screen mx-auto w-full max-w-lg bg-gradient-to-b from-green-50 to-white text-gray-900 px-4 pt-20 pb-6">

        @php $clientStores = auth()->user()->client->stores; @endphp

        <header class="fixed inset-x-0 top-0 z-50 bg-white/90 backdrop-blur shadow-sm ring-1 ring-black/5">
            <div class="mx-auto flex w-full max-w-lg items-center justify-between px-4 py-3 md:max-w-2xl">

                <span class="flex items-center gap-2 text-xl font-bold text-black-700 p-0 m-0">
                    <img src="{{ asset('favicon.ico') }}" alt="Aloha" class="w-8 h-8">
                    Aloha App
                </span>

                <form method="POST" action="{{ route('client.set.store') }}" class="max-w-[160px]">
                    @csrf
                    <select name="store_id" onchange="this.form.submit()"
                        class="w-full truncate rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm font-bold text-gray-700 shadow-sm focus:border-green-500 focus:outline-none focus:ring-1 focus:ring-green-500">

                        @foreach($clientStores as $store)
                            <option value="{{ $store->id }}" {{ session('store_id') == $store->id ? 'selected' : '' }}>
                                {{ \Illuminate\Support\Str::limit($store->name, 20) }}
                            </option>
                        @endforeach

                    </select>
                </form>

            </div>
        </header>

        <div class="min-h-screen pb-28">
            @yield('content')
        </div>

        @include('client.partials.navbar')

        <div id="year-end-demand-modal" class="hidden fixed inset-0 z-[100] flex items-center justify-center overflow-y-auto bg-gray-950/60 px-4 py-6 sm:py-10" role="dialog" aria-modal="true" aria-labelledby="year-end-demand-title">
            <div class="relative my-auto w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl sm:p-8">
                <button type="button" id="year-end-demand-close" aria-label="Fechar aviso" class="absolute right-4 top-4 flex h-10 w-10 items-center justify-center rounded-full text-2xl leading-none text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-green-600">&times;</button>

                <div class="pr-10">
                    <h1 id="year-end-demand-title" class="text-xl font-bold leading-snug text-green-800 sm:text-2xl">📢 Atenção: Alta demanda de fim de ano!</h1>
                    <div class="mt-5 space-y-4 text-base leading-relaxed text-gray-700">
                        <p>Com a chegada das festas de fim de ano, nossa demanda aumenta significativamente.</p>
                        <p>Para garantir o abastecimento do seu estabelecimento e evitar imprevistos, pedimos que programe seus próximos pedidos com pelo menos 2 dias de antecedência.</p>
                        <p>Contamos com sua colaboração e agradecemos pela parceria!</p>
                        <p class="pt-1 font-semibold text-gray-900">Equipe Aloha</p>
                    </div>
                </div>
            </div>
        </div>

        <script>
            (() => {
                const modal = document.getElementById('year-end-demand-modal');
                const closeButton = document.getElementById('year-end-demand-close');
                const storageKey = `year-end-demand-seen-{{ auth()->id() }}`;
                const today = @json(now()->toDateString());

                try {
                    if (localStorage.getItem(storageKey) === today) return;
                    localStorage.setItem(storageKey, today);
                } catch (error) {
                    // Keep the notice available when browser storage is disabled.
                }

                modal.classList.remove('hidden');

                const closeModal = () => {
                    modal.remove();
                    document.body.classList.remove('overflow-hidden');
                };

                document.body.classList.add('overflow-hidden');
                closeButton.focus();
                closeButton.addEventListener('click', closeModal);
                modal.addEventListener('click', (event) => {
                    if (event.target === modal) closeModal();
                });
                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && document.body.contains(modal)) closeModal();
                });
            })();
        </script>
    </body>
@endsection
