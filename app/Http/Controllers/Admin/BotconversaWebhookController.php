<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BotconversaWebhookSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

class BotconversaWebhookController extends Controller
{
    private const KEYS = ['new_order', 'password_reset'];

    public function index()
    {
        return view('admin.webhooks.index', ['urls' => [
            'new_order' => BotconversaWebhookSetting::url('new_order'),
            'password_reset' => BotconversaWebhookSetting::url('password_reset'),
        ]]);
    }

    public function update(Request $request, string $webhook)
    {
        abort_unless(in_array($webhook, self::KEYS, true), 404);
        $data = $request->validate(['url' => ['required', 'url', 'max:2048', 'regex:/^https:\/\//i']]);
        BotconversaWebhookSetting::updateOrCreate(['key' => $webhook], ['url' => $data['url']]);
        return back()->with('success', 'URL salva com sucesso.');
    }

    public function test(Request $request, string $webhook)
    {
        abort_unless(in_array($webhook, self::KEYS, true), 404);
        $data = $request->validate(['phone' => ['required', 'string', 'regex:/^\+?[0-9() .-]{10,20}$/']]);
        $url = BotconversaWebhookSetting::url($webhook);
        if (!$url) return response()->json(['success' => false, 'message' => 'Configure a URL antes de testar.'], 422);
        $phone = preg_replace('/\D/', '', $data['phone']);
        if (!str_starts_with($phone, '55')) $phone = '55' . $phone;
        $payload = $webhook === 'new_order'
            ? ['telefone' => $phone, 'id_venda' => 'TESTE-' . now()->format('YmdHis'), 'codigo_venda' => 'TESTE', 'nome_comercio' => 'Teste de webhook']
            : ['telefone' => $phone, 'link_recuperacao' => 'https://example.com/reset-password/EXEMPLO?email=teste@example.com'];
        try {
            $response = Http::timeout(10)->asJson()->post($url, $payload);
            return response()->json(['success' => $response->successful(), 'status' => $response->status(), 'message' => $response->successful() ? 'Webhook respondeu com sucesso.' : 'Webhook retornou um erro HTTP.']);
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Não foi possível conectar ao webhook.']);
        }
    }
}
