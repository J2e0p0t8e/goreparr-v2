<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\WhatsappWebhookController;
use App\Models\AiPersonality;
use App\Models\BotEvent;
use App\Models\BotSetting;
use App\Models\ScheduledTask;
use App\Models\WhatsappAuthState;
use App\Models\WhatsappBotStatus;
use App\Models\WhatsappChatMessage;
use App\Services\AutoPingService;
use App\Services\BotAiService;
use App\Services\BotConfigService;
use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    public function index(
        AutoPingService $autoPing,
        BotConfigService $configService,
        BotAiService $aiService,
        CloudinaryService $cloudinary
    ): View {
        $viewOnceCount = BotEvent::where('event_type', 'view_once')->count();
        $antiDeleteCount = BotEvent::where('event_type', 'anti_delete')->count();
        $aiRepliesCount = BotEvent::where('event_type', 'ai_reply')->count();
        $pendingTasksCount = ScheduledTask::where('status', 'pending')->count();

        $recentEvents = BotEvent::latest()->limit(10)->get();
        $personalities = AiPersonality::where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $botStatus = WhatsappBotStatus::current();
        $lastPing = $autoPing->lastResult();
        $botConfig = $configService->toBaileysConfig();
        $providersStatus = $aiService->providersStatus();
        $cloudinaryCreds = $cloudinary->credentials();
        $cloudinaryStatus = [
            'configured' => $cloudinary->isConfigured(),
            'cloud_name' => $cloudinaryCreds['cloud_name'],
            'api_key' => $cloudinaryCreds['api_key'],
            'folder' => $cloudinaryCreds['folder'],
        ];

        return view('dashboard', compact(
            'viewOnceCount',
            'antiDeleteCount',
            'aiRepliesCount',
            'pendingTasksCount',
            'recentEvents',
            'personalities',
            'botStatus',
            'lastPing',
            'botConfig',
            'providersStatus',
            'cloudinaryStatus'
        ));
    }

    public function whatsappStatus(WhatsappWebhookController $webhook): JsonResponse
    {
        return $webhook->getStatus();
    }

    public function disconnectWhatsapp(): RedirectResponse
    {
        $baileysUrl = (string) config('bot.baileys_url');
        $token = (string) config('bot.bot_api_token');

        try {
            Http::timeout(8)
                ->withHeaders(['X-Bot-Token' => $token])
                ->post($baileysUrl . '/logout');
        } catch (Throwable) {
            // Even if Baileys service is offline, proceed with full DB & local file purge
        }

        WhatsappAuthState::query()->delete();

        foreach (['auth_info_baileys', 'auth_info', '.wwebjs_auth'] as $dir) {
            $path = base_path('baileys-bot/' . $dir);
            if (File::isDirectory($path)) {
                File::deleteDirectory($path);
            }
        }

        WhatsappBotStatus::current()->update([
            'status' => 'disconnected',
            'qr_code' => null,
            'connected_phone' => null,
            'connected_name' => null,
            'last_error' => 'Session déconnectée et purgée manuellement.',
        ]);

        return back()->with('success', 'Compte WhatsApp déconnecté et tous les fichiers/clés de session ont été supprimés. Un nouveau QR Code va apparaître.');
    }

    /**
     * Supprime d'abord pour tout le monde les messages envoyés par le bot,
     * puis déconnecte et purge complètement la session WhatsApp.
     */
    public function revokeAndDisconnect(Request $request): RedirectResponse
    {
        $sinceMinutes = (int) $request->input('since_minutes', 0);
        $baileysUrl = (string) config('bot.baileys_url');
        $token = (string) config('bot.bot_api_token');

        $query = WhatsappChatMessage::where('direction', 'out')
            ->whereNotNull('wa_message_id')
            ->where('wa_message_id', '!=', '')
            ->where(function ($q) {
                $q->whereNull('body')->orWhere('body', '!=', '[Supprimé pour tout le monde]');
            });

        if ($sinceMinutes > 0) {
            $query->where('created_at', '>=', now()->subMinutes($sinceMinutes));
        }

        $targets = $query->latest('id')
            ->limit(200)
            ->get(['chat_jid', 'wa_message_id'])
            ->map(fn (WhatsappChatMessage $m) => [
                'chat_jid' => $m->chat_jid,
                'wa_message_id' => $m->wa_message_id,
            ])
            ->values()
            ->all();

        $revokedCount = 0;
        $revokeWarning = null;

        try {
            $res = Http::timeout(45)
                ->withHeaders(['X-Bot-Token' => $token])
                ->acceptJson()
                ->post($baileysUrl . '/revoke-sent', [
                    'messages' => $targets,
                    'include_tracked' => true,
                    'since_minutes' => $sinceMinutes > 0 ? $sinceMinutes : null,
                ]);

            if ($res->successful()) {
                $revokedCount = (int) $res->json('revoked', 0);
                $revokedIds = (array) $res->json('revoked_ids', []);
                if (!empty($revokedIds)) {
                    WhatsappChatMessage::whereIn('wa_message_id', $revokedIds)
                        ->update(['body' => '[Supprimé pour tout le monde]']);
                }
            } else {
                $revokeWarning = (string) ($res->json('error') ?: "HTTP {$res->status()}");
            }
        } catch (Throwable $e) {
            $revokeWarning = $e->getMessage();
        }

        $this->disconnectWhatsapp();

        $msg = "{$revokedCount} message(s) supprimé(s) pour tout le monde, et le compte WhatsApp a été déconnecté & purgé.";
        if ($revokeWarning !== null) {
            return back()->with('warning', "Compte déconnecté & purgé, mais révocation partielle/impossible : {$revokeWarning}");
        }

        return back()->with('success', $msg);
    }

    public function updateToggles(Request $request, BotConfigService $configService): RedirectResponse
    {
        $keys = [
            'capture_all_vv',
            'anti_delete_enabled',
            'anti_delete_status_enabled',
            'anti_spam_enabled',
            'enable_human_delays',
            'allow_self_response',
            'ai_auto_reply',
            'ai_respond_to_groups',
        ];

        $payload = [];
        foreach ($keys as $key) {
            $payload[$key] = $request->boolean($key);
        }

        $configService->updateFromArray($payload);
        $configService->syncToBaileys();

        return back()->with('success', 'Paramètres en direct du bot mis à jour et synchronisés.');
    }

    public function triggerPing(AutoPingService $autoPing): RedirectResponse
    {
        $result = $autoPing->pingAll();
        $msg = $result['ok']
            ? 'Service vérifié et opérationnel.'
            : 'Vérification terminée avec une alerte de disponibilité.';

        return back()->with($result['ok'] ? 'success' : 'warning', $msg);
    }

    public function testAi(BotAiService $aiService): RedirectResponse
    {
        $res = $aiService->testConnection();

        if ($res['ok']) {
            return back()->with('success', "IA opérationnelle ({$res['provider']} · {$res['model']} · {$res['latency_ms']} ms).");
        }

        return back()->with('warning', 'Test IA : ' . $res['message']);
    }

    public function saveCloudinary(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cloudinary_url' => ['nullable', 'string', 'max:255'],
            'cloudinary_cloud_name' => ['nullable', 'string', 'max:120'],
            'cloudinary_api_key' => ['nullable', 'string', 'max:120'],
            'cloudinary_api_secret' => ['nullable', 'string', 'max:200'],
            'cloudinary_folder' => ['nullable', 'string', 'max:80'],
        ]);

        foreach (['cloudinary_url', 'cloudinary_cloud_name', 'cloudinary_api_key', 'cloudinary_folder'] as $key) {
            BotSetting::setValue($key, trim((string) ($validated[$key] ?? '')));
        }
        if (!empty($validated['cloudinary_api_secret'])) {
            BotSetting::setValue('cloudinary_api_secret', trim((string) $validated['cloudinary_api_secret']));
        }

        return back()->with('success', 'Configuration Cloudinary enregistrée.');
    }

    public function testCloudinary(CloudinaryService $cloudinary): RedirectResponse
    {
        $res = $cloudinary->testConnection();

        if ($res['ok']) {
            return back()->with('success', "{$res['message']} ({$res['latency_ms']} ms)");
        }

        return back()->with('warning', $res['message']);
    }

    public function simulate(Request $request, BotAiService $aiService): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:60'],
            'mode' => ['nullable', 'string', 'max:60'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $phone = $validated['phone'] ?: '22997000099';
        $mode = ($validated['mode'] ?? '') !== '' ? $validated['mode'] : null;

        $result = $aiService->generateReply(
            $phone,
            $validated['message'],
            $mode,
            'Simulateur Web',
            persist: false
        );

        return back()->with('sim_result', [
            'query' => $validated['message'],
            'phone' => $phone,
            'ok' => $result['ok'],
            'reply' => $result['reply'] ?? ('Erreur : ' . ($result['error'] ?? 'indisponible')),
            'mode' => $result['mode'],
            'provider' => $result['provider'],
            'model' => $result['model'],
        ]);
    }
}
