<?php

namespace App\Contracts\Ai;

/**
 * Lấy danh sách model từ API nhà cung cấp (chỉ backend, không log API Key).
 */
interface AiProviderDiscoveryInterface
{
    public function providerKey(): string;

    /**
     * @return array{
     *     ok: bool,
     *     error_code: string,
     *     message: string,
     *     models: list<array{
     *         id: string,
     *         display_name: ?string,
     *         capabilities: array<string, string>,
     *         compatible_features: list<string>
     *     }>,
     *     checked_at: string
     * }
     */
    public function discoverModels(string $apiKey, int $timeoutSeconds = 25): array;
}