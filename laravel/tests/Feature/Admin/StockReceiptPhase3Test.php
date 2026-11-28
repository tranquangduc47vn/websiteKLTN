<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 3 — quick product + margin warning + snapshot (SQLite + Phase 2 migration).
 */
class StockReceiptPhase3Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->bootstrapSchema();
        $migration = require database_path('migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php');
        $migration->up();
    }

    public function test_quick_product_without_sale_price_and_receipt_snapshot(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $this->actingAs($admin, 'admin');

        $json = $this->postJson('/admin/stock-receipts/quick_product', [
            'name' => 'SP nhanh',
            'catalog_id' => 10,
            'sku' => 'QP-' . Str::upper(Str::random(5)),
            'color' => 'Đen',
            'size' => 'M',
        ])->assertOk()->json();

        $this->assertTrue($json['ok']);
        $variantId = (int) $json['variant']['id'];
        $product = Product::query()->find($json['variant']['product_id']);
        $this->assertNotNull($product);
        $this->assertSame(ProductSalePriceStatus::PENDING_SETUP, $product->sale_price_status);
        $this->assertEquals(0.0, $product->finalPrice());

        ProductVariant::query()->where('id', $variantId)->update(['cost_price' => 150000]);

        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$variantId],
            'qty' => [2],
            'unit_cost' => [150000],
            'unit_cost_basis' => [150000],
        ])->assertRedirect();

        $item = DB::table('stock_receipt_items')->orderByDesc('id')->first();
        $this->assertNull($item->sale_price_at_import);
        $this->assertSame(ProductSalePriceStatus::PENDING_SETUP, $item->sale_price_status_at_import);
        $this->assertSame(0, (int) $item->import_margin_warning);
    }

    public function test_margin_warning_requires_confirmation(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $variant = $this->seedVariant(700000, ProductSalePriceStatus::APPROVED);

        $this->actingAs($admin, 'admin');
        ProductVariant::query()->where('id', $variant->id)->update(['cost_price' => 800000]);

        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$variant->id],
            'qty' => [1],
            'unit_cost' => [800000],
            'unit_cost_basis' => [800000],
        ])->assertSessionHas('message_fail');

        $warnings = $this->postJson('/admin/stock-receipts/preview_margin', [
            'variant_id' => [$variant->id],
            'qty' => [1],
            'unit_cost' => [800000],
            'unit_cost_basis' => [800000],
        ])->assertOk()->json('warnings');
        $this->assertCount(1, $warnings);
        $this->assertEquals(100000, (float) $warnings[0]['diff']);

        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$variant->id],
            'qty' => [1],
            'unit_cost' => [800000],
            'unit_cost_basis' => [800000],
            'margin_confirm' => [$variant->id],
            'margin_confirm_basis' => [$variant->id => 700000],
        ])->assertSessionHas('message_success');

        $item = DB::table('stock_receipt_items')->orderByDesc('id')->first();
        $this->assertEquals(700000, (float) $item->sale_price_at_import);
        $this->assertSame(1, (int) $item->import_margin_warning);
        $this->assertNotNull($item->warning_confirmed_at);
        $this->assertEquals(800000, (float) $item->unit_cost);
        $this->assertEquals(700000, (float) Product::query()->find($variant->product_id)->list_price);
    }

    public function test_snapshot_not_updated_when_sale_price_changes_later(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $variant = $this->seedVariant(500000, ProductSalePriceStatus::APPROVED, 400000);

        $this->actingAs($admin, 'admin');
        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$variant->id],
            'qty' => [1],
            'unit_cost' => [400000],
            'unit_cost_basis' => [400000],
        ])->assertSessionHas('message_success');

        $itemId = (int) DB::table('stock_receipt_items')->orderByDesc('id')->value('id');
        Product::query()->where('id', $variant->product_id)->update(['list_price' => 900000]);

        $item = DB::table('stock_receipt_items')->where('id', $itemId)->first();
        $this->assertEquals(500000, (float) $item->sale_price_at_import);
    }

    public function test_stale_margin_confirmation_rejected_if_price_drops(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $variant = $this->seedVariant(700000, ProductSalePriceStatus::APPROVED);

        $this->actingAs($admin, 'admin');
        Product::query()->where('id', $variant->product_id)->update(['list_price' => 600000]);
        ProductVariant::query()->where('id', $variant->id)->update(['cost_price' => 750000]);

        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$variant->id],
            'qty' => [1],
            'unit_cost' => [750000],
            'unit_cost_basis' => [750000],
            'margin_confirm' => [$variant->id],
            'margin_confirm_basis' => [$variant->id => 700000],
        ])->assertSessionHas('message_fail');
    }

    public function test_client_unit_cost_cannot_override_variant_cost(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $variant = $this->seedVariant(320000, ProductSalePriceStatus::APPROVED, 320000);

        $this->actingAs($admin, 'admin');
        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$variant->id],
            'qty' => [2],
            'unit_cost' => [999999],
            'unit_cost_basis' => [320000],
        ])->assertSessionHas('message_success');

        $item = DB::table('stock_receipt_items')->orderByDesc('id')->first();
        $this->assertEquals(320000, (float) $item->unit_cost);
    }

    public function test_pending_approval_sale_price_not_used_in_snapshot(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $variant = $this->seedVariant(500000, ProductSalePriceStatus::PENDING_APPROVAL, 600000);

        $this->actingAs($admin, 'admin');
        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$variant->id],
            'qty' => [1],
            'unit_cost' => [600000],
            'unit_cost_basis' => [600000],
        ])->assertSessionHas('message_success');

        $item = DB::table('stock_receipt_items')->orderByDesc('id')->first();
        $this->assertNull($item->sale_price_at_import);
        $this->assertSame(ProductSalePriceStatus::PENDING_APPROVAL, $item->sale_price_status_at_import);
        $this->assertSame(0, (int) $item->import_margin_warning);
    }

    public function test_import_equal_to_sale_no_warning(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $variant = $this->seedVariant(500000, ProductSalePriceStatus::APPROVED, 500000);

        $this->actingAs($admin, 'admin');
        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$variant->id],
            'qty' => [2],
            'unit_cost' => [500000],
            'unit_cost_basis' => [500000],
        ])->assertSessionHas('message_success');

        $item = DB::table('stock_receipt_items')->orderByDesc('id')->first();
        $this->assertEquals(500000, (float) $item->sale_price_at_import);
        $this->assertSame(0, (int) $item->import_margin_warning);
    }

    public function test_multiple_variants_in_one_receipt(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $low = $this->seedVariant(400000, ProductSalePriceStatus::APPROVED, 200000);
        $high = $this->seedVariant(900000, ProductSalePriceStatus::APPROVED, 950000);

        $this->actingAs($admin, 'admin');
        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$low->id, $high->id],
            'qty' => [1, 1],
            'unit_cost' => [200000, 950000],
            'unit_cost_basis' => [200000, 950000],
            'margin_confirm' => [$high->id],
            'margin_confirm_basis' => [$high->id => 900000],
        ])->assertSessionHas('message_success');

        $rows = DB::table('stock_receipt_items')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(0, (int) $rows[0]->import_margin_warning);
        $this->assertSame(1, (int) $rows[1]->import_margin_warning);
    }

    public function test_import_below_sale_no_warning(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $variant = $this->seedVariant(600000, ProductSalePriceStatus::APPROVED, 250000);

        $this->actingAs($admin, 'admin');
        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$variant->id],
            'qty' => [3],
            'unit_cost' => [250000],
            'unit_cost_basis' => [250000],
        ])->assertSessionHas('message_success');

        $item = DB::table('stock_receipt_items')->orderByDesc('id')->first();
        $this->assertEquals(600000, (float) $item->sale_price_at_import);
        $this->assertSame(0, (int) $item->import_margin_warning);
    }

    public function test_multi_variant_receipt_rolls_back_on_second_stock_failure(): void
    {
        $admin = $this->seedAdmin();
        $supplier = $this->seedSupplier();
        $first = $this->seedVariant(400000, ProductSalePriceStatus::APPROVED, 150000);
        $second = $this->seedVariant(300000, ProductSalePriceStatus::APPROVED, 120000);

        $inventory = \Mockery::mock(\App\Services\InventoryService::class);
        $inventory->shouldReceive('receiveStock')
            ->once()
            ->andReturn(['ok' => true, 'product_id' => (int) $first->product_id, 'line_amount' => 150000.0]);
        $inventory->shouldReceive('receiveStock')
            ->once()
            ->andReturn(['ok' => false, 'message' => 'Mô phỏng lỗi tồn kho dòng 2.']);
        $inventory->shouldReceive('syncProductQuantityCache')->never();
        $this->app->instance(\App\Services\InventoryService::class, $inventory);

        $this->actingAs($admin, 'admin');
        $this->post('/admin/stock-receipts/add', [
            'supplier_id' => $supplier->id,
            'variant_id' => [$first->id, $second->id],
            'qty' => [1, 1],
            'unit_cost' => [150000, 120000],
            'unit_cost_basis' => [150000, 120000],
        ])->assertSessionHas('message_fail');

        $this->assertSame(0, DB::table('stock_receipts')->count());
        $this->assertSame(0, DB::table('stock_receipt_items')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(0, (int) DB::table('product_variants')->where('id', $first->id)->value('stock'));
        $this->assertSame(0, (int) DB::table('product_variants')->where('id', $second->id)->value('stock'));
    }

    public function test_margin_basis_rejects_stale_server_side(): void
    {
        $validator = app(\App\Services\StockReceipt\StockReceiptMarginValidator::class);
        $variant = $this->seedVariant(500000, ProductSalePriceStatus::APPROVED, 480000);
        Product::query()->where('id', $variant->product_id)->update(['list_price' => 450000]);

        $this->expectException(\RuntimeException::class);
        $lines = [['variant_id' => $variant->id, 'unit_cost' => 480000, 'qty' => 1]];
        $validator->assertConfirmationsOrFail($lines, [(int) $variant->id], [(int) $variant->id => 500000.0]);
    }

    public function test_quick_product_auto_select_field_shape(): void
    {
        $admin = $this->seedAdmin();
        $this->actingAs($admin, 'admin');

        $json = $this->postJson('/admin/stock-receipts/quick_product', [
            'name' => 'Chọn nhanh',
            'catalog_id' => 10,
            'sku' => 'QP-' . Str::upper(Str::random(5)),
        ])->assertOk()->json();

        $this->assertArrayHasKey('variant', $json);
        $this->assertArrayHasKey('id', $json['variant']);
        $this->assertArrayHasKey('product_name', $json['variant']);
    }

    private function bootstrapSchema(): void
    {
        Schema::dropAllTables();
        Schema::create('admins', function ($table) {
            $table->id();
            $table->string('name')->default('Admin');
            $table->unsignedTinyInteger('level')->default(0);
        });
        Schema::create('categories', function ($table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->default(1);
            $table->string('name');
            $table->integer('sort_order')->default(0);
        });
        DB::table('categories')->insert([
            ['id' => 10, 'parent_id' => 1, 'name' => 'Test cat', 'sort_order' => 0],
        ]);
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
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('product_images', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('path');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('suppliers', function ($table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->string('status', 20)->default('active');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('stock_receipts', function ($table) {
            $table->id();
            $table->string('receipt_code');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('status', 20);
            $table->text('note')->nullable();
            $table->unsignedInteger('total_qty')->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->date('receipt_date')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('stock_receipt_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('variant_id');
            $table->string('sku');
            $table->string('color_name')->default('');
            $table->string('size_name')->default('');
            $table->unsignedInteger('qty')->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->string('note')->default('');
        });
        Schema::create('order_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
        });
        Schema::create('stock_movements', function ($table) {
            $table->id();
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('color_name')->default('');
            $table->string('size_name')->default('');
            $table->string('movement_type', 20);
            $table->integer('qty_change');
            $table->integer('before_qty')->default(0);
            $table->integer('after_qty')->default(0);
            $table->string('reference_type', 32)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note')->default('');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('created_at')->nullable();
        });
    }

    private function seedAdmin(): Admin
    {
        $id = DB::table('admins')->insertGetId([
            'name' => 'Phase3 Admin',
            'level' => Admin::ROLE_ADMIN,
        ]);

        return Admin::query()->findOrFail($id);
    }

    private function seedSupplier(): Supplier
    {
        return Supplier::query()->create([
            'code' => 'SUP-' . Str::upper(Str::random(4)),
            'name' => 'NCC Test',
            'status' => 'active',
        ]);
    }

    private function seedVariant(float $listPrice, string $saleStatus, float $costPrice = 0): object
    {
        $productId = DB::table('products')->insertGetId([
            'category_id' => 10,
            'name' => 'Variant parent',
            'code' => 'VX' . Str::random(4),
            'content' => '',
            'list_price' => $listPrice,
            'discount_amount' => 0,
            'status' => 'active',
            'sale_price_status' => $saleStatus,
            'sold_count' => 0,
            'view_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'sku' => 'VAR-' . Str::upper(Str::random(5)),
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => $costPrice > 0 ? $costPrice : $listPrice,
            'stock' => 0,
            'min_stock' => 5,
            'status' => 'active',
        ]);

        return (object) ['id' => $variantId, 'product_id' => $productId];
    }
}