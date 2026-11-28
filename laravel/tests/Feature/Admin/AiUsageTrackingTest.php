<?php

namespace Tests\Feature\Admin;

use App\Models\AiModel;
use App\Models\AiUsageLog;
use App\Services\Ai\AiCompletionService;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiProviderType;
use App\Support\Ai\AiUsageFeature;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class AiUsageTrackingTest extends AdminTestCase
{
    private const KEY = 'usage-track-key-abcdefghijklmnop';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        foreach ([
            '2026_11_26_140000_create_ai_model_manager_tables.php',
            '2026_11_28_120000_create_ai_usage_logs_table.php',
        ] as $path) {
            Artisan::call('migrate', ['--path' => 'database/migrations/'.$path, '--force' => true]);
        }
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('ai_usage_logs')) {
            AiUsageLog::query()->delete();
        }
        if (Schema::hasTable('ai_models')) {
            AiModel::query()->delete();
        }
        parent::tearDown();
    }

    public function test_successful_gemini_call_records_usage_metadata(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'hello']]]]],
                'usageMetadata' => [
                    'promptTokenCount' => 5,
                    'candidatesTokenCount' => 7,
                    'totalTokenCount' => 12,
                ],
            ], 200),
        ]);

        AiModel::query()->create([
            'name' => 'G',
            'provider' => AiProviderType::GEMINI,
            'model_id' => 'gemini-usage-test',
            'api_key_encrypted' => AiModel::encryptApiKey(self::KEY),
            'is_active' => true,
            'is_default' => true,
        ]);

        $result = app(AiCompletionService::class)->complete(AiFeature::CHAT, [
            ['role' => 'user', 'content' => 'Hi'],
        ]);
        $this->assertTrue($result['ok']);

        $log = AiUsageLog::query()->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(AiUsageFeature::CUSTOMER_CHAT, $log->feature);
        $this->assertSame(5, $log->input_tokens);
        $this->assertSame(7, $log->output_tokens);
        $this->assertTrue($log->success);
        $this->assertSame(1, AiUsageLog::query()->count());
    }

    public function test_failed_request_records_without_fabricated_tokens(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'bad'], 401),
        ]);

        config(['ai.gemini_api_key' => self::KEY, 'ai.gemini_model' => 'gemini-fail']);

        app(AiCompletionService::class)->complete(AiFeature::CHAT, [
            ['role' => 'user', 'content' => 'Hi'],
        ]);

        $log = AiUsageLog::query()->first();
        $this->assertNotNull($log);
        $this->assertFalse($log->success);
        $this->assertNull($log->input_tokens);
        $this->assertSame('unauthorized', $log->error_code);
    }

    public function test_product_description_feature_label_in_logs(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'desc']]]]],
            ], 200),
        ]);

        config(['ai.gemini_api_key' => self::KEY, 'ai.gemini_model' => 'gemini-desc']);

        app(AiCompletionService::class)->generateFromUserParts(
            AiFeature::PRODUCT_DESCRIPTION,
            [['text' => 'Viết mô tả']],
            'system',
            []
        );

        $this->assertSame(AiUsageFeature::PRODUCT_DESCRIPTION, AiUsageLog::query()->value('feature'));
    }

    public function test_dashboard_requires_ai_manage_permission(): void
    {
        $this->get('/admin/ai-usage')->assertRedirect();
        $this->actingAs($this->makeAdmin(), 'admin');
        $this->get('/admin/ai-usage')->assertOk();
    }

    public function test_rate_limit_records_failure_without_tokens(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'quota'], 429),
        ]);

        config(['ai.gemini_api_key' => self::KEY, 'ai.gemini_model' => 'gemini-429']);

        app(AiCompletionService::class)->complete(AiFeature::CHAT, [
            ['role' => 'user', 'content' => 'Hi'],
        ]);

        $log = AiUsageLog::query()->first();
        $this->assertNotNull($log);
        $this->assertFalse($log->success);
        $this->assertSame('rate_limited', $log->error_code);
        $this->assertSame(429, $log->http_status);
        $this->assertNull($log->input_tokens);
        $this->assertSame(1, AiUsageLog::query()->count());
    }

    public function test_response_without_candidates_records_failure(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['usageMetadata' => ['totalTokenCount' => 1]], 200),
        ]);

        config(['ai.gemini_api_key' => self::KEY, 'ai.gemini_model' => 'gemini-empty']);

        app(AiCompletionService::class)->complete(AiFeature::CHAT, [
            ['role' => 'user', 'content' => 'Hi'],
        ]);

        $log = AiUsageLog::query()->first();
        $this->assertNotNull($log);
        $this->assertFalse($log->success);
        $this->assertNull($log->input_tokens);
    }

    public function test_full_usage_metadata_maps_all_token_fields(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'ok']]]]],
                'usageMetadata' => [
                    'promptTokenCount' => 4,
                    'candidatesTokenCount' => 6,
                    'thoughtsTokenCount' => 1,
                    'cachedContentTokenCount' => 2,
                    'totalTokenCount' => 13,
                ],
            ], 200),
        ]);

        config(['ai.gemini_api_key' => self::KEY, 'ai.gemini_model' => 'gemini-meta']);

        app(AiCompletionService::class)->complete(AiFeature::CHAT, [
            ['role' => 'user', 'content' => 'Hi'],
        ]);

        $log = AiUsageLog::query()->first();
        $this->assertSame(4, $log->input_tokens);
        $this->assertSame(6, $log->output_tokens);
        $this->assertSame(1, $log->thinking_tokens);
        $this->assertSame(2, $log->cached_tokens);
        $this->assertSame(13, $log->total_tokens);
    }

    public function test_dashboard_filter_feature_values_are_whitelisted(): void
    {
        AiUsageLog::query()->create([
            'provider' => 'gemini',
            'model_id' => 'safe-model',
            'feature' => AiUsageFeature::CUSTOMER_CHAT,
            'success' => true,
            'created_at' => now(),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $injection = "x' OR '1'='1";
        $this->get('/admin/ai-usage?preset=7d&feature='.urlencode($injection))
            ->assertOk();
        $this->assertSame(0, AiUsageLog::query()->where('feature', $injection)->count());
    }

    public function test_dashboard_summary_reflects_logged_requests(): void
    {
        AiUsageLog::query()->create([
            'provider' => 'gemini',
            'model_id' => 'm1',
            'feature' => AiUsageFeature::CUSTOMER_CHAT,
            'input_tokens' => 100,
            'output_tokens' => 50,
            'total_tokens' => 150,
            'success' => true,
            'created_at' => now(),
        ]);
        AiUsageLog::query()->create([
            'provider' => 'gemini',
            'model_id' => 'm1',
            'feature' => AiUsageFeature::PRODUCT_DESCRIPTION,
            'input_tokens' => 20,
            'output_tokens' => 10,
            'total_tokens' => 30,
            'success' => false,
            'error_code' => 'empty_response',
            'created_at' => now(),
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');
        $html = (string) $this->get('/admin/ai-usage?preset=7d')->assertOk()->getContent();
        $this->assertStringContainsString('AI Usage Dashboard', $html);
        $this->assertStringContainsString('2', $html);
    }
}