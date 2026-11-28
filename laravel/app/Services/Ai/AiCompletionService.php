<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiModelCredentials;

/**
 * Điểm gọi AI thống nhất — chọn model theo feature, không tự fallback sang model khác.
 */
class AiCompletionService
{
    public function __construct(
        private readonly AIModelManager $models,
        private readonly AIProviderManager $providers,
        private readonly AiUsageRecorder $usageRecorder,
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

        return $this->publicResult($this->invokeRaw($feature, $credentials, fn () => $this->providers->driver($credentials->provider)
            ->generateFromUserParts($userParts, $system, $generationConfig, $credentials)));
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

        return $this->publicResult($this->invokeRaw($feature, $credentials, fn () => $this->providers->driver($credentials->provider)
            ->complete($messages, $credentials)));
    }

    public function testModel(AiModel $model): array
    {
        $credentials = $this->models->credentialsFromModel($model);
        $raw = $this->invokeRaw(AiFeature::CONTENT_WRITER, $credentials, fn () => $this->providers->driver($credentials->provider)
            ->testConnection($credentials));
        $model->last_test_status = ($raw['ok'] ?? false)
            ? 'ok'
            : \Illuminate\Support\Str::limit((string) ($raw['message'] ?? ($raw['error'] ?? 'failed')), 200);
        $model->last_tested_at = now();
        $model->save();

        return array_merge($this->publicResult($raw), [
            'message' => (string) ($raw['message'] ?? ($raw['ok'] ?? false ? 'OK' : '')),
        ]);
    }

    /**
     * @param  callable(): array<string, mixed>  $call
     * @return array<string, mixed>
     */
    private function invokeRaw(string $feature, AiModelCredentials $credentials, callable $call): array
    {
        $start = microtime(true);
        $raw = $call();
        $durationMs = (int) round((microtime(true) - $start) * 1000);
        $configId = $this->models->resolveConfigurationId($feature, $credentials);
        $this->usageRecorder->record($feature, $configId, $credentials, $raw, $durationMs);

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{ok: bool, content: string, error: string}
     */
    private function publicResult(array $raw): array
    {
        return [
            'ok' => (bool) ($raw['ok'] ?? false),
            'content' => (string) ($raw['content'] ?? ''),
            'error' => (string) ($raw['error'] ?? ''),
        ];
    }
}