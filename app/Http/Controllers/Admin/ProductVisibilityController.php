<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductVisibility;
use App\Services\GestaoClickService;
use Illuminate\Http\Request;

class ProductVisibilityController extends Controller
{
    public function __construct(private GestaoClickService $gestaoClick) {}

    public function index()
    {
        $products = collect($this->gestaoClick->getProductCatalog());
        $visibility = ProductVisibility::query()->pluck('is_visible', 'product_id');

        $products = $products->map(fn ($product) => [
            ...$product,
            'visible' => (bool) ($visibility[$product['id']] ?? true),
        ]);

        return view('admin.products.index', compact('products'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'visible_products' => 'sometimes|array',
            'visible_products.*' => 'required|string',
        ]);

        $catalog = collect($this->gestaoClick->getProductCatalog())->keyBy('id');
        $visibleIds = collect($validated['visible_products'] ?? [])->unique();

        if ($visibleIds->diff($catalog->keys())->isNotEmpty()) {
            return back()->withErrors(['visible_products' => 'A lista de produtos mudou. Atualize a página e tente novamente.']);
        }

        foreach ($catalog as $productId => $product) {
            ProductVisibility::updateOrCreate(
                ['product_id' => (string) $productId],
                ['is_visible' => $visibleIds->contains((string) $productId)],
            );
        }

        return back()->with('success', 'Configuração de produtos salva com sucesso!');
    }
}
