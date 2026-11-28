<?php

namespace Tests\Feature\Admin;

use App\Models\AiModel;
use App\Models\AiSetting;
use App\Services\Ai\AIModelManager;
use App\Support\Ai\AiFeature;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class AiModelManagerTest extends AdminTestCase
{
    private const KEY = 'test-ai-model-key-32chars-xx';

  /**
   * @param  list<string>  $modelIds
   */
    private function discoverGeminiProof(array $modelIds): string
    {
        Http::fake(function (\Illuminate\Http\Client\Request $request) use ($modelIds) {
            if (! str_contains($request->url(), 'generativelanguage.googleapis.com')) {
                return Http::response([], 404);
            }

            return Http::response([
                'models' => array_map(fn (string $id) => [
                    'name' => 'models/'.$id,
                    'supportedGenerationMethods' => ['generateContent'],
                ], $modelIds),
            ], 200);
        });
        $json = $this->post('/admin/ai-models/discover', [
            'provider' => 'gemini',
            'api_key' => self::KEY,
        ], ['Accept' => 'application/json'])->json();
        $this->assertTrue($json['ok'], (string) json_encode($json));
        $this->assertNotEmpty($json['proof_token'] ?? '');
        foreach ($modelIds as $id) {
            $this->assertContains($id, array_column($json['models'] ?? [], 'id'));
        }

        return (string) $json['proof_token'];
    }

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

    public function test_guest_cannot_access_ai_models(): void
    {
        $this->get('/admin/ai-models')->assertRedirect();
    }

    public function test_index_shows_api_key_setup_guide_offcanvas(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');

        $html = $this->get('/admin/ai-models')->assertOk()->getContent();
        $this->assertIsString($html);
        $this->assertStringContainsString('Hướng dẫn cấu hình', $html);
        $this->assertStringContainsString('id="admAiModelSetupGuide"', $html);
        $this->assertStringContainsString('https://aistudio.google.com/apikey', $html);
        if (in_array('openai', \App\Support\Ai\AiProviderType::allowedForManager(), true)) {
            $this->assertStringContainsString('https://platform.openai.com/api-keys', $html);
        } else {
            $this->assertStringNotContainsString('https://platform.openai.com/api-keys', $html);
        }
        $this->assertStringContainsString('API Key là thông tin bí mật', $html);
        $this->assertStringContainsString('ai-model-guide.css', $html);
        $this->assertStringNotContainsString(self::KEY, $html);
    }

    public function test_admin_can_create_model_without_exposing_key_in_response(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');

        $proof = $this->discoverGeminiProof(['gemini-test-model']);

        $response = $this->post('/admin/ai-models', [
            'name' => 'Gemini test',
            'provider' => 'gemini',
            'model_id' => 'gemini-test-model',
            'api_key' => self::KEY,
            'discovery_proof' => $proof,
            'is_active' => '1',
        ]);

        $response->assertRedirect('/admin/ai-models');
        $model = AiModel::query()->where('name', 'Gemini test')->first();
        $this->assertNotNull($model);
        $this->assertSame(self::KEY, $model->decryptedApiKey());
        $this->assertStringNotContainsString(self::KEY, $model->maskedApiKey());

        $index = $this->get('/admin/ai-models')->assertOk();
        $this->assertStringNotContainsString(self::KEY, (string) $index->getContent());
    }

    public function test_create_form_has_save_control_and_model_id_not_html_required(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');

        $html = (string) $this->get('/admin/ai-models/create')->assertOk()->getContent();
        $this->assertStringContainsString('id="admAiSaveBtn"', $html);
        $this->assertStringContainsString('adm-ai-form-actions', $html);
        $this->assertStringContainsString('name="model_id"', $html);
        $this->assertStringNotContainsString('name="model_id" id="model_id" value="" required', $html);
        $this->assertStringContainsString('ai-models-form.js?v=3', $html);
    }

    public function test_discover_accepts_stored_key_via_ai_model_id(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'models' => [
                    ['name' => 'models/gemini-stored-discover', 'supportedGenerationMethods' => ['generateContent']],
                ],
            ], 200),
        ]);

        $model = AiModel::query()->create([
            'name' => 'Stored',
            'provider' => 'gemini',
            'model_id' => 'gemini-stored-discover',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
        ]);

        $json = $this->postJson('/admin/ai-models/discover', [
            'provider' => 'gemini',
            'api_key' => '',
            'ai_model_id' => $model->id,
        ])->assertOk()->json();

        $this->assertTrue($json['ok']);
        $this->assertSame('gemini-stored-discover', $json['models'][0]['id']);
    }

    public function test_edit_form_shows_saved_key_without_plaintext_input(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $model = AiModel::query()->create([
            'name' => 'Mask',
            'provider' => 'gemini',
            'model_id' => 'gemini-mask',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
        ]);

        $html = $this->get('/admin/ai-models/'.$model->id.'/edit')->assertOk()->getContent();
        $this->assertStringContainsString('Đã lưu trên server', $html);
        $this->assertStringContainsString('admAiChangeKey', $html);
        $this->assertStringNotContainsString(self::KEY, $html);
    }

    public function test_edit_can_rename_without_rediscover_when_config_unchanged(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $proof = $this->discoverGeminiProof(['gemini-save-edit']);
        $this->post('/admin/ai-models', [
            'name' => 'Before rename',
            'provider' => 'gemini',
            'model_id' => 'gemini-save-edit',
            'api_key' => self::KEY,
            'discovery_proof' => $proof,
            'is_active' => '1',
        ])->assertRedirect('/admin/ai-models');

        $model = AiModel::query()->where('name', 'Before rename')->firstOrFail();

        $this->post('/admin/ai-models/'.$model->id, [
            'name' => 'After rename',
            'provider' => 'gemini',
            'model_id' => 'gemini-save-edit',
            'is_active' => '1',
            'notes' => 'chỉ đổi tên',
        ])
            ->assertRedirect('/admin/ai-models')
            ->assertSessionHas('message_success');

        $model->refresh();
        $this->assertSame('After rename', $model->name);
        $this->assertSame('gemini-save-edit', $model->model_id);
        $this->assertSame(self::KEY, $model->decryptedApiKey());
    }

    public function test_update_without_new_key_keeps_existing_key(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $proof = $this->discoverGeminiProof(['gemini-a', 'gemini-b']);
        $this->post('/admin/ai-models', [
            'name' => 'Keep key',
            'provider' => 'gemini',
            'model_id' => 'gemini-a',
            'api_key' => self::KEY,
            'discovery_proof' => $proof,
            'is_active' => '1',
        ]);
        $model = AiModel::query()->where('name', 'Keep key')->firstOrFail();

        $response = $this->post('/admin/ai-models/'.$model->id, [
            'name' => 'Keep key renamed',
            'provider' => 'gemini',
            'model_id' => 'gemini-b',
            'discovery_proof' => $proof,
            'is_active' => '1',
        ]);
        $response->assertRedirect('/admin/ai-models');

        $model->refresh();
        $this->assertSame('gemini-b', $model->model_id);
        $this->assertSame(self::KEY, $model->decryptedApiKey());
    }

    public function test_test_connection_returns_json_without_key(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'pong']]]]],
            ], 200),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $model = AiModel::query()->create([
            'name' => 'Conn',
            'provider' => 'gemini',
            'model_id' => 'gemini-conn',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
        ]);

        config(['ai.gemini_endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models']);

        $json = $this->postJson('/admin/ai-models/'.$model->id.'/test')->assertOk()->json();
        $this->assertTrue($json['ok']);
        $this->assertStringNotContainsString(self::KEY, json_encode($json));
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', self::KEY));
    }

    public function test_feature_binding_uses_dedicated_model(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $default = AiModel::query()->create([
            'name' => 'Default',
            'provider' => 'gemini',
            'model_id' => 'default-model',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
            'is_default' => true,
        ]);
        $dedicated = AiModel::query()->create([
            'name' => 'Desc',
            'provider' => 'gemini',
            'model_id' => 'desc-model',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
        ]);

        $this->post('/admin/ai-models/bindings', [
            'feature_product_description' => $dedicated->id,
            'feature_chat' => 0,
            'feature_content_writer' => 0,
        ]);

        $manager = app(\App\Services\Ai\AIModelManager::class);
        $creds = $manager->resolveForFeature(AiFeature::PRODUCT_DESCRIPTION);
        $this->assertNotNull($creds);
        $this->assertSame('desc-model', $creds->modelId);

        $chatCreds = $manager->resolveForFeature(AiFeature::CHAT);
        $this->assertSame('default-model', $chatCreds?->modelId);
    }

    public function test_inactive_model_not_used_for_feature(): void
    {
        $model = AiModel::query()->create([
            'name' => 'Off',
            'provider' => 'gemini',
            'model_id' => 'off-model',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => false,
            'is_default' => true,
        ]);

        config(['ai.gemini_api_key' => 'fallback-env-key', 'ai.gemini_model' => 'env-model']);
        $manager = app(AIModelManager::class);
        $creds = $manager->resolveForFeature(AiFeature::CHAT);
        $this->assertSame('env-model', $creds?->modelId);
    }

    public function test_no_active_models_falls_back_to_env_gemini(): void
    {
        AiModel::query()->delete();
        AiSetting::setValue('ai_models_legacy_imported', '1');
        config(['ai.gemini_api_key' => 'fallback-env-key', 'ai.gemini_model' => 'env-only-model']);

        $creds = app(AIModelManager::class)->resolveForFeature(AiFeature::PRODUCT_DESCRIPTION);
        $this->assertNotNull($creds);
        $this->assertSame('env-only-model', $creds->modelId);
        $this->assertSame('fallback-env-key', $creds->apiKey);
    }

    public function test_mutating_routes_redirect_when_tables_not_ready(): void
    {
        $message = 'Chưa cài bảng AI Model Manager. Chạy migration theo tài liệu triển khai (chưa áp dụng trên live).';
        $this->mock(AIModelManager::class, function ($mock) {
            $mock->shouldReceive('tablesReady')->andReturn(false);
        });

        $this->actingAs($this->makeAdmin(), 'admin');

        $this->get('/admin/ai-models/create')
            ->assertRedirect('/admin/ai-assistant/settings')
            ->assertSessionHas('message_fail', $message);
        $this->post('/admin/ai-models', [
            'name' => 'No table',
            'provider' => 'gemini',
            'model_id' => 'x',
            'api_key' => self::KEY,
        ])
            ->assertRedirect('/admin/ai-assistant/settings')
            ->assertSessionHas('message_fail', $message);

        $json = $this->postJson('/admin/ai-models/1/test')->assertStatus(503)->json();
        $this->assertFalse($json['ok']);
        $this->assertSame($message, $json['message']);
        $this->assertStringNotContainsString(self::KEY, json_encode($json));
    }
}