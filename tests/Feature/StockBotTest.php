<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\AutoPingService;
use Database\Seeders\GoReparrStockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StockBotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GoReparrStockSeeder::class);
        config(['goreparr.bot_api_token' => 'test-secret']);
        config(['goreparr.admin_phones' => ['22996975393']]);
        config(['goreparr.admin_access_password' => 'StrongTestPass!2026']);
        config(['goreparr.nvidia.enabled' => false]);
    }

    public function test_whatsapp_incoming_requires_valid_bot_token(): void
    {
        $this->postJson('/api/whatsapp/incoming', [
            'from' => '22997000099',
            'message' => 'gaz r410',
        ])->assertStatus(401);
    }

    public function test_client_receives_available_product_reply_via_whatsapp_api(): void
    {
        $response = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000099',
                'message' => 'Bonjour, vous avez du gaz R410 disponible ?',
                'sender_name' => 'Jean Client',
            ]);

        $response->assertOk()
            ->assertJsonPath('matched_count', 1);

        $reply = $response->json('reply');
        $this->assertStringContainsString('Jean Client, le produit que vous demandez', $reply);
        $this->assertStringContainsString('est disponible en stock', $reply);
        $this->assertStringContainsString('CLIM-R410-11KG', $reply);
        $this->assertStringContainsString('65 000 FCFA', $reply);
        $this->assertStringContainsString('Cotonou Centre', $reply);

        $this->assertDatabaseHas('stock_inquiries', [
            'phone_wa' => '22997000099',
            'matched_count' => 1,
        ]);
    }

    public function test_out_of_stock_product_suggests_alternatives(): void
    {
        $response = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000088',
                'message' => 'tube multicouche 20',
            ]);

        $response->assertOk();
        $reply = $response->json('reply');
        $this->assertStringContainsString('le produit que vous demandez', $reply);
        $this->assertStringContainsString('actuellement indisponible', $reply);
        $this->assertStringContainsString('À la place, nous avons en stock', $reply);
    }

    public function test_stock_command_lists_catalog_and_greetings_personalize_username(): void
    {
        $stockRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000099',
                'message' => '!stock',
                'sender_name' => 'J4Y3:-:',
            ]);

        $stockRes->assertOk();
        $this->assertStringContainsString('Voici l\'état actuel du stock', $stockRes->json('reply'));
        $this->assertStringContainsString('CLIM-R410-11KG', $stockRes->json('reply'));

        $yoRes = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000099',
                'message' => 'Yo',
                'sender_name' => 'J4Y3:-:',
            ]);

        $yoRes->assertOk();
        $this->assertStringContainsString('J4Y3, veuillez préciser', $yoRes->json('reply'));
    }

    public function test_admin_can_update_stock_via_whatsapp_and_non_admin_is_rejected(): void
    {
        $denied = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997111111',
                'message' => '!stock CLIM-R410-11KG +5',
            ]);

        $denied->assertOk();
        $this->assertStringContainsString('réservée aux administrateurs', $denied->json('reply'));

        $allowed = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22996975393',
                'message' => '!stock CLIM-R410-11KG +5',
            ]);

        $allowed->assertOk();
        $this->assertStringContainsString('Nouveau stock : *19 bouteille(s)*', $allowed->json('reply'));

        $this->assertSame(19, Product::where('sku', 'CLIM-R410-11KG')->value('stock_qty'));
    }

    public function test_baileys_auth_state_roundtrip_via_api(): void
    {
        $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/auth/creds', ['value' => '{"me":"test"}'])
            ->assertOk();

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->getJson('/api/whatsapp/auth/creds')
            ->assertOk()
            ->assertJson([
                'found' => true,
                'value' => '{"me":"test"}',
            ]);

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->deleteJson('/api/whatsapp/auth/creds')
            ->assertOk();

        $this->withHeader('X-Bot-Token', 'test-secret')
            ->getJson('/api/whatsapp/auth/creds')
            ->assertOk()
            ->assertJson(['found' => false]);
    }

    public function test_ping_health_and_auto_ping_service(): void
    {
        $this->getJson('/ping')
            ->assertOk()
            ->assertJsonPath('status', 'alive');

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('database', 'connected');

        Http::fake([
            'https://goreparr.onrender.com/ping' => Http::response(['status' => 'alive'], 200),
        ]);

        config([
            'goreparr.auto_ping.url' => 'https://goreparr.onrender.com',
            'goreparr.auto_ping.baileys_public_url' => null,
        ]);

        $result = app(AutoPingService::class)->pingAll();
        $this->assertTrue($result['ok']);
        $this->assertSame(200, $result['targets'][0]['status']);
    }

    public function test_web_pages_require_password_and_render_when_authenticated(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/products')->assertRedirect('/login');
        $this->get('/whatsapp/status')->assertRedirect('/login');
        $this->getJson('/api/whatsapp/status')->assertStatus(401);

        $this->post('/login', ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');

        $this->post('/login', ['password' => 'StrongTestPass!2026'])
            ->assertRedirect('/');

        $dashboard = $this->get('/')->assertOk()->assertSee('Tour de Contrôle');
        foreach (['NVIDIA', 'Nemotron', 'Baileys', 'Laravel', 'Render'] as $hiddenWord) {
            $dashboard->assertDontSee($hiddenWord, false);
        }
        $this->get('/products')->assertOk()->assertSee('CLIM-R410-11KG')->assertDontSee('Baileys', false);
        $this->get('/wholesalers')->assertOk()->assertSee('Cotonou Centre');
        $this->get('/inquiries')->assertOk()->assertSee('Journal des Demandes');
        $this->get('/whatsapp/status')->assertOk();
        $this->get('/guide-pdf')->assertOk();

        $this->post('/logout')->assertRedirect('/login');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_disconnect_whatsapp_purges_saved_session_keys(): void
    {
        \App\Models\WhatsappAuthState::create(['auth_key' => 'creds', 'auth_value' => '{"me":"123"}']);
        \App\Models\WhatsappBotStatus::current()->update([
            'status' => 'connected',
            'connected_phone' => '22996975393',
        ]);

        Http::fake([
            '*' => Http::response(['ok' => true], 200),
        ]);

        $this->post('/login', ['password' => 'StrongTestPass!2026'])->assertRedirect('/');

        $this->post('/whatsapp/disconnect')
            ->assertRedirect();

        $this->assertSame(0, \App\Models\WhatsappAuthState::count());
        $status = \App\Models\WhatsappBotStatus::current();
        $this->assertSame('disconnected', $status->status);
        $this->assertNull($status->connected_phone);
        $this->assertNull($status->qr_code);
    }

    public function test_nvidia_ai_autonomous_flow_grounds_on_real_stock_and_remembers_history(): void
    {
        config([
            'goreparr.nvidia.enabled' => true,
            'goreparr.nvidia.api_key' => 'nvapi-fake-test-key',
            'goreparr.nvidia.base_url' => 'https://integrate.api.nvidia.com/v1',
            'goreparr.nvidia.model' => 'nvidia/nemotron-3.5-lightning-30b-a3b',
        ]);

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => '<think>analyse demande froid cotonou</think>' . json_encode([
                            'intent' => 'check_stock',
                            'search_terms' => ['gaz', 'r410'],
                            'category' => 'froid',
                            'zone' => 'Cotonou Centre',
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $response = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000123',
                'message' => 'Mon appareil ne refroidit plus à Cotonou, que me conseillez-vous ?',
            ]);

        $response->assertOk()
            ->assertJsonPath('ai_used', true)
            ->assertJsonPath('matched_count', 1)
            ->assertJsonPath('detected_zone', 'Cotonou Centre');

        $this->assertStringContainsString('le produit que vous demandez', $response->json('reply'));
        $this->assertStringContainsString('Cotonou Centre', $response->json('reply'));
        $this->assertStringContainsString('CLIM-R410-11KG', $response->json('reply'));
        $this->assertStringNotContainsString('intervention', $response->json('reply'));
        $this->assertDatabaseHas('whatsapp_conversation_messages', [
            'phone_wa' => '22997000123',
            'role' => 'assistant',
        ]);
        $this->assertDatabaseHas('stock_inquiries', [
            'phone_wa' => '22997000123',
            'ai_used' => 1,
        ]);
    }

    public function test_nvidia_ai_falls_back_gracefully_on_api_error(): void
    {
        config([
            'goreparr.nvidia.enabled' => true,
            'goreparr.nvidia.api_key' => 'nvapi-fake-test-key',
        ]);

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => Http::response(['detail' => 'Service unavailable'], 503),
        ]);

        $response = $this->withHeader('X-Bot-Token', 'test-secret')
            ->postJson('/api/whatsapp/incoming', [
                'from' => '22997000124',
                'message' => 'gaz r410',
            ]);

        $response->assertOk()
            ->assertJsonPath('ai_used', false)
            ->assertJsonPath('matched_count', 1);

        $this->assertStringContainsString('CLIM-R410-11KG', $response->json('reply'));
    }
}
