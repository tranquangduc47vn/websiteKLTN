<?php

namespace App\Support\Ai;

/**
 * Credential đã giải mã — chỉ dùng backend, không serialize ra JSON.
 */
final class AiModelCredentials
{
    public function __construct(
        public readonly string $provider,
        public readonly string $modelId,
        public readonly string $apiKey,
    ) {}

    public static function fromEnvGemini(): ?self
    {
        $key = trim((string) config('ai.gemini_api_key', ''));
        $model = trim((string) config('ai.gemini_model', ''));
        if ($key === '' || $model === '') {
            return null;
        }

        return new self(AiProviderType::GEMINI, $model, $key);
    }
}