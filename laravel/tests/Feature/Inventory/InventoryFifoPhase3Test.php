<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryCostLayer;
use App\Models\OrderItemCostAllocation;
use App\Models\Product;
use App\Services\Inventory\FifoInventoryService;
use App\Services\InventoryService;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class InventoryFifoPhase3Test extends TestCase
{
    private FifoInventoryService $fifo;

    private InventoryService $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootstrapSchema();
        $p5 = require database_path('migrations/2026_11_27_200000_add_fifo_inventory_cost_layers.php');
        $p5->up();
        $p51 = require database_path('migrations/2026_11_27_210000_fifo_hardening_phase_5_1.php');
        $p51->up();
        $this->fifo = app(FifoInventoryService::class);
        $this->inventory = app(InventoryService::class);
    }

    public function test_valid_receipt_increases_stock_and_writes_movement(): void
    {
        $variantId = $this->seedVariant(2, 150000);
        $itemId = $this->seedReceiptItem($variantId, 3, 150000);

        $result = $this->inventory->receiveStock($variantId, 3, 150000, 450000, 1, 'PN-P3', 1, time(), 0, $itemId);

        $this->assertTrue($result['ok']);
        $this->assertSame(5, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
        $this->assertSame(1, DB::table('stock_movements')->where('variant_id', $variantId)->where('movement_type', 'in')->count());
        $this->assertSame(3, $this->fifo->sumRemainingQty($variantId));
        $this->assertEquals(150000, (float) DB::table('product_variants')->where('id', $variantId)->value('cost_price'));
    }

    public function test_receipt_does_not_overwrite_original_cost_price(): void
    {
        $variantId = $this->seedVariant(1, 150000);
        $itemId = $this->seedReceiptItem($variantId, 2, 999000);

        $this->inventory->receiveStock($variantId, 2, 999000, 1998000, 1, 'PN-COST', 1, time(), 0, $itemId);

        $this->assertEquals(150000, (float) DB::table('product_variants')->where('id', $variantId)->value('cost_price'));
        $this->assertEquals(999000, (float) InventoryCostLayer::query()->where('stock_receipt_item_id', $itemId)->value('unit_cost'));
    }

    public function test_valid_issue_decreases_stock(): void
    {
        $variantId = $this->seedVariant(6, 100000);
        $this->createReceiptLayer($variantId, 6, 100000, 11);

        $result = $this->inventory->deductForOrder($variantId, 2, 50, 1);

        $this->assertTrue($result['ok']);
        $this->assertSame(4, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
        $this->assertSame(1, DB::table('stock_movements')->where('variant_id', $variantId)->where('movement_type', 'out')->count());
    }

    public function test_issue_over_stock_is_blocked(): void
    {
        $variantId = $this->seedVariant(2, 100000);
        $result = $this->inventory->deductForOrder($variantId, 3, 51, 1);

        $this->assertFalse($result['ok']);
        $this->assertSame(2, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
        $this->assertSame(0, DB::table('stock_movements')->where('variant_id', $variantId)->count());
    }

    public function test_negative_stock_adjust_is_blocked(): void
    {
        $variantId = $this->seedVariant(4, 100000);
        $this->createReceiptLayer($variantId, 4, 100000, 12);

        $result = $this->inventory->adjustStock($variantId, -1, 'Thu am', 1);

        $this->assertFalse($result['ok']);
        $this->assertSame(4, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
    }

    public function test_fifo_consumes_oldest_layer_first(): void
    {
        $variantId = $this->seedVariant(0, 100000);
        $old = $this->createReceiptLayer($variantId, 5, 100000, 21);
        $new = $this->createReceiptLayer($variantId, 5, 200000, 22);
        $orderItemId = $this->seedOrderItem($variantId, 3);

        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 3);

        $this->assertSame(2, (int) InventoryCostLayer::query()->where('id', $old)->value('qty_remaining'));
        $this->assertSame(5, (int) InventoryCostLayer::query()->where('id', $new)->value('qty_remaining'));
    }

    public function test_fifo_allocates_across_multiple_layers(): void
    {
        $variantId = $this->seedVariant(0, 100000);
        $this->createReceiptLayer($variantId, 4, 100000, 31);
        $this->createReceiptLayer($variantId, 4, 250000, 32);
        $orderItemId = $this->seedOrderItem($variantId, 6);

        $result = $this->fifo->allocateForOrderItem($orderItemId, $variantId, 6);

        $this->assertSame(2, OrderItemCostAllocation::query()->where('order_item_id', $orderItemId)->count());
        $this->assertEquals(900000.0, $result['total_cost']);
        $this->assertNotEquals(1000000.0, $result['total_cost']);
    }

    public function test_fifo_cannot_allocate_beyond_layer_remaining(): void
    {
        $variantId = $this->seedVariant(0, 100000);
        $this->createReceiptLayer($variantId, 2, 100000, 41);
        $orderItemId = $this->seedOrderItem($variantId, 3);

        $this->expectException(RuntimeException::class);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 3);
    }

    public function test_retry_allocate_does_not_duplicate_allocations(): void
    {
        $variantId = $this->seedVariant(0, 100000);
        $layerId = $this->createReceiptLayer($variantId, 8, 100000, 51);
        $orderItemId = $this->seedOrderItem($variantId, 3);

        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 3);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 3);

        $this->assertSame(1, OrderItemCostAllocation::query()->where('order_item_id', $orderItemId)->count());
        $this->assertSame(5, (int) InventoryCostLayer::query()->where('id', $layerId)->value('qty_remaining'));
    }

    public function test_allocate_failure_rolls_back_partial_fifo_rows(): void
    {
        $variantId = $this->seedVariant(0, 100000);
        $this->createReceiptLayer($variantId, 2, 100000, 61);

        try {
            DB::transaction(function () use ($variantId) {
                $orderItemId = $this->seedOrderItem($variantId, 5);
                $this->fifo->allocateForOrderItem($orderItemId, $variantId, 5);
            });
            $this->fail('Expected exception');
        } catch (RuntimeException) {
        }

        $this->assertSame(2, $this->fifo->sumRemainingQty($variantId));
        $this->assertSame(0, OrderItemCostAllocation::query()->count());
    }

    public function test_cancel_restore_does_not_run_twice(): void
    {
        $variantId = $this->seedVariant(8, 100000);
        $layerId = $this->createReceiptLayer($variantId, 8, 100000, 71);
        $orderItemId = $this->seedOrderItem($variantId, 3);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 3);
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => 5]);

        $this->fifo->restoreForOrderItem($orderItemId);
        $stockAfterFirst = (int) DB::table('product_variants')->where('id', $variantId)->value('stock');
        $remainingAfterFirst = (int) InventoryCostLayer::query()->where('id', $layerId)->value('qty_remaining');
        $movementsAfterFirst = DB::table('stock_movements')->where('variant_id', $variantId)->count();

        $this->fifo->restoreForOrderItem($orderItemId);

        $this->assertSame(8, $stockAfterFirst);
        $this->assertSame(8, $remainingAfterFirst);
        $this->assertSame($stockAfterFirst, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
        $this->assertSame($remainingAfterFirst, (int) InventoryCostLayer::query()->where('id', $layerId)->value('qty_remaining'));
        $this->assertSame($movementsAfterFirst, DB::table('stock_movements')->where('variant_id', $variantId)->count());
    }

    public function test_adjust_writes_stock_movement(): void
    {
        $variantId = $this->seedVariant(5, 100000);
        $this->createReceiptLayer($variantId, 5, 100000, 81);

        $result = $this->inventory->adjustStock($variantId, 7, 'Kiem ke Phase 3', 1);

        $this->assertTrue($result['ok']);
        $movement = DB::table('stock_movements')->where('variant_id', $variantId)->where('movement_type', 'adjust')->first();
        $this->assertNotNull($movement);
        $this->assertSame(2, (int) $movement->qty_change);
        $this->assertSame(7, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
        $this->assertSame(7, $this->fifo->sumRemainingQty($variantId));
    }

    private function createReceiptLayer(int $variantId, int $qty, float $unitCost, int $fakeItemId): int
    {
        $productId = (int) DB::table('product_variants')->where('id', $variantId)->value('product_id');

        return (int) $this->fifo->createLayerFromReceipt($productId, $variantId, $fakeItemId, $qty, $unitCost)->id;
    }

    private function seedReceiptItem(int $variantId, int $qty, float $unitCost): int
    {
        return (int) DB::table('stock_receipt_items')->insertGetId([
            'receipt_id' => 1,
            'variant_id' => $variantId,
            'product_id' => DB::table('product_variants')->where('id', $variantId)->value('product_id'),
            'sku' => 'SKU-R',
            'qty' => $qty,
            'unit_cost' => $unitCost,
            'line_total' => $unitCost * $qty,
        ]);
    }

    private function seedOrderItem(int $variantId, int $qty): int
    {
        $productId = (int) DB::table('product_variants')->where('id', $variantId)->value('product_id');
        $orderId = DB::table('orders')->insertGetId([
            'customer_name' => 'Test',
            'customer_email' => 't@test.local',
            'customer_phone' => '0900000000',
            'shipping_address' => 'Addr',
            'subtotal' => 1000000,
            'discount_amount' => 0,
            'shipping_fee' => 0,
            'total' => 1000000,
            'status' => 'new',
        ]);

        return (int) DB::table('order_items')->insertGetId([
            'order_id' => $orderId,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'product_name' => 'P',
            'sku' => 'SKU',
            'qty' => $qty,
            'unit_price' => 1000000,
            'line_subtotal' => 1000000 * $qty,
            'cost_price' => 0,
        ]);
    }

    private function seedVariant(int $stock, float $cost): int
    {
        DB::table('categories')->insertOrIgnore(['id' => 1, 'parent_id' => 0, 'name' => 'C', 'sort_order' => 0]);
        $productId = DB::table('products')->insertGetId([
            'category_id' => 1,
            'name' => 'P3 product',
            'code' => 'P3' . bin2hex(random_bytes(2)),
            'content' => '',
            'list_price' => 1000000,
            'discount_amount' => 0,
            'status' => Product::STATUS_ACTIVE,
            'sale_price_status' => ProductSalePriceStatus::APPROVED,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);

        return (int) DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'sku' => 'P3-' . bin2hex(random_bytes(2)),
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => $cost,
            'stock' => $stock,
            'min_stock' => 5,
            'status' => 'active',
        ]);
    }

    private function bootstrapSchema(): void
    {
        Schema::dropAllTables();
        Schema::create('categories', function ($table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->default(0);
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
            $table->string('sale_price_status', 32)->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->integer('rating_total')->default(0);
            $table->unsignedInteger('rating_count')->default(0);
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
        Schema::create('stock_receipts', function ($table) {
            $table->id();
            $table->string('receipt_code')->default('PN');
            $table->string('status', 20)->default('confirmed');
        });
        Schema::create('stock_receipt_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('sku')->default('');
            $table->unsignedInteger('qty')->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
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
        Schema::create('orders', function ($table) {
            $table->id();
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('customer_phone');
            $table->text('shipping_address');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('shipping_fee', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->string('status', 20)->default('new');
        });
        Schema::create('order_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('product_name')->default('');
            $table->string('sku')->default('');
            $table->unsignedInteger('qty')->default(0);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('line_subtotal', 15, 2)->default(0);
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }
}
