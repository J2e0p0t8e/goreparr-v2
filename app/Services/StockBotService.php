<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockInquiry;
use App\Models\StockMovement;
use App\Models\WhatsappConversationMessage;
use App\Models\Wholesaler;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StockBotService
{
    public function __construct(
        private readonly NvidiaAiService $nvidia
    ) {}
    private const STOP_WORDS = [
        'bonjour', 'bonsoir', 'salut', 'coucou', 'hello', 'hi', 'yo', 'hey', 'svp', 'sil', 'vous', 'plait',
        'est', 'ce', 'que', 'qu', 'avez', 'avoir', 'as', 'tu', 'il', 'y', 'a', 'disponible', 'disponibles',
        'disponibel', 'dispo', 'stock', 'en', 'de', 'du', 'des', 'le', 'la', 'les', 'un', 'une', 'pour',
        'dans', 'sur', 'chez', 'prix', 'combien', 'coute', 'coutent', 'tarif', 'je', 'cherche',
        'voudrais', 'besoin', 'avoir', 'produit', 'piece', 'pieces', 'merci', 'goreparr',
        'silvousplait', 'stp', 'ou', 'trouver', 'acheter', 'disponibilite', 'ya', 'y-a-t-il',
    ];

    private const ZONE_ALIASES = [
        'godomey' => 'Godomey/Togoudo',
        'togoudo' => 'Godomey/Togoudo',
        'calavi' => 'Calavi/Tankpè',
        'abomey-calavi' => 'Calavi/Tankpè',
        'tankpe' => 'Calavi/Tankpè',
        'fidjrosse' => 'Fidjrossè/Haie Vive',
        'haie vive' => 'Fidjrossè/Haie Vive',
        'haievive' => 'Fidjrossè/Haie Vive',
        'cotonou' => 'Cotonou Centre',
        'centre' => 'Cotonou Centre',
        'akpakpa' => 'Akpakpa',
        'porto' => 'Porto-Novo',
        'porto-novo' => 'Porto-Novo',
        'portonovo' => 'Porto-Novo',
    ];

    /**
     * Process an incoming WhatsApp message and return the bot reply + inquiry log.
     *
     * @return array{reply: string, matched_count: int, detected_zone: ?string, inquiry_id: int, ai_used: bool}
     */
    public function handleIncomingMessage(string $phoneWa, string $messageText, ?string $senderName = null): array
    {
        $startedAt = microtime(true);
        $cleanText = trim($messageText);
        $normalized = $this->normalize($cleanText);
        $normalizedPhone = preg_replace('/\D+/', '', $phoneWa) ?? $phoneWa;
        $detectedZone = $this->detectZone($normalized);
        $userName = $this->formatUserName($senderName);
        $matchedIds = [];
        $aiUsed = false;

        $history = $this->loadConversationHistory($normalizedPhone);

        if ($cleanText === '' || $this->isGreetingOrHelp($normalized)) {
            $reply = $this->buildWelcomeMessage($userName);
        } elseif (str_starts_with($normalized, '!')) {
            $reply = $this->handleCommand($cleanText, $normalized, $normalizedPhone, $userName, $matchedIds);
        } elseif ($this->nvidia->isActive()) {
            // Fast path: if local search already finds a clear match, reply in <10ms without waiting for LLM
            $localTokens = $this->extractSearchTokens($normalized, $detectedZone);
            $fastMatches = !empty($localTokens) ? $this->findMatchingProducts($localTokens, $detectedZone) : collect();

            if ($fastMatches->isNotEmpty() && count($localTokens) >= 1) {
                $matchedIds = $fastMatches->pluck('id')->all();
                $reply = $this->formatProductsReply($fastMatches, $cleanText, $detectedZone, $userName);
            } else {
                $aiResult = $this->handleWithNvidia($cleanText, $normalized, $detectedZone, $history, $userName, $matchedIds);
                if ($aiResult !== null) {
                    $reply = $aiResult['reply'];
                    $detectedZone = $aiResult['zone'] ?? $detectedZone;
                    $aiUsed = true;
                } else {
                    $reply = $this->handleDeterministic($cleanText, $normalized, $detectedZone, $userName, $matchedIds);
                }
            }
        } else {
            $reply = $this->handleDeterministic($cleanText, $normalized, $detectedZone, $userName, $matchedIds);
        }

        $this->storeConversationTurn($normalizedPhone, $cleanText, $reply);

        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

        $inquiry = StockInquiry::create([
            'phone_wa' => $normalizedPhone,
            'sender_name' => $senderName,
            'query_text' => $cleanText,
            'detected_zone' => $detectedZone,
            'matched_count' => count($matchedIds),
            'matched_product_ids' => $matchedIds,
            'reply_text' => $reply,
            'response_time_ms' => $elapsedMs,
            'ai_used' => $aiUsed,
        ]);

        return [
            'reply' => $reply,
            'matched_count' => count($matchedIds),
            'detected_zone' => $detectedZone,
            'inquiry_id' => $inquiry->id,
            'ai_used' => $aiUsed,
        ];
    }

    private function handleDeterministic(string $cleanText, string $normalized, ?string $detectedZone, ?string $userName, array &$matchedIds): string
    {
        if ($this->isGreetingOrHelp($normalized)) {
            return $this->buildWelcomeMessage($userName);
        }
        if (preg_match('/^(1|2|3|4|5)$/', $normalized, $m)) {
            $categoryKeys = array_keys(config('goreparr.categories'));
            $catKey = $categoryKeys[((int) $m[1]) - 1] ?? null;
            return $catKey ? $this->buildCategoryListing($catKey, $matchedIds) : $this->buildWelcomeMessage($userName);
        }
        if (str_contains($normalized, 'catalogue') || str_contains($normalized, 'liste des produits')) {
            return $this->buildCatalogOverview();
        }
        if (str_contains($normalized, 'zones') || str_contains($normalized, 'micro-zones') || str_contains($normalized, 'secteurs')) {
            return $this->buildZonesMessage();
        }

        return $this->searchAndFormatReply($cleanText, $normalized, $detectedZone, $userName, $matchedIds);
    }

    /**
     * @param array<int, array{role: string, content: string}> $history
     * @return array{reply: string, zone: ?string}|null
     */
    private function handleWithNvidia(
        string $cleanText,
        string $normalized,
        ?string $detectedZone,
        array $history,
        ?string $userName,
        array &$matchedIds
    ): ?array {
        $analysis = $this->nvidia->analyzeMessage($cleanText, $history);
        if ($analysis === null) {
            return null;
        }

        $effectiveZone = $detectedZone ?: ($analysis['zone'] ?? null);
        $category = $analysis['category'] ?? null;
        $intent = $analysis['intent'] ?? 'check_stock';
        $productLabel = $analysis['product_label'] ?? null;
        $aiTokens = array_map(fn ($t) => $this->normalize($t), $analysis['search_terms'] ?? []);
        $localTokens = $this->extractSearchTokens($normalized, $effectiveZone);
        $mergedTokens = array_values(array_unique(array_filter(array_merge($aiTokens, $localTokens))));

        if ($intent === 'list_zones') {
            return [
                'reply' => $this->buildZonesMessage(),
                'zone' => $effectiveZone,
            ];
        }

        if ($intent === 'list_category' && $category) {
            return [
                'reply' => $this->buildCategoryListing($category, $matchedIds),
                'zone' => $effectiveZone,
            ];
        }

        if ($intent === 'general_chat') {
            return [
                'reply' => $this->buildWelcomeMessage($userName),
                'zone' => $effectiveZone,
            ];
        }

        $matchedProducts = collect();
        if (!empty($mergedTokens)) {
            $matchedProducts = $this->findMatchingProducts($mergedTokens, $effectiveZone, $category);
        } elseif ($category) {
            $matchedProducts = Product::with('wholesaler')
                ->where('is_active', true)
                ->where('category', $category)
                ->orderByDesc('stock_qty')
                ->limit(5)
                ->get();
        }

        if ($matchedProducts->isEmpty()) {
            $label = $productLabel ?: $this->extractCleanLabel($cleanText, $effectiveZone);
            return [
                'reply' => $this->buildNotFoundMessage($label, $effectiveZone, $userName),
                'zone' => $effectiveZone,
            ];
        }

        $matchedIds = $matchedProducts->pluck('id')->all();

        return [
            'reply' => $this->formatProductsReply($matchedProducts, $cleanText, $effectiveZone, $userName),
            'zone' => $effectiveZone,
        ];
    }

    private function handleCommand(string $raw, string $normalized, string $phone, ?string $userName, array &$matchedIds): string
    {
        $parts = preg_split('/\s+/', trim($raw), 2);
        $cmd = strtolower($parts[0] ?? '');
        $arg = trim($parts[1] ?? '');

        return match ($cmd) {
            '!aide', '!help', '!menu' => $this->buildCommandsHelp($userName),
            '!liste', '!produits' => $this->buildAllStockListing($matchedIds),
            '!catalogue', '!cat' => $arg !== '' ? $this->buildCategoryListing($this->resolveCategory($arg), $matchedIds) : $this->buildCatalogOverview(),
            '!categorie' => $this->buildCategoryListing($this->resolveCategory($arg), $matchedIds),
            '!zones' => $this->buildZonesMessage(),
            '!dispo', '!check' => $arg !== ''
                ? $this->searchAndFormatReply($arg, $this->normalize($arg), $this->detectZone($this->normalize($arg)), $userName, $matchedIds)
                : $this->buildWelcomeMessage($userName),
            '!stock' => $arg === ''
                ? $this->buildAllStockListing($matchedIds)
                : $this->handleAdminStockUpdate($arg, $phone),
            '!rupture' => $this->handleAdminLowStock($phone),
            '!stats' => $this->handleAdminStats($phone),
            '!ajout' => $this->handleAdminAddProduct($arg, $phone),
            default => $this->prefixFor($userName) . " la commande {$cmd} n'est pas reconnue. Tapez *!aide* pour voir les commandes.",
        };
    }

    private function searchAndFormatReply(string $raw, string $normalized, ?string $detectedZone, ?string $userName, array &$matchedIds): string
    {
        $tokens = $this->extractSearchTokens($normalized, $detectedZone);

        if (empty($tokens)) {
            return $this->buildWelcomeMessage($userName);
        }

        $topProducts = $this->findMatchingProducts($tokens, $detectedZone);

        if ($topProducts->isEmpty()) {
            return $this->buildNotFoundMessage($this->extractCleanLabel($raw, $detectedZone), $detectedZone, $userName);
        }

        $matchedIds = $topProducts->pluck('id')->all();

        return $this->formatProductsReply($topProducts, $raw, $detectedZone, $userName);
    }

    private function findMatchingProducts(array $tokens, ?string $detectedZone, ?string $categoryFilter = null): Collection
    {
        // Exact SKU match first
        $skuCandidate = strtoupper(str_replace(' ', '', implode('', $tokens)));
        $exactSku = Product::with('wholesaler')
            ->where('is_active', true)
            ->whereRaw('UPPER(sku) = ?', [$skuCandidate])
            ->first();

        if ($exactSku) {
            return collect([$exactSku]);
        }

        $query = Product::with('wholesaler')->where('is_active', true);
        if ($categoryFilter && array_key_exists($categoryFilter, config('goreparr.categories', []))) {
            $query->where('category', $categoryFilter);
        }
        $allProducts = $query->get();

        // If category filter yielded nothing, broaden to all active products
        if ($allProducts->isEmpty() && $categoryFilter) {
            $allProducts = Product::with('wholesaler')->where('is_active', true)->get();
        }

        $scored = $allProducts->map(function (Product $product) use ($tokens, $detectedZone) {
            $normSku = $this->normalize($product->sku);
            $normName = $this->normalize($product->name);
            $haystack = $this->normalize(implode(' ', [
                $product->sku,
                $product->name,
                $product->brand ?? '',
                $product->category,
                $product->keywords ?? '',
                $product->description ?? '',
            ]));

            $score = 0;
            $matchedTokens = 0;

            foreach ($tokens as $token) {
                if ($token === '') {
                    continue;
                }
                if ($this->tokenMatches($normSku, $token)) {
                    $score += 12;
                    $matchedTokens++;
                } elseif ($this->tokenMatches($normName, $token)) {
                    $score += 8;
                    $matchedTokens++;
                } elseif ($this->tokenMatches($haystack, $token)) {
                    $score += 5;
                    $matchedTokens++;
                }
            }

            if ($matchedTokens === 0) {
                return null;
            }

            if ($matchedTokens === count($tokens)) {
                $score += 12;
            }

            if ($detectedZone && $product->wholesaler && $product->wholesaler->sector_zone === $detectedZone) {
                $score += 15;
            }

            if ($product->stock_qty > 0) {
                $score += 3;
            }

            return ['product' => $product, 'score' => $score, 'matched_tokens' => $matchedTokens];
        })->filter()->sortByDesc('score')->values();

        if ($scored->isNotEmpty()) {
            $maxMatched = $scored->max('matched_tokens');
            if ($maxMatched >= 2) {
                $minRequired = max(2, (int) ceil($maxMatched * 0.6));
                $scored = $scored->filter(fn ($row) => $row['matched_tokens'] >= $minRequired)->values();
            }
        }

        if ($scored->isEmpty()) {
            return collect();
        }

        $topProducts = $scored->take(5)->pluck('product');

        if ($detectedZone) {
            $inZone = $topProducts->filter(fn (Product $p) => $p->wholesaler?->sector_zone === $detectedZone);
            if ($inZone->isNotEmpty()) {
                $topProducts = $inZone;
            }
        }

        return $topProducts->values();
    }

    /**
     * @return array<int, array{role: string, content: string}>
     */
    private function loadConversationHistory(string $phone): array
    {
        $limit = max(2, (int) config('goreparr.nvidia.history_limit', 8));

        return WhatsappConversationMessage::where('phone_wa', $phone)
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['role', 'content'])
            ->reverse()
            ->values()
            ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content])
            ->all();
    }

    private function storeConversationTurn(string $phone, string $userMsg, string $botReply): void
    {
        if ($userMsg !== '') {
            WhatsappConversationMessage::create([
                'phone_wa' => $phone,
                'role' => 'user',
                'content' => $userMsg,
            ]);
        }

        if ($botReply !== '') {
            WhatsappConversationMessage::create([
                'phone_wa' => $phone,
                'role' => 'assistant',
                'content' => $botReply,
            ]);
        }

        // Keep conversation table lean (max 30 recent messages per phone)
        $keepIds = WhatsappConversationMessage::where('phone_wa', $phone)
            ->orderByDesc('id')
            ->limit(30)
            ->pluck('id');

        if ($keepIds->count() === 30) {
            WhatsappConversationMessage::where('phone_wa', $phone)
                ->whereNotIn('id', $keepIds)
                ->delete();
        }
    }

    private function formatProductsReply(Collection $products, string $query, ?string $detectedZone, ?string $userName = null): string
    {
        $prefix = $this->prefixFor($userName);
        $available = $products->filter(fn (Product $p) => $p->stock_qty > 0);
        $outOfStock = $products->filter(fn (Product $p) => $p->stock_qty <= 0);

        $lines = [];

        if ($available->count() === 1 && $outOfStock->isEmpty()) {
            /** @var Product $product */
            $product = $available->first();
            $wholesaler = $product->wholesaler;
            $zone = $wholesaler?->sector_zone ?? 'Grand Nokoué';
            $wholesalerName = $wholesaler?->business_name ?? 'notre grossiste partenaire';

            return "{$prefix} le produit que vous demandez (*{$product->name}*, réf. {$product->sku}) est disponible en stock ({$product->stock_qty} {$product->unit}) à {$product->formattedPrice()}, chez {$wholesalerName} dans la zone {$zone}.";
        }

        if ($available->isNotEmpty()) {
            $lines[] = $detectedZone
                ? "{$prefix} voici les produits disponibles dans la zone {$detectedZone} :"
                : "{$prefix} voici les produits disponibles pour votre demande :";

            foreach ($available as $product) {
                $wholesaler = $product->wholesaler;
                $zone = $wholesaler?->sector_zone ?? 'Grand Nokoué';
                $wholesalerName = $wholesaler?->business_name ?? 'grossiste partenaire';

                $lines[] = "- *{$product->name}* ({$product->sku}) : {$product->stock_qty} {$product->unit} à {$product->formattedPrice()} — zone {$zone} ({$wholesalerName})";
            }

            if ($outOfStock->isNotEmpty()) {
                $lines[] = '';
                $lines[] = 'Produits actuellement en rupture pour cette recherche :';
                foreach ($outOfStock as $p) {
                    $zone = $p->wholesaler?->sector_zone ?? 'Grand Nokoué';
                    $lines[] = "- {$p->name} ({$p->sku}) dans la zone {$zone}";
                }
            }
        } else {
            /** @var Product $firstOut */
            $firstOut = $outOfStock->first();
            $firstZone = $firstOut->wholesaler?->sector_zone ?? 'Grand Nokoué';

            if ($outOfStock->count() === 1) {
                $lines[] = "{$prefix} le produit que vous demandez (*{$firstOut->name}*, réf. {$firstOut->sku}) est actuellement indisponible (en rupture de stock dans la zone {$firstZone}).";
            } else {
                $lines[] = "{$prefix} les produits demandés sont actuellement indisponibles (en rupture de stock) :";
                foreach ($outOfStock as $p) {
                    $zone = $p->wholesaler?->sector_zone ?? 'Grand Nokoué';
                    $lines[] = "- *{$p->name}* ({$p->sku}) dans la zone {$zone}";
                }
            }

            $alternatives = Product::with('wholesaler')
                ->where('is_active', true)
                ->where('category', $firstOut->category)
                ->where('stock_qty', '>', 0)
                ->limit(3)
                ->get();

            if ($alternatives->isNotEmpty()) {
                $lines[] = '';
                $lines[] = 'À la place, nous avons en stock :';
                foreach ($alternatives as $alt) {
                    $lines[] = "- *{$alt->name}* ({$alt->sku}) à {$alt->formattedPrice()} ({$alt->stock_qty} {$alt->unit} dispo dans la zone {$alt->wholesaler?->sector_zone})";
                }
            }
        }

        return implode("\n", $lines);
    }

    private function buildNotFoundMessage(string $label, ?string $zone, ?string $userName = null): string
    {
        $prefix = $this->prefixFor($userName);
        $clean = trim($label) !== '' ? trim($label) : 'ce produit';

        return $zone
            ? "{$prefix} le produit que vous demandez (*{$clean}*) est indisponible dans la zone {$zone} pour le moment."
            : "{$prefix} le produit que vous demandez (*{$clean}*) est indisponible dans notre stock pour le moment.";
    }

    private function extractCleanLabel(string $raw, ?string $detectedZone): string
    {
        $tokens = $this->extractSearchTokens($this->normalize($raw), $detectedZone);
        return !empty($tokens) ? implode(' ', $tokens) : trim($raw, " ?!.");
    }

    private function buildWelcomeMessage(?string $userName = null): string
    {
        $prefix = $this->prefixFor($userName);
        return "{$prefix} veuillez préciser le nom ou la référence du produit que vous demandez (par exemple : gaz R410, disjoncteur 32A à Akpakpa, ou mitigeur).";
    }

    private function buildCommandsHelp(?string $userName = null): string
    {
        $prefix = $this->prefixFor($userName);
        return "{$prefix} voici les commandes disponibles :\n"
            . "- *!stock* ou *!liste* : afficher tout le stock disponible\n"
            . "- *!catalogue* : voir les catégories de produits\n"
            . "- *!categorie <nom>* : lister une catégorie (froid, plomberie, electricite, mecanique, serrurerie)\n"
            . "- *!zones* : voir les 6 zones couvertes\n"
            . "- *!dispo <produit>* : vérifier la disponibilité d'un produit";
    }

    private function buildAllStockListing(array &$matchedIds): string
    {
        $products = Product::with('wholesaler')
            ->where('is_active', true)
            ->orderBy('category')
            ->orderByDesc('stock_qty')
            ->get();

        if ($products->isEmpty()) {
            return 'Aucun produit enregistré en stock pour le moment.';
        }

        $matchedIds = $products->pluck('id')->all();
        $lines = ['Voici l\'état actuel du stock :'];

        foreach ($products as $p) {
            $zone = $p->wholesaler?->sector_zone ?? 'Grand Nokoué';
            $etat = $p->stock_qty > 0
                ? "{$p->stock_qty} {$p->unit} à {$p->formattedPrice()}"
                : 'en rupture';
            $lines[] = "- *{$p->name}* ({$p->sku}) : {$etat} — zone {$zone}";
        }

        return implode("\n", $lines);
    }

    private function formatUserName(?string $senderName): ?string
    {
        if (!$senderName) {
            return null;
        }

        $trimmed = trim($senderName);
        if ($trimmed === '' || in_array($trimmed, ['API Check', 'Simulateur Web'], true)) {
            return null;
        }

        // Remove decorative ASCII symbols like ":-:" often added in WhatsApp names
        $cleaned = trim((string) preg_replace('/[:\-_=~*`]+/', ' ', $trimmed));
        $cleaned = trim((string) preg_replace('/\s+/', ' ', $cleaned));

        return $cleaned !== '' ? $cleaned : $trimmed;
    }

    private function prefixFor(?string $userName): string
    {
        return $userName ? "{$userName}," : 'Bonjour,';
    }

    private function buildCatalogOverview(): string
    {
        $counts = Product::query()
            ->select('category', DB::raw('COUNT(*) as total'), DB::raw('SUM(CASE WHEN stock_qty > 0 THEN 1 ELSE 0 END) as available'))
            ->where('is_active', true)
            ->groupBy('category')
            ->get()
            ->keyBy('category');

        $lines = ['Voici les catégories en stock :'];
        foreach (config('goreparr.categories') as $key => $label) {
            $stat = $counts->get($key);
            $avail = (int) ($stat->available ?? 0);
            $total = (int) ($stat->total ?? 0);
            $lines[] = "- *{$label}* : {$avail}/{$total} disponibles (!categorie {$key})";
        }
        $lines[] = "\nTapez !categorie froid (par exemple) ou !stock pour voir toute la liste.";

        return implode("\n", $lines);
    }

    private function buildCategoryListing(?string $categoryKey, array &$matchedIds): string
    {
        $categories = config('goreparr.categories');
        if (!$categoryKey || !isset($categories[$categoryKey])) {
            return 'Catégorie non reconnue. Catégories disponibles : ' . implode(', ', array_keys($categories)) . '.';
        }

        $products = Product::with('wholesaler')
            ->where('is_active', true)
            ->where('category', $categoryKey)
            ->orderByDesc('stock_qty')
            ->limit(10)
            ->get();

        if ($products->isEmpty()) {
            return "Aucun produit enregistré dans la catégorie {$categories[$categoryKey]}.";
        }

        $matchedIds = $products->pluck('id')->all();
        $lines = ["Stock *{$categories[$categoryKey]}* :"];

        foreach ($products as $p) {
            $etat = $p->stock_qty > 0 ? "{$p->stock_qty} {$p->unit} à {$p->formattedPrice()}" : 'en rupture';
            $lines[] = "- *{$p->name}* ({$p->sku}) : {$etat} — zone {$p->wholesaler?->sector_zone}";
        }

        return implode("\n", $lines);
    }

    private function buildZonesMessage(): string
    {
        $wholesalers = Wholesaler::where('is_active', true)->get()->groupBy('sector_zone');
        $lines = ['Les 6 zones couvertes :'];

        foreach (config('goreparr.micro_zones') as $idx => $zone) {
            $num = $idx + 1;
            $partners = $wholesalers->get($zone, collect())->pluck('business_name')->implode(', ');
            $partnerInfo = $partners !== '' ? $partners : 'Couverture active';
            $lines[] = "{$num}. *{$zone}* — {$partnerInfo}";
        }

        return implode("\n", $lines);
    }

    private function handleAdminStockUpdate(string $arg, string $phone): string
    {
        if (!$this->isAdmin($phone)) {
            return "🔒 Commande réservée aux administrateurs et gestionnaires de stock GoRéparr.";
        }

        if (!preg_match('/^([A-Za-z0-9\-_]+)\s+([+-]?\d+)$/', trim($arg), $m)) {
            return "ℹ️ Format : *!stock <SKU> <quantité>* (ou `+5` / `-2`)\nExemple : `!stock CLIM-R410-11KG 20`";
        }

        $sku = strtoupper($m[1]);
        $qtyToken = $m[2];

        $product = Product::whereRaw('UPPER(sku) = ?', [$sku])->first();
        if (!$product) {
            return "❌ SKU introuvable : `{$sku}`";
        }

        $previous = $product->stock_qty;
        if (str_starts_with($qtyToken, '+') || str_starts_with($qtyToken, '-')) {
            $delta = (int) $qtyToken;
            $newQty = max(0, $previous + $delta);
            $type = $delta >= 0 ? 'in' : 'out';
            $diff = abs($delta);
        } else {
            $newQty = max(0, (int) $qtyToken);
            $type = 'adjust';
            $diff = abs($newQty - $previous);
        }

        $product->update(['stock_qty' => $newQty]);

        StockMovement::create([
            'product_id' => $product->id,
            'type' => $type,
            'quantity' => $diff,
            'previous_qty' => $previous,
            'new_qty' => $newQty,
            'reason' => 'Mise à jour via WhatsApp Bot',
            'actor_phone' => $phone,
        ]);

        return "✅ Stock mis à jour pour *{$product->name}* (`{$product->sku}`)\n"
            . "Ancien stock : {$previous} → Nouveau stock : *{$newQty} {$product->unit}(s)*";
    }

    private function handleAdminLowStock(string $phone): string
    {
        if (!$this->isAdmin($phone)) {
            return "🔒 Commande réservée aux administrateurs GoRéparr.";
        }

        $low = Product::with('wholesaler')
            ->where('is_active', true)
            ->whereColumn('stock_qty', '<=', 'min_threshold')
            ->orderBy('stock_qty')
            ->get();

        if ($low->isEmpty()) {
            return "✅ Aucun produit en rupture ou sous le seuil d'alerte.";
        }

        $lines = ["⚠️ *Produits en rupture ou seuil bas ({$low->count()}) :*"];
        foreach ($low as $p) {
            $icon = $p->stock_qty === 0 ? '🔴' : '🟡';
            $lines[] = "{$icon} *{$p->name}* (`{$p->sku}`) — *{$p->stock_qty}* (seuil: {$p->min_threshold}) | {$p->wholesaler?->business_name}";
        }

        return implode("\n", $lines);
    }

    private function handleAdminStats(string $phone): string
    {
        if (!$this->isAdmin($phone)) {
            return "🔒 Commande réservée aux administrateurs GoRéparr.";
        }

        $totalProducts = Product::where('is_active', true)->count();
        $inStock = Product::where('is_active', true)->where('stock_qty', '>', 0)->count();
        $outStock = $totalProducts - $inStock;
        $todayInquiries = StockInquiry::whereDate('created_at', today())->count();
        $stockValue = Product::where('is_active', true)->get()->sum(fn (Product $p) => $p->stock_qty * $p->unit_price_xof);

        return "📊 *Statistiques Stock GoRéparr V2*\n"
            . "• Références actives : *{$totalProducts}* ({$inStock} dispo / {$outStock} rupture)\n"
            . "• Valeur totale stock : *" . number_format($stockValue, 0, ',', ' ') . " FCFA*\n"
            . "• Demandes WhatsApp aujourd'hui : *{$todayInquiries}*";
    }

    private function handleAdminAddProduct(string $arg, string $phone): string
    {
        if (!$this->isAdmin($phone)) {
            return "🔒 Commande réservée aux administrateurs GoRéparr.";
        }

        $parts = array_map('trim', explode('|', $arg));
        if (count($parts) < 5) {
            return "ℹ️ Format : *!ajout SKU | Nom | Catégorie | Prix_FCFA | Quantité | [Zone]*\n"
                . "Exemple : `!ajout ELEC-PRIS-16A | Prise Étanche 16A | electricite | 3500 | 20 | Akpakpa`";
        }

        [$sku, $name, $catInput, $priceRaw, $qtyRaw] = $parts;
        $zoneInput = $parts[5] ?? null;
        $category = $this->resolveCategory($catInput) ?? 'froid';
        $price = max(0, (int) preg_replace('/\D+/', '', $priceRaw));
        $qty = max(0, (int) preg_replace('/\D+/', '', $qtyRaw));

        $wholesaler = null;
        if ($zoneInput) {
            $detected = $this->detectZone($this->normalize($zoneInput)) ?? $zoneInput;
            $wholesaler = Wholesaler::where('sector_zone', $detected)->first();
        }
        $wholesaler ??= Wholesaler::first();

        if (!$wholesaler) {
            return "❌ Aucun grossiste configuré en base.";
        }

        $product = Product::updateOrCreate(
            ['sku' => strtoupper($sku)],
            [
                'wholesaler_id' => $wholesaler->id,
                'name' => $name,
                'category' => $category,
                'unit_price_xof' => $price,
                'stock_qty' => $qty,
                'keywords' => strtolower($name . ' ' . $category),
                'is_active' => true,
            ]
        );

        return "✅ Produit enregistré : *{$product->name}* (`{$product->sku}`)\n"
            . "• Prix : *{$product->formattedPrice()}* | Stock : *{$product->stock_qty}*\n"
            . "• Grossiste : {$wholesaler->business_name} ({$wholesaler->sector_zone})";
    }

    private function isAdmin(string $normalizedPhone): bool
    {
        $admins = config('goreparr.admin_phones', []);
        if (empty($admins)) {
            return false;
        }

        foreach ($admins as $admin) {
            if ($admin !== '' && ($normalizedPhone === $admin || str_ends_with($normalizedPhone, $admin))) {
                return true;
            }
        }

        return false;
    }

    private function isGreetingOrHelp(string $normalized): bool
    {
        $stripped = trim((string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $normalized));
        $stripped = trim((string) preg_replace('/\s+/', ' ', $stripped));

        $greetings = [
            'bonjour', 'bonsoir', 'bjr', 'bsr', 'salut', 'slt', 'hello', 'hi', 'hey',
            'yo', 'wesh', 'coucou', 'cc', 'ca va', 'menu', 'aide', 'help', 'start', 'info', 'merci',
        ];

        return in_array($stripped, $greetings, true);
    }

    private function detectZone(string $normalized): ?string
    {
        foreach (self::ZONE_ALIASES as $alias => $zone) {
            if (str_contains($normalized, $alias)) {
                return $zone;
            }
        }

        return null;
    }

    private function resolveCategory(string $input): ?string
    {
        $norm = $this->normalize($input);
        if (str_contains($norm, 'froid') || str_contains($norm, 'clim')) {
            return 'froid';
        }
        if (str_contains($norm, 'plomb')) {
            return 'plomberie';
        }
        if (str_contains($norm, 'elec')) {
            return 'electricite';
        }
        if (str_contains($norm, 'meca') || str_contains($norm, 'auto')) {
            return 'mecanique';
        }
        if (str_contains($norm, 'serr')) {
            return 'serrurerie';
        }

        return array_key_exists($norm, config('goreparr.categories')) ? $norm : null;
    }

    private function extractSearchTokens(string $normalized, ?string $detectedZone): array
    {
        $zoneWords = ['godomey', 'togoudo', 'calavi', 'tankpe', 'fidjrosse', 'haie', 'vive', 'cotonou', 'centre', 'akpakpa', 'porto', 'novo'];
        $rawTokens = preg_split('/[\s,;?!.\'"]+/', $normalized, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter($rawTokens, function (string $token) use ($zoneWords, $detectedZone) {
            if (mb_strlen($token) < 2) {
                return false;
            }
            if (in_array($token, self::STOP_WORDS, true)) {
                return false;
            }
            if ($detectedZone && in_array($token, $zoneWords, true)) {
                return false;
            }
            return true;
        }));
    }

    private function tokenMatches(string $haystack, string $token): bool
    {
        if (ctype_digit($token) || mb_strlen($token) <= 3) {
            return preg_match('/(?<![a-z0-9])' . preg_quote($token, '/') . '(?![a-z0-9])/i', $haystack) === 1;
        }

        return str_contains($haystack, $token);
    }

    private function normalize(string $text): string
    {
        return strtolower(trim(Str::ascii($text)));
    }
}
