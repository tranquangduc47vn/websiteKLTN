<?php

namespace App\Support\Ai;

use Illuminate\Support\Facades\Cache;

/**
 * Cache danh sách model filter dashboard — không ảnh hưởng aggregate usage.
 */
final class AiUsageDashboardCache
{
    public const DISTINCT_MODELS_KEY = 'ai.usage.distinct_model_ids.v1';

    public static function forgetDistinctModelIds(): void
    {
        Cache::forget(self::DISTINCT_MODELS_KEY);
    }

    public static function distinctModelIdsTtlSeconds(): int
    {
        return max(60, (int) config('ai.usage_distinct_models_cache_seconds', 600));
    }
}