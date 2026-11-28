<?php

namespace App\Services\Ai\Discovery;

use App\Contracts\Ai\AiProviderDiscoveryInterface;
use App\Support\Ai\AiDiscoveryError;
use App\Support\Ai\AiModelCapabilityMapper;
use App\Support\Ai\AiProviderType;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAiModelDiscovery implements AiProviderDiscoveryInterface
{
    private const MODELS_URL = 'https://api.openai.com/v1/models';

    public function providerKey(): string
    {
        return AiProviderType::OPENAI;
    }

    public function discoverModels(string $apiKey, int $timeoutSeconds = 25): array
    {
        $checkedAt = now()->toIso8601String();
        if (trim($apiKey) === '') {
            return $this->fail(AiDiscoveryError::INVALID_API_KEY, $checkedAt);
        }

        try {
            $response = Http::timeout(max(5, $timeoutSeconds))
                ->connectTimeout(min(15, $timeoutSeconds))
                ->withToken(trim($apiKey))
                ->acceptJson()
                ->get(self::MODELS_URL);
        } catch (\Throwable) {
            Log::warning('ai.openai.discovery.transport');

            return $this->fail(AiDiscoveryError::CONNECTION_TIMEOUT, $checkedAt);
        }

        $status = $response->status();
        if ($status === 401) {
            return $this->fail(AiDiscoveryError::INVALID_API_KEY, $checkedAt);
        }
        if ($status === 403) {
            return $this->fail(AiDiscoveryError::PERMISSION_DENIED, $checkedAt);
        }
        if ($status === 429) {
            return $this->fail(AiDiscoveryError::RATE_LIMITED, $checkedAt);
        }
        if ($status === 402 || $status === 422) {
            return $this->fail(AiDiscoveryError::QUOTA_EXCEEDED, $checkedAt);
        }
        if ($status >= 500) {
            return $this->fail(AiDiscoveryError::PROVIDER_UNAVAILABLE, $checkedAt);
        }
        if (! $response->successful()) {
            return $this->fail(AiDiscoveryError::MODEL_DISCOVERY_FAILED, $checkedAt);
        }

        $rows = $response->json('data');
        if (! is_array($rows)) {
            return $this->fail(AiDiscoveryError::MODEL_DISCOVERY_FAILED, $checkedAt);
        }

        $models = [];
        $seen = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $capabilities = AiModelCapabilityMapper::emptyCapabilities();
            $lower = strtolower($id);
            if (str_contains($lower, 'embedding') || str_starts_with($lower, 'text-embedding')) {
                $capabilities['embeddings'] = AiModelCapabilityMapper::SUPPORTED;
                $capabilities['chat'] = AiModelCapabilityMapper::UNSUPPORTED;
            } else {
                $capabilities['chat'] = AiModelCapabilityMapper::SUPPORTED;
                $capabilities['embeddings'] = AiModelCapabilityMapper::UNSUPPORTED;
            }
            $capabilities['vision'] = AiModelCapabilityMapper::UNKNOWN;
            $capabilities['audio'] = AiModelCapabilityMapper::UNKNOWN;
            $capabilities['tools'] = AiModelCapabilityMapper::UNKNOWN;
            $capabilities['structured_output'] = AiModelCapabilityMapper::UNKNOWN;

            $models[] = [
                'id' => $id,
                'display_name' => null,
                'capabilities' => $capabilities,
                'compatible_features' => AiModelCapabilityMapper::compatibleFeatures($capabilities),
            ];
        }

        if ($models === []) {
            return $this->fail(AiDiscoveryError::MODEL_DISCOVERY_FAILED, $checkedAt, 'Không có model nào trong tài khoản.');
        }

        usort($models, fn ($a, $b) => strcasecmp($a['id'], $b['id']));

        return [
            'ok' => true,
            'error_code' => '',
            'message' => 'Đã lấy ' . count($models) . ' model từ OpenAI.',
            'models' => $models,
            'checked_at' => $checkedAt,
        ];
    }

    /**
     * @return array{ok: bool, error_code: string, message: string, models: list<array<string, mixed>>, checked_at: string}
     */
    private function fail(string $code, string $checkedAt, ?string $message = null): array
    {
        return [
            'ok' => false,
            'error_code' => $code,
            'message' => $message ?? AiDiscoveryError::message($code),
            'models' => [],
            'checked_at' => $checkedAt,
        ];
    }
}