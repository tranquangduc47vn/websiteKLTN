<?php

namespace Tests\Feature\Admin;

use App\Models\AiModel;
use App\Services\Ai\AiModelDiscoveryGate;
use App\Services\Ai\AiProviderDiscoveryService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AiProviderDiscoveryTest extends AdminTestCase
{
    private const KEY = 'test-discovery-key-abcdefghijklmnopqrst';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.manager_providers' => ['gemini', 'openai']]);
        $this->withoutMiddleware(ValidateCsrfToken::class);
        if (! Schema::hasTable('ai_models')) {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php',
                '--force' => true,
            ]);
        }
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('ai_models')) {
            AiModel::query()->delete();
        }
        parent::tearDown();
    }

    public function test_discover_openai_returns_models_without_leaking_key(): void
    {
        Http::fake([
            'api.openai.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'gpt-z1', 'object' => 'model'],
                    ['id' => 'text-embedding-ada-002', 'object' => 'model'],
                ],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $json = $this->postJson('/admin/ai-models/discover', [
            'provider' => 'openai',
            'api_key' => self::KEY,
        ])->assertOk()->json();

        $this->assertTrue($json['ok']);
        $this->assertSame(2, $json['model_count']);
        $this->assertStringNotContainsString(self::KEY, json_encode($json));
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer '.self::KEY));
    }

    public function test_discover_invalid_key_openai(): void
    {
        Http::fake([
            'api.openai.com/v1/models' => Http::response(['error' => 'bad'], 401),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $json = $this->postJson('/admin/ai-models/discover', [
            'provider' => 'openai',
            'api_key' => self::KEY,
        ])->assertStatus(422)->json();

        $this->assertFalse($json['ok']);
        $this->assertSame('INVALID_API_KEY', $json['error_code']);
    }

    public function test_discover_gemini_maps_supported_methods(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'models' => [
                    [
                        'name' => 'models/gemini-test-2',
                        'displayName' => 'Gemini Test',
                        'supportedGenerationMethods' => ['generateContent', 'countToken'],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $json = $this->postJson('/admin/ai-models/discover', [
            'provider' => 'gemini',
            'api_key' => self::KEY,
        ])->assertOk()->json();

        $this->assertTrue($json['ok']);
        $this->assertSame('gemini-test-2', $json['models'][0]['id']);
        $this->assertSame('supported', $json['models'][0]['capabilities']['chat']);
    }

    public function test_store_rejects_model_not_in_discovery_session(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $this->post('/admin/ai-models', [
            'name' => 'Blocked',
            'provider' => 'gemini',
            'model_id' => 'fake-model',
            'api_key' => self::KEY,
            'is_active' => '1',
        ])->assertSessionHas('message_fail');
        $this->assertNull(AiModel::query()->where('name', 'Blocked')->first());
    }

    public function test_store_succeeds_after_discover_session(): void
    {
        Http::fake([
            'api.openai.com/v1/models' => Http::response([
                'data' => [['id' => 'gpt-save-ok', 'object' => 'model']],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $discover = $this->postJson('/admin/ai-models/discover', [
            'provider' => 'openai',
            'api_key' => self::KEY,
        ])->assertOk()->json();

        $this->post('/admin/ai-models', [
            'name' => 'Saved discovery',
            'provider' => 'openai',
            'model_id' => 'gpt-save-ok',
            'api_key' => self::KEY,
            'discovery_proof' => (string) ($discover['proof_token'] ?? ''),
            'is_active' => '1',
        ])->assertRedirect('/admin/ai-models');

        $model = AiModel::query()->where('name', 'Saved discovery')->first();
        $this->assertNotNull($model);
        $this->assertSame('gpt-save-ok', $model->model_id);
    }

    public function test_guest_cannot_discover(): void
    {
        $this->postJson('/admin/ai-models/discover', [
            'provider' => 'openai',
            'api_key' => self::KEY,
        ])->assertUnauthorized();
    }

    public function test_discovery_service_does_not_log_api_key_on_timeout(): void
    {
        Log::spy();
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('timeout');
        });

        $result = app(AiProviderDiscoveryService::class)->discover('openai', self::KEY, 5);
        $this->assertFalse($result['ok']);
        $this->assertSame('CONNECTION_TIMEOUT', $result['error_code']);
        Log::shouldHaveReceived('warning')->with('ai.openai.discovery.transport');
    }

    public function test_gate_rejects_wrong_provider_fingerprint(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $gate = app(AiModelDiscoveryGate::class);
        $gate->remember('openai', AiProviderDiscoveryService::keyFingerprint('openai', self::KEY), ['gpt-a']);
        $this->assertTrue($gate->allows('openai', AiProviderDiscoveryService::keyFingerprint('openai', self::KEY), 'gpt-a'));
        $this->assertFalse($gate->allows('gemini', AiProviderDiscoveryService::keyFingerprint('openai', self::KEY), 'gpt-a'));
        $this->assertFalse($gate->allows('openai', AiProviderDiscoveryService::keyFingerprint('openai', 'other-key'), 'gpt-a'));
    }
}