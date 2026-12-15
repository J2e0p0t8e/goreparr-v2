<?php

namespace Tests\Feature;

use App\Models\AiPersonality;
use App\Models\BotEvent;
use App\Models\ScheduledTask;
use App\Models\WhatsappBotStatus;
use App\Services\AutoPingService;
use Database\Seeders\J4y3BotSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class J4y3BotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(J4y3BotSeeder::class);
        config(['bot.bot_api_token' => 'test-secret']);
        config(['bot.admin_access_password' => 'StrongTestPass!2026']);
        config(['bot.hidden_admin_path' => 'work']);
        config(['bot.ai.enabled' => true]);
        config(['bot.ai.providers.nvidia.api_key' => 'nvapi-test-key']);
        config(['bot.cloudinary.url' => '']);
        config(['bot.cloudinary.cloud_name' => '']);
        config(['bot.cloudinary.api_key' => '']);
        config(['bot.cloudinary.api_secret' => '']);
    }

    public function test_bot_api_requires_valid_token(): void
    {
        $this->getJson('/api/bot/config')->assertStatus(401);
        $this->postJson('/api/whatsapp/incoming', [
            'from' => '22997000099',
            'message' => 'Salut',
        ])->assertStatus(401);
    }

    public function test_seeder_populates_personalities_and_config_sync(): void
    {
        $this->assertDatabaseHas('ai_personalities', ['slug' => 'default', 'is_default' => true]);
        $this->assertDatabaseHas('ai_personalities', ['slug' => 'romantic']);

        $res = $this->withHeader('X-Bot-Token', 'test-secret')
            ->getJson('/api/bot/config');

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('config.captureAllVV', true)
            ->assertJsonPath('config.antiDeleteEnabled', true)
            ->assertJsonPath('config.aiAutoReply', false);

        $update = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/config', [
                'ai_auto_reply' => true,
                'ai_romantic_numbers' => ['2290160698085'],
                'authorized_users' => ['22997000011'],
            ]);

        $update->assertOk()
            ->assertJsonPath('config.aiAutoReply', true)
            ->assertJsonPath('config.aiRomanticNumbers.0', '2290160698085')
            ->assertJsonPath('config.authorizedUsers.0', '22997000011');
    }

    public function test_ai_dm_auto_reply_respects_filters_and_romantic_personality(): void
    {
        Http::fake([
            'integrate.api.nvidia.com/*' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Cv et toi bébé ?']],
                ],
            ], 200),
        ]);

        // Disabled by default -> not handled
        $disabledRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '2290160698085',
                'message' => 'Ça va ?',
            ]);
        $disabledRes->assertOk()->assertJsonPath('handled', false);

        // Enable AI auto-reply + romantic number + blocked number
        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/config', [
                'ai_auto_reply' => true,
                'ai_romantic_numbers' => ['2290160698085'],
                'ai_blocked_numbers' => ['22999999999'],
            ])->assertOk();

        // Blocked number -> ignored
        $blockedRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22999999999',
                'message' => 'Allo',
            ]);
        $blockedRes->assertOk()->assertJsonPath('handled', false);

        // Romantic contact -> uses romantic mode & persists history + event
        $romanticRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '2290160698085',
                'message' => 'Tu fais quoi ?',
                'sender_name' => 'Ma Belle',
            ]);

        $romanticRes->assertOk()
            ->assertJsonPath('handled', true)
            ->assertJsonPath('mode', 'romantic')
            ->assertJsonPath('reply', 'Cv et toi bébé ?');

        $this->assertDatabaseHas('whatsapp_conversation_messages', [
            'phone_wa' => '2290160698085',
            'mode' => 'romantic',
            'role' => 'user',
            'content' => 'Tu fais quoi ?',
        ]);

        $this->assertDatabaseHas('bot_events', [
            'event_type' => 'ai_reply',
            'sender_phone' => '2290160698085',
            'ai_mode' => 'romantic',
        ]);
    }

    public function test_view_once_and_anti_delete_events_store_and_serve_media(): void
    {
        Storage::fake('local');

        $pngBytes = base64_encode('fake-image-bytes');

        $res = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/events', [
                'event_type' => 'view_once',
                'chat_jid' => '22997000011@s.whatsapp.net',
                'sender_phone' => '22997000011',
                'sender_name' => 'Alice',
                'source_label' => 'Discussion privée',
                'media_type' => 'image',
                'content' => 'Regarde vite',
                'media_base64' => $pngBytes,
                'media_mime' => 'image/jpeg',
            ]);

        $res->assertCreated()->assertJsonPath('ok', true);
        $eventId = $res->json('event_id');
        $event = BotEvent::findOrFail($eventId);
        $this->assertNotNull($event->media_path);
        Storage::disk('local')->assertExists($event->media_path);

        // Web route in hidden vault requires auth
        $this->get('/work/captures')->assertRedirect('/work/login');

        $this->post('/work/login', ['password' => 'StrongTestPass!2026'])
            ->assertRedirect('/work');

        $this->get('/work/captures?type=view_once')
            ->assertOk()
            ->assertSee('Alice')
            ->assertSee('Regarde vite');

        $this->get("/work/captures/{$eventId}/media")
            ->assertOk();
    }

    public function test_cloudinary_upload_and_delete_when_configured(): void
    {
        config(['bot.cloudinary.url' => 'cloudinary://mykey:mysecret@mycloud']);

        Http::fake([
            'api.cloudinary.com/v1_1/mycloud/auto/upload' => Http::response([
                'secure_url' => 'https://res.cloudinary.com/mycloud/image/upload/v1/j4y3-bot/view_once/pic.jpg',
                'public_id' => 'j4y3-bot/view_once/pic',
                'resource_type' => 'image',
            ], 200),
            'api.cloudinary.com/v1_1/mycloud/image/destroy' => Http::response(['result' => 'ok'], 200),
        ]);

        $res = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/events', [
                'event_type' => 'view_once',
                'sender_phone' => '22997000011',
                'media_type' => 'image',
                'media_base64' => base64_encode('fake-jpg'),
                'media_mime' => 'image/jpeg',
            ]);

        $res->assertCreated()
            ->assertJsonPath('media_url', 'https://res.cloudinary.com/mycloud/image/upload/v1/j4y3-bot/view_once/pic.jpg');

        $eventId = $res->json('event_id');
        $this->assertDatabaseHas('bot_events', [
            'id' => $eventId,
            'cloudinary_public_id' => 'j4y3-bot/view_once/pic',
            'media_url' => 'https://res.cloudinary.com/mycloud/image/upload/v1/j4y3-bot/view_once/pic.jpg',
        ]);

        $this->post('/work/login', ['password' => 'StrongTestPass!2026'])->assertRedirect('/work');
        $this->get('/work/captures')->assertOk()->assertSee('Cloudinary');
        $this->get("/work/captures/{$eventId}/media")
            ->assertRedirect('https://res.cloudinary.com/mycloud/image/upload/v1/j4y3-bot/view_once/pic.jpg');

        $this->delete("/work/captures/{$eventId}")->assertRedirect();
        $this->assertDatabaseMissing('bot_events', ['id' => $eventId]);
    }

    public function test_scheduled_tasks_lifecycle_and_dashboard_pages(): void
    {
        $createRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/tasks', [
                'type' => 'message',
                'target_jid' => '22960698085@s.whatsapp.net',
                'schedule_label' => '12/12/2026 22:00',
                'run_at_ms' => now()->subMinute()->getTimestampMs(),
                'payload_text' => 'Rappel test',
            ]);

        $createRes->assertCreated();
        $taskId = $createRes->json('task.id');

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->getJson('/api/bot/tasks?due=1')
            ->assertOk()
            ->assertJsonCount(1, 'tasks');

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->patchJson("/api/bot/tasks/{$taskId}", ['status' => 'sent'])
            ->assertOk()
            ->assertJsonPath('task.status', 'sent');

        $this->assertDatabaseHas('scheduled_tasks', [
            'id' => $taskId,
            'status' => 'sent',
        ]);

        // Hidden Vault Dashboard & Personalities CRUD
        $this->post('/work/login', ['password' => 'StrongTestPass!2026'])->assertRedirect('/work');
        $this->get('/work')->assertOk()->assertSee('Panneau')->assertSee('j4y3-charte.css');
        $this->get('/work/personalities')->assertOk()->assertSee('PDG (Standard)');
        $this->get('/work/scheduler')->assertOk()->assertSee('Rappel test');

        $this->post('/work/personalities', [
            'name' => 'Coach Business',
            'slug' => 'business',
            'system_prompt' => 'Tu es direct et pro.',
            'description' => 'Ton professionnel.',
            'examples_json' => '[{"user":"Bonjour","assistant":"Bonjour, quel est le sujet ?"}]',
        ])->assertRedirect();

        $this->assertDatabaseHas('ai_personalities', ['slug' => 'business', 'name' => 'Coach Business']);
        $this->assertNotNull(AiPersonality::where('slug', 'business')->first());
    }

    public function test_ping_and_health_endpoints(): void
    {
        $this->getJson('/ping')
            ->assertOk()
            ->assertJsonPath('status', 'alive')
            ->assertJsonPath('service', 'j4y3-bot-laravel');

        Http::fake(['*' => Http::response(['status' => 'alive'], 200)]);
        app(AutoPingService::class)->pingAll();

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }

    public function test_authorized_group_human_like_ai_reply_and_no_reply_skip(): void
    {
        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/config', [
                'ai_auto_reply' => true,
                'ai_allowed_groups' => ['120363000000111@g.us'],
            ])->assertOk();

        // Unauthorized group -> ignored
        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000011',
                'message' => 'Salut la team',
                'is_group' => true,
                'group_jid' => '120363999999999@g.us',
                'group_subject' => 'Autre Groupe',
            ])->assertOk()->assertJsonPath('handled', false);

        Http::fakeSequence()
            ->push(['choices' => [['message' => ['content' => 'Yes tranquille et toi ?']]]], 200)
            ->push(['choices' => [['message' => ['content' => '[NO_REPLY]']]]], 200);

        // Authorized group -> natural human reply
        $okRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000011',
                'message' => 'PDG ça dit quoi ?',
                'sender_name' => 'Marc',
                'is_group' => true,
                'group_jid' => '120363000000111@g.us',
                'group_subject' => 'Dev Bénin',
                'is_mentioned' => true,
                'recent_group_context' => ['[Jean]: Salut les gars'],
            ]);

        $okRes->assertOk()
            ->assertJsonPath('handled', true)
            ->assertJsonPath('skipped', false)
            ->assertJsonPath('reply', 'Yes tranquille et toi ?');

        // When AI decides [NO_REPLY], bot stays silent
        $skipRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000022',
                'message' => 'Jean tu passes demain ?',
                'sender_name' => 'Paul',
                'is_group' => true,
                'group_jid' => '120363000000111@g.us',
                'group_subject' => 'Dev Bénin',
                'is_mentioned' => false,
            ]);

        $skipRes->assertOk()
            ->assertJsonPath('handled', false)
            ->assertJsonPath('skipped', true)
            ->assertJsonPath('reply', null);
    }

    public function test_public_home_shows_clean_bot_page_without_leaking_vault(): void
    {
        $this->get('/')
            ->assertStatus(404)
            ->assertSee('inaccessible')
            ->assertDontSee('J4y3')
            ->assertDontSee('/work');

        $this->get('/work')->assertRedirect('/work/login');
    }

    public function test_cloudinary_stores_video_and_allows_panel_configuration_and_test(): void
    {
        Http::fake([
            'api.cloudinary.com/v1_1/panelcloud/auto/upload' => Http::sequence()
                ->push([
                    'secure_url' => 'https://res.cloudinary.com/panelcloud/image/upload/v1/j4y3-bot/healthcheck/ok.png',
                    'public_id' => 'j4y3-bot/healthcheck/ok',
                    'resource_type' => 'image',
                ], 200)
                ->push([
                    'secure_url' => 'https://res.cloudinary.com/panelcloud/video/upload/v1/j4y3-bot/anti_delete/clip.mp4',
                    'public_id' => 'j4y3-bot/anti_delete/clip',
                    'resource_type' => 'video',
                ], 200),
            'api.cloudinary.com/v1_1/panelcloud/image/destroy' => Http::response(['result' => 'ok'], 200),
            'api.cloudinary.com/v1_1/panelcloud/video/destroy' => Http::response(['result' => 'ok'], 200),
        ]);

        $this->post('/work/login', ['password' => 'StrongTestPass!2026'])->assertRedirect('/work');

        // Configure Cloudinary via dashboard form (saved in BotSetting)
        $this->post('/work/cloudinary/settings', [
            'cloudinary_cloud_name' => 'panelcloud',
            'cloudinary_api_key' => 'key123',
            'cloudinary_api_secret' => 'sec456',
            'cloudinary_folder' => 'j4y3-bot',
        ])->assertRedirect();

        $this->post('/work/cloudinary/test')
            ->assertRedirect()
            ->assertSessionHas('success');

        // Upload a video capture (anti_delete) and verify video tag + Cloudinary badge on web captures page
        $videoRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/events', [
                'event_type' => 'anti_delete',
                'sender_phone' => '22997000033',
                'media_type' => 'video',
                'media_base64' => base64_encode('fake-mp4-bytes'),
                'media_mime' => 'video/mp4',
            ]);

        $videoRes->assertCreated()
            ->assertJsonPath('media_url', 'https://res.cloudinary.com/panelcloud/video/upload/v1/j4y3-bot/anti_delete/clip.mp4');

        $eventId = $videoRes->json('event_id');

        $this->get('/work/captures')
            ->assertOk()
            ->assertSee('Cloudinary')
            ->assertSee('https://res.cloudinary.com/panelcloud/video/upload/v1/j4y3-bot/anti_delete/clip.mp4');

        $this->get("/work/captures/{$eventId}/media")
            ->assertRedirect('https://res.cloudinary.com/panelcloud/video/upload/v1/j4y3-bot/anti_delete/clip.mp4');

        $this->delete("/work/captures/{$eventId}")->assertRedirect();
        $this->assertDatabaseMissing('bot_events', ['id' => $eventId]);
    }

    public function test_web_messaging_inbox_reply_send_ai_draft_and_delete_thread(): void
    {
        // 1. Incoming regular + View-Once message captured from Baileys
        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/chat-messages', [
                'chat_jid' => '22997000044@s.whatsapp.net',
                'chat_name' => 'Koffi Dev',
                'sender_phone' => '22997000044',
                'sender_name' => 'Koffi',
                'direction' => 'in',
                'message_type' => 'text',
                'body' => 'Salut chef, tu es dispo ?',
                'wa_message_id' => 'MSG_101',
            ])->assertCreated();

        // Deduplicated on same wa_message_id
        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/chat-messages', [
                'chat_jid' => '22997000044@s.whatsapp.net',
                'body' => 'Doublon',
                'wa_message_id' => 'MSG_101',
            ])->assertOk()->assertJsonPath('deduplicated', true);

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/chat-messages', [
                'chat_jid' => '22997000044@s.whatsapp.net',
                'chat_name' => 'Koffi Dev',
                'sender_phone' => '22997000044',
                'sender_name' => 'Koffi',
                'direction' => 'in',
                'message_type' => 'image',
                'is_view_once' => true,
                'body' => '[Vue Unique image]',
                'media_url' => 'https://res.cloudinary.com/demo/image/upload/v1/vo.jpg',
                'media_mime' => 'image/jpeg',
            ])->assertCreated();

        $this->post('/work/login', ['password' => 'StrongTestPass!2026'])->assertRedirect('/work');

        Http::fake([
            '127.0.0.1:3001/chats' => Http::response(['ok' => true, 'groups' => [['jid' => '120363000000111@g.us', 'subject' => 'Dev Bénin']]], 200),
            '127.0.0.1:3001/send' => Http::response(['ok' => true], 200),
            'integrate.api.nvidia.com/*' => Http::response(['choices' => [['message' => ['content' => 'Oui Koffi, dis-moi tout !']]]], 200),
        ]);

        // 2. Open web inbox & verify both messages and Vue Unique badge render + unread becomes 0
        $this->get('/work/messages?chat=22997000044@s.whatsapp.net')
            ->assertOk()
            ->assertSee('Koffi Dev')
            ->assertSee('Salut chef, tu es dispo ?')
            ->assertSee('Vue Unique');

        $this->assertDatabaseMissing('whatsapp_chat_messages', [
            'chat_jid' => '22997000044@s.whatsapp.net',
            'direction' => 'in',
            'is_read' => false,
        ]);

        // 3. Suggest AI draft
        $this->postJson('/work/messages/suggest-ai', [
            'chat_jid' => '22997000044@s.whatsapp.net',
        ])->assertOk()->assertJsonPath('reply', 'Oui Koffi, dis-moi tout !');

        // 4. Send reply from web UI to contact + send to group JID
        $this->post('/work/messages/send', [
            'recipient' => '22997000044@s.whatsapp.net',
            'body' => 'Yes dispo, appelle-moi',
        ])->assertRedirect();

        $this->post('/work/messages/send', [
            'recipient' => '120363000000111@g.us',
            'body' => 'Bonsoir le groupe !',
        ])->assertRedirect();

        $this->assertDatabaseHas('whatsapp_chat_messages', [
            'chat_jid' => '22997000044@s.whatsapp.net',
            'direction' => 'out',
            'body' => 'Yes dispo, appelle-moi',
        ]);
        $this->assertDatabaseHas('whatsapp_chat_messages', [
            'chat_jid' => '120363000000111@g.us',
            'is_group' => true,
            'direction' => 'out',
            'body' => 'Bonsoir le groupe !',
        ]);

        // 5. Delete thread cleanly
        $this->delete('/work/messages/thread', [
            'chat_jid' => '22997000044@s.whatsapp.net',
        ])->assertRedirect();
        $this->assertDatabaseMissing('whatsapp_chat_messages', ['chat_jid' => '22997000044@s.whatsapp.net']);
    }

    public function test_web_ui_authorizes_group_and_contact_for_bot_reactions(): void
    {
        $this->post('/work/login', ['password' => 'StrongTestPass!2026'])->assertRedirect('/work');

        Http::fake([
            '127.0.0.1:3001/chats' => Http::response([
                'ok' => true,
                'groups' => [['jid' => '120363000000222@g.us', 'subject' => 'Team Bénin']],
            ], 200),
            '127.0.0.1:3001/sync-config' => Http::response(['ok' => true], 200),
            'integrate.api.nvidia.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'On gère ça tout de suite !']]],
            ], 200),
        ]);

        // Live group shows up on Personalities authorization panel
        $this->get('/work/personalities')
            ->assertOk()
            ->assertSee('Team Bénin')
            ->assertSee('120363000000222@g.us');

        // 1-click authorize group from UI -> enables ai_auto_reply & adds group to ai_allowed_groups
        $this->post('/work/personalities/authorize-target', [
            'target' => '120363000000222@g.us',
            'action' => 'toggle_group',
        ])->assertRedirect();

        // Bot now reacts automatically in that group
        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000055',
                'message' => 'PDG tu es chaud ?',
                'sender_name' => 'Gildas',
                'is_group' => true,
                'group_jid' => '120363000000222@g.us',
                'group_subject' => 'Team Bénin',
                'is_mentioned' => true,
            ])->assertOk()
            ->assertJsonPath('handled', true)
            ->assertJsonPath('reply', 'On gère ça tout de suite !');

        // 1-click block DM contact -> bot ignores incoming DM from that contact
        $this->post('/work/personalities/authorize-target', [
            'target' => '22997000055@s.whatsapp.net',
            'action' => 'toggle_dm_block',
        ])->assertRedirect();

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000055',
                'message' => 'Allo',
            ])->assertOk()
            ->assertJsonPath('handled', false);
    }

    public function test_revoke_sent_messages_for_everyone_before_disconnecting_whatsapp(): void
    {
        $this->post('/work/login', ['password' => 'StrongTestPass!2026'])->assertRedirect('/work');

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/auth/creds', ['value' => '{"creds":"ok"}'])
            ->assertOk();

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/chat-messages', [
                'wa_message_id' => 'WAMID_AI_01',
                'chat_jid' => '22997000088@s.whatsapp.net',
                'chat_name' => 'Koffi',
                'direction' => 'out',
                'message_type' => 'text',
                'body' => 'Réponse IA à supprimer',
            ])->assertCreated();

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/chat-messages', [
                'wa_message_id' => 'WAMID_AI_02',
                'chat_jid' => '120363000000777@g.us',
                'chat_name' => 'Groupe Dev',
                'is_group' => true,
                'direction' => 'out',
                'message_type' => 'text',
                'body' => 'Réponse groupe à supprimer',
            ])->assertCreated();

        $callOrder = [];

        Http::fake(function ($request) use (&$callOrder) {
            if (str_ends_with($request->url(), '/revoke-sent')) {
                $callOrder[] = 'revoke-sent';

                return Http::response([
                    'ok' => true,
                    'attempted' => 2,
                    'revoked' => 2,
                    'failed' => 0,
                    'revoked_ids' => ['WAMID_AI_01', 'WAMID_AI_02'],
                ], 200);
            }
            if (str_ends_with($request->url(), '/logout')) {
                $callOrder[] = 'logout';

                return Http::response(['ok' => true], 200);
            }

            return Http::response(['ok' => true], 200);
        });

        $this->post('/work/whatsapp/revoke-and-disconnect')
            ->assertRedirect();

        $this->assertSame(['revoke-sent', 'logout'], $callOrder);

        $this->assertDatabaseHas('whatsapp_chat_messages', [
            'wa_message_id' => 'WAMID_AI_01',
            'body' => '[Supprimé pour tout le monde]',
        ]);
        $this->assertDatabaseHas('whatsapp_chat_messages', [
            'wa_message_id' => 'WAMID_AI_02',
            'body' => '[Supprimé pour tout le monde]',
        ]);
        $this->assertDatabaseCount('whatsapp_auth_states', 0);
        $this->assertDatabaseHas('whatsapp_bot_statuses', ['status' => 'disconnected']);
    }

    public function test_personalities_page_and_deprecated_nvidia_model_sanitization(): void
    {
        $this->post('/work/login', ['password' => 'StrongTestPass!2026'])->assertRedirect('/work');

        \App\Models\BotSetting::setValue('ai_model', 'nvidia/nemotron-3.5-bolt-e4b');
        \App\Models\WhatsappConversationMessage::create([
            'phone_wa' => '120363000000111@g.us',
            'mode' => 'default',
            'role' => 'user',
            'content' => 'Salut',
        ]);
        \App\Models\WhatsappChatMessage::create([
            'chat_jid' => '22997000012@s.whatsapp.net',
            'sender_phone' => '22997000012',
            'sender_name' => 'Afi',
            'direction' => 'in',
            'message_type' => 'text',
            'body' => 'Cc',
        ]);

        Http::fake([
            '127.0.0.1:3001/chats' => Http::response([
                'ok' => true,
                'groups' => [
                    ['jid' => '120363000000333@g.us', 'subject' => 'Dev Cotonou'],
                    ['jid' => '120363000000444@g.us'],
                    'invalid-entry',
                ],
            ], 200),
            'integrate.api.nvidia.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Tranquille et toi ?']]],
            ], 200),
        ]);

        $this->get('/work/personalities')
            ->assertOk()
            ->assertSee('Dev Cotonou')
            ->assertSee('120363000000444@g.us')
            ->assertSee('Afi');

        $ai = app(\App\Services\BotAiService::class);
        $this->assertSame('nvidia/nemotron-3.5-lightning-30b-a3b', $ai->activeModel());

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/config', [
                'ai_auto_reply' => true,
                'ai_allowed_groups' => ['120363000000333@g.us'],
            ])->assertOk();

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000012',
                'message' => '@J4y3-Bot ca dit quoi ?',
                'is_group' => true,
                'group_jid' => '120363000000333@g.us',
                'group_subject' => 'Dev Cotonou',
                'is_mentioned' => true,
            ])->assertOk()
            ->assertJsonPath('handled', true)
            ->assertJsonPath('model', 'nvidia/nemotron-3.5-lightning-30b-a3b')
            ->assertJsonPath('reply', 'Tranquille et toi ?');
    }

    public function test_business_showcase_offers_whatsapp_orders_and_revenue_dashboard(): void
    {
        // Root remains 404 inaccessible while /offres exposes skills showcase
        $this->get('/')->assertStatus(404);
        $this->get('/offres')
            ->assertOk()
            ->assertSee('Bot WhatsApp Sur Mesure')
            ->assertSee('75 000 FCFA')
            ->assertDontSee('/work');

        Http::fake([
            '127.0.0.1:3001/send' => Http::response(['ok' => true], 200),
            'integrate.api.nvidia.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Un bot WhatsApp démarre à 75 000 FCFA !']]],
            ], 200),
        ]);

        // Public web quote submission
        $offer = \App\Models\ServiceOffer::where('slug', 'bot-whatsapp')->firstOrFail();
        $this->post('/offres/commander', [
            'order_type' => 'quote',
            'service_offer_id' => $offer->id,
            'client_name' => 'Gildas K.',
            'client_phone' => '2290197000011',
            'brief' => 'Je veux un bot WhatsApp pour automatiser mes ventes.',
        ])->assertRedirect();

        $webOrder = \App\Models\ServiceOrder::where('client_name', 'Gildas K.')->first();
        $this->assertNotNull($webOrder);
        $this->assertSame('web', $webOrder->source);
        $this->assertSame(75000, $webOrder->quoted_amount_fcfa);

        // WhatsApp Bot API: list offers & create booking (!rdv)
        $this->withHeader('X-Bot-Token', 'test-secret')
            ->getJson('/api/bot/offers')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'bot-whatsapp']);

        $waRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/orders', [
                'order_type' => 'booking',
                'service_slug' => 'appel-audit',
                'client_name' => 'Koffi',
                'client_phone' => '2290196000022',
                'chat_jid' => '2290196000022@s.whatsapp.net',
                'preferred_slot' => 'Demain 15h',
                'brief' => 'Audit architecture SaaS + bot',
            ])->assertCreated()
            ->assertJsonPath('ok', true);

        $waOrderId = (int) $waRes->json('order.id');

        // Back-office /work/business: create offer & mark order paid
        $this->post('/work/login', ['password' => 'StrongTestPass!2026'])->assertRedirect('/work');
        $this->get('/work/business')
            ->assertOk()
            ->assertSee('Gildas K.')
            ->assertSee('Koffi');

        $this->post('/work/business/offers', [
            'title' => 'Pack E-commerce Complet',
            'slug' => 'pack-ecommerce',
            'category' => 'Développement Web',
            'price_fcfa' => 150000,
            'price_label' => '150 000 FCFA',
            'delivery_days' => '10 jours',
            'cta_type' => 'order',
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('service_offers', ['slug' => 'pack-ecommerce', 'price_fcfa' => 150000]);

        $this->put("/work/business/orders/{$waOrderId}", [
            'status' => 'paid',
            'quoted_amount_fcfa' => 10000,
            'paid_amount_fcfa' => 10000,
            'payment_method' => 'mtn_momo',
            'owner_notes' => 'Payé via MTN',
        ])->assertRedirect();

        $this->assertDatabaseHas('service_orders', [
            'id' => $waOrderId,
            'status' => 'paid',
            'paid_amount_fcfa' => 10000,
        ]);

        // Commercial AI personality / pitch prompt works cleanly
        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/bot/ai-ask', [
                'from' => '2290196000022',
                'question' => 'Combien coûte un bot WhatsApp ?',
                'mode' => 'commercial',
            ])->assertOk()
            ->assertJsonPath('mode', 'commercial');
    }
}
