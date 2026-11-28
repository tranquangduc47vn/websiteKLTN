<?php

namespace App\Services\Ai;

/**
 * Ước tính chi phí từ bảng giá cấu hình — không thay thế hóa đơn Google.
 */
class AiUsageCostEstimator
{
    /**
     * @return array{available: bool, usd: float|null, label: string}
     */
    public function estimateUsd(
        string $modelId,
        ?int $inputTokens,
        ?int $outputTokens,
        ?int $cachedTokens
    ): array {
        $rates = config('ai.usage_pricing.'.$modelId);
        if (! is_array($rates)) {
            return ['available' => false, 'usd' => null, 'label' => 'Chưa có dữ liệu giá'];
        }

        $inputRate = $rates['input_per_million_usd'] ?? null;
        $outputRate = $rates['output_per_million_usd'] ?? null;
        $cachedRate = $rates['cached_per_million_usd'] ?? $inputRate;

        if (! is_numeric($inputRate) || ! is_numeric($outputRate)) {
            return ['available' => false, 'usd' => null, 'label' => 'Chưa có dữ liệu giá'];
        }

        $in = max(0, (int) ($inputTokens ?? 0));
        $out = max(0, (int) ($outputTokens ?? 0));
        $cached = max(0, (int) ($cachedTokens ?? 0));
        $billableIn = max(0, $in - $cached);

        $usd = ($billableIn / 1_000_000) * (float) $inputRate
            + ($out / 1_000_000) * (float) $outputRate
            + ($cached / 1_000_000) * (float) (is_numeric($cachedRate) ? $cachedRate : $inputRate);

        return [
            'available' => true,
            'usd' => round($usd, 6),
            'label' => 'Ước tính (USD)',
        ];
    }
}