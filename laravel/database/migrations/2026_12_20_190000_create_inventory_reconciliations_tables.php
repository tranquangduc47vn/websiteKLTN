<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phiếu đối soát tồn kho: kiểm đếm và phê duyệt tách nhau.
 * Không backfill và không tự áp dụng số kiểm đếm vào tồn.
 * Chưa chạy trên DB live khi chưa được phê duyệt migrate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventory_reconciliations')) {
            Schema::create('inventory_reconciliations', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40);
                $table->string('status', 20)->default('pending');
                $table->unsignedBigInteger('counted_by')->nullable();
                $table->dateTime('counted_at')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->string('note', 500)->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->nullable();

                $table->unique('code', 'uniq_inventory_reconciliations_code');
                $table->index(['status', 'counted_at'], 'idx_inventory_reconciliations_status_time');
            });
        }

        if (! Schema::hasTable('inventory_reconciliation_lines')) {
            Schema::create('inventory_reconciliation_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reconciliation_id');
                $table->unsignedBigInteger('variant_id');
                $table->integer('system_qty');
                $table->integer('counted_qty');
                $table->integer('variance');
                $table->integer('fifo_remaining')->default(0);
                $table->string('reason', 255);
                $table->unsignedBigInteger('stock_movement_id')->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->index(['reconciliation_id', 'variant_id'], 'idx_inventory_recon_lines_sheet_variant');
                $table->foreign('reconciliation_id', 'fk_inventory_recon_lines_sheet')
                    ->references('id')->on('inventory_reconciliations')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reconciliation_lines');
        Schema::dropIfExists('inventory_reconciliations');
    }
};
