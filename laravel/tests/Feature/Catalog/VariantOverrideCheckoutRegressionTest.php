<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartSessionService;
use App\Services\Catalog\UnifiedProductPricingService;
use App\Services\CheckoutService;
use App\Services\InventoryService;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\LegacyPassword;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Admin\AdminTestCase;
use Tests\Support\SellableProductFixture;

/**
 * Regression: giá riêng biến thể + % giảm chung — cart, checkout snapshot, anti-tamper.
 */
class VariantOverrideCheckoutRegressionTest extends AdminTestCase
{
    private const LIST = 378000.0;

    private const DISCOUNT_AMOUNT = 75600.0; // 20%

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensurePricingSchema();
    }

    public function test_unified_pricing_matrix_matches_business_spec(): void
    {
        $pricing = app(UnifiedProductPricingService::class);
        $product = $this->bareProductModel();

        $this->assertEquals(302400.0, $pricing->finalUnitPrice($product, $this->bareVariant(0)));
        $this->assertEquals(280000.0, $pricing->finalUnitPrice($product, $this->bareVariant(350000)));
        $this->assertEquals(320000.0, $pricing->finalUnitPrice($product, $this->bareVariant(400000)));
        $this->assertEquals(200000.0, $pricing->finalUnitPrice($product, $this->bareVariant(250000)));
    }

    public function test_zero_discount_and_null_sale_price_use_common_list(): void
    {
        $pricing = app(UnifiedProductPricingService::class);
        $product = $this->bareProductModel(0.0);

        $this->assertEquals(378000.0, $pricing->finalUnitPrice($product, $this->bareVariant(0)));
        $this->assertEquals(350000.0, $pricing->finalUnitPrice($product, $this->bareVariant(350000)));

        $variant = new ProductVariant();
        $variant->setRawAttributes(['sale_price' => null], true);
        $this->assertEquals(378000.0, $pricing->finalUnitPrice($product, $variant));
    }

    public function test_cart_keeps_distinct_prices_per_variant_on_same_product(): void
    {
        $seed = $this->seedAbcdProduct();
        $session = $this->sessionStore();
        $cart = app(CartSessionService::class);

        $cart->add($session, $seed['product_id'], 1, 'M', 'Đen'); // A common
        $cart->add($session, $seed['product_id'], 2, 'L', 'Đen'); // B 350k

        $rows = $cart->getSessionCart($session);
        $this->assertCount(2, $rows);
        $prices = array_map(fn (array $r) => (float) $r['price'], $rows);
        sort($prices);
        $this->assertEquals([280000.0, 302400.0], $prices);

        $totals = $cart->totals($rows);
        $this->assertEquals(862400.0, $totals['total_price']);
        $this->assertEquals(3, $totals['total_items']);
    }

    public function test_qty_update_recomputes_subtotal_without_double_discount(): void
    {
        $seed = $this->seedAbcdProduct();
        $session = $this->sessionStore();
        $cart = app(CartSessionService::class);
        $cart->add($session, $seed['product_id'], 1, 'L', 'Đen');
        $rowid = array_key_first($cart->getSessionCart($session));

        $cart->changeQuantity($session, (string) $rowid, 'sum');
        $cart->changeQuantity($session, (string) $rowid, 'sum');
        $row = $cart->getSessionCart($session)[$rowid];
        $this->assertEquals(280000.0, (float) $row['price']);
        $this->assertEquals(840000.0, (float) $row['subtotal']);
    }

    public function test_sanitize_rejects_client_forged_line_prices(): void
    {
        $seed = $this->seedAbcdProduct();
        $session = $this->sessionStore();
        $cart = app(CartSessionService::class);
        $cart->add($session, $seed['product_id'], 1, 'M', 'Đen');
        $rowid = array_key_first($cart->getSessionCart($session));

        $poisoned = $cart->getSessionCart($session);
        $poisoned[$rowid]['price'] = 1;
        $poisoned[$rowid]['subtotal'] = 1;
        $session->put(CartSessionService::SESSION_KEY, $poisoned);

        $sanitized = $cart->sanitizeForCheckout($session);
        $row = reset($sanitized['cart']);
        $this->assertEquals(302400.0, (float) $row['price']);
        $this->assertEquals(302400.0, (float) $row['subtotal']);
        $this->assertSame(302400, $sanitized['subtotal']);
    }

    public function test_price_change_in_db_updates_on_sanitize_before_checkout(): void
    {
        $seed = $this->seedAbcdProduct();
        $session = $this->sessionStore();
        $cart = app(CartSessionService::class);
        $cart->add($session, $seed['product_id'], 1, 'L', 'Đen');
        $variantB = $seed['variants']['B'];
        DB::table('product_variants')->where('id', $variantB)->update(['sale_price' => 400000]);

        $sanitized = $cart->sanitizeForCheckout($session);
        $row = reset($sanitized['cart']);
        $this->assertEquals(320000.0, (float) $row['price']);
        $this->assertTrue($sanitized['changed']);
    }

    public function test_checkout_order_lines_use_db_prices_not_client_totals(): void
    {
        if (! Schema::hasColumn('order_items', 'cost_method')) {
            $this->markTestSkipped('Test DB thiếu order_items.cost_method (FIFO migration).');

            return;
        }

        $user = $this->makeBuyer();
        $seed = $this->seedAbcdProduct();
        $session = $this->sessionStore();
        $cart = app(CartSessionService::class);
        $cart->add($session, $seed['product_id'], 1, 'M', 'Đen'); // 302400
        $cart->add($session, $seed['product_id'], 1, 'S', 'Đen'); // D 200000

        $result = app(CheckoutService::class)->place($session, $user, [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '0900111222',
            'address' => 'Test addr',
            'payment' => 'COD',
            'subtotal' => 1,
            'total' => 1,
            'price' => 1,
        ]);

        $this->assertTrue($result->ok, $result->message ?? 'place failed');
        $orderId = (int) $result->transaction?->id;
        $this->assertGreaterThan(0, $orderId);

        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertEquals(502400, (int) $order->subtotal);
        $this->assertEquals(502400, (int) $order->total);

        $lines = DB::table('order_items')->where('order_id', $orderId)->orderBy('unit_price')->get();
        $this->assertCount(2, $lines);
        $this->assertEquals(200000.0, (float) $lines[0]->unit_price);
        $this->assertEquals(302400.0, (float) $lines[1]->unit_price);
        $this->assertEquals(502400.0, (float) $lines->sum('line_subtotal'));
    }

    public function test_http_checkout_post_ignores_tampered_form_amounts(): void
    {
        if (! Schema::hasColumn('order_items', 'cost_method')) {
            $this->markTestSkipped('Test DB thiếu order_items.cost_method (FIFO migration).');

            return;
        }

        $this->withoutMiddleware(ValidateCsrfToken::class);
        $user = $this->makeBuyer();
        $seed = $this->seedAbcdProduct();
        $this->actingAs($user, 'web');
        $this->post('/gio-hang/add/' . $seed['product_id'], ['qty' => 1, 'size' => 'L', 'color' => 'Đen'])
            ->assertRedirect(\App\Support\Storefront\Urls::cart());

        $this->post('/thanh-toan', [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '0900111222',
            'address' => 'Test',
            'payment' => 'COD',
            'subtotal' => 100,
            'total' => 100,
            'price' => 100,
        ])->assertRedirect();

        $order = DB::table('orders')->where('user_id', $user->id)->orderByDesc('id')->first();
        $this->assertNotNull($order);
        $this->assertEquals(280000, (int) $order->total);
    }

    private function bareProductModel(float $discountAmount = self::DISCOUNT_AMOUNT): Product
    {
        $product = new Product();
        $product->setRawAttributes([
            'list_price' => self::LIST,
            'discount_amount' => $discountAmount,
        ], true);

        return $product;
    }

    private function bareVariant(float $salePrice): ProductVariant
    {
        $variant = new ProductVariant();
        $variant->setRawAttributes(['sale_price' => $salePrice], true);

        return $variant;
    }

    /**
     * @return array{product_id: int, variants: array<string, int>}
     */
    private function seedAbcdProduct(): array
    {
        $categoryId = (int) (DB::table('categories')->orderBy('id')->value('id') ?? 0);
        if ($categoryId <= 0) {
            $categoryId = (int) DB::table('categories')->insertGetId([
                'parent_id' => 1,
                'name' => 'VarOverride ' . Str::random(4),
                'sort_order' => 0,
            ]);
        }

        $productId = (int) DB::table('products')->insertGetId(array_merge([
            'category_id' => $categoryId,
            'name' => 'ABCD pricing ' . Str::random(4),
            'code' => 'VO' . Str::upper(Str::random(5)),
            'content' => '',
            'list_price' => self::LIST,
            'discount_amount' => self::DISCOUNT_AMOUNT,
            'status' => Product::STATUS_ACTIVE,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ], SellableProductFixture::productAttributes()));

        $defs = [
            'A' => ['M', 0],
            'B' => ['L', 350000],
            'C' => ['XL', 400000],
            'D' => ['S', 250000],
        ];
        $variantIds = [];
        foreach ($defs as $key => [$size, $sale]) {
            $variantIds[$key] = (int) DB::table('product_variants')->insertGetId([
                'product_id' => $productId,
                'sku' => 'VO-' . $key . '-' . Str::upper(Str::random(4)),
                'color_name' => 'Đen',
                'size_name' => $size,
                'sale_price' => $sale,
                'cost_price' => 50000,
                'stock' => 0,
                'min_stock' => 2,
                'status' => ProductVariant::STATUS_ACTIVE,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $inventory = app(InventoryService::class);
        foreach ($variantIds as $variantId) {
            $inventory->adjustStock((int) $variantId, 20, 'E2E variant pricing seed', 0);
        }

        return ['product_id' => $productId, 'variants' => $variantIds];
    }

    private function sessionStore(): Session
    {
        $this->startSession();

        return $this->app->make('session.store');
    }

    private function makeBuyer(): User
    {
        $user = User::query()->create([
            'name' => 'VO Buyer',
            'email' => 'vo.' . Str::lower(Str::random(8)) . '@example.test',
            'password_hash' => LegacyPassword::hash('Secret1'),
            'created_at' => now(),
        ]);
        return $user;
    }

    private function ensurePricingSchema(): void
    {
        if (! Schema::hasColumn('product_variants', 'sale_price')) {
            $migration = require database_path('migrations/2026_11_28_160000_add_sale_price_to_product_variants.php');
            $migration->up();
        }
        if (! Schema::hasColumn('products', 'sale_price_status')) {
            $migration = require database_path('migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php');
            $migration->up();
        }
    }
}