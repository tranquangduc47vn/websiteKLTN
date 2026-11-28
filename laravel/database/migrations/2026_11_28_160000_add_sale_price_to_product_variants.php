<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giá bán riêng biến thể (0 = dùng giá bán chung sản phẩm).
 * Chưa chạy trên DB live trừ khi có kế hoạch migrate riêng.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_variants') || Schema::hasColumn('product_variants', 'sale_price')) {
            return;
        }

        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('sale_price', 15, 2)->default(0)->after('size_name');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('product_variants') && Schema::hasColumn('product_variants', 'sale_price')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->dropColumn('sale_price');
            });
        }
    }
};