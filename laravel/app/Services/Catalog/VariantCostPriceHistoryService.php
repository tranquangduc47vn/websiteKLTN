<?php

namespace App\Services\Catalog;

use App\Models\ProductVariantCostPriceHistory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class VariantCostPriceHistoryService
{
    public static function tableReady(): bool
    {
        return Schema::hasTable('product_variant_cost_price_history');
    }

    public function append(int $variantId, float $oldCost, float $newCost, int $adminId): void
    {
        if (! self::tableReady() || $variantId <= 0) {
            return;
        }

        ProductVariantCostPriceHistory::query()->create([
            'product_variant_id' => $variantId,
            'old_cost_price' => round($oldCost, 2),
            'new_cost_price' => round($newCost, 2),
            'changed_by' => $adminId > 0 ? $adminId : null,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  list<int>  $variantIds
     * @return list<int>
     */
    public function variantIdsWithHistory(array $variantIds): array
    {
        if (! self::tableReady() || $variantIds === []) {
            return [];
        }

        return DB::table('product_variant_cost_price_history')
            ->whereIn('product_variant_id', $variantIds)
            ->distinct()
            ->pluck('product_variant_id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return Collection<int, ProductVariantCostPriceHistory>
     */
    public function listForVariant(int $variantId): Collection
    {
        if (! self::tableReady() || $variantId <= 0) {
            return collect();
        }

        return ProductVariantCostPriceHistory::query()
            ->where('product_variant_id', $variantId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with(['admin:id,name'])
            ->get();
    }

    public function costsEqual(float $left, float $right): bool
    {
        return round($left, 2) === round($right, 2);
    }
}