<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartSessionService;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Admin\AdminTestCase;

class UnifiedProductPricingCartTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureSalePriceColumn();
    }

    public function test_cart_unit_price_uses_variant_sale_price_with_product_discount(): void
    {
        $seed = $this->seedSellableProduct(378000, 75600, 350000);
        $this->startSession();
        /** @var \Illuminate\Contracts\Session\Session $session */
        $session = $this->app->make('session.store');
        $cart = app(CartSessionService::class);

        $result = $cart->add(
            $session,
            (int) $seed['product']->id,
            1,
            $seed['variant']->size_name,
            $seed['variant']->color_name,
        );

        $this->assertTrue($result->ok);
        $sessionCart = $cart->getSessionCart($session);
        $row = reset($sessionCart);
        $this->assertEquals(280000.0, (float) ($row['price'] ?? 0));
    }

    public function test_sanitize_recalculates_when_variant_price_differs(): void
    {
        $seed = $this->seedSellableProduct(378000, 75600, 0);
        $this->startSession();
        /** @var \Illuminate\Contracts\Session\Session $session */
        $session = $this->app->make('session.store');
        $cart = app(CartSessionService::class);

        $cart->add($session, (int) $seed['product']->id, 1, $seed['variant']->size_name, $seed['variant']->color_name);
        DB::table('product_variants')->where('id', $seed['variant']->id)->update(['sale_price' => 400000]);

        $sanitized = $cart->sanitizeForCheckout($session);
        $row = reset($sanitized['cart']);
        $this->assertEquals(320000.0, (float) ($row['price'] ?? 0));
    }

    private function ensureSalePriceColumn(): void
    {
        if (Schema::hasColumn('product_variants', 'sale_price')) {
            return;
        }
        $migration = require database_path('migrations/2026_11_28_160000_add_sale_price_to_product_variants.php');
        $migration->up();
    }

    /**
     * @return array{product: Product, variant: ProductVariant}
     */
    private function seedSellableProduct(float $list, float $discount, float $variantSale): array
    {
        $this->ensureSalePriceColumnsOnProducts();

        $categoryId = DB::table('categories')->value('id') ?? DB::table('categories')->insertGetId([
            'parent_id' => 1,
            'name' => 'Pricing ' . Str::random(4),
            'sort_order' => 0,
        ]);

        $productId = DB::table('products')->insertGetId([
            'category_id' => $categoryId,
            'name' => 'Unified price ' . Str::random(4),
            'code' => 'UP' . Str::upper(Str::random(5)),
            'content' => '',
            'list_price' => $list,
            'discount_amount' => $discount,
            'status' => Product::STATUS_ACTIVE,
            'sale_price_status' => ProductSalePriceStatus::APPROVED,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'sku' => 'SKU-' . Str::upper(Str::random(6)),
            'color_name' => 'Đen',
            'size_name' => 'M',
            'sale_price' => $variantSale,
            'cost_price' => 100000,
            'stock' => 10,
            'min_stock' => 5,
            'status' => ProductVariant::STATUS_ACTIVE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'product' => Product::query()->findOrFail($productId),
            'variant' => ProductVariant::query()->findOrFail($variantId),
        ];
    }

    private function ensureSalePriceColumnsOnProducts(): void
    {
        if (Schema::hasColumn('products', 'sale_price_status')) {
            return;
        }
        $migration = require database_path('migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php');
        $migration->up();
    }
}