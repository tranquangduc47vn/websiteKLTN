<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Crypt;

/**
 * Token chứng minh đã discovery (không chứa API Key).
 */
class AiModelDiscoveryProofService
{
    /**
     * @param  list<string>  $modelIds
     */
    public function issue(string $provider, string $keyFingerprint, array $modelIds): string
    {
        return Crypt::encryptString(json_encode([
            'provider' => strtolower(trim($provider)),
            'key_fingerprint' => $keyFingerprint,
            'model_ids' => array_values(array_unique(array_map('strval', $modelIds))),
            'exp' => now()->addMinutes(30)->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    public function verify(?string $token, string $provider, string $keyFingerprint, string $modelId): bool
    {
        $token = trim((string) $token);
        if ($token === '') {
            return false;
        }
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return false;
        }
        if (! is_array($payload) || (int) ($payload['exp'] ?? 0) < time()) {
            return false;
        }
        if (strtolower(trim($provider)) !== (string) ($payload['provider'] ?? '')) {
            return false;
        }
        if ($keyFingerprint !== (string) ($payload['key_fingerprint'] ?? '')) {
            return false;
        }
        $modelId = trim($modelId);
        $allowed = $payload['model_ids'] ?? [];

        return in_array($modelId, $allowed, true);
    }
}