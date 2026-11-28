<?php

namespace Tests\Feature\Admin;

use App\Models\AiModel;
use App\Services\Ai\AIModelManager;
use App\Services\Ai\GeminiOnlyConfigurator;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiProviderType;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class GeminiOnlyConfigurationTest extends AdminTestCase
{
    private const KEY = 'gemini-only-test-key-abcdefghijkl';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        if (! Schema::hasTable('ai_models')) {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php',
                '--force' => true,
            ]);
        }
        config(['ai.manager_providers' => ['gemini']]);
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('ai_models')) {
            AiModel::query()->delete();
        }
        parent::tearDown();
    }

    public function test_reconcile_deactivates_openai_and_sets_gemini_default(): void
    {
        $gemini = AiModel::query()->create([
            'name' => 'Gemini main',
            'provider' => AiProviderType::GEMINI,
            'model_id' => 'gemini-test',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
            'is_default' => false,
        ]);
        $openai = AiModel::query()->create([
            'name' => 'OpenAI legacy',
            'provider' => AiProviderType::OPENAI,
            'model_id' => 'gpt-legacy',
            'api_key_encrypted' => AiModel::encryptApiKey('sk-openai-legacy-key-1234567890'),
            'is_active' => true,
            'is_default' => true,
        ]);

        $report = app(GeminiOnlyConfigurator::class)->reconcile(force: true);
        $this->assertTrue($report['ok']);
        $this->assertContains($openai->id, $report['openai_rows_touched']);

        $openai->refresh();
        $gemini->refresh();
        $this->assertFalse($openai->is_active);
        $this->assertFalse($openai->is_default);
        $this->assertSame(self::KEY, $gemini->decryptedApiKey());
        $this->assertTrue($gemini->is_default);
    }

    public function test_admin_index_lists_gemini_only(): void
    {
        AiModel::query()->create([
            'name' => 'Gemini visible',
            'provider' => AiProviderType::GEMINI,
            'model_id' => 'gemini-visible',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
            'is_default' => true,
        ]);
        AiModel::query()->create([
            'name' => 'OpenAI hidden',
            'provider' => AiProviderType::OPENAI,
            'model_id' => 'gpt-hidden',
            'api_key_encrypted' => AiModel::encryptApiKey('sk-hidden-key-1234567890123456'),
            'is_active' => true,
            'is_default' => false,
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $html = (string) $this->get('/admin/ai-models')->assertOk()->getContent();
        $this->assertStringContainsString('Gemini visible', $html);
        $this->assertStringNotContainsString('OpenAI hidden', $html);
        $this->assertStringContainsString('Chỉ Google Gemini', $html);
    }

    public function test_create_form_only_offers_gemini_provider(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');
        $html = (string) $this->get('/admin/ai-models/create')->assertOk()->getContent();
        $this->assertStringContainsString('Google Gemini', $html);
        $this->assertStringNotContainsString('value="openai"', $html);
    }

    public function test_chat_and_product_description_resolve_gemini(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'ok']]]]],
            ], 200),
        ]);

        AiModel::query()->create([
            'name' => 'Gemini resolve',
            'provider' => AiProviderType::GEMINI,
            'model_id' => 'gemini-resolve',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
            'is_default' => true,
        ]);

        $manager = app(AIModelManager::class);
        foreach ([AiFeature::CHAT, AiFeature::PRODUCT_DESCRIPTION] as $feature) {
            $creds = $manager->resolveForFeature($feature);
            $this->assertNotNull($creds);
            $this->assertSame(AiProviderType::GEMINI, $creds->provider);
        }
    }
}