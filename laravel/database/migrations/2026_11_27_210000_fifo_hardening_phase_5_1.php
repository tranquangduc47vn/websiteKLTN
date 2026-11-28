<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5.1 — điều chỉnh tồn (lớp riêng), hoàn một phần (qty_restored), tham chiếu movement trên lớp.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inventory_cost_layers')) {
            Schema::table('inventory_cost_layers', function (Blueprint $table) {
                if (! Schema::hasColumn('inventory_cost_layers', 'source_reference_type')) {
                    $table->string('source_reference_type', 32)->nullable()->after('source_type');
                }
                if (! Schema::hasColumn('inventory_cost_layers', 'source_reference_id')) {
                    $table->unsignedBigInteger('source_reference_id')->nullable()->after('source_reference_type');
                }
            });
        }

        if (Schema::hasTable('order_item_cost_allocations')) {
            Schema::table('order_item_cost_allocations', function (Blueprint $table) {
                if (! Schema::hasColumn('order_item_cost_allocations', 'qty_restored')) {
                    $table->unsignedInteger('qty_restored')->default(0)->after('qty');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_item_cost_allocations')
            && Schema::hasColumn('order_item_cost_allocations', 'qty_restored')) {
            Schema::table('order_item_cost_allocations', function (Blueprint $table) {
                $table->dropColumn('qty_restored');
            });
        }

        if (Schema::hasTable('inventory_cost_layers')) {
            Schema::table('inventory_cost_layers', function (Blueprint $table) {
                foreach (['source_reference_id', 'source_reference_type'] as $col) {
                    if (Schema::hasColumn('inventory_cost_layers', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};