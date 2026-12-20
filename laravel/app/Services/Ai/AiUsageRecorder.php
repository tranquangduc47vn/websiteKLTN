<?php

namespace App\Services\Ai;

use App\Models\AiUsageLog;
use App\Support\Ai\AiModelCredentials;
use App\Support\Ai\AiUsageFeature;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AiUsageRecorder
{
    public function tableReady(): bool
    {
        return Schema::hasTable('ai_usage_logs');
    }

    /**
     * @param  array<string, mixed>  $providerResult
     */
    public function record(
        string $aiFeature,
        ?int $configurationId,
        AiModelCredentials $credentials,
        array $providerResult,
        int $durationMs
    ): void {
        if (! $this->tableReady()) {
            return;
        }

        try {
            $usage = is_array($providerResult['usage'] ?? null) ? $providerResult['usage'] : [];
            $ok = (bool) ($providerResult['ok'] ?? false);
            AiUsageLog::query()->create([
                'provider' => $credentials->provider,
                'ai_model_id' => $configurationId > 0 ? $configurationId : null,
                'model_id' => mb_substr((string) ($providerResult['effective_model_id'] ?? $credentials->modelId), 0, 128),
                'feature' => AiUsageFeature::fromAiFeature($aiFeature),
                'input_tokens' => $usage['input_tokens'] ?? null,
                'output_tokens' => $usage['output_tokens'] ?? null,
                'thinking_tokens' => $usage['thinking_tokens'] ?? null,
                'cached_tokens' => $usage['cached_tokens'] ?? null,
                'total_tokens' => $usage['total_tokens'] ?? null,
                'http_status' => isset($providerResult['http_status']) ? (int) $providerResult['http_status'] : null,
                'success' => $ok,
                'error_code' => $ok ? null : mb_substr((string) ($providerResult['error'] ?? 'unknown'), 0, 64),
                'duration_ms' => max(0, $durationMs),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            Log::warning('ai.usage.record_failed', [
                'provider' => $credentials->provider,
                'feature' => AiUsageFeature::fromAiFeature($aiFeature),
            ]);
        }
    }
}