<?php

namespace Tests\Support;

use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\Catalog\ProductSubmissionStatus;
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
        if (! Schema::hasTable('products')) {
            return [];
        }

        $attributes = [];
        if (Schema::hasColumn('products', 'sale_price_status')) {
            $attributes['sale_price_status'] = ProductSalePriceStatus::APPROVED;
            $attributes['sale_price_approved_at'] = now();
        }
        if (Schema::hasColumn('products', 'submission_status')) {
            $attributes['submission_status'] = ProductSubmissionStatus::PUBLISHED;
            $attributes['published_at'] = now();
        }

        return $attributes;
    }
}
