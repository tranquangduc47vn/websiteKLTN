<?php

namespace App\Support\Ai;

final class AiProviderType
{
    public const GEMINI = 'gemini';

    public const OPENAI = 'openai';

    /** @return list<string> */
    public static function allowed(): array
    {
        return [self::GEMINI, self::OPENAI];
    }

    /** Provider hiển thị / thêm mới trong AI Model Manager. */
    /** @return list<string> */
    public static function allowedForManager(): array
    {
        $configured = config('ai.manager_providers');
        if (! is_array($configured) || $configured === []) {
            return [self::GEMINI];
        }
        $out = [];
        foreach ($configured as $provider) {
            $provider = strtolower(trim((string) $provider));
            if ($provider !== '' && in_array($provider, self::allowed(), true) && ! in_array($provider, $out, true)) {
                $out[] = $provider;
            }
        }

        return $out !== [] ? $out : [self::GEMINI];
    }

    public static function label(string $provider): string
    {
        return match ($provider) {
            self::GEMINI => 'Google Gemini',
            self::OPENAI => 'OpenAI',
            default => $provider,
        };
    }
}