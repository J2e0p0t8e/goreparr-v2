<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AutoPingService
{
    public const CACHE_KEY = 'goreparr:auto_ping_last';

    /**
     * Ping the configured external URLs so Render does not put the free service to sleep.
     *
     * @return array{ok: bool, targets: array<int, array<string, mixed>>, ran_at: string}
     */
    public function pingAll(): array
    {
        $targets = [];
        $timeout = (int) config('goreparr.auto_ping.timeout_seconds', 15);
        $baseUrl = rtrim((string) config('goreparr.auto_ping.url'), '/');

        if ($baseUrl !== '') {
            $targets[] = $this->pingUrl($baseUrl . '/ping', 'laravel', $timeout);
        }

        $baileysUrl = rtrim((string) config('goreparr.auto_ping.baileys_public_url'), '/');
        if ($baileysUrl !== '' && $baileysUrl !== $baseUrl) {
            $targets[] = $this->pingUrl($baileysUrl . '/health', 'baileys', $timeout);
        }

        $allOk = !empty($targets) && collect($targets)->every(fn ($t) => $t['ok'] === true);
        $summary = [
            'ok' => $allOk,
            'targets' => $targets,
            'ran_at' => now()->toIso8601String(),
        ];

        Cache::put(self::CACHE_KEY, $summary, now()->addHours(24));

        return $summary;
    }

    public function lastResult(): ?array
    {
        return Cache::get(self::CACHE_KEY);
    }

    private function pingUrl(string $url, string $service, int $timeout): array
    {
        $started = microtime(true);

        try {
            $response = Http::timeout($timeout)
                ->withHeaders(['User-Agent' => 'GoReparr-AutoPing/2.0'])
                ->get($url);

            $latencyMs = (int) round((microtime(true) - $started) * 1000);
            $ok = $response->successful();

            if (!$ok) {
                Log::warning("AutoPing [{$service}] non-2xx", ['url' => $url, 'status' => $response->status()]);
            }

            return [
                'service' => $service,
                'url' => $url,
                'ok' => $ok,
                'status' => $response->status(),
                'latency_ms' => $latencyMs,
                'error' => null,
            ];
        } catch (Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $started) * 1000);
            Log::warning("AutoPing [{$service}] failed: {$e->getMessage()}", ['url' => $url]);

            return [
                'service' => $service,
                'url' => $url,
                'ok' => false,
                'status' => null,
                'latency_ms' => $latencyMs,
                'error' => $e->getMessage(),
            ];
        }
    }
}
