<?php

use App\Models\ProductSalePriceHistory;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 — Duyệt giá bán + cột snapshot phiếu nhập (giá bán lịch sử để NULL trên dòng cũ).
 * Không đổi list_price, stock, cost_price. Backfill chỉ sale_price_status + lịch sử.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'sale_price_status')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('sale_price_status', 32)
                    ->default(ProductSalePriceStatus::PENDING_SETUP)
                    ->after('status');
                $table->dateTime('sale_price_approved_at')->nullable()->after('sale_price_status');
                $table->unsignedBigInteger('sale_price_approved_by')->nullable()->after('sale_price_approved_at');
                $table->decimal('pending_list_price', 15, 2)->nullable()->after('sale_price_approved_by');
                $table->decimal('pending_discount_amount', 15, 2)->nullable()->after('pending_list_price');
                $table->index('sale_price_status');
            });

            if (DB::getDriverName() === 'mysql' && Schema::hasTable('admins')) {
                Schema::table('products', function (Blueprint $table) {
                    $table->foreign('sale_price_approved_by', 'fk_products_sale_price_approved_by')
                        ->references('id')->on('admins')
                        ->nullOnDelete();
                });
            }
        }

        if (! Schema::hasTable('product_sale_price_history')) {
            Schema::create('product_sale_price_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->string('event_type', 32);
                $table->decimal('list_price', 15, 2)->default(0);
                $table->decimal('discount_amount', 15, 2)->default(0);
                $table->decimal('previous_list_price', 15, 2)->nullable();
                $table->decimal('previous_discount_amount', 15, 2)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->text('note')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->index(['product_id', 'created_at']);
                $table->index('event_type');
                $table->foreign('product_id', 'fk_product_sale_price_history_product')
                    ->references('id')->on('products')
                    ->cascadeOnDelete();
                if (DB::getDriverName() === 'mysql' && Schema::hasTable('admins')) {
                    $table->foreign('admin_id', 'fk_product_sale_price_history_admin')
                        ->references('id')->on('admins')
                        ->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('stock_receipt_items') && ! Schema::hasColumn('stock_receipt_items', 'product_id')) {
            Schema::table('stock_receipt_items', function (Blueprint $table) {
                $table->unsignedBigInteger('product_id')->nullable()->after('receipt_id');
                $table->decimal('sale_price_at_import', 15, 2)->nullable()->after('unit_cost');
                $table->string('sale_price_status_at_import', 32)->nullable()->after('sale_price_at_import');
                $table->unsignedTinyInteger('import_margin_warning')->default(0)->after('sale_price_status_at_import');
                $table->unsignedBigInteger('warning_confirmed_by')->nullable()->after('import_margin_warning');
                $table->dateTime('warning_confirmed_at')->nullable()->after('warning_confirmed_by');
                $table->index('product_id');
            });

            $this->backfillReceiptItemProductIds();
        }

        $this->backfillProductSalePriceStatuses();
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_receipt_items') && Schema::hasColumn('stock_receipt_items', 'product_id')) {
            Schema::table('stock_receipt_items', function (Blueprint $table) {
                try {
                    $table->dropIndex(['product_id']);
                } catch (\Throwable) {
                }
            });
            Schema::table('stock_receipt_items', function (Blueprint $table) {
                $table->dropColumn([
                    'product_id',
                    'sale_price_at_import',
                    'sale_price_status_at_import',
                    'import_margin_warning',
                    'warning_confirmed_by',
                    'warning_confirmed_at',
                ]);
            });
        }

        Schema::dropIfExists('product_sale_price_history');

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'sale_price_status')) {
            if (DB::getDriverName() === 'mysql' && Schema::hasColumn('products', 'sale_price_approved_by')) {
                Schema::table('products', function (Blueprint $table) {
                    try {
                        $table->dropForeign('fk_products_sale_price_approved_by');
                    } catch (\Throwable) {
                    }
                });
            }
            Schema::table('products', function (Blueprint $table) {
                try {
                    $table->dropIndex(['sale_price_status']);
                } catch (\Throwable) {
                }
            });
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn([
                    'sale_price_status',
                    'sale_price_approved_at',
                    'sale_price_approved_by',
                    'pending_list_price',
                    'pending_discount_amount',
                ]);
            });
        }
    }

    private function backfillProductSalePriceStatuses(): void
    {
        if (! Schema::hasTable('products') || ! Schema::hasColumn('products', 'sale_price_status')) {
            return;
        }

        $now = now();

        $approvedIds = DB::table('products as p')
            ->whereRaw('(p.list_price - p.discount_amount) > 0')
            ->where(function ($query) {
                $query->where('p.sold_count', '>', 0)
                    ->orWhereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('order_items as oi')
                            ->whereColumn('oi.product_id', 'p.id');
                    });
            })
            ->pluck('p.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($approvedIds !== []) {
            DB::table('products')
                ->whereIn('id', $approvedIds)
                ->update([
                    'sale_price_status' => ProductSalePriceStatus::APPROVED,
                    'sale_price_approved_at' => $now,
                    'sale_price_approved_by' => null,
                    'pending_list_price' => null,
                    'pending_discount_amount' => null,
                ]);

            $rows = DB::table('products')
                ->whereIn('id', $approvedIds)
                ->get(['id', 'list_price', 'discount_amount']);

            foreach ($rows as $row) {
                DB::table('product_sale_price_history')->insert([
                    'product_id' => (int) $row->id,
                    'event_type' => ProductSalePriceHistory::EVENT_BACKFILL,
                    'list_price' => $row->list_price,
                    'discount_amount' => $row->discount_amount,
                    'previous_list_price' => null,
                    'previous_discount_amount' => null,
                    'admin_id' => null,
                    'note' => 'Backfill Phase 2: giá hợp lệ và đã có phát sinh kinh doanh.',
                    'created_at' => $now,
                ]);
            }
        }

        DB::table('products as p')
            ->whereRaw('(p.list_price - p.discount_amount) > 0')
            ->whereNotIn('p.id', $approvedIds !== [] ? $approvedIds : [0])
            ->update([
                'sale_price_status' => ProductSalePriceStatus::PENDING_APPROVAL,
            ]);

        DB::table('products as p')
            ->whereRaw('(p.list_price - p.discount_amount) <= 0')
            ->update([
                'sale_price_status' => ProductSalePriceStatus::PENDING_SETUP,
            ]);
    }

    private function backfillReceiptItemProductIds(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('
                UPDATE stock_receipt_items sri
                INNER JOIN product_variants pv ON pv.id = sri.variant_id
                SET sri.product_id = pv.product_id
                WHERE sri.product_id IS NULL
            ');

            return;
        }

        $items = DB::table('stock_receipt_items')
            ->whereNull('product_id')
            ->get(['id', 'variant_id']);

        foreach ($items as $item) {
            $productId = DB::table('product_variants')
                ->where('id', (int) $item->variant_id)
                ->value('product_id');
            if ($productId) {
                DB::table('stock_receipt_items')
                    ->where('id', (int) $item->id)
                    ->update(['product_id' => (int) $productId]);
            }
        }
    }
};