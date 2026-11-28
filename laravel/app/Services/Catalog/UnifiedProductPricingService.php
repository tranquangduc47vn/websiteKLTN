<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\Schema;

/**
 * Nguồn tính giá bán thống nhất (sản phẩm + biến thể + % giảm chung).
 */
final class UnifiedProductPricingService
{
    public static function variantSaleColumnReady(): bool
    {
        return Schema::hasTable('product_variants')
            && Schema::hasColumn('product_variants', 'sale_price');
    }

    /**
     * % giảm của sản phẩm (0–100), suy từ list_price và discount_amount.
     */
    public function productDiscountPercent(Product $product): float
    {
        $list = max(0.0, (float) $product->list_price);
        if ($list <= 0) {
            return 0.0;
        }

        $amount = max(0.0, (float) $product->discount_amount);

        return min(100.0, max(0.0, round($amount / $list * 100, 4)));
    }

    /**
     * Giá bán chung (list) — không trừ giảm.
     */
    public function productCommonListPrice(Product $product): float
    {
        return max(0.0, round((float) $product->list_price, 2));
    }

    /**
     * Giá bán riêng biến thể (0 hoặc null = không dùng).
     */
    public function variantOwnListPrice(?ProductVariant $variant): float
    {
        if ($variant === null) {
            return 0.0;
        }

        $attrs = $variant->getAttributes();
        if (! array_key_exists('sale_price', $attrs) && ! self::variantSaleColumnReady()) {
            return 0.0;
        }

        $raw = $attrs['sale_price'] ?? $variant->sale_price ?? 0;

        return max(0.0, round((float) $raw, 2));
    }

    /**
     * Giá cơ sở trước giảm (%): variant.sale_price > 0 ? variant : product.list_price.
     */
    public function baseListPrice(Product $product, ?ProductVariant $variant = null): float
    {
        $own = $this->variantOwnListPrice($variant);
        if ($own > 0) {
            return $own;
        }

        return $this->productCommonListPrice($product);
    }

    /**
     * Giá bán cuối = base × (1 − discount%/100), làm tròn 2 chữ số, không âm.
     */
    public function finalUnitPrice(Product $product, ?ProductVariant $variant = null): float
    {
        $base = $this->baseListPrice($product, $variant);
        if ($base <= 0) {
            return 0.0;
        }

        $pct = $this->productDiscountPercent($product);
        $multiplier = max(0.0, 1 - ($pct / 100));
        $final = $base * $multiplier;

        return max(0.0, round($final, 2));
    }

    /**
     * Số tiền giảm trên một đơn vị (để hiển thị gạch giá).
     */
    public function unitDiscountAmount(Product $product, ?ProductVariant $variant = null): float
    {
        $base = $this->baseListPrice($product, $variant);
        $final = $this->finalUnitPrice($product, $variant);

        return max(0.0, round($base - $final, 2));
    }

    /**
     * @return array{
     *   base_list_price: float,
     *   final_unit_price: float,
     *   discount_percent: float,
     *   discount_amount: float,
     *   has_discount: bool,
     *   uses_variant_list: bool,
     * }
     */
    public function quote(Product $product, ?ProductVariant $variant = null): array
    {
        $pct = $this->productDiscountPercent($product);
        $base = $this->baseListPrice($product, $variant);
        $final = $this->finalUnitPrice($product, $variant);
        $discountAmount = max(0.0, round($base - $final, 2));

        return [
            'base_list_price' => $base,
            'final_unit_price' => $final,
            'discount_percent' => $pct,
            'discount_amount' => $discountAmount,
            'has_discount' => $pct >= 0.01 && $discountAmount > 0,
            'uses_variant_list' => $this->variantOwnListPrice($variant) > 0,
        ];
    }
}