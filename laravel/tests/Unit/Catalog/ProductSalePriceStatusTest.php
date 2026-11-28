<?php

namespace Tests\Unit\Catalog;

use App\Models\Product;
use App\Support\Catalog\ProductSalePriceStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductSalePriceStatusTest extends TestCase
{
    public function test_sellable_scope_requires_approved_positive_price_and_active(): void
    {
        Schema::dropAllTables();
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id')->default(1);
            $table->string('name');
            $table->string('code');
            $table->text('content')->nullable();
            $table->decimal('list_price', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->string('sale_price_status', 32)->default(ProductSalePriceStatus::PENDING_SETUP);
            $table->unsignedInteger('sold_count')->default(0);
            $table->unsignedInteger('view_count')->default(0);
            $table->integer('rating_total')->default(0);
            $table->unsignedInteger('rating_count')->default(0);
        });

        DB::table('products')->insert([
            [
                'id' => 1,
                'category_id' => 1,
                'name' => 'OK',
                'code' => 'OK1',
                'content' => '',
                'list_price' => 100000,
                'discount_amount' => 0,
                'status' => Product::STATUS_ACTIVE,
                'sale_price_status' => ProductSalePriceStatus::APPROVED,
                'sold_count' => 0,
                'view_count' => 0,
                'rating_total' => 0,
                'rating_count' => 0,
            ],
            [
                'id' => 2,
                'category_id' => 1,
                'name' => 'Not approved',
                'code' => 'NA1',
                'content' => '',
                'list_price' => 100000,
                'discount_amount' => 0,
                'status' => Product::STATUS_ACTIVE,
                'sale_price_status' => ProductSalePriceStatus::PENDING_APPROVAL,
                'sold_count' => 0,
                'view_count' => 0,
                'rating_total' => 0,
                'rating_count' => 0,
            ],
        ]);

        $ids = Product::query()->sellable()->pluck('id')->all();
        $this->assertSame([1, 2], array_values($ids));
    }
}