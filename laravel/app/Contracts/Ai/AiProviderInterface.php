<?php

namespace App\Contracts\Ai;

use App\Support\Ai\AiModelCredentials;

interface AiProviderInterface
{
    public function providerKey(): string;

    /**
     * @return array{ok: bool, message: string, error: string}
     */
    public function testConnection(AiModelCredentials $credentials): array;

    /**
     * @param  list<array<string, mixed>>  $userParts
     * @param  array<string, mixed>  $generationConfig
     * @return array{ok: bool, content: string, error: string}
     */
    public function generateFromUserParts(
        array $userParts,
        string $system,
        array $generationConfig,
        AiModelCredentials $credentials
    ): array;

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @return array{ok: bool, content: string, error: string}
     */
    public function complete(array $messages, AiModelCredentials $credentials): array;
}