<?php

namespace App\Http\Controllers;

use App\Models\AiPersonality;
use App\Models\WhatsappChatMessage;
use App\Models\WhatsappConversationMessage;
use App\Services\BotAiService;
use App\Services\BotConfigService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class PersonalityController extends Controller
{
    public function index(BotConfigService $configService, BotAiService $aiService): View
    {
        $personalities = AiPersonality::orderByDesc('is_default')->orderBy('name')->get();
        $botConfig = $configService->toBaileysConfig();
        $providersStatus = $aiService->providersStatus();

        $conversations = collect();
        try {
            $conversations = WhatsappConversationMessage::selectRaw('phone_wa, MAX(mode) as mode, COUNT(*) as message_count, MAX(created_at) as last_message_at')
                ->groupBy('phone_wa')
                ->orderByDesc('last_message_at')
                ->limit(30)
                ->get();
        } catch (Throwable) {
            $conversations = collect();
        }

        $liveGroups = collect($configService->fetchBaileysGroups());

        $latestIds = WhatsappChatMessage::select(DB::raw('MAX(id) as max_id'))
            ->groupBy('chat_jid')
            ->pluck('max_id');

        $chatRows = $latestIds->isNotEmpty()
            ? WhatsappChatMessage::whereIn('id', $latestIds)->orderByDesc('id')->get()
            : collect();

        $knownGroups = $liveGroups
            ->filter(fn ($g) => is_array($g) && !empty($g['jid']))
            ->mapWithKeys(fn (array $g) => [
                (string) $g['jid'] => [
                    'jid' => (string) $g['jid'],
                    'label' => trim((string) ($g['subject'] ?? '')) ?: (string) $g['jid'],
                ],
            ]);
        foreach ($chatRows->where('is_group', true) as $row) {
            if (!isset($knownGroups[$row->chat_jid])) {
                $knownGroups[$row->chat_jid] = ['jid' => $row->chat_jid, 'label' => $row->displayLabel()];
            }
        }
        foreach ((array) ($botConfig['aiAllowedGroups'] ?? []) as $gid) {
            $gid = trim((string) $gid);
            if ($gid !== '' && !isset($knownGroups[$gid])) {
                $knownGroups[$gid] = ['jid' => $gid, 'label' => $gid];
            }
        }

        $knownContacts = $chatRows
            ->filter(fn (WhatsappChatMessage $row) => !$row->is_group)
            ->mapWithKeys(function (WhatsappChatMessage $row) use ($configService) {
                $phone = $configService->normalizePhone((string) $row->chat_jid);

                return [
                    $phone => [
                        'jid' => $row->chat_jid,
                        'phone' => $phone,
                        'label' => $row->displayLabel(),
                    ],
                ];
            })
            ->filter(fn (array $c) => $c['phone'] !== '');

        return view('personalities.index', compact(
            'personalities',
            'botConfig',
            'providersStatus',
            'conversations',
            'knownGroups',
            'knownContacts'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:60'],
            'system_prompt' => ['nullable', 'string', 'max:6000'],
            'description' => ['nullable', 'string', 'max:20000'],
            'examples_json' => ['nullable', 'string', 'max:50000'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $slug = Str::slug($validated['slug'] ?: $validated['name'], '_');
        if ($slug === '') {
            $slug = 'mode_' . Str::lower(Str::random(6));
        }

        if (AiPersonality::where('slug', $slug)->exists()) {
            return back()->withErrors(['slug' => "Le slug « {$slug} » existe déjà."])->withInput();
        }

        $examples = $this->parseExamples($validated['examples_json'] ?? '');
        if ($examples === null) {
            return back()->withErrors(['examples_json' => 'Le JSON des exemples est invalide (attendu : tableau de { "user": "...", "assistant": "..." }).'])->withInput();
        }

        $isDefault = $request->boolean('is_default');
        if ($isDefault) {
            AiPersonality::query()->update(['is_default' => false]);
        }

        AiPersonality::create([
            'slug' => $slug,
            'name' => $validated['name'],
            'system_prompt' => $validated['system_prompt'] ?? '',
            'description' => $validated['description'] ?? '',
            'examples' => $examples,
            'is_active' => true,
            'is_default' => $isDefault,
        ]);

        return back()->with('success', "Modèle de discussion « {$validated['name']} » créé.");
    }

    public function update(Request $request, AiPersonality $personality): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'system_prompt' => ['nullable', 'string', 'max:6000'],
            'description' => ['nullable', 'string', 'max:20000'],
            'examples_json' => ['nullable', 'string', 'max:50000'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $examples = $this->parseExamples($validated['examples_json'] ?? '');
        if ($examples === null) {
            return back()->withErrors(['examples_json' => 'Le JSON des exemples est invalide.']);
        }

        $isDefault = $request->boolean('is_default');
        if ($isDefault) {
            AiPersonality::where('id', '!=', $personality->id)->update(['is_default' => false]);
        }

        $personality->update([
            'name' => $validated['name'],
            'system_prompt' => $validated['system_prompt'] ?? '',
            'description' => $validated['description'] ?? '',
            'examples' => $examples,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'is_default' => $isDefault || $personality->is_default,
        ]);

        return back()->with('success', "Personnalité « {$personality->name} » mise à jour.");
    }

    public function destroy(AiPersonality $personality): RedirectResponse
    {
        if ($personality->slug === 'default' || $personality->is_default) {
            return back()->with('warning', 'Impossible de supprimer le modèle par défaut.');
        }

        $personality->delete();

        return back()->with('success', 'Modèle de discussion supprimé.');
    }

    public function updateSettings(Request $request, BotConfigService $configService): RedirectResponse
    {
        $validated = $request->validate([
            'ai_provider' => ['required', 'string', 'max:40'],
            'ai_model' => ['nullable', 'string', 'max:120'],
            'ai_max_context_messages' => ['required', 'integer', 'min:1', 'max:30'],
            'ai_allowed_numbers' => ['nullable', 'string', 'max:5000'],
            'ai_blocked_numbers' => ['nullable', 'string', 'max:5000'],
            'ai_romantic_numbers' => ['nullable', 'string', 'max:5000'],
            'ai_allowed_groups' => ['nullable', 'string', 'max:5000'],
            'authorized_users' => ['nullable', 'string', 'max:5000'],
            'contact_personalities_raw' => ['nullable', 'string', 'max:5000'],
        ]);

        $contactMap = [];
        foreach ($configService->parseLinesOrComma($validated['contact_personalities_raw'] ?? '') as $line) {
            if (str_contains($line, '=')) {
                [$phone, $slug] = array_map('trim', explode('=', $line, 2));
                if ($phone !== '' && $slug !== '') {
                    $contactMap[$phone] = $slug;
                }
            }
        }

        $configService->updateFromArray([
            'ai_provider' => $validated['ai_provider'],
            'ai_model' => (string) ($validated['ai_model'] ?? ''),
            'ai_max_context_messages' => (int) $validated['ai_max_context_messages'],
            'ai_allowed_numbers' => $validated['ai_allowed_numbers'] ?? '',
            'ai_blocked_numbers' => $validated['ai_blocked_numbers'] ?? '',
            'ai_romantic_numbers' => $validated['ai_romantic_numbers'] ?? '',
            'ai_allowed_groups' => $validated['ai_allowed_groups'] ?? '',
            'authorized_users' => $validated['authorized_users'] ?? '',
            'contact_personalities' => $contactMap,
        ]);

        $configService->syncToBaileys();

        return back()->with('success', 'Configuration IA et listes de contacts enregistrées.');
    }

    public function authorizeTarget(Request $request, BotConfigService $configService): RedirectResponse
    {
        $validated = $request->validate([
            'target' => ['required', 'string', 'max:160'],
            'action' => ['required', 'string', 'in:toggle_group,toggle_dm_allow,toggle_dm_block,toggle_romantic,set_personality'],
            'personality_slug' => ['nullable', 'string', 'max:60'],
        ]);

        $msg = $configService->authorizeTarget(
            $validated['target'],
            $validated['action'],
            $validated['personality_slug'] ?? null
        );

        return back()->with('success', $msg);
    }

    public function clearConversation(Request $request, BotAiService $aiService): RedirectResponse
    {
        $phone = $request->input('phone');
        $deleted = $aiService->clearHistory($phone ?: null);

        $msg = $phone
            ? "Historique de +{$phone} vidé ({$deleted} messages)."
            : "Tous les historiques de conversation IA ont été vidés ({$deleted} messages).";

        return back()->with('success', $msg);
    }

    /**
     * @return array<int, array{user: string, assistant: string}>|null
     */
    private function parseExamples(string $raw): ?array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded)) {
            return null;
        }

        $clean = [];
        foreach ($decoded as $row) {
            if (is_array($row) && isset($row['user'], $row['assistant'])) {
                $clean[] = [
                    'user' => (string) $row['user'],
                    'assistant' => (string) $row['assistant'],
                ];
            }
        }

        return $clean;
    }
}
