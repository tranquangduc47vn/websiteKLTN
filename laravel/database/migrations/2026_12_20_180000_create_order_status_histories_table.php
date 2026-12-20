<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lịch sử trạng thái đơn hàng (append-only).
 * Không backfill đơn cũ. Chưa chạy trên DB live khi chưa được phê duyệt migrate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_status_histories')) {
            return;
        }

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('actor_type', 16);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['order_id', 'created_at'], 'idx_order_status_hist_order_time');
            $table->foreign('order_id', 'fk_order_status_hist_order')
                ->references('id')->on('orders')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
    }
};
