<?php

namespace Tests\Unit\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\UnifiedProductPricingService;
use PHPUnit\Framework\TestCase;

class UnifiedProductPricingTest extends TestCase
{
    private UnifiedProductPricingService $pricing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pricing = new UnifiedProductPricingService();
    }

    public function test_common_price_378k_with_20_percent_discount(): void
    {
        $product = $this->product(378000, 75600);
        $variant = $this->variant(0);

        $this->assertEquals(302400.0, $this->pricing->finalUnitPrice($product, $variant));
    }

    public function test_variant_own_350k_with_20_percent_discount(): void
    {
        $product = $this->product(378000, 75600);
        $variant = $this->variant(350000);

        $this->assertEquals(280000.0, $this->pricing->finalUnitPrice($product, $variant));
    }

    public function test_variant_own_400k_with_20_percent_discount(): void
    {
        $product = $this->product(378000, 75600);
        $variant = $this->variant(400000);

        $this->assertEquals(320000.0, $this->pricing->finalUnitPrice($product, $variant));
    }

    public function test_variant_own_250k_with_20_percent_discount(): void
    {
        $product = $this->product(378000, 75600);
        $variant = $this->variant(250000);

        $this->assertEquals(200000.0, $this->pricing->finalUnitPrice($product, $variant));
    }

    public function test_matrix_abcd_variants_at_20_percent(): void
    {
        $product = $this->product(378000, 75600);
        $cases = [
            [0, 302400.0],
            [350000, 280000.0],
            [400000, 320000.0],
            [250000, 200000.0],
        ];
        foreach ($cases as [$sale, $expected]) {
            $this->assertEquals($expected, $this->pricing->finalUnitPrice($product, $this->variant($sale)));
        }
    }

    public function test_zero_percent_discount_keeps_base(): void
    {
        $product = $this->product(200000, 0);
        $variant = $this->variant(150000);

        $this->assertEquals(150000.0, $this->pricing->finalUnitPrice($product, $variant));
    }

    public function test_hundred_percent_discount_yields_zero(): void
    {
        $product = $this->product(100000, 100000);
        $variant = $this->variant(50000);

        $this->assertEquals(0.0, $this->pricing->finalUnitPrice($product, $variant));
    }

    public function test_variant_zero_sale_price_inherits_common_list(): void
    {
        $product = $this->product(378000, 0);
        $variant = $this->variant(0);

        $this->assertEquals(378000.0, $this->pricing->baseListPrice($product, $variant));
        $this->assertEquals(378000.0, $this->pricing->finalUnitPrice($product, $variant));
    }

    public function test_null_variant_same_as_common_list_formula(): void
    {
        $product = $this->product(378000, 75600);

        $this->assertEquals(302400.0, $this->pricing->finalUnitPrice($product, null));
    }

    private function product(float $list, float $discountAmount): Product
    {
        $product = new Product();
        $product->setRawAttributes([
            'list_price' => $list,
            'discount_amount' => $discountAmount,
        ], true);

        return $product;
    }

    private function variant(float $salePrice): ProductVariant
    {
        $variant = new ProductVariant();
        $variant->setRawAttributes(['sale_price' => $salePrice], true);

        return $variant;
    }
}