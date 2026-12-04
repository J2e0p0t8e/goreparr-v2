<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsappBotStatus;
use App\Services\AutoPingService;
use App\Services\NvidiaAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function ping(): JsonResponse
    {
        return response()->json([
            'status' => 'alive',
            'service' => 'goreparr-v2-laravel',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function health(AutoPingService $autoPing, NvidiaAiService $nvidia): JsonResponse
    {
        $dbOk = true;
        $dbError = null;

        try {
            DB::select('SELECT 1');
        } catch (Throwable $e) {
            $dbOk = false;
            $dbError = $e->getMessage();
        }

        $bot = WhatsappBotStatus::current();

        return response()->json([
            'status' => $dbOk ? 'ok' : 'degraded',
            'service' => 'goreparr-v2-laravel',
            'database' => $dbOk ? 'connected' : 'error',
            'database_error' => $dbError,
            'ai_nvidia' => [
                'active' => $nvidia->isActive(),
                'model' => $nvidia->getModel(),
            ],
            'whatsapp_bot' => [
                'status' => $bot->status,
                'connected_phone' => $bot->connected_phone,
                'last_heartbeat_at' => $bot->last_heartbeat_at?->toIso8601String(),
            ],
            'auto_ping' => $autoPing->lastResult(),
            'timestamp' => now()->toIso8601String(),
        ], $dbOk ? 200 : 503);
    }

    public function triggerAutoPing(AutoPingService $autoPing): JsonResponse
    {
        return response()->json($autoPing->pingAll());
    }
}
