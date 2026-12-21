<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Support\Facades\Http;

class GestaoClickService
{
    protected string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = config('services.gestaoclick.url');
    }

    private function client()
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'access-token' => config('services.gestaoclick.token'),
                'secret-access-token' => config('services.gestaoclick.secret'),
            ]);
    }

    public function getStores(): array
    {
        $page = 1;
        $stores = [];

        do {

            $response = $this->client()
                ->get('/clientes', [
                    'pagina' => $page,
                ])
                ->throw()
                ->json();

            $stores = array_merge($stores, $response['data']);

            $page = $response['meta']['proxima_pagina'];

        } while ($page !== null);

        return $stores;
    }

    public function getStore(string $id): array
    {
        return $this->client()
            ->get("/clientes/$id")
            ->throw()
            ->json();
    }

    public function getStoreByPhone(string $phone): array
    {
        return $this->client()
            ->get('/clientes', [
                'telefone' => $phone,
            ])
            ->throw()
            ->json();
    }

    public function firstOrCreateStore(array $store, string $modo = 'PJ'): array
    {
        $client = $this->client();

        // Determine which field to use for lookup
        $document = $modo === 'PF' ? $store['cpf'] : $store['cnpj'];

        $existing = $client
            ->get('/clientes', [
                'cpf_cnpj' => $document,
            ])
            ->throw()
            ->json();

        if (! empty($existing['data'])) {
            return $existing;
        }

        // Build payload based on tipo_pessoa
        $payload = [
            'tipo_pessoa' => $modo,
            'nome' => $store['name'],
            'enderecos' => [
                'endereco' => [
                    'cep' => $store['address_cep'],
                    'logradouro' => $store['address_street'],
                    'numero' => $store['address_number'],
                    'bairro' => $store['address_district'],
                    'nome_cidade' => $store['address_city'],
                    'estado' => $store['address_state'],
                ],
            ],
        ];

        if ($modo === 'PJ') {
            $payload['razao_social'] = $store['legal_name'];
            $payload['cnpj'] = $store['cnpj'];
        } else {
            $payload['cpf'] = $store['cpf'];
        }

        return $client
            ->post('/clientes', $payload)
            ->throw()
            ->json();
    }

    public function getProducts(string $gestaoClickStoreId): array
    {
        // A loja RM também pode comprar produtos da Fort Gelos.
        $groupIds = $gestaoClickStoreId === Store::GELOS_RM_GESTAO_CLICK_ID
            ? ['3608887', '6221256']
            : ['2571246'];

        return $this->getProductsFromGroups($groupIds);
    }

    public function getProductCatalog(): array
    {
        return $this->getProductsFromGroups(['2571246', '3608887', '6221256']);
    }

    private function getProductsFromGroups(array $groupIds): array
    {
        $products = [];
        foreach ($groupIds as $groupId) {
            $response = $this->client()
                ->get('/produtos', ['grupo_id' => $groupId])
                ->throw()
                ->json();

            foreach ($response['data'] as $product) {
                $products[$product['id']] = [
                    'id' => $product['id'],
                    'nome' => $product['nome'],
                ];
            }
        }

        $products = array_values($products);

        $ordem = [
            'COCO',
            'MELANCIA',
            'MARACUJÁ',
            'MORANGO',
            'PESSEGO C/ MORANGO',
            'LARANJA',
            'LIMÃO',
            'PITAYA',
            'MAÇA VERDE',
        ];

        usort($products, function ($a, $b) use ($ordem) {

            $getPos = function ($nome) use ($ordem) {
                foreach ($ordem as $index => $sabor) {
                    if (str_contains($nome, $sabor)) {
                        return $index;
                    }
                }

                return PHP_INT_MAX; // se não encontrar, vai pro final
            };

            return $getPos($a['nome']) <=> $getPos($b['nome']);
        });

        return $products;
    }

    public function getOrder(string $id): array
    {
        return $this->client()
            ->get("/vendas/$id")
            ->throw()
            ->json();
    }

    public function getOrders(string $gestaoClickStoreId, int $page = 1): array
    {
        $response = $this->client()
            ->get('/vendas', [
                'cliente_id' => $gestaoClickStoreId,
                'pagina'     => $page,
            ])
            ->throw()
            ->json();

        return [
            'data' => $response['data'] ?? [],
            'meta' => $response['meta'] ?? [],
        ];
    }

    /**
     * Busca recebimentos (boletos) de um cliente no GestãoClick.
     * $liquidado: 'ab' = em aberto, 'at' = em atraso
     */
    public function getRecebimentos(string $gestaoClickId, string $liquidado): array
    {
        $page = 1;
        $items = [];

        do {
            $response = $this->client()
                ->get('/recebimentos', [
                    'data_inicio'        => '2023-01-01',
                    'cliente_id'         => $gestaoClickId,
                    'liquidado'          => $liquidado,
                    'forma_pagamento_id' => 2219792,
                    'pagina'             => $page,
                ])
                ->throw()
                ->json();

            $items = array_merge($items, $response['data'] ?? []);
            $page  = $response['meta']['proxima_pagina'] ?? null;
        } while ($page !== null);

        return $items;
    }

    /**
     * Calls the public cobrança API to retrieve individual boleto hashes.
     * Returns an array of boleto URLs: https://gestaoclick.com/boleto/{hash}
     */
    public function getBoletosFromCobranca(string $cobrancaHash): array
    {
        $response = Http::get("https://app.api.click.app/cobranca/{$cobrancaHash}")
            ->throw()
            ->json();

        $cobrancas = $response['data']['cobrancas'] ?? [];

        $links = [];
        foreach ($cobrancas as $cobranca) {
            $financeiro = $cobranca['MovimentacoesFinanceira'] ?? [];
            $formaPagamento = $cobranca['FormasPagamento'] ?? [];

            // Only boleto type payments
            if (($formaPagamento['boleto'] ?? '0') !== '1') {
                continue;
            }

            $hash = $financeiro['hash'] ?? null;
            if ($hash) {
                $links[] = [
                    'url'             => "https://gestaoclick.com/boleto/{$hash}",
                    'data_vencimento' => $financeiro['data_vencimento'] ?? null,
                    'valor'           => $financeiro['valor_total'] ?? null,
                ];
            }
        }

        return $links;
    }

    /**
     * Busca uma venda pelo código (número) para obter o hash de cobrança.
     */
    public function getOrderByCode(string $code): ?array
    {
        $response = $this->client()
            ->get('/vendas', ['codigo' => $code])
            ->throw()
            ->json();

        return $response['data'][0] ?? null;
    }

    public function createOrder(string $gestaoClickStoreId, array $data): array
    {
        $store = Store::where('gestao_click_id', $gestaoClickStoreId)->firstOrFail();

        $forma_pagamento = match ($data['forma_pagamento']) {
            'cash'   => 2633094,
            'boleto' => 2219792,
            'card' => 6408121,
            default  => 2219799, // pix
        };

        $totalQty = collect($data['itens'])->sum('quantidade');

        $priceRange = $store->priceTable->ranges()
            ->where('min_quantity', '<=', $totalQty)
            ->where(function ($q) use ($totalQty) {
                $q->whereNull('max_quantity')->orWhere('max_quantity', '>=', $totalQty);
            })
            ->orderByDesc('min_quantity')
            ->first();

        $vlr_unitario = (float) ($priceRange->unit_price ?? 0);

        $pedido_formatado = collect($data['itens'])->map(fn($item) => [
            'produto_id'  => $item['produto_id'],
            'quantidade'  => $item['quantidade'],
            'valor_venda' => $vlr_unitario * ($item['unidades'] ?? 28),
        ])->sortByDesc('quantidade')->values()->toArray();

        $vlr_frete = (float) $store->shipping_amount;
        $coupon_discount = (float) ($data['coupon_discount'] ?? 0);

        // For shipping coupons, zero out the freight in the order
        if (($data['coupon_type'] ?? null) === 'shipping') {
            $vlr_frete = 0.0;
            $coupon_discount = 0.0;
        }

        $subtotal = collect($data['itens'])->sum(
            fn ($item) => $item['quantidade'] * $vlr_unitario * ($item['unidades'] ?? 28)
        );
        $vlr_total = $subtotal + $vlr_frete - $coupon_discount;

        if ($data['tipo_entrega'] === 'retirada') {
            $observacao = "\n>> RETIRADA NO LOCAL <<";
        } else {
            $dias = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
            $observacao = "=== Horários de Funcionamento ===\n";
            foreach ($store->storeHours()->orderBy('day_of_week')->get() as $hour) {
                $dia = $dias[$hour->day_of_week] ?? (string) $hour->day_of_week;

                if ($hour->is_open) {
                    $abre = \Carbon\Carbon::parse($hour->open_time)->format('H:i');
                    $fecha = \Carbon\Carbon::parse($hour->close_time)->format('H:i');

                    $observacao .= "{$dia}: {$abre} às {$fecha}\n";
                } else {
                    $observacao .= "{$dia}: Fechado\n";
                }
            }
        }

        if (!empty($data['observacao'])) {
            $observacao .= "\n\n=== Observação do Cliente ===\n" . $data['observacao'];
        }

        $desconto_porcentagem = 0.00;
        $desconto_valor = 0.00;

        if ($data['coupon_type'] == 'percent') {
            $desconto_porcentagem = $data['coupon_discount_value'];
        }elseif ($data['coupon_type'] == 'fixed') {
            $desconto_valor = $data['coupon_discount_value'];
        }

        if (!empty($data['coupon_observation'])) {
            $observacao .= "\n\n=== Cupom Aplicado ===\n" . $data['coupon_observation'];
        }

        $data_vencimento = $data['forma_pagamento'] === 'boleto'
            ? date('Y-m-d', strtotime($data['data_entrega'] . ' +' . $store->boleto_due_days . ' days'))
            : $data['data_entrega'];

        $response = $this->client()
            ->post('/vendas', [
                'tipo'                 => 'produto',
                'cliente_id'           => $gestaoClickStoreId,
                'situacao_id'          => 3395252,
                'date'                 => date('Y-m-d'),
                'prazo_entrega'        => $data['data_entrega'],
                'produtos'             => $pedido_formatado,
                'valor_frete'          => $vlr_frete,
                'desconto_porcentagem' => $desconto_porcentagem,
                'desconto_valor'       => $desconto_valor,
                'vendedor_id'          => 1052314,
                'observacoes'          => $observacao,
                'pagamentos'           => [
                    'pagamento'        => [
                        'forma_pagamento_id' => $forma_pagamento,
                        'valor'              => $vlr_total,
                        'parcelas'           => 1,
                        'data_vencimento'    => $data_vencimento,
                    ],
                ],
            ])
            ->throw()
            ->json();

        return [
            'data' => [
                'id'           => $response['data']['id']         ?? '',
                'numero'       => $response['data']['codigo']      ?? '',
                'status'       => $response['data']['nome_situacao']      ?? 'aguardando',
                'data_entrega' => $data['data_entrega'],
                'valor_total'  => $response['data']['valor_total'] ?? $vlr_total,
            ],
        ];
    }
}
