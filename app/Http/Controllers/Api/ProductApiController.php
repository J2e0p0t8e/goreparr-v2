<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\StockBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Product::with('wholesaler')->where('is_active', true);

        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }

        if ($request->filled('zone')) {
            $zone = $request->string('zone');
            $query->whereHas('wholesaler', fn ($q) => $q->where('sector_zone', $zone));
        }

        if ($request->boolean('available_only')) {
            $query->where('stock_qty', '>', 0);
        }

        return response()->json([
            'data' => $query->orderBy('name')->get(),
        ]);
    }

    public function check(Request $request, StockBotService $botService): JsonResponse
    {
        $q = (string) $request->query('q', '');
        if (trim($q) === '') {
            return response()->json(['error' => 'Paramètre q requis.'], 422);
        }

        $result = $botService->handleIncomingMessage('api-test', $q, 'API Check');

        return response()->json($result);
    }
}
