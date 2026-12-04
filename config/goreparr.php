<?php

return [
    'app_brand' => 'GoRéparr V2',

    'micro_zones' => [
        'Godomey/Togoudo',
        'Calavi/Tankpè',
        'Fidjrossè/Haie Vive',
        'Cotonou Centre',
        'Akpakpa',
        'Porto-Novo',
    ],

    'categories' => [
        'froid' => 'Froid & Climatisation',
        'plomberie' => 'Plomberie',
        'electricite' => 'Électricité',
        'mecanique' => 'Mécanique',
        'serrurerie' => 'Serrurerie',
    ],

    'bot_api_token' => env('BOT_API_TOKEN', 'goreparr-secret-token'),

    'admin_access_password' => (string) env('ADMIN_ACCESS_PASSWORD', ''),

    'baileys_url' => rtrim((string) env('BAILEYS_SERVICE_URL', 'http://127.0.0.1:3001'), '/'),

    'admin_phones' => array_values(array_filter(array_map(
        static fn (string $phone) => preg_replace('/\D+/', '', trim($phone)),
        explode(',', (string) env('WHATSAPP_ADMIN_PHONES', ''))
    ))),

    'auto_ping' => [
        'enabled' => filter_var(env('AUTO_PING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'url' => env('AUTO_PING_URL') ?: env('RENDER_EXTERNAL_URL') ?: env('APP_URL', 'http://127.0.0.1:8000'),
        'baileys_public_url' => env('BAILEYS_PUBLIC_URL') ?: env('BAILEYS_SERVICE_URL'),
        'interval_seconds' => (int) env('AUTO_PING_INTERVAL_SECONDS', 600),
        'timeout_seconds' => (int) env('AUTO_PING_TIMEOUT_SECONDS', 15),
    ],

    'nvidia' => [
        'enabled' => filter_var(env('NVIDIA_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'api_key' => env('NVIDIA_API_KEY', ''),
        'base_url' => rtrim((string) env('NVIDIA_BASE_URL', 'https://integrate.api.nvidia.com/v1'), '/'),
        'model' => env('NVIDIA_MODEL', 'nvidia/nemotron-3.5-bolt-e4b'),
        'timeout_seconds' => (int) env('NVIDIA_TIMEOUT_SECONDS', 25),
        'history_limit' => (int) env('NVIDIA_HISTORY_LIMIT', 8),
        'available_models' => [
            'nvidia/nemotron-3.5-bolt-e4b' => 'Nemotron 3.5 Bolt E4B (Le plus rapide — ~580ms)',
            'nvidia/nemotron-3.5-lightning-30b-a3b' => 'Nemotron 3.5 Lightning 30B-A3B (Raisonnement rapide)',
            'meta/llama-3.3-70b-instruct' => 'Llama 3.3 70B Instruct',
            'qwen/qwen2.5-72b-instruct' => 'Qwen 2.5 72B Instruct',
        ],
    ],
];
