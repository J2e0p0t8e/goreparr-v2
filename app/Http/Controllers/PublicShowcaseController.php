<?php

namespace App\Http\Controllers;

use App\Models\ServiceOrder;
use App\Services\BusinessShowcaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicShowcaseController extends Controller
{
    public function index(Request $request, BusinessShowcaseService $showcase): View
    {
        $offers = $showcase->activeOffers();
        $profile = $showcase->profile();
        $categories = $offers->pluck('category')->filter()->unique()->values();
        $selectedCategory = trim((string) $request->query('cat', ''));

        $filteredOffers = $selectedCategory !== ''
            ? $offers->where('category', $selectedCategory)->values()
            : $offers;

        /** @var ServiceOrder|null $createdOrder */
        $createdOrder = session('created_order_ref')
            ? ServiceOrder::with('offer')->where('reference', session('created_order_ref'))->first()
            : null;

        return view('offres.index', compact(
            'offers',
            'filteredOffers',
            'categories',
            'selectedCategory',
            'profile',
            'createdOrder'
        ));
    }

    public function storeOrder(Request $request, BusinessShowcaseService $showcase): RedirectResponse
    {
        $validated = $request->validate([
            'order_type' => ['required', 'string', 'in:quote,booking'],
            'service_offer_id' => ['nullable', 'integer', 'exists:service_offers,id'],
            'client_name' => ['required', 'string', 'max:120'],
            'client_phone' => ['required', 'string', 'min:6', 'max:40'],
            'client_email' => ['nullable', 'email', 'max:160'],
            'preferred_slot' => ['nullable', 'string', 'max:140'],
            'brief' => ['required', 'string', 'min:5', 'max:4000'],
        ]);

        $order = $showcase->createOrder([
            ...$validated,
            'source' => 'web',
        ]);

        return redirect()
            ->route('offres.index', ['#confirmation'])
            ->with('created_order_ref', $order->reference)
            ->with('success', "Demande enregistrée sous la référence {$order->reference}.");
    }
}
