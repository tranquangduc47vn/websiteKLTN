<?php

namespace Tests\Support;

use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Support\Facades\Schema;

/**
 * Thuộc tính sản phẩm fixture để vượt cổng isSellable() trên DB đã có sale_price_status.
 */
final class SellableProductFixture
{
    /**
     * @return array<string, mixed>
     */
    public static function productAttributes(): array
    {
        if (! Schema::hasTable('products') || ! Schema::hasColumn('products', 'sale_price_status')) {
            return [];
        }

        return [
            'sale_price_status' => ProductSalePriceStatus::APPROVED,
            'sale_price_approved_at' => now(),
        ];
    }
}