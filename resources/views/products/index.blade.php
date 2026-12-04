@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-navy">Gestion du Stock & Pièces Détachées</h1>
            <p class="text-sm text-slate-600">Le bot WhatsApp interroge ce catalogue en temps réel pour répondre aux clients et artisans.</p>
        </div>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('products.index') }}" class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm grid grid-cols-1 sm:grid-cols-5 gap-3">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Nom, SKU, marque, mot-clé..." class="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:col-span-2">
        <select name="category" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <option value="">Toutes catégories</option>
            @foreach(config('goreparr.categories') as $key => $label)
                <option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="zone" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <option value="">Toutes micro-zones</option>
            @foreach(config('goreparr.micro_zones') as $zone)
                <option value="{{ $zone }}" @selected(request('zone') === $zone)>{{ $zone }}</option>
            @endforeach
        </select>
        <div class="flex gap-2">
            <select name="stock" class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Tout stock</option>
                <option value="ok" @selected(request('stock') === 'ok')>Disponible</option>
                <option value="low" @selected(request('stock') === 'low')>Seuil bas</option>
                <option value="out" @selected(request('stock') === 'out')>Rupture (0)</option>
            </select>
            <button type="submit" class="px-3 py-2 rounded-lg bg-navy text-white text-sm font-medium">Filtrer</button>
        </div>
    </form>

    <!-- Add Product Form -->
    <details class="bg-white rounded-xl border border-slate-200 shadow-sm p-4">
        <summary class="cursor-pointer font-semibold text-navy text-sm">+ Ajouter un nouveau produit / pièce au stock</summary>
        <form method="POST" action="{{ route('products.store') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-4 gap-3 text-sm">
            @csrf
            <input type="text" name="sku" placeholder="SKU (ex: CLIM-R32-10KG)" class="rounded-lg border border-slate-300 px-3 py-2" required>
            <input type="text" name="name" placeholder="Nom du produit" class="rounded-lg border border-slate-300 px-3 py-2 sm:col-span-2" required>
            <select name="category" class="rounded-lg border border-slate-300 px-3 py-2" required>
                @foreach(config('goreparr.categories') as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>

            <select name="wholesaler_id" class="rounded-lg border border-slate-300 px-3 py-2 sm:col-span-2" required>
                @foreach($wholesalers as $w)
                    <option value="{{ $w->id }}">{{ $w->business_name }} ({{ $w->sector_zone }})</option>
                @endforeach
            </select>
            <input type="text" name="brand" placeholder="Marque (optionnel)" class="rounded-lg border border-slate-300 px-3 py-2">
            <input type="text" name="unit" value="unité" placeholder="Unité (pièce, bouteille...)" class="rounded-lg border border-slate-300 px-3 py-2" required>

            <input type="number" name="unit_price_xof" min="0" placeholder="Prix FCFA" class="rounded-lg border border-slate-300 px-3 py-2" required>
            <input type="number" name="stock_qty" min="0" value="10" placeholder="Quantité initiale" class="rounded-lg border border-slate-300 px-3 py-2" required>
            <input type="number" name="min_threshold" min="0" value="3" placeholder="Seuil d'alerte" class="rounded-lg border border-slate-300 px-3 py-2" required>
            <input type="text" name="keywords" placeholder="Mots-clés / synonymes (ex: gaz clim frigo)" class="rounded-lg border border-slate-300 px-3 py-2">

            <div class="sm:col-span-4 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-lg bg-tealbrand hover:bg-teal-800 text-white font-medium">Enregistrer le produit</button>
            </div>
        </form>
    </details>

    <!-- Products Table -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3 text-left">Réf / Produit</th>
                    <th class="px-4 py-3 text-left">Catégorie</th>
                    <th class="px-4 py-3 text-left">Grossiste & Micro-Zone</th>
                    <th class="px-4 py-3 text-right">Prix (FCFA)</th>
                    <th class="px-4 py-3 text-center">Stock</th>
                    <th class="px-4 py-3 text-right">Ajustement Rapide</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($products as $product)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-navy">{{ $product->name }}</div>
                            <div class="text-xs text-slate-500 font-mono">{{ $product->sku }} {{ $product->brand ? "· {$product->brand}" : '' }}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $product->categoryLabel() }}</td>
                        <td class="px-4 py-3">
                            <div class="text-slate-900">{{ $product->wholesaler?->business_name }}</div>
                            <div class="text-xs text-slate-500">{{ $product->wholesaler?->sector_zone }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-semibold tabular-nums">{{ number_format($product->unit_price_xof, 0, ',', ' ') }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold tabular-nums
                                {{ $product->stock_qty === 0 ? 'bg-rose-100 text-rose-800' : ($product->isLowStock() ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800') }}">
                                {{ $product->stock_qty }} {{ $product->unit }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <form method="POST" action="{{ route('products.adjust', $product) }}">
                                    @csrf
                                    <input type="hidden" name="delta" value="-1">
                                    <button type="submit" class="px-2 py-1 rounded bg-slate-200 hover:bg-slate-300 text-xs font-bold">-1</button>
                                </form>
                                <form method="POST" action="{{ route('products.adjust', $product) }}">
                                    @csrf
                                    <input type="hidden" name="delta" value="1">
                                    <button type="submit" class="px-2 py-1 rounded bg-emerald-100 hover:bg-emerald-200 text-emerald-900 text-xs font-bold">+1</button>
                                </form>
                                <form method="POST" action="{{ route('products.adjust', $product) }}">
                                    @csrf
                                    <input type="hidden" name="delta" value="10">
                                    <button type="submit" class="px-2 py-1 rounded bg-tealbrand hover:bg-teal-800 text-white text-xs font-semibold">+10</button>
                                </form>
                                <form method="POST" action="{{ route('products.destroy', $product) }}" onsubmit="return confirm('Supprimer ce produit ?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2 py-1 rounded text-rose-600 hover:bg-rose-50 text-xs">Suppr.</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-500">Aucun produit trouvé.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $products->links() }}</div>
</div>
@endsection
