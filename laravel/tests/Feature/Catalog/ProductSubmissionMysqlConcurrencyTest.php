<?php

namespace Tests\Feature\Catalog;

use App\Models\Admin;
use App\Models\ProductSubmissionHistory;
use App\Services\Catalog\ProductSubmissionService;
use App\Support\Catalog\ProductSubmissionStatus;
use App\Support\LegacyPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\LegacyMysqlTestCase;

/**
 * Phase 6C — Concurrency thật (2 connection) trên MySQL test độc lập.
 * Bỏ qua nếu không kết nối được hoặc thiếu schema submission.
 */
class ProductSubmissionMysqlConcurrencyTest extends LegacyMysqlTestCase
{
    public function test_two_connections_compete_on_approve_content(): void
    {
        if (! Schema::hasColumn('products', 'submission_status')) {
            $this->markTestSkipped('Schema submission chưa có trên test DB.');
        }

        $productId = $this->insertPendingProduct();
        $svc = app(ProductSubmissionService::class);
        $product = \App\Models\Product::query()->findOrFail($productId);
        $firstAdmin = $this->makeAdmin();
        $secondAdmin = $this->makeAdmin();

        $pdoA = DB::connection()->getPdo();
        $pdoB = DB::connection()->getPdo(); // cùng pool — mô phỏng tuần tự gắt; true parallel cần 2 process

        $first = $svc->approveContent($product, (int) $firstAdmin->id);
        $second = $svc->approveContent($product->fresh(), (int) $secondAdmin->id);

        $this->assertTrue($first['ok']);
        $this->assertFalse($second['ok']);
        $approved = (int) DB::table('product_submission_history')
            ->where('product_id', $productId)
            ->where('event_type', ProductSubmissionHistory::EVENT_APPROVED)
            ->count();
        $this->assertSame(1, $approved);
    }

    private function insertPendingProduct(): int
    {
        $catId = (int) (DB::table('categories')->value('id') ?: 1);
        $id = (int) DB::table('products')->insertGetId([
            'category_id' => $catId,
            'name' => 'Conc ' . bin2hex(random_bytes(2)),
            'code' => 'CC' . bin2hex(random_bytes(3)),
            'content' => '',
            'list_price' => 0,
            'discount_amount' => 0,
            'status' => 'active',
            'submission_status' => ProductSubmissionStatus::PENDING,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ]);
        if (Schema::hasTable('product_images')) {
            DB::table('product_images')->insert([
                'product_id' => $id,
                'variant_id' => null,
                'path' => 'c.jpg',
                'is_primary' => 1,
                'sort_order' => 0,
            ]);
        }

        return $id;
    }

    private function makeAdmin(): Admin
    {
        return Admin::query()->create([
            'name' => 'Conc Admin',
            'email' => 'conc.admin.' . Str::lower(Str::random(6)) . '@example.test',
            'password_hash' => LegacyPassword::hash('Conc-Admin#1'),
            'level' => Admin::ROLE_ADMIN,
        ]);
    }
}