<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 — FIFO: lớp tồn theo lô nhập + phân bổ giá vốn order_items.
 *
 * Không sửa order_items.cost_price đã có. Không đổi stock_movements.
 * Backfill: một lớp legacy_opening / biến thể (không giả lập receipt).
 */
return new class extends Migration
{
    public const SOURCE_RECEIPT = 'receipt';

    public const SOURCE_LEGACY_OPENING = 'legacy_opening';

    public const LAYER_OPEN = 'open';

    public const LAYER_DEPLETED = 'depleted';

    public function up(): void
    {
        if (! Schema::hasTable('inventory_cost_layers')) {
            Schema::create('inventory_cost_layers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('variant_id');
                $table->unsignedBigInteger('stock_receipt_item_id')->nullable();
                $table->string('source_type', 32)->default(self::SOURCE_RECEIPT);
                $table->unsignedInteger('qty_initial');
                $table->unsignedInteger('qty_remaining');
                $table->decimal('unit_cost', 15, 2)->default(0);
                $table->dateTime('received_at')->nullable();
                $table->string('status', 16)->default(self::LAYER_OPEN);
                $table->dateTime('created_at')->nullable();
                $table->index(['variant_id', 'received_at', 'id'], 'idx_fifo_layers_variant_fifo');
                $table->index('stock_receipt_item_id');
                $table->index('product_id');
            });
        }

        if (! Schema::hasTable('order_item_cost_allocations')) {
            Schema::create('order_item_cost_allocations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_item_id');
                $table->unsignedBigInteger('cost_layer_id');
                $table->unsignedInteger('qty');
                $table->decimal('unit_cost', 15, 2);
                $table->decimal('line_cost', 15, 2);
                $table->dateTime('created_at')->nullable();
                $table->index(['order_item_id', 'cost_layer_id']);
            });
        }

        if (Schema::hasTable('order_items')) {
            Schema::table('order_items', function (Blueprint $table) {
                if (! Schema::hasColumn('order_items', 'fifo_cost_total')) {
                    $table->decimal('fifo_cost_total', 15, 2)->nullable()->after('cost_price');
                }
                if (! Schema::hasColumn('order_items', 'cost_method')) {
                    $table->string('cost_method', 32)->nullable()->after('fifo_cost_total');
                }
            });
        }

        $this->backfillLegacyOpeningLayers();
    }

    public function down(): void
    {
        if (Schema::hasTable('order_items')) {
            Schema::table('order_items', function (Blueprint $table) {
                foreach (['cost_method', 'fifo_cost_total'] as $col) {
                    if (Schema::hasColumn('order_items', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
        Schema::dropIfExists('order_item_cost_allocations');
        Schema::dropIfExists('inventory_cost_layers');
    }

    private function backfillLegacyOpeningLayers(): void
    {
        if (! Schema::hasTable('product_variants') || ! Schema::hasTable('inventory_cost_layers')) {
            return;
        }
        if (DB::table('inventory_cost_layers')->where('source_type', self::SOURCE_LEGACY_OPENING)->exists()) {
            return;
        }

        $now = now();
        DB::table('product_variants')
            ->where('stock', '>', 0)
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($now) {
                $insert = [];
                foreach ($rows as $row) {
                    $qty = (int) $row->stock;
                    if ($qty <= 0) {
                        continue;
                    }
                    $insert[] = [
                        'product_id' => (int) $row->product_id,
                        'variant_id' => (int) $row->id,
                        'stock_receipt_item_id' => null,
                        'source_type' => self::SOURCE_LEGACY_OPENING,
                        'qty_initial' => $qty,
                        'qty_remaining' => $qty,
                        'unit_cost' => max(0, (float) ($row->cost_price ?? 0)),
                        'received_at' => $now,
                        'status' => self::LAYER_OPEN,
                        'created_at' => $now,
                    ];
                }
                if ($insert !== []) {
                    DB::table('inventory_cost_layers')->insert($insert);
                }
            });
    }
};