<?php

namespace App\Services;

use App\Models\AiPersonality;
use App\Models\BotEvent;
use App\Models\WhatsappConversationMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class BotAiService
{
    public function __construct(
        private readonly BotConfigService $configService
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('bot.ai.enabled', true);
    }

    public function activeProvider(): string
    {
        $configured = strtolower($this->configService->getString(
            'ai_provider',
            (string) config('bot.ai.default_provider', 'nvidia')
        ));

        return array_key_exists($configured, config('bot.ai.providers', [])) ? $configured : 'nvidia';
    }

    public function activeModel(?string $provider = null): string
    {
        $provider ??= $this->activeProvider();
        $customModel = trim($this->configService->getString('ai_model', (string) config('bot.ai.default_model', '')));
        if ($customModel !== '' && $provider === $this->activeProvider()) {
            return $this->sanitizeDeprecatedModel($customModel);
        }

        $model = (string) config("bot.ai.providers.{$provider}.model", 'nvidia/nemotron-3.5-lightning-30b-a3b');

        return $this->sanitizeDeprecatedModel($model);
    }

    private function sanitizeDeprecatedModel(string $model): string
    {
        return $model === 'nvidia/nemotron-3.5-bolt-e4b'
            ? 'nvidia/nemotron-3.5-lightning-30b-a3b'
            : $model;
    }

    /**
     * @return array<string, array{label: string, configured: bool, masked_key: ?string, default_model: string}>
     */
    public function providersStatus(): array
    {
        $out = [];
        foreach (config('bot.ai.providers', []) as $key => $cfg) {
            $apiKey = trim((string) ($cfg['api_key'] ?? ''));
            $out[$key] = [
                'label' => (string) ($cfg['label'] ?? ucfirst($key)),
                'configured' => $apiKey !== '',
                'masked_key' => $this->maskKey($apiKey),
                'default_model' => (string) ($cfg['model'] ?? ''),
            ];
        }

        return $out;
    }

    public function isAnyProviderConfigured(): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        foreach (config('bot.ai.providers', []) as $cfg) {
            if (trim((string) ($cfg['api_key'] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    public function shouldAutoReply(string $phoneWa): bool
    {
        if (!$this->configService->getBool('ai_auto_reply', false)) {
            return false;
        }

        $num = $this->configService->normalizePhone($phoneWa);
        if ($num === '') {
            return false;
        }

        $blocked = $this->configService->getList('ai_blocked_numbers');
        if (in_array($num, $blocked, true)) {
            return false;
        }

        $allowed = $this->configService->getList('ai_allowed_numbers');
        if (!empty($allowed) && !in_array($num, $allowed, true)) {
            return false;
        }

        return true;
    }

    public function shouldAutoReplyInGroup(string $groupJid, string $senderPhone): bool
    {
        if (!$this->configService->getBool('ai_auto_reply', false)) {
            return false;
        }

        $num = $this->configService->normalizePhone($senderPhone);
        $blocked = $this->configService->getList('ai_blocked_numbers');
        if ($num !== '' && in_array($num, $blocked, true)) {
            return false;
        }

        if ($this->configService->getBool('ai_respond_to_groups', false)) {
            return true;
        }

        $allowedGroups = $this->configService->getList('ai_allowed_groups');

        return in_array($groupJid, $allowedGroups, true);
    }

    public function resolveModeForPhone(string $phoneWa): string
    {
        $num = $this->configService->normalizePhone($phoneWa);
        $map = $this->configService->getMap('contact_personalities');

        if ($num !== '' && isset($map[$num])) {
            return $map[$num];
        }

        $romantic = $this->configService->getList('ai_romantic_numbers');
        if ($num !== '' && in_array($num, $romantic, true)) {
            return 'romantic';
        }

        return AiPersonality::where('is_default', true)->value('slug') ?? 'default';
    }

    /**
     * Generate a reply for a conversation using the assigned (or requested) personality model.
     *
     * @param array<string, mixed> $context
     * @return array{ok: bool, reply: ?string, skipped?: bool, mode: string, provider: ?string, model: ?string, error: ?string, typing_delay_ms: int}
     */
    public function generateReply(
        string $phoneWa,
        string $messageText,
        ?string $forcedMode = null,
        ?string $senderName = null,
        bool $persist = true,
        array $context = []
    ): array {
        $cleanMessage = trim($messageText);
        $isGroup = (bool) ($context['is_group'] ?? false);
        $conversationKey = $isGroup
            ? (string) ($context['group_jid'] ?? $phoneWa)
            : ($this->configService->normalizePhone($phoneWa) ?: $phoneWa);
        $normalizedPhone = $this->configService->normalizePhone($phoneWa) ?: $phoneWa;
        $mode = $forcedMode ?: $this->resolveModeForPhone($normalizedPhone);

        if ($cleanMessage === '') {
            return [
                'ok' => false,
                'reply' => null,
                'mode' => $mode,
                'provider' => null,
                'model' => null,
                'error' => 'Message vide.',
                'typing_delay_ms' => 0,
            ];
        }

        $personality = $this->loadPersonality($mode);
        $mode = $personality?->slug ?? 'default';

        $maxContext = max(1, min(30, $this->configService->getInt('ai_max_context_messages', 10)));
        $history = WhatsappConversationMessage::where('phone_wa', $conversationKey)
            ->orderByDesc('id')
            ->limit($maxContext * 2)
            ->get()
            ->reverse()
            ->map(fn (WhatsappConversationMessage $m) => [
                'role' => $m->role === 'assistant' ? 'assistant' : 'user',
                'content' => $m->content,
            ])
            ->values()
            ->all();

        $systemPrompt = $this->buildSystemPrompt($personality);
        if ($mode === 'commercial' || $this->shouldInjectBusinessCatalog($mode, $cleanMessage)) {
            $catalogPrompt = app(BusinessShowcaseService::class)->buildAiCatalogPrompt();
            if ($catalogPrompt !== '') {
                $systemPrompt .= $catalogPrompt;
            }
        }
        if ($isGroup) {
            $groupSubject = trim((string) ($context['group_subject'] ?? 'Groupe WhatsApp'));
            $isMentioned = (bool) ($context['is_mentioned'] ?? false);
            $recentLines = array_filter((array) ($context['recent_group_context'] ?? []));
            $recentBlock = !empty($recentLines) ? "\nMessages récents dans le groupe :\n" . implode("\n", $recentLines) : '';

            $systemPrompt .= "\n\nCONTEXTE GROUPE WHATSAPP ({$groupSubject}) :\n"
                . "- Tu discutes dans un groupe WhatsApp en tant que membre humain naturel (jamais comme un robot ou un assistant).\n"
                . "- Chaque message d'utilisateur est préfixé par son prénom/numéro.\n"
                . "- Sois très court (1 à 2 phrases max), naturel et pertinent.\n"
                . ($isMentioned
                    ? "- Quelqu'un vient de te taguer ou de répondre à ton message : réponds naturellement à sa phrase (1 à 2 phrases), sans renvoyer `[NO_REPLY]`, et ne réponds pas uniquement « PDG » sauf si on demande explicitement qui tu es.\n"
                    : "- Si le message est juste du bruit ('ok', 'mdr', emoji) ou une discussion privée entre deux personnes qui ne te concerne pas du tout, réponds UNIQUEMENT par `[NO_REPLY]`.\n")
                . $recentBlock;
        }

        $userContent = $isGroup
            ? sprintf('[%s]: %s', $senderName ?: ('+' . $normalizedPhone), $cleanMessage)
            : $cleanMessage;

        $messages = array_merge(
            [['role' => 'system', 'content' => $systemPrompt]],
            $history,
            [['role' => 'user', 'content' => $userContent]]
        );

        $result = $this->callProvidersWithFallback($messages);

        if (!$result['ok']) {
            return [
                'ok' => false,
                'reply' => null,
                'mode' => $mode,
                'provider' => $result['provider'],
                'model' => $result['model'],
                'error' => $result['error'],
                'typing_delay_ms' => 0,
            ];
        }

        $reply = (string) $result['reply'];
        if ($isGroup && !$isMentioned && str_contains(strtoupper($reply), '[NO_REPLY]')) {
            return [
                'ok' => true,
                'reply' => null,
                'skipped' => true,
                'mode' => $mode,
                'provider' => $result['provider'],
                'model' => $result['model'],
                'error' => null,
                'typing_delay_ms' => 0,
            ];
        }

        $typingDelay = min(7000, max(1400, mb_strlen($reply) * 42));

        if ($persist) {
            WhatsappConversationMessage::create([
                'phone_wa' => $conversationKey,
                'mode' => $mode,
                'role' => 'user',
                'content' => $userContent,
            ]);
            WhatsappConversationMessage::create([
                'phone_wa' => $conversationKey,
                'mode' => $mode,
                'role' => 'assistant',
                'content' => $reply,
            ]);

            BotEvent::create([
                'event_type' => 'ai_reply',
                'chat_jid' => $isGroup ? $conversationKey : ($normalizedPhone . '@s.whatsapp.net'),
                'sender_phone' => $normalizedPhone,
                'sender_name' => $senderName,
                'source_label' => $isGroup ? ('Groupe: ' . ($context['group_subject'] ?? $conversationKey)) : 'Discussion IA',
                'media_type' => 'text',
                'content' => $userContent,
                'ai_mode' => $mode,
                'ai_provider' => $result['provider'],
                'reply_text' => $reply,
                'metadata' => ['model' => $result['model'], 'is_group' => $isGroup],
            ]);
        }

        return [
            'ok' => true,
            'reply' => $reply,
            'skipped' => false,
            'mode' => $mode,
            'provider' => $result['provider'],
            'model' => $result['model'],
            'error' => null,
            'typing_delay_ms' => $typingDelay,
        ];
    }

    public function clearHistory(?string $phoneWa = null): int
    {
        if ($phoneWa === null || trim($phoneWa) === '') {
            return WhatsappConversationMessage::query()->delete();
        }

        $normalized = $this->configService->normalizePhone($phoneWa) ?: $phoneWa;

        return WhatsappConversationMessage::where('phone_wa', $normalized)->delete();
    }

    /**
     * @return array{ok: bool, provider: ?string, model: ?string, latency_ms: int, message: string}
     */
    public function testConnection(): array
    {
        if (!$this->isAnyProviderConfigured()) {
            return [
                'ok' => false,
                'provider' => $this->activeProvider(),
                'model' => $this->activeModel(),
                'latency_ms' => 0,
                'message' => 'Aucune clé API IA configurée dans .env (NVIDIA_API_KEY, GROQ_API_KEY, GEMINI_API_KEY, etc.).',
            ];
        }

        $started = microtime(true);
        $res = $this->callProvidersWithFallback([
            ['role' => 'system', 'content' => 'Réponds uniquement OK.'],
            ['role' => 'user', 'content' => 'Ping'],
        ], maxTokens: 16, temperature: 0.1);

        $latencyMs = (int) round((microtime(true) - $started) * 1000);

        return [
            'ok' => $res['ok'],
            'provider' => $res['provider'],
            'model' => $res['model'],
            'latency_ms' => $latencyMs,
            'message' => $res['ok'] ? 'Connexion IA opérationnelle.' : ($res['error'] ?? 'Échec connexion IA.'),
        ];
    }

    private function loadPersonality(string $slug): ?AiPersonality
    {
        $personality = AiPersonality::where('slug', $slug)->where('is_active', true)->first();
        if ($personality) {
            return $personality;
        }

        return AiPersonality::where('is_default', true)->first()
            ?? AiPersonality::where('slug', 'default')->first()
            ?? AiPersonality::first();
    }

    private function buildSystemPrompt(?AiPersonality $personality): string
    {
        if (!$personality) {
            return "Tu es PDG. Tu réponds naturellement de manière concise et humaine (1 à 2 phrases max), sans jamais dire que tu es une IA.";
        }

        $parts = [];
        if (trim((string) $personality->system_prompt) !== '') {
            $parts[] = trim((string) $personality->system_prompt);
        }
        if (trim((string) $personality->description) !== '') {
            $parts[] = trim((string) $personality->description);
        }

        $examples = is_array($personality->examples) ? $personality->examples : [];
        if (!empty($examples)) {
            $lines = array_map(
                static fn (array $ex) => sprintf(
                    'Utilisateur: "%s" → Toi: "%s"',
                    (string) ($ex['user'] ?? ''),
                    (string) ($ex['assistant'] ?? '')
                ),
                array_slice($examples, 0, 50)
            );
            $parts[] = "Exemples de style :\n" . implode("\n", $lines);
        }

        return implode("\n\n", $parts);
    }

    /**
     * @param array<int, array{role: string, content: string}> $messages
     * @return array{ok: bool, reply: ?string, provider: ?string, model: ?string, error: ?string}
     */
    private function callProvidersWithFallback(array $messages, int $maxTokens = 300, float $temperature = 0.8): array
    {
        if (!$this->isEnabled()) {
            return [
                'ok' => false,
                'reply' => null,
                'provider' => null,
                'model' => null,
                'error' => 'Module IA désactivé (AI_ENABLED=false).',
            ];
        }

        $allProviders = config('bot.ai.providers', []);
        $primary = $this->activeProvider();
        $order = array_values(array_unique(array_merge([$primary], array_keys($allProviders))));
        $timeout = (int) config('bot.ai.timeout_seconds', 25);

        $lastError = 'Aucune clé API IA configurée.';
        $attemptedProvider = $primary;
        $attemptedModel = $this->activeModel($primary);

        foreach ($order as $providerKey) {
            $cfg = $allProviders[$providerKey] ?? null;
            if (!$cfg) {
                continue;
            }
            $apiKey = trim((string) ($cfg['api_key'] ?? ''));
            if ($apiKey === '') {
                continue;
            }

            $baseUrl = rtrim((string) ($cfg['base_url'] ?? ''), '/');
            $model = $this->activeModel($providerKey);
            $attemptedProvider = $providerKey;
            $attemptedModel = $model;

            try {
                $headers = [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ];

                if ($providerKey === 'openrouter') {
                    $headers['HTTP-Referer'] = (string) config('app.url', 'https://localhost');
                    $headers['X-Title'] = (string) config('bot.app_brand', 'J4y3-Bot');
                }

                $body = [
                    'model' => $model,
                    'messages' => $messages,
                    'temperature' => $temperature,
                    'max_tokens' => $maxTokens,
                ];

                if ($providerKey === 'nvidia' && str_contains($model, 'nemotron-3.5')) {
                    $body['chat_template_kwargs'] = ['enable_thinking' => false];
                }

                if ($providerKey === 'openrouter') {
                    $body['presence_penalty'] = 0.3;
                    $body['frequency_penalty'] = 0.3;
                }

                $response = Http::timeout($timeout)
                    ->withHeaders($headers)
                    ->post($baseUrl . '/chat/completions', $body);

                if (!$response->successful() && $providerKey === 'nvidia' && in_array($response->status(), [400, 404, 410], true)) {
                    foreach (['nvidia/nemotron-3.5-lightning-30b-a3b', 'mistralai/mistral-large-4-1t-a52b'] as $fallbackModel) {
                        if ($fallbackModel === $model) {
                            continue;
                        }
                        $retryBody = array_merge($body, ['model' => $fallbackModel]);
                        if (str_contains($fallbackModel, 'nemotron-3.5-lightning')) {
                            $retryBody['chat_template_kwargs'] = ['enable_thinking' => false];
                        } else {
                            unset($retryBody['chat_template_kwargs']);
                        }
                        $retryRes = Http::timeout($timeout)->withHeaders($headers)->post($baseUrl . '/chat/completions', $retryBody);
                        if ($retryRes->successful()) {
                            $response = $retryRes;
                            $model = $fallbackModel;
                            break;
                        }
                    }
                }

                if (!$response->successful()) {
                    $lastError = "{$providerKey} HTTP {$response->status()}: " . mb_substr($response->body(), 0, 200);
                    Log::warning("[BotAiService] Échec {$providerKey}", ['status' => $response->status()]);
                    continue;
                }

                $reply = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
                if ($reply === '') {
                    $lastError = "Réponse vide de {$providerKey}.";
                    continue;
                }

                return [
                    'ok' => true,
                    'reply' => $reply,
                    'provider' => $providerKey,
                    'model' => $model,
                    'error' => null,
                ];
            } catch (Throwable $e) {
                $lastError = "{$providerKey}: {$e->getMessage()}";
                Log::warning("[BotAiService] Exception {$providerKey}: {$e->getMessage()}");
                continue;
            }
        }

        return [
            'ok' => false,
            'reply' => null,
            'provider' => $attemptedProvider,
            'model' => $attemptedModel,
            'error' => $lastError,
        ];
    }

    private function shouldInjectBusinessCatalog(string $mode, string $message): bool
    {
        if ($mode === 'romantic' || !$this->configService->getBool('business_ai_pitch_enabled', true)) {
            return false;
        }

        return (bool) preg_match(
            '/\b(service|services|offre|offres|tarif|tarifs|prix|devis|commander|rdv|appel|portfolio|comp[eé]tence|bot\s+whatsapp|site\s+web|application|design|automatisation|freelance|prestation)\b/iu',
            $message
        );
    }

    private function maskKey(string $key): ?string
    {
        if ($key === '') {
            return null;
        }
        if (strlen($key) <= 10) {
            return str_repeat('•', strlen($key));
        }

        return substr($key, 0, 6) . '••••••' . substr($key, -4);
    }
}
