<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Xác minh COD và hoàn tiền thủ công. Không sửa payments.received_amount.
 * Không nhập kho. Chưa chạy trên DB live khi chưa được phê duyệt migrate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_return_request_items') && ! Schema::hasColumn('order_return_request_items', 'qty_inspection_passed')) {
            Schema::table('order_return_request_items', function (Blueprint $table) {
                $table->unsignedInteger('qty_inspection_passed')->nullable()->after('qty_received');
            });
        }

        if (! Schema::hasTable('order_cod_verifications')) {
            Schema::create('order_cod_verifications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->decimal('verified_amount', 15, 2);
                $table->unsignedBigInteger('verified_by');
                $table->dateTime('verified_at');
                $table->string('note', 500)->nullable();
                $table->string('evidence_filename', 180)->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent();

                $table->unique('order_id', 'uq_order_cod_verification_order');
                $table->foreign('order_id', 'fk_order_cod_verification_order')->references('id')->on('orders')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('order_refunds')) {
            Schema::create('order_refunds', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('return_request_id');
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('verification_id')->nullable();
                $table->string('status', 32);
                $table->decimal('calculated_amount', 15, 2);
                $table->decimal('verified_amount_snapshot', 15, 2)->nullable();
                $table->decimal('refunded_amount', 15, 2)->nullable();
                $table->dateTime('refunded_at')->nullable();
                $table->string('refund_method', 64)->nullable();
                $table->string('reference', 120)->nullable();
                $table->string('note', 500)->nullable();
                $table->string('evidence_filename', 180)->nullable();
                $table->string('reject_reason', 500)->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent();

                $table->index(['order_id', 'status'], 'idx_order_refund_order_status');
                $table->index('return_request_id', 'idx_order_refund_return');
                $table->foreign('return_request_id', 'fk_order_refund_return')->references('id')->on('order_return_requests')->cascadeOnDelete();
                $table->foreign('order_id', 'fk_order_refund_order')->references('id')->on('orders')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_order_refund_user')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('order_refund_items')) {
            Schema::create('order_refund_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('refund_id');
                $table->unsignedBigInteger('return_request_item_id');
                $table->unsignedBigInteger('order_item_id');
                $table->unsignedInteger('qty');
                $table->decimal('line_subtotal', 15, 2);
                $table->decimal('allocated_discount', 15, 2);
                $table->decimal('line_net', 15, 2);
                $table->decimal('refund_amount', 15, 2);
                $table->dateTime('created_at')->useCurrent();

                $table->unique(['refund_id', 'return_request_item_id'], 'uq_order_refund_item');
                $table->foreign('refund_id', 'fk_order_refund_item_refund')->references('id')->on('order_refunds')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('order_refund_histories')) {
            Schema::create('order_refund_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('refund_id');
                $table->string('from_status', 32)->nullable();
                $table->string('to_status', 32);
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('actor_name', 120)->nullable();
                $table->string('note', 500)->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->index(['refund_id', 'created_at'], 'idx_order_refund_hist_time');
                $table->foreign('refund_id', 'fk_order_refund_hist_refund')->references('id')->on('order_refunds')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_refund_histories');
        Schema::dropIfExists('order_refund_items');
        Schema::dropIfExists('order_refunds');
        Schema::dropIfExists('order_cod_verifications');
        if (Schema::hasTable('order_return_request_items') && Schema::hasColumn('order_return_request_items', 'qty_inspection_passed')) {
            Schema::table('order_return_request_items', function (Blueprint $table) {
                $table->dropColumn('qty_inspection_passed');
            });
        }
    }
};
