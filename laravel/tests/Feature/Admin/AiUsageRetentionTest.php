<?php

namespace Tests\Feature\Admin;

use App\Models\AiUsageLog;
use App\Support\Ai\AiUsageFeature;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

class AiUsageRetentionTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', [
            '--path' => 'database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php',
            '--force' => true,
        ]);
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('ai_usage_logs')) {
            AiUsageLog::query()->delete();
        }
        parent::tearDown();
    }

    public function test_prune_command_skips_when_retention_zero(): void
    {
        config(['ai.usage_log_retention_days' => 0]);
        AiUsageLog::query()->create([
            'provider' => 'gemini',
            'model_id' => 'old',
            'feature' => AiUsageFeature::OTHER,
            'success' => true,
            'created_at' => now()->subYears(2),
        ]);

        $this->artisan('ai:usage-prune')->assertSuccessful();
        $this->assertSame(1, AiUsageLog::query()->count());
    }

    public function test_prune_deletes_only_rows_older_than_retention(): void
    {
        config(['ai.usage_log_retention_days' => 30, 'ai.usage_prune_batch_size' => 100]);
        putenv('AI_USAGE_LIVE_DATABASES=');
        $_ENV['AI_USAGE_LIVE_DATABASES'] = '';
        $_SERVER['AI_USAGE_LIVE_DATABASES'] = '';

        AiUsageLog::query()->create([
            'provider' => 'gemini',
            'model_id' => 'm',
            'feature' => AiUsageFeature::CUSTOMER_CHAT,
            'success' => true,
            'created_at' => now()->subDays(60),
        ]);
        AiUsageLog::query()->create([
            'provider' => 'gemini',
            'model_id' => 'm',
            'feature' => AiUsageFeature::CUSTOMER_CHAT,
            'success' => true,
            'created_at' => now()->subDays(5),
        ]);

        $this->artisan('ai:usage-prune')->assertSuccessful();
        $this->assertSame(1, AiUsageLog::query()->count());
        $remaining = AiUsageLog::query()->first();
        $this->assertNotNull($remaining);
        $this->assertTrue($remaining->created_at->greaterThan(now()->subDays(10)));
    }
}