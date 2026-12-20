<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Yêu cầu trả hàng và kiểm tra. Không hoàn tiền, không nhập kho.
 * Chưa chạy trên DB live khi chưa được phê duyệt migrate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_return_requests')) {
            Schema::create('order_return_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('user_id');
                $table->string('status', 32);
                $table->string('reason', 500);
                $table->string('note', 1000)->nullable();
                $table->string('reject_reason', 500)->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent();

                $table->index(['order_id', 'status'], 'idx_order_return_order_status');
                $table->index(['user_id', 'created_at'], 'idx_order_return_user_time');
                $table->foreign('order_id', 'fk_order_return_order')->references('id')->on('orders')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_order_return_user')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('order_return_request_items')) {
            Schema::create('order_return_request_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('return_request_id');
                $table->unsignedBigInteger('order_item_id');
                $table->unsignedInteger('qty');
                $table->unsignedInteger('qty_received')->nullable();
                $table->string('inspection_note', 500)->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent();

                $table->unique(['return_request_id', 'order_item_id'], 'uq_order_return_item');
                $table->index('order_item_id', 'idx_order_return_item_line');
                $table->foreign('return_request_id', 'fk_order_return_item_request')
                    ->references('id')->on('order_return_requests')->cascadeOnDelete();
                $table->foreign('order_item_id', 'fk_order_return_item_line')
                    ->references('id')->on('order_items')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('order_return_status_histories')) {
            Schema::create('order_return_status_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('return_request_id');
                $table->string('from_status', 32)->nullable();
                $table->string('to_status', 32);
                $table->string('actor_type', 16);
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('actor_name', 120)->nullable();
                $table->string('note', 500)->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->index(['return_request_id', 'created_at'], 'idx_order_return_hist_time');
                $table->foreign('return_request_id', 'fk_order_return_hist_request')
                    ->references('id')->on('order_return_requests')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('order_return_supplements')) {
            Schema::create('order_return_supplements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('return_request_id');
                $table->unsignedBigInteger('user_id');
                $table->string('body', 1000);
                $table->dateTime('created_at')->useCurrent();

                $table->index(['return_request_id', 'created_at'], 'idx_order_return_supp_time');
                $table->foreign('return_request_id', 'fk_order_return_supp_request')
                    ->references('id')->on('order_return_requests')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_order_return_supp_user')
                    ->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('order_return_attachments')) {
            Schema::create('order_return_attachments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('return_request_id');
                $table->unsignedBigInteger('supplement_id')->nullable();
                $table->string('filename', 180);
                $table->dateTime('created_at')->useCurrent();

                $table->index('return_request_id', 'idx_order_return_attach_request');
                $table->foreign('return_request_id', 'fk_order_return_attach_request')
                    ->references('id')->on('order_return_requests')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_attachments');
        Schema::dropIfExists('order_return_supplements');
        Schema::dropIfExists('order_return_status_histories');
        Schema::dropIfExists('order_return_request_items');
        Schema::dropIfExists('order_return_requests');
    }
};
