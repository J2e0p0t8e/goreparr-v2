<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class NvidiaAiService
{
    public function isEnabled(): bool
    {
        return (bool) config('goreparr.nvidia.enabled', true);
    }

    public function getApiKey(): string
    {
        return trim((string) config('goreparr.nvidia.api_key', ''));
    }

    public function getModel(): string
    {
        return (string) config('goreparr.nvidia.model', 'nvidia/nemotron-3.5-lightning-30b-a3b');
    }

    public function isActive(): bool
    {
        return $this->isEnabled() && $this->getApiKey() !== '';
    }

    public function maskedApiKey(): ?string
    {
        $key = $this->getApiKey();
        if ($key === '') {
            return null;
        }
        if (strlen($key) <= 10) {
            return str_repeat('•', strlen($key));
        }

        return substr($key, 0, 6) . '••••••' . substr($key, -4);
    }

    /**
     * Step 1: Understand client intent, product keywords, category and Grand Nokoué micro-zone.
     *
     * @param array<int, array{role: string, content: string}> $history
     * @return array{intent: string, product_label: ?string, search_terms: array<int, string>, category: ?string, zone: ?string}|null
     */
    public function analyzeMessage(string $message, array $history = []): ?array
    {
        if (!$this->isActive()) {
            return null;
        }

        $zones = implode(', ', config('goreparr.micro_zones', []));
        $categories = implode(', ', array_keys(config('goreparr.categories', [])));

        $systemPrompt = <<<PROMPT
Tu es le module d'analyse d'intention de GoRéparr V2 (plateforme de dépannage technique et pièces détachées au Bénin - Grand Nokoué).
Analyse le dernier message du client en tenant compte de l'historique de conversation.
Réponds UNIQUEMENT par un objet JSON valide (sans markdown, sans texte autour) avec exactement cette structure :
{
  "intent": "check_stock" | "list_category" | "list_zones" | "general_chat",
  "product_label": null | "nom court et propre du produit demandé sans mots comme disponible/prix/bonjour",
  "search_terms": ["mot1", "mot2"],
  "category": null | "froid" | "plomberie" | "electricite" | "mecanique" | "serrurerie",
  "zone": null | "Godomey/Togoudo" | "Calavi/Tankpè" | "Fidjrossè/Haie Vive" | "Cotonou Centre" | "Akpakpa" | "Porto-Novo"
}

Règles :
- Si le message est une salutation ou expression sociale ("yo", "hey", "salut", "bonjour", "ça va", "merci", "ok", etc.) SANS demande de produit, mets OBLIGATOIREMENT intent="general_chat", product_label=null, search_terms=[].
- Si le client demande un produit (même hors catalogue comme "grain de beauté" ou "télé smart"), mets intent="check_stock", product_label="grain de beauté" (sans "disponible" ni "?"), search_terms=["grain", "beaute"].
- Si le client décrit une panne (ex: "mon climatiseur ne refroidit plus"), mets intent="check_stock", product_label="pièce climatiseur / gaz réfrigérant", et déduis les pièces probables dans search_terms + category.
- Si le client donne juste une zone ou précise un choix par rapport au message précédent, réutilise le produit évoqué dans l'historique.
- Catégories valides : {$categories}.
- Zones valides : {$zones}.
PROMPT;

        $messages = array_merge(
            [['role' => 'system', 'content' => $systemPrompt]],
            array_slice($history, -6),
            [['role' => 'user', 'content' => $message]]
        );

        $raw = $this->chatCompletion($messages, temperature: 0.1, maxTokens: 200);
        if (!$raw) {
            return null;
        }

        $decoded = $this->decodeJson($raw);
        if (!is_array($decoded)) {
            return null;
        }

        return [
            'intent' => (string) ($decoded['intent'] ?? 'check_stock'),
            'product_label' => isset($decoded['product_label']) && is_string($decoded['product_label']) && trim($decoded['product_label']) !== ''
                ? trim($decoded['product_label'])
                : null,
            'search_terms' => array_values(array_filter(array_map('strval', (array) ($decoded['search_terms'] ?? [])))),
            'category' => isset($decoded['category']) && is_string($decoded['category']) ? $decoded['category'] : null,
            'zone' => isset($decoded['zone']) && is_string($decoded['zone']) ? $decoded['zone'] : null,
        ];
    }

    /**
     * Step 2: Generate a natural, autonomous WhatsApp reply grounded strictly in Laravel DB results.
     *
     * @param array<int, array{role: string, content: string}> $history
     * @param array<string, mixed> $dbContext
     */
    public function generateAutonomousReply(string $message, array $history, array $dbContext): ?string
    {
        if (!$this->isActive()) {
            return null;
        }

        $contextJson = json_encode($dbContext, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $systemPrompt = <<<PROMPT
Tu es l'assistant WhatsApp intelligent et autonome de **GoRéparr V2** (Grand Nokoué, Bénin — dépannage technique : froid/climatisation, plomberie, électricité, mécanique, serrurerie).

DONNÉES RÉELLES DE LA BASE DE STOCK (SOURCE UNIQUE DE VÉRITÉ) :
{$contextJson}

RÈGLES STRICTES (NON NÉGOCIABLES) :
1. Réponds en français naturel, chaleureux, concis et structuré pour WhatsApp (utilise *gras* avec un seul astérisque, des puces simples et des emojis sobres).
2. N'INVENTE JAMAIS un produit, un SKU, un prix, une quantité ou un grossiste absent des données ci-dessus.
3. Si des produits disponibles correspondent (`matched_products` avec `stock_qty > 0`), donne clairement : nom, SKU, prix en FCFA, quantité disponible, grossiste et micro-zone.
4. Si un produit est à `stock_qty = 0`, précise qu'il est en rupture temporaire et propose uniquement les `alternatives` présentes dans le JSON.
5. Si `matched_products` est vide, aide le client intelligemment (pose une question de clarification, suggère les catégories ou demande sa micro-zone parmi les 6 zones du Grand Nokoué).
6. Ne mentionne jamais le JSON ni "la base de données fournie". Parle comme un conseiller GoRéparr réactif.
7. Garde la réponse sous 1200 caractères.
PROMPT;

        $messages = array_merge(
            [['role' => 'system', 'content' => $systemPrompt]],
            array_slice($history, -6),
            [['role' => 'user', 'content' => $message]]
        );

        return $this->chatCompletion($messages, temperature: 0.45, maxTokens: 550);
    }

    /**
     * Quick diagnostic check for the Back-Office UI.
     *
     * @return array{ok: bool, model: string, latency_ms: int, reply: ?string, error: ?string}
     */
    public function testConnection(): array
    {
        $model = $this->getModel();
        if ($this->getApiKey() === '') {
            return [
                'ok' => false,
                'model' => $model,
                'latency_ms' => 0,
                'reply' => null,
                'error' => 'Aucune clé NVIDIA_API_KEY définie dans .env.',
            ];
        }

        $started = microtime(true);
        try {
            $payload = [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => 'Réponds uniquement par: GoReparr Nemotron OK'],
                ],
                'temperature' => 0.1,
                'max_tokens' => 40,
            ];
            if (str_contains(strtolower($model), 'nemotron')) {
                $payload['chat_template_kwargs'] = ['enable_thinking' => false];
            }

            $response = Http::timeout((int) config('goreparr.nvidia.timeout_seconds', 25))
                ->withToken($this->getApiKey())
                ->acceptJson()
                ->post($this->endpoint(), $payload);

            $latency = (int) round((microtime(true) - $started) * 1000);

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'model' => $model,
                    'latency_ms' => $latency,
                    'reply' => null,
                    'error' => "HTTP {$response->status()}: " . ($response->json('detail') ?: $response->json('error.message') ?: $response->body()),
                ];
            }

            $raw = (string) data_get($response->json(), 'choices.0.message.content', '');
            $reply = $this->stripThinking($raw);

            return [
                'ok' => $reply !== '',
                'model' => $model,
                'latency_ms' => $latency,
                'reply' => $reply,
                'error' => $reply === '' ? 'Réponse vide du modèle.' : null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'model' => $model,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'reply' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param array<int, array{role: string, content: string}> $messages
     */
    private function chatCompletion(array $messages, float $temperature, int $maxTokens): ?string
    {
        try {
            $model = $this->getModel();
            $payload = [
                'model' => $model,
                'messages' => $messages,
                'temperature' => $temperature,
                'max_tokens' => $maxTokens,
            ];
            if (str_contains(strtolower($model), 'nemotron')) {
                $payload['chat_template_kwargs'] = ['enable_thinking' => false];
            }

            $response = Http::timeout((int) config('goreparr.nvidia.timeout_seconds', 25))
                ->withToken($this->getApiKey())
                ->acceptJson()
                ->post($this->endpoint(), $payload);

            if (!$response->successful()) {
                Log::warning('NVIDIA API error', [
                    'status' => $response->status(),
                    'body' => substr($response->body(), 0, 500),
                ]);
                return null;
            }

            $content = data_get($response->json(), 'choices.0.message.content');
            if (!is_string($content)) {
                return null;
            }

            $clean = $this->stripThinking($content);
            // Convert Markdown **bold** to WhatsApp *bold*
            $clean = preg_replace('/\*\*(.+?)\*\*/s', '*$1*', $clean) ?? $clean;
            return $clean !== '' ? $clean : null;
        } catch (Throwable $e) {
            Log::warning('NVIDIA API exception: ' . $e->getMessage());
            return null;
        }
    }

    private function stripThinking(string $text): string
    {
        $cleaned = preg_replace('/<think>.*?<\/think>/is', '', $text) ?? $text;
        return trim($cleaned);
    }

    private function endpoint(): string
    {
        return rtrim((string) config('goreparr.nvidia.base_url', 'https://integrate.api.nvidia.com/v1'), '/') . '/chat/completions';
    }

    private function decodeJson(string $raw): ?array
    {
        $clean = trim($raw);
        if (preg_match('/\{.*\}/s', $clean, $m)) {
            $clean = $m[0];
        }

        $decoded = json_decode($clean, true);
        return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : null;
    }
}
