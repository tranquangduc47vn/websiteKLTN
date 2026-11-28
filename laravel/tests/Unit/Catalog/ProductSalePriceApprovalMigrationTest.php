<?php

namespace Tests\Unit\Catalog;

use App\Models\ProductSalePriceHistory;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductSalePriceApprovalMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPhase2FixtureSchema();
    }

    public function test_migration_backfill_does_not_change_prices_or_stock(): void
    {
        $before = $this->seedProducts();

        $migration = require database_path('migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php');
        $migration->up();

        foreach ($before as $id => $snapshot) {
            $row = DB::table('products')->where('id', $id)->first();
            $this->assertNotNull($row);
            $this->assertEqualsWithDelta((float) $snapshot['list_price'], (float) $row->list_price, 0.001);
            $this->assertEqualsWithDelta((float) $snapshot['discount_amount'], (float) $row->discount_amount, 0.001);
            $this->assertSame($snapshot['status'], $row->status);
            $variant = DB::table('product_variants')->where('product_id', $id)->first();
            $this->assertSame($snapshot['stock'], (int) $variant->stock);
            $this->assertEqualsWithDelta((float) $snapshot['cost_price'], (float) $variant->cost_price, 0.001);
        }

        $this->assertSame(
            ProductSalePriceStatus::APPROVED,
            DB::table('products')->where('id', 1)->value('sale_price_status')
        );
        $this->assertSame(
            ProductSalePriceStatus::PENDING_APPROVAL,
            DB::table('products')->where('id', 2)->value('sale_price_status')
        );
        $this->assertSame(
            ProductSalePriceStatus::PENDING_SETUP,
            DB::table('products')->where('id', 3)->value('sale_price_status')
        );

        $this->assertSame(1, DB::table('product_sale_price_history')->where('event_type', ProductSalePriceHistory::EVENT_BACKFILL)->count());

        $receiptLine = DB::table('stock_receipt_items')->where('id', 1)->first();
        $this->assertSame(1, (int) $receiptLine->product_id);
        $this->assertNull($receiptLine->sale_price_at_import);
        $this->assertNull($receiptLine->sale_price_status_at_import);
    }

    public function test_migration_rollback_removes_new_schema(): void
    {
        $migration = require database_path('migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php');
        $migration->up();
        $this->assertTrue(Schema::hasColumn('products', 'sale_price_status'));
        $this->assertTrue(Schema::hasTable('product_sale_price_history'));

        $migration->down();

        $this->assertFalse(Schema::hasColumn('products', 'sale_price_status'));
        $this->assertFalse(Schema::hasTable('product_sale_price_history'));
        $this->assertFalse(Schema::hasColumn('stock_receipt_items', 'sale_price_at_import'));
    }

    /**
     * @return array<int, array{list_price: string, discount_amount: string, status: string, stock: int, cost_price: string}>
     */
    private function seedProducts(): array
    {
        DB::table('products')->insert([
            [
                'id' => 1,
                'category_id' => 1,
                'name' => 'Sold',
                'code' => 'P00001',
                'content' => '',
                'list_price' => 700000,
                'discount_amount' => 0,
                'status' => 'active',
                'sold_count' => 2,
                'view_count' => 0,
                'rating_total' => 0,
                'rating_count' => 0,
            ],
            [
                'id' => 2,
                'category_id' => 1,
                'name' => 'Priced no sales',
                'code' => 'P00002',
                'content' => '',
                'list_price' => 500000,
                'discount_amount' => 0,
                'status' => 'active',
                'sold_count' => 0,
                'view_count' => 0,
                'rating_total' => 0,
                'rating_count' => 0,
            ],
            [
                'id' => 3,
                'category_id' => 1,
                'name' => 'Zero price',
                'code' => 'P00003',
                'content' => '',
                'list_price' => 0,
                'discount_amount' => 0,
                'status' => 'inactive',
                'sold_count' => 0,
                'view_count' => 0,
                'rating_total' => 0,
                'rating_count' => 0,
            ],
        ]);

        DB::table('product_variants')->insert([
            [
                'id' => 1,
                'product_id' => 1,
                'sku' => 'SKU-1',
                'color_name' => 'Đen',
                'size_name' => 'M',
                'cost_price' => 400000,
                'stock' => 5,
                'min_stock' => 1,
                'status' => 'active',
            ],
            [
                'id' => 2,
                'product_id' => 2,
                'sku' => 'SKU-2',
                'color_name' => '',
                'size_name' => 'M',
                'cost_price' => 300000,
                'stock' => 3,
                'min_stock' => 1,
                'status' => 'active',
            ],
            [
                'id' => 3,
                'product_id' => 3,
                'sku' => 'SKU-3',
                'color_name' => '',
                'size_name' => 'M',
                'cost_price' => 0,
                'stock' => 0,
                'min_stock' => 1,
                'status' => 'active',
            ],
        ]);

        DB::table('order_items')->insert([
            'order_id' => 1,
            'product_id' => 1,
            'variant_id' => 1,
            'product_name' => 'Sold',
            'sku' => 'SKU-1',
            'qty' => 1,
            'unit_price' => 700000,
            'line_subtotal' => 700000,
            'cost_price' => 400000,
        ]);

        DB::table('stock_receipts')->insert([
            'id' => 1,
            'receipt_code' => 'PN20261127001',
            'status' => 'confirmed',
            'total_qty' => 1,
            'total_amount' => 400000,
        ]);

        DB::table('stock_receipt_items')->insert([
            'id' => 1,
            'receipt_id' => 1,
            'variant_id' => 1,
            'sku' => 'SKU-1',
            'color_name' => 'Đen',
            'size_name' => 'M',
            'qty' => 1,
            'unit_cost' => 400000,
            'line_total' => 400000,
            'note' => '',
        ]);

        return [
            1 => ['list_price' => '700000.00', 'discount_amount' => '0.00', 'status' => 'active', 'stock' => 5, 'cost_price' => '400000.00'],
            2 => ['list_price' => '500000.00', 'discount_amount' => '0.00', 'status' => 'active', 'stock' => 3, 'cost_price' => '300000.00'],
            3 => ['list_price' => '0.00', 'discount_amount' => '0.00', 'status' => 'inactive', 'stock' => 0, 'cost_price' => '0.00'],
        ];
    }

    private function buildPhase2FixtureSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        DB::table('categories')->insert(['id' => 1, 'name' => 'Test']);

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('name');
            $table->string('code');
            $table->text('content');
            $table->decimal('list_price', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->integer('rating_total')->default(0);
            $table->unsignedInteger('rating_count')->default(0);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku');
            $table->string('color_name')->default('');
            $table->string('size_name')->default('');
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedInteger('min_stock')->default(0);
            $table->string('status', 20)->default('active');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id');
            $table->string('product_name');
            $table->string('sku');
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('line_subtotal', 15, 2);
            $table->decimal('cost_price', 15, 2)->default(0);
        });

        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_code');
            $table->string('status', 20);
            $table->unsignedInteger('total_qty')->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
        });

        Schema::create('stock_receipt_items', function (Blueprint $table) {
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
    }
}