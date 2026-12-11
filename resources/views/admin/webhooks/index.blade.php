@extends('layouts.admin')
@section('title', 'Webhooks')
@section('content')
<div class="max-w-4xl mx-auto space-y-6"><div><h1 class="text-2xl font-bold">Webhooks do BotConversa</h1><p class="text-gray-600 mt-1">Configure e teste os endereços usados nas notificações.</p></div>
@if(session('success'))<div class="p-3 rounded bg-green-100 text-green-800">{{ session('success') }}</div>@endif
@foreach(['new_order' => ['Novo pedido', 'Recebe notificações quando um pedido é criado.'], 'password_reset' => ['Recuperação de senha', 'Recebe o link de recuperação de senha.']] as $key => [$title, $description])
<section class="bg-white rounded-xl shadow p-6 space-y-4"><div><h2 class="font-semibold text-lg">{{ $title }}</h2><p class="text-gray-600 text-sm">{{ $description }}</p></div>
<form method="POST" action="{{ route('admin.webhooks.update', $key) }}" class="flex flex-col sm:flex-row gap-3">@csrf @method('PUT')<input type="url" name="url" value="{{ old('url', $urls[$key]) }}" placeholder="https://..." required class="flex-1 rounded-lg border-gray-300" /><button class="px-5 py-2 rounded-lg bg-green-700 text-white font-semibold">Salvar URL</button></form>
@error('url')<p class="text-red-700 text-sm">{{ $message }}</p>@enderror
<form class="webhook-test flex flex-col sm:flex-row gap-3" data-url="{{ route('admin.webhooks.test', $key) }}">@csrf<input name="phone" type="tel" required placeholder="Telefone com DDD" class="flex-1 rounded-lg border-gray-300" /><button class="px-5 py-2 rounded-lg border border-green-700 text-green-800 font-semibold">Testar webhook</button><span class="result self-center text-sm" role="status"></span></form></section>
@endforeach
<aside class="rounded-lg bg-amber-50 border border-amber-200 p-4 text-amber-900"><strong>Atenção:</strong> testes chamam o endpoint real e podem acionar automações e enviar mensagens ao número informado. O telefone é usado somente durante o teste e não é armazenado.</aside></div>
<script>document.querySelectorAll('.webhook-test').forEach(form=>form.addEventListener('submit',async event=>{event.preventDefault();const result=form.querySelector('.result');result.textContent='Enviando…';try{const response=await fetch(form.dataset.url,{method:'POST',headers:{'X-CSRF-TOKEN':form.querySelector('[name=_token]').value,'Accept':'application/json'},body:new FormData(form)});const data=await response.json();result.textContent=(data.success?'Sucesso':'Erro')+(data.status?' (HTTP '+data.status+')':'')+': '+data.message;result.className='result self-center text-sm '+(data.success?'text-green-700':'text-red-700')}catch{result.textContent='Erro: não foi possível concluir o teste.';result.className='result self-center text-sm text-red-700'}}));</script>
@endsection
