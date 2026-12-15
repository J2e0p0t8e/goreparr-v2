<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiPersonality;
use App\Models\BotEvent;
use App\Models\ScheduledTask;
use App\Models\WhatsappConversationMessage;
use App\Services\BotAiService;
use App\Services\BotConfigService;
use App\Services\BusinessShowcaseService;
use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BotApiController extends Controller
{
    public function getConfig(BotConfigService $configService): JsonResponse
    {
        $personalities = AiPersonality::where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['slug', 'name', 'is_default']);

        return response()->json([
            'ok' => true,
            'config' => $configService->toBaileysConfig(),
            'personalities' => $personalities,
        ]);
    }

    public function updateConfig(Request $request, BotConfigService $configService): JsonResponse
    {
        $validated = $request->validate([
            'capture_all_vv' => ['sometimes', 'boolean'],
            'anti_delete_enabled' => ['sometimes', 'boolean'],
            'anti_delete_status_enabled' => ['sometimes', 'boolean'],
            'anti_spam_enabled' => ['sometimes', 'boolean'],
            'enable_human_delays' => ['sometimes', 'boolean'],
            'allow_self_response' => ['sometimes', 'boolean'],
            'ai_auto_reply' => ['sometimes', 'boolean'],
            'ai_respond_to_groups' => ['sometimes', 'boolean'],
            'ai_provider' => ['sometimes', 'string', 'max:40'],
            'ai_model' => ['sometimes', 'nullable', 'string', 'max:120'],
            'ai_max_context_messages' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'ai_allowed_numbers' => ['sometimes', 'array'],
            'ai_blocked_numbers' => ['sometimes', 'array'],
            'ai_romantic_numbers' => ['sometimes', 'array'],
            'ai_allowed_groups' => ['sometimes', 'array'],
            'contact_personalities' => ['sometimes', 'array'],
            'authorized_users' => ['sometimes', 'array'],
            'anti_delete_skip_groups' => ['sometimes', 'array'],
            'anti_delete_focus_jids' => ['sometimes', 'array'],
        ]);

        if (array_key_exists('ai_model', $validated) && $validated['ai_model'] === null) {
            $validated['ai_model'] = '';
        }

        $configService->updateFromArray($validated);

        return response()->json([
            'ok' => true,
            'config' => $configService->toBaileysConfig(),
        ]);
    }

    public function storeEvent(Request $request, CloudinaryService $cloudinary): JsonResponse
    {
        $validated = $request->validate([
            'event_type' => ['required', 'string', 'in:view_once,anti_delete,ai_reply,command'],
            'chat_jid' => ['nullable', 'string', 'max:140'],
            'sender_phone' => ['nullable', 'string', 'max:80'],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'source_label' => ['nullable', 'string', 'max:180'],
            'media_type' => ['nullable', 'string', 'max:40'],
            'content' => ['nullable', 'string', 'max:10000'],
            'media_base64' => ['nullable', 'string'],
            'media_mime' => ['nullable', 'string', 'max:100'],
            'ai_mode' => ['nullable', 'string', 'max:60'],
            'ai_provider' => ['nullable', 'string', 'max:60'],
            'reply_text' => ['nullable', 'string', 'max:10000'],
            'metadata' => ['nullable', 'array'],
        ]);

        $mediaPath = null;
        $mediaUrl = null;
        $cloudinaryPublicId = null;
        $cloudinaryResourceType = null;

        if (!empty($validated['media_base64'])) {
            $binary = base64_decode($validated['media_base64'], true);
            if ($binary !== false && strlen($binary) > 0 && strlen($binary) <= 16 * 1024 * 1024) {
                $ext = $this->guessExtension($validated['media_mime'] ?? null, $validated['media_type'] ?? null);
                $shortName = Str::uuid() . '.' . $ext;

                if ($cloudinary->isConfigured()) {
                    $uploaded = $cloudinary->uploadBinary($binary, $shortName, $validated['event_type']);
                    if ($uploaded['ok'] && $uploaded['url']) {
                        $mediaUrl = $uploaded['url'];
                        $cloudinaryPublicId = $uploaded['public_id'];
                        $cloudinaryResourceType = $uploaded['resource_type'];
                    }
                }

                if ($mediaUrl === null && strlen($binary) <= 3 * 1024 * 1024) {
                    $filename = 'captures/' . now()->format('Y-m-d') . '/' . $shortName;
                    Storage::disk('local')->put($filename, $binary);
                    $mediaPath = $filename;
                }
            }
        }

        $event = BotEvent::create([
            'event_type' => $validated['event_type'],
            'chat_jid' => $validated['chat_jid'] ?? null,
            'sender_phone' => $validated['sender_phone'] ?? null,
            'sender_name' => $validated['sender_name'] ?? null,
            'source_label' => $validated['source_label'] ?? null,
            'media_type' => $validated['media_type'] ?? null,
            'content' => $validated['content'] ?? null,
            'media_path' => $mediaPath,
            'media_url' => $mediaUrl,
            'media_mime' => $validated['media_mime'] ?? null,
            'cloudinary_public_id' => $cloudinaryPublicId,
            'cloudinary_resource_type' => $cloudinaryResourceType,
            'ai_mode' => $validated['ai_mode'] ?? null,
            'ai_provider' => $validated['ai_provider'] ?? null,
            'reply_text' => $validated['reply_text'] ?? null,
            'metadata' => $validated['metadata'] ?? null,
        ]);

        return response()->json([
            'ok' => true,
            'event_id' => $event->id,
            'media_url' => $mediaUrl ?: ($mediaPath ? route('events.media', $event) : null),
        ], 201);
    }

    public function aiAsk(Request $request, BotAiService $aiService): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'string', 'max:100'],
            'question' => ['required', 'string', 'max:4000'],
            'mode' => ['nullable', 'string', 'max:60'],
            'sender_name' => ['nullable', 'string', 'max:120'],
        ]);

        $result = $aiService->generateReply(
            $validated['from'],
            $validated['question'],
            $validated['mode'] ?? null,
            $validated['sender_name'] ?? null
        );

        return response()->json($result, $result['ok'] ? 200 : 502);
    }

    public function aiClear(Request $request, BotAiService $aiService): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:100'],
        ]);

        $deleted = $aiService->clearHistory($validated['phone'] ?? null);

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }

    public function aiStats(BotAiService $aiService): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'provider' => $aiService->activeProvider(),
            'model' => $aiService->activeModel(),
            'active_conversations' => WhatsappConversationMessage::distinct('phone_wa')->count('phone_wa'),
            'total_messages' => WhatsappConversationMessage::count(),
        ]);
    }

    public function listTasks(Request $request): JsonResponse
    {
        $query = ScheduledTask::where('status', 'pending')->orderBy('run_at');
        if ($request->boolean('due')) {
            $query->where('run_at', '<=', now());
        }

        return response()->json([
            'ok' => true,
            'tasks' => $query->get(),
        ]);
    }

    public function createTask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:message,status'],
            'target_jid' => ['nullable', 'string', 'max:140'],
            'schedule_label' => ['required', 'string', 'max:80'],
            'run_at_ms' => ['required', 'integer'],
            'payload_text' => ['nullable', 'string', 'max:4000'],
            'media_base64' => ['nullable', 'string'],
            'media_type' => ['nullable', 'string', 'max:30'],
            'media_mime' => ['nullable', 'string', 'max:100'],
            'ptt' => ['nullable', 'boolean'],
        ]);

        $task = ScheduledTask::create([
            'type' => $validated['type'],
            'target_jid' => $validated['target_jid'] ?? null,
            'schedule_label' => $validated['schedule_label'],
            'run_at' => Carbon::createFromTimestampMs($validated['run_at_ms']),
            'payload_text' => $validated['payload_text'] ?? null,
            'media_base64' => $validated['media_base64'] ?? null,
            'media_type' => $validated['media_type'] ?? null,
            'media_mime' => $validated['media_mime'] ?? null,
            'ptt' => (bool) ($validated['ptt'] ?? false),
            'status' => 'pending',
        ]);

        return response()->json(['ok' => true, 'task' => $task], 201);
    }

    public function updateTask(Request $request, ScheduledTask $task): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,sent,failed,cancelled'],
            'last_error' => ['nullable', 'string'],
        ]);

        $task->update([
            'status' => $validated['status'],
            'last_error' => $validated['last_error'] ?? null,
            'sent_at' => $validated['status'] === 'sent' ? now() : $task->sent_at,
        ]);

        return response()->json(['ok' => true, 'task' => $task->fresh()]);
    }

    public function deleteTask(ScheduledTask $task): JsonResponse
    {
        $task->update(['status' => 'cancelled']);

        return response()->json(['ok' => true]);
    }

    public function resetTasks(): JsonResponse
    {
        $count = ScheduledTask::where('status', 'pending')->update(['status' => 'cancelled']);

        return response()->json(['ok' => true, 'cancelled' => $count]);
    }

    public function listOffers(BusinessShowcaseService $showcase): JsonResponse
    {
        $offers = $showcase->activeOffers()->map(fn ($o) => [
            'id' => $o->id,
            'slug' => $o->slug,
            'title' => $o->title,
            'category' => $o->category,
            'price_fcfa' => $o->price_fcfa,
            'price_label' => $o->formattedPrice(),
            'delivery_days' => $o->delivery_days,
            'tagline' => $o->tagline,
            'deliverables' => $o->deliverables ?? [],
            'cta_type' => $o->cta_type,
        ])->values();

        return response()->json([
            'ok' => true,
            'profile' => $showcase->profile(),
            'offers' => $offers,
        ]);
    }

    public function createOrder(Request $request, BusinessShowcaseService $showcase): JsonResponse
    {
        $validated = $request->validate([
            'order_type' => ['nullable', 'string', 'in:quote,booking'],
            'service_offer_id' => ['nullable', 'integer'],
            'service_slug' => ['nullable', 'string', 'max:120'],
            'client_name' => ['nullable', 'string', 'max:120'],
            'client_phone' => ['required', 'string', 'max:60'],
            'chat_jid' => ['nullable', 'string', 'max:160'],
            'brief' => ['required', 'string', 'max:4000'],
            'preferred_slot' => ['nullable', 'string', 'max:140'],
        ]);

        $order = $showcase->createOrder([
            ...$validated,
            'order_type' => $validated['order_type'] ?? 'quote',
            'client_name' => $validated['client_name'] ?: ('+' . preg_replace('/\D+/', '', $validated['client_phone'])),
            'source' => 'whatsapp',
        ]);

        return response()->json([
            'ok' => true,
            'order' => [
                'id' => $order->id,
                'reference' => $order->reference,
                'order_type' => $order->order_type,
                'offer_title' => $order->offer?->title,
                'quoted_amount_fcfa' => $order->quoted_amount_fcfa,
                'status' => $order->status,
            ],
            'profile' => $showcase->profile(),
        ], 201);
    }

    private function guessExtension(?string $mime, ?string $mediaType): string
    {
        $mime = strtolower((string) $mime);
        if (str_contains($mime, 'png')) {
            return 'png';
        }
        if (str_contains($mime, 'webp')) {
            return 'webp';
        }
        if (str_contains($mime, 'mp4')) {
            return 'mp4';
        }
        if (str_contains($mime, 'ogg')) {
            return 'ogg';
        }
        if (str_contains($mime, 'mpeg') || str_contains($mime, 'mp3')) {
            return 'mp3';
        }
        if (str_contains($mime, 'jpeg') || str_contains($mime, 'jpg')) {
            return 'jpg';
        }

        return match ($mediaType) {
            'video', 'ptv' => 'mp4',
            'audio' => 'ogg',
            'sticker' => 'webp',
            'image' => 'jpg',
            default => 'bin',
        };
    }
}
