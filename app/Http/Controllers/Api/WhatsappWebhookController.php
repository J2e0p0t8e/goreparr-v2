<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsappAuthState;
use App\Models\WhatsappBotStatus;
use App\Models\WhatsappChatMessage;
use App\Services\BotAiService;
use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WhatsappWebhookController extends Controller
{
    public function incoming(Request $request, BotAiService $aiService): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:4000'],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'mode' => ['nullable', 'string', 'max:60'],
            'force' => ['nullable', 'boolean'],
            'is_group' => ['nullable', 'boolean'],
            'group_jid' => ['nullable', 'string', 'max:140'],
            'group_subject' => ['nullable', 'string', 'max:160'],
            'is_mentioned' => ['nullable', 'boolean'],
            'recent_group_context' => ['nullable', 'array', 'max:12'],
            'recent_group_context.*' => ['string', 'max:500'],
        ]);

        $force = (bool) ($validated['force'] ?? false);
        $isGroup = (bool) ($validated['is_group'] ?? false);

        if (!$force) {
            $allowed = $isGroup
                ? $aiService->shouldAutoReplyInGroup((string) ($validated['group_jid'] ?? ''), $validated['from'])
                : $aiService->shouldAutoReply($validated['from']);

            if (!$allowed) {
                return response()->json([
                    'handled' => false,
                    'reply' => null,
                    'reason' => 'auto_reply_disabled_or_filtered',
                ]);
            }
        }

        $result = $aiService->generateReply(
            $validated['from'],
            $validated['message'],
            $validated['mode'] ?? null,
            $validated['sender_name'] ?? null,
            persist: true,
            context: [
                'is_group' => $isGroup,
                'group_jid' => $validated['group_jid'] ?? null,
                'group_subject' => $validated['group_subject'] ?? null,
                'is_mentioned' => (bool) ($validated['is_mentioned'] ?? false),
                'recent_group_context' => $validated['recent_group_context'] ?? [],
            ]
        );

        return response()->json([
            'handled' => $result['ok'] && !($result['skipped'] ?? false),
            'skipped' => (bool) ($result['skipped'] ?? false),
            'reply' => $result['reply'],
            'mode' => $result['mode'],
            'provider' => $result['provider'],
            'model' => $result['model'],
            'typing_delay_ms' => $result['typing_delay_ms'],
            'error' => $result['error'],
        ]);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:connecting,qr_ready,connected,disconnected'],
            'qr_code' => ['nullable', 'string'],
            'connected_phone' => ['nullable', 'string', 'max:60'],
            'connected_name' => ['nullable', 'string', 'max:120'],
            'last_error' => ['nullable', 'string'],
        ]);

        $bot = WhatsappBotStatus::current();
        $status = $validated['status'];

        $bot->update([
            'status' => $status,
            'qr_code' => $status === 'qr_ready' ? ($validated['qr_code'] ?? null) : null,
            'connected_phone' => $validated['connected_phone'] ?? ($status === 'disconnected' ? null : $bot->connected_phone),
            'connected_name' => $validated['connected_name'] ?? ($status === 'disconnected' ? null : $bot->connected_name),
            'last_error' => $validated['last_error'] ?? null,
            'last_heartbeat_at' => now(),
        ]);

        return response()->json(['ok' => true, 'bot' => $bot->fresh()]);
    }

    public function getStatus(): JsonResponse
    {
        $bot = WhatsappBotStatus::current();

        return response()->json([
            'status' => $bot->status,
            'qr_code' => $bot->qr_code,
            'connected_phone' => $bot->connected_phone,
            'connected_name' => $bot->connected_name,
            'last_error' => $bot->last_error,
            'last_heartbeat_at' => $bot->last_heartbeat_at?->toIso8601String(),
        ]);
    }

    public function getAuthState(string $key): JsonResponse
    {
        $row = WhatsappAuthState::find($key);

        if (!$row) {
            return response()->json(['found' => false, 'value' => null]);
        }

        return response()->json(['found' => true, 'value' => $row->auth_value]);
    }

    public function setAuthState(Request $request, string $key): JsonResponse
    {
        $validated = $request->validate([
            'value' => ['required', 'string'],
        ]);

        WhatsappAuthState::updateOrCreate(
            ['auth_key' => $key],
            ['auth_value' => $validated['value']]
        );

        return response()->json(['ok' => true]);
    }

    public function deleteAuthState(string $key): JsonResponse
    {
        if ($key === '__all__') {
            WhatsappAuthState::query()->delete();
        } else {
            WhatsappAuthState::where('auth_key', $key)->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function batchGetAuthState(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'keys' => ['required', 'array', 'max:2000'],
            'keys.*' => ['required', 'string', 'max:191'],
        ]);

        $rows = WhatsappAuthState::whereIn('auth_key', $validated['keys'])
            ->pluck('auth_value', 'auth_key')
            ->all();

        return response()->json(['values' => $rows]);
    }

    public function batchSetAuthState(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'upserts' => ['nullable', 'array'],
            'deletes' => ['nullable', 'array'],
            'deletes.*' => ['string', 'max:191'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['upserts'] ?? [] as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    WhatsappAuthState::updateOrCreate(
                        ['auth_key' => $key],
                        ['auth_value' => $value]
                    );
                }
            }

            if (!empty($validated['deletes'])) {
                WhatsappAuthState::whereIn('auth_key', $validated['deletes'])->delete();
            }
        });

        return response()->json(['ok' => true]);
    }

    public function storeChatMessage(Request $request, CloudinaryService $cloudinary): JsonResponse
    {
        $validated = $request->validate([
            'chat_jid' => ['required', 'string', 'max:160'],
            'chat_name' => ['nullable', 'string', 'max:160'],
            'sender_phone' => ['nullable', 'string', 'max:80'],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'is_group' => ['nullable', 'boolean'],
            'direction' => ['nullable', 'string', 'in:in,out'],
            'message_type' => ['nullable', 'string', 'max:30'],
            'is_view_once' => ['nullable', 'boolean'],
            'body' => ['nullable', 'string', 'max:10000'],
            'media_url' => ['nullable', 'string', 'max:600'],
            'media_base64' => ['nullable', 'string'],
            'media_mime' => ['nullable', 'string', 'max:100'],
            'wa_message_id' => ['nullable', 'string', 'max:140'],
        ]);

        if (!empty($validated['wa_message_id'])) {
            $existing = WhatsappChatMessage::where('chat_jid', $validated['chat_jid'])
                ->where('wa_message_id', $validated['wa_message_id'])
                ->first();
            if ($existing) {
                return response()->json(['ok' => true, 'id' => $existing->id, 'deduplicated' => true]);
            }
        }

        $mediaUrl = $validated['media_url'] ?? null;
        $mediaPath = null;
        $publicId = null;
        $resourceType = null;

        if (!$mediaUrl && !empty($validated['media_base64'])) {
            $binary = base64_decode($validated['media_base64'], true);
            if ($binary !== false && strlen($binary) > 0 && strlen($binary) <= 16 * 1024 * 1024) {
                $mime = strtolower((string) ($validated['media_mime'] ?? ''));
                $ext = str_contains($mime, 'png') ? 'png'
                    : (str_contains($mime, 'webp') ? 'webp'
                    : (str_contains($mime, 'mp4') ? 'mp4'
                    : (str_contains($mime, 'ogg') ? 'ogg'
                    : (str_contains($mime, 'mp3') || str_contains($mime, 'mpeg') ? 'mp3'
                    : (match ($validated['message_type'] ?? 'text') {
                        'video', 'ptv' => 'mp4',
                        'audio' => 'ogg',
                        'sticker' => 'webp',
                        'image' => 'jpg',
                        default => 'bin',
                    })))));
                $shortName = Str::uuid() . '.' . $ext;

                if ($cloudinary->isConfigured()) {
                    $uploaded = $cloudinary->uploadBinary($binary, $shortName, 'chat');
                    if ($uploaded['ok'] && $uploaded['url']) {
                        $mediaUrl = $uploaded['url'];
                        $publicId = $uploaded['public_id'];
                        $resourceType = $uploaded['resource_type'];
                    }
                }

                if ($mediaUrl === null && strlen($binary) <= 3 * 1024 * 1024) {
                    $filename = 'captures/chat/' . now()->format('Y-m-d') . '/' . $shortName;
                    Storage::disk('local')->put($filename, $binary);
                    $mediaPath = $filename;
                }
            }
        }

        $direction = $validated['direction'] ?? 'in';

        $msg = WhatsappChatMessage::create([
            'chat_jid' => $validated['chat_jid'],
            'chat_name' => $validated['chat_name'] ?? null,
            'sender_phone' => $validated['sender_phone'] ?? null,
            'sender_name' => $validated['sender_name'] ?? null,
            'is_group' => (bool) ($validated['is_group'] ?? str_ends_with($validated['chat_jid'], '@g.us')),
            'direction' => $direction,
            'message_type' => $validated['message_type'] ?? 'text',
            'is_view_once' => (bool) ($validated['is_view_once'] ?? false),
            'body' => $validated['body'] ?? null,
            'media_url' => $mediaUrl,
            'media_path' => $mediaPath,
            'media_mime' => $validated['media_mime'] ?? null,
            'cloudinary_public_id' => $publicId,
            'cloudinary_resource_type' => $resourceType,
            'wa_message_id' => $validated['wa_message_id'] ?? null,
            'is_read' => $direction === 'out',
            'sent_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'id' => $msg->id,
            'media_url' => $mediaUrl,
        ], 201);
    }
}
