<?php

namespace App\Http\Controllers;

use App\Models\AiPersonality;
use App\Models\WhatsappBotStatus;
use App\Models\WhatsappChatMessage;
use App\Services\BotAiService;
use App\Services\BotConfigService;
use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ChatController extends Controller
{
    public function index(Request $request, BotConfigService $configService): View
    {
        $search = trim((string) $request->query('q', ''));
        $activeChat = trim((string) $request->query('chat', ''));

        $threads = $this->loadThreads($search);
        if ($activeChat === '' && $threads->isNotEmpty()) {
            $activeChat = (string) $threads->first()['chat_jid'];
        }

        if ($activeChat !== '') {
            WhatsappChatMessage::where('chat_jid', $activeChat)
                ->where('direction', 'in')
                ->where('is_read', false)
                ->update(['is_read' => true]);
            $threads = $this->loadThreads($search);
        }

        $messages = $activeChat !== ''
            ? WhatsappChatMessage::where('chat_jid', $activeChat)
                ->orderBy('id')
                ->limit(150)
                ->get()
            : collect();

        $activeMeta = $threads->firstWhere('chat_jid', $activeChat);
        $groups = $configService->fetchBaileysGroups();
        $personalities = AiPersonality::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get();
        $botStatus = WhatsappBotStatus::current();
        $botConfig = $configService->toBaileysConfig();
        $totalUnread = WhatsappChatMessage::where('direction', 'in')->where('is_read', false)->count();

        return view('messages.index', compact(
            'threads',
            'activeChat',
            'activeMeta',
            'messages',
            'groups',
            'personalities',
            'botStatus',
            'botConfig',
            'search',
            'totalUnread'
        ));
    }

    public function poll(Request $request): JsonResponse
    {
        $activeChat = trim((string) $request->query('chat', ''));
        $afterId = max(0, (int) $request->query('after_id', 0));
        $search = trim((string) $request->query('q', ''));

        if ($activeChat !== '') {
            WhatsappChatMessage::where('chat_jid', $activeChat)
                ->where('direction', 'in')
                ->where('is_read', false)
                ->update(['is_read' => true]);
        }

        $threads = $this->loadThreads($search)->values()->all();

        $newMessages = $activeChat !== ''
            ? WhatsappChatMessage::where('chat_jid', $activeChat)
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit(60)
                ->get()
                ->map(fn (WhatsappChatMessage $m) => $this->serializeMessage($m))
                ->values()
                ->all()
            : [];

        $totalUnread = WhatsappChatMessage::where('direction', 'in')->where('is_read', false)->count();

        return response()->json([
            'ok' => true,
            'threads' => $threads,
            'messages' => $newMessages,
            'total_unread' => $totalUnread,
        ]);
    }

    public function send(
        Request $request,
        CloudinaryService $cloudinary,
        BotConfigService $configService
    ): RedirectResponse|JsonResponse {
        $validated = $request->validate([
            'recipient' => ['required', 'string', 'max:160'],
            'chat_name' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:10000'],
            'media' => ['nullable', 'file', 'max:16384'],
        ]);

        $rawRecipient = trim((string) $validated['recipient']);
        $body = trim((string) ($validated['body'] ?? ''));
        $file = $request->file('media');

        if ($body === '' && !$file) {
            return $this->sendErrorResponse($request, 'Écris un message ou joins un média (image/vidéo/audio/fichier).');
        }

        $chatJid = $this->normalizeRecipientJid($rawRecipient, $configService);
        if (!$chatJid) {
            return $this->sendErrorResponse($request, 'Destinataire invalide (numéro avec indicatif ou identifiant groupe @g.us requis).');
        }

        $isGroup = str_ends_with($chatJid, '@g.us');
        $mediaUrl = null;
        $mediaPath = null;
        $mediaMime = null;
        $mediaType = 'text';
        $cloudinaryPublicId = null;
        $cloudinaryResourceType = null;
        $mediaBase64ForGateway = null;
        $fileName = null;

        if ($file) {
            $binary = file_get_contents($file->getRealPath());
            $mediaMime = (string) ($file->getMimeType() ?: 'application/octet-stream');
            $fileName = $file->getClientOriginalName() ?: ('fichier.' . $file->extension());
            $mediaType = str_starts_with($mediaMime, 'image/') ? 'image'
                : (str_starts_with($mediaMime, 'video/') ? 'video'
                : (str_starts_with($mediaMime, 'audio/') ? 'audio' : 'document'));

            if ($binary !== false && $binary !== '') {
                $mediaBase64ForGateway = base64_encode($binary);

                if ($cloudinary->isConfigured()) {
                    $ext = $file->extension() ?: 'bin';
                    $uploaded = $cloudinary->uploadBinary($binary, Str::uuid() . '.' . $ext, 'sent');
                    if ($uploaded['ok'] && $uploaded['url']) {
                        $mediaUrl = $uploaded['url'];
                        $cloudinaryPublicId = $uploaded['public_id'];
                        $cloudinaryResourceType = $uploaded['resource_type'];
                    }
                }

                if ($mediaUrl === null && strlen($binary) <= 3 * 1024 * 1024) {
                    $filename = 'captures/sent/' . now()->format('Y-m-d') . '/' . Str::uuid() . '.' . ($file->extension() ?: 'bin');
                    Storage::disk('local')->put($filename, $binary);
                    $mediaPath = $filename;
                }
            }
        }

        $baileysUrl = (string) config('bot.baileys_url');
        $token = (string) config('bot.bot_api_token');

        $sentWaMessageId = null;

        try {
            $payload = [
                'to' => $chatJid,
                'message' => $body,
            ];
            if ($file) {
                $payload['media_type'] = $mediaType;
                $payload['media_mime'] = $mediaMime;
                $payload['file_name'] = $fileName;
                if ($mediaUrl) {
                    $payload['media_url'] = $mediaUrl;
                } elseif ($mediaBase64ForGateway) {
                    $payload['media_base64'] = $mediaBase64ForGateway;
                }
            }

            $res = Http::timeout(45)
                ->withHeaders(['X-Bot-Token' => $token])
                ->acceptJson()
                ->post($baileysUrl . '/send', $payload);

            if (!$res->successful()) {
                $err = (string) ($res->json('error') ?: "Erreur Baileys HTTP {$res->status()}");

                return $this->sendErrorResponse($request, "Envoi impossible : {$err}");
            }

            $sentWaMessageId = $res->json('wa_message_id');
        } catch (Throwable $e) {
            return $this->sendErrorResponse($request, 'Passerelle WhatsApp inaccessible : ' . $e->getMessage());
        }

        $existingName = WhatsappChatMessage::where('chat_jid', $chatJid)
            ->whereNotNull('chat_name')
            ->latest('id')
            ->value('chat_name');

        $record = WhatsappChatMessage::create([
            'wa_message_id' => $sentWaMessageId,
            'chat_jid' => $chatJid,
            'chat_name' => trim((string) ($validated['chat_name'] ?? '')) ?: $existingName,
            'sender_phone' => preg_replace('/\D+/', '', (string) config('bot.owner_number', '')) ?: null,
            'sender_name' => 'Moi',
            'is_group' => $isGroup,
            'direction' => 'out',
            'message_type' => $mediaType,
            'is_view_once' => false,
            'body' => $body !== '' ? $body : ($fileName ? "[{$mediaType}] {$fileName}" : null),
            'media_url' => $mediaUrl,
            'media_path' => $mediaPath,
            'media_mime' => $mediaMime,
            'cloudinary_public_id' => $cloudinaryPublicId,
            'cloudinary_resource_type' => $cloudinaryResourceType,
            'is_read' => true,
            'sent_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $this->serializeMessage($record)]);
        }

        return redirect()
            ->route('messages.index', ['chat' => $chatJid])
            ->with('success', 'Message envoyé sur WhatsApp.');
    }

    public function suggestAi(Request $request, BotAiService $aiService): JsonResponse
    {
        $validated = $request->validate([
            'chat_jid' => ['required', 'string', 'max:160'],
            'mode' => ['nullable', 'string', 'max:60'],
        ]);

        $lastIncoming = WhatsappChatMessage::where('chat_jid', $validated['chat_jid'])
            ->where('direction', 'in')
            ->whereNotNull('body')
            ->where('body', '!=', '')
            ->latest('id')
            ->first();

        $prompt = $lastIncoming?->body ?: 'Salut ! Rédige un court message amical pour relancer la conversation.';
        $phone = $lastIncoming?->sender_phone ?: explode('@', $validated['chat_jid'])[0];

        $res = $aiService->generateReply(
            $phone,
            $prompt,
            ($validated['mode'] ?? '') !== '' ? $validated['mode'] : null,
            $lastIncoming?->sender_name,
            persist: false
        );

        return response()->json([
            'ok' => $res['ok'],
            'reply' => $res['reply'],
            'error' => $res['error'],
        ], $res['ok'] ? 200 : 502);
    }

    public function media(WhatsappChatMessage $message): StreamedResponse|RedirectResponse
    {
        if ($message->media_url) {
            return redirect()->away($message->media_url);
        }

        abort_unless(
            $message->media_path && Storage::disk('local')->exists($message->media_path),
            404,
            'Média introuvable.'
        );

        return Storage::disk('local')->response(
            $message->media_path,
            null,
            ['Content-Type' => $message->media_mime ?: 'application/octet-stream']
        );
    }

    public function destroyThread(Request $request, CloudinaryService $cloudinary): RedirectResponse
    {
        $chatJid = trim((string) $request->input('chat_jid', ''));
        if ($chatJid === '') {
            return back();
        }

        $rows = WhatsappChatMessage::where('chat_jid', $chatJid)->get();
        foreach ($rows as $row) {
            if ($row->cloudinary_public_id) {
                $cloudinary->deleteAsset($row->cloudinary_public_id, $row->cloudinary_resource_type);
            }
            if ($row->media_path && Storage::disk('local')->exists($row->media_path)) {
                Storage::disk('local')->delete($row->media_path);
            }
        }

        WhatsappChatMessage::where('chat_jid', $chatJid)->delete();

        return redirect()->route('messages.index')->with('success', 'Conversation supprimée.');
    }

    /**
     * Supprime pour tout le monde sur WhatsApp les messages envoyés par le bot/compte.
     */
    public function revokeSent(Request $request): RedirectResponse
    {
        $chatJid = trim((string) $request->input('chat_jid', ''));
        $messageId = (int) $request->input('message_id', 0);
        $sinceMinutes = (int) $request->input('since_minutes', 0);

        $query = WhatsappChatMessage::where('direction', 'out')
            ->whereNotNull('wa_message_id')
            ->where('wa_message_id', '!=', '')
            ->where(function ($q) {
                $q->whereNull('body')->orWhere('body', '!=', '[Supprimé pour tout le monde]');
            });

        if ($messageId > 0) {
            $query->where('id', $messageId);
        } elseif ($chatJid !== '') {
            $query->where('chat_jid', $chatJid);
        }
        if ($sinceMinutes > 0) {
            $query->where('created_at', '>=', now()->subMinutes($sinceMinutes));
        }

        $rows = $query->latest('id')->limit(200)->get();
        $targets = $rows->map(fn (WhatsappChatMessage $m) => [
            'chat_jid' => $m->chat_jid,
            'wa_message_id' => $m->wa_message_id,
        ])->values()->all();

        $baileysUrl = (string) config('bot.baileys_url');
        $token = (string) config('bot.bot_api_token');

        try {
            $res = Http::timeout(45)
                ->withHeaders(['X-Bot-Token' => $token])
                ->acceptJson()
                ->post($baileysUrl . '/revoke-sent', [
                    'messages' => $targets,
                    'include_tracked' => $messageId === 0,
                    'chat_jid' => $chatJid !== '' ? $chatJid : null,
                    'since_minutes' => $sinceMinutes > 0 ? $sinceMinutes : null,
                ]);

            if (!$res->successful()) {
                $err = (string) ($res->json('error') ?: "Erreur Baileys HTTP {$res->status()}");

                return back()->with('warning', "Suppression WhatsApp impossible : {$err}");
            }

            $revokedIds = (array) $res->json('revoked_ids', []);
            $revokedCount = (int) $res->json('revoked', 0);
            $failedCount = (int) $res->json('failed', 0);

            if (!empty($revokedIds)) {
                WhatsappChatMessage::whereIn('wa_message_id', $revokedIds)
                    ->update(['body' => '[Supprimé pour tout le monde]']);
            }

            return back()->with(
                'success',
                "{$revokedCount} message(s) supprimé(s) pour tout le monde sur WhatsApp"
                . ($failedCount > 0 ? " ({$failedCount} échec(s))." : '.')
            );
        } catch (Throwable $e) {
            return back()->with('warning', 'Passerelle WhatsApp inaccessible : ' . $e->getMessage());
        }
    }

    private function loadThreads(string $search = '')
    {
        $latestIds = WhatsappChatMessage::select(DB::raw('MAX(id) as max_id'))
            ->groupBy('chat_jid')
            ->pluck('max_id');

        if ($latestIds->isEmpty()) {
            return collect();
        }

        $latestRows = WhatsappChatMessage::whereIn('id', $latestIds)
            ->orderByDesc('id')
            ->get();

        $unreadCounts = WhatsappChatMessage::select('chat_jid', DB::raw('COUNT(*) as cnt'))
            ->where('direction', 'in')
            ->where('is_read', false)
            ->groupBy('chat_jid')
            ->pluck('cnt', 'chat_jid');

        $mapped = $latestRows->map(function (WhatsappChatMessage $row) use ($unreadCounts) {
            return [
                'chat_jid' => $row->chat_jid,
                'label' => $row->displayLabel(),
                'is_group' => $row->is_group,
                'last_body' => $row->body ?: ($row->message_type !== 'text' ? "[{$row->message_type}]" : ''),
                'last_direction' => $row->direction,
                'is_view_once' => $row->is_view_once,
                'last_at_human' => ($row->sent_at ?? $row->created_at)?->diffForHumans() ?? '',
                'unread' => (int) ($unreadCounts[$row->chat_jid] ?? 0),
            ];
        });

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $mapped = $mapped->filter(fn (array $t) => str_contains(mb_strtolower($t['label'] . ' ' . $t['chat_jid'] . ' ' . $t['last_body']), $needle));
        }

        return $mapped->values();
    }

    private function normalizeRecipientJid(string $input, BotConfigService $configService): ?string
    {
        if (str_contains($input, '@')) {
            return preg_match('/^[a-zA-Z0-9._-]+@(s\.whatsapp\.net|g\.us|lid)$/', $input) ? $input : null;
        }

        $normalized = $configService->normalizePhone($input);
        if ($normalized === '' || strlen($normalized) < 7) {
            return null;
        }

        return $normalized . '@s.whatsapp.net';
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMessage(WhatsappChatMessage $m): array
    {
        $mediaSrc = $m->media_url ?: ($m->media_path ? route('messages.media', $m) : null);

        return [
            'id' => $m->id,
            'chat_jid' => $m->chat_jid,
            'sender_name' => $m->sender_name ?: ($m->sender_phone ? ('+' . $m->sender_phone) : ($m->direction === 'out' ? 'Moi' : 'Contact')),
            'direction' => $m->direction,
            'message_type' => $m->message_type,
            'is_view_once' => $m->is_view_once,
            'body' => $m->body,
            'media_src' => $mediaSrc,
            'media_url' => $m->media_url,
            'media_mime' => $m->media_mime,
            'time' => ($m->sent_at ?? $m->created_at)?->format('d/m H:i') ?? '',
        ];
    }

    private function sendErrorResponse(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'error' => $message], 422);
        }

        return back()->withInput()->with('warning', $message);
    }
}
