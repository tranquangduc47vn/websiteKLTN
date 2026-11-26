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

    public static function label(string $provider): string
    {
        return match ($provider) {
            self::GEMINI => 'Google Gemini',
            self::OPENAI => 'OpenAI',
            default => $provider,
        };
    }
}