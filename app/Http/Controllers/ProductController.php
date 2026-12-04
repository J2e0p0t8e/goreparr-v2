<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Wholesaler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $query = Product::with('wholesaler');

        if ($request->filled('q')) {
            $term = '%' . trim((string) $request->input('q')) . '%';
            $query->where(function ($sub) use ($term) {
                $sub->where('name', 'like', $term)
                    ->orWhere('sku', 'like', $term)
                    ->orWhere('brand', 'like', $term)
                    ->orWhere('keywords', 'like', $term);
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->filled('zone')) {
            $zone = $request->input('zone');
            $query->whereHas('wholesaler', fn ($w) => $w->where('sector_zone', $zone));
        }

        if ($request->input('stock') === 'out') {
            $query->where('stock_qty', '<=', 0);
        } elseif ($request->input('stock') === 'low') {
            $query->where('stock_qty', '>', 0)->whereColumn('stock_qty', '<=', 'min_threshold');
        } elseif ($request->input('stock') === 'ok') {
            $query->where('stock_qty', '>', 0);
        }

        $products = $query->orderBy('name')->paginate(15)->withQueryString();
        $wholesalers = Wholesaler::where('is_active', true)->orderBy('business_name')->get();

        return view('products.index', compact('products', 'wholesalers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'wholesaler_id' => ['required', 'exists:wholesalers,id'],
            'sku' => ['required', 'string', 'max:64', 'unique:products,sku'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(config('goreparr.categories')))],
            'brand' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:40'],
            'unit_price_xof' => ['required', 'integer', 'min:0'],
            'stock_qty' => ['required', 'integer', 'min:0'],
            'min_threshold' => ['required', 'integer', 'min:0'],
            'keywords' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
        ]);

        $validated['sku'] = strtoupper(trim($validated['sku']));
        $validated['is_active'] = true;

        $product = Product::create($validated);

        if ($product->stock_qty > 0) {
            StockMovement::create([
                'product_id' => $product->id,
                'type' => 'in',
                'quantity' => $product->stock_qty,
                'previous_qty' => 0,
                'new_qty' => $product->stock_qty,
                'reason' => 'Création produit',
            ]);
        }

        return redirect()->route('products.index')->with('success', "Produit {$product->name} ajouté au stock.");
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'wholesaler_id' => ['required', 'exists:wholesalers,id'],
            'sku' => ['required', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($product->id)],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(config('goreparr.categories')))],
            'brand' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:40'],
            'unit_price_xof' => ['required', 'integer', 'min:0'],
            'stock_qty' => ['required', 'integer', 'min:0'],
            'min_threshold' => ['required', 'integer', 'min:0'],
            'keywords' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $previous = $product->stock_qty;
        $validated['sku'] = strtoupper(trim($validated['sku']));
        $validated['is_active'] = $request->boolean('is_active', true);

        $product->update($validated);

        if ($previous !== $product->stock_qty) {
            StockMovement::create([
                'product_id' => $product->id,
                'type' => 'adjust',
                'quantity' => abs($product->stock_qty - $previous),
                'previous_qty' => $previous,
                'new_qty' => $product->stock_qty,
                'reason' => 'Modification fiche produit',
            ]);
        }

        return redirect()->route('products.index')->with('success', "Produit {$product->name} mis à jour.");
    }

    public function adjustStock(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'delta' => ['required', 'integer', 'not_in:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $previous = $product->stock_qty;
        $delta = (int) $validated['delta'];
        $newQty = max(0, $previous + $delta);

        $product->update(['stock_qty' => $newQty]);

        StockMovement::create([
            'product_id' => $product->id,
            'type' => $delta > 0 ? 'in' : 'out',
            'quantity' => abs($delta),
            'previous_qty' => $previous,
            'new_qty' => $newQty,
            'reason' => $validated['reason'] ?: 'Ajustement rapide back-office',
        ]);

        return back()->with('success', "{$product->sku} : {$previous} → {$newQty} {$product->unit}(s)");
    }

    public function destroy(Product $product): RedirectResponse
    {
        $name = $product->name;
        $product->delete();

        return redirect()->route('products.index')->with('success', "Produit {$name} supprimé.");
    }
}
