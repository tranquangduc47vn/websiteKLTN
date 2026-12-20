<?php

namespace App\Support\Admin;

/**
 * Làm sạch payload audit: bỏ secret, giới hạn độ sâu và độ dài.
 */
final class AuditLogSanitizer
{
    /** @var list<string> */
    private const BLOCKED_KEYS = [
        'password',
        'password_hash',
        're_password',
        'passwd',
        'api_key',
        'api_key_encrypted',
        'apikey',
        'token',
        'proof_token',
        'remember_token',
        'secret',
        'authorization',
        'csrf',
        '_token',
        'session',
        'session_id',
        'cookie',
    ];

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    public static function clean(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $cleaned = self::walk($payload, 0);

        return $cleaned === [] ? null : $cleaned;
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<string, mixed>
     */
    private static function walk(array $payload, int $depth): array
    {
        if ($depth > 4) {
            return ['_truncated' => true];
        }

        $out = [];
        $count = 0;
        foreach ($payload as $key => $value) {
            if ($count >= 40) {
                $out['_truncated'] = true;
                break;
            }
            $name = is_string($key) ? $key : (string) $key;
            if (self::isBlocked($name)) {
                continue;
            }
            if (is_array($value)) {
                $out[$name] = self::walk($value, $depth + 1);
            } elseif (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
                $out[$name] = $value;
            } else {
                $text = trim((string) $value);
                $out[$name] = mb_substr($text, 0, 255);
            }
            $count++;
        }

        return $out;
    }

    public static function isBlocked(string $key): bool
    {
        $normalized = strtolower(str_replace(['-', ' '], '_', $key));
        if (in_array($normalized, ['api_key_changed', 'password_changed'], true)) {
            return false;
        }
        if (in_array($normalized, self::BLOCKED_KEYS, true)) {
            return true;
        }

        foreach (['password', 'api_key', 'token', 'secret'] as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }
}
