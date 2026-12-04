<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\WhatsappWebhookController;
use App\Models\Product;
use App\Models\StockInquiry;
use App\Models\WhatsappAuthState;
use App\Models\WhatsappBotStatus;
use App\Models\Wholesaler;
use App\Services\AutoPingService;
use App\Services\NvidiaAiService;
use App\Services\StockBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class DashboardController extends Controller
{
    public function index(AutoPingService $autoPing, NvidiaAiService $nvidia): View
    {
        $totalProducts = Product::where('is_active', true)->count();
        $inStockCount = Product::where('is_active', true)->where('stock_qty', '>', 0)->count();
        $lowOrOutCount = Product::where('is_active', true)
            ->whereColumn('stock_qty', '<=', 'min_threshold')
            ->count();
        $wholesalersCount = Wholesaler::where('is_active', true)->count();
        $todayInquiriesCount = StockInquiry::whereDate('created_at', today())->count();

        $recentInquiries = StockInquiry::latest()->limit(8)->get();
        $lowStockProducts = Product::with('wholesaler')
            ->where('is_active', true)
            ->whereColumn('stock_qty', '<=', 'min_threshold')
            ->orderBy('stock_qty')
            ->limit(6)
            ->get();

        $botStatus = WhatsappBotStatus::current();
        $lastPing = $autoPing->lastResult();

        $nvidiaStatus = [
            'active' => $nvidia->isActive(),
            'enabled' => $nvidia->isEnabled(),
            'model' => $nvidia->getModel(),
            'masked_key' => $nvidia->maskedApiKey(),
            'models' => config('goreparr.nvidia.available_models', []),
        ];

        return view('dashboard', compact(
            'totalProducts',
            'inStockCount',
            'lowOrOutCount',
            'wholesalersCount',
            'todayInquiriesCount',
            'recentInquiries',
            'lowStockProducts',
            'botStatus',
            'lastPing',
            'nvidiaStatus'
        ));
    }

    public function whatsappStatus(WhatsappWebhookController $webhook): JsonResponse
    {
        return $webhook->getStatus();
    }

    public function disconnectWhatsapp(): RedirectResponse
    {
        $baileysUrl = config('goreparr.baileys_url');
        $token = (string) config('goreparr.bot_api_token');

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

    public function downloadGuidePdf(): BinaryFileResponse
    {
        $pdfPath = base_path('docs/Guide_Utilisation_GoReparr_V2_Bot_Stock.pdf');
        abort_unless(File::exists($pdfPath), 404, 'Guide PDF introuvable.');

        return response()->download($pdfPath, 'Guide_Utilisation_GoReparr_V2_Bot_Stock.pdf');
    }

    public function triggerPing(AutoPingService $autoPing): RedirectResponse
    {
        $result = $autoPing->pingAll();
        $msg = $result['ok']
            ? 'Auto-ping exécuté avec succès.'
            : 'Auto-ping terminé avec au moins une cible en erreur (vérifiez AUTO_PING_URL).';

        return back()->with($result['ok'] ? 'success' : 'warning', $msg);
    }

    public function testNvidia(NvidiaAiService $nvidia): RedirectResponse
    {
        $res = $nvidia->testConnection();

        if ($res['ok']) {
            return back()->with('success', "NVIDIA API connectée ({$res['model']}, {$res['latency_ms']}ms) : « {$res['reply']} »");
        }

        return back()->with('warning', "Échec test NVIDIA ({$res['model']}) : {$res['error']}");
    }

    public function simulate(Request $request, StockBotService $botService): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $result = $botService->handleIncomingMessage(
            $validated['phone'] ?: '22997000099',
            $validated['message'],
            'Simulateur Web'
        );

        return back()->with('sim_result', [
            'query' => $validated['message'],
            'reply' => $result['reply'],
            'matched_count' => $result['matched_count'],
            'detected_zone' => $result['detected_zone'],
            'ai_used' => $result['ai_used'],
        ]);
    }
}
