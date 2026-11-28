<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;

/**
 * Lưu kết quả discovery tạm thời (không lưu API Key plaintext).
 */
class AiModelDiscoveryGate
{
    private const SESSION_KEY = 'ai_model_discovery_proof';

    private const TTL_MINUTES = 30;

    /**
     * @param  list<string>  $modelIds
     */
    public function remember(string $provider, string $keyFingerprint, array $modelIds): void
    {
        $proof = [
            'provider' => strtolower(trim($provider)),
            'key_fingerprint' => $keyFingerprint,
            'model_ids' => array_values(array_unique(array_map('strval', $modelIds))),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES)->timestamp,
        ];

        Session::put(self::SESSION_KEY, $proof);

        $adminId = (int) (Auth::guard('admin')->id() ?? 0);
        if ($adminId > 0) {
            Cache::put($this->cacheKey($adminId), $proof, now()->addMinutes(self::TTL_MINUTES));
        }
    }

    public function forget(): void
    {
        Session::forget(self::SESSION_KEY);
        $adminId = (int) (Auth::guard('admin')->id() ?? 0);
        if ($adminId > 0) {
            Cache::forget($this->cacheKey($adminId));
        }
    }

    public function allows(string $provider, string $keyFingerprint, string $modelId): bool
    {
        $proof = $this->loadProof();
        if (! is_array($proof)) {
            return false;
        }
        if ((int) ($proof['expires_at'] ?? 0) < time()) {
            return false;
        }
        if (strtolower(trim($provider)) !== (string) ($proof['provider'] ?? '')) {
            return false;
        }
        if ($keyFingerprint !== (string) ($proof['key_fingerprint'] ?? '')) {
            return false;
        }
        $modelId = trim($modelId);
        $allowed = $proof['model_ids'] ?? [];

        return in_array($modelId, $allowed, true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadProof(): ?array
    {
        $adminId = (int) (Auth::guard('admin')->id() ?? 0);
        if ($adminId > 0) {
            $cached = Cache::get($this->cacheKey($adminId));
            if (is_array($cached)) {
                return $cached;
            }
        }

        $session = Session::get(self::SESSION_KEY);

        return is_array($session) ? $session : null;
    }

    private function cacheKey(int $adminId): string
    {
        return 'ai_model_discovery_proof:v1:admin:' . $adminId;
    }
}