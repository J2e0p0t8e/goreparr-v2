<?php

namespace Database\Seeders;

use App\Models\AiPersonality;
use App\Models\BotSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class J4y3BotSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/personality.json');
        $personalities = File::exists($jsonPath)
            ? (json_decode(File::get($jsonPath), true) ?: [])
            : [];

        $defaultPersonality = $personalities['default'] ?? $personalities['personality'] ?? null;
        if (is_array($defaultPersonality)) {
            AiPersonality::firstOrCreate(
                ['slug' => 'default'],
                [
                    'name' => 'PDG (Standard)',
                    'system_prompt' => (string) ($defaultPersonality['systemPrompt'] ?? ''),
                    'description' => (string) ($defaultPersonality['description'] ?? ''),
                    'examples' => $defaultPersonality['examples'] ?? [],
                    'is_active' => true,
                    'is_default' => true,
                ]
            );
        }

        if (isset($personalities['romantic'])) {
            AiPersonality::firstOrCreate(
                ['slug' => 'romantic'],
                [
                    'name' => 'Mode Romantique',
                    'system_prompt' => (string) ($personalities['romantic']['systemPrompt'] ?? ''),
                    'description' => (string) ($personalities['romantic']['description'] ?? ''),
                    'examples' => $personalities['romantic']['examples'] ?? [],
                    'is_active' => true,
                    'is_default' => false,
                ]
            );
        }

        $defaults = [
            'capture_all_vv' => config('bot.defaults.capture_all_vv', true) ? 'true' : 'false',
            'anti_delete_enabled' => config('bot.defaults.anti_delete_enabled', true) ? 'true' : 'false',
            'anti_delete_status_enabled' => config('bot.defaults.anti_delete_status_enabled', true) ? 'true' : 'false',
            'anti_spam_enabled' => config('bot.defaults.anti_spam_enabled', true) ? 'true' : 'false',
            'enable_human_delays' => config('bot.defaults.enable_human_delays', true) ? 'true' : 'false',
            'allow_self_response' => config('bot.defaults.allow_self_response', true) ? 'true' : 'false',
            'ai_auto_reply' => config('bot.defaults.ai_auto_reply', false) ? 'true' : 'false',
            'ai_respond_to_groups' => config('bot.defaults.ai_respond_to_groups', false) ? 'true' : 'false',
            'ai_provider' => (string) config('bot.ai.default_provider', 'nvidia'),
            'ai_model' => (string) config('bot.ai.default_model', ''),
            'ai_max_context_messages' => (string) config('bot.defaults.ai_max_context_messages', 10),
            'ai_allowed_numbers' => json_encode([]),
            'ai_blocked_numbers' => json_encode([]),
            'ai_romantic_numbers' => json_encode([]),
            'ai_allowed_groups' => json_encode([]),
            'contact_personalities' => json_encode([]),
            'authorized_users' => json_encode([]),
            'anti_delete_skip_groups' => json_encode([]),
            'anti_delete_focus_jids' => json_encode([]),
        ];

        foreach ($defaults as $key => $value) {
            BotSetting::firstOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value]
            );
        }

        $this->call(BusinessShowcaseSeeder::class);
    }
}
