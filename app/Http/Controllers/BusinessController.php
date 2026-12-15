<?php

namespace App\Http\Controllers;

use App\Models\ServiceOffer;
use App\Models\ServiceOrder;
use App\Services\BusinessShowcaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function index(BusinessShowcaseService $showcase): View
    {
        $offers = ServiceOffer::orderBy('sort_order')->orderBy('id')->get();
        $orders = ServiceOrder::with('offer')->latest('id')->limit(60)->get();
        $profile = $showcase->profile();
        $stats = $showcase->revenueStats();
        $statusLabels = ServiceOrder::STATUS_LABELS;

        return view('business.index', compact('offers', 'orders', 'profile', 'stats', 'statusLabels'));
    }

    public function saveProfile(Request $request, BusinessShowcaseService $showcase): RedirectResponse
    {
        $validated = $request->validate([
            'brand_name' => ['required', 'string', 'max:120'],
            'headline' => ['required', 'string', 'max:240'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'mtn_number' => ['nullable', 'string', 'max:40'],
            'moov_number' => ['nullable', 'string', 'max:40'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
            'booking_url' => ['nullable', 'url', 'max:500'],
        ]);

        $validated['ai_pitch_enabled'] = $request->boolean('ai_pitch_enabled');
        $showcase->saveProfile($validated);

        return back()->with('success', 'Profil commercial et instructions Mobile Money enregistrés.');
    }

    public function storeOffer(Request $request): RedirectResponse
    {
        $validated = $this->validateOffer($request);
        $slug = Str::slug(($validated['slug'] ?? '') ?: $validated['title']);
        if ($slug === '') {
            $slug = 'offre-' . Str::lower(Str::random(5));
        }
        if (ServiceOffer::where('slug', $slug)->exists()) {
            $slug .= '-' . Str::lower(Str::random(3));
        }

        ServiceOffer::create([
            'slug' => $slug,
            'title' => $validated['title'],
            'category' => $validated['category'],
            'price_fcfa' => (int) ($validated['price_fcfa'] ?? 0),
            'price_label' => ($validated['price_label'] ?? null) ?: null,
            'delivery_days' => ($validated['delivery_days'] ?? null) ?: null,
            'tagline' => ($validated['tagline'] ?? null) ?: null,
            'description' => ($validated['description'] ?? null) ?: null,
            'deliverables' => $this->parseDeliverables((string) ($validated['deliverables_raw'] ?? '')),
            'cta_type' => $validated['cta_type'],
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => (int) ($validated['sort_order'] ?? 10),
        ]);

        return back()->with('success', "Offre « {$validated['title']} » ajoutée au catalogue.");
    }

    public function updateOffer(Request $request, ServiceOffer $offer): RedirectResponse
    {
        $validated = $this->validateOffer($request, allowEmptySlug: true);

        $offer->update([
            'title' => $validated['title'],
            'category' => $validated['category'],
            'price_fcfa' => (int) ($validated['price_fcfa'] ?? 0),
            'price_label' => ($validated['price_label'] ?? null) ?: null,
            'delivery_days' => ($validated['delivery_days'] ?? null) ?: null,
            'tagline' => ($validated['tagline'] ?? null) ?: null,
            'description' => ($validated['description'] ?? null) ?: null,
            'deliverables' => $this->parseDeliverables((string) ($validated['deliverables_raw'] ?? '')),
            'cta_type' => $validated['cta_type'],
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($validated['sort_order'] ?? $offer->sort_order),
        ]);

        return back()->with('success', "Offre « {$offer->title} » mise à jour.");
    }

    public function destroyOffer(ServiceOffer $offer): RedirectResponse
    {
        $offer->delete();

        return back()->with('success', 'Offre supprimée.');
    }

    public function updateOrder(Request $request, ServiceOrder $order): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', array_keys(ServiceOrder::STATUS_LABELS))],
            'quoted_amount_fcfa' => ['nullable', 'integer', 'min:0'],
            'paid_amount_fcfa' => ['nullable', 'integer', 'min:0'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'owner_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $order->update([
            'status' => $validated['status'],
            'quoted_amount_fcfa' => $validated['quoted_amount_fcfa'] ?? $order->quoted_amount_fcfa,
            'paid_amount_fcfa' => (int) ($validated['paid_amount_fcfa'] ?? $order->paid_amount_fcfa),
            'payment_method' => $validated['payment_method'] ?: null,
            'owner_notes' => $validated['owner_notes'] ?? null,
        ]);

        return back()->with('success', "Commande {$order->reference} mise à jour.");
    }

    public function destroyOrder(ServiceOrder $order): RedirectResponse
    {
        $order->delete();

        return back()->with('success', 'Demande supprimée.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateOffer(Request $request, bool $allowEmptySlug = false): array
    {
        return $request->validate([
            'slug' => [$allowEmptySlug ? 'nullable' : 'nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:140'],
            'category' => ['required', 'string', 'max:80'],
            'price_fcfa' => ['nullable', 'integer', 'min:0'],
            'price_label' => ['nullable', 'string', 'max:120'],
            'delivery_days' => ['nullable', 'string', 'max:60'],
            'tagline' => ['nullable', 'string', 'max:220'],
            'description' => ['nullable', 'string', 'max:4000'],
            'deliverables_raw' => ['nullable', 'string', 'max:4000'],
            'cta_type' => ['required', 'string', 'in:order,booking'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function parseDeliverables(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];

        return array_values(array_filter(array_map('trim', $lines)));
    }
}
