<?php

namespace App\Services\Ai\Discovery;

use App\Contracts\Ai\AiProviderDiscoveryInterface;
use App\Support\Ai\AiDiscoveryError;
use App\Support\Ai\AiModelCapabilityMapper;
use App\Support\Ai\AiProviderType;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiModelDiscovery implements AiProviderDiscoveryInterface
{
    public function providerKey(): string
    {
        return AiProviderType::GEMINI;
    }

    public function discoverModels(string $apiKey, int $timeoutSeconds = 25): array
    {
        $checkedAt = now()->toIso8601String();
        $key = trim($apiKey);
        if ($key === '') {
            return $this->fail(AiDiscoveryError::INVALID_API_KEY, $checkedAt);
        }

        $base = rtrim((string) config('ai.gemini_discovery_endpoint', 'https://generativelanguage.googleapis.com/v1beta/models'), '/');
        $models = [];
        $seen = [];
        $pageToken = null;
        $pages = 0;

        do {
            $query = ['key' => $key, 'pageSize' => 1000];
            if ($pageToken !== null && $pageToken !== '') {
                $query['pageToken'] = $pageToken;
            }

            try {
                $response = Http::timeout(max(5, $timeoutSeconds))
                    ->connectTimeout(min(15, $timeoutSeconds))
                    ->acceptJson()
                    ->get($base, $query);
            } catch (\Throwable) {
                Log::warning('ai.gemini.discovery.transport');

                return $this->fail(AiDiscoveryError::CONNECTION_TIMEOUT, $checkedAt);
            }

            $mapped = $this->mapListHttp($response->status(), $response->successful(), $checkedAt);
            if (! $mapped['ok']) {
                return $mapped;
            }

            $json = $response->json();
            $rows = $json['models'] ?? [];
            if (! is_array($rows)) {
                return $this->fail(AiDiscoveryError::MODEL_DISCOVERY_FAILED, $checkedAt);
            }

            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $fullName = (string) ($row['name'] ?? '');
                $id = $this->normalizeModelId($fullName, (string) ($row['baseModelId'] ?? ''));
                if ($id === '' || isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;

                $methods = $row['supportedGenerationMethods'] ?? [];
                if (! is_array($methods)) {
                    $methods = [];
                }
                $methodSet = array_map('strval', $methods);
                $capabilities = AiModelCapabilityMapper::emptyCapabilities();
                if (in_array('generateContent', $methodSet, true)) {
                    $capabilities['chat'] = AiModelCapabilityMapper::SUPPORTED;
                } elseif (in_array('embedContent', $methodSet, true)) {
                    $capabilities['embeddings'] = AiModelCapabilityMapper::SUPPORTED;
                    $capabilities['chat'] = AiModelCapabilityMapper::UNSUPPORTED;
                }
                if (in_array('embedContent', $methodSet, true)) {
                    $capabilities['embeddings'] = AiModelCapabilityMapper::SUPPORTED;
                }

                $inputModalities = $row['inputTokenLimit'] ?? null;
                unset($inputModalities);
                $capabilities['vision'] = AiModelCapabilityMapper::UNKNOWN;

                $models[] = [
                    'id' => $id,
                    'display_name' => isset($row['displayName']) ? (string) $row['displayName'] : null,
                    'capabilities' => $capabilities,
                    'compatible_features' => AiModelCapabilityMapper::compatibleFeatures($capabilities),
                ];
            }

            $pageToken = isset($json['nextPageToken']) ? (string) $json['nextPageToken'] : '';
            $pages++;
        } while ($pageToken !== '' && $pages < 10);

        if ($models === []) {
            return $this->fail(AiDiscoveryError::MODEL_DISCOVERY_FAILED, $checkedAt, 'Không có model nào khả dụng cho API Key này.');
        }

        usort($models, fn ($a, $b) => strcasecmp($a['id'], $b['id']));

        return [
            'ok' => true,
            'error_code' => '',
            'message' => 'Đã lấy ' . count($models) . ' model từ Gemini.',
            'models' => $models,
            'checked_at' => $checkedAt,
        ];
    }

    private function normalizeModelId(string $name, string $baseModelId): string
    {
        if (str_starts_with($name, 'models/')) {
            return substr($name, strlen('models/'));
        }
        if ($name !== '') {
            return $name;
        }

        return $baseModelId;
    }

    /**
     * @return array{ok: bool, error_code: string, message: string, models: list<array<string, mixed>>, checked_at: string}
     */
    private function mapListHttp(int $status, bool $successful, string $checkedAt): array
    {
        if ($status === 400 || $status === 401) {
            return $this->fail(AiDiscoveryError::INVALID_API_KEY, $checkedAt);
        }
        if ($status === 403) {
            return $this->fail(AiDiscoveryError::PERMISSION_DENIED, $checkedAt);
        }
        if ($status === 429) {
            return $this->fail(AiDiscoveryError::RATE_LIMITED, $checkedAt);
        }
        if ($status >= 500) {
            return $this->fail(AiDiscoveryError::PROVIDER_UNAVAILABLE, $checkedAt);
        }
        if (! $successful) {
            return $this->fail(AiDiscoveryError::MODEL_DISCOVERY_FAILED, $checkedAt);
        }

        return ['ok' => true, 'error_code' => '', 'message' => '', 'models' => [], 'checked_at' => $checkedAt];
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