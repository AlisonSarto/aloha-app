<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\CouponUsage;
use App\Models\Coupon;
use App\Models\DeliveryConfig;
use App\Models\ProductVisibility;
use App\Services\CommissionService;
use App\Services\GestaoClickService;
use App\Services\BotconversaService;
use App\Services\ProductQuantity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $store  = activeStore();
        $page   = max(1, (int) $request->get('page', 1));

        $result = app(GestaoClickService::class)->getOrders($store->gestao_click_id, $page);

        $orders      = $result['data'];
        $meta        = $result['meta'];
        $currentPage = $meta['pagina_atual']    ?? $page;
        $nextPage    = $meta['proxima_pagina']  ?? null;
        $prevPage    = $currentPage > 1 ? $currentPage - 1 : null;

        return view('client.orders.index', compact('orders', 'currentPage', 'nextPage', 'prevPage'));
    }

    public function show(string $id)
    {
        $response = app(GestaoClickService::class)->getOrder($id);
        $order    = $response['data'];

        return view('client.orders.show', compact('order'));
    }

    public function create()
    {
        $deliveryConfig = DeliveryConfig::current();
        $orderingPaused = $deliveryConfig->isOrderingPaused();
        $pickupOnly = $deliveryConfig->allowsPickupOnlyOrders();
        $pauseMessage = $deliveryConfig->pause_message;
        $pauseEndsAt = $deliveryConfig->pauseStatus() === 'scheduled'
            ? $deliveryConfig->scheduled_pause_ends_at
            : $deliveryConfig->manual_pause_until;
        if ($orderingPaused && ! $pickupOnly) {
            return view('client.orders.create', [
                'orderingPaused' => true,
                'pickupOnly' => false,
                'pauseMessage' => $pauseMessage,
                'pauseEndsAt' => $pauseEndsAt,
            ]);
        }

        $store  = activeStore();
        $visibility = ProductVisibility::query()->pluck('is_visible', 'product_id');
        $result = collect(app(GestaoClickService::class)->getProducts($store->gestao_click_id))
            ->filter(fn ($product) => (bool) ($visibility[$product['id']] ?? true))
            ->values()
            ->all();

        [$featuredFlavors, $otherFlavors] = collect($result)
            ->map(fn($p) => [
                'id'    => $p['id'],
                'name'  => $p['nome'],
                'units' => ProductQuantity::fromName($p['nome']),
                'color' => $this->flavorColor($p['nome']),
                'emoji' => $this->flavorEmoji($p['nome']),
                'featured' => $this->isAgaveBuscaBrisa($p['nome']),
            ])
            ->partition(fn($flavor) => $flavor['featured']);

        $flavors = $featuredFlavors
            ->concat($otherFlavors)
            ->values()
            ->toArray();

        $priceRangesData = $store->priceTable->ranges()
            ->orderBy('min_quantity')
            ->get()
            ->map(fn($r) => [
                'min_quantity' => $r->min_quantity,
                'max_quantity' => $r->max_quantity,
                'unit_price'   => (float) $r->unit_price,
            ])
            ->values()
            ->toArray();

        $orderingPaused = false;

        return view('client.orders.create', compact('flavors', 'priceRangesData', 'store', 'deliveryConfig', 'orderingPaused', 'pickupOnly', 'pauseMessage', 'pauseEndsAt'));
    }

    public function store(Request $request): JsonResponse
    {
        $deliveryConfig = DeliveryConfig::current();
        $pickupOnly = $deliveryConfig->allowsPickupOnlyOrders();
        if ($deliveryConfig->isOrderingPaused() && ! $pickupOnly) {
            return response()->json([
                'message' => $deliveryConfig->pause_message,
                'ordering_paused' => true,
            ], 423);
        }

        $validated = $request->validate([
            'flavors'       => 'required|array|min:1',
            'flavors.*.id'  => 'required|string',
            'flavors.*.qty' => 'required|integer|min:1',
            'delivery_type' => 'required|in:delivery,pickup',
            'delivery_date' => 'required|date|after_or_equal:today',
            'payment'       => 'required|in:pix,boleto,cash,card',
            'notes'         => 'nullable|string|max:500',
            'coupon_code'   => 'nullable|string|max:50',
            'subtotal'      => 'nullable|numeric|min:0',
            'shipping'      => 'nullable|numeric|min:0',
        ]);

        if ($pickupOnly && $validated['delivery_type'] !== 'pickup') {
            return response()->json(['message' => 'Durante a pausa, os pedidos estão disponíveis somente para retirada.'], 422);
        }

        if ($pickupOnly && ! $request->boolean('pickup_confirmed')) {
            return response()->json(['message' => 'Confirme que fará a retirada antes de continuar.'], 422);
        }

        $store = activeStore();
        $products = collect(app(GestaoClickService::class)->getProducts($store->gestao_click_id))->keyBy('id');
        $visibility = ProductVisibility::query()->pluck('is_visible', 'product_id');
        $products = $products->filter(fn ($product) => (bool) ($visibility[$product['id']] ?? true));

        $requestedIds = collect($validated['flavors'])->pluck('id')->map(fn ($id) => (string) $id);
        if ($requestedIds->diff($products->keys()->map(fn ($id) => (string) $id))->isNotEmpty()) {
            return response()->json(['message' => 'Um ou mais produtos não estão disponíveis para pedido.'], 422);
        }
        $totalQuantity = collect($validated['flavors'])->sum('qty');
        $priceRange = $store->priceTable->ranges()
            ->where('min_quantity', '<=', $totalQuantity)
            ->where(function ($query) use ($totalQuantity) {
                $query->whereNull('max_quantity')->orWhere('max_quantity', '>=', $totalQuantity);
            })
            ->orderByDesc('min_quantity')
            ->first();
        $unitPrice = (float) ($priceRange->unit_price ?? 0);
        $items = collect($validated['flavors'])->map(function ($flavor) use ($products) {
            $name = $products->get($flavor['id'])['nome'] ?? '';

            return [
                'produto_id' => $flavor['id'],
                'quantidade' => $flavor['qty'],
                'unidades' => ProductQuantity::fromName($name),
            ];
        });
        $subtotal = $items->sum(fn ($item) => $item['quantidade'] * $item['unidades'] * $unitPrice);

        // ── Coupon handling ────────────────────────────────────────────────────
        $couponData = null;

        if (! empty($validated['coupon_code'])) {
            $coupon = Coupon::where('code', strtoupper($validated['coupon_code']))->first();

            if ($coupon) {
                // Always validate coupons against the price calculated from the selected products.
                $shipping = (float) ($validated['shipping'] ?? (float) $store->shipping_amount);
                $error    = $coupon->validate($store, $subtotal, $validated['delivery_type'], auth()->id());

                if (! $error) {
                    $discount = $coupon->calculateDiscount($subtotal, $shipping);
                    $discount_value = (float) $coupon->discount_value;

                    $couponData = [
                        'coupon'         => $coupon,
                        'discount'       => $discount,
                        'discount_value' => $discount_value,
                        'subtotal'       => $subtotal,
                        'shipping'       => $shipping,
                        'description'    => $this->couponObservation($coupon, $subtotal, $shipping, $discount),
                    ];
                }
            }
        }

        $result = app(GestaoClickService::class)->createOrder($store->gestao_click_id, [
            'data_entrega'    => $validated['delivery_date'],
            'forma_pagamento' => $validated['payment'],
            'tipo_entrega'    => $validated['delivery_type'] === 'delivery' ? 'entrega' : 'retirada',
            'observacao'      => $validated['notes'] ?? '',
            'itens'           => $items->toArray(),
            'coupon_discount'       => $couponData ? $couponData['discount'] : 0.0,
            'coupon_discount_value' => $couponData ? $couponData['discount_value'] : 0.0,
            'coupon_type'           => $couponData ? $couponData['coupon']->discount_type : null,
            'coupon_observation'    => $couponData ? $couponData['description'] : null,
        ]);

        // ── Record coupon usage ────────────────────────────────────────────────
        if ($couponData) {
            CouponUsage::create([
                'coupon_id'              => $couponData['coupon']->id,
                'user_id'                => auth()->id(),
                'store_id'               => $store->id,
                'gestao_click_order_id'  => $result['data']['id'] ?? null,
            ]);
        }

        // ── Record seller commission ───────────────────────────────────────────
        if (!empty($result['data']['id'])) {
            try {
                app(CommissionService::class)->recordOrderCommission(
                    store:               $store,
                    gestaoClickOrderId:  (string) $result['data']['id'],
                    saleValue:           (float)  ($result['data']['valor_total'] ?? 0),
                    packagesCount:       (int)    collect($validated['flavors'])->sum('qty'),
                    orderDate:           now(),
                );
            } catch (\Throwable $e) {
                // Commission failure must never block order creation.
                \Log::warning('Commission recording failed for order ' . $result['data']['id'], [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $botconversaResult = null;
        $phone = (string) (auth()->user()?->client?->phone ?? '');
        $saleId = (string) ($result['data']['id'] ?? '');
        $saleCode = (string) ($result['data']['numero'] ?? $result['data']['codigo'] ?? $saleId);

        if ($phone !== '' && $saleId !== '' && $saleCode !== '') {
            try {
                $botconversaResult = app(BotconversaService::class)->newOrderNotification(
                    $phone,
                    $saleId,
                    $saleCode,
                    (string) $store->name,
                );
            } catch (Throwable $e) {
                // Do not fail order creation if notification webhook is unavailable.
                $botconversaResult = [
                    'success' => false,
                    'message' => $e->getMessage(),
                ];
            }
        }



        return response()->json([
            'success'  => true,
            'order_id' => $result['data']['id'],
            'numero'   => $result['data']['numero'],
            'result'   => $result,
            'botconversa' => $botconversaResult,
        ]);
    }

    private function couponObservation(Coupon $coupon, float $subtotal, float $shipping, float $discount): string
    {
        $typeLabel = match ($coupon->discount_type) {
            'percent'  => $coupon->discount_value . '% de desconto sobre R$ ' . number_format($subtotal, 2, ',', '.'),
            'fixed'    => 'R$ ' . number_format($coupon->discount_value, 2, ',', '.') . ' de desconto fixo',
            'shipping' => 'Frete grátis (frete de R$ ' . number_format($shipping, 2, ',', '.') . ')',
            default    => $coupon->discount_type,
        };

        return 'Cupom: ' . $coupon->code . ' (' . $typeLabel . ') — R$ ' . number_format($discount, 2, ',', '.');
    }

    // ── Flavor appearance helpers ──────────────────────────────────────────────

    private function flavorColor(string $name): string
    {
        $n = mb_strtolower($name);

        if ($this->isAgaveBuscaBrisa($name)) {
            return '#bae6fd';
        }

        return match (true) {
            str_contains($n, 'coco')     => '#f1f1f1',
            str_contains($n, 'ssego')    => '#ff7043',
            str_contains($n, 'morango')  => '#e91e63',
            str_contains($n, 'maracuj')  => '#ff9800',
            str_contains($n, 'melancia') => '#43a047',
            str_contains($n, 'maç')      => '#7cb342',
            str_contains($n, 'laranja')  => '#fb8c00',
            str_contains($n, 'lim')      => '#c0ca33',
            str_contains($n, 'pitaya')   => '#d81b60',
            default                      => '#a5b4fc',
        };
    }

    private function flavorEmoji(string $name): string
    {
        $n = mb_strtolower($name);

        if ($this->isAgaveBuscaBrisa($name)) {
            return '🍄';
        }

        return match (true) {
            str_contains($n, 'coco')     => '🥥',
            str_contains($n, 'ssego')    => '🍑',
            str_contains($n, 'morango')  => '🍓',
            str_contains($n, 'maracuj')  => '🥭',
            str_contains($n, 'melancia') => '🍉',
            str_contains($n, 'maç')      => '🍏',
            str_contains($n, 'laranja')  => '🍊',
            str_contains($n, 'lim')      => '🍋',
            str_contains($n, 'pitaya')   => '🐉',
            default                      => '🍨',
        };
    }

    private function isAgaveBuscaBrisa(string $name): bool
    {
        return str_contains(mb_strtolower($name), 'agave busca brisa');
    }
}
