<?php

namespace App\Services\Ai;

use App\Contracts\Ai\AiProviderInterface;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\OpenAIProvider;
use App\Support\Ai\AiProviderType;
use InvalidArgumentException;

class AIProviderManager
{
    /** @var array<string, AiProviderInterface> */
    private array $drivers = [];

    public function driver(string $provider): AiProviderInterface
    {
        $provider = strtolower(trim($provider));
        if (! in_array($provider, AiProviderType::allowed(), true)) {
            throw new InvalidArgumentException('Provider không được hỗ trợ.');
        }

        if (! isset($this->drivers[$provider])) {
            $this->drivers[$provider] = match ($provider) {
                AiProviderType::GEMINI => new GeminiProvider,
                AiProviderType::OPENAI => new OpenAIProvider,
                default => throw new InvalidArgumentException('Provider không được hỗ trợ.'),
            };
        }

        return $this->drivers[$provider];
    }
}