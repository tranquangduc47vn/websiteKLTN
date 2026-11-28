<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductSalePriceHistory;
use App\Services\Catalog\ProductSalePriceService;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductSalePriceApprovalTest extends TestCase
{
    private ProductSalePriceService $prices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootstrapSchema();
        $migration = require database_path('migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php');
        $migration->up();
        $this->prices = app(ProductSalePriceService::class);
    }

    public function test_new_product_with_price_goes_pending_not_auto_approved(): void
    {
        $product = $this->createProduct();
        $this->prices->applyAdminPriceInput($product, 500000, 50000, 1);
        $product->refresh();

        $this->assertSame(ProductSalePriceStatus::PENDING_APPROVAL, $product->sale_price_status);
        $this->assertEquals(0.0, $product->finalPrice());
        $this->assertEquals(500000.0, (float) $product->pending_list_price);
    }

    public function test_approve_applies_price_and_records_history(): void
    {
        $product = $this->createProduct();
        $this->prices->applyAdminPriceInput($product, 600000, 0, 1);
        $result = $this->prices->approve($product->fresh(), 1);
        $product->refresh();

        $this->assertTrue($result['ok']);
        $this->assertSame(ProductSalePriceStatus::APPROVED, $product->sale_price_status);
        $this->assertEquals(600000.0, $product->finalPrice());
        $this->assertNull($product->pending_list_price);
        $this->assertSame(1, DB::table('product_sale_price_history')->where('event_type', ProductSalePriceHistory::EVENT_APPROVED)->count());
    }

    public function test_reject_price_keeps_old_effective_price(): void
    {
        $product = $this->createProduct();
        $this->prices->applyAdminPriceInput($product, 500000, 0, 1);
        $this->prices->approve($product->fresh(), 1);

        $this->prices->applyAdminPriceInput($product->fresh(), 800000, 0, 1);
        $this->prices->reject($product->fresh(), 1);
        $product->refresh();

        $this->assertSame(ProductSalePriceStatus::APPROVED, $product->sale_price_status);
        $this->assertEquals(500000.0, $product->finalPrice());
        $this->assertNull($product->pending_list_price);
    }

    public function test_cannot_approve_zero_price(): void
    {
        $product = $this->createProduct();
        $product->update([
            'pending_list_price' => 100000,
            'pending_discount_amount' => 100000,
            'sale_price_status' => ProductSalePriceStatus::PENDING_APPROVAL,
        ]);

        $result = $this->prices->approve($product->fresh(), 1);
        $this->assertFalse($result['ok']);
    }

    public function test_pending_change_does_not_replace_list_price_until_approved(): void
    {
        $product = $this->createProduct();
        $this->prices->applyAdminPriceInput($product, 400000, 0, 1);
        $this->prices->approve($product->fresh(), 1);

        $this->prices->applyAdminPriceInput($product->fresh(), 900000, 0, 1);
        $product->refresh();

        $this->assertSame(ProductSalePriceStatus::PENDING_APPROVAL, $product->sale_price_status);
        $this->assertEquals(400000.0, $product->finalPrice());
        $this->assertEquals(900000.0, (float) $product->pending_list_price);
    }

    private function createProduct(): Product
    {
        DB::table('categories')->insert(['id' => 5, 'parent_id' => 1, 'name' => 'Cat', 'sort_order' => 0]);
        $id = DB::table('products')->insertGetId([
            'category_id' => 5,
            'name' => 'SP test',
            'code' => 'T' . bin2hex(random_bytes(3)),
            'content' => '',
            'list_price' => 0,
            'discount_amount' => 0,
            'status' => Product::STATUS_ACTIVE,
            'sale_price_status' => ProductSalePriceStatus::PENDING_SETUP,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);

        return Product::query()->findOrFail($id);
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
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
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