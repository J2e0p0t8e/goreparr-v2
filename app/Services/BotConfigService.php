<?php

namespace App\Services;

use App\Models\BotSetting;
use Illuminate\Support\Facades\Http;
use Throwable;

class BotConfigService
{
    private const BOOL_KEYS = [
        'capture_all_vv',
        'anti_delete_enabled',
        'anti_delete_status_enabled',
        'anti_spam_enabled',
        'enable_human_delays',
        'allow_self_response',
        'ai_auto_reply',
        'ai_respond_to_groups',
    ];

    private const JSON_ARRAY_KEYS = [
        'ai_allowed_numbers',
        'ai_blocked_numbers',
        'ai_romantic_numbers',
        'ai_allowed_groups',
        'authorized_users',
        'anti_delete_skip_groups',
        'anti_delete_focus_jids',
    ];

    private const JSON_MAP_KEYS = [
        'contact_personalities',
    ];

    public function getBool(string $key, bool $default = false): bool
    {
        $raw = BotSetting::getValue($key);
        if ($raw === null) {
            return (bool) config("bot.defaults.{$key}", $default);
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    public function getString(string $key, string $default = ''): string
    {
        $raw = BotSetting::getValue($key);

        return $raw !== null ? (string) $raw : $default;
    }

    public function getInt(string $key, int $default = 0): int
    {
        $raw = BotSetting::getValue($key);

        return $raw !== null && is_numeric($raw) ? (int) $raw : $default;
    }

    /**
     * @return array<int, string>
     */
    public function getList(string $key): array
    {
        $raw = BotSetting::getValue($key);
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn ($v) => trim((string) $v),
            $decoded
        ))));
    }

    /**
     * @return array<string, string>
     */
    public function getMap(string $key): array
    {
        $raw = BotSetting::getValue($key);
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $k => $v) {
            $cleanKey = $this->normalizePhone((string) $k);
            $cleanVal = trim((string) $v);
            if ($cleanKey !== '' && $cleanVal !== '') {
                $out[$cleanKey] = $cleanVal;
            }
        }

        return $out;
    }

    public function setValue(string $key, mixed $value): void
    {
        if (in_array($key, self::BOOL_KEYS, true)) {
            $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            BotSetting::setValue($key, $bool ? 'true' : 'false');
            return;
        }

        if (in_array($key, self::JSON_ARRAY_KEYS, true)) {
            $arr = is_array($value) ? $value : $this->parseLinesOrComma((string) $value);
            if (!in_array($key, ['anti_delete_skip_groups', 'anti_delete_focus_jids', 'ai_allowed_groups'], true)) {
                $arr = array_map(fn (string $v) => $this->normalizePhone($v), $arr);
            }
            $arr = array_values(array_unique(array_filter($arr)));
            BotSetting::setValue($key, json_encode($arr));
            return;
        }

        if (in_array($key, self::JSON_MAP_KEYS, true)) {
            $map = is_array($value) ? $value : [];
            $clean = [];
            foreach ($map as $k => $v) {
                $nk = $this->normalizePhone((string) $k);
                $nv = trim((string) $v);
                if ($nk !== '' && $nv !== '') {
                    $clean[$nk] = $nv;
                }
            }
            BotSetting::setValue($key, json_encode($clean));
            return;
        }

        BotSetting::setValue($key, (string) $value);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function updateFromArray(array $payload): void
    {
        $allowedKeys = array_merge(
            self::BOOL_KEYS,
            self::JSON_ARRAY_KEYS,
            self::JSON_MAP_KEYS,
            ['ai_provider', 'ai_model', 'ai_max_context_messages']
        );

        foreach ($payload as $key => $value) {
            if (in_array($key, $allowedKeys, true)) {
                $this->setValue($key, $value);
            }
        }
    }

    public function normalizePhone(string $input): string
    {
        $head = explode('@', $input)[0];
        $head = explode(':', $head)[0];

        return preg_replace('/\D+/', '', $head) ?? '';
    }

    /**
     * @return array<int, string>
     */
    public function parseLinesOrComma(string $raw): array
    {
        $parts = preg_split('/[\r\n,;]+/', $raw) ?: [];

        return array_values(array_filter(array_map('trim', $parts)));
    }

    /**
     * Full live config exported to the Baileys Node.js gateway.
     *
     * @return array<string, mixed>
     */
    public function toBaileysConfig(): array
    {
        return [
            'botName' => config('bot.app_brand', 'J4y3-Bot'),
            'ownerName' => config('bot.owner_name', 'J4y3 Admin'),
            'prefix' => config('bot.prefix', '!'),
            'ownerNumber' => config('bot.owner_number', ''),
            'ownerNumbers' => config('bot.owner_numbers', []),
            'allowSelfResponse' => $this->getBool('allow_self_response', true),
            'captureAllVV' => $this->getBool('capture_all_vv', true),
            'antiDeleteEnabled' => $this->getBool('anti_delete_enabled', true),
            'antiDeleteStatusEnabled' => $this->getBool('anti_delete_status_enabled', true),
            'antiDeleteSkipGroups' => $this->getList('anti_delete_skip_groups'),
            'antiDeleteFocusJids' => $this->getList('anti_delete_focus_jids'),
            'antiSpamEnabled' => $this->getBool('anti_spam_enabled', true),
            'enableHumanDelays' => $this->getBool('enable_human_delays', true),
            'aiAutoReply' => $this->getBool('ai_auto_reply', false),
            'aiRespondToGroups' => $this->getBool('ai_respond_to_groups', false),
            'aiProvider' => $this->getString('ai_provider', (string) config('bot.ai.default_provider', 'nvidia')),
            'aiModel' => $this->getString('ai_model', (string) config('bot.ai.default_model', '')),
            'aiMaxContextMessages' => max(1, min(30, $this->getInt('ai_max_context_messages', 10))),
            'aiAllowedNumbers' => $this->getList('ai_allowed_numbers'),
            'aiBlockedNumbers' => $this->getList('ai_blocked_numbers'),
            'aiRomanticNumbers' => $this->getList('ai_romantic_numbers'),
            'aiAllowedGroups' => $this->getList('ai_allowed_groups'),
            'contactPersonalities' => $this->getMap('contact_personalities'),
            'authorizedUsers' => $this->getList('authorized_users'),
        ];
    }

    public function syncToBaileys(): void
    {
        $baileysUrl = (string) config('bot.baileys_url', '');
        if ($baileysUrl === '') {
            return;
        }

        try {
            Http::timeout(2)
                ->withHeaders(['X-Bot-Token' => (string) config('bot.bot_api_token')])
                ->post($baileysUrl . '/sync-config', ['config' => $this->toBaileysConfig()]);
        } catch (Throwable) {
            // Baileys may be offline or starting; it polls /api/bot/config automatically.
        }
    }

    /**
     * Fetch participating WhatsApp groups from the Baileys gateway.
     *
     * @return array<int, array{jid: string, subject: string}>
     */
    public function fetchBaileysGroups(): array
    {
        $baileysUrl = (string) config('bot.baileys_url', '');
        if ($baileysUrl === '') {
            return [];
        }

        try {
            $res = Http::timeout(2)
                ->withHeaders(['X-Bot-Token' => (string) config('bot.bot_api_token')])
                ->acceptJson()
                ->get($baileysUrl . '/chats');

            if (!$res->successful()) {
                return [];
            }

            return (array) ($res->json('groups') ?? []);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Toggle or update AI authorization for a group JID or DM contact from the web UI.
     */
    public function authorizeTarget(string $target, string $action, ?string $personalitySlug = null): string
    {
        $target = trim($target);
        $isGroup = str_ends_with($target, '@g.us');
        $num = $this->normalizePhone($target);
        $message = 'Autorisations mises à jour.';

        if ($action === 'toggle_group' && $isGroup) {
            $added = $this->toggleListValue('ai_allowed_groups', $target);
            if ($added) {
                $this->setValue('ai_auto_reply', true);
                $message = 'Groupe autorisé : le bot réagira désormais dans ce groupe.';
            } else {
                $message = 'Autorisation retirée pour ce groupe.';
            }
        } elseif ($action === 'toggle_dm_allow' && $num !== '') {
            $added = $this->toggleListValue('ai_allowed_numbers', $num);
            if ($added) {
                $this->removeFromList('ai_blocked_numbers', $num);
                $this->setValue('ai_auto_reply', true);
                $message = 'Discussion autorisée dans la Whitelist IA.';
            } else {
                $message = 'Numéro retiré de la Whitelist IA.';
            }
        } elseif ($action === 'toggle_dm_block' && $num !== '') {
            $added = $this->toggleListValue('ai_blocked_numbers', $num);
            if ($added) {
                $this->removeFromList('ai_allowed_numbers', $num);
                $message = 'Discussion bloquée : le bot ne répondra plus à ce numéro.';
            } else {
                $message = 'Blocage retiré pour ce numéro.';
            }
        } elseif ($action === 'toggle_romantic' && $num !== '') {
            $added = $this->toggleListValue('ai_romantic_numbers', $num);
            $message = $added ? 'Mode Romantique activé pour ce contact.' : 'Mode Romantique désactivé pour ce contact.';
        } elseif ($action === 'set_personality' && $num !== '') {
            $map = $this->getMap('contact_personalities');
            if ($personalitySlug === null || trim($personalitySlug) === '') {
                unset($map[$num]);
                $message = 'Personnalité réinitialisée sur Auto.';
            } else {
                $map[$num] = trim($personalitySlug);
                $message = "Personnalité « {$map[$num]} » assignée.";
            }
            $this->setValue('contact_personalities', $map);
        }

        $this->syncToBaileys();

        return $message;
    }

    private function toggleListValue(string $key, string $value): bool
    {
        $list = $this->getList($key);
        if (in_array($value, $list, true)) {
            $this->setValue($key, array_values(array_filter($list, fn (string $v) => $v !== $value)));

            return false;
        }

        $list[] = $value;
        $this->setValue($key, array_values(array_unique($list)));

        return true;
    }

    private function removeFromList(string $key, string $value): void
    {
        $list = $this->getList($key);
        if (in_array($value, $list, true)) {
            $this->setValue($key, array_values(array_filter($list, fn (string $v) => $v !== $value)));
        }
    }
}
