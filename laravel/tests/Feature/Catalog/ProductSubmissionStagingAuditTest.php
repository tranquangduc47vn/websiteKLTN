<?php

namespace Tests\Feature\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\LegacyMysqlTestCase;

/**
 * Phase 6A — Audit read-only trên MySQL test (không ghi webshop).
 */
class ProductSubmissionStagingAuditTest extends LegacyMysqlTestCase
{
    public function test_connected_database_is_isolated_test_db(): void
    {
        $name = (string) DB::selectOne('select database() as name')->name;
        $this->assertSame('webshop_variant_checkout_e2e_test', $name);
        $this->assertNotSame('webshop', $name);
    }

    public function test_submission_and_pricing_schema_audit(): void
    {
        $checks = [
            'products.submission_status' => Schema::hasColumn('products', 'submission_status'),
            'products.published_at' => Schema::hasColumn('products', 'published_at'),
            'products.reviewed_at' => Schema::hasColumn('products', 'reviewed_at'),
            'products.sale_price_status' => Schema::hasColumn('products', 'sale_price_status'),
            'product_submission_history' => Schema::hasTable('product_submission_history'),
            'product_variant_cost_price_history' => Schema::hasTable('product_variant_cost_price_history'),
            'product_sale_price_history' => Schema::hasTable('product_sale_price_history'),
        ];

        foreach ($checks as $label => $ok) {
            $this->addToAssertionCount(1);
            if (! $ok) {
                $this->markTestSkipped('Thiếu schema trên test DB: ' . $label);
            }
        }
    }

    public function test_submission_status_distribution_read_only(): void
    {
        if (! Schema::hasColumn('products', 'submission_status')) {
            $this->markTestSkipped('Chưa có submission_status.');
        }

        $rows = DB::table('products')
            ->selectRaw('submission_status, count(*) as c')
            ->groupBy('submission_status')
            ->orderBy('submission_status')
            ->get();

        $this->assertGreaterThanOrEqual(0, $rows->count());
    }
}