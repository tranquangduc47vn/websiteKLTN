<?php

use App\Services\Catalog\ProductSubmissionBackfillService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 — Duyệt nội dung sản phẩm (submission), tách khỏi sale_price_status.
 * Không bật storefront gate; backfill không ghi product_submission_history.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'submission_status')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('submission_status', 32)
                    ->nullable()
                    ->after('status');
                $table->unsignedBigInteger('created_by')->nullable()->after('submission_status');
                $table->unsignedBigInteger('submitted_by')->nullable()->after('created_by');
                $table->dateTime('submitted_at')->nullable()->after('submitted_by');
                $table->unsignedBigInteger('reviewed_by')->nullable()->after('submitted_at');
                $table->dateTime('reviewed_at')->nullable()->after('reviewed_by');
                $table->text('rejection_reason')->nullable()->after('reviewed_at');
                $table->dateTime('published_at')->nullable()->after('rejection_reason');

                $table->index('submission_status', 'products_submission_status_index');
                $table->index('created_by', 'products_created_by_index');
                $table->index('submitted_by', 'products_submitted_by_index');
            });

            if (Schema::hasTable('admins')) {
                Schema::table('products', function (Blueprint $table) {
                    $table->foreign('created_by', 'fk_products_created_by')
                        ->references('id')->on('admins')->nullOnDelete();
                    $table->foreign('submitted_by', 'fk_products_submitted_by')
                        ->references('id')->on('admins')->nullOnDelete();
                    $table->foreign('reviewed_by', 'fk_products_reviewed_by')
                        ->references('id')->on('admins')->nullOnDelete();
                });
            }
        }

        if (! Schema::hasTable('product_submission_history')) {
            Schema::create('product_submission_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->string('event_type', 32);
                $table->string('status_from', 32)->nullable();
                $table->string('status_to', 32)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->text('note')->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->index(['product_id', 'created_at'], 'idx_product_submission_hist_product_time');
                $table->index('event_type', 'idx_product_submission_hist_event');

                $table->foreign('product_id', 'fk_product_submission_hist_product')
                    ->references('id')->on('products')->cascadeOnDelete();
                if (Schema::hasTable('admins')) {
                    $table->foreign('admin_id', 'fk_product_submission_hist_admin')
                        ->references('id')->on('admins')->nullOnDelete();
                }
            });
        }

        if (Schema::hasColumn('products', 'submission_status')) {
            app(ProductSubmissionBackfillService::class)->run(
                dryRun: false,
                enforceProtectedDatabase: false
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_submission_history');

        if (! Schema::hasTable('products') || ! Schema::hasColumn('products', 'submission_status')) {
            return;
        }

        foreach (['fk_products_created_by', 'fk_products_submitted_by', 'fk_products_reviewed_by'] as $fk) {
            try {
                Schema::table('products', function (Blueprint $table) use ($fk) {
                    $table->dropForeign($fk);
                });
            } catch (\Throwable) {
            }
        }

        Schema::table('products', function (Blueprint $table) {
            try {
                $table->dropIndex('products_submission_status_index');
            } catch (\Throwable) {
            }
            try {
                $table->dropIndex('products_created_by_index');
            } catch (\Throwable) {
            }
            try {
                $table->dropIndex('products_submitted_by_index');
            } catch (\Throwable) {
            }
            $table->dropColumn([
                'submission_status',
                'created_by',
                'submitted_by',
                'submitted_at',
                'reviewed_by',
                'reviewed_at',
                'rejection_reason',
                'published_at',
            ]);
        });
    }
};