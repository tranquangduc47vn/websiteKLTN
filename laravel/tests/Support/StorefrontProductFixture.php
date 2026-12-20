<?php

namespace Tests\Support;

use App\Models\Product;
use App\Support\Catalog\ProductSubmissionGate;

/**
 * Sản phẩm storefront xem được: đang bán, đủ điều kiện giá, còn tồn.
 * PDP chuyển hướng khi hết hàng — test không được lấy sản phẩm đầu tiên theo id.
 */
final class StorefrontProductFixture
{
    public static function firstViewable(): ?Product
    {
        foreach (Product::query()->orderBy('id')->cursor() as $product) {
            if ((string) $product->status !== Product::STATUS_ACTIVE) {
                continue;
            }
            if (! $product->isSellable()) {
                continue;
            }
            if (! ProductSubmissionGate::passes($product)) {
                continue;
            }
            if ($product->totalStock() <= 0) {
                continue;
            }

            return $product;
        }

        return null;
    }
}
