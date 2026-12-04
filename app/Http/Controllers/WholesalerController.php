<?php

namespace App\Http\Controllers;

use App\Models\Wholesaler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WholesalerController extends Controller
{
    public function index(): View
    {
        $wholesalers = Wholesaler::withCount('products')->orderBy('sector_zone')->get();

        return view('wholesalers.index', compact('wholesalers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'sector_zone' => ['required', Rule::in(config('goreparr.micro_zones'))],
            'gps_coords' => ['nullable', 'string', 'max:100'],
            'phone_wa' => ['nullable', 'string', 'max:40'],
            'discount_rate' => ['nullable', 'numeric', 'min:0', 'max:0.5'],
            'scanner_pin' => ['nullable', 'string', 'max:12'],
        ]);

        $validated['discount_rate'] = $validated['discount_rate'] ?? 0.15;
        $validated['is_active'] = true;

        Wholesaler::create($validated);

        return redirect()->route('wholesalers.index')->with('success', 'Grossiste partenaire ajouté.');
    }

    public function destroy(Wholesaler $wholesaler): RedirectResponse
    {
        $wholesaler->delete();

        return redirect()->route('wholesalers.index')->with('success', 'Grossiste supprimé.');
    }
}
