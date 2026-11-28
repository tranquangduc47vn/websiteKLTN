<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Services\Cart\CartActionResult;
use App\Services\CartSessionService;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

class ProductSellableGateTest extends TestCase
{
    private CartSessionService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootstrapSchema();
        $migration = require database_path('migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php');
        $migration->up();
        $this->cart = app(CartSessionService::class);
    }

    public function test_pending_setup_product_rejected_on_cart_add(): void
    {
        $productId = $this->seedProduct(ProductSalePriceStatus::PENDING_SETUP, 0, 0, 5);
        $result = $this->cart->add(Session::driver(), $productId, 1, 'M', 'Đen');

        $this->assertFalse($result->ok);
        $this->assertSame(CartActionResult::NOT_SELLABLE, $result->code);
    }

    public function test_pending_approval_product_rejected_on_cart_add(): void
    {
        $productId = $this->seedProduct(ProductSalePriceStatus::PENDING_APPROVAL, 0, 0, 5, 400000, 0);
        $result = $this->cart->add(Session::driver(), $productId, 1, 'M', 'Đen');

        $this->assertFalse($result->ok);
        $this->assertSame(CartActionResult::NOT_SELLABLE, $result->code);
    }

    public function test_approved_product_can_be_added_to_cart(): void
    {
        $productId = $this->seedProduct(ProductSalePriceStatus::APPROVED, 500000, 0, 5);
        $result = $this->cart->add(Session::driver(), $productId, 1, 'M', 'Đen');

        $this->assertTrue($result->ok);
    }

    public function test_inactive_approved_product_rejected(): void
    {
        $productId = $this->seedProduct(ProductSalePriceStatus::APPROVED, 500000, 0, 5, null, null, Product::STATUS_INACTIVE);
        $result = $this->cart->add(Session::driver(), $productId, 1, 'M', 'Đen');

        $this->assertFalse($result->ok);
        $this->assertSame(CartActionResult::PRODUCT_INACTIVE, $result->code);
    }

    public function test_checkout_sanitize_drops_unsellable_cart_line(): void
    {
        $approved = $this->seedProduct(ProductSalePriceStatus::APPROVED, 300000, 0, 3);
        $pending = $this->seedProduct(ProductSalePriceStatus::PENDING_SETUP, 0, 0, 3, null, null, Product::STATUS_ACTIVE, 'Pending line');
        $session = Session::driver();
        $this->cart->add($session, $approved, 1, 'M', 'Đen');
        $this->cart->persist($session, array_merge($this->cart->getSessionCart($session), [
            'fake' => [
                'rowid' => 'fake',
                'id' => $pending,
                'qty' => 1,
                'price' => 1,
                'name' => 'Stale label',
                'subtotal' => 1,
                'options' => ['size' => 'M', 'color' => 'Đen'],
            ],
        ]));

        $sanitized = $this->cart->sanitizeForCheckout($session);
        $this->assertCount(1, $sanitized['cart']);
        $this->assertContains('Pending line', $sanitized['removed']);
    }

    private function seedProduct(
        string $saleStatus,
        float $list,
        float $disc,
        int $stock,
        ?float $pendingList = null,
        ?float $pendingDisc = null,
        string $status = Product::STATUS_ACTIVE,
        string $name = 'Gate product'
    ): int {
        DB::table('categories')->insertOrIgnore(['id' => 7, 'parent_id' => 1, 'name' => 'Gate', 'sort_order' => 0]);
        $productId = DB::table('products')->insertGetId([
            'category_id' => 7,
            'name' => $name,
            'code' => 'G' . bin2hex(random_bytes(3)),
            'content' => '',
            'list_price' => $list,
            'discount_amount' => $disc,
            'status' => $status,
            'sale_price_status' => $saleStatus,
            'pending_list_price' => $pendingList,
            'pending_discount_amount' => $pendingDisc,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);
        DB::table('product_variants')->insert([
            'product_id' => $productId,
            'sku' => 'SKU-' . $productId,
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => 0,
            'stock' => $stock,
            'min_stock' => 1,
            'status' => 'active',
        ]);

        return $productId;
    }

    private function bootstrapSchema(): void
    {
        Schema::dropAllTables();
        Schema::create('categories', function ($table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->default(1);
            $table->string('name');
            $table->integer('sort_order')->default(0);
        });
        Schema::create('products', function ($table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('name');
            $table->string('code');
            $table->text('content')->nullable();
            $table->decimal('list_price', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->integer('rating_total')->default(0);
            $table->unsignedInteger('rating_count')->default(0);
        });
        Schema::create('product_images', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('path')->default('');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(true);
        });
        Schema::create('product_variants', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku')->unique();
            $table->string('color_name')->default('');
            $table->string('size_name')->default('');
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedInteger('min_stock')->default(5);
            $table->string('status', 20)->default('active');
        });
        Schema::create('order_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
        });
        Schema::create('stock_receipt_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id')->nullable();
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('sku')->default('');
            $table->unsignedInteger('qty')->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
        });
    }
}