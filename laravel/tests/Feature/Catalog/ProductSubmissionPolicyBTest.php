<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Cart\CartActionResult;
use App\Services\CartSessionService;
use App\Services\Catalog\ProductSalePriceService;
use App\Services\Catalog\ProductSubmissionService;
use App\Services\Catalog\UnifiedProductPricingService;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\Catalog\ProductSubmissionGate;
use App\Support\Catalog\ProductSubmissionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

/**
 * Policy B — bán bằng giá hiệu lực (list_price) khi có đề xuất pending_approval.
 */
class ProductSubmissionPolicyBTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootstrapWorkflowSchema();
    }

    public function test_phase_10b_fixture_pending_approval_keeps_effective_list_price_for_pricing(): void
    {
        $product = $this->seedPublishedWithApprovedPrice(450000);

        app(ProductSalePriceService::class)->applyAdminPriceInput($product, 500000, 0, 1);
        $product->refresh();

        $this->assertSame(ProductSalePriceStatus::PENDING_APPROVAL, $product->sale_price_status);
        $this->assertSame(450000.0, (float) $product->list_price);
        $this->assertSame(500000.0, (float) $product->pending_list_price);

        $quote = app(UnifiedProductPricingService::class)->quote($product, null);
        $this->assertSame(450000.0, $quote['final_unit_price']);
    }

    public function test_policy_b_pending_approval_with_effective_list_is_sellable(): void
    {
        $product = $this->seedPublishedWithApprovedPrice(450000);
        app(ProductSalePriceService::class)->applyAdminPriceInput($product, 500000, 0, 1);
        $product->refresh();

        $this->assertTrue($product->isSellable());
        $this->assertContains($product->id, Product::query()->sellable()->pluck('id')->all());
    }

    public function test_policy_b_pending_approval_without_effective_list_not_sellable(): void
    {
        $id = $this->insertProductRow(0, 0, ProductSalePriceStatus::PENDING_APPROVAL, 400000, 0);
        $product = Product::query()->findOrFail($id);

        $this->assertFalse($product->isSellable());
    }

    public function test_policy_b_cart_uses_effective_price_not_pending(): void
    {
        $product = $this->seedPublishedWithApprovedPrice(450000);
        app(ProductSalePriceService::class)->applyAdminPriceInput($product, 500000, 0, 1);
        $product->refresh();

        config(['product_submission.gate_enabled' => true]);
        $cart = app(CartSessionService::class);
        $result = $cart->add(Session::driver(), (int) $product->id, 1, 'M', 'Đen');
        $this->assertTrue($result->ok);
        $lines = $result->cart;
        $first = $lines[array_key_first($lines)];
        $this->assertSame(450000.0, (float) ($first['price'] ?? 0));
    }

    public function test_policy_b_gate_on_lists_published_with_pending_price_change(): void
    {
        $product = $this->seedPublishedWithApprovedPrice(450000);
        app(ProductSalePriceService::class)->applyAdminPriceInput($product, 500000, 0, 1);
        $product->refresh();

        config(['product_submission.gate_enabled' => true]);
        $ids = ProductSubmissionGate::listingQuery()->pluck('id')->all();
        $this->assertContains($product->id, $ids);
    }

    public function test_after_approve_new_price_becomes_effective(): void
    {
        $product = $this->seedPublishedWithApprovedPrice(450000);
        app(ProductSalePriceService::class)->applyAdminPriceInput($product, 500000, 0, 1);
        app(ProductSalePriceService::class)->approve($product->fresh(), 1);
        $product->refresh();

        $this->assertSame(ProductSalePriceStatus::APPROVED, $product->sale_price_status);
        $this->assertSame(500000.0, (float) $product->list_price);
        $quote = app(UnifiedProductPricingService::class)->quote($product, null);
        $this->assertSame(500000.0, $quote['final_unit_price']);
    }

    public function test_after_reject_keeps_old_effective_price(): void
    {
        $product = $this->seedPublishedWithApprovedPrice(450000);
        app(ProductSalePriceService::class)->applyAdminPriceInput($product, 500000, 0, 1);
        app(ProductSalePriceService::class)->reject($product->fresh(), 1, 'no');
        $product->refresh();

        $this->assertSame(ProductSalePriceStatus::APPROVED, $product->sale_price_status);
        $this->assertSame(450000.0, (float) $product->list_price);
        $this->assertTrue($product->isSellable());
    }

    private function seedPublishedWithApprovedPrice(float $list): Product
    {
        $id = $this->insertProductRow($list, 0, ProductSalePriceStatus::APPROVED, null, null, ProductSubmissionStatus::PUBLISHED);
        DB::table('product_variants')->where('product_id', $id)->update(['stock' => 5, 'cost_price' => 100000]);

        return Product::query()->findOrFail($id);
    }

    private function insertProductRow(
        float $list,
        float $disc,
        string $saleStatus,
        ?float $pendingList,
        ?float $pendingDisc,
        string $submission = ProductSubmissionStatus::DRAFT
    ): int {
        DB::table('categories')->insertOrIgnore(['id' => 5, 'parent_id' => 1, 'name' => 'PB', 'sort_order' => 0]);
        $id = (int) DB::table('products')->insertGetId([
            'category_id' => 5,
            'name' => 'PB ' . bin2hex(random_bytes(2)),
            'code' => 'PB' . bin2hex(random_bytes(2)),
            'content' => '',
            'list_price' => $list,
            'discount_amount' => $disc,
            'status' => Product::STATUS_ACTIVE,
            'sale_price_status' => $saleStatus,
            'pending_list_price' => $pendingList,
            'pending_discount_amount' => $pendingDisc,
            'submission_status' => $submission,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);
        DB::table('product_variants')->insert([
            'product_id' => $id,
            'sku' => 'PB-' . $id,
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => 0,
            'sale_price' => 0,
            'stock' => 3,
            'status' => 'active',
        ]);

        return $id;
    }

    private function bootstrapWorkflowSchema(): void
    {
        Schema::dropAllTables();
        Schema::create('categories', function ($table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->default(1);
            $table->string('name');
            $table->integer('sort_order')->default(0);
        });
        DB::table('categories')->insert(['id' => 5, 'parent_id' => 1, 'name' => 'Cat', 'sort_order' => 0]);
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
            $table->string('sku');
            $table->string('color_name')->default('');
            $table->string('size_name')->default('');
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->unsignedInteger('stock')->default(0);
            $table->string('status', 20)->default('active');
        });
        Schema::create('product_images', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('path')->default('');
            $table->boolean('is_primary')->default(true);
        });
        Schema::create('order_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
        });
        Schema::create('admins', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->unsignedTinyInteger('level')->default(0);
        });
        foreach ([
            '2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php',
            '2026_11_28_160000_add_sale_price_to_product_variants.php',
            '2026_11_28_180000_add_product_submission_workflow.php',
        ] as $file) {
            $migration = require database_path('migrations/' . $file);
            $migration->up();
        }
    }
}