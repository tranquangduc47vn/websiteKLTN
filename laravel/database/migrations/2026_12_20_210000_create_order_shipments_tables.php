<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Theo dõi vận chuyển nội bộ, tách khỏi orders.status.
 * Không backfill đơn cũ. Chưa chạy trên DB live khi chưa được phê duyệt migrate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_shipments')) {
            Schema::create('order_shipments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->string('status', 32);
                $table->string('carrier_name', 80)->nullable();
                $table->string('tracking_code', 64)->nullable();
                $table->dateTime('shipped_at')->nullable();
                $table->dateTime('delivered_at')->nullable();
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('updated_by_admin_id')->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent();

                $table->unique('order_id', 'uq_order_shipments_order');
                $table->index(['status', 'updated_at'], 'idx_order_shipments_status_time');
                $table->foreign('order_id', 'fk_order_shipments_order')
                    ->references('id')->on('orders')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('order_shipment_histories')) {
            Schema::create('order_shipment_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_shipment_id');
                $table->unsignedBigInteger('order_id');
                $table->string('from_status', 32)->nullable();
                $table->string('to_status', 32);
                $table->string('carrier_name', 80)->nullable();
                $table->string('tracking_code', 64)->nullable();
                $table->string('actor_type', 16);
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('actor_name', 120)->nullable();
                $table->string('note', 500)->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->index(['order_id', 'created_at'], 'idx_order_shipment_hist_order_time');
                $table->foreign('order_shipment_id', 'fk_order_shipment_hist_shipment')
                    ->references('id')->on('order_shipments')
                    ->cascadeOnDelete();
                $table->foreign('order_id', 'fk_order_shipment_hist_order')
                    ->references('id')->on('orders')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_shipment_histories');
        Schema::dropIfExists('order_shipments');
    }
};
