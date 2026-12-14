<?php

$parsePhones = static function (?string $raw): array {
    if ($raw === null || trim($raw) === '') {
        return [];
    }

    return array_values(array_unique(array_filter(array_map(
        static fn (string $phone) => preg_replace('/\D+/', '', trim($phone)),
        explode(',', $raw)
    ))));
};

$ownerNumber = preg_replace('/\D+/', '', (string) env('WHATSAPP_OWNER_NUMBER', env('WHATSAPP_ADMIN_PHONES', '22960698085')));
$ownerNumbers = $parsePhones(env('WHATSAPP_OWNER_NUMBERS', env('WHATSAPP_ADMIN_PHONES', '2290160698085,22960698085,21054584049701')));
if ($ownerNumber !== '' && !in_array($ownerNumber, $ownerNumbers, true)) {
    array_unshift($ownerNumbers, $ownerNumber);
}

return [
    'app_brand' => env('BOT_NAME', 'J4y3-Bot'),
    'owner_name' => env('BOT_OWNER_NAME', 'J4y3 Admin'),

    'hidden_admin_path' => trim((string) env('ADMIN_HIDDEN_PATH', 'work'), '/') ?: 'work',

    'bot_api_token' => env('BOT_API_TOKEN', 'j4y3-bot-secret-token'),
    'admin_access_password' => (string) env('ADMIN_ACCESS_PASSWORD', ''),
    'baileys_url' => rtrim((string) env('BAILEYS_SERVICE_URL', 'http://127.0.0.1:3001'), '/'),

    'prefix' => env('BOT_PREFIX', '!'),
    'owner_number' => $ownerNumber,
    'owner_numbers' => $ownerNumbers,

    'defaults' => [
        'capture_all_vv' => filter_var(env('CAPTURE_ALL_VV', true), FILTER_VALIDATE_BOOLEAN),
        'anti_delete_enabled' => filter_var(env('ANTI_DELETE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'anti_delete_status_enabled' => filter_var(env('ANTI_DELETE_STATUS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'anti_spam_enabled' => filter_var(env('ANTI_SPAM_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'enable_human_delays' => filter_var(env('ENABLE_HUMAN_DELAYS', true), FILTER_VALIDATE_BOOLEAN),
        'allow_self_response' => filter_var(env('ALLOW_SELF_RESPONSE', true), FILTER_VALIDATE_BOOLEAN),
        'ai_auto_reply' => filter_var(env('AI_AUTO_REPLY', false), FILTER_VALIDATE_BOOLEAN),
        'ai_respond_to_groups' => filter_var(env('AI_RESPOND_TO_GROUPS', false), FILTER_VALIDATE_BOOLEAN),
        'ai_max_context_messages' => (int) env('AI_MAX_CONTEXT_MESSAGES', 10),
    ],

    'auto_ping' => [
        'enabled' => filter_var(env('AUTO_PING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'url' => env('AUTO_PING_URL') ?: env('RENDER_EXTERNAL_URL') ?: env('APP_URL', 'http://127.0.0.1:8000'),
        'baileys_public_url' => env('BAILEYS_PUBLIC_URL') ?: env('BAILEYS_SERVICE_URL'),
        'interval_seconds' => (int) env('AUTO_PING_INTERVAL_SECONDS', 600),
        'timeout_seconds' => (int) env('AUTO_PING_TIMEOUT_SECONDS', 15),
    ],

    'cloudinary' => [
        'url' => env('CLOUDINARY_URL', ''),
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME', ''),
        'api_key' => env('CLOUDINARY_API_KEY', ''),
        'api_secret' => env('CLOUDINARY_API_SECRET', ''),
        'folder' => trim((string) env('CLOUDINARY_FOLDER', 'j4y3-bot'), '/'),
    ],

    'ai' => [
        'enabled' => filter_var(env('AI_ENABLED', env('NVIDIA_ENABLED', true)), FILTER_VALIDATE_BOOLEAN),
        'default_provider' => strtolower((string) env('AI_PROVIDER', 'nvidia')),
        'default_model' => env('AI_MODEL', ''),
        'timeout_seconds' => (int) env('AI_TIMEOUT_SECONDS', env('NVIDIA_TIMEOUT_SECONDS', 25)),
        'providers' => [
            'nvidia' => [
                'label' => 'NVIDIA NIM',
                'api_key' => env('NVIDIA_API_KEY', ''),
                'base_url' => rtrim((string) env('NVIDIA_BASE_URL', 'https://integrate.api.nvidia.com/v1'), '/'),
                'model' => env('NVIDIA_MODEL', 'nvidia/nemotron-3.5-lightning-30b-a3b'),
            ],
            'groq' => [
                'label' => 'Groq',
                'api_key' => env('GROQ_API_KEY', ''),
                'base_url' => rtrim((string) env('GROQ_BASE_URL', 'https://api.groq.com/openai/v1'), '/'),
                'model' => env('GROQ_MODEL', 'llama-3.3-70b-versatile'),
            ],
            'gemini' => [
                'label' => 'Google Gemini',
                'api_key' => env('GEMINI_API_KEY', env('GOOGLE_API_KEY', '')),
                'base_url' => rtrim((string) env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'), '/'),
                'model' => env('GEMINI_MODEL', 'gemini-2.5-flash-lite'),
            ],
            'cerebras' => [
                'label' => 'Cerebras',
                'api_key' => env('CEREBRAS_API_KEY', ''),
                'base_url' => rtrim((string) env('CEREBRAS_BASE_URL', 'https://api.cerebras.ai/v1'), '/'),
                'model' => env('CEREBRAS_MODEL', 'llama3.1-8b'),
            ],
            'openrouter' => [
                'label' => 'OpenRouter',
                'api_key' => env('OPENROUTER_API_KEY', ''),
                'base_url' => rtrim((string) env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'), '/'),
                'model' => env('OPENROUTER_MODEL', 'deepseek/deepseek-chat'),
            ],
            'openai' => [
                'label' => 'OpenAI',
                'api_key' => env('OPENAI_API_KEY', ''),
                'base_url' => rtrim((string) env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
                'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
            ],
        ],
    ],
];
