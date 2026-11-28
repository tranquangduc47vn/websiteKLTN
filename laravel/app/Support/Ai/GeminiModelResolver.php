<?php

namespace App\Support\Ai;

/**
 * Google vẫn list model cũ trong discovery nhưng API Key mới có thể không gọi được generateContent.
 * Chuỗi thử: model đã chọn → gợi ý từ lỗi API → alias → fallback cấu hình.
 */
final class GeminiModelResolver
{
    /** @return list<string> */
    public static function attemptChain(string $requestedModelId, ?string $apiErrorMessage = null): array
    {
        $requested = trim($requestedModelId);
        if ($requested === '') {
            $requested = self::defaultFallback();
        }

        $chain = [$requested];

        $suggested = self::parseSuggestedModelId($apiErrorMessage ?? '');
        if ($suggested !== '' && ! in_array($suggested, $chain, true)) {
            $chain[] = $suggested;
        }

        foreach (self::aliasCandidates($requested) as $alias) {
            if (! in_array($alias, $chain, true)) {
                $chain[] = $alias;
            }
        }

        $fallback = self::defaultFallback();
        if ($fallback !== '' && ! in_array($fallback, $chain, true)) {
            $chain[] = $fallback;
        }

        foreach (self::emergencyFallbacks() as $emergency) {
            if (! in_array($emergency, $chain, true)) {
                $chain[] = $emergency;
            }
        }

        return array_values(array_slice($chain, 0, 5));
    }

    public static function parseSuggestedModelId(string $apiMessage): string
    {
        $apiMessage = trim($apiMessage);
        if ($apiMessage === '') {
            return '';
        }
        if (preg_match('/use models\/([a-zA-Z0-9][a-zA-Z0-9._-]+)/i', $apiMessage, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/models\/([a-zA-Z0-9][a-zA-Z0-9._-]+)/i', $apiMessage, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    /** @param  array<string, mixed>  $result */
    public static function shouldRetryWithAnotherModel(array $result, int $attemptIndex, int $maxAttempts): bool
    {
        if ($attemptIndex >= $maxAttempts - 1) {
            return false;
        }
        $status = (int) ($result['http_status'] ?? 0);
        $error = (string) ($result['error'] ?? '');

        if ($status === 404 && $error === 'bad_response') {
            return true;
        }
        if ($error === 'empty_response') {
            return true;
        }

        return false;
    }

    /** @return list<string> */
    private static function aliasCandidates(string $requested): array
    {
        $map = self::aliasMap();
        $out = [];
        if (isset($map[$requested])) {
            $out[] = $map[$requested];
        }
        if (preg_match('/^(gemini-\d)\./', $requested)) {
            foreach ($map as $from => $to) {
                if (str_starts_with($requested, substr($from, 0, (int) strpos($from, '-') + 2)) && ! in_array($to, $out, true)) {
                    $out[] = $to;
                }
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    public static function aliasMap(): array
    {
        $configured = config('ai.gemini_model_aliases');
        if (is_array($configured) && $configured !== [] && array_is_list($configured) === false) {
            return $configured;
        }

        return [
            'gemini-1.5-flash' => 'gemini-3.5-flash-lite',
            'gemini-1.5-flash-lite' => 'gemini-3.5-flash-lite',
            'gemini-1.5-flash-8b' => 'gemini-3.5-flash-lite',
            'gemini-1.5-pro' => 'gemini-3.5-flash-lite',
            'gemini-2.0-flash' => 'gemini-3.5-flash-lite',
            'gemini-2.0-flash-lite' => 'gemini-3.5-flash-lite',
            'gemini-2.5-flash' => 'gemini-3.5-flash-lite',
            'gemini-2.5-flash-lite' => 'gemini-3.5-flash-lite',
            'gemini-2.5-pro' => 'gemini-3.5-flash-lite',
            'gemini-3.0-flash' => 'gemini-3.5-flash-lite',
            'gemini-3.1-flash-lite' => 'gemini-3.5-flash-lite',
        ];
    }

    /** @return list<string> */
    private static function emergencyFallbacks(): array
    {
        $list = config('ai.gemini_model_fallbacks');
        if (is_array($list) && $list !== []) {
            return array_values(array_map('strval', $list));
        }

        return ['gemini-3.5-flash-lite'];
    }

    private static function defaultFallback(): string
    {
        return trim((string) config('ai.gemini_model', 'gemini-3.5-flash-lite'));
    }
}