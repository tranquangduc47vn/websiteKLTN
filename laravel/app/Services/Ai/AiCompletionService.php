<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use App\Support\Ai\AiModelCredentials;

/**
 * Điểm gọi AI thống nhất — chọn model theo feature, không tự fallback sang model khác.
 */
class AiCompletionService
{
    public function __construct(
        private readonly AIModelManager $models,
        private readonly AIProviderManager $providers,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $userParts
     * @param  array<string, mixed>  $generationConfig
     * @return array{ok: bool, content: string, error: string}
     */
    public function generateFromUserParts(
        string $feature,
        array $userParts,
        string $system,
        array $generationConfig
    ): array {
        $credentials = $this->models->resolveForFeature($feature);
        if ($credentials === null) {
            return ['ok' => false, 'content' => '', 'error' => 'missing_api_key'];
        }

        return $this->providers->driver($credentials->provider)
            ->generateFromUserParts($userParts, $system, $generationConfig, $credentials);
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @return array{ok: bool, content: string, error: string}
     */
    public function complete(string $feature, array $messages): array
    {
        $credentials = $this->models->resolveForFeature($feature);
        if ($credentials === null) {
            return ['ok' => false, 'content' => '', 'error' => 'missing_api_key'];
        }

        return $this->providers->driver($credentials->provider)
            ->complete($messages, $credentials);
    }

    public function testModel(AiModel $model): array
    {
        $credentials = $this->models->credentialsFromModel($model);
        $result = $this->providers->driver($credentials->provider)->testConnection($credentials);
        $model->last_test_status = $result['ok'] ? 'ok' : ($result['error'] ?: 'failed');
        $model->last_tested_at = now();
        $model->save();

        return $result;
    }
}