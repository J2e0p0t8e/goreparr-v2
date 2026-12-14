<?php

namespace App\Services;

use App\Models\BotSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class CloudinaryService
{
    /**
     * @return array{cloud_name: string, api_key: string, api_secret: string, folder: string}
     */
    public function credentials(): array
    {
        $readSetting = function (string $key, string $configPath): string {
            $envVal = trim((string) config($configPath, ''));
            if ($envVal !== '') {
                return $envVal;
            }

            try {
                return trim((string) (BotSetting::getValue($key) ?? ''));
            } catch (Throwable) {
                return '';
            }
        };

        $cloudName = $readSetting('cloudinary_cloud_name', 'bot.cloudinary.cloud_name');
        $apiKey = $readSetting('cloudinary_api_key', 'bot.cloudinary.api_key');
        $apiSecret = $readSetting('cloudinary_api_secret', 'bot.cloudinary.api_secret');
        $folder = trim($readSetting('cloudinary_folder', 'bot.cloudinary.folder') ?: 'j4y3-bot', '/');
        $rawUrl = $readSetting('cloudinary_url', 'bot.cloudinary.url');

        if ($rawUrl !== '' && ($cloudName === '' || $apiKey === '' || $apiSecret === '')) {
            $parts = parse_url($rawUrl);
            if (is_array($parts)) {
                $cloudName = $cloudName ?: (string) ($parts['host'] ?? '');
                $apiKey = $apiKey ?: (string) ($parts['user'] ?? '');
                $apiSecret = $apiSecret ?: (string) ($parts['pass'] ?? '');
            }
        }

        return [
            'cloud_name' => $cloudName,
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
            'folder' => $folder,
        ];
    }

    public function isConfigured(): bool
    {
        $creds = $this->credentials();

        return $creds['cloud_name'] !== '' && $creds['api_key'] !== '' && $creds['api_secret'] !== '';
    }

    /**
     * @return array{ok: bool, url: ?string, public_id: ?string, resource_type: ?string, error: ?string}
     */
    public function uploadBinary(string $binary, string $filename, ?string $subfolder = null): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'url' => null,
                'public_id' => null,
                'resource_type' => null,
                'error' => 'Cloudinary non configuré.',
            ];
        }

        $creds = $this->credentials();
        $timestamp = time();
        $folder = trim(implode('/', array_filter([$creds['folder'], $subfolder ? trim($subfolder, '/') : null])), '/');

        $paramsToSign = ['timestamp' => $timestamp];
        if ($folder !== '') {
            $paramsToSign['folder'] = $folder;
        }
        ksort($paramsToSign);

        $signatureBase = collect($paramsToSign)
            ->map(fn ($val, $key) => "{$key}={$val}")
            ->implode('&') . $creds['api_secret'];

        $signature = sha1($signatureBase);
        $endpoint = "https://api.cloudinary.com/v1_1/{$creds['cloud_name']}/auto/upload";

        try {
            $payload = [
                'api_key' => $creds['api_key'],
                'timestamp' => (string) $timestamp,
                'signature' => $signature,
            ];
            if ($folder !== '') {
                $payload['folder'] = $folder;
            }

            $response = Http::timeout(45)
                ->attach('file', $binary, $filename)
                ->post($endpoint, $payload);

            if (!$response->successful()) {
                $err = (string) ($response->json('error.message') ?: "HTTP {$response->status()}");
                Log::warning('[Cloudinary] Upload failed', ['error' => $err]);

                return [
                    'ok' => false,
                    'url' => null,
                    'public_id' => null,
                    'resource_type' => null,
                    'error' => $err,
                ];
            }

            $json = $response->json();

            return [
                'ok' => true,
                'url' => (string) ($json['secure_url'] ?? $json['url'] ?? ''),
                'public_id' => (string) ($json['public_id'] ?? ''),
                'resource_type' => (string) ($json['resource_type'] ?? 'image'),
                'error' => null,
            ];
        } catch (Throwable $e) {
            Log::warning('[Cloudinary] Upload exception: ' . $e->getMessage());

            return [
                'ok' => false,
                'url' => null,
                'public_id' => null,
                'resource_type' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function deleteAsset(?string $publicId, ?string $resourceType = 'image'): bool
    {
        if (!$publicId || !$this->isConfigured()) {
            return false;
        }

        $creds = $this->credentials();
        $timestamp = time();
        $type = in_array($resourceType, ['image', 'video', 'raw'], true) ? $resourceType : 'image';
        $signature = sha1("public_id={$publicId}&timestamp={$timestamp}{$creds['api_secret']}");

        try {
            $response = Http::timeout(15)->asForm()->post(
                "https://api.cloudinary.com/v1_1/{$creds['cloud_name']}/{$type}/destroy",
                [
                    'public_id' => $publicId,
                    'api_key' => $creds['api_key'],
                    'timestamp' => (string) $timestamp,
                    'signature' => $signature,
                ]
            );

            return $response->successful();
        } catch (Throwable $e) {
            Log::debug('[Cloudinary] Destroy skipped: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * @return array{ok: bool, latency_ms: int, message: string}
     */
    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'latency_ms' => 0,
                'message' => 'Cloudinary non configuré (renseigne CLOUDINARY_URL ou Cloud Name + API Key + API Secret).',
            ];
        }

        $started = microtime(true);
        // 1x1 transparent PNG
        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $upload = $this->uploadBinary((string) $tinyPng, 'j4y3-healthcheck.png', 'healthcheck');
        $latencyMs = (int) round((microtime(true) - $started) * 1000);

        if (!$upload['ok']) {
            return [
                'ok' => false,
                'latency_ms' => $latencyMs,
                'message' => 'Échec connexion Cloudinary : ' . ($upload['error'] ?? 'Erreur inconnue'),
            ];
        }

        if (!empty($upload['public_id'])) {
            $this->deleteAsset($upload['public_id'], $upload['resource_type'] ?? 'image');
        }

        return [
            'ok' => true,
            'latency_ms' => $latencyMs,
            'message' => 'Cloudinary opérationnel (upload et suppression vérifiés).',
        ];
    }
}
