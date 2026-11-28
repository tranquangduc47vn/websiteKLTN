<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryCostLayer;
use App\Models\OrderItem;
use App\Models\OrderItemCostAllocation;
use App\Models\Product;
use App\Services\Inventory\FifoInventoryService;
use App\Services\InventoryService;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\Inventory\FifoLayerSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class FifoInventoryTest extends TestCase
{
    private FifoInventoryService $fifo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootstrapSchema();
        if (! Schema::hasTable('order_items')) {
            Schema::create('order_items', function ($table) {
                $table->id();
                $table->unsignedBigInteger('product_id');
            });
        }
        $p2 = require database_path('migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php');
        $p2->up();
        if (! Schema::hasTable('orders')) {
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
        }
        Schema::dropIfExists('order_items');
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
        $p5 = require database_path('migrations/2026_11_27_200000_add_fifo_inventory_cost_layers.php');
        $p5->up();
        $p51 = require database_path('migrations/2026_11_27_210000_fifo_hardening_phase_5_1.php');
        $p51->up();
        Schema::table('order_items', function ($table) {
            if (! Schema::hasColumn('order_items', 'created_at')) {
                $table->dateTime('created_at')->nullable();
            }
            if (! Schema::hasColumn('order_items', 'updated_at')) {
                $table->dateTime('updated_at')->nullable();
            }
        });
        $this->fifo = app(FifoInventoryService::class);
    }

    public function test_example_multi_layer_allocation_matches_fifo_math(): void
    {
        $variantId = $this->seedVariantWithStock(0);
        $layer1 = $this->createReceiptLayer($variantId, 10, 500000, 101);
        $layer2 = $this->createReceiptLayer($variantId, 15, 600000, 102);
        $this->createReceiptLayer($variantId, 20, 700000, 103);

        $orderItemId = $this->seedOrderItem($variantId, 12);
        $result = $this->fifo->allocateForOrderItem($orderItemId, $variantId, 12);

        $this->assertEquals(6200000.0, $result['total_cost']);
        $this->assertEquals(2, OrderItemCostAllocation::query()->where('order_item_id', $orderItemId)->count());
        $item = OrderItem::query()->find($orderItemId);
        $this->assertEquals(6200000.0, (float) $item->fifo_cost_total);
        $this->assertSame(FifoLayerSource::COST_METHOD_FIFO, $item->cost_method);

        $this->assertSame(0, (int) InventoryCostLayer::query()->where('id', $layer1)->value('qty_remaining'));
        $this->assertSame(13, (int) InventoryCostLayer::query()->where('id', $layer2)->value('qty_remaining'));
    }

    public function test_single_layer_sale(): void
    {
        $variantId = $this->seedVariantWithStock(0);
        $layerId = $this->createReceiptLayer($variantId, 5, 100000, 201);
        $orderItemId = $this->seedOrderItem($variantId, 3);
        $result = $this->fifo->allocateForOrderItem($orderItemId, $variantId, 3);
        $this->assertEquals(300000.0, $result['total_cost']);
        $this->assertSame(2, (int) InventoryCostLayer::query()->where('id', $layerId)->value('qty_remaining'));
    }

    public function test_restore_after_cancel_returns_layer_qty(): void
    {
        $variantId = $this->seedVariantWithStock(8);
        $layerId = $this->createReceiptLayer($variantId, 8, 200000, 301);
        $orderItemId = $this->seedOrderItem($variantId, 5);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 5);
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => 3]);
        $this->assertSame(3, (int) InventoryCostLayer::query()->where('id', $layerId)->value('qty_remaining'));

        $this->fifo->restoreForOrderItem($orderItemId);
        $this->assertSame(8, (int) InventoryCostLayer::query()->where('id', $layerId)->value('qty_remaining'));
        $this->assertSame(0, OrderItemCostAllocation::query()->where('order_item_id', $orderItemId)->count());
    }

    public function test_cannot_allocate_more_than_layers(): void
    {
        $variantId = $this->seedVariantWithStock(0);
        $this->createReceiptLayer($variantId, 3, 100000, 401);
        $orderItemId = $this->seedOrderItem($variantId, 5);
        $this->expectException(RuntimeException::class);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 5);
    }

    public function test_receive_stock_creates_fifo_layer(): void
    {
        $variantId = $this->seedVariantWithStock(0);
        $itemId = DB::table('stock_receipt_items')->insertGetId([
            'receipt_id' => 1,
            'variant_id' => $variantId,
            'product_id' => DB::table('product_variants')->where('id', $variantId)->value('product_id'),
            'sku' => 'SKU-R',
            'qty' => 4,
            'unit_cost' => 250000,
            'line_total' => 1000000,
        ]);

        /** @var InventoryService $inventory */
        $inventory = app(InventoryService::class);
        $inventory->receiveStock($variantId, 4, 250000, 1000000, 1, 'PN-TEST', 1, time(), 0, $itemId);

        $this->assertSame(4, $this->fifo->sumRemainingQty($variantId));
        $layer = InventoryCostLayer::query()->where('stock_receipt_item_id', $itemId)->first();
        $this->assertNotNull($layer);
        $this->assertSame(FifoLayerSource::RECEIPT, $layer->source_type);
    }

    public function test_legacy_opening_layer_marked_distinct_from_receipt(): void
    {
        $variantId = $this->seedVariantWithStock(0);
        $productId = (int) DB::table('product_variants')->where('id', $variantId)->value('product_id');
        InventoryCostLayer::query()->create([
            'product_id' => $productId,
            'variant_id' => $variantId,
            'stock_receipt_item_id' => null,
            'source_type' => FifoLayerSource::LEGACY_OPENING,
            'qty_initial' => 7,
            'qty_remaining' => 7,
            'unit_cost' => 450000,
            'received_at' => now(),
            'status' => InventoryCostLayer::STATUS_OPEN,
        ]);

        $legacy = InventoryCostLayer::query()
            ->where('variant_id', $variantId)
            ->where('source_type', FifoLayerSource::LEGACY_OPENING)
            ->first();
        $this->assertNotNull($legacy);
        $this->assertNull($legacy->stock_receipt_item_id);
    }

    public function test_allocate_failure_rolls_back_in_transaction(): void
    {
        $variantId = $this->seedVariantWithStock(0);
        $this->createReceiptLayer($variantId, 2, 100000, 501);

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

    public function test_layer_remaining_qty_after_partial_sale(): void
    {
        $variantId = $this->seedVariantWithStock(0);
        $this->createReceiptLayer($variantId, 10, 300000, 601);

        $orderItemId = $this->seedOrderItem($variantId, 4);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 4);

        $this->assertSame(6, $this->fifo->sumRemainingQty($variantId));
    }

    public function test_adjust_increase_creates_adjustment_layer_not_receipt(): void
    {
        $variantId = $this->seedVariantWithStock(5, 400000);
        $this->createReceiptLayer($variantId, 5, 400000, 701);
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => 5]);

        /** @var InventoryService $inventory */
        $inventory = app(InventoryService::class);
        $result = $inventory->adjustStock($variantId, 8, 'Kiểm kê tăng', 1);
        $this->assertTrue($result['ok']);
        $this->assertSame(8, $this->fifo->sumRemainingQty($variantId));

        $layer = InventoryCostLayer::query()
            ->where('variant_id', $variantId)
            ->where('source_type', FifoLayerSource::ADJUSTMENT_INCREASE)
            ->first();
        $this->assertNotNull($layer);
        $this->assertNull($layer->stock_receipt_item_id);
        $this->assertSame(3, (int) $layer->qty_remaining);
    }

    public function test_adjust_decrease_consumes_oldest_layers_first(): void
    {
        $variantId = $this->seedVariantWithStock(0);
        $layer1 = $this->createReceiptLayer($variantId, 4, 100000, 801);
        $layer2 = $this->createReceiptLayer($variantId, 6, 200000, 802);
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => 10]);

        /** @var InventoryService $inventory */
        $inventory = app(InventoryService::class);
        $result = $inventory->adjustStock($variantId, 7, 'Kiểm kê giảm', 1);
        $this->assertTrue($result['ok']);
        $this->assertSame(7, $this->fifo->sumRemainingQty($variantId));
        $this->assertSame(1, (int) InventoryCostLayer::query()->where('id', $layer1)->value('qty_remaining'));
        $this->assertSame(6, (int) InventoryCostLayer::query()->where('id', $layer2)->value('qty_remaining'));
    }

    public function test_adjust_decrease_fails_when_layers_insufficient_rolls_back(): void
    {
        $variantId = $this->seedVariantWithStock(10, 100000);
        $this->createReceiptLayer($variantId, 3, 100000, 901);

        /** @var InventoryService $inventory */
        $inventory = app(InventoryService::class);
        $result = $inventory->adjustStock($variantId, 5, 'Thử giảm', 1);
        $this->assertFalse($result['ok']);
        $this->assertSame(10, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
        $this->assertSame(3, $this->fifo->sumRemainingQty($variantId));
    }

    public function test_partial_restore_twice_keeps_fifo_cost_total(): void
    {
        $variantId = $this->seedVariantWithStock(10);
        $layerId = $this->createReceiptLayer($variantId, 10, 250000, 1001);
        $orderItemId = $this->seedOrderItem($variantId, 6);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 6);
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => 4]);
        $item = OrderItem::query()->find($orderItemId);
        $originalFifo = (float) $item->fifo_cost_total;

        $this->fifo->restorePartialForOrderItem($orderItemId, 2);
        $this->fifo->restorePartialForOrderItem($orderItemId, 3);
        $item->refresh();
        $this->assertEquals($originalFifo, (float) $item->fifo_cost_total);

        $this->assertSame(9, (int) InventoryCostLayer::query()->where('id', $layerId)->value('qty_remaining'));
        $this->assertSame(9, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
        $alloc = OrderItemCostAllocation::query()->where('order_item_id', $orderItemId)->first();
        $this->assertNotNull($alloc);
        $this->assertSame(5, (int) $alloc->qty_restored);
    }

    public function test_partial_restore_syncs_stock_with_layer_sum(): void
    {
        $variantId = $this->seedVariantWithStock(8);
        $this->createReceiptLayer($variantId, 8, 50000, 1301);
        $orderItemId = $this->seedOrderItem($variantId, 5);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 5);
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => 3]);

        $this->fifo->restorePartialForOrderItem($orderItemId, 2);

        $stock = (int) DB::table('product_variants')->where('id', $variantId)->value('stock');
        $layerSum = $this->fifo->sumRemainingQty($variantId);
        $this->assertSame(5, $stock);
        $this->assertSame($stock, $layerSum);
        $this->assertSame(2, $this->fifo->returnedQtyForOrderItem($orderItemId));
    }

    public function test_restore_for_order_item_after_partial_restores_remaining_stock_once(): void
    {
        $variantId = $this->seedVariantWithStock(10);
        $this->createReceiptLayer($variantId, 10, 100000, 1401);
        $orderItemId = $this->seedOrderItem($variantId, 5);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 5);
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => 5]);

        $this->fifo->restorePartialForOrderItem($orderItemId, 2);
        $this->assertSame(7, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));

        $movementsBefore = (int) DB::table('stock_movements')->where('variant_id', $variantId)->count();
        $this->fifo->restoreForOrderItem($orderItemId);
        $movementsAfter = (int) DB::table('stock_movements')->where('variant_id', $variantId)->count();

        $this->assertSame(10, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
        $this->assertSame(10, $this->fifo->sumRemainingQty($variantId));
        $this->assertSame(1, $movementsAfter - $movementsBefore);
    }

    public function test_partial_restore_rolls_back_when_stock_restore_fails(): void
    {
        $variantId = $this->seedVariantWithStock(6);
        $this->createReceiptLayer($variantId, 6, 100000, 1501);
        $orderItemId = $this->seedOrderItem($variantId, 4);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 4);
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => 2]);

        $this->mock(InventoryService::class, function ($mock) {
            $mock->shouldReceive('restoreForOrder')->once()->andReturn([
                'ok' => false,
                'message' => 'mock stock failure',
            ]);
        });

        try {
            $this->fifo->restorePartialForOrderItem($orderItemId, 2);
            $this->fail('Expected exception');
        } catch (RuntimeException) {
        }

        $this->assertSame(2, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'));
        $this->assertSame(2, $this->fifo->sumRemainingQty($variantId));
        $this->assertSame(0, (int) OrderItemCostAllocation::query()
            ->where('order_item_id', $orderItemId)
            ->value('qty_restored'));
    }

    public function test_partial_restore_cannot_exceed_allocated_qty(): void
    {
        $variantId = $this->seedVariantWithStock(0);
        $this->createReceiptLayer($variantId, 5, 100000, 1101);
        $orderItemId = $this->seedOrderItem($variantId, 4);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 4);

        $this->expectException(RuntimeException::class);
        $this->fifo->restorePartialForOrderItem($orderItemId, 5);
    }

    public function test_partial_restore_multi_allocation_lifo_order(): void
    {
        $variantId = $this->seedVariantWithStock(20);
        $this->createReceiptLayer($variantId, 10, 100000, 1201);
        $this->createReceiptLayer($variantId, 10, 200000, 1202);
        $orderItemId = $this->seedOrderItem($variantId, 12);
        $this->fifo->allocateForOrderItem($orderItemId, $variantId, 12);
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => 8]);
        $this->assertSame(2, OrderItemCostAllocation::query()->where('order_item_id', $orderItemId)->count());

        $this->fifo->restorePartialForOrderItem($orderItemId, 3);
        $latest = OrderItemCostAllocation::query()
            ->where('order_item_id', $orderItemId)
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($latest);
        $this->assertGreaterThan(0, (int) $latest->qty_restored);
    }

    private function createReceiptLayer(int $variantId, int $qty, float $unitCost, int $fakeItemId): int
    {
        $productId = (int) DB::table('product_variants')->where('id', $variantId)->value('product_id');

        return (int) $this->fifo->createLayerFromReceipt($productId, $variantId, $fakeItemId, $qty, $unitCost)->id;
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

    private function seedVariantWithStock(int $stock, float $cost = 0): int
    {
        DB::table('categories')->insertOrIgnore(['id' => 1, 'parent_id' => 0, 'name' => 'C', 'sort_order' => 0]);
        $productId = DB::table('products')->insertGetId([
            'category_id' => 1,
            'name' => 'FIFO product',
            'code' => 'FIFO1',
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
            'sku' => 'F-' . bin2hex(random_bytes(2)),
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => $cost,
            'stock' => $stock,
            'min_stock' => 1,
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
    }
}