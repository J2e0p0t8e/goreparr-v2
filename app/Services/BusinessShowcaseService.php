<?php

namespace App\Services;

use App\Models\BotSetting;
use App\Models\ServiceOffer;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

class BusinessShowcaseService
{
    public function __construct(
        private readonly BotConfigService $configService
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function profile(): array
    {
        $ownerPhone = preg_replace('/\D+/', '', (string) config('bot.owner_number', '')) ?: '2290160698085';
        $mtnNumber = trim($this->configService->getString('business_mtn_number', $ownerPhone));
        $moovNumber = trim($this->configService->getString('business_moov_number', ''));

        return [
            'brand_name' => $this->configService->getString('business_brand_name', 'Jephté · Dev, IA & Bots'),
            'headline' => $this->configService->getString(
                'business_headline',
                'Transforme tes idées en produits rentables : Bots WhatsApp, IA, Web & Design.'
            ),
            'bio' => $this->configService->getString(
                'business_bio',
                'Développeur Full-Stack (Laravel, React), automatisation IA & Bots WhatsApp, Design UI/UX & Motion.'
            ),
            'mtn_number' => $mtnNumber,
            'moov_number' => $moovNumber,
            'payment_instructions' => $this->configService->getString(
                'business_payment_instructions',
                'Paiement par Mobile Money (MTN / Moov) après validation du devis.'
            ),
            'booking_url' => trim($this->configService->getString('business_booking_url', '')),
            'ai_pitch_enabled' => $this->configService->getBool('business_ai_pitch_enabled', true),
            'showcase_url' => rtrim((string) config('app.url', ''), '/') . '/offres',
            'owner_phone' => $ownerPhone,
        ];
    }

    public function saveProfile(array $data): void
    {
        $map = [
            'business_brand_name' => (string) ($data['brand_name'] ?? ''),
            'business_headline' => (string) ($data['headline'] ?? ''),
            'business_bio' => (string) ($data['bio'] ?? ''),
            'business_mtn_number' => preg_replace('/\D+/', '', (string) ($data['mtn_number'] ?? '')) ?? '',
            'business_moov_number' => preg_replace('/\D+/', '', (string) ($data['moov_number'] ?? '')) ?? '',
            'business_payment_instructions' => (string) ($data['payment_instructions'] ?? ''),
            'business_booking_url' => trim((string) ($data['booking_url'] ?? '')),
        ];

        foreach ($map as $key => $val) {
            BotSetting::setValue($key, $val);
        }

        BotSetting::setValue(
            'business_ai_pitch_enabled',
            !empty($data['ai_pitch_enabled']) ? 'true' : 'false'
        );
    }

    /**
     * @return Collection<int, ServiceOffer>
     */
    public function activeOffers(): Collection
    {
        return ServiceOffer::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function resolveOffer(?int $offerId = null, ?string $slugOrQuery = null): ?ServiceOffer
    {
        if ($offerId) {
            return ServiceOffer::find($offerId);
        }

        $needle = trim((string) $slugOrQuery);
        if ($needle === '') {
            return null;
        }

        $exact = ServiceOffer::where('slug', $needle)->first();
        if ($exact) {
            return $exact;
        }

        $lower = mb_strtolower($needle);

        return ServiceOffer::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->first(function (ServiceOffer $offer) use ($lower) {
                return str_contains(mb_strtolower($offer->slug), $lower)
                    || str_contains(mb_strtolower($offer->title), $lower)
                    || str_contains(mb_strtolower($offer->category), $lower);
            });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createOrder(array $data): ServiceOrder
    {
        $offer = $this->resolveOffer(
            isset($data['service_offer_id']) ? (int) $data['service_offer_id'] : null,
            $data['service_slug'] ?? null
        );

        $orderType = in_array($data['order_type'] ?? 'quote', ['quote', 'booking'], true)
            ? (string) $data['order_type']
            : 'quote';

        $order = ServiceOrder::create([
            'reference' => ServiceOrder::generateReference($orderType),
            'service_offer_id' => $offer?->id,
            'order_type' => $orderType,
            'client_name' => trim((string) ($data['client_name'] ?? 'Prospect')),
            'client_phone' => preg_replace('/\s+/', '', (string) ($data['client_phone'] ?? '')),
            'client_email' => !empty($data['client_email']) ? trim((string) $data['client_email']) : null,
            'chat_jid' => !empty($data['chat_jid']) ? trim((string) $data['chat_jid']) : null,
            'source' => ($data['source'] ?? 'web') === 'whatsapp' ? 'whatsapp' : 'web',
            'brief' => trim((string) ($data['brief'] ?? '')),
            'preferred_slot' => !empty($data['preferred_slot']) ? trim((string) $data['preferred_slot']) : null,
            'quoted_amount_fcfa' => $offer?->price_fcfa > 0 ? $offer->price_fcfa : null,
            'paid_amount_fcfa' => 0,
            'status' => 'new',
        ]);

        if ($order->source === 'web') {
            $this->notifyOwnerViaBaileys($order, $offer);
        }

        return $order->load('offer');
    }

    /**
     * @return array{paid_fcfa: int, pending_fcfa: int, active_orders: int, bookings_count: int, active_offers: int}
     */
    public function revenueStats(): array
    {
        return [
            'paid_fcfa' => (int) ServiceOrder::where('status', '!=', 'cancelled')->sum('paid_amount_fcfa'),
            'pending_fcfa' => (int) ServiceOrder::whereIn('status', ['new', 'discussing', 'awaiting_payment'])
                ->whereNotNull('quoted_amount_fcfa')
                ->sum('quoted_amount_fcfa'),
            'active_orders' => ServiceOrder::whereNotIn('status', ['delivered', 'cancelled'])->count(),
            'bookings_count' => ServiceOrder::where('order_type', 'booking')->where('status', '!=', 'cancelled')->count(),
            'active_offers' => ServiceOffer::where('is_active', true)->count(),
        ];
    }

    public function buildAiCatalogPrompt(): string
    {
        $offers = $this->activeOffers();
        if ($offers->isEmpty()) {
            return '';
        }

        $profile = $this->profile();
        $lines = $offers->map(fn (ServiceOffer $o) => sprintf(
            '- [%s] %s (%s, délai %s) : %s',
            $o->slug,
            $o->title,
            $o->formattedPrice(),
            $o->delivery_days ?: 'à définir',
            $o->tagline ?: ''
        ))->implode("\n");

        return "\n\nCATALOGUE DE TES COMPÉTENCES & SERVICES (si on te demande tes tarifs, prestations ou un devis) :\n"
            . $lines
            . "\nVitrine web : " . $profile['showcase_url']
            . "\nCommandes WhatsApp : `!services`, `!commander <code_service> <besoin>`, `!rdv <créneau> - <sujet>`."
            . ($profile['mtn_number'] !== '' ? "\nMobile Money MTN : +{$profile['mtn_number']}." : '')
            . ($profile['moov_number'] !== '' ? " Moov : +{$profile['moov_number']}." : '');
    }

    private function notifyOwnerViaBaileys(ServiceOrder $order, ?ServiceOffer $offer): void
    {
        $baileysUrl = (string) config('bot.baileys_url', '');
        $ownerNumber = preg_replace('/\D+/', '', (string) config('bot.owner_number', ''));
        if ($baileysUrl === '' || $ownerNumber === '') {
            return;
        }

        $kind = $order->order_type === 'booking' ? '📅 *NOUVEAU RDV / APPEL*' : '💼 *NOUVELLE DEMANDE / DEVIS*';
        $text = "{$kind}\n"
            . "🔖 Réf : *{$order->reference}*\n"
            . "👤 Client : {$order->client_name} (+{$order->client_phone})\n"
            . ($offer ? "🧩 Offre : {$offer->title} ({$offer->formattedPrice()})\n" : '')
            . ($order->preferred_slot ? "🕒 Créneau : {$order->preferred_slot}\n" : '')
            . "📝 Besoin : {$order->brief}";

        try {
            Http::timeout(3)
                ->withHeaders(['X-Bot-Token' => (string) config('bot.bot_api_token')])
                ->post($baileysUrl . '/send', [
                    'to' => $ownerNumber . '@s.whatsapp.net',
                    'message' => $text,
                ]);
        } catch (Throwable) {
            // Baileys may be sleeping or disconnected; order stays visible in /work/business.
        }
    }
}
