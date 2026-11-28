<?php

namespace App\Services\Ai;

use App\Contracts\Ai\AiProviderDiscoveryInterface;
use App\Services\Ai\Discovery\GeminiModelDiscovery;
use App\Services\Ai\Discovery\OpenAiModelDiscovery;
use App\Support\Ai\AiDiscoveryError;
use App\Support\Ai\AiProviderType;

class AiProviderDiscoveryService
{
    public function __construct(
        private readonly GeminiModelDiscovery $gemini,
        private readonly OpenAiModelDiscovery $openai,
    ) {
    }

    /**
     * @return array{
     *     ok: bool,
     *     error_code: string,
     *     message: string,
     *     models: list<array<string, mixed>>,
     *     checked_at: string,
     *     provider: string
     * }
     */
    public function discover(string $provider, string $apiKey, int $timeoutSeconds = 25): array
    {
        $provider = strtolower(trim($provider));
        if (! in_array($provider, AiProviderType::allowed(), true)) {
            return [
                'ok' => false,
                'error_code' => AiDiscoveryError::UNKNOWN_ERROR,
                'message' => 'Provider không hỗ trợ.',
                'models' => [],
                'checked_at' => now()->toIso8601String(),
                'provider' => $provider,
            ];
        }

        $driver = $this->driver($provider);
        $result = $driver->discoverModels(trim($apiKey), $timeoutSeconds);
        $result['provider'] = $provider;

        return $result;
    }

    private function driver(string $provider): AiProviderDiscoveryInterface
    {
        return match ($provider) {
            AiProviderType::OPENAI => $this->openai,
            default => $this->gemini,
        };
    }

    public static function keyFingerprint(string $provider, string $apiKey): string
    {
        return hash('sha256', strtolower(trim($provider)) . '|' . trim($apiKey));
    }
}