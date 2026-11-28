<?php

namespace Tests\Unit\Ai;

use App\Models\AiUsageLog;
use App\Services\Ai\AiUsageDashboardService;
use App\Support\Ai\AiUsageDashboardCache;
use App\Support\Ai\AiUsageFeature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiUsageDashboardCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', [
            '--path' => 'database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php',
            '--force' => true,
        ]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('ai_usage_logs')) {
            AiUsageLog::query()->delete();
        }
        Cache::flush();
        parent::tearDown();
    }

    public function test_distinct_model_ids_uses_cache_until_forget(): void
    {
        AiUsageLog::query()->create([
            'provider' => 'gemini',
            'model_id' => 'from-logs',
            'feature' => AiUsageFeature::CUSTOMER_CHAT,
            'success' => true,
            'created_at' => now(),
        ]);

        $svc = app(AiUsageDashboardService::class);
        $first = $svc->distinctModelIds();
        $this->assertContains('from-logs', $first);

        AiUsageLog::query()->create([
            'provider' => 'gemini',
            'model_id' => 'new-after-cache',
            'feature' => AiUsageFeature::CUSTOMER_CHAT,
            'success' => true,
            'created_at' => now(),
        ]);

        $cached = $svc->distinctModelIds();
        $this->assertNotContains('new-after-cache', $cached);

        AiUsageDashboardCache::forgetDistinctModelIds();
        $refreshed = $svc->distinctModelIds();
        $this->assertContains('new-after-cache', $refreshed);
    }
}