<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Services\Catalog\ProductSubmissionBackfillService;
use App\Support\Catalog\ProductSubmissionGate;
use App\Support\Catalog\ProductSubmissionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductSubmissionPhase2Test extends TestCase
{
    private ProductSubmissionBackfillService $backfill;

    protected function setUp(): void
    {
        parent::setUp();
        config(['product_submission.gate_enabled' => false]);
        $this->bootstrapSchema();
        $this->backfill = app(ProductSubmissionBackfillService::class);
        $migration = require database_path('migrations/2026_11_28_180000_add_product_submission_workflow.php');
        $migration->up();
    }

    public function test_migration_creates_submission_schema(): void
    {
        $this->assertTrue(Schema::hasTable('product_submission_history'));
        $this->assertTrue(Schema::hasColumn('products', 'submission_status'));
        $this->assertTrue(Schema::hasColumn('products', 'rejection_reason'));
    }

    public function test_backfill_published_for_legacy_sellable_without_history(): void
    {
        $id = $this->insertProduct([
            'list_price' => 300000,
            'discount_amount' => 0,
            'status' => Product::STATUS_ACTIVE,
            'sold_count' => 0,
        ]);

        $stats = $this->backfill->run(dryRun: false, enforceProtectedDatabase: false);

        $this->assertGreaterThan(0, $stats['updated']);
        $this->assertSame(ProductSubmissionStatus::PUBLISHED, DB::table('products')->where('id', $id)->value('submission_status'));
        $this->assertSame(0, DB::table('product_submission_history')->count());

        $product = Product::query()->findOrFail($id);
        $this->assertTrue($product->isSellable());
    }

    public function test_backfill_draft_for_zero_price_active(): void
    {
        $id = $this->insertProduct([
            'list_price' => 0,
            'discount_amount' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        $this->backfill->run(dryRun: false, enforceProtectedDatabase: false);

        $this->assertSame(ProductSubmissionStatus::DRAFT, DB::table('products')->where('id', $id)->value('submission_status'));
    }

    public function test_backfill_published_when_has_order_items(): void
    {
        $id = $this->insertProduct([
            'list_price' => 0,
            'discount_amount' => 0,
            'status' => Product::STATUS_INACTIVE,
        ]);
        DB::table('order_items')->insert([
            'order_id' => 1,
            'product_id' => $id,
            'variant_id' => null,
            'qty' => 1,
            'unit_price' => 100000,
            'cost_price' => 50000,
        ]);

        $this->backfill->run(dryRun: false, enforceProtectedDatabase: false);

        $this->assertSame(ProductSubmissionStatus::PUBLISHED, DB::table('products')->where('id', $id)->value('submission_status'));
    }

    public function test_backfill_second_run_is_idempotent(): void
    {
        $this->insertProduct(['list_price' => 200000, 'discount_amount' => 0]);
        $this->backfill->run(dryRun: false, enforceProtectedDatabase: false);
        $second = $this->backfill->run(dryRun: false, enforceProtectedDatabase: false);

        $this->assertSame(0, $second['updated']);
        $this->assertGreaterThan(0, $second['skipped']);
    }

    public function test_backfill_dry_run_does_not_update(): void
    {
        $id = $this->insertProduct(['list_price' => 400000, 'discount_amount' => 0]);
        DB::table('products')->where('id', $id)->update(['submission_status' => null]);

        $this->backfill->run(dryRun: true, enforceProtectedDatabase: false);

        $this->assertNull(DB::table('products')->where('id', $id)->value('submission_status'));
    }

    public function test_submission_gate_off_allows_draft_while_sellable_unchanged(): void
    {
        $id = $this->insertProduct([
            'list_price' => 500000,
            'discount_amount' => 0,
            'submission_status' => ProductSubmissionStatus::DRAFT,
        ]);

        $product = Product::query()->findOrFail($id);
        $this->assertTrue(ProductSubmissionGate::passes($product));
        $this->assertTrue($product->isSellable());
    }

    public function test_submission_gate_on_blocks_non_published(): void
    {
        config(['product_submission.gate_enabled' => true]);

        $id = $this->insertProduct([
            'list_price' => 500000,
            'discount_amount' => 0,
            'submission_status' => ProductSubmissionStatus::PENDING,
        ]);

        $product = Product::query()->findOrFail($id);
        $this->assertFalse(ProductSubmissionGate::passes($product));

        DB::table('products')->where('id', $id)->update(['submission_status' => ProductSubmissionStatus::PUBLISHED]);
        $product = Product::query()->findOrFail($id);
        $this->assertSame(ProductSubmissionStatus::PUBLISHED, (string) $product->submission_status);
        $this->assertTrue(ProductSubmissionGate::passes($product));
    }

    public function test_migration_rollback_drops_submission_schema(): void
    {
        $migration = require database_path('migrations/2026_11_28_180000_add_product_submission_workflow.php');
        $migration->down();

        $this->assertFalse(Schema::hasTable('product_submission_history'));
        $this->assertFalse(Schema::hasColumn('products', 'submission_status'));
    }

    public function test_variant_cost_history_migration_still_append_only(): void
    {
        if (Schema::hasTable('product_variant_cost_price_history')) {
            Schema::drop('product_variant_cost_price_history');
        }
        $costMigration = require database_path('migrations/2026_11_28_140000_create_product_variant_cost_price_history.php');
        $costMigration->up();

        Schema::create('admins', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->unsignedTinyInteger('level')->default(0);
        });

        $productId = $this->insertProduct(['list_price' => 100000, 'discount_amount' => 0]);
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'sku' => 'SKU' . bin2hex(random_bytes(3)),
            'color_name' => '',
            'size_name' => 'M',
            'cost_price' => 50000,
            'stock' => 5,
            'min_stock' => 2,
            'status' => 'active',
        ]);

        DB::table('product_variant_cost_price_history')->insert([
            'product_variant_id' => $variantId,
            'old_cost_price' => 50000,
            'new_cost_price' => 60000,
            'changed_by' => null,
            'created_at' => now(),
        ]);

        $this->assertSame(1, DB::table('product_variant_cost_price_history')->where('product_variant_id', $variantId)->count());
    }

    /** @param array<string, mixed> $overrides */
    private function insertProduct(array $overrides = []): int
    {
        return (int) DB::table('products')->insertGetId(array_merge([
            'category_id' => 5,
            'name' => 'Submission test ' . bin2hex(random_bytes(2)),
            'code' => 'ST' . bin2hex(random_bytes(3)),
            'content' => '',
            'list_price' => 0,
            'discount_amount' => 0,
            'status' => Product::STATUS_ACTIVE,
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
        ], $overrides));
    }

    private function bootstrapSchema(): void
    {
        Schema::dropAllTables();
        Schema::create('categories', function ($table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->default(1);
            $table->string('name');
            $table->integer('sort_order')->default(0);
        });
        DB::table('categories')->insert(['id' => 5, 'parent_id' => 1, 'name' => 'Cat', 'sort_order' => 0]);

        Schema::create('products', function ($table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('name');
            $table->string('code');
            $table->text('content')->nullable();
            $table->decimal('list_price', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->integer('rating_total')->default(0);
            $table->unsignedInteger('rating_count')->default(0);
        });

        Schema::create('product_variants', function ($table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku')->unique();
            $table->string('color_name')->default('');
            $table->string('size_name')->default('');
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedInteger('min_stock')->default(5);
            $table->string('status', 20)->default('active');
        });

        Schema::create('order_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->unsignedInteger('qty')->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('cost_price', 15, 2)->default(0);
        });
    }
}