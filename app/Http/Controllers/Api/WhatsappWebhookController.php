<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsappAuthState;
use App\Models\WhatsappBotStatus;
use App\Services\StockBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WhatsappWebhookController extends Controller
{
    public function incoming(Request $request, StockBotService $botService): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:4000'],
            'sender_name' => ['nullable', 'string', 'max:120'],
        ]);

        $result = $botService->handleIncomingMessage(
            $validated['from'],
            $validated['message'],
            $validated['sender_name'] ?? null
        );

        return response()->json($result);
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
            'keys' => ['required', 'array', 'max:500'],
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
}
