<?php

namespace App\Support\Ai;

/**
 * Trích usageMetadata từ JSON response Gemini — không ước lượng khi thiếu.
 */
final class GeminiUsageMetadata
{
    /**
     * @param  array<string, mixed>|null  $json
     * @return array{
     *     input_tokens: int|null,
     *     output_tokens: int|null,
     *     thinking_tokens: int|null,
     *     cached_tokens: int|null,
     *     total_tokens: int|null
     * }
     */
    public static function fromResponse(?array $json): array
    {
        if ($json === null) {
            return self::empty();
        }
        $meta = $json['usageMetadata'] ?? null;
        if (! is_array($meta)) {
            return self::empty();
        }

        return [
            'input_tokens' => self::intOrNull($meta['promptTokenCount'] ?? null),
            'output_tokens' => self::intOrNull($meta['candidatesTokenCount'] ?? null),
            'thinking_tokens' => self::intOrNull($meta['thoughtsTokenCount'] ?? null),
            'cached_tokens' => self::intOrNull($meta['cachedContentTokenCount'] ?? null),
            'total_tokens' => self::intOrNull($meta['totalTokenCount'] ?? null),
        ];
    }

    /** @return array{input_tokens: null, output_tokens: null, thinking_tokens: null, cached_tokens: null, total_tokens: null} */
    private static function empty(): array
    {
        return [
            'input_tokens' => null,
            'output_tokens' => null,
            'thinking_tokens' => null,
            'cached_tokens' => null,
            'total_tokens' => null,
        ];
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            return null;
        }
        $n = (int) $value;

        return $n >= 0 ? $n : null;
    }
}