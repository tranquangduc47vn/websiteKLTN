<?php

namespace App\Services\Ai;

use App\Support\Ai\AiFeature;

/**
 * Facade tương thích — thực tế gọi AiCompletionService + cấu hình model trong DB / .env.
 */
class GeminiClient
{
    public function __construct(
        private readonly AiCompletionService $completion,
    ) {}

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @return array{ok: bool, content: string, error: string}
     */
    public function complete(array $messages): array
    {
        return $this->completion->complete(AiFeature::CHAT, $messages);
    }

    /**
     * Một lượt user + parts (text, inlineData ảnh, …).
     *
     * @param  list<array<string, mixed>>  $userParts
     * @param  array<string, mixed>  $generationConfig
     * @return array{ok: bool, content: string, error: string}
     */
    public function generateFromUserParts(
        array $userParts,
        string $system = '',
        array $generationConfig = []
    ): array {
        return $this->completion->generateFromUserParts(
            AiFeature::PRODUCT_DESCRIPTION,
            $userParts,
            $system,
            $generationConfig
        );
    }
}