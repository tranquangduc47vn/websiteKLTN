<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lịch sử thay đổi giá vốn biến thể (append-only). Chưa chạy trên DB live trừ khi có kế hoạch migrate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_variant_cost_price_history')) {
            return;
        }

        Schema::create('product_variant_cost_price_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->decimal('old_cost_price', 15, 2);
            $table->decimal('new_cost_price', 15, 2);
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['product_variant_id', 'created_at'], 'idx_variant_cost_hist_variant_time');
            $table->index('changed_by', 'idx_variant_cost_hist_admin');

            $table->foreign('product_variant_id', 'fk_variant_cost_hist_variant')
                ->references('id')->on('product_variants')
                ->cascadeOnDelete();
            $table->foreign('changed_by', 'fk_variant_cost_hist_admin')
                ->references('id')->on('admins')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variant_cost_price_history');
    }
};