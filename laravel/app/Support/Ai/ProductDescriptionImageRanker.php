<?php

namespace App\Support\Ai;

/**
 * Xếp hạng ảnh SP để gửi Gemini — ưu tiên bản compact / 1024 / WebP / nhỏ.
 */
final class ProductDescriptionImageRanker
{
    /**
     * @param  list<string>  $paths  tên file trong thư mục upload (đã sanitize)
     * @param  array<string, array{width: int, height: int, bytes: int, mime: string}>  $meta  keyed by path
     * @return list<string>
     */
    public static function sortPaths(array $paths, array $meta): array
    {
        $paths = array_values(array_unique(array_filter($paths, fn ($p) => $p !== '')));

        usort($paths, function (string $a, string $b) use ($meta): int {
            $scoreA = self::score($a, $meta[$a] ?? null);
            $scoreB = self::score($b, $meta[$b] ?? null);
            if ($scoreA !== $scoreB) {
                return $scoreB <=> $scoreA;
            }

            return strcmp($a, $b);
        });

        return $paths;
    }

    /**
     * @param  array{width: int, height: int, bytes: int, mime: string}|null  $meta
     */
    public static function score(string $filename, ?array $meta): int
    {
        $lower = strtolower($filename);
        $score = 0;

        if (str_contains($lower, 'compact')) {
            $score += 10_000;
        }
        if (str_contains($lower, '1024x1024') || preg_match('/[_-]1024(?:x|$|\.)/', $lower)) {
            $score += 9_000;
        }
        if (str_ends_with($lower, '.webp')) {
            $score += 5_000;
        }

        if ($meta !== null) {
            $maxEdge = max((int) $meta['width'], (int) $meta['height']);
            $score -= min(5_000, (int) ($maxEdge / 2));
            $score -= min(3_000, (int) (($meta['bytes'] ?? 0) / 10_000));
            $pixels = (int) $meta['width'] * (int) $meta['height'];
            if ($pixels > self::maxDecodePixels()) {
                $score -= 50_000;
            }
        }

        return $score;
    }

    public static function maxDecodePixels(): int
    {
        return max(1_000_000, (int) config('ai.product_description.max_decode_pixels', 12_000_000));
    }

    public static function maxTotalInlineBytes(): int
    {
        return max(50_000, (int) config('ai.product_description.max_total_inline_bytes', 900_000));
    }
}